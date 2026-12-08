<?php
namespace api\v4\SearchDisplay;

use Civi\Api4\SavedSearch;
use Civi\Api4\SearchDisplay;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SearchDisplayTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {
  use \Civi\Test\Api4TestTrait;

  private ?\Civi\Core\Locale $previousLocale = NULL;

  /**
   * @var callable|null
   */
  private $tasksListener;

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function tearDown(): void {
    $this->previousLocale?->apply();
    if ($this->tasksListener) {
      \Civi::dispatcher()->removeListener('hook_civicrm_searchKitTasks', $this->tasksListener);
    }
    parent::tearDown();
  }

  public function testGetOptions(): void {
    $displayTypeOptions = \Civi\Api4\SearchDisplay::getFields(FALSE)
      ->setLoadOptions(['id', 'name', 'label', 'description', 'icon', 'grouping'])
      ->addWhere('name', '=', 'type')
      ->execute()
      ->first()['options'];

    $displayTypeOptions = array_column($displayTypeOptions, NULL, 'id');
    $this->assertSame('non-viewable', $displayTypeOptions['autocomplete']['grouping']);
  }

  public function testGetDefault() {
    $params = [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['first_name', 'display_name', 'contact_sub_type:label', 'gender_id'],
        'where' => [],
      ],
    ];
    $display = SearchDisplay::getDefault(FALSE)
      ->setSavedSearch($params)
      ->addSelect('*', 'saved_search_id.api_entity', 'saved_search_id.api_entity:label', 'type:name', 'type:icon')
      ->execute()->single();

    $this->assertCount(5, $display['settings']['columns']);
    $this->assertSame('Contacts', $display['label']);
    $this->assertSame('crm-search-display-table', $display['type:name']);
    $this->assertSame('fa-table', $display['type:icon']);
    $this->assertSame('Contact', $display['saved_search_id.api_entity']);
    $this->assertSame('Contacts', $display['saved_search_id.api_entity:label']);

    // Default sort order should have been added
    $this->assertEquals([['sort_name', 'ASC']], $display['settings']['sort']);

    // `display_name` column should have a link
    $this->assertSame('Contact', $display['settings']['columns'][1]['link']['entity']);
    $this->assertSame('view', $display['settings']['columns'][1]['link']['action']);
    $this->assertEmpty($display['settings']['columns'][1]['link']['join']);

    // `first_name` column should not have a link
    $this->assertArrayNotHasKey('link', $display['settings']['columns'][0]);
  }

  public function testGetDefaultWithExplicitAndImplicitJoinColumnLink(): void {
    $params = [
      'api_entity' => 'LineItem',
      'api_params' => [
        'version' => 4,
        'join' => [
          ['Contribution AS con', 'INNER', ['contribution_id', '=', 'con.id']],
        ],
        'select' => ['id', 'con.contact_id.display_name'],
      ],
    ];
    $display = SearchDisplay::getDefault(FALSE)
      ->setSavedSearch($params)
      ->execute()->single();

    $this->assertSame('Contact', $display['settings']['columns'][1]['link']['entity']);
    $this->assertSame('con.contact_id', $display['settings']['columns'][1]['link']['join']);
  }

  public function testGetDefaultNoEntity() {
    $display = SearchDisplay::getDefault(FALSE)
      ->addSelect('*', 'saved_search_id', 'type:name', 'type:icon')
      ->execute()->single();

    $this->assertCount(0, $display['settings']['columns']);
    $this->assertSame('', $display['label']);
    $this->assertSame('crm-search-display-table', $display['type:name']);
    $this->assertSame('fa-table', $display['type:icon']);
    $this->assertNull($display['saved_search_id']);
  }

  public function testGetSearchTasksIncludesRegisterParticipantsForContactSearch(): void {
    \CRM_Core_BAO_ConfigSetting::enableComponent('CiviEvent');

    $tasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
        ],
      ])
      ->execute()->indexBy('name');

    $this->assertArrayHasKey('contact.' . \CRM_Contact_Task::ADD_EVENT, (array) $tasks);
    $task = $tasks['contact.' . \CRM_Contact_Task::ADD_EVENT];
    $this->assertSame('Register participants for event', $task['title']);
    $this->assertSame('fa-calendar-plus-o', $task['icon']);
    $this->assertSame("'civicrm/task/register-participants'", $task['crmPopup']['path']);
  }

  public function testGetSearchTasksForFacadeIncludesParentTasks(): void {
    $this->tasksListener = function ($e) {
      $e->tasks['Contact']['testContactTask'] = ['title' => 'Test Contact Task'];
    };
    \Civi::dispatcher()->addListener('hook_civicrm_searchKitTasks', $this->tasksListener);
    $getTasks = fn(array $settings) => SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Individual',
        'api_params' => ['version' => 4, 'select' => ['id']],
      ])
      ->setDisplay(['type' => 'table', 'label' => __FUNCTION__, 'settings' => $settings])
      ->execute()->indexBy('name');

    $tasks = $getTasks(['actions' => TRUE]);
    $this->assertArrayHasKey('testContactTask', (array) $tasks);
    $this->assertSame('Individual', $tasks['testContactTask']['entity']);
    $this->assertArrayHasKey('tag', (array) $tasks);

    // Parent tasks are filtered by the display's enabled actions
    $tasks = $getTasks(['actions' => ['tag']]);
    $this->assertSame(['tag'], array_keys((array) $tasks));
  }

  public function testAutoFormatName() {
    // Create 3 saved searches; they should all get unique names
    $savedSearch0 = SavedSearch::create(FALSE)
      ->addValue('label', 'My test search')
      ->execute()->first();
    $savedSearch1 = SavedSearch::create(FALSE)
      ->addValue('label', 'My test search')
      ->execute()->first();
    $savedSearch2 = SavedSearch::create(FALSE)
      ->addValue('label', 'My test search')
      ->execute()->first();
    // Name will be created from munged label
    $this->assertSame('My_test_search', $savedSearch0['name'], "SavedSearch 0");
    // Name will have _r appended to ensure it's unique, where r is a string of
    // random chars.
    $this->assertSame('My_test_search_', substr($savedSearch1['name'], 0, 15), "SavedSearch 1");
    $this->assertSame('My_test_search_', substr($savedSearch2['name'], 0, 15), "SavedSearch 2");
    $this->assertNotSame($savedSearch1['name'], $savedSearch2['name'], "SavedSearch 1,2");

    $display0 = SearchDisplay::create()
      ->addValue('saved_search_id', $savedSearch0['id'])
      ->addValue('label', 'My test display')
      ->addValue('type', 'table')
      ->execute()->first();
    $display1 = SearchDisplay::create()
      ->addValue('saved_search_id', $savedSearch0['id'])
      ->addValue('label', 'My test display')
      ->addValue('type', 'table')
      ->execute()->first();
    $display2 = SearchDisplay::create()
      ->addValue('saved_search_id', $savedSearch1['id'])
      ->addValue('label', 'My test display')
      ->addValue('type', 'table')
      ->execute()->first();
    // Name will be created from munged label
    $this->assertSame('My_test_display', $display0['name'], "SearchDisplay 0");
    // Name will have _r appended (r is random string) to ensure it's unique to
    // savedSearch0.
    $this->assertSame('My_test_display_', substr($display1['name'], 0, 16), "SearchDisplay 1");
    // This is for a different saved search so doesn't need a suffix appended
    $this->assertSame('My_test_display', $display2['name'], "SearchDisplay 2");
  }

  public function testGetMarkup(): void {
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'label' => 'testGetMarkup',
      'name' => 'testGetMarkup',
      'api_entity' => 'Individual',
      'api_params' => [
        'version' => 4,
      ],
    ]);
    $searchDisplay = $this->createTestRecord('SearchDisplay', [
      'label' => 'testGetMarkupDisplay',
      'name' => 'testGetMarkupDisplay',
      'saved_search_id' => $savedSearch['id'],
      'type' => 'list',
      'settings' => [
        'columns' => [
          [
            'key' => 'id',
            'rewrite' => '"[test] & <escape>"',
          ],
        ],
      ],
    ]);

    $result = SearchDisplay::getMarkup(FALSE)
      ->addWhere('id', '=', $searchDisplay['id'])
      ->addFilter('first_name', 'Fil')
      ->execute()->first();

    $this->assertSame('crmSearchDisplayList', $result['module']);

    $expected = <<<MARKUP
    <crm-search-display-list search="'testGetMarkup'" display="'testGetMarkupDisplay'" api-entity="Individual" settings="{columns: [{key: 'id', rewrite: '&quot;[test] &amp; &lt;escape&gt;&quot;'}]}" filters="{first_name: 'Fil'}"></crm-search-display-list>
    MARKUP;
    $this->assertSame($expected, $result['markup']);
  }

  /**
   * The Angular client only renders a toolbar when settings.toolbar is set,
   * so the legacy `addButton` setting must be normalized into `toolbar`
   * before being passed to the client via the markup's `settings` attribute.
   */
  public function testGetMarkupNormalizesLegacyAddButtonToToolbar(): void {
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'label' => 'testGetMarkupAddButton',
      'name' => 'testGetMarkupAddButton',
      'api_entity' => 'Individual',
      'api_params' => [
        'version' => 4,
      ],
    ]);
    $searchDisplay = $this->createTestRecord('SearchDisplay', [
      'label' => 'testGetMarkupAddButtonDisplay',
      'name' => 'testGetMarkupAddButtonDisplay',
      'saved_search_id' => $savedSearch['id'],
      'type' => 'list',
      'settings' => [
        'addButton' => [
          'path' => 'civicrm/test/url',
          'text' => 'Test',
          'icon' => 'fa-plus',
        ],
      ],
    ]);

    $result = SearchDisplay::getMarkup(FALSE)
      ->addWhere('id', '=', $searchDisplay['id'])
      ->execute()->first();

    $expected = <<<MARKUP
    <crm-search-display-list search="'testGetMarkupAddButton'" display="'testGetMarkupAddButtonDisplay'" api-entity="Individual" settings="{addButton: {path: 'civicrm/test/url', text: 'Test', icon: 'fa-plus'}, toolbar: [{path: 'civicrm/test/url', text: 'Test', icon: 'fa-plus', style: 'primary', target: 'crm-popup'}]}" filters="{}"></crm-search-display-list>
    MARKUP;
    $this->assertSame($expected, $result['markup']);
  }

  /**
   * Every user-facing text of a display is translated on get, not only labels and link texts.
   */
  public function testGetTranslatesDisplayTexts(): void {
    $texts = [
      'Display label', 'Column label', 'Column tooltip', 'Nothing here', 'Link text', 'Link tooltip',
      'Menu text', 'Toolbar text', 'Toolbar tooltip', 'Legacy add', 'Intro text', 'No results text',
      'Search button', 'Totals', 'Column total', 'Add row', 'Rewrite text', 'Image alt', 'Html label',
      'Html rewrite', 'Markup <b>label</b>', 'Smarty {$label}',
    ];
    \Civi\Api4\WordReplacement::save(FALSE)
      ->setRecords(array_map(fn($text) => ['find_word' => $text, 'replace_word' => "DE $text"], $texts))
      ->setDefaults(['language' => 'de_DE', 'match_type' => 'exactMatch'])
      ->execute();

    $savedSearch = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => ['version' => 4, 'select' => ['id', 'display_name']],
    ]);
    $display = $this->createTestRecord('SearchDisplay', [
      'saved_search_id' => $savedSearch['id'],
      'type' => 'table',
      'label' => 'Display label',
      'settings' => [
        'description' => 'Intro text',
        'noResultsText' => 'No results text',
        'button' => 'Search button',
        'tally' => ['label' => 'Totals'],
        'editableRow' => ['create' => TRUE, 'createLabel' => 'Add row'],
        'addButton' => ['path' => 'civicrm/test', 'text' => 'Legacy add'],
        'toolbar' => [['path' => 'civicrm/test', 'text' => 'Toolbar text', 'title' => 'Toolbar tooltip']],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'display_name',
            'label' => 'Column label',
            'title' => 'Column tooltip',
            'rewrite' => 'Rewrite text',
            'empty_value' => 'Nothing here',
            'tally' => ['label' => 'Column total'],
          ],
          [
            'type' => 'menu',
            'text' => 'Menu text',
            'links' => [['path' => 'civicrm/test', 'text' => 'Link text', 'title' => 'Link tooltip']],
          ],
          ['type' => 'image', 'image' => ['alt' => 'Image alt']],
          ['type' => 'html', 'key' => 'display_name', 'label' => 'Html label', 'rewrite' => 'Html rewrite'],
          ['type' => 'field', 'key' => 'id', 'label' => 'Markup <b>label</b>', 'rewrite' => 'Smarty {$label}'],
        ],
      ],
    ]);

    // Activate the locale directly: a language name is negotiated down to en_US without its .mo file
    $this->previousLocale = \Civi\Core\Locale::detect();
    (new \Civi\Core\Locale(['nominal' => 'de_DE', 'ts' => 'de_DE', 'moneyFormat' => 'de_DE']))->apply();
    $result = SearchDisplay::get(FALSE)
      ->addWhere('id', '=', $display['id'])
      ->execute()->single();
    $this->previousLocale->apply();
    $settings = $result['settings'];

    $this->assertSame([
      'label' => 'DE Display label',
      'description' => 'DE Intro text',
      'noResultsText' => 'DE No results text',
      'button' => 'DE Search button',
      'tally.label' => 'DE Totals',
      'editableRow.createLabel' => 'DE Add row',
      'addButton.text' => 'DE Legacy add',
      'toolbar.0.text' => 'DE Toolbar text',
      'toolbar.0.title' => 'DE Toolbar tooltip',
      'columns.0.label' => 'DE Column label',
      'columns.0.title' => 'DE Column tooltip',
      'columns.0.rewrite' => 'DE Rewrite text',
      'columns.0.empty_value' => 'DE Nothing here',
      'columns.0.tally.label' => 'DE Column total',
      'columns.1.text' => 'DE Menu text',
      'columns.1.links.0.text' => 'DE Link text',
      'columns.1.links.0.title' => 'DE Link tooltip',
      'columns.2.image.alt' => 'DE Image alt',
      'columns.3.label' => 'DE Html label',
    ], [
      'label' => $result['label'],
      'description' => $settings['description'],
      'noResultsText' => $settings['noResultsText'],
      'button' => $settings['button'],
      'tally.label' => $settings['tally']['label'],
      'editableRow.createLabel' => $settings['editableRow']['createLabel'],
      'addButton.text' => $settings['addButton']['text'],
      'toolbar.0.text' => $settings['toolbar'][0]['text'],
      'toolbar.0.title' => $settings['toolbar'][0]['title'],
      'columns.0.label' => $settings['columns'][0]['label'],
      'columns.0.title' => $settings['columns'][0]['title'],
      'columns.0.rewrite' => $settings['columns'][0]['rewrite'],
      'columns.0.empty_value' => $settings['columns'][0]['empty_value'],
      'columns.0.tally.label' => $settings['columns'][0]['tally']['label'],
      'columns.1.text' => $settings['columns'][1]['text'],
      'columns.1.links.0.text' => $settings['columns'][1]['links'][0]['text'],
      'columns.1.links.0.title' => $settings['columns'][1]['links'][0]['title'],
      'columns.2.image.alt' => $settings['columns'][2]['image']['alt'],
      'columns.3.label' => $settings['columns'][3]['label'],
    ]);
    // The rewrite of an html column and texts with markup or Smarty are templates and stay as stored
    $this->assertSame('Html rewrite', $settings['columns'][3]['rewrite']);
    $this->assertSame('Markup <b>label</b>', $settings['columns'][4]['label']);
    $this->assertSame('Smarty {$label}', $settings['columns'][4]['rewrite']);
    // Keys that are not texts stay as stored
    $this->assertSame('display_name', $settings['columns'][0]['key']);
    $this->assertSame('civicrm/test', $settings['toolbar'][0]['path']);

    // In English the stored texts come back unchanged
    $result = SearchDisplay::get(FALSE)
      ->addWhere('id', '=', $display['id'])
      ->execute()->single();
    $this->assertSame('No results text', $result['settings']['noResultsText']);
  }

  public function testGetSearchTasksWithGroupBy(): void {
    // Grouping Email search by contact_id.id should present Contact tasks, not Email tasks
    $tasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id.id', 'COUNT(id) AS COUNT_id'],
          'groupBy' => ['contact_id.id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
        ],
      ])
      ->execute()->indexBy('name');

    $this->assertArrayHasKey('contact_id:delete', (array) $tasks);
    $this->assertArrayHasKey('contact_id:update', (array) $tasks);
    $this->assertArrayHasKey('download', (array) $tasks);
    $this->assertArrayNotHasKey('delete', (array) $tasks);
    $this->assertSame('Contact', $tasks['contact_id:delete']['entity']);
    $this->assertSame('contact_id.id', $tasks['contact_id:delete']['idField']);
    $this->assertSame(0, $tasks['contact_id:delete']['keyIndex']);
    $this->assertTrue($tasks['contact_id:delete']['inMenu']);

    // Legacy unprefixed actions array on a grouped display whose main entity is not actionable
    // must NOT silently enable the joined entity's tasks (e.g. Delete Contacts)
    $legacyTasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id.id', 'COUNT(id) AS COUNT_id'],
          'groupBy' => ['contact_id.id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => ['delete'],
        ],
      ])
      ->execute()->indexBy('name');
    $this->assertArrayNotHasKey('contact_id:delete', (array) $legacyTasks);
    $this->assertArrayNotHasKey('delete', (array) $legacyTasks);

    // Grouping by non-PK field should only allow Download Spreadsheet
    $nonPkTasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['location_type_id', 'COUNT(id) AS COUNT_id'],
          'groupBy' => ['location_type_id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
        ],
      ])
      ->execute()->indexBy('name');
    $this->assertSame(['download'], array_keys((array) $nonPkTasks));

    // Ungrouped aggregate query should only allow Download Spreadsheet
    $aggTasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['COUNT(id) AS COUNT_id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
        ],
      ])
      ->execute()->indexBy('name');
    $this->assertSame(['download'], array_keys((array) $aggTasks));
  }

  public function testGetSearchTasksMultipleEntities(): void {
    $savedSearch = [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name', 'Contact_Email_contact_id_01.email'],
        'join' => [
          ['Email AS Contact_Email_contact_id_01', 'INNER', ['id', '=', 'Contact_Email_contact_id_01.contact_id']],
        ],
      ],
    ];

    // Both Contact and joined Email enabled in actions_entities
    $result = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch($savedSearch)
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'actions_entities' => ['', 'Contact_Email_contact_id_01'],
        ],
      ])
      ->execute();
    $tasks = $result->indexBy('name');

    $this->assertSame('Contact', $result->editable['entityInfo']['name']);
    $this->assertArrayHasKey('Contact', $result->editable['entityInfoMap']);
    $this->assertArrayHasKey('Email', $result->editable['entityInfoMap']);

    $this->assertArrayHasKey('delete', (array) $tasks);
    $this->assertSame('Contact', $tasks['delete']['entity']);
    $this->assertSame('id', $tasks['delete']['idField']);
    $this->assertSame(0, $tasks['delete']['keyIndex']);
    $this->assertTrue($tasks['delete']['inMenu']);

    $this->assertArrayHasKey('Contact_Email_contact_id_01:delete', (array) $tasks);
    $this->assertSame('Email', $tasks['Contact_Email_contact_id_01:delete']['entity']);
    $this->assertSame('Contact_Email_contact_id_01.id', $tasks['Contact_Email_contact_id_01:delete']['idField']);
    $this->assertSame(1, $tasks['Contact_Email_contact_id_01:delete']['keyIndex']);
    $this->assertTrue($tasks['Contact_Email_contact_id_01:delete']['inMenu']);

    $this->assertArrayHasKey('download', (array) $tasks);
    $this->assertNull($tasks['download']['keyIndex']);

    // Filtered actions array + in-row task link on joined entity not in menu
    $filteredTasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch($savedSearch)
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => ['delete', 'download'],
          'actions_entities' => [''],
          'columns' => [
            [
              'type' => 'links',
              'links' => [
                ['entity' => 'Email', 'join' => 'Contact_Email_contact_id_01', 'task' => 'delete'],
              ],
            ],
          ],
        ],
      ])
      ->execute()->indexBy('name');

    $this->assertTrue($filteredTasks['delete']['inMenu']);
    $this->assertTrue($filteredTasks['download']['inMenu']);
    $this->assertArrayNotHasKey('update', (array) $filteredTasks);
    $this->assertArrayHasKey('Contact_Email_contact_id_01:delete', (array) $filteredTasks);
    $this->assertFalse($filteredTasks['Contact_Email_contact_id_01:delete']['inMenu']);
    $this->assertSame(1, $filteredTasks['Contact_Email_contact_id_01:delete']['keyIndex']);

    // Implicit FK field without explicit join
    $fkTasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'email', 'contact_id'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'actions_entities' => ['', 'contact_id'],
        ],
      ])
      ->execute()->indexBy('name');

    $this->assertArrayHasKey('delete', (array) $fkTasks);
    $this->assertSame('Email', $fkTasks['delete']['entity']);
    $this->assertSame(0, $fkTasks['delete']['keyIndex']);
    $this->assertArrayHasKey('contact_id:delete', (array) $fkTasks);
    $this->assertSame('Contact', $fkTasks['contact_id:delete']['entity']);
    $this->assertSame('contact_id', $fkTasks['contact_id:delete']['idField']);
    $this->assertSame(1, $fkTasks['contact_id:delete']['keyIndex']);
  }

  /**
   * Bulk tasks should follow the conditions of the display's row links for the same task.
   */
  public function testGetSearchTasksAppliesRowLinkConditions(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $link = fn(array $props) => $props + ['entity' => 'LocationType', 'join' => '', 'path' => '', 'text' => ''];
    $tasks = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch([
        'api_entity' => 'LocationType',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'name'],
        ],
      ])
      ->setDisplay([
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'columns' => [
            [
              'type' => 'menu',
              'links' => [
                // Two links for the same task: either may show, so they combine with OR
                $link(['task' => 'disable', 'conditions' => [['is_reserved', '=', FALSE]]]),
                $link(['task' => 'disable', 'conditions' => [['is_default', '=', TRUE]]]),
                // Only shown with a permission the user lacks, so never shown
                $link(['task' => 'enable', 'conditions' => [['check user permission', '=', ['administer CiviCRM']]]]),
                // Entity delete link maps to the delete task; conditions on non-fields are left out
                $link([
                  'action' => 'delete',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                    ['Some_Join.name', '=', 'x'],
                    ['NOT', [['not_a_field', '=', 1]]],
                  ],
                ]),
              ],
            ],
          ],
        ],
      ])
      ->execute()->indexBy('name');

    $this->assertSame([
      ['is_active', '=', TRUE],
      ['OR', [['is_reserved', '=', FALSE], ['is_default', '=', TRUE]]],
    ], $tasks['disable']['apiBatch']['params']['where']);
    $this->assertTrue($tasks['disable']['inMenu']);

    $this->assertSame([['is_active', '=', FALSE]], $tasks['enable']['apiBatch']['params']['where']);
    $this->assertFalse($tasks['enable']['inMenu']);

    $this->assertSame([['is_reserved', '=', FALSE]], $tasks['delete']['apiBatch']['params']['where']);
    $this->assertSame([['is_reserved', '=', FALSE]], $tasks['delete']['conditions']);
    $this->assertTrue($tasks['delete']['inMenu']);
  }

  public function testGetSearchTasksDownloadHook(): void {
    $savedSearch = [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name'],
      ],
    ];
    $display = [
      'type' => 'table',
      'label' => __FUNCTION__,
      'settings' => [
        'actions' => TRUE,
      ],
    ];

    // Hook modifying download task (e.g. logreader restricting unfiltered export)
    $modifyListener = function(\Civi\Core\Event\GenericHookEvent $event) {
      if (isset($event->tasks['Contact']['download'])) {
        $event->tasks['Contact']['download']['number'] = '> 0';
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_searchKitTasks', $modifyListener);
    try {
      $tasks = SearchDisplay::getSearchTasks(FALSE)
        ->setSavedSearch($savedSearch)
        ->setDisplay($display)
        ->execute()->indexBy('name');
      $this->assertArrayHasKey('download', (array) $tasks);
      $this->assertSame('> 0', $tasks['download']['number']);
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_searchKitTasks', $modifyListener);
    }

    // Hook unsetting download task must remove it from output
    $unsetListener = function(\Civi\Core\Event\GenericHookEvent $event) {
      unset($event->tasks['Contact']['download']);
    };
    \Civi::dispatcher()->addListener('hook_civicrm_searchKitTasks', $unsetListener);
    try {
      $tasks = SearchDisplay::getSearchTasks(FALSE)
        ->setSavedSearch($savedSearch)
        ->setDisplay($display)
        ->execute()->indexBy('name');
      $this->assertArrayNotHasKey('download', (array) $tasks);
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_searchKitTasks', $unsetListener);
    }
  }

}
