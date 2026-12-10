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

use api\v4\Api4TestBase;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class OptionValueTest extends Api4TestBase implements TransactionalInterface {

  public function testNullDefault(): void {
    OptionGroup::create(FALSE)
      ->addValue('name', 'myTestGroup')
      ->addValue('title', 'myTestGroup')
      ->execute();

    $defaultId = OptionValue::create()
      ->addValue('option_group_id.name', 'myTestGroup')
      ->addValue('label', 'One')
      ->addValue('value', 1)
      ->addValue('is_default', TRUE)
      ->execute()->first()['id'];

    $this->assertTrue($this->getTestRecord('OptionValue', $defaultId)['is_default']);

    // Now create a second option with is_default set to null.
    // This should result in false (not null) and not interfere with the default setting in option one
    $twoId = OptionValue::create()
      ->addValue('option_group_id.name', 'myTestGroup')
      ->addValue('label', 'Two')
      ->addValue('value', 2)
      ->addValue('is_default', NULL)
      ->execute()->first()['id'];

    $two = $this->getTestRecord('OptionValue', $twoId);
    $this->assertFalse($two['is_default']);
    $this->assertFalse($two['is_optgroup']);
    $this->assertFalse($two['is_reserved']);
    $this->assertTrue($two['is_active']);
    $this->assertTrue($this->getTestRecord('OptionValue', $defaultId)['is_default']);

    // Creating a third option with is_default set to false should also preserve the existing default
    OptionValue::create()
      ->addValue('option_group_id.name', 'myTestGroup')
      ->addValue('label', 'Three')
      ->addValue('value', 3)
      ->addValue('is_default', FALSE)
      ->execute();

    $this->assertTrue($this->getTestRecord('OptionValue', $defaultId)['is_default']);
  }

  /**
   * Changing option values needs 'administer CiviCRM data', plus extra permissions for some groups.
   */
  public function testWritePermissionsByGroup(): void {
    $genderID = OptionValue::get(FALSE)->addWhere('option_group_id:name', '=', 'gender')->execute()->first()['id'];
    $eventTypeID = OptionValue::get(FALSE)->addWhere('option_group_id:name', '=', 'event_type')->execute()->first()['id'];
    $userPermissions = \CRM_Core_Config::singleton()->userPermissionClass;
    $checkAccess = fn(string $action, array $values) => OptionValue::checkAccess()
      ->setAction($action)
      ->setValues($values)
      ->execute()->first()['access'];

    $userPermissions->permissions = ['access CiviCRM'];
    $this->assertFalse($checkAccess('update', ['id' => $genderID]));

    $userPermissions->permissions = ['administer CiviCRM data'];
    $this->assertTrue($checkAccess('update', ['id' => $genderID]));
    $this->assertFalse($checkAccess('update', ['id' => $eventTypeID]));
    $this->assertFalse($checkAccess('create', ['option_group_id:name' => 'event_type', 'label' => 'Test']));
    $this->assertFalse($checkAccess('create', ['option_group_id:name' => 'safe_file_extension', 'label' => 'php']));
    $this->assertFalse($checkAccess('create', ['option_group_id.name' => 'safe_file_extension', 'label' => 'php']));
    // Moving a value out of a restricted group needs that group's permission too
    $safeExtensionID = OptionValue::get(FALSE)->addWhere('option_group_id:name', '=', 'safe_file_extension')->execute()->first()['id'];
    $this->assertFalse($checkAccess('update', ['id' => $safeExtensionID, 'option_group_id:name' => 'gender']));
    // APIv3 checks the same permissions
    try {
      civicrm_api3('OptionValue', 'create', ['option_group_id' => 'safe_file_extension', 'label' => 'php', 'check_permissions' => 1]);
      $this->fail('APIv3 should refuse to add a safe file extension without administer CiviCRM system');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('permission', $e->getMessage());
    }

    $userPermissions->permissions = ['administer CiviCRM data', 'access CiviEvent'];
    $this->assertTrue($checkAccess('update', ['id' => $eventTypeID]));
    $this->assertTrue($checkAccess('create', ['option_group_id:name' => 'event_type', 'label' => 'Test']));
  }

  /**
   * Changing or deleting an option group needs the same extra permissions as its values,
   * so renaming a group can't get round them.
   */
  public function testGroupWritePermissions(): void {
    $genderGroupID = \CRM_Core_BAO_OptionGroup::getIdByName('gender');
    $safeExtensionGroupID = \CRM_Core_BAO_OptionGroup::getIdByName('safe_file_extension');
    $userPermissions = \CRM_Core_Config::singleton()->userPermissionClass;
    $checkAccess = fn(string $action, array $values) => OptionGroup::checkAccess()
      ->setAction($action)
      ->setValues($values)
      ->execute()->first()['access'];

    $userPermissions->permissions = ['administer CiviCRM data'];
    $this->assertTrue($checkAccess('update', ['id' => $genderGroupID]));
    $this->assertFalse($checkAccess('update', ['id' => $safeExtensionGroupID, 'name' => 'tmp']));
    $this->assertFalse($checkAccess('update', ['id' => $genderGroupID, 'name' => 'safe_file_extension']));
    $this->assertFalse($checkAccess('delete', ['id' => $genderGroupID]));
    try {
      civicrm_api3('OptionGroup', 'create', ['id' => $safeExtensionGroupID, 'name' => 'tmp', 'check_permissions' => 1]);
      $this->fail('APIv3 should refuse to rename safe_file_extension without administer CiviCRM system');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('permission', $e->getMessage());
    }
    $this->assertSame('safe_file_extension', \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_OptionGroup', $safeExtensionGroupID, 'name', 'id', TRUE));

    $userPermissions->permissions = ['administer CiviCRM data', 'administer CiviCRM system'];
    $this->assertTrue($checkAccess('update', ['id' => $safeExtensionGroupID, 'name' => 'tmp']));

    $userPermissions->permissions = ['administer CiviCRM'];
    $this->assertTrue($checkAccess('delete', ['id' => $genderGroupID]));
  }

  public function testUpdateWeights(): void {
    $getValues = function($groupName) {
      return OptionValue::get(FALSE)
        ->addWhere('option_group_id.name', '=', $groupName)
        ->addOrderBy('weight')
        ->execute()->column('weight', 'value');
    };

    // Create 2 option groups. Control group is to ensure updating one doesn't affect the other
    foreach (['controlGroup', 'experimentalGroup'] as $groupName) {
      OptionGroup::create(FALSE)
        ->addValue('name', $groupName)
        ->execute();
      $sampleData = [
        ['label' => 'One', 'value' => 1],
        ['label' => 'Two', 'value' => 2],
        ['label' => 'Three', 'value' => 3],
        ['label' => 'Four', 'value' => 4],
      ];
      OptionValue::save(FALSE)
        ->setRecords($sampleData)
        ->addDefault('option_group_id.name', $groupName)
        ->execute();
      // Default weights should have been set during create
      $this->assertEquals([1 => 1, 2 => 2, 3 => 3, 4 => 4], $getValues($groupName));
    }

    // Move first option to last position
    OptionValue::update(FALSE)
      ->addWhere('option_group_id.name', '=', 'experimentalGroup')
      ->addWhere('value', '=', 1)
      ->addValue('weight', 4)
      ->execute();
    // Experimental group should be updated, control group should not
    $this->assertEquals([2 => 1, 3 => 2, 4 => 3, 1 => 4], $getValues('experimentalGroup'));
    $this->assertEquals([1 => 1, 2 => 2, 3 => 3, 4 => 4], $getValues('controlGroup'));

    // Move 2nd (new first) option to last position
    OptionValue::update(FALSE)
      ->addWhere('option_group_id.name', '=', 'experimentalGroup')
      ->addWhere('value', '=', 2)
      ->addValue('weight', 4)
      ->execute();
    // Experimental group should be updated, control group should not
    $this->assertEquals([3 => 1, 4 => 2, 1 => 3, 2 => 4], $getValues('experimentalGroup'));
    $this->assertEquals([1 => 1, 2 => 2, 3 => 3, 4 => 4], $getValues('controlGroup'));

    // Move last option to first position
    OptionValue::update(FALSE)
      ->addWhere('option_group_id.name', '=', 'experimentalGroup')
      ->addWhere('value', '=', 2)
      ->addValue('weight', 1)
      ->execute();
    // Experimental group should be updated, control group should not
    $this->assertEquals([2 => 1, 3 => 2, 4 => 3, 1 => 4], $getValues('experimentalGroup'));
    $this->assertEquals([1 => 1, 2 => 2, 3 => 3, 4 => 4], $getValues('controlGroup'));

    // Same thing again - should have no impact
    OptionValue::update(FALSE)
      ->addWhere('option_group_id.name', '=', 'experimentalGroup')
      ->addWhere('value', '=', 2)
      ->addValue('weight', 1)
      ->execute();
    // Nothing should have changed
    $this->assertEquals([2 => 1, 3 => 2, 4 => 3, 1 => 4], $getValues('experimentalGroup'));
    $this->assertEquals([1 => 1, 2 => 2, 3 => 3, 4 => 4], $getValues('controlGroup'));
  }

  public function testEnsureOptionGroupExistsNewValue(): void {
    OptionGroup::create(FALSE)
      ->addValue('name', 'Bombed')
      ->addValue('title', 'Bombed')
      ->execute();
    $optionGroups = OptionValue::getFields(FALSE)
      ->addWhere('name', '=', 'option_group_id')
      ->setLoadOptions(TRUE)
      ->execute()->first()['options'];
    $this->assertContains('Bombed', $optionGroups);

    OptionGroup::create(FALSE)
      ->addValue('name', 'Bombed Again')
      ->addValue('title', 'Bombed Again')
      ->execute();
    $optionGroups = OptionValue::getFields(FALSE)
      ->addWhere('name', '=', 'option_group_id')
      ->setLoadOptions(TRUE)
      ->execute()->first()['options'];
    $this->assertContains('Bombed Again', $optionGroups);
  }

  /**
   * Tests legacy adapter for accessing SiteEmailAddress via the OptionValue api
   * @see \Civi\API\Subscriber\SiteEmailLegacyOptionValueAdapter
   */
  public function testLegacyFromEmailAddressOptionGroup(): void {
    $email1 = OptionValue::create(FALSE)
      ->addValue('option_group_id.name', 'from_email_address')
      ->addValue('label', '"Legacy Test1"   <spaces@get.removed>')
      ->execute()->single();
    $email2 = OptionValue::create(FALSE)
      ->addValue('option_group_id:name', 'from_email_address')
      ->addValue('name', ' "Legacy Test2"<no@space.ok> ')
      ->execute()->single();

    $allEmails = OptionValue::get(FALSE)
      ->addSelect('label', 'domain_id')
      ->addWhere('option_group_id.name', '=', 'from_email_address')
      ->execute()->indexBy('id');

    $this->assertSame('"Legacy Test1" <spaces@get.removed>', $allEmails[$email1['id']]['label']);
    $this->assertSame('"Legacy Test2" <no@space.ok>', $allEmails[$email2['id']]['name']);
    $this->assertEquals(\CRM_Core_Config::domainID(), $allEmails[$email1['id']]['domain_id']);

    $result = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'from_email_address')
      ->addWhere('label', '=', '"Legacy Test1" <spaces@get.removed>')
      ->addWhere('value', '=', $email1['id'])
      ->addOrderBy('weight')
      ->execute()->single();
    $this->assertSame('"Legacy Test1" <spaces@get.removed>', $result['label']);
    $this->assertSame('1', $result['weight']);

    $result = OptionValue::update(FALSE)
      ->addWhere('option_group_id:name', '=', 'from_email_address')
      ->addWhere('label', 'LIKE', '%Legacy Test1%')
      ->addValue('label', '"Updated Test1" <my@new.email>')
      ->execute()->single();

    $result = OptionValue::get(FALSE)
      ->addWhere('option_group_id.name', '=', 'from_email_address')
      ->addWhere('value', '=', $email1['id'])
      ->execute()->single();
    $this->assertSame('"Updated Test1" <my@new.email>', $result['label']);
  }

  /**
   * Tests the computed 'payment_instrument_fields' field, which decodes a payment_instrument
   * option value's 'grouping' column into the list of back-office payment fields it should show.
   *
   * @see \Civi\Api4\Service\Spec\Provider\OptionValueGetSpecProvider
   */
  public function testPaymentInstrumentFields(): void {
    $checkInstrument = OptionValue::create(FALSE)
      ->addValue('option_group_id:name', 'payment_instrument')
      ->addValue('label', 'International Check')
      ->addValue('name', 'International Check')
      ->addValue('value', 90)
      ->addValue('grouping', json_encode(['check_number']))
      ->execute()->single();

    $cardInstrument = OptionValue::create(FALSE)
      ->addValue('option_group_id:name', 'payment_instrument')
      ->addValue('label', 'Store Card')
      ->addValue('name', 'Store Card')
      ->addValue('value', 91)
      ->addValue('grouping', json_encode(['card_type_id', 'pan_truncation']))
      ->execute()->single();

    $ungroupedInstrument = OptionValue::create(FALSE)
      ->addValue('option_group_id:name', 'payment_instrument')
      ->addValue('label', 'Money Order')
      ->addValue('name', 'Money Order')
      ->addValue('value', 92)
      ->execute()->single();

    $fieldsByID = OptionValue::get(FALSE)
      ->addSelect('value', 'payment_instrument_fields')
      ->addWhere('option_group_id:name', '=', 'payment_instrument')
      ->execute()->column('payment_instrument_fields', 'value');

    $this->assertEquals(['check_number'], $fieldsByID[$checkInstrument['value']]);
    $this->assertEquals(['card_type_id', 'pan_truncation'], $fieldsByID[$cardInstrument['value']]);
    $this->assertEquals([], $fieldsByID[$ungroupedInstrument['value']]);
  }

}
