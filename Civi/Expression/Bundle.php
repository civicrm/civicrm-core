<?php
/*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
 */

namespace Civi\Expression;

use Civi\Core\Attribute\CiviEventListener;
use CRM_Core_Resources_Bundle;
use CRM_Utils_Hook;

/**
 * This class defines the `sel.js` asset, which loads Symfony Expression
 * Language parser into CRM.sel namespace
 *
 * @service bundle.sel
 */
class Bundle extends CRM_Core_Resources_Bundle implements \Civi\Core\Service\AutoServiceInterface {

  use \Civi\Core\Service\AutoServiceTrait;

  const NAME = 'sel';
  const JS_FILE = 'sel.js';

  protected bool $initialized = FALSE;

  public function __construct() {
    parent::__construct(static::NAME,
      ['scriptUrl', 'scriptFile']);
  }

  public function getAll(): iterable {
    if (!$this->initialized) {
      $this->addScriptUrl(\Civi::service('asset_builder')->getUrl(static::JS_FILE), ['weight' => 0]);
      $this->addScriptFile('civicrm', 'js/crm.expression.js');
      CRM_Utils_Hook::alterBundle($this);
      $this->fillDefaults();
    }
    return parent::getAll();
  }

  /**
   * Generate asset content (when accessed via AssetBuilder).
   *
   * @param \Civi\Core\Event\GenericHookEvent $event
   *
   * @see CRM_Utils_hook::buildAsset()
   * @see \Civi\Core\AssetBuilder
   */
  #[CiviEventListener(event: 'hook_civicrm_buildAsset')]
  public static function buildAssetJs($event) {
    if ($event->asset !== static::JS_FILE) {
      return;
    }

    $base = \file_get_contents(\Civi::paths()->getPath('[civicrm.bower]/typescript-expression-language/dist/index.umd.min.js'));
    $providers = \file_get_contents(\Civi::paths()->getPath('[civicrm.bower]/typescript-expression-language/dist/providers.umd.min.js'));

    // wrap to ensure UMD loads into window global and ignores exports/amd loader
    $event->content = <<<JS
      (function(CRM, exports, define){

        // @see typescript-expression-language/dist/index.umd.js
        {$base}
        // @see typescript-expression-language/dist/providers.umd.js
        {$providers}

        const { ExpressionLanguage } = this.typescriptExpressionLanguage;
        const { StringProvider, ArrayProvider } = this.typescriptExpressionLanguageProviders;

        CRM.sel = new ExpressionLanguage(null, [new StringProvider(), new ArrayProvider()]);
      })(CRM);

    JS;

    $event->mimeType = 'application/javascript';
  }

}
