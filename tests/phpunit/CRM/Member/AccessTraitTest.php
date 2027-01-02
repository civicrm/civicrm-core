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

use Civi\Api4\Membership;
use Civi\Test\ACLPermissionTrait;
use Civi\Test\EntityTrait;
use Civi\Test\HeadlessInterface;

/**
 * Test that membership writes enforce contact access, in particular that
 * the member of an existing membership cannot be changed by a user who may
 * not edit all contacts (dev/core#7051).
 *
 * @group headless
 */
class CRM_Member_AccessTraitTest extends CiviUnitTestCase implements HeadlessInterface {

  use ACLPermissionTrait;
  use EntityTrait;

  public function setUpHeadless(): \Civi\Test\CiviEnvBuilder {
    return \Civi\Test::headless()->apply();
  }

  public function tearDown(): void {
    $this->setPermissions(NULL);
    CRM_Utils_Hook::singleton()->reset();
    CRM_Core_Session::singleton()->reset();
    $this->quickCleanup([
      'civicrm_uf_match', 'civicrm_membership_log', 'civicrm_membership_payment',
      'civicrm_membership', 'civicrm_membership_type', 'civicrm_contact',
    ], TRUE);
    parent::tearDown();
  }

  /**
   * @throws \CRM_Core_Exception
   */
  private function createMembership(array $values = []): array {
    $contact = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'member');
    $otherContact = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'other_member');
    $this->createTestEntity('Contact', ['organization_name' => 'Membership Org'], 'member_org');
    $this->createTestEntity('MembershipType', [
      'name' => 'Rolling Type ' . CRM_Utils_String::createRandom(6, CRM_Utils_String::ALPHANUMERIC),
      'member_of_contact_id' => $this->getTestEntityID('Contact', 'member_org'),
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'financial_type_id:name' => 'Member Dues',
    ], 'membership_type');
    $membership = $this->createTestEntity('Membership', $values + [
      'contact_id' => $contact['id'],
      'membership_type_id' => $this->getTestEntityID('MembershipType', 'membership_type'),
    ], 'membership');
    return [
      'membership' => $membership,
      'oldContactID' => $contact['id'],
      'newContactID' => $otherContact['id'],
    ];
  }

  /**
   * The member of an existing membership cannot be changed without
   * 'edit all contacts' permission.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSaveCannotChangeContactIDWithoutEditAllContacts(): void {
    $fixtures = $this->createMembership();
    $this->createLoggedInUser();
    // The contacts themselves are accessible; it is the contact_id *change* that must be denied.
    $this->allowedContacts = [$fixtures['oldContactID'], $fixtures['newContactID']];
    $this->setPermissions(['access CiviCRM', 'edit memberships']);
    $this->hookClass->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);

    $threw = FALSE;
    try {
      CRM_Member_BAO_Membership::writeRecord([
        'id' => $fixtures['membership']['id'],
        'contact_id' => $fixtures['newContactID'],
        'check_permissions' => TRUE,
      ]);
    }
    catch (\Civi\API\Exception\UnauthorizedException $e) {
      $threw = TRUE;
      $this->assertStringContainsString('Cannot change the contact_id of an existing Membership.', $e->getMessage());
    }
    $this->assertTrue($threw, 'Expected UnauthorizedException when changing membership contact_id');
  }

  /**
   * A user with 'edit all contacts' permission may reassign the member of
   * an existing membership.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSaveCanChangeContactIDWithEditAllContacts(): void {
    $fixtures = $this->createMembership();
    $this->createLoggedInUser();
    $this->allowedContacts = [$fixtures['oldContactID'], $fixtures['newContactID']];
    $this->setPermissions(['access CiviCRM', 'edit memberships', 'edit all contacts']);
    $this->hookClass->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);

    CRM_Member_BAO_Membership::writeRecord([
      'id' => $fixtures['membership']['id'],
      'contact_id' => $fixtures['newContactID'],
      'check_permissions' => TRUE,
    ]);
    $stored = Membership::get(FALSE)->addWhere('id', '=', $fixtures['membership']['id'])->execute()->single();
    $this->assertSame($fixtures['newContactID'], $stored['contact_id']);
  }

  /**
   * Deleting a membership with preserve_contribution must also enforce
   * contact access.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDeletePreserveContributionEnforcesContactAccess(): void {
    $fixtures = $this->createMembership();
    $this->createLoggedInUser();
    $this->allowedContacts = [$fixtures['newContactID']];
    $this->setPermissions(['access CiviCRM', 'delete in CiviMember']);
    $this->hookClass->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);

    $threw = FALSE;
    try {
      civicrm_api3('Membership', 'delete', [
        'id' => $fixtures['membership']['id'],
        'preserve_contribution' => 1,
        'check_permissions' => 1,
      ]);
    }
    catch (\CRM_Core_Exception $e) {
      $threw = TRUE;
      $this->assertStringContainsString('Permission denied to modify contact record', $e->getMessage());
    }
    $this->assertTrue($threw, 'Expected UnauthorizedException when deleting membership of inaccessible contact');
    $stored = Membership::get(FALSE)->addWhere('id', '=', $fixtures['membership']['id'])->execute()->first();
    $this->assertNotEmpty($stored);
  }

}
