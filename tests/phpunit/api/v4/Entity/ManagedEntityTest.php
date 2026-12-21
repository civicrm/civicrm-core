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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

namespace api\v4\Entity;

use Civi\Api4\ACL;
use Civi\Api4\Contact;
use Civi\Api4\Domain;
use Civi\Api4\Group;
use Civi\Api4\Job;
use Civi\Api4\Managed;
use Civi\Api4\Navigation;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;
use Civi\Api4\SavedSearch;
use Civi\Core\HookInterface;
use Civi\Test\TransactionalInterface;
use CRM_Core_ManagedEntities;
use CRM_Core_Module;
use CRM_Utils_System;
use api\v4\Api4TestBase;

/**
 * @group headless
 */
class ManagedEntityTest extends Api4TestBase implements TransactionalInterface, HookInterface {

  /**
   * @var array[]
   */
  private $_managedEntities = [];

  public function setUp(): void {
    $this->_managedEntities = [];
    // Ensure exceptions get thrown
    \Civi::settings()->set('debug_enabled', TRUE);
    parent::setUp();
  }

  public function tearDown(): void {
    \Civi::settings()->revert('debug_enabled');
    // Disable multisite
    \Civi::settings()->revert('multisite_is_enabled');
    parent::tearDown();
  }

  public function hook_civicrm_managed(array &$entities): void {
    $entities = array_merge($entities, $this->_managedEntities);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testGetFields(): void {
    $fields = SavedSearch::getFields(FALSE)
      ->addWhere('type', '=', 'Extra')
      ->setLoadOptions(TRUE)
      ->execute()->indexBy('name');

    $this->assertSame('Boolean', $fields['has_base']['data_type']);
    // If this core extension ever goes away or gets renamed, just pick a different one here
    $this->assertArrayHasKey('org.civicrm.flexmailer', $fields['base_module']['options']);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testRevertSavedSearch(): void {
    $originalState = [
      'name' => 'TestManagedSavedSearch',
      'label' => 'Test Saved Search',
      'description' => 'Original state',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id'],
        'orderBy' => ['id', 'ASC'],
      ],
    ];
    $this->_managedEntities[] = [
      'module' => 'civicrm',
      'name' => 'testSavedSearch',
      'entity' => 'SavedSearch',
      'cleanup' => 'never',
      'update' => 'never',
      'params' => [
        'version' => 4,
        'values' => $originalState,
      ],
    ];

    Managed::reconcile(FALSE)->addModule('civicrm')->execute();

    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestManagedSavedSearch'], ['*', 'local_modified_date']);
    foreach ($originalState as $fieldName => $originalValue) {
      $this->assertEquals($originalValue, $search[$fieldName]);
    }
    $this->assertNull($search['expires_date']);
    $this->assertNull($search['local_modified_date']);

    SavedSearch::update(FALSE)
      ->addValue('id', $search['id'])
      ->addValue('description', 'Altered state')
      ->addValue('expires_date', 'now + 1 year')
      ->execute();

    $time = $this->getCurrentTimestamp();
    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestManagedSavedSearch'], ['*', 'has_base', 'base_module', 'local_modified_date']);
    $this->assertSame('Altered state', $search['description']);
    // Check calculated fields
    $this->assertTrue($search['has_base']);
    $this->assertSame('civicrm', $search['base_module']);
    // local_modified_date should reflect the update just made
    $this->assertGreaterThanOrEqual($time, $search['local_modified_date']);
    $this->assertLessThanOrEqual($this->getCurrentTimestamp(), $search['local_modified_date']);
    $this->assertGreaterThan($time, $search['expires_date']);

    SavedSearch::revert(FALSE)
      ->addWhere('name', '=', 'TestManagedSavedSearch')
      ->execute();

    // Entity should be revered to original state
    $result = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestManagedSavedSearch')
      ->addSelect('*', 'has_base', 'base_module', 'local_modified_date')
      ->execute();
    $search = $result->single();
    foreach ($originalState as $fieldName => $originalValue) {
      $this->assertEquals($originalValue, $search[$fieldName]);
    }
    $this->assertNull($search['expires_date']);
    // Check calculated fields
    $this->assertTrue($search['has_base']);
    $this->assertSame('civicrm', $search['base_module']);
    // local_modified_date should be reset by the revert action
    $this->assertNull($search['local_modified_date']);

    // Check calculated fields for a non-managed entity - they should be empty
    $newName = 'search name';
    SavedSearch::create(FALSE)
      ->addValue('name', $newName)
      ->addValue('label', 'Whatever')
      ->execute();
    $search = $this->getTestRecord('SavedSearch', ['name' => $newName], ['label', 'has_base', 'base_module', 'local_modified_date']);
    $this->assertSame('Whatever', $search['label']);
    // Check calculated fields
    $this->assertNull($search['base_module']);
    $this->assertFalse($search['has_base']);
    $this->assertNull($search['local_modified_date']);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testAutoUpdateSearch(): void {
    $autoUpdateSearch = [
      'module' => 'civicrm',
      'name' => 'testAutoUpdate',
      'entity' => 'SavedSearch',
      'cleanup' => 'unused',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'TestAutoUpdateSavedSearch',
          'label' => 'Test AutoUpdate Search',
          'description' => 'Original state',
          'api_entity' => 'Email',
          'api_params' => [
            'version' => 4,
            'select' => ['id'],
            'orderBy' => ['id', 'ASC'],
          ],
        ],
      ],
    ];
    // Add managed search
    $this->_managedEntities[] = $autoUpdateSearch;
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestAutoUpdateSavedSearch'], ['description', 'local_modified_date']);
    $this->assertSame('Original state', $search['description']);
    $this->assertNull($search['local_modified_date']);

    // Remove managed search
    $this->_managedEntities = [];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Because the search has no displays, it will be deleted (cleanup = unused)
    $search = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->execute();
    $this->assertCount(0, $search);

    // Restore managed entity
    $this->_managedEntities = [$autoUpdateSearch];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Entity should be restored
    $result = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->addSelect('description', 'has_base', 'base_module', 'local_modified_date')
      ->execute();
    $search = $result->single();
    $this->assertSame('Original state', $search['description']);
    // Check calculated fields
    $this->assertTrue($search['has_base']);
    $this->assertSame('civicrm', $search['base_module']);
    $this->assertNull($search['local_modified_date']);

    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestAutoUpdateSavedSearch'], ['description', 'local_modified_date']);
    $this->assertSame('Original state', $search['description']);
    $this->assertNull($search['local_modified_date']);

    // Update packaged version
    $autoUpdateSearch['params']['values']['description'] = 'New packaged state';
    $this->_managedEntities = [$autoUpdateSearch];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Because the entity was not modified, it will be updated to match the new packaged version
    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestAutoUpdateSavedSearch'], ['description', 'local_modified_date']);
    $this->assertSame('New packaged state', $search['description']);
    $this->assertNull($search['local_modified_date']);

    // Update local
    SavedSearch::update(FALSE)
      ->addValue('id', $search['id'])
      ->addValue('description', 'Altered state')
      ->execute();

    // Update packaged version
    $autoUpdateSearch['params']['values']['description'] = 'Newer packaged state';
    $this->_managedEntities = [$autoUpdateSearch];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Because the entity was  modified, it will not be updated
    $search = $this->getTestRecord('SavedSearch', ['name' => 'TestAutoUpdateSavedSearch'], ['description', 'local_modified_date']);
    $this->assertSame('Altered state', $search['description']);
    $this->assertNotNull($search['local_modified_date']);

    SavedSearch::revert(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->execute();

    // Entity should be revered to newer packaged state
    $result = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->addSelect('description', 'has_base', 'base_module', 'local_modified_date')
      ->execute();
    $search = $result->single();
    $this->assertSame('Newer packaged state', $search['description']);
    // Check calculated fields
    $this->assertTrue($search['has_base']);
    $this->assertSame('civicrm', $search['base_module']);
    // local_modified_date should be reset by the revert action
    $this->assertNull($search['local_modified_date']);

    // Delete by user
    SavedSearch::delete(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->execute();
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Because update policy is 'unmodified' the search won't be re-created
    $search = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->execute();
    $this->assertCount(0, $search);

    // But the managed record is still hanging around with a null entity_id
    $managed = Managed::get(FALSE)
      ->addWhere('name', '=', 'testAutoUpdate')
      ->addWhere('module', '=', 'civicrm')
      ->execute();
    $this->assertCount(1, $managed);
    $this->assertNull($managed[0]['entity_id']);
    $managedId = $managed[0]['id'];

    // Change update policy to 'always'
    $autoUpdateSearch['update'] = 'always';
    $this->_managedEntities = [$autoUpdateSearch];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // Because update policy is 'always' the search will be re-created
    $search = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestAutoUpdateSavedSearch')
      ->execute();
    $this->assertCount(1, $search);

    // But the managed record is still hanging around with a null id
    $managed = Managed::get(FALSE)
      ->addWhere('name', '=', 'testAutoUpdate')
      ->addWhere('module', '=', 'civicrm')
      ->execute();
    $this->assertCount(1, $managed);
    $this->assertEquals($search[0]['id'], $managed[0]['entity_id']);
    $this->assertEquals($managedId, $managed[0]['id']);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testOptionGroupAndValues(): void {
    $optionGroup = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionGroup',
      'entity' => 'OptionGroup',
      'cleanup' => 'unused',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'testManagedOptionGroup',
          'title' => 'Test Managed Option Group',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_locked' => FALSE,
        ],
      ],
    ];
    $optionValue1 = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionValue1',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id.name' => 'testManagedOptionGroup',
          'value' => 1,
          'label' => 'Option Value 1',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_reserved' => FALSE,
          'weight' => 1,
          'is_default' => 1,
          'domain_id' => NULL,
          'icon' => 'fa-test',
        ],
      ],
    ];
    $this->_managedEntities[] = $optionGroup;
    $this->_managedEntities[] = $optionValue1;
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $values = OptionValue::get(FALSE)
      ->addSelect('*', 'local_modified_date', 'has_base')
      ->addWhere('option_group_id.name', '=', 'testManagedOptionGroup')
      ->execute();

    $this->assertCount(1, $values);
    $this->assertSame('Option Value 1', $values[0]['label']);
    $this->assertNull($values[0]['local_modified_date']);
    $this->assertTrue($values[0]['has_base']);

    // Update option 1, now it should have a local_modified_date
    // And the new label should persist after a reconcile
    OptionValue::update(FALSE)
      ->addWhere('id', '=', $values[0]['id'])
      ->addValue('label', '1 New Label')
      ->execute();

    $optionValue2 = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionValue2',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id.name' => 'testManagedOptionGroup',
          'value' => 2,
          'label' => 'Option Value 2',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_reserved' => FALSE,
          'weight' => 2,
          'icon' => 'fa-test',
        ],
      ],
    ];
    $this->_managedEntities[] = $optionValue2;

    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $values = OptionValue::get(FALSE)
      ->addWhere('option_group_id.name', '=', 'testManagedOptionGroup')
      ->addSelect('*', 'local_modified_date', 'has_base')
      ->addOrderBy('weight')
      ->execute();

    $this->assertCount(2, $values);
    $this->assertSame('1 New Label', $values[0]['label']);
    $this->assertNotNull($values[0]['local_modified_date']);
    $this->assertTrue($values[0]['has_base']);
    $this->assertSame('Option Value 2', $values[1]['label']);
    $this->assertNull($values[1]['local_modified_date']);
    $this->assertTrue($values[1]['has_base']);

    $this->_managedEntities = [];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $this->assertCount(0, OptionValue::get(FALSE)->addWhere('id', 'IN', $values->column('id'))->execute());
    $this->assertCount(0, OptionGroup::get(FALSE)->addWhere('name', '=', 'testManagedOptionGroup')->execute());
  }

  /**
   * Ensure the order of managed entity declarations does not matter
   * (e.g. an OptionValue can be declared before its OptionGroup).
   *
   * @throws \CRM_Core_Exception
   */
  public function testDeclarationOrder(): void {
    $optionValue1 = [
      'module' => 'civicrm',
      'name' => 'testManagedOrderOptionValue',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id.name' => 'testManagedOrderOptionGroup',
          'value' => 1,
          'label' => 'Option Value 1',
          'is_active' => TRUE,
        ],
      ],
    ];
    $optionValue2 = [
      'module' => 'civicrm',
      'name' => 'testManagedOrderOptionValue2',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id:name' => 'testManagedOrderOptionGroup',
          'value' => 2,
          'label' => 'Option Value 2',
          'is_active' => TRUE,
        ],
      ],
    ];
    $optionGroup = [
      'module' => 'civicrm',
      'name' => 'testManagedOrderOptionGroup',
      'entity' => 'OptionGroup',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'testManagedOrderOptionGroup',
          'title' => 'Test Managed Order Option Group',
          'is_active' => TRUE,
        ],
      ],
    ];
    $navChild = [
      'module' => 'civicrm',
      'name' => 'testManagedOrderNavChild',
      'entity' => 'Navigation',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'label' => 'Order Child',
          'name' => 'Test_Order_Child',
          'url' => 'civicrm/test-order-child',
          'parent_id.name' => 'Test_Order_Parent',
          'is_active' => TRUE,
        ],
      ],
    ];
    $navParent = [
      'module' => 'civicrm',
      'name' => 'testManagedOrderNavParent',
      'entity' => 'Navigation',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'label' => 'Order Parent',
          'name' => 'Test_Order_Parent',
          'is_active' => TRUE,
        ],
      ],
    ];

    // Declare dependents before their parents
    $this->_managedEntities = [$optionValue1, $optionValue2, $optionGroup, $navChild, $navParent];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $groups = OptionGroup::get(FALSE)
      ->addWhere('name', '=', 'testManagedOrderOptionGroup')
      ->execute();
    $this->assertCount(1, $groups);

    $values = OptionValue::get(FALSE)
      ->addWhere('option_group_id.name', '=', 'testManagedOrderOptionGroup')
      ->execute()
      ->indexBy('value');
    $this->assertCount(2, $values);
    $this->assertSame('Option Value 1', $values[1]['label']);
    $this->assertSame($groups[0]['id'], $values[1]['option_group_id']);
    $this->assertSame('Option Value 2', $values[2]['label']);
    $this->assertSame($groups[0]['id'], $values[2]['option_group_id']);

    $navItems = Navigation::get(FALSE)
      ->addWhere('name', 'IN', ['Test_Order_Parent', 'Test_Order_Child'])
      ->execute()
      ->indexBy('name');
    $this->assertCount(2, $navItems);
    $this->assertSame($navItems['Test_Order_Parent']['id'], $navItems['Test_Order_Child']['parent_id']);

    // Renaming a managed declaration key (without 'replaces') should delete stale record before creating/matching the new one
    $navChild['name'] = 'testManagedOrderNavChildRenamed';
    $navChild['params']['match'] = ['name'];
    $this->_managedEntities = [$optionValue1, $optionValue2, $optionGroup, $navChild, $navParent];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $renamedChild = Navigation::get(FALSE)
      ->addSelect('id', 'parent_id', 'base_module')
      ->addWhere('name', '=', 'Test_Order_Child')
      ->execute()
      ->single();
    $this->assertSame($navItems['Test_Order_Parent']['id'], $renamedChild['parent_id']);
    $this->assertSame('civicrm', $renamedChild['base_module']);

    // Clean up all declarations regardless of order
    $this->_managedEntities = [];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $this->assertCount(0, OptionValue::get(FALSE)->addWhere('id', 'IN', [$values[1]['id'], $values[2]['id']])->execute());
    $this->assertCount(0, OptionGroup::get(FALSE)->addWhere('name', '=', 'testManagedOrderOptionGroup')->execute());
    $this->assertCount(0, Navigation::get(FALSE)->addWhere('name', 'IN', ['Test_Order_Parent', 'Test_Order_Child'])->execute());
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testManagedNavigationWeights(): void {
    $managedEntities = [
      [
        'module' => 'unit.test.fake.ext',
        'name' => 'Navigation_Test_Parent',
        'entity' => 'Navigation',
        'cleanup' => 'unused',
        'update' => 'unmodified',
        'params' => [
          'version' => 4,
          'values' => [
            'label' => 'Test Parent',
            'name' => 'Test_Parent',
            'url' => NULL,
            'icon' => 'crm-i test',
            'permission' => 'access CiviCRM',
            'permission_operator' => '',
            'is_active' => TRUE,
            'weight' => 50,
            'parent_id' => NULL,
            'has_separator' => NULL,
            'domain_id' => 'current_domain',
          ],
        ],
      ],
      [
        'module' => 'unit.test.fake.ext',
        'name' => 'Navigation_Test_Child_1',
        'entity' => 'Navigation',
        'cleanup' => 'unused',
        'update' => 'unmodified',
        'params' => [
          'version' => 4,
          'values' => [
            'label' => 'Test Child 1',
            'name' => 'Test_Child_1',
            'url' => 'civicrm/test1?reset=1',
            'icon' => NULL,
            'permission' => 'access CiviCRM',
            'permission_operator' => '',
            'parent_id.name' => 'Test_Parent',
            'is_active' => TRUE,
            'has_separator' => 1,
            'domain_id' => 'current_domain',
          ],
        ],
      ],
      [
        'module' => 'unit.test.fake.ext',
        'name' => 'Navigation_Test_Child_2',
        'entity' => 'Navigation',
        'cleanup' => 'unused',
        'update' => 'unmodified',
        'params' => [
          'version' => 4,
          'values' => [
            'label' => 'Test Child 2',
            'name' => 'Test_Child_2',
            'url' => 'civicrm/test2?reset=1',
            'icon' => NULL,
            'permission' => 'access CiviCRM',
            'permission_operator' => '',
            'parent_id.name' => 'Test_Parent',
            'is_active' => TRUE,
            'has_separator' => 2,
            'domain_id' => 'current_domain',
          ],
        ],
      ],
      [
        'module' => 'unit.test.fake.ext',
        'name' => 'Navigation_Test_Child_3',
        'entity' => 'Navigation',
        'cleanup' => 'unused',
        'update' => 'unmodified',
        'params' => [
          'version' => 4,
          'values' => [
            'label' => 'Test Child 3',
            'name' => 'Test_Child_3',
            'url' => 'civicrm/test3?reset=1',
            'icon' => NULL,
            'permission' => 'access CiviCRM',
            'permission_operator' => '',
            'parent_id.name' => 'Test_Parent',
            'is_active' => TRUE,
            'has_separator' => NULL,
            'domain_id' => 'current_domain',
          ],
        ],
      ],
    ];
    $this->_managedEntities = $managedEntities;

    // Throw a monkey wrench by placing duplicates in another domain
    $d2 = Domain::create(FALSE)
      ->addValue('name', 'Decoy domain')
      ->addValue('version', CRM_Utils_System::version())
      ->execute()->single();
    foreach ($managedEntities as $item) {
      $decoys[] = civicrm_api4('Navigation', 'create', [
        'checkPermissions' => FALSE,
        'values' => ['domain_id' => $d2['id']] + $item['params']['values'],
      ])->first();
    }

    // Refresh managed entities with module active
    $allModules = [
      new CRM_Core_Module('unit.test.fake.ext', TRUE),
    ];
    $modulesToReconcile = ['unit.test.fake.ext'];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modulesToReconcile);

    $nav = Navigation::get(FALSE)
      ->addWhere('name', '=', 'Test_Parent')
      ->addChain('export', Navigation::export()->setId('$id'))
      ->execute()->first();

    $this->assertCount(4, $nav['export']);
    $this->assertTrue($nav['is_active']);

    $this->assertSame(50, $nav['export'][0]['params']['values']['weight']);
    $this->assertSame('Navigation_Test_Parent_Navigation_Test_Child_1', $nav['export'][1]['name']);
    $this->assertSame('Navigation_Test_Parent_Navigation_Test_Child_2', $nav['export'][2]['name']);
    $this->assertSame('Navigation_Test_Parent_Navigation_Test_Child_3', $nav['export'][3]['name']);
    // The has_separator should be using numeric key not pseudoconstant
    $this->assertNull($nav['export'][0]['params']['values']['has_separator']);
    $this->assertSame(1, $nav['export'][1]['params']['values']['has_separator']);
    $this->assertSame(2, $nav['export'][2]['params']['values']['has_separator']);
    // Weight should not be included in export of children, leaving it to be auto-managed
    $this->assertArrayNotHasKey('weight', $nav['export'][1]['params']['values']);
    // Domain is auto-managed & should not be included in export
    $this->assertArrayNotHasKey('domain_id', $nav['export'][1]['params']['values']);
    $this->assertArrayNotHasKey('domain_id.name', $nav['export'][1]['params']['values']);
    $this->assertArrayNotHasKey('domain_id:name', $nav['export'][1]['params']['values']);

    // Children should have been assigned correct auto-weights
    $children = Navigation::get(FALSE)
      ->addWhere('parent_id.name', '=', 'Test_Parent')
      ->addOrderBy('weight')
      ->execute();
    foreach ([1, 2, 3] as $index => $weight) {
      $this->assertEquals($weight, $children[$index]['weight']);
      $this->assertTrue($children[$index]['is_active']);
    }

    // Try exporting the decoy records
    $decoyExport = Navigation::export(FALSE)
      ->setId($decoys[0]['id'])
      ->execute();
    $this->assertCount(4, $decoyExport);
    $this->assertArrayNotHasKey('weight', $decoyExport[1]['params']['values']);
    $this->assertArrayNotHasKey('domain_id', $decoyExport[1]['params']['values']);
    $this->assertArrayNotHasKey('domain_id.name', $decoyExport[1]['params']['values']);
    $this->assertArrayNotHasKey('domain_id:name', $decoyExport[1]['params']['values']);

    // Refresh managed entities with module disabled
    $allModules = [
      new CRM_Core_Module('unit.test.fake.ext', FALSE),
    ];
    // If module is disabled it will not run hook_civicrm_managed.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modulesToReconcile);

    // Children's weight should have been unaffected, but they should be disabled
    $children = Navigation::get(FALSE)
      ->addWhere('parent_id.name', '=', 'Test_Parent')
      ->addOrderBy('weight')
      ->execute();
    foreach ([1, 2, 3] as $index => $weight) {
      $this->assertEquals($weight, $children[$index]['weight']);
      $this->assertFalse($children[$index]['is_active']);
    }

    $nav = Navigation::get(FALSE)
      ->addWhere('name', '=', 'Test_Parent')
      ->execute()->first();
    $this->assertFalse($nav['is_active']);

    // Refresh managed entities with module active
    $allModules = [
      new CRM_Core_Module('unit.test.fake.ext', TRUE),
    ];
    $this->_managedEntities = $managedEntities;
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modulesToReconcile);

    // Children's weight should have been unaffected, but they should be enabled
    $children = Navigation::get(FALSE)
      ->addWhere('parent_id.name', '=', 'Test_Parent')
      ->addOrderBy('weight')
      ->execute();
    foreach ([1, 2, 3] as $index => $weight) {
      $this->assertEquals($weight, $children[$index]['weight']);
      $this->assertTrue($children[$index]['is_active']);
    }
    // Parent should also be re-enabled
    $nav = Navigation::get(FALSE)
      ->addWhere('name', '=', 'Test_Parent')
      ->execute()->first();
    $this->assertTrue($nav['is_active']);
  }

  /**
   * Test multisite managed entities
   * @see \Civi\Managed\MultisiteManaged
   */
  public function testMultiDomainNavigation(): void {
    $this->_managedEntities[] = [
      'module' => 'unit.test.fake.ext',
      'name' => 'Navigation_Test_Domains',
      'entity' => 'Navigation',
      'cleanup' => 'unused',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'label' => 'Test Domains',
          'name' => 'Test_Domains',
          'url' => 'civicrm/foo/bar',
          'icon' => 'crm-i test',
          'permission' => ['access CiviCRM'],
          'weight' => 50,
          // 'domain_id' => 'current_domain', // This is implied if not set
        ],
        'match' => ['name'],
      ],
    ];
    $managedRecords = [];
    \CRM_Utils_Hook::managed($managedRecords, ['unit.test.fake.ext']);
    $result = \CRM_Utils_Array::filter($managedRecords, ['module' => 'unit.test.fake.ext', 'name' => 'Navigation_Test_Domains']);
    $this->assertCount(1, $result);
    $this->assertSame(['name'], reset($result)['params']['match']);

    Domain::create(FALSE)
      ->addValue('name', 'Another domain')
      ->addValue('version', CRM_Utils_System::version())
      ->execute()->single();
    $allDomains = Domain::get(FALSE)->addSelect('id')->addOrderBy('id')->execute();
    $this->assertGreaterThan(1, $allDomains->count());
    foreach ($allDomains as $domain) {
      // Enable multisite with multiple domains
      \Civi::settings($domain['id'])->set('multisite_is_enabled', TRUE);
    }

    $managedRecords = [];
    \CRM_Utils_Hook::managed($managedRecords, ['unit.test.fake.ext']);

    // Base entity should not have been renamed
    $result = \CRM_Utils_Array::filter($managedRecords, ['module' => 'unit.test.fake.ext', 'name' => 'Navigation_Test_Domains']);
    $this->assertCount(1, $result);
    $this->assertSame(['name', 'domain_id'], reset($result)['params']['match']);

    // New item should have been inserted for extra domains
    foreach (array_slice($allDomains->column('id'), 1) as $domain) {
      $result = \CRM_Utils_Array::filter($managedRecords, ['module' => 'unit.test.fake.ext', 'name' => 'Navigation_Test_Domains_' . $domain]);
      $this->assertCount(1, $result);
      $this->assertSame(['name', 'domain_id'], reset($result)['params']['match']);
    }

    // Now we test Domain 1 NOT multisite enabled (ie. "global")
    // all other domains multisite enabled
    \Civi::settings($allDomains->first()['id'])->set('multisite_is_enabled', FALSE);

    $managedRecords = [];
    \CRM_Utils_Hook::managed($managedRecords, ['unit.test.fake.ext']);

    // Base entity should not have been renamed
    $result = \CRM_Utils_Array::filter($managedRecords, ['module' => 'unit.test.fake.ext', 'name' => 'Navigation_Test_Domains']);
    $this->assertCount(1, $result);
    $this->assertSame(['name', 'domain_id'], reset($result)['params']['match']);

    // New item should have been inserted for extra domains
    foreach (array_slice($allDomains->column('id'), 1) as $domain) {
      $result = \CRM_Utils_Array::filter($managedRecords, ['module' => 'unit.test.fake.ext', 'name' => 'Navigation_Test_Domains_' . $domain]);
      $this->assertCount(1, $result);
      $this->assertSame(['name', 'domain_id'], reset($result)['params']['match']);
    }

  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testExportAndCreateGroup(): void {
    $original = Group::create(FALSE)
      ->addValue('title', 'My Managed Group')
      ->execute()->single();

    $export = Group::export(FALSE)
      ->setId($original['id'])
      ->execute()->single();

    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $this->_managedEntities = [
      ['module' => 'civicrm'] + $export,
    ];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $created = $this->getTestRecord('Group', ['name' => $original['name']]);

    $this->assertSame('My Managed Group', $created['title']);
    $this->assertEquals($original['name'], $created['name']);
    $this->assertGreaterThan($original['id'], $created['id']);
  }

  /**
   * An exported APIv4 managed entity omits default values such as is_active.
   * It should still be reactivated when its module is re-enabled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testManagedGroupReactivation(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Managed Smart Group')
      ->execute()->single();

    $export = Group::export(FALSE)
      ->setId($original['id'])
      ->execute()->single();
    $this->assertArrayNotHasKey('is_active', $export['params']['values']);

    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $declaration = ['module' => $module] + $export;
    $modulesToReconcile = [$module];

    // Create the managed group while the module is enabled.
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, TRUE)]))->reconcile($modulesToReconcile);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    // Disabling the module disables the managed group.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, FALSE)]))->reconcile($modulesToReconcile);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);

    // Re-enabling the module reactivates the managed group.
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, TRUE)]))->reconcile($modulesToReconcile);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);
  }

  /**
   * An entity manually disabled by an administrator should not be reactivated
   * by an ordinary declaration update or by re-enabling its module.
   *
   * @throws \CRM_Core_Exception
   */
  public function testAdminDisabledGroupNotReactivated(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)
      ->setId($original['id'])
      ->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $declaration = ['module' => $module, 'update' => 'always'] + $export;
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, TRUE)]))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    // Administrator disables the group.
    Group::update(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->addValue('is_active', FALSE)
      ->execute();

    // Change the declaration to force a normal reconciliation update.
    $declaration['params']['values']['title'] = 'Changed Managed Group';
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, TRUE)]))->reconcile([$module]);

    $updated = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'title', 'is_active']);
    $this->assertSame('Changed Managed Group', $updated['title']);
    $this->assertFalse($updated['is_active']);

    // A module disable/re-enable cycle must not reactivate it either.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, FALSE)]))->reconcile([$module]);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, TRUE)]))->reconcile([$module]);
    $updated = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($updated['is_active']);
  }

  /**
   * An explicitly inactive declaration should stay inactive when its module is re-enabled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testExplicitInactiveDeclarationStaysInactive(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Inactive Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)
      ->setId($original['id'])
      ->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();
    $declaration = ['module' => $module] + $export;
    $declaration['params']['values']['is_active'] = FALSE;

    $this->_managedEntities = [$declaration];
    $modules = [new CRM_Core_Module($module, TRUE)];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);

    // Module disable then re-enable should not override the declaration.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, FALSE)]))->reconcile([$module]);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);
  }

  /**
   * Manually disabled managed ACLs should not be reactivated by ordinary
   * updates or by re-enabling their module.
   *
   * @throws \CRM_Core_Exception
   */
  public function testAdminDisabledAclNotReactivated(): void {
    $module = 'unit.test.fake.ext';
    $name = 'test_managed_acl_' . uniqid();
    $contact = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Managed')
      ->execute()->single();
    $group = Group::create(FALSE)
      ->addValue('title', 'Managed ACL Group')
      ->execute()->single();
    $declaration = [
      'module' => $module,
      'name' => $name,
      'entity' => 'ACL',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => $name,
          'entity_table' => 'civicrm_contact',
          'entity_id' => $contact['id'],
          'operation' => 'View',
          'object_table' => 'civicrm_group',
          'object_id' => $group['id'],
        ],
      ],
    ];
    $modules = [new CRM_Core_Module($module, TRUE)];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $acl = ACL::get(FALSE)->addWhere('name', '=', $name)->selectRowCount()->execute();
    $this->assertCount(1, $acl);
    $acl = ACL::get(FALSE)->addWhere('name', '=', $name)->setSelect(['id', 'is_active'])->execute()->single();
    $this->assertTrue($acl['is_active']);

    ACL::update(FALSE)
      ->addWhere('id', '=', $acl['id'])
      ->addValue('is_active', FALSE)
      ->execute();

    // Change declaration to force an ordinary update.
    $declaration['params']['values']['name'] = $name . '_changed';
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);

    $updated = ACL::get(FALSE)->addWhere('id', '=', $acl['id'])->setSelect(['name', 'is_active'])->execute()->single();
    $this->assertSame($name . '_changed', $updated['name']);
    $this->assertFalse($updated['is_active']);

    // A module disable/re-enable cycle must not reactivate it either.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, FALSE)]))->reconcile([$module]);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $updated = ACL::get(FALSE)->addWhere('id', '=', $acl['id'])->setSelect(['name', 'is_active'])->execute()->single();
    $this->assertFalse($updated['is_active']);
  }

  /**
   * Manually disabled managed jobs should not be reactivated by ordinary
   * updates or by re-enabling their module.
   *
   * @throws \CRM_Core_Exception
   */
  public function testAdminDisabledJobNotReactivated(): void {
    $module = 'unit.test.fake.ext';
    $name = 'test_managed_job_' . uniqid();
    $declaration = [
      'module' => $module,
      'name' => $name,
      'entity' => 'Job',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => $name,
          'domain_id' => 1,
          'api_entity' => 'Contact',
          'api_action' => 'get',
          'run_frequency' => 'Daily',
        ],
      ],
    ];
    $modules = [new CRM_Core_Module($module, TRUE)];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $job = Job::get(FALSE)->addWhere('name', '=', $name)->setSelect(['id', 'is_active'])->execute()->single();
    $this->assertTrue($job['is_active']);

    Job::update(FALSE)
      ->addWhere('id', '=', $job['id'])
      ->addValue('is_active', FALSE)
      ->execute();

    // Change declaration to force an ordinary update.
    $declaration['params']['values']['api_entity'] = 'Activity';
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);

    $updated = Job::get(FALSE)->addWhere('id', '=', $job['id'])->setSelect(['api_entity', 'is_active'])->execute()->single();
    $this->assertSame('Activity', $updated['api_entity']);
    $this->assertFalse($updated['is_active']);

    // A module disable/re-enable cycle must not reactivate it either.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($module, FALSE)]))->reconcile([$module]);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$module]);
    $updated = Job::get(FALSE)->addWhere('id', '=', $job['id'])->setSelect(['api_entity', 'is_active'])->execute()->single();
    $this->assertFalse($updated['is_active']);
  }

  /**
   * Repeated reconciliation while a module is disabled must keep the initial
   * active-state snapshot instead of observing the already-disabled entity.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatedReconciliationWhileDisabledPreservesSnapshot(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)->setId($original['id'])->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $declaration = ['module' => $module] + $export;
    $modulesEnabled = [new CRM_Core_Module($module, TRUE)];
    $modulesDisabled = [new CRM_Core_Module($module, FALSE)];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities($modulesDisabled))->reconcile([$module]);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertTrue($managed['was_active_before_disable']);

    // Reconciling again while still disabled must not record the entity as inactive.
    (new CRM_Core_ManagedEntities($modulesDisabled))->reconcile([$module]);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertTrue($managed['was_active_before_disable']);

    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertNull($managed['was_active_before_disable']);
  }

  /**
   * A legacy disabled managed record without an active-state snapshot should
   * not be reactivated, since its previous state is unknown.
   *
   * @throws \CRM_Core_Exception
   */
  public function testLegacyDisabledManagedRecordNotReactivated(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Legacy Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)->setId($original['id'])->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $declaration = ['module' => $module] + $export;
    $modulesEnabled = [new CRM_Core_Module($module, TRUE)];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    // Simulate a record disabled before the snapshot column existed.
    Group::update(FALSE)->addWhere('id', '=', $group['id'])->addValue('is_active', FALSE)->execute();
    Managed::update(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->addValue('checksum', 'disabled')
      ->addValue('was_active_before_disable', NULL)
      ->execute();

    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);
  }

  /**
   * The disable snapshot must be cleared even when the update policy skips
   * updating the entity, so it cannot cause a later unexpected reactivation.
   *
   * @throws \CRM_Core_Exception
   */
  public function testUnmodifiedPolicyClearsDisableSnapshot(): void {
    $module = 'unit.test.fake.ext';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)->setId($original['id'])->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $declaration = ['module' => $module, 'update' => 'unmodified'] + $export;
    $modulesEnabled = [new CRM_Core_Module($module, TRUE)];
    $modulesDisabled = [new CRM_Core_Module($module, FALSE)];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities($modulesDisabled))->reconcile([$module]);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertTrue($managed['was_active_before_disable']);

    // Simulate a local modification while the module is disabled.
    Group::update(FALSE)->addWhere('id', '=', $group['id'])->addValue('title', 'Locally Changed')->execute();

    // Re-enabling skips the update due to the local modification...
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertNull($managed['was_active_before_disable']);

    // ...and clearing the modification must not reactivate the entity using a stale snapshot.
    Managed::update(FALSE)
      ->addWhere('module', '=', $module)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->addValue('entity_modified_date', NULL)
      ->execute();
    (new CRM_Core_ManagedEntities($modulesEnabled))->reconcile([$module]);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);
  }

  /**
   * A disabled managed entity that moves to another module via replaces should
   * be reactivated when the replacement module is enabled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testModuleReactivationAfterDeclarationMoved(): void {
    $oldModule = 'unit.test.fake.extOld';
    $newModule = 'unit.test.fake.extNew';
    $original = Group::create(FALSE)
      ->addValue('title', 'My Moved Managed Group')
      ->execute()->single();
    $export = Group::export(FALSE)->setId($original['id'])->execute()->single();
    Group::delete(FALSE)->addWhere('id', '=', $original['id'])->execute();

    $oldDeclaration = ['module' => $oldModule] + $export;
    $this->_managedEntities = [$oldDeclaration];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($oldModule, TRUE)]))->reconcile([$oldModule]);
    $group = $this->getTestRecord('Group', ['name' => $original['name']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);

    // Disabling the old module disables the group and records the snapshot.
    $this->_managedEntities = [];
    (new CRM_Core_ManagedEntities([new CRM_Core_Module($oldModule, FALSE)]))->reconcile([$oldModule]);
    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertFalse($group['is_active']);

    // Another enabled module takes over the declaration with replaces.
    $newDeclaration = ['module' => $newModule, 'replaces' => ['module' => $oldModule]] + $export;
    $this->_managedEntities = [$newDeclaration];
    $modules = [new CRM_Core_Module($oldModule, FALSE), new CRM_Core_Module($newModule, TRUE)];
    (new CRM_Core_ManagedEntities($modules))->reconcile([$oldModule, $newModule]);

    $group = $this->getTestRecord('Group', ['id' => $group['id']], ['id', 'is_active']);
    $this->assertTrue($group['is_active']);
    $managed = Managed::get(FALSE)
      ->addWhere('module', '=', $newModule)
      ->addWhere('entity_type', '=', 'Group')
      ->addWhere('entity_id', '=', $group['id'])
      ->setSelect(['was_active_before_disable'])
      ->execute()->single();
    $this->assertNull($managed['was_active_before_disable']);
  }

  /**
   * Tests a scenario where a record may already exist and we want to make it a managed entity.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMatchExisting(): void {
    $optionGroup = OptionGroup::create(FALSE)
      ->addValue('title', 'My pre-existing group')
      ->addValue('name', 'My_pre_existing_group')
      ->execute()->first();

    $managed = [
      'module' => 'civicrm',
      'name' => 'preExistingGroup',
      'entity' => 'OptionGroup',
      'cleanup' => 'always',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => $optionGroup['name'],
          'title' => 'Cool new title',
          'description' => 'Cool new description',
        ],
      ],
    ];
    $this->_managedEntities = [$managed];

    \CRM_Core_Session::singleton()->getStatus(TRUE);
    $this->assertEquals([], \CRM_Core_Session::singleton()->getStatus());

    // Without "match" in the params, it will try and fail to add a duplicate managed record
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $status = \CRM_Core_Session::singleton()->getStatus(TRUE);
    $this->assertStringContainsString('already exists', $status[0]['text']);
    $this->assertSame('error', $status[0]['type']);

    // Now reconcile using a match param
    $managed['params']['match'] = ['name'];
    $this->_managedEntities = [$managed];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $managedGroup = $this->getTestRecord('OptionGroup', ['name' => $optionGroup['name']], ['id', 'title', 'description', 'base_module']);

    $this->assertEquals($optionGroup['id'], $managedGroup['id']);
    $this->assertSame('Cool new title', $managedGroup['title']);
    $this->assertSame('Cool new description', $managedGroup['description']);
    // The existing record has been converted to a managed entity!
    $this->assertSame('civicrm', $managedGroup['base_module']);
  }

  /**
   * Tests removing a managed record when the underlying entity that has been deleted
   *
   * @throws \CRM_Core_Exception
   */
  public function testRemoveDeleted(): void {

    // introduce a managed record
    $managed = [
      'module' => 'civicrm',
      'name' => 'record_on_its_way_out',
      'entity' => 'Group',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'group_on_its_way_out',
          'title' => 'Not long for this world',
        ],
      ],
    ];
    $this->_managedEntities = [$managed];

    // first reconcile will create the new Group
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // managed record should be created
    $managedRecords = Managed::get(FALSE)
      ->addWhere('name', '=', 'record_on_its_way_out')
      ->execute();

    $this->assertSame(1, count($managedRecords));

    // delete the group
    Group::delete(FALSE)
      ->addWhere('name', '=', 'group_on_its_way_out')
      ->execute();

    // stop managing it
    $this->_managedEntities = [];
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    // the stale managed record should be cleaned up
    $managedRecords = Managed::get(FALSE)
      ->addWhere('name', '=', 'record_on_its_way_out')
      ->execute();

    $this->assertSame(0, count($managedRecords));
  }

  /**
   * Test migrating a managed entity from one module to another.
   *
   * Scenario:
   *  - Module A declares a managed entity and reconcile creates it.
   *  - Later, Module B declares the same managed entity, with `replaces` => [module => Module A].
   *  - Reconcile should "move" the managed record (civicrm_managed.module) without creating a new entity.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMoveManagedEntityToAnotherModule(): void {
    $moduleA = 'unit.test.fake.extA';
    $moduleB = 'unit.test.fake.extB';
    $managedName = 'testMoveManagedEntity';
    $searchName = 'TestMoveManagedSavedSearch';

    $declarationA = [
      'module' => $moduleA,
      'name' => $managedName,
      'entity' => 'SavedSearch',
      'cleanup' => 'always',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => $searchName,
          'label' => 'Move Me',
        ],
        'match' => ['name'],
      ],
    ];

    // Step 1: reconcile with module A providing the declaration.
    $this->_managedEntities = [$declarationA];

    $allModules = [
      new CRM_Core_Module($moduleA, TRUE),
      new CRM_Core_Module($moduleB, TRUE),
    ];
    $modulesToReconcile = [$moduleA, $moduleB];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modulesToReconcile);

    $search = $this->getTestRecord('SavedSearch', ['name' => $searchName], ['id', 'has_base', 'base_module']);
    $this->assertTrue($search['has_base']);
    $this->assertEquals($moduleA, $search['base_module']);
    $entityId = $search['id'];

    $managedA = Managed::get(FALSE)
      ->addWhere('module', '=', $moduleA)
      ->addWhere('name', '=', $managedName)
      ->addWhere('entity_type', '=', 'SavedSearch')
      ->execute();
    $this->assertCount(1, $managedA);
    $this->assertEquals($entityId, $managedA[0]['entity_id']);

    // Step 2: "move" the declaration to module B
    $declarationB = $declarationA;
    $declarationB['module'] = $moduleB;
    $declarationB['replaces'] = [
      'module' => $moduleA,
    ];
    $declarationB['params']['values']['description'] = 'Now owned by module B';

    $this->_managedEntities = [$declarationB];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modulesToReconcile);

    // Confirm: still exactly one SavedSearch with the same name & id.
    $searches = SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->addSelect('id', 'has_base', 'base_module')
      ->execute();
    $this->assertCount(1, $searches);
    $this->assertEquals($entityId, $searches[0]['id']);
    $this->assertTrue($searches[0]['has_base']);
    $this->assertEquals($moduleB, $searches[0]['base_module']);

    // Confirm: managed record moved to module B.
    $managedB = Managed::get(FALSE)
      ->addWhere('name', '=', $managedName)
      ->addWhere('entity_type', '=', 'SavedSearch')
      ->execute();
    $this->assertCount(1, $managedB);
    $this->assertEquals($entityId, $managedB[0]['entity_id']);
    $this->assertEquals($moduleB, $managedB[0]['module']);
  }

  /**
   * Moving a managed entity to another module keeps local changes when its update policy is 'unmodified'.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMoveModifiedManagedEntityToAnotherModule(): void {
    $moduleA = 'unit.test.fake.extA';
    $moduleB = 'unit.test.fake.extB';
    $declarationA = [
      'module' => $moduleA,
      'name' => 'testMoveModifiedManagedEntity',
      'entity' => 'SavedSearch',
      'cleanup' => 'always',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'TestMoveModifiedSavedSearch',
          'label' => 'Shipped label',
        ],
        'match' => ['name'],
      ],
    ];
    $allModules = [
      new CRM_Core_Module($moduleA, TRUE),
      new CRM_Core_Module($moduleB, TRUE),
    ];
    $this->_managedEntities = [$declarationA];
    (new CRM_Core_ManagedEntities($allModules))->reconcile([$moduleA, $moduleB]);
    $entityId = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestMoveModifiedSavedSearch')
      ->execute()->single()['id'];

    // A site admin edits the search
    SavedSearch::update(FALSE)
      ->addWhere('id', '=', $entityId)
      ->addValue('label', 'Local label')
      ->execute();

    // Module B takes it over with a changed declaration
    $declarationB = $declarationA;
    $declarationB['module'] = $moduleB;
    $declarationB['replaces'] = ['module' => $moduleA];
    $declarationB['params']['values']['label'] = 'New shipped label';
    $this->_managedEntities = [$declarationB];
    (new CRM_Core_ManagedEntities($allModules))->reconcile([$moduleA, $moduleB]);

    $search = SavedSearch::get(FALSE)
      ->addWhere('id', '=', $entityId)
      ->addSelect('label', 'base_module', 'local_modified_date')
      ->execute()->single();
    $this->assertSame('Local label', $search['label']);
    $this->assertSame($moduleB, $search['base_module']);
    $this->assertNotNull($search['local_modified_date']);
  }

  /**
   * An entity that has moved more than once lists each former location in 'replaces',
   * and is taken over from whichever one the site still has. The list can include the
   * current location (an entity moving back), which is left as it is.
   *
   * @dataProvider formerModules
   *
   * @throws \CRM_Core_Exception
   */
  public function testMoveManagedEntityFromAnyFormerModule(string $formerModule): void {
    $declaration = [
      'module' => $formerModule,
      'name' => 'testMoveManagedEntityTwice',
      'entity' => 'SavedSearch',
      'cleanup' => 'always',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'TestMoveManagedEntityTwice',
          'label' => 'Moved twice',
        ],
        'match' => ['name'],
      ],
    ];
    $modules = ['unit.test.fake.extA', 'unit.test.fake.extB', 'unit.test.fake.extC'];
    $allModules = array_map(fn($module) => new CRM_Core_Module($module, TRUE), $modules);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modules);
    $entityId = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestMoveManagedEntityTwice')
      ->execute()->single()['id'];

    $declaration['module'] = 'unit.test.fake.extC';
    $declaration['replaces'] = [['module' => 'unit.test.fake.extA'], ['module' => 'unit.test.fake.extB'], ['module' => 'unit.test.fake.extC']];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modules);

    $this->assertSame($entityId, SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestMoveManagedEntityTwice')
      ->execute()->single()['id']);
    $managed = Managed::get(FALSE)
      ->addWhere('name', '=', 'testMoveManagedEntityTwice')
      ->execute()->single();
    $this->assertSame('unit.test.fake.extC', $managed['module']);
    $this->assertSame($entityId, $managed['entity_id']);
  }

  public static function formerModules(): array {
    return [
      'first location' => ['unit.test.fake.extA'],
      'second location' => ['unit.test.fake.extB'],
      'already at the destination' => ['unit.test.fake.extC'],
    ];
  }

  /**
   * When the site has records at more than one former location, only one takes over: the one
   * that still has its entity. Later updates then reach that entity.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMoveManagedEntityFromSeveralFormerRecords(): void {
    $declaration = [
      'module' => 'unit.test.fake.extB',
      'name' => 'testMoveFromSeveral',
      'entity' => 'SavedSearch',
      'cleanup' => 'always',
      'update' => 'unmodified',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'TestMoveFromSeveral',
          'label' => 'First shipped',
        ],
        'match' => ['name'],
      ],
    ];
    $modules = ['unit.test.fake.extA', 'unit.test.fake.extB', 'unit.test.fake.extC'];
    $allModules = array_map(fn($module) => new CRM_Core_Module($module, TRUE), $modules);
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modules);
    $entityId = SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'TestMoveFromSeveral')
      ->execute()->single()['id'];
    // An older record at the first location, whose entity has since been deleted
    $deletedId = SavedSearch::create(FALSE)->addValue('name', 'TestMoveFromSeveralDeleted')->execute()->single()['id'];
    Managed::create(FALSE)->setValues([
      'module' => 'unit.test.fake.extA',
      'name' => 'testMoveFromSeveral',
      'entity_type' => 'SavedSearch',
      'entity_id' => $deletedId,
      'cleanup' => 'always',
    ])->execute();
    SavedSearch::delete(FALSE)->addWhere('id', '=', $deletedId)->execute();

    $declaration['module'] = 'unit.test.fake.extC';
    $declaration['replaces'] = [['module' => 'unit.test.fake.extA'], ['module' => 'unit.test.fake.extB']];
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modules);
    $declaration['params']['values']['label'] = 'Second shipped';
    $this->_managedEntities = [$declaration];
    (new CRM_Core_ManagedEntities($allModules))->reconcile($modules);

    $managed = Managed::get(FALSE)
      ->addWhere('name', '=', 'testMoveFromSeveral')
      ->execute()->single();
    $this->assertSame('unit.test.fake.extC', $managed['module']);
    $this->assertSame($entityId, $managed['entity_id']);
    $this->assertSame('Second shipped', SavedSearch::get(FALSE)
      ->addWhere('id', '=', $entityId)
      ->execute()->single()['label']);
  }

  /**
   * @dataProvider sampleEntityTypes
   *
   * @param string $entityName
   * @param bool $expected
   */
  public function testIsApi4ManagedType(string $entityName, bool $expected): void {
    $this->assertEquals($expected, \CRM_Core_BAO_Managed::isAPi4ManagedType($entityName));
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testReconcileSpecificDeclarations(): void {
    $optionGroup = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionGroup',
      'entity' => 'OptionGroup',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'name' => 'testManagedOptionGroup',
          'title' => 'Test Managed Option Group',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_locked' => FALSE,
        ],
      ],
    ];
    $optionValue1 = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionValue1',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id.name' => 'testManagedOptionGroup',
          'value' => 1,
          'label' => 'Option Value 1',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_reserved' => FALSE,
          'weight' => 1,
          'is_default' => 1,
          'domain_id' => NULL,
          'icon' => 'fa-test',
        ],
      ],
    ];
    $optionValue2 = [
      'module' => 'civicrm',
      'name' => 'testManagedOptionValue2',
      'entity' => 'OptionValue',
      'cleanup' => 'unused',
      'update' => 'always',
      'params' => [
        'version' => 4,
        'values' => [
          'option_group_id.name' => 'testManagedOptionGroup',
          'value' => 2,
          'label' => 'Option Value 2',
          'description' => 'Original state',
          'is_active' => TRUE,
          'is_reserved' => FALSE,
          'weight' => 2,
          'icon' => 'fa-test',
        ],
      ],
    ];
    $this->_managedEntities[] = $optionGroup;
    $this->_managedEntities[] = $optionValue1;
    $this->_managedEntities[] = $optionValue2;

    // run the initial reconciliation as normal
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcile();

    $values = OptionValue::get(FALSE)
      ->addWhere('option_group_id.name', '=', 'testManagedOptionGroup')
      ->execute();

    // check the values created
    $this->assertCount(2, $values);

    // lets update the declarations
    $this->_managedEntities[1]['params']['values']['label'] = 'Updated Option Value 1';
    $this->_managedEntities[2]['params']['values']['label'] = 'Updated Option Value 2';

    // this time we'll reconcile just two declarations
    $specificDeclarations = array_slice($this->_managedEntities, 0, 2);
    CRM_Core_ManagedEntities::singleton(TRUE)->reconcileDeclarations($specificDeclarations);

    $values = OptionValue::get(FALSE)
      ->addWhere('option_group_id.name', '=', 'testManagedOptionGroup')
      ->execute()
      ->indexBy('value');

    // check option value 1 got updated successfully
    $this->assertSame('Updated Option Value 1', $values[1]['label']);

    // check option value 2 didn't get removed (because we didnt pass that declaration to the reconcile)
    $this->assertCount(2, $values);

    // check option value 2 didn't get updated
    $this->assertSame('Option Value 2', $values[2]['label']);
  }

  public static function sampleEntityTypes() {
    $entityTypes = [
      // v3 pseudo-entity
      'ActivityType' => FALSE,
      // v3 pseudo-entity
      'CustomSearch' => FALSE,
      // Non-dao entities can't be managed
      'Entity' => FALSE,
      'Afform' => FALSE,
      'Settings' => FALSE,
      // v4 entity not using ManagedEntity trait
      'UFJoin' => FALSE,
      // v4 entities using ManagedEntity trait
      'ContactType' => TRUE,
      'CustomField' => TRUE,
      'CustomGroup' => TRUE,
      'Group' => TRUE,
      'MembershipType' => TRUE,
      'Navigation' => TRUE,
      'OptionGroup' => TRUE,
      'OptionValue' => TRUE,
      'SavedSearch' => TRUE,
    ];
    return array_combine(array_keys($entityTypes), \CRM_Utils_Array::makeNonAssociative($entityTypes, 0, 1));
  }

  private function getCurrentTimestamp(): string {
    return \CRM_Core_DAO::singleValueQuery('SELECT CURRENT_TIMESTAMP');
  }

}
