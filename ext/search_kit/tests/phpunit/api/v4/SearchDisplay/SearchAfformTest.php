<?php
namespace api\v4\SearchDisplay;

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Afform;
use Civi\Api4\Contact;
use Civi\Api4\Email;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;
use Civi\Api4\Phone;
use Civi\Api4\SavedSearch;
use Civi\Api4\SearchDisplay;
use Civi\Api4\Utils\CoreUtil;
use Civi\Test\Api4TestTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SearchAfformTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  use Api4TestTrait;

  public function setUpHeadless() {
    // Civi\Test has many helpers, like install(), uninstall(), sql(), and sqlFile().
    // See: https://docs.civicrm.org/dev/en/latest/testing/phpunit/#civitest
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform', 'org.civicrm.afform-mock'])
      ->apply();
  }

  public function tearDown(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    Afform::revert(FALSE)->addWhere('has_local', '=', TRUE)->execute();
    $this->conditionallyDeleteTestRecords();
    parent::tearDown();
  }

  /**
   * Test running a searchDisplay within an afform.
   */
  public function testRunWithAfform(): void {
    $search = SavedSearch::create(FALSE)
      ->setValues([
        'name' => 'TestContactEmailSearch',
        'label' => 'TestContactEmailSearch',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'display_name',
            'GROUP_CONCAT(DISTINCT Contact_Email_contact_id_01.email) AS GROUP_CONCAT_Contact_Email_contact_id_01_email',
            'YEAR(birth_date) AS YEAR_birth_date',
          ],
          'orderBy' => [],
          'where' => [],
          'groupBy' => ['id'],
          'join' => [
            [
              'Email AS Contact_Email_contact_id_01',
              'LEFT',
              ['id', '=', 'Contact_Email_contact_id_01.contact_id'],
            ],
          ],
          'having' => [],
        ],
      ])
      ->execute()->first();

    $display = SearchDisplay::create(FALSE)
      ->setValues([
        'name' => 'TestContactEmailDisplay',
        'label' => 'TestContactEmailDisplay',
        'saved_search_id.name' => 'TestContactEmailSearch',
        'type' => 'table',
        'settings' => [
          'limit' => 50,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
            [
              'key' => 'display_name',
              'label' => 'Display Name',
              'type' => 'field',
            ],
            [
              'key' => 'GROUP_CONCAT_Contact_Email_contact_id_01_email',
              'label' => 'Emails',
              'type' => 'field',
            ],
            [
              'key' => 'YEAR_birth_date',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
          ],
        ],
        'acl_bypass' => FALSE,
      ])
      ->execute()->first();

    $email = uniqid('tester@');

    Contact::create(FALSE)
      ->addValue('first_name', 'tester')
      ->addValue('last_name', 'AfformTest')
      ->addValue('source', 'afform_test')
      ->addValue('birth_date', '2020-01-01')
      ->addChain('emails', Email::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['email' => $email, 'location_type_id:name' => 'Home'])
        ->addRecord(['email' => $email, 'location_type_id:name' => 'Work'])
      )
      ->execute();

    Contact::create(FALSE)
      ->addValue('first_name', 'tester2')
      ->addValue('last_name', 'AfformTest')
      ->addValue('source', 'afform_test2')
      ->addValue('birth_date', '2010-01-01')
      ->addChain('emails', Email::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['email' => 'other@test.com', 'location_type_id:name' => 'Other'])
      )
      ->execute();

    Contact::create(FALSE)
      ->addValue('first_name', 'tester3')
      ->addValue('last_name', 'excluded from test')
      ->addValue('source', 'afform_test3')
      ->execute();

    $params = [
      'return' => 'page:1',
      'savedSearch' => $search['name'],
      'display' => $display['name'],
      'afform' => 'testContactEmailSearchForm',
    ];

    // Try a filter that is on the afform but not the search
    $params['filters'] = ['source' => 'afform_test2'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);

    // That same param will not work without the afform
    $params['filters'] = ['source' => 'afform_test2'];
    $result = civicrm_api4('SearchDisplay', 'run', ['afform' => NULL] + $params);
    $this->assertGreaterThan(1, $result->count());

    // Try a filter that is in neither afform nor search - it should not work
    $params['filters'] = ['first_name' => 'tester2'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertGreaterThan(1, $result->count());

    // For a filter with options, ensure labels are set
    $params['filters'] = ['contact_type' => ['Individual']];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertGreaterThan(1, $result->count());
    $this->assertEquals(['Individual'], $result->labels);

    // Note that filters add a wildcard so the value `afform_test` matches all 3 sample contacts;
    // But the Afform markup contains `filters="{last_name: 'AfformTest'}"` which only matches 2.
    $params['filters'] = ['source' => 'afform_test'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    // Filter by email address
    $params['filters'] = ['Contact_Email_contact_id_01.email' => $email];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);

    // Filter by YEAR(birth_date)
    $params['filters'] = [
      'YEAR_birth_date' => ['>=' => 2019],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
  }

  public function testRunMultipleSearchForm(): void {
    $email = uniqid('tester@');

    Contact::create(FALSE)
      ->addValue('first_name', 'tester')
      ->addValue('last_name', __FUNCTION__)
      ->addValue('source', 'afform_multi_test')
      ->addChain('emails', Email::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['email' => $email, 'location_type_id:name' => 'Home'])
        ->addRecord(['email' => $email, 'location_type_id:name' => 'Work'])
      )
      ->addChain('phones', Phone::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['phone' => '123-4567', 'location_type_id:name' => 'Home'])
        ->addRecord(['phone' => '234-5678', 'location_type_id:name' => 'Work'])
      )
      ->execute();

    Contact::create(FALSE)
      ->addValue('first_name', 'tester2')
      ->addValue('last_name', __FUNCTION__)
      ->addValue('source', 'afform_multi_test')
      ->addChain('emails', Email::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['email' => 'other@test.com', 'location_type_id:name' => 'Other'])
      )
      ->addChain('phones', Phone::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['phone' => '123-4567', 'location_type_id:name' => 'Home'])
        ->addRecord(['phone' => '234-5678', 'location_type_id:name' => 'Work'])
      )
      ->execute();

    // Decoy contact just to make sure we don't get false-positives
    Contact::create(FALSE)
      ->addValue('first_name', 'tester3')
      ->addValue('last_name', 'nobody')
      ->addValue('source', 'decoy')
      ->addChain('emails', Email::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['email' => $email, 'location_type_id:name' => 'Home'])
      )
      ->addChain('phones', Phone::save()
        ->addDefault('contact_id', '$id')
        ->addRecord(['phone' => '123-4567', 'location_type_id:name' => 'Home'])
        ->addRecord(['phone' => '234-5678', 'location_type_id:name' => 'Work'])
      )
      ->execute();

    $contactEmailSearch = SavedSearch::save(FALSE)
      ->addRecord([
        'name' => 'TestContactEmailSearch',
        'label' => 'TestContactEmailSearch',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'display_name',
            'GROUP_CONCAT(DISTINCT Contact_Email_contact_id_01.email) AS GROUP_CONCAT_Contact_Email_contact_id_01_email',
          ],
          'orderBy' => [],
          'where' => [
            ['contact_type:name', '=', 'Individual'],
          ],
          'groupBy' => ['id'],
          'join' => [
            [
              'Email AS Contact_Email_contact_id_01',
              'LEFT',
              ['id', '=', 'Contact_Email_contact_id_01.contact_id'],
            ],
          ],
          'having' => [],
        ],
      ])
      ->setMatch(['name'])
      ->execute()->first();

    $contactEmailDisplay = SearchDisplay::save(FALSE)
      ->addRecord([
        'name' => 'TestContactEmailDisplay',
        'label' => 'TestContactEmailDisplay',
        'saved_search_id.name' => 'TestContactEmailSearch',
        'type' => 'table',
        'settings' => [
          'limit' => 50,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
            [
              'key' => 'display_name',
              'label' => 'Display Name',
              'type' => 'field',
            ],
            [
              'key' => 'GROUP_CONCAT_Contact_Email_contact_id_01_email',
              'label' => 'Emails',
              'type' => 'field',
            ],
          ],
        ],
        'acl_bypass' => FALSE,
      ])
      ->setMatch(['name'])
      ->execute()->first();

    foreach (['Email', 'Phone'] as $entity) {
      SavedSearch::save(FALSE)
        ->addRecord([
          'name' => 'TestSearchFor' . $entity,
          'label' => 'TestSearchFor' . $entity,
          'api_entity' => $entity,
          'api_params' => [
            'version' => 4,
            'select' => [
              'id',
              'contact_id.display_name',
            ],
            'orderBy' => [],
            'where' => [],
            'groupBy' => [],
            'join' => [],
            'having' => [],
          ],
        ])
        ->setMatch(['name'])
        ->execute();
    }

    $params = [
      'return' => 'page:1',
      'display' => NULL,
      'afform' => 'testMultipleSearchForm',
    ];

    // This filter will not work because the search display is not within an <af-field>
    $params['savedSearch'] = 'TestSearchForPhone';
    $params['filters'] = ['location_type_id' => $this->getLocationTypeID('Home')];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    $params['savedSearch'] = 'TestSearchForEmail';
    $params['filters'] = ['location_type_id' => $this->getLocationTypeID('Home'), 'contact_id.display_name' => __FUNCTION__];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);

    // Email filter will not work because it's in the wrong fieldset on the form
    $params['filters'] = ['email' => $email, 'contact_id.display_name' => __FUNCTION__];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // No filters will work; they are in the fieldset belonging to the non-default display
    $params['savedSearch'] = 'TestContactEmailSearch';
    $params['filters'] = ['source' => 'afform_multi_test', 'Contact_Email_contact_id_01.location_type_id' => $this->getLocationTypeID('Home')];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertGreaterThanOrEqual(3, $result->count());

    // Now the filters will work because they are in the fieldset for this display
    $params['display'] = 'TestContactEmailDisplay';
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
  }

  /**
   * With the same display placed twice on a form, rows of one instance can be created and edited inline.
   */
  public function testInlineEditWithTwoInstances(): void {
    $contactIDs = [];
    foreach (['allowed_a', 'allowed_b'] as $source) {
      $contactIDs[$source] = $this->createTestRecord('Individual', ['first_name' => 'Original', 'last_name' => __FUNCTION__, 'source' => $source], $source)['id'];
    }
    SavedSearch::create(FALSE)
      ->setValues([
        'name' => 'TestTwoInstancesEdit',
        'label' => 'TestTwoInstancesEdit',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'source'],
          'where' => [['last_name', '=', __FUNCTION__]],
        ],
      ])
      ->addChain('display', SearchDisplay::create(FALSE)->setValues([
        'saved_search_id' => '$id',
        'name' => 'TestTwoInstancesEditDisplay',
        'label' => 'TestTwoInstancesEditDisplay',
        'type' => 'table',
        'acl_bypass' => TRUE,
        'settings' => [
          'editableRow' => ['create' => TRUE],
          'columns' => [['key' => 'first_name', 'label' => 'First Name', 'type' => 'field', 'editable' => TRUE]],
        ],
      ]))
      ->execute();
    $layout = '<div>'
      . '<crm-search-display-table search-name="TestTwoInstancesEdit" display-name="TestTwoInstancesEditDisplay" filters="{source: \'allowed_a\'}"></crm-search-display-table>'
      . '<crm-search-display-table search-name="TestTwoInstancesEdit" display-name="TestTwoInstancesEditDisplay" filters="{source: \'allowed_b\'}"></crm-search-display-table>'
      . '</div>';
    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'name' => 'testTwoInstancesEditForm',
        'title' => 'Two instances',
        'type' => 'search',
        'permission' => 'access CiviCRM',
        'layout' => $layout,
      ])
      ->execute();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];

    $params = [
      'savedSearch' => 'TestTwoInstancesEdit',
      'display' => 'TestTwoInstancesEditDisplay',
      'afform' => 'testTwoInstancesEditForm',
      'filters' => ['source' => 'allowed_a'],
    ];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params + ['values' => ['first_name' => 'Created']]);
    $this->assertSame(['Created'], array_column(array_column((array) $result, 'data'), 'first_name'));
    $created = Contact::get(FALSE)->addWhere('first_name', '=', 'Created')->execute()->single();
    $this->assertSame(['allowed_a', __FUNCTION__], [$created['source'], $created['last_name']]);

    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params + ['rowKey' => $contactIDs['allowed_a'], 'values' => ['first_name' => 'Edited']]);
    $this->assertSame(['Edited'], array_column(array_column((array) $result, 'data'), 'first_name'));
    $this->assertSame('Edited', Contact::get(FALSE)->addWhere('id', '=', $contactIDs['allowed_a'])->execute()->single()['first_name']);
  }

  /**
   * The acl_bypass of a display on a form applies only to the stored search and display, loaded by name.
   */
  public function testAclBypassRequiresStoredSearchAndDisplay(): void {
    $shownID = $this->createTestRecord('Individual', ['last_name' => __FUNCTION__, 'source' => 'shown'])['id'];
    $this->createTestRecord('Individual', ['last_name' => __FUNCTION__, 'source' => 'hidden']);
    $searchID = SavedSearch::create(FALSE)
      ->setValues([
        'name' => 'TestStoredBypass',
        'label' => 'TestStoredBypass',
        'api_entity' => 'Contact',
        'api_params' => ['version' => 4, 'select' => ['id'], 'where' => [['last_name', '=', __FUNCTION__], ['source', '=', 'shown']]],
      ])
      ->addChain('display', SearchDisplay::create(FALSE)->setValues([
        'saved_search_id' => '$id',
        'name' => 'TestStoredBypassDisplay',
        'label' => 'TestStoredBypassDisplay',
        'type' => 'table',
        'acl_bypass' => TRUE,
        'settings' => ['columns' => [['key' => 'id', 'label' => 'Id', 'type' => 'field']]],
      ]))
      ->execute()->first()['id'];
    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'name' => 'testStoredBypassForm',
        'title' => 'Stored bypass',
        'type' => 'search',
        'permission' => 'access CiviCRM',
        'layout' => '<crm-search-display-table search-name="TestStoredBypass" display-name="TestStoredBypassDisplay"></crm-search-display-table>',
      ])
      ->execute();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'manage own search_kit'];

    $forgedSearch = [
      'name' => 'TestStoredBypass',
      'api_entity' => 'Contact',
      'api_params' => ['version' => 4, 'select' => ['id'], 'where' => [['last_name', '=', __FUNCTION__]]],
    ];
    $forgedDisplay = [
      'name' => 'TestStoredBypassDisplay',
      'type' => 'table',
      'acl_bypass' => TRUE,
      'settings' => ['columns' => [['key' => 'id', 'label' => 'Id', 'type' => 'field']]],
    ];
    $cases = [
      'stored' => ['TestStoredBypass', 'TestStoredBypassDisplay'],
      'array search and display' => [$forgedSearch, $forgedDisplay],
      'array search with stored id' => [['id' => $searchID] + $forgedSearch, 'TestStoredBypassDisplay'],
    ];
    foreach ($cases as $case => [$savedSearch, $display]) {
      try {
        $result = civicrm_api4('SearchDisplay', 'run', [
          'return' => 'page:1',
          'savedSearch' => $savedSearch,
          'display' => $display,
          'afform' => 'testStoredBypassForm',
        ]);
        $ids = array_column(array_column((array) $result, 'data'), 'id');
      }
      catch (UnauthorizedException $e) {
        $ids = NULL;
      }
      if ($case === 'stored') {
        $this->assertSame([$shownID], $ids);
      }
      else {
        $this->assertNull($ids, "$case: request was not refused");
      }
    }
  }

  /**
   * With the same display placed twice on a form, a request cannot replace the
   * literal filter values from the markup with its own.
   */
  public function testLiteralFiltersWithTwoInstances(): void {
    foreach (['allowed_a', 'allowed_b', 'hidden'] as $source) {
      $this->createTestRecord('Individual', ['last_name' => __FUNCTION__, 'source' => $source], $source);
    }
    SavedSearch::create(FALSE)
      ->setValues([
        'name' => 'TestTwoInstances',
        'label' => 'TestTwoInstances',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'source'],
          'where' => [['last_name', '=', __FUNCTION__]],
        ],
      ])
      ->addChain('display', SearchDisplay::create(FALSE)->setValues([
        'saved_search_id' => '$id',
        'name' => 'TestTwoInstancesDisplay',
        'label' => 'TestTwoInstancesDisplay',
        'type' => 'table',
        'acl_bypass' => TRUE,
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [['key' => 'source', 'label' => 'Source', 'type' => 'field']],
        ],
      ]))
      ->execute();
    $layout = '<div>'
      . '<crm-search-display-table search-name="TestTwoInstances" display-name="TestTwoInstancesDisplay" filters="{source: \'allowed_a\'}"></crm-search-display-table>'
      . '<crm-search-display-table search-name="TestTwoInstances" display-name="TestTwoInstancesDisplay" filters="{source: \'allowed_b\'}"></crm-search-display-table>'
      . '</div>';
    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'name' => 'testTwoInstancesForm',
        'title' => 'Two instances',
        'type' => 'search',
        'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
        'layout' => $layout,
      ])
      ->execute();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [];

    $params = [
      'return' => 'page:1',
      'savedSearch' => 'TestTwoInstances',
      'display' => 'TestTwoInstancesDisplay',
      'afform' => 'testTwoInstancesForm',
    ];
    foreach (['allowed_a', 'allowed_b'] as $source) {
      $result = civicrm_api4('SearchDisplay', 'run', $params + ['filters' => ['source' => $source]]);
      $this->assertSame([$source], array_column(array_column((array) $result, 'data'), 'source'));
    }
    foreach ([['source' => 'hidden'], []] as $filters) {
      try {
        civicrm_api4('SearchDisplay', 'run', $params + ['filters' => $filters]);
        $this->fail('Expected the request to be refused');
      }
      catch (UnauthorizedException $e) {
        $this->assertStringContainsString('do not match any instance', $e->getMessage());
      }
    }
  }

  public static function instanceOrderProvider(): array {
    return ['broad instance first' => [TRUE], 'narrow instance first' => [FALSE]];
  }

  /**
   * With the same display placed twice, where one instance's literal filters
   * are a subset of the other's, each instance keeps its own filters.
   *
   * @dataProvider instanceOrderProvider
   */
  public function testLiteralFiltersWithSubsetInstance(bool $broadFirst): void {
    $contactIds = [];
    foreach (['wanted', 'other'] as $source) {
      $contactIds[$source] = $this->createTestRecord('Individual', ['last_name' => __FUNCTION__, 'first_name' => 'Fx', 'source' => $source])['id'];
    }
    SavedSearch::create(FALSE)
      ->setValues([
        'name' => 'TestSubsetInstance',
        'label' => 'TestSubsetInstance',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id'],
          'where' => [['last_name', '=', __FUNCTION__]],
        ],
      ])
      ->addChain('display', SearchDisplay::create(FALSE)->setValues([
        'saved_search_id' => '$id',
        'name' => 'TestSubsetInstanceDisplay',
        'label' => 'TestSubsetInstanceDisplay',
        'type' => 'table',
        'acl_bypass' => TRUE,
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [['key' => 'id', 'label' => 'Id', 'type' => 'field']],
        ],
      ]))
      ->execute();
    $broad = '<crm-search-display-table search-name="TestSubsetInstance" display-name="TestSubsetInstanceDisplay" filters="{first_name: \'Fx\'}"></crm-search-display-table>';
    $narrow = '<crm-search-display-table search-name="TestSubsetInstance" display-name="TestSubsetInstanceDisplay" filters="{first_name: \'Fx\', source: \'wanted\'}"></crm-search-display-table>';
    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'name' => 'testSubsetInstanceForm',
        'title' => 'Subset instance',
        'type' => 'search',
        'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
        'layout' => '<div>' . ($broadFirst ? $broad . $narrow : $narrow . $broad) . '</div>',
      ])
      ->execute();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [];

    $params = [
      'return' => 'page:1',
      'savedSearch' => 'TestSubsetInstance',
      'display' => 'TestSubsetInstanceDisplay',
      'afform' => 'testSubsetInstanceForm',
    ];
    $narrowRows = civicrm_api4('SearchDisplay', 'run', $params + ['filters' => ['first_name' => 'Fx', 'source' => 'wanted']]);
    $this->assertSame([$contactIds['wanted']], array_column((array) $narrowRows, 'key'));
    $broadRows = civicrm_api4('SearchDisplay', 'run', $params + ['filters' => ['first_name' => 'Fx']]);
    $this->assertCount(2, $broadRows);
  }

  public function testSearchReferencesToAfform(): void {
    $search = SavedSearch::save(FALSE)
      ->addRecord([
        'name' => 'TestSearchToDelete',
        'label' => 'TestSearchToDelete',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id'],
        ],
      ])
      ->setMatch(['name'])
      ->execute()->first();

    $display = SearchDisplay::save(FALSE)
      ->addRecord([
        'name' => 'TestDisplayToDelete',
        'label' => 'TestDisplayToDelete',
        'saved_search_id.name' => 'TestSearchToDelete',
        'type' => 'table',
        'settings' => [
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
          ],
        ],
        'acl_bypass' => FALSE,
      ])
      ->setMatch(['saved_search_id', 'name'])
      ->execute()->first();

    // The search should have one reference (its display)
    $refs = CoreUtil::getRefCount('SavedSearch', $search['id']);
    $this->assertCount(1, $refs);

    // The display should have zero references
    $refs = CoreUtil::getRefCount('SearchDisplay', $display['id']);
    $this->assertCount(0, $refs);

    Afform::create(FALSE)
      ->addValue('name', 'TestAfformToDelete')
      ->addValue('title', 'TestAfformToDelete')
      ->addValue('type', 'search')
      ->setLayoutFormat('html')
      ->addValue('layout', '<div><crm-search-display-table search-name="TestSearchToDelete" display-name="TestDisplayToDelete"></crm-search-display-table></div>')
      ->execute();

    $this->assertCount(1, Afform::get(FALSE)->addWhere('search_displays', 'CONTAINS', 'TestSearchToDelete.TestDisplayToDelete')->execute());

    // The search should now have two references (its display + Afform)
    $refs = CoreUtil::getRefCount('SavedSearch', $search['id']);
    $this->assertCount(2, $refs);

    // The display should now have one reference (the Afform)
    $refs = CoreUtil::getRefCount('SearchDisplay', $display['id']);
    $this->assertCount(1, $refs);
    $this->assertSame('Afform', $refs[0]['type']);

    // Create an afform that uses the search default display
    Afform::create(FALSE)
      ->addValue('name', 'TestAfformToDelete2')
      ->addValue('title', 'TestAfformToDelete2')
      ->addValue('type', 'search')
      ->setLayoutFormat('html')
      ->addValue('layout', '<div><crm-search-display-table search-name="TestSearchToDelete"></crm-search-display-table></div>')
      ->execute();

    $this->assertCount(1, Afform::get(FALSE)->addWhere('search_displays', 'CONTAINS', 'TestSearchToDelete')->execute());
    $this->assertCount(2, Afform::get(FALSE)->addWhere('name', 'CONTAINS', 'TestAfformToDelete')->execute());

    // The search should now have three references (its display + 2 Afforms)
    $refs = CoreUtil::getRefCount('SavedSearch', $search['id']);
    $this->assertCount(2, $refs);
    $this->assertSame(2, array_column($refs, 'count', 'type')['Afform']);

    // The display should still have one reference (the Afform)
    $refs = CoreUtil::getRefCount('SearchDisplay', $display['id']);
    $this->assertCount(1, $refs);
    $this->assertSame('Afform', $refs[0]['type']);

    SearchDisplay::delete(FALSE)
      ->addWhere('name', '=', 'TestDisplayToDelete')
      ->execute();

    $this->assertCount(1, Afform::get(FALSE)->addWhere('name', 'CONTAINS', 'TestAfformToDelete')->execute());

    SavedSearch::delete(FALSE)
      ->addWhere('name', '=', 'TestSearchToDelete')
      ->execute();

    $this->assertCount(0, Afform::get(FALSE)->addWhere('search_displays', 'CONTAINS', 'TestSearchToDelete.TestDisplayToDelete')->execute());
    $this->assertCount(0, Afform::get(FALSE)->addWhere('name', 'CONTAINS', 'TestAfformToDelete')->execute());
  }

  public function testDisplaysSharingSameFieldset(): void {
    OptionGroup::save(FALSE)
      ->addRecord([
        'title' => 'search_test_options',
      ])
      ->setMatch(['title'])
      ->execute();
    OptionValue::save(FALSE)
      ->setDefaults(['option_group_id.name' => 'search_test_options'])
      ->addRecord([
        'label' => 'option_a',
        'value' => 'a',
      ])
      ->addRecord([
        'label' => 'option_b',
        'value' => 'b',
      ])
      ->addRecord([
        'label' => 'option_c',
        'value' => 'c',
        'is_active' => FALSE,
      ])
      ->setMatch(['name', 'option_group_id'])
      ->execute();

    $search = SavedSearch::save(FALSE)
      ->addRecord([
        'name' => 'testDisplaysSharingSameFieldset',
        'label' => 'testDisplaysSharingSameFieldset',
        'api_entity' => 'OptionValue',
        'api_params' => [
          'version' => 4,
          'select' => ['value'],
        ],
      ])
      ->setMatch(['name'])
      ->execute()->first();

    $display = SearchDisplay::save(FALSE)
      ->addRecord([
        'name' => 'testDisplaysSharingSameFieldset',
        'label' => 'testDisplaysSharingSameFieldset',
        'saved_search_id.name' => 'testDisplaysSharingSameFieldset',
        'type' => 'table',
        'settings' => [
          'columns' => [
            [
              'key' => 'value',
              'type' => 'field',
            ],
          ],
        ],
        'acl_bypass' => FALSE,
      ])
      ->setMatch(['saved_search_id', 'name'])
      ->execute()->first();

    $baseParams = [
      'return' => 'page:1',
      'savedSearch' => $search['name'],
      'display' => $display['name'],
      'afform' => 'testDisplaysSharingSameFieldset',
      'filters' => ['option_group_id:name' => 'search_test_options'],
    ];

    // Afform has 2 copies of the same display, with different values for the filter is_active
    // This should allow the is_active filters to be set in the params
    $params = $baseParams;
    $params['filters']['is_active'] = TRUE;
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    $params = $baseParams;
    $params['filters']['is_active'] = FALSE;
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertSame('c', $result[0]['columns'][0]['val']);

    // Because the 2 displays share a fieldset, the filter field should work on both
    $params = $baseParams;
    $params['filters']['is_active'] = TRUE;
    $params['filters']['label'] = 'b';
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertSame('b', $result[0]['columns'][0]['val']);

    $params = $baseParams;
    $params['filters']['is_active'] = FALSE;
    $params['filters']['label'] = 'b';
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(0, $result);
  }

  public function testRunWithJoinFilters(): void {
    $lastName = uniqid();

    $this->createTestRecord('SavedSearch', [
      'name' => 'Contacts_and_activities',
      'label' => 'Contacts and activities',
      'form_values' => [
        'join' => [
          'Contact_ActivityContact_Activity_01' => 'The Activities',
        ],
      ],
      'api_entity' => 'Individual',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'sort_name',
          'Contact_ActivityContact_Activity_01.subject',
        ],
        'orderBy' => [],
        'where' => [
          ['last_name', '=', $lastName],
        ],
        'groupBy' => [],
        'join' => [
          [
            'Activity AS Contact_ActivityContact_Activity_01',
            'LEFT',
            'ActivityContact',
            ['id', '=', 'Contact_ActivityContact_Activity_01.contact_id'],
            ['Contact_ActivityContact_Activity_01.record_type_id:name', '=', '"Activity Source"'],
          ],
        ],
        'having' => [],
      ],
    ]);

    $markupWithJoinClause = <<<HTML
      <div af-fieldset="">
        <af-field name="Contact_ActivityContact_Activity_01.status_id" defn="{input_attrs: {multiple: true}, join_clause: 'Contact_ActivityContact_Activity_01'}" />
        <af-field name="Contact_ActivityContact_Activity_01.subject" defn="{join_clause: 'Contact_ActivityContact_Activity_01'}" />
        <af-field name="Contact_ActivityContact_Activity_01.activity_date_time" defn="{search_range: true, join_clause: 'Contact_ActivityContact_Activity_01'}" />
        <crm-search-display-table search-name="Contacts_and_activities" display-name=""></crm-search-display-table>
      </div>
      HTML;

    $markupWithoutJoinClause = <<<HTML
      <div af-fieldset="">
        <af-field name="Contact_ActivityContact_Activity_01.status_id" defn="{input_attrs: {multiple: true}, join_clause: ''}" />
        <af-field name="Contact_ActivityContact_Activity_01.subject" />
        <crm-search-display-table search-name="Contacts_and_activities" display-name=""></crm-search-display-table>
      </div>
      HTML;

    Afform::create(FALSE)
      ->addValue('name', 'TestAfformWithSearch')
      ->addValue('title', 'TestAfformWithSearch')
      ->setLayoutFormat('html')
      ->addValue('layout', $markupWithJoinClause)
      ->execute();

    $cid = $this->saveTestRecords('Individual', [
      'records' => 5,
      'defaults' => ['last_name' => $lastName],
    ])->column('id');

    $this->saveTestRecords('Activity', [
      'records' => [
        ['source_contact_id' => $cid[0], 'status_id' => 1, 'subject' => 'Activity 1', 'activity_date_time' => '2024-06-01 10:00:00'],
        ['source_contact_id' => $cid[1], 'status_id' => 2, 'subject' => 'Activity 2', 'activity_date_time' => '2025-06-01 10:00:00'],
        ['source_contact_id' => $cid[2], 'status_id' => 2, 'subject' => 'Activity 3', 'activity_date_time' => '2026-06-01 10:00:00'],
      ],
    ]);

    $params = [
      'return' => 'page:1',
      'savedSearch' => 'Contacts_and_activities',
      'afform' => 'TestAfformWithSearch',
      'filters' => [],
      'sort' => [['id', 'ASC']],
      'debug' => TRUE,
    ];

    // Test with join clause: status_id filter
    $params['filters'] = ['Contact_ActivityContact_Activity_01.status_id' => [2]];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(5, $result);
    $this->assertNull($result[0]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame('Activity 2', $result[1]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame('Activity 3', $result[2]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertNull($result[3]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertNull($result[4]['data']['Contact_ActivityContact_Activity_01.subject']);

    // Test with join clause: subject filter and date range
    $activity2Filters = [
      ['Contact_ActivityContact_Activity_01.subject' => 'Activity 2'],
      ['Contact_ActivityContact_Activity_01.activity_date_time' => ['>=' => '2025-01-01 00:00:00', '<=' => '2025-12-31 23:59:59']],
    ];
    foreach ($activity2Filters as $filters) {
      $params['filters'] = $filters;
      $result = civicrm_api4('SearchDisplay', 'run', $params);
      $this->assertCount(5, $result);
      $this->assertNull($result[0]['data']['Contact_ActivityContact_Activity_01.subject']);
      $this->assertSame('Activity 2', $result[1]['data']['Contact_ActivityContact_Activity_01.subject']);
      $this->assertNull($result[2]['data']['Contact_ActivityContact_Activity_01.subject']);
      $this->assertNull($result[3]['data']['Contact_ActivityContact_Activity_01.subject']);
      $this->assertNull($result[4]['data']['Contact_ActivityContact_Activity_01.subject']);
    }

    Afform::update(FALSE)
      ->addWhere('name', '=', 'TestAfformWithSearch')
      ->addValue('layout', $markupWithoutJoinClause)
      ->execute();

    // Test without join clause: status_id filter
    $params['filters'] = ['Contact_ActivityContact_Activity_01.status_id' => [2]];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertSame('Activity 2', $result[0]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame('Activity 3', $result[1]['data']['Contact_ActivityContact_Activity_01.subject']);
  }

  /**
   * Test that a search display in an Afform with joined entities works for a user
   * with limited permissions (e.g. 'view all contacts') without throwing
   * authorization errors for Entity::getActions or omitting joined info.
   */
  public function testLockedDownSearchWithJoinedInfo(): void {
    $contact = $this->createTestRecord('Individual', [
      'first_name' => 'Alice',
      'last_name' => 'Wonderland',
    ]);
    $this->createTestRecord('Address', [
      'contact_id' => $contact['id'],
      'street_address' => '123 Rabbit Hole',
    ]);
    $this->createTestRecord('Phone', [
      'contact_id' => $contact['id'],
      'phone' => '555-1234',
    ]);
    $this->createTestRecord('Email', [
      'contact_id' => $contact['id'],
      'email' => 'alice@wonderland.org',
    ]);

    $this->createTestRecord('SavedSearch', [
      'name' => 'Locked_Down_Search',
      'label' => 'Locked Down Search',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'display_name',
          'Contact_Address_contact_id_01.street_address',
          'Contact_Phone_contact_id_01.phone',
          'Contact_Email_contact_id_01.email',
        ],
        'where' => [
          ['id', '=', $contact['id']],
        ],
        'join' => [
          [
            'Address AS Contact_Address_contact_id_01',
            'LEFT',
            ['id', '=', 'Contact_Address_contact_id_01.contact_id'],
          ],
          [
            'Phone AS Contact_Phone_contact_id_01',
            'LEFT',
            ['id', '=', 'Contact_Phone_contact_id_01.contact_id'],
          ],
          [
            'Email AS Contact_Email_contact_id_01',
            'LEFT',
            ['id', '=', 'Contact_Email_contact_id_01.contact_id'],
          ],
        ],
      ],
    ]);

    $this->createTestRecord('SearchDisplay', [
      'name' => 'Locked_Down_Display',
      'label' => 'Locked Down Display',
      'saved_search_id.name' => 'Locked_Down_Search',
      'type' => 'table',
      'settings' => [
        'columns' => [
          [
            'key' => 'display_name',
            'label' => 'Display Name',
            'type' => 'field',
          ],
          [
            'key' => 'Contact_Address_contact_id_01.street_address',
            'label' => 'Street Address',
            'type' => 'field',
          ],
          [
            'key' => 'Contact_Phone_contact_id_01.phone',
            'label' => 'Phone',
            'type' => 'field',
          ],
          [
            'key' => 'Contact_Email_contact_id_01.email',
            'label' => 'Email',
            'type' => 'field',
          ],
        ],
      ],
      'acl_bypass' => FALSE,
    ]);

    $markup = <<<HTML
      <div af-fieldset="">
        <af-field name="display_name" />
        <crm-search-display-table search-name="Locked_Down_Search" display-name="Locked_Down_Display"></crm-search-display-table>
      </div>
      HTML;

    Afform::create(FALSE)
      ->addValue('name', 'Locked_Down_Afform')
      ->addValue('title', 'Locked Down Afform')
      ->setLayoutFormat('html')
      ->addValue('layout', $markup)
      ->execute();

    $logFile = \CRM_Core_Error::generateLogFileName('');
    $logBefore = file_exists($logFile) ? file_get_contents($logFile) : '';

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['view all contacts'];

    $result = civicrm_api4('SearchDisplay', 'run', [
      'return' => 'page:1',
      'savedSearch' => 'Locked_Down_Search',
      'display' => 'Locked_Down_Display',
      'afform' => 'Locked_Down_Afform',
    ]);

    $logAfter = file_get_contents($logFile);
    $newLogs = substr($logAfter, strlen($logBefore));

    $this->assertStringNotContainsString('API4 Request Authorization failed: Address::getActions', $newLogs);
    $this->assertStringNotContainsString('API4 Request Authorization failed: Phone::getActions', $newLogs);
    $this->assertStringNotContainsString('API4 Request Authorization failed: Email::getActions', $newLogs);

    $this->assertCount(1, $result);
    $this->assertSame('Alice Wonderland', $result[0]['data']['display_name']);
    $this->assertSame('123 Rabbit Hole', $result[0]['data']['Contact_Address_contact_id_01.street_address']);
    $this->assertSame('555-1234', $result[0]['data']['Contact_Phone_contact_id_01.phone']);
    $this->assertSame('alice@wonderland.org', $result[0]['data']['Contact_Email_contact_id_01.email']);
  }

  public function testFacetCounts(): void {
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Individual',
      'name' => 'Facets',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'Facets',
      'label' => 'Favourite color',
      'name' => 'color',
      'html_type' => 'Select',
      'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'Facets',
      'label' => 'Field of study',
      'name' => 'field',
      'html_type' => 'Radio',
      'option_values' => [1 => 'Geometry', 2 => 'Algebra', 3 => 'Calculus'],
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'Facets',
      'label' => 'Favourite primes',
      'name' => 'primes',
      'html_type' => 'CheckBox',
      'serialize' => \CRM_Core_DAO::SERIALIZE_JSON,
      'option_values' => [2 => 'Two', 3 => 'Three', 5 => 'Five', 7 => 'Seven'],
    ]);

    $contactIds = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'Alicia', 'last_name' => 'A', 'do_not_mail' => TRUE, 'do_not_phone' => TRUE, 'Facets.color' => 'r', 'Facets.field' => 1, 'Facets.primes' => [2, 3]],
        // indistinguishable on facet values to ensure grouping is working
        ['first_name' => 'Alice', 'last_name' => 'A', 'do_not_mail' => TRUE, 'do_not_phone' => TRUE, 'Facets.color' => 'r', 'Facets.field' => 1, 'Facets.primes' => [2, 3]],
        ['first_name' => 'Alex', 'last_name' => 'A', 'do_not_mail' => FALSE, 'Facets.color' => 'r', 'Facets.field' => 3, 'Facets.primes' => [5, 7]],
        ['first_name' => 'Arnold', 'last_name' => 'A', 'do_not_mail' => FALSE, 'Facets.color' => 'g', 'Facets.field' => 1, 'Facets.primes' => [5]],
        ['first_name' => 'Ali', 'last_name' => 'A', 'do_not_mail' => FALSE, 'Facets.color' => 'g', 'Facets.field' => 2, 'Facets.primes' => [5]],
        // should be ignored based on SavedSearch filter
        ['first_name' => 'Alec', 'last_name' => 'A', 'do_not_trade' => TRUE, 'Facets.color' => 'b', 'Facets.field' => 2, 'Facets.primes' => [5]],
      ],
    ])->column('id');

    $this->saveTestRecords('Email', [
      'records' => [
        // some contacts have 2 emails, some have 1, some have none
        ['contact_id' => $contactIds[0], 'email' => 'one@one.com'],
        ['contact_id' => $contactIds[0], 'email' => 'two@one.com'],
        ['contact_id' => $contactIds[1], 'email' => 'one@two.com'],
        ['contact_id' => $contactIds[2], 'email' => 'one@three.com'],
      ],
    ]);

    $this->createTestRecord('SavedSearch', [
      'name' => 'facetTestSearch',
      'label' => 'facetTestSearch',
      'api_entity' => 'Individual',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'first_name',
          'COUNT(Contact_Email_contact_id_01.id) AS email_count',
        ],
        // ensure group bys dont break totals
        'join' => [
          [
            'Email AS Contact_Email_contact_id_01',
            'LEFT',
            [
              'id',
              '=',
              'Contact_Email_contact_id_01.contact_id',
            ],
          ],
        ],
        'groupBy' => ['id'],
        'where' => [
          ['id', 'IN', $contactIds],
          ['do_not_trade', '=', FALSE],
        ],
      ],
    ]);
    $this->createTestRecord('SearchDisplay', [
      'name' => 'facetTestDisplay',
      'label' => 'facetTestDisplay',
      'saved_search_id.name' => 'facetTestSearch',
      'type' => 'table',
      'settings' => [
        'description' => NULL,
        // facets should not be trimmed by limit
        'limit' => 3,
        'pager' => [],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'first_name',
            'label' => 'First Name',
            'sortable' => TRUE,
          ],

          [
            'type' => 'field',
            'key' => 'email_count',
            'label' => 'Email Count',
            'sortable' => TRUE,
          ],
        ],
      ],
    ]);
    // cannot create with test record because Afform.delete does not
    // exist?
    \Civi\Api4\Afform::save(FALSE)
      ->setRecords([
        [
          'name' => 'afformFacetSearch',
          'type' => 'search',
          'layout' => <<<HTML
            <div af-fieldset>
              <af-field name="first_name"></af-field>
              <af-field name="do_not_phone" ></af-field>
              <af-field name="do_not_mail" defn="{show_counts: true}"></af-field>
              <af-field name="Facets.color" defn="{show_counts: true}"></af-field>
              <af-field name="Facets.field" defn="{show_counts: true}"></af-field>
              <af-field name="Facets.primes" defn="{show_counts: true}"></af-field>
              <af-field name="email_count" ></af-field>

              <crm-search-display-table search-name="facetTestSearch" display-name="facetTestDisplay"></crm-search-display-table>
            </af-fieldset>
          HTML,
        ],
      ])->execute();

    $runFacetCountWithFilters = fn ($filters) =>  (array) SearchDisplay::run(FALSE)
      ->setReturn('facet_counts')
      ->setAfform('afformFacetSearch')
      ->setSavedSearch('facetTestSearch')
      ->setDisplay('facetTestDisplay')
      ->setFilters($filters)
      ->execute();

    // with no other filters
    $counts = $runFacetCountWithFilters([]);

    $this->assertSame($counts['do_not_mail']['true'], 2);
    $this->assertSame($counts['do_not_mail']['false'], 3);
    $this->assertSame($counts['Facets.color']['"r"'], 3);
    $this->assertSame($counts['Facets.color']['"g"'], 2);
    // no rows => not in the result
    $this->assertFalse(isset($counts['Facets.color']['"b"']));

    $this->assertSame($counts['Facets.field']['"1"'], 3);
    $this->assertSame($counts['Facets.field']['"2"'], 1);
    $this->assertSame($counts['Facets.field']['"3"'], 1);

    // counts work for serialized field
    $this->assertSame($counts['Facets.primes']['"2"'], 2);
    $this->assertSame($counts['Facets.primes']['"3"'], 2);
    $this->assertSame($counts['Facets.primes']['"5"'], 3);
    $this->assertSame($counts['Facets.primes']['"7"'], 1);

    // enter value in a text filter - Arnold no longer matches
    $counts = $runFacetCountWithFilters(['first_name' => 'Al']);
    $this->assertSame($counts['do_not_mail']['true'], 2);
    $this->assertSame($counts['do_not_mail']['false'], 2);
    $this->assertSame($counts['Facets.primes']['"5"'], 2);
    $this->assertSame($counts['Facets.primes']['"7"'], 1);

    // select a non-facet option, Alicia and Alice no longer match
    $counts = $runFacetCountWithFilters(['do_not_phone' => FALSE]);
    $this->assertFalse(isset($counts['do_not_mail']['true']));
    $this->assertSame($counts['do_not_mail']['false'], 3);
    $this->assertFalse(isset($counts['Facets.primes']['"2"']));
    $this->assertSame($counts['Facets.primes']['"5"'], 3);

    // select an options on a facet field
    $counts = $runFacetCountWithFilters(['Facets.field' => 1]);
    // for the selected facet field, the filter is ignored (or all options
    // except selected would be null - so these numbers match the first test)
    $this->assertSame($counts['Facets.field']['"1"'], 3);
    $this->assertSame($counts['Facets.field']['"2"'], 1);
    $this->assertSame($counts['Facets.field']['"3"'], 1);
    // calcs must work differently under the hood on other facets
    $this->assertSame($counts['do_not_mail']['true'], 2);
    $this->assertSame($counts['do_not_mail']['false'], 1);
    $this->assertSame($counts['Facets.primes']['"2"'], 2);
    $this->assertSame($counts['Facets.primes']['"3"'], 2);
    $this->assertSame($counts['Facets.primes']['"5"'], 1);

    // select multiple options on facet field
    $counts = $runFacetCountWithFilters(['Facets.field' => [1, 2]]);
    // for the selected facet field still ignored
    $this->assertSame($counts['Facets.field']['"1"'], 3);
    $this->assertSame($counts['Facets.field']['"2"'], 1);
    $this->assertSame($counts['Facets.field']['"3"'], 1);
    // calcs must work differently under the hood on other facets
    $this->assertSame($counts['do_not_mail']['true'], 2);
    $this->assertSame($counts['do_not_mail']['false'], 2);
    $this->assertSame($counts['Facets.primes']['"2"'], 2);
    $this->assertSame($counts['Facets.primes']['"3"'], 2);
    $this->assertSame($counts['Facets.primes']['"5"'], 2);

    // select options on a serialized facet field
    $counts = $runFacetCountWithFilters(['Facets.primes' => [5, 7]]);
    // selected field ignored
    $this->assertSame($counts['Facets.primes']['"2"'], 2);
    $this->assertSame($counts['Facets.primes']['"3"'], 2);
    $this->assertSame($counts['Facets.primes']['"5"'], 3);
    $this->assertSame($counts['Facets.primes']['"7"'], 1);
    // calculating other facets still works
    $this->assertFalse(isset($counts['do_not_mail']['true']));
    $this->assertSame($counts['do_not_mail']['false'], 3);
    $this->assertSame($counts['Facets.color']['"r"'], 1);
    $this->assertSame($counts['Facets.color']['"g"'], 2);

    // add a having filter
    $counts = $runFacetCountWithFilters(['email_count' => 1]);
    $this->assertSame($counts['do_not_mail']['true'], 1);
    $this->assertSame($counts['do_not_mail']['false'], 1);
    $this->assertSame($counts['Facets.color']['"r"'], 2);
    $this->assertSame($counts['Facets.primes']['"2"'], 1);
    $this->assertSame($counts['Facets.primes']['"3"'], 1);
    $this->assertSame($counts['Facets.primes']['"5"'], 1);
    $this->assertSame($counts['Facets.primes']['"7"'], 1);
  }

}
