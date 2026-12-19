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


namespace api\v4\Custom;

use api\v4\Api4TestBase;
use Civi\Api4\ACL;
use Civi\Api4\Contact;
use Civi\Api4\CustomField;
use Civi\Api4\CustomGroup;
use Civi\Api4\CustomValue;
use Civi\Api4\Entity;
use Civi\Api4\Individual;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;

/**
 * @group headless
 */
class CustomGroupACLTest extends Api4TestBase {

  public function tearDown(): void {
    parent::tearDown();
    // Delete all ACLs
    ACL::delete(FALSE)->addWhere('id', '>', 0)->execute();
    unset(\Civi::$statics['CRM_Contact_BAO_Contact_Permission']);
    \CRM_Core_DAO::executeQuery('TRUNCATE civicrm_acl_contact_cache');
  }

  public function testViewEditCustomGroupACLs(): void {
    $groups = ['readWrite' => 'Edit', 'readOnly' => 'View', 'superSecret' => NULL];
    $visibleGroups = [];
    $secretGroups = [];
    $visibleFields = [];
    $secretFields = [];
    $visibleGetFields = [];
    $secretGetFields = [];
    $v3 = [];

    foreach ($groups as $name => $access) {
      $singleGroup = $this->createTestRecord('CustomGroup', [
        'title' => 'My' . ucfirst($name) . 'Single',
        'extends' => 'Individual',
      ]);
      $singleField = CustomField::create()->setValues([
        'label' => 'MyField',
        'html_type' => 'Text',
        'custom_group_id' => $singleGroup['id'],
      ])->execute()->single();
      $v3['single'][$name] = 'custom_' . $singleField['id'];

      $multiGroup = $this->createTestRecord('CustomGroup', [
        'title' => 'My' . ucfirst($name) . 'Multi',
        'extends' => 'Individual',
        'is_multiple' => TRUE,
      ]);
      $multiField = CustomField::create()->setValues([
        'label' => 'MyField',
        'html_type' => 'Text',
        'custom_group_id' => $multiGroup['id'],
      ])->execute()->single();
      $v3['multi'][$name] = 'custom_' . $multiField['id'];

      if ($access) {
        $this->saveTestRecords('ACL', [
          'defaults' => [
            'entity_id' => 0,
            'operation' => $access,
            'object_table' => 'civicrm_custom_group',
          ],
          'records' => [
            [
              'name' => $name . 'Single',
              'object_id' => $singleGroup['id'],
            ],
            [
              'name' => $name . 'Multi',
              'object_id' => $multiGroup['id'],
            ],
          ],
        ]);
        $visibleGroups[] = $singleGroup['id'];
        $visibleGroups[] = $multiGroup['id'];
        $visibleFields[] = $singleField['id'];
        $visibleFields[] = $multiField['id'];
        $visibleGetFields[] = $singleGroup['name'] . '.' . $singleField['name'];
      }
      else {
        $secretGroups[] = $singleGroup['id'];
        $secretGroups[] = $multiGroup['id'];
        $secretFields[] = $singleField['id'];
        $secretFields[] = $multiField['id'];
        $secretGetFields[] = $singleGroup['name'] . '.' . $singleField['name'];
      }
    }

    $this->createLoggedInUser();

    // Only 'access all custom data' bypasses custom group ACLs; administrative permissions do not.
    $scenarios = [
      [
        'permissions' => ['access all custom data', 'access CiviCRM', 'view debug output'],
        'expectedEntities' => ['Custom_MyReadOnlyMulti', 'Custom_MyReadWriteMulti', 'Custom_MySuperSecretMulti'],
        'expectedGroups' => array_merge($visibleGroups, $secretGroups),
        'expectedFields' => array_merge($visibleFields, $secretFields),
        'getFields' => array_merge($visibleGetFields, $secretGetFields),
      ],
      [
        'permissions' => ['access CiviCRM', 'view debug output'],
        'expectedEntities' => ['Custom_MyReadOnlyMulti', 'Custom_MyReadWriteMulti'],
        'expectedGroups' => $visibleGroups,
        'expectedFields' => $visibleFields,
        'getFields' => $visibleGetFields,
      ],
      [
        'permissions' => ['administer CiviCRM', 'view debug output'],
        'expectedEntities' => ['Custom_MyReadOnlyMulti', 'Custom_MyReadWriteMulti'],
        'expectedGroups' => $visibleGroups,
        'expectedFields' => $visibleFields,
        'getFields' => $visibleGetFields,
      ],
    ];
    foreach ($scenarios as $scenario) {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = $scenario['permissions'];

      // Check api entity get with given permission level
      $entities = Entity::get()
        ->addWhere('name', 'IN', ['Custom_MyReadOnlyMulti', 'Custom_MyReadWriteMulti', 'Custom_MySuperSecretMulti'])
        ->addOrderBy('name')
        ->execute()->column('name');
      $this->assertSame($entities, $scenario['expectedEntities']);

      // Check with & without the customGroup cache
      foreach ([TRUE, FALSE] as $useCache) {
        $result = CustomGroup::get()
          ->setUseCache($useCache)
          ->setDebug(TRUE)
          ->addSelect('id')
          ->addOrderBy('id')
          ->addWhere('id', 'IN', array_merge($visibleGroups, $secretGroups))
          ->execute();
        $this->assertSame($useCache, $result->debug['useCache']);
        $this->assertEquals($result->column('id'), $scenario['expectedGroups']);

        $result = CustomField::get()
          ->setUseCache($useCache)
          ->setDebug(TRUE)
          ->addSelect('id')
          ->addOrderBy('id')
          ->addWhere('id', 'IN', array_merge($visibleFields, $secretFields))
          ->execute();
        $this->assertSame($useCache, $result->debug['useCache']);
        $this->assertEquals($result->column('id'), $scenario['expectedFields']);
      }

      // Check api.getFields
      $getFields = Individual::getFields()
        ->addSelect('name')
        ->addWhere('name', 'IN', array_merge($visibleGetFields, $secretGetFields))
        ->execute()->column('name');
      $this->assertEquals($getFields, $scenario['getFields']);

      // Check api3 get
      $result = civicrm_api3('CustomGroup', 'get', [
        'check_permissions' => TRUE,
        'id' => ['IN' => array_merge($visibleGroups, $secretGroups)],
        'return' => ['id'],
      ]);
      $this->assertEquals(array_column($result['values'], 'id'), $scenario['expectedGroups']);

      $result = civicrm_api3('CustomField', 'get', [
        'check_permissions' => TRUE,
        'id' => ['IN' => array_merge($visibleFields, $secretFields)],
        'return' => ['id'],
      ]);
      $this->assertEquals(array_column($result['values'], 'id'), $scenario['expectedFields']);
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access all custom data', 'access CiviCRM', 'add contacts'];

    $cid = Contact::create()->setValues([
      'contact_type' => 'Individual',
      'first_name' => 'test123',
      'MyReadWriteSingle.MyField' => '123',
      'MyReadOnlySingle.MyField' => '456',
      'MySuperSecretSingle.MyField' => '789',
    ])->execute()->first()['id'];
    $this->registerTestRecord('Contact', $cid);

    // TEST SINGLE-VALUE CUSTOM GROUPS

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts'];

    // Ensure ACLs apply to APIv4 Contact.get
    $result = Contact::get()
      ->addWhere('id', '=', $cid)
      ->addSelect('custom.*')
      ->execute()->single();
    $this->assertSame('123', $result['MyReadWriteSingle.MyField']);
    $this->assertSame('456', $result['MyReadOnlySingle.MyField']);
    $this->assertArrayNotHasKey('MySuperSecretSingle.MyField', $result);

    // Ensure ACLs apply to APIv4 Individual.get
    $result = Individual::get()
      ->addWhere('id', '=', $cid)
      ->addSelect('custom.*')
      ->execute()->single();
    $this->assertSame('123', $result['MyReadWriteSingle.MyField']);
    $this->assertSame('456', $result['MyReadOnlySingle.MyField']);
    $this->assertArrayNotHasKey('MySuperSecretSingle.MyField', $result);

    // Ensure ACLs apply to APIv3 get
    $result = civicrm_api3('Contact', 'get', [
      'id' => $cid,
      'check_permissions' => 1,
      'return' => [$v3['single']['readWrite'], $v3['single']['readOnly'], $v3['single']['superSecret']],
    ])['values'][$cid];
    $this->assertSame('123', $result[$v3['single']['readWrite']]);
    $this->assertArrayNotHasKey($v3['single']['superSecret'], $result);
    $this->assertSame('456', $result[$v3['single']['readOnly']]);

    // Try to update all fields - ACLs will restrict based on write access
    Individual::update()->setValues([
      'id' => $cid,
      'first_name' => 'test1234',
      'MyReadWriteSingle.MyField' => '1234',
      'MyReadOnlySingle.MyField' => '4567',
      'MySuperSecretSingle.MyField' => '7890',
    ])->execute();

    // Verify only first name & readWrite field were altered by APIv4
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access all custom data', 'access CiviCRM', 'view all contacts', 'edit all contacts'];
    $result = Contact::get()
      ->addWhere('id', '=', $cid)
      ->addSelect('first_name', 'custom.*')
      ->execute()->single();
    $this->assertSame('test1234', $result['first_name']);
    $this->assertSame('1234', $result['MyReadWriteSingle.MyField']);
    $this->assertSame('456', $result['MyReadOnlySingle.MyField']);
    $this->assertSame('789', $result['MySuperSecretSingle.MyField']);

    // Try updating all fields with APIv3 - ACLs will restrict based on write access
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts'];
    civicrm_api3('Contact', 'create', [
      'check_permissions' => 1,
      'id' => $cid,
      'first_name' => 'test12345',
      $v3['single']['readWrite'] => '12345',
      $v3['single']['readOnly'] => '45678',
      $v3['single']['superSecret'] => '7890!',
    ]);

    // Verify only first name & readWrite field were altered by APIv3
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access all custom data', 'access CiviCRM', 'view all contacts', 'edit all contacts'];
    $result = Contact::get()
      ->addWhere('id', '=', $cid)
      ->addSelect('first_name', 'custom.*')
      ->execute()->single();
    $this->assertSame('test12345', $result['first_name']);
    $this->assertSame('12345', $result['MyReadWriteSingle.MyField']);
    $this->assertSame('456', $result['MyReadOnlySingle.MyField']);
    $this->assertSame('789', $result['MySuperSecretSingle.MyField']);

    // TEST MULTI-VALUE CUSTOM GROUPS

    $multiValues = [
      'MyReadWriteMulti' => ['red', 'blue'],
      'MyReadOnlyMulti' => ['purple', 'orange'],
      'MySuperSecretMulti' => ['brown', 'black'],
    ];
    foreach ($multiValues as $groupName => $values) {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access all custom data', 'access CiviCRM', 'view all contacts', 'edit all contacts'];
      foreach ($values as $value) {
        CustomValue::create($groupName)
          ->addValue('MyField', $value)
          ->addValue('entity_id', $cid)
          ->execute();
      }
      // Check that all but SuperSecret values can be read
      try {
        \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts'];
        $result = CustomValue::get($groupName)
          ->addWhere('entity_id', '=', $cid)
          ->addOrderBy('id')
          ->execute();
        if ($groupName === 'MySuperSecretMulti') {
          $this->fail('API call should have failed');
        }
        $this->assertEquals($values, $result->column('MyField'));
      }
      catch (\CRM_Core_Exception $e) {
        if ($groupName !== 'MySuperSecretMulti') {
          $this->fail('API get should have succeeded');
        }
      }
      // Check that it works via join also
      $result = Contact::get()
        ->addWhere('id', '=', $cid)
        ->addJoin("Custom_$groupName AS customGroup")
        ->addSelect("customGroup.MyField")
        ->execute();
      if ($groupName !== 'MySuperSecretMulti') {
        $this->assertEquals($values, $result->column("customGroup.MyField"));
      }
      else {
        foreach ($result as $row) {
          $this->assertArrayNotHasKey("customGroup.MyField", $row);
        }
      }
      // Same check but for Individual entity
      $result = Individual::get()
        ->addWhere('id', '=', $cid)
        ->addJoin("Custom_$groupName AS customGroup")
        ->addSelect("customGroup.MyField")
        ->execute();
      if ($groupName !== 'MySuperSecretMulti') {
        $this->assertEquals($values, $result->column("customGroup.MyField"));
      }
      else {
        foreach ($result as $row) {
          $this->assertArrayNotHasKey("customGroup.MyField", $row);
        }
      }
      try {
        CustomValue::create($groupName)
          ->addValue('MyField', 'new')
          ->addValue('entity_id', $cid)
          ->execute();
        if ($groupName !== 'MyReadWriteMulti') {
          $this->fail('API call should have failed');
        }
      }
      catch (\CRM_Core_Exception $e) {
        if ($groupName === 'MyReadWriteMulti') {
          $this->fail('API create should have succeeded');
        }
      }
    }
    // Try updating with APIv3
    civicrm_api3('Contact', 'create', [
      'check_permissions' => 1,
      'id' => $cid,
      'first_name' => 'test12345',
      // Should update the first record in the "readWrite" group
      $v3['multi']['readWrite'] . '_1' => 'changed1',
      // These 2 updates should fail due to ACLs
      $v3['multi']['readOnly'] . '_1' => 'changed2',
      $v3['multi']['superSecret'] . '_1' => 'changed3',
    ]);

    // Ensure only readWrite group has been modified
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access all custom data', 'access CiviCRM', 'view all contacts', 'edit all contacts'];
    $expectedValues = [
      'MyReadWriteMulti' => ['changed1', 'blue', 'new'],
      'MyReadOnlyMulti' => ['purple', 'orange'],
      'MySuperSecretMulti' => ['brown', 'black'],
    ];
    foreach ($expectedValues as $groupName => $expected) {
      $result = CustomValue::get($groupName)
        ->addWhere('entity_id', '=', $cid)
        ->addOrderBy('id')
        ->execute();
      $this->assertEquals($expected, $result->column('MyField'));
    }

  }

  public function testDeleteCustomValueRequiresContactWritePermission(): void {
    $customGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'AclDeleteMulti',
      'extends' => 'Individual',
      'is_multiple' => TRUE,
    ]);
    CustomField::create(FALSE)->setValues([
      'label' => 'MyField',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ])->execute();

    $editableGroup = $this->createTestRecord('Group', [
      'title' => 'Editable Contacts',
    ]);
    $editableContact = $this->createTestRecord('Individual', [
      'first_name' => 'Editable',
      'last_name' => 'Contact',
    ]);
    $readonlyContact = $this->createTestRecord('Individual', [
      'first_name' => 'ReadOnly',
      'last_name' => 'Contact',
    ]);
    $this->createTestRecord('GroupContact', [
      'group_id' => $editableGroup['id'],
      'contact_id' => $editableContact['id'],
      'status' => 'Added',
    ]);

    $editableValue = CustomValue::create($customGroup['name'], FALSE)
      ->addValue('entity_id', $editableContact['id'])
      ->addValue('MyField', 'can delete')
      ->execute()->single();
    $readonlyValue = CustomValue::create($customGroup['name'], FALSE)
      ->addValue('entity_id', $readonlyContact['id'])
      ->addValue('MyField', 'cannot delete')
      ->execute()->single();

    // Grant Edit ACL only to $editableGroup, and omit 'edit all contacts' from user permissions.
    $this->createLoggedInUser();
    $this->saveTestRecords('ACL', [
      'defaults' => [
        'entity_id' => 0,
        'operation' => 'Edit',
        'object_table' => 'civicrm_group',
      ],
      'records' => [
        [
          'name' => 'Edit EditableGroup',
          'object_id' => $editableGroup['id'],
        ],
      ],
    ]);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access all custom data',
      'view all contacts',
    ];

    // Deleting custom data on a contact without write access must be denied.
    try {
      CustomValue::delete($customGroup['name'])
        ->addWhere('id', '=', $readonlyValue['id'])
        ->execute();
      $this->fail('Expected UnauthorizedException when deleting custom value on non-editable contact');
    }
    catch (\Civi\API\Exception\UnauthorizedException $e) {
      // Expected
    }

    $remaining = CustomValue::get($customGroup['name'], FALSE)
      ->addWhere('id', '=', $readonlyValue['id'])
      ->execute();
    $this->assertCount(1, $remaining);

    // Deleting custom data on the contact with Edit ACL must succeed.
    CustomValue::delete($customGroup['name'])
      ->addWhere('id', '=', $editableValue['id'])
      ->execute();
    $remaining = CustomValue::get($customGroup['name'], FALSE)
      ->addWhere('id', '=', $editableValue['id'])
      ->execute();
    $this->assertCount(0, $remaining);
  }

  public function testCustomGroupWriteRequiresAccessAllCustomData(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM'];

    try {
      CustomGroup::create()
        ->setValues(['title' => 'Denied Group', 'extends' => 'Individual'])
        ->execute();
      $this->fail('Expected UnauthorizedException when creating a custom group without access all custom data');
    }
    catch (\Civi\API\Exception\UnauthorizedException $e) {
      // Expected
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM data', 'access all custom data'];
    $customGroup = CustomGroup::create()
      ->setValues(['title' => 'Allowed Group', 'extends' => 'Individual'])
      ->execute()->single();
    $this->registerTestRecord('CustomGroup', $customGroup['id']);
    $customField = CustomField::create()
      ->setValues(['label' => 'MyField', 'html_type' => 'Text', 'custom_group_id' => $customGroup['id']])
      ->execute()->single();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM data'];
    try {
      CustomField::update()
        ->addWhere('id', '=', $customField['id'])
        ->addValue('label', 'Changed')
        ->execute();
      $this->fail('Expected UnauthorizedException when updating a custom field without access all custom data');
    }
    catch (\Civi\API\Exception\UnauthorizedException $e) {
      // Expected
    }
    $this->assertSame('MyField', CustomField::get(FALSE)->addWhere('id', '=', $customField['id'])->execute()->single()['label']);
  }

  public function testAccessAllCustomDataDoesNotBypassContactACL(): void {
    $singleGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'ContactAclSingle',
      'extends' => 'Individual',
    ]);
    CustomField::create(FALSE)->setValues([
      'label' => 'MyField',
      'html_type' => 'Text',
      'custom_group_id' => $singleGroup['id'],
    ])->execute();
    $multiGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'ContactAclMulti',
      'extends' => 'Individual',
      'is_multiple' => TRUE,
    ]);
    CustomField::create(FALSE)->setValues([
      'label' => 'MyField',
      'html_type' => 'Text',
      'custom_group_id' => $multiGroup['id'],
    ])->execute();

    $visibleGroup = $this->createTestRecord('Group', ['title' => 'Visible Contacts']);
    $visibleContact = $this->createTestRecord('Individual', [
      'first_name' => 'Visible',
      'ContactAclSingle.MyField' => 'visible single',
    ]);
    $hiddenContact = $this->createTestRecord('Individual', [
      'first_name' => 'Hidden',
      'ContactAclSingle.MyField' => 'hidden single',
    ]);
    $this->createTestRecord('GroupContact', [
      'group_id' => $visibleGroup['id'],
      'contact_id' => $visibleContact['id'],
      'status' => 'Added',
    ]);
    foreach ([$visibleContact, $hiddenContact] as $contact) {
      CustomValue::create($multiGroup['name'], FALSE)
        ->addValue('entity_id', $contact['id'])
        ->addValue('MyField', $contact['first_name'] . ' multi')
        ->execute();
    }

    $this->createLoggedInUser();
    $this->createTestRecord('ACL', [
      'name' => 'View VisibleGroup',
      'entity_id' => 0,
      'operation' => 'View',
      'object_table' => 'civicrm_group',
      'object_id' => $visibleGroup['id'],
    ]);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access all custom data'];

    $contacts = Individual::get()
      ->addSelect('id', 'ContactAclSingle.MyField')
      ->addWhere('id', 'IN', [$visibleContact['id'], $hiddenContact['id']])
      ->execute();
    $this->assertSame([$visibleContact['id']], $contacts->column('id'));
    $this->assertSame('visible single', $contacts->single()['ContactAclSingle.MyField']);

    $values = CustomValue::get($multiGroup['name'])
      ->addWhere('entity_id', 'IN', [$visibleContact['id'], $hiddenContact['id']])
      ->execute();
    $this->assertSame([$visibleContact['id']], $values->column('entity_id'));
    $this->assertSame('Visible multi', $values->single()['MyField']);
  }

  /**
   * A custom field's options are part of its definition, so changing them needs 'access all custom data' too.
   */
  public function testCustomFieldOptionsRequireAccessAllCustomData(): void {
    $customGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'OptionsGroup',
      'extends' => 'Individual',
    ]);
    $customField = $this->createTestRecord('CustomField', [
      'label' => 'Colour',
      'custom_group_id' => $customGroup['id'],
      'html_type' => 'Select',
      'data_type' => 'String',
      'option_values' => ['r' => 'Red', 'g' => 'Green'],
    ]);
    $optionGroupID = CustomField::get(FALSE)
      ->addWhere('id', '=', $customField['id'])
      ->execute()->single()['option_group_id'];
    $optionValueID = OptionValue::get(FALSE)
      ->addWhere('option_group_id', '=', $optionGroupID)
      ->execute()->first()['id'];
    $checkValueAccess = fn(string $action, array $values) => OptionValue::checkAccess()
      ->setAction($action)
      ->setValues($values)
      ->execute()->first()['access'];
    $checkGroupAccess = fn(string $action, array $values) => OptionGroup::checkAccess()
      ->setAction($action)
      ->setValues($values)
      ->execute()->first()['access'];

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM'];
    $this->assertFalse($checkValueAccess('update', ['id' => $optionValueID, 'label' => 'Changed']));
    $this->assertFalse($checkValueAccess('create', ['option_group_id' => $optionGroupID, 'label' => 'Blue']));
    $this->assertFalse($checkGroupAccess('update', ['id' => $optionGroupID, 'title' => 'Changed']));

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM data', 'access all custom data'];
    $this->assertTrue($checkValueAccess('update', ['id' => $optionValueID, 'label' => 'Changed']));
    $this->assertTrue($checkValueAccess('create', ['option_group_id' => $optionGroupID, 'label' => 'Blue']));
    $this->assertTrue($checkGroupAccess('update', ['id' => $optionGroupID, 'title' => 'Changed']));
  }

  /**
   * APIv3 CustomValue doesn't apply custom group ACLs, so administrators need 'access all custom data' to use it.
   */
  public function testApi3CustomValueRequiresAccessAllCustomData(): void {
    $customGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'Api3Secret',
      'extends' => 'Individual',
    ]);
    $customField = $this->createTestRecord('CustomField', [
      'label' => 'Secret',
      'custom_group_id' => $customGroup['id'],
      'html_type' => 'Text',
      'data_type' => 'String',
    ]);
    $contact = $this->createTestRecord('Individual', [
      'first_name' => 'Api3',
      'Api3Secret.Secret' => 'hidden',
    ]);
    $this->createLoggedInUser();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM', 'view all contacts', 'edit all contacts'];
    foreach (['get', 'create'] as $action) {
      try {
        civicrm_api3('CustomValue', $action, [
          'entity_id' => $contact['id'],
          'custom_' . $customField['id'] => 'changed',
          'check_permissions' => 1,
        ]);
        $this->fail("APIv3 CustomValue.$action should require access all custom data");
      }
      catch (\CRM_Core_Exception $e) {
        $this->assertStringContainsString('access all custom data', $e->getMessage());
      }
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'access all custom data';
    $result = civicrm_api3('CustomValue', 'get', [
      'entity_id' => $contact['id'],
      'return.custom_' . $customField['id'] => 1,
      'check_permissions' => 1,
    ]);
    $this->assertSame('hidden', $result['values'][$customField['id']]['latest']);
  }

}
