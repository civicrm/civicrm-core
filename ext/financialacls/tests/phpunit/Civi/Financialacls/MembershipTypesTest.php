<?php

namespace Civi\Financialacls;

use Civi\Api4\Generic\Result;
use Civi\Api4\MembershipType;
use Civi\Api4\SearchDisplay;

// I fought the Autoloader and the autoloader won.
require_once 'BaseTestClass.php';

/**
 * @group headless
 */
class MembershipTypesTest extends BaseTestClass {

  /**
   * The Membership Types screen needs SearchKit and FormBuilder.
   */
  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform', 'civi_member'])
      ->installMe(__DIR__)
      ->apply();
  }

  public function tearDown(): void {
    MembershipType::delete(FALSE)->addWhere('id', '>', 0)->execute();
    parent::tearDown();
  }

  /**
   * Test buildMembershipTypes.
   */
  public function testMembershipTypesHook(): void {
    $types = $this->setUpMembershipTypesACLLimited();
    $permissionedTypes = \CRM_Member_BAO_Membership::buildMembershipTypeValues(new \CRM_Member_Form_Membership());
    $this->assertEquals([$types['Go for it']['id']], array_keys($permissionedTypes));
  }

  /**
   * Test the Membership Types admin screen (SearchKit display).
   *
   * Types the user can't view are hidden, and Edit / Enable / Disable / Delete
   * are only offered with the matching financial type permissions.
   */
  public function testMembershipTypeSearchDisplay(): void {
    $types = $this->setUpMembershipTypesACLLimited();
    $basePermissions = \CRM_Core_Config::singleton()->userPermissionClass->permissions;
    $basePermissions[] = 'administer CiviCRM data';
    $this->setPermissions($basePermissions);

    $rows = $this->getMembershipTypeDisplayRows();
    $this->assertSame([$types['Go for it']['id']], array_keys($rows));
    $this->assertSame(['Edit', 'Disable', 'Delete'], $rows[$types['Go for it']['id']]);

    // Without edit permission, only Delete is left.
    $this->setPermissions(array_diff($basePermissions, ['edit contributions of type Donation']));
    $rows = $this->getMembershipTypeDisplayRows();
    $this->assertSame(['Delete'], $rows[$types['Go for it']['id']]);

    // Without delete permission, Delete goes.
    $this->setPermissions(array_diff($basePermissions, ['delete contributions of type Donation']));
    $rows = $this->getMembershipTypeDisplayRows();
    $this->assertSame(['Edit', 'Disable'], $rows[$types['Go for it']['id']]);
  }

  /**
   * Creating a membership type needs the 'add' permission for its financial type.
   */
  public function testMembershipTypeCreateFinancialType(): void {
    $this->setupLoggedInUserWithLimitedFinancialTypeAccess();
    $this->setPermissions(array_merge(\CRM_Core_Config::singleton()->userPermissionClass->permissions, ['administer CiviCRM data']));
    $values = ['period_type' => 'rolling', 'member_of_contact_id' => 1, 'duration_unit' => 'month'];
    MembershipType::create()
      ->setValues($values + ['title' => 'Allowed', 'financial_type_id:name' => 'Donation'])
      ->execute();
    $this->expectException(\CRM_Core_Exception::class);
    MembershipType::create()
      ->setValues($values + ['title' => 'Refused', 'financial_type_id:name' => 'Member Dues'])
      ->execute();
  }

  /**
   * Run the Membership Types display and get the row links.
   *
   * @return array
   *   Link texts, keyed by membership type id.
   */
  private function getMembershipTypeDisplayRows(): array {
    $result = SearchDisplay::run()
      ->setSavedSearch('Administer_Membership_Types')
      ->setDisplay('Membership_Types_Table')
      ->setAfform('afsearchAdministerMembershipTypes')
      ->execute();
    $rows = [];
    foreach ($result as $row) {
      $links = [];
      foreach ($row['columns'] as $column) {
        foreach ($column['links'] ?? [] as $link) {
          $links[] = $link['text'];
        }
      }
      $rows[$row['key']] = $links;
    }
    return $rows;
  }

  /**
   * Set up a membership scenario where the user can access one type but not the other.
   *
   * @return \Civi\Api4\Generic\Result
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  protected function setUpMembershipTypesACLLimited(): Result {
    $types = MembershipType::save(FALSE)
      ->setRecords([
        ['title' => 'Forbidden', 'financial_type_id:name' => 'Member Dues', 'weight' => 1],
        ['title' => 'Go for it', 'financial_type_id:name' => 'Donation', 'weight' => 2],
      ])
      ->setDefaults(['period_type' => 'rolling', 'member_of_contact_id' => 1, 'duration_unit' => 'month'])
      ->execute()
      ->indexBy('title');
    $this->setupLoggedInUserWithLimitedFinancialTypeAccess();
    return $types;
  }

}
