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
 * Class CRM_Core_BAO_SchemaHandlerTest.
 *
 * These tests create and drop indexes on the civicrm_uf_join table. The indexes
 * being added and dropped we assume will never exist.
 * @group headless
 */
class CRM_Core_BAO_OptionGroupTest extends CiviUnitTestCase {

  /**
   * Test setup for every test.
   */
  public function setUp(): void {
    parent::setUp();
    $this->useTransaction(TRUE);
  }

  /**
   * Ensure only one option value exists after calling ensureOptionValueExists.
   */
  public function testEnsureOptionGroupExistsExistingValue(): void {
    CRM_Core_BAO_OptionGroup::ensureOptionGroupExists(['name' => 'contribution_status']);
    $this->callAPISuccessGetSingle('OptionGroup', ['name' => 'contribution_status']);
  }

  /**
   * Ensure only one option value exists adds a new value.
   */
  public function testEnsureOptionGroupExistsNewValue(): void {
    CRM_Core_BAO_OptionGroup::ensureOptionGroupExists(['name' => 'Bombed']);
    $optionGroups = $this->callAPISuccess('OptionValue', 'getoptions', ['context' => 'validate', 'field' => 'option_group_id'])['values'];
    $this->assertContains('bombed', $optionGroups);

    CRM_Core_BAO_OptionGroup::ensureOptionGroupExists(['name' => 'Bombed Again']);
    $optionGroups = $this->callAPISuccess('OptionValue', 'getoptions', ['context' => 'validate', 'field' => 'option_group_id'])['values'];
    $this->assertContains('bombed_again', $optionGroups);
  }

  public function testGetIdByName(): void {
    $genderID = (int) CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_option_group WHERE name = 'gender'");
    $this->assertSame($genderID, CRM_Core_BAO_OptionGroup::getIdByName('gender'));
    $this->assertNull(CRM_Core_BAO_OptionGroup::getIdByName('no_such_group'));
  }

  public function testGetNameById(): void {
    $genderID = (int) CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_option_group WHERE name = 'gender'");
    $this->assertSame('gender', CRM_Core_BAO_OptionGroup::getNameById($genderID));
    $this->assertNull(CRM_Core_BAO_OptionGroup::getNameById(999999));
  }

}
