<?php

namespace Civi\Riverlea;

use Civi\Core\Attribute\CiviEventListener;
use Civi\Core\Event\GenericHookEvent;
use Civi\Core\Service\AutoService;
use CRM_riverlea_ExtensionUtil as E;

/**
 * This class generates a `river.css` file for Riverlea streams containing
 * dynamically generated css content
 *
 * At the moment this is used to serve the right vars for a given dark mode setting
 *
 * @service riverlea.style_loader
 */
class StyleLoader extends AutoService {

  public const DYNAMIC_FILE = 'river.css';

  public const CORE_FILES = [
    '_variables.css',
    '_fonts.css',
    '_base.css',
    '_cms.css',
    'components/_accordion.css',
    'components/_alerts.css',
    'components/_buttons.css',
    'components/_form.css',
    'components/_icons.css',
    'components/_nav.css',
    'components/_tabs.css',
    'components/_dropdowns.css',
    'components/_tables.css',
    'components/_dialogs.css',
    'components/_page.css',
    'components/_components.css',
    'components/_front.css',
    '_fixes.css',
  ];

  /**
   * Backend user controls: setting value => [UserMenu slot name, label, weight].
   */
  protected function getUserControlSlots(): array {
    return [
      'dark-mode' => ['RiverleaDarkModeControl', E::ts('Theme mode'), 10],
      'font-size' => ['RiverleaFontSizeControl', E::ts('Text size'), 20],
    ];
  }

  /**
   * Reserve a slot in the core UserMenu for each enabled control; the loader mounts the element into it.
   */
  #[CiviEventListener(event: 'hook_civicrm_navigationMenu')]
  public function addUserMenuItems(GenericHookEvent $e): void {
    if (!$this->isActive()) {
      return;
    }
    $menu = &$e->params;
    foreach ($menu as &$item) {
      if (($item['attributes']['name'] ?? NULL) !== 'UserMenu') {
        continue;
      }
      foreach ($this->enabledUserControls() as $control) {
        [$name, $label, $weight] = $this->getUserControlSlots()[$control];
        $item['child'][] = [
          'attributes' => [
            'label' => $label,
            'name' => $name,
            'weight' => $weight,
          ],
        ];
      }
      return;
    }
  }

  protected ?array $streams;

  /**
   * Is a Riverlea stream selected as the current theme?
   */
  public function isActive(): bool {
    return !!$this->getCurrentStream();
  }

  #[CiviEventListener(event: 'hook_civicrm_themes')]
  public function onGetThemes($e): void {
    // always add (hidden) Riverlea base theme
    $e->themes['_riverlea_core_'] = [
      'ext' => 'riverlea',
      'title' => 'Riverlea: base theme',
      'prefix' => 'core/',
      'search_order' => ['_riverlea_core_', '_fallback_'],
    ];

    try {
      $streams = $this->getStreams();
    }
    catch (\CRM_Core_Exception $e) {
      // dont crash the whole hook if Riverlea is broken or hasn't finished installing
      \CRM_Core_Session::setStatus('Error occured making Riverlea streams available to the theme engine: ' . $e->getMessage());
      return;
    }

    foreach ($streams as $name => $stream) {
      $themeMeta = [
        'title' => $stream['label'],
        'search_order' => [],
      ];

      $extension = $stream['extension'];

      // we only add the stream itself to the search order if
      // it has an extension (which indicates it may have its own
      // file overrides)
      if ($extension) {
        $themeMeta['search_order'][] = $name;

        // used to resolve files from this stream
        $themeMeta['ext'] = $extension;
        $themeMeta['prefix'] = $stream['file_prefix'] ?? '';
      }

      $themeMeta['search_order'][] = '_riverlea_core_';
      $themeMeta['search_order'][] = '_fallback_';

      $e->themes[$name] = $themeMeta;
    }
  }

  #[CiviEventListener(event: 'hook_civicrm_alterBundle')]
  public function alterBundles(GenericHookEvent $e): void {
    if (!$this->isActive()) {
      return;
    }

    /**
     * @var \CRM_Core_Resources_Bundle $bundle
     */
    $bundle = $e->bundle;

    if ($bundle->name === 'coreResources') {
      if (\CRM_Core_Permission::check('administer CiviCRM')) {
        $bundle->addScriptFile('riverlea', 'js/previewer.js');
        // Variable needed by the previewer.js script.
        $bundle->addVars(E::LONG_NAME, ['resourceUrl' => E::url()]);
      }

      $userControls = $this->enabledUserControls();

      if ($userControls) {
        foreach ($userControls as $control) {
          // Load the user controls
          $bundle->addStyleFile('riverlea', "elements/civi-riverlea-{$control}-control.css", ['weight' => 955]);
          $bundle->addScriptFile('riverlea', "elements/civi-riverlea-{$control}-control.js", [
            'weight' => 960,
            'translate' => FALSE,
          ]);
        }
        $bundle->addScriptFile('riverlea', "js/userControlsLoader.js", [
          'weight' => 960,
          'translate' => FALSE,
        ]);
      }
    }

    if ($bundle->name === 'bootstrap3') {
      $bundle->clear();
      $bundle->addStyleFile('riverlea', 'core/css/_bootstrap.css');
      $bundle->addScriptFile('greenwich', 'extern/bootstrap3/assets/javascripts/bootstrap.min.js', [
        'translate' => FALSE,
      ]);
      $bundle->addScriptFile('greenwich', 'js/noConflict.js', [
        'translate' => FALSE,
      ]);
    }

    if ($bundle->name === 'coreStyles') {
      // queue all core files in order
      // between crm-i at -101
      // and civicrm.css at -99
      $j = count(self::CORE_FILES);
      foreach (self::CORE_FILES as $i => $file) {
        $bundle->addStyleFile('riverlea', "core/css/{$file}", ['weight' => -100 + ($i / $j)]);
      }
      if (\CRM_Utils_Request::retrieve('safe_css', 'Boolean')) {
        // safe mode - dont load dynamic styles
        return;
      }
      // get the URL for dynamic css asset (aka "the river")
      $riverUrl = \Civi::service('asset_builder')->getUrl(
        self::DYNAMIC_FILE,
        $this->getCssParams()
      );
      // queue dynamic css late
      $bundle->addStyleUrl($riverUrl, ['weight' => 100]);
    }
  }

  public function clear(): void {
    \Civi::cache('metadata')->delete('riverlea_streams');
    // clear Civi's main theme cache at the same time
    \Civi::service('themes')->clearCache();
  }

  protected function getStreams(): array {
    $streams = \Civi::cache('metadata')->get('riverlea_streams');
    if (is_null($streams)) {
      $streams = (array) \Civi\Api4\RiverleaStream::get(FALSE)
        ->addSelect('name', 'label', 'extension', 'file_prefix', 'parent_id', 'id', 'modified_date')
        ->execute()
        ->indexBy('name');
      \Civi::cache('metadata')->set('riverlea_streams', $streams);
    }

    return $streams;
  }

  protected function getCssParams(): array {
    $stream = $this->getCurrentStream();

    // we add the stream modified date to asset params as a cache buster
    $streamModified = $stream['modified_date'] ?? NULL;

    $isFrontend = \CRM_Utils_System::isFrontendPage();

    $darkMode = $this->getCurrentDarkMode();

    return [
      'stream' => $stream['name'],
      'modified' => $streamModified,
      'is_frontend' => $isFrontend,
      'dark_mode' => $darkMode,
    ];
  }

  public function getCurrentDarkMode(): string {
    if (in_array('dark-mode', $this->enabledUserControls(), TRUE)) {
      // we need to inherit from the user controlled preference
      return 'inherit';
    }

    return \CRM_Utils_System::isFrontendPage() ? \Civi::settings()->get('riverlea_dark_mode_frontend') : \Civi::settings()->get('riverlea_dark_mode_backend');
  }

  /**
   * @return ?array meta of the current stream, or null if not a RL theme
   */
  protected function getCurrentStream(): ?array {
    $streamMeta = $this->getStreams();

    // admins can preview other streams using a url param
    if (\CRM_Core_Permission::check('administer CiviCRM')) {
      $streamOverride = \CRM_Utils_Request::retrieve('stream_override', 'String') ?? '';
      // check override is a valid key before using
      if (isset($streamMeta[$streamOverride])) {
        return $streamMeta[$streamOverride];
      }
    }

    $key = \Civi::service('themes')->getActiveThemeKey();
    return $streamMeta[$key] ?? NULL;
  }

  /**
   * Generate asset content (when accessed via AssetBuilder).
   *
   * @param \Civi\Core\Event\GenericHookEvent $e
   *
   * @see CRM_Utils_hook::buildAsset()
   * @see \Civi\Core\AssetBuilder
   */
  #[CiviEventListener(event: 'hook_civicrm_buildAsset')]
  public function buildDynamicCss($e) {
    if ($e->asset !== static::DYNAMIC_FILE) {
      return;
    }
    $e->mimeType = 'text/css';

    $render = \Civi\Api4\RiverleaStream::render(FALSE)
      ->addWhere('name', '=', $e->params['stream'])
      ->setIsFrontend($e->params['is_frontend'])
      ->setDarkMode($e->params['dark_mode'])
      ->execute()
      ->first();

    $e->content = $render['content'] ?? '';
  }

  /**
   * Enabled backend user controls, limited to known ones; none on front-end pages.
   */
  private function enabledUserControls(): array {
    if (\CRM_Utils_System::isFrontendPage()) {
      return [];
    }
    $enabled = (array) (\Civi::settings()->get('riverlea_user_controls_backend') ?: []);
    return array_values(array_intersect(array_keys($this->getUserControlSlots()), $enabled));
  }

}
