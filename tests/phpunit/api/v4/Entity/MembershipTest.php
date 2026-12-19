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
use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Api4\Domain;
use Civi\Api4\Membership;
use Civi\Api4\MembershipLog;
use Civi\Api4\MembershipType;
use Civi\Test\EntityTrait;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class MembershipTest extends Api4TestBase implements TransactionalInterface {
  use EntityTrait;

  public function testUpdateWeights(): void {
    $getValues = function($domain) {
      return MembershipType::get(FALSE)
        ->addWhere('domain_id.name', '=', $domain)
        ->addOrderBy('weight')
        ->execute()->column('weight', 'title');
    };

    // Create 2 domains. Control domain is to ensure updating one doesn't affect the other
    foreach (['controlDomain', 'experimentalDomain'] as $domain) {
      Domain::create(FALSE)
        ->addValue('name', $domain)
        ->addValue('version', \CRM_Utils_System::version())
        ->execute();
      $sampleData = [
        ['title' => 'One'],
        ['title' => 'Two'],
        ['title' => 'Three'],
        ['title' => 'Four'],
      ];
      MembershipType::save(FALSE)
        ->setRecords($sampleData)
        ->addDefault('domain_id.name', $domain)
        ->addDefault('financial_type_id:name', 'Donation')
        ->addDefault('duration_unit', 'day')
        ->addDefault('period_type', 'rolling')
        ->addDefault('member_of_contact_id', Contact::create(FALSE)
          ->addValue('organization_name', $domain)->execute()->first()['id'])
        ->execute();
      $this->assertEquals(['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4], $getValues($domain));
    }

    // Move first option to third position
    MembershipType::update(FALSE)
      ->addWhere('domain_id.name', '=', 'experimentalDomain')
      ->addWhere('title', '=', 'One')
      ->addValue('weight', 3)
      ->execute();
    // Experimental domain should be updated, control domain should not
    $this->assertEquals(['Two' => 1, 'Three' => 2, 'One' => 3, 'Four' => 4], $getValues('experimentalDomain'));
    $this->assertEquals(['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4], $getValues('controlDomain'));

  }

  /**
   * Test getting options
   */
  public function testGetOptions(): void {
    $fields = MembershipType::getFields(FALSE)
      ->setLoadOptions(['name', 'id', 'label'])
      ->execute()->indexBy('name');
    $this->assertSame('rolling', $fields['period_type']['options'][0]['name']);
    $this->assertSame('rolling', $fields['period_type']['options'][0]['id']);
    $this->assertSame('Rolling', $fields['period_type']['options'][0]['label']);
  }

  public function testGetIsMembershipNew() : void {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'domain_id' => 1,
      'financial_type_id:name' => 'Member Dues',
      'is_active' => 1,
      'sequential' => 1,
      'visibility' => 'Public',
    ]);
    $this->createTestEntity('Contact', ['first_name' => 'Bob', 'contact_type' => 'Individual'], 1);
    $this->createTestEntity('Contact', ['first_name' => 'Bob too', 'contact_type' => 'Individual'], 2);
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact'][1],
      'start_date' => 'now',
      'membership_type_id:name' => 'General',
      'status_id:name' => 'New',
    ], 1);
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact'][2],
      'start_date' => '4 months ago',
      'membership_type_id:name' => 'General',
      'status_id:name' => 'Current',
    ], 2);
    $memberships = Membership::get()->addSelect('status_id.is_new')
      ->addWhere('id', 'IN', $this->ids['Membership'])
      ->addOrderBy('id')
      ->execute();
    $this->assertTrue($memberships[0]['status_id.is_new']);
    $this->assertFalse($memberships[1]['status_id.is_new']);
  }

  /**
   * An update that names neither status nor override keeps an overridden status.
   */
  public function testUpdateKeepsOverriddenStatus(): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2020-12-31', TRUE);

    Membership::update()->addWhere('id', '=', $membership['id'])->addValue('source', 'Changed')->execute();

    $updated = Membership::get()->addSelect('status_id:name', 'is_override')->addWhere('id', '=', $membership['id'])->execute()->single();
    $this->assertSame('Current', $updated['status_id:name']);
    $this->assertTrue($updated['is_override']);
  }

  /**
   * Saving a whole record with unchanged dates keeps a pending status.
   */
  public function testSavingUnchangedDatesKeepsPendingStatus(): void {
    $membership = $this->createGeneralMembership('Pending', date('Y-m-d'), date('Y-m-d', strtotime('+1 year -1 day')));

    Membership::save()->addRecord([
      'id' => $membership['id'],
      'join_date' => $membership['join_date'],
      'start_date' => $membership['start_date'],
      'end_date' => $membership['end_date'],
      'source' => 'Changed',
    ])->execute();

    $this->assertSame('Pending', $this->getStatusName($membership['id']));
  }

  /**
   * An update that changes a date recalculates the status.
   */
  public function testUpdateChangingEndDateRecalculatesStatus(): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2020-12-31');

    Membership::update()->addWhere('id', '=', $membership['id'])->addValue('end_date', '2021-12-31')->execute();

    $this->assertSame('Expired', $this->getStatusName($membership['id']));
  }

  /**
   * Creating through APIv4 fills in dates and status and records the signup and the log.
   */
  public function testCreateFillsDatesStatusActivityAndLog(): void {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
    ]);
    $this->createTestEntity('Contact', ['first_name' => 'Bob', 'contact_type' => 'Individual']);

    $membershipID = Membership::create()->setValues([
      'contact_id' => $this->ids['Contact']['default'],
      'membership_type_id:name' => 'General',
      'join_date' => date('Y-m-d'),
    ])->execute()->single()['id'];

    $membership = Membership::get()->addSelect('start_date', 'end_date', 'status_id:name')->addWhere('id', '=', $membershipID)->execute()->single();
    $this->assertSame(date('Y-m-d'), $membership['start_date']);
    $this->assertSame(date('Y-m-d', strtotime('+1 year -1 day')), $membership['end_date']);
    $this->assertSame('New', $membership['status_id:name']);
    $this->assertSame(1, Activity::get()->addWhere('source_record_id', '=', $membershipID)->addWhere('activity_type_id:name', '=', 'Membership Signup')->execute()->count());
    $this->assertSame(1, MembershipLog::get()->addWhere('membership_id', '=', $membershipID)->execute()->count());
  }

  public static function nestedSavePriorities(): array {
    return [
      'nested save in an extension pre hook' => [\Civi\Core\CiviEventDispatcher::DEFAULT_HOOK_PRIORITY, ['Current', 'Grace'], ['Grace', 'Expired']],
      'nested save after the prior values are read' => [-300, ['Current', 'Grace'], ['Current', 'Expired']],
    ];
  }

  /**
   * A pre hook that saves the membership again yields one status change activity per save.
   *
   * @dataProvider nestedSavePriorities
   */
  public function testNestedSaveOfSameMembershipRecordsEachStatusChange(int $priority, array $nestedChange, array $outerChange): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2030-12-31');
    $nested = FALSE;
    $listener = function (\Civi\Core\Event\PreEvent $event) use ($membership, &$nested): void {
      if ($event->entity === 'Membership' && !$nested) {
        $nested = TRUE;
        Membership::update(FALSE)->addWhere('id', '=', $membership['id'])->addValue('status_id:name', 'Grace')->execute();
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_pre', $listener, $priority);
    try {
      Membership::update()->addWhere('id', '=', $membership['id'])->addValue('status_id:name', 'Expired')->execute();
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_pre', $listener);
    }

    $subjects = Activity::get()->addSelect('subject')
      ->addWhere('source_record_id', '=', $membership['id'])
      ->addWhere('activity_type_id:name', '=', 'Change Membership Status')
      ->addOrderBy('id')
      ->execute()->column('subject');
    $this->assertSame([
      "Status changed from {$nestedChange[0]} to {$nestedChange[1]}",
      "Status changed from {$outerChange[0]} to {$outerChange[1]}",
    ], $subjects);
  }

  /**
   * Setting a date to NULL on update clears it and recalculates the status.
   */
  public function testUpdateClearsEndDate(): void {
    $membership = $this->createGeneralMembership('Expired', '2020-01-01', '2020-12-31');
    Membership::update()->addWhere('id', '=', $membership['id'])->addValue('end_date', NULL)->execute();

    $saved = Membership::get()->addSelect('end_date', 'status_id:name')->addWhere('id', '=', $membership['id'])->execute()->single();
    $this->assertNull($saved['end_date']);
    $this->assertSame('Current', $saved['status_id:name']);
  }

  /**
   * Updating the owner membership expires the inherited membership of a relationship that has ended.
   */
  public function testUpdateExpiresInheritedMembershipOfPastRelationship(): void {
    $owner = $this->createCorporateMembershipWithEmployee('+1 month');
    $inherited = Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute()->single();
    // The relationship ends by the passing of time, not by an edit.
    \CRM_Core_DAO::executeQuery('UPDATE civicrm_relationship SET end_date = %1 WHERE id = %2', [
      1 => [date('Y-m-d', strtotime('-1 day')), 'String'],
      2 => [$this->ids['Relationship']['default'], 'Positive'],
    ]);

    Membership::update()->addWhere('id', '=', $owner['id'])->addValue('source', 'Renewed')->execute();

    $after = Membership::get()->addSelect('status_id.is_current_member')->addWhere('id', '=', $inherited['id'])->execute();
    $this->assertCount(1, $after);
    $this->assertFalse($after[0]['status_id.is_current_member']);
  }

  /**
   * Ending the relationship deletes the inherited membership.
   */
  public function testEndingRelationshipDeletesInheritedMembership(): void {
    $owner = $this->createCorporateMembershipWithEmployee(NULL);
    $this->assertCount(1, Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute());

    \Civi\Api4\Relationship::update()->addWhere('id', '=', $this->ids['Relationship']['default'])
      ->addValue('end_date', date('Y-m-d', strtotime('-1 day')))->execute();

    $this->assertCount(0, Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute());
  }

  /**
   * Extension post hooks see the owner membership before its inherited memberships are created.
   */
  public function testPostHookOfOwnerRunsBeforeInheritedMembershipsAreCreated(): void {
    $inheritedCountsSeen = [];
    $listener = function (\Civi\Core\Event\PostEvent $event) use (&$inheritedCountsSeen): void {
      if ($event->entity === 'Membership' && $event->action === 'create' && empty($event->object->owner_membership_id)) {
        $inheritedCountsSeen[] = Membership::get(FALSE)->addWhere('owner_membership_id', '=', $event->id)->execute()->count();
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_post', $listener, \Civi\Core\CiviEventDispatcher::DEFAULT_HOOK_PRIORITY);
    try {
      $this->createCorporateMembershipWithEmployee(NULL);
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_post', $listener);
    }
    $this->assertSame([0], $inheritedCountsSeen);
  }

  /**
   * The status job records one status change activity and one log entry per change.
   */
  public function testStatusJobRecordsStatusChangeOnce(): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2020-12-31');
    $logCount = MembershipLog::get()->addWhere('membership_id', '=', $membership['id'])->execute()->count();

    \CRM_Member_BAO_Membership::updateAllMembershipStatus(['exclude_test_memberships' => TRUE, 'only_active_membership_types' => TRUE]);

    $this->assertSame('Expired', Membership::get()->addSelect('status_id:name')->addWhere('id', '=', $membership['id'])->execute()->single()['status_id:name']);
    $this->assertSame(1, Activity::get()->addWhere('source_record_id', '=', $membership['id'])->addWhere('activity_type_id:name', '=', 'Change Membership Status')->execute()->count());
    $this->assertSame($logCount + 1, MembershipLog::get()->addWhere('membership_id', '=', $membership['id'])->execute()->count());
  }

  /**
   * A past relationship does not expire an inherited membership that a current relationship still grants.
   */
  public function testUpdateKeepsInheritedMembershipOfCurrentRelationship(): void {
    $owner = $this->createCorporateMembershipWithEmployee(NULL);
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $this->ids['Contact']['employee'],
      'contact_id_b' => $this->ids['Contact']['employer'],
      'relationship_type_id' => \CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_RelationshipType', 'Employee of', 'id', 'name_a_b'),
      'start_date' => '2010-01-01',
      'end_date' => '2015-12-31',
    ], 'past');

    Membership::update()->addWhere('id', '=', $owner['id'])->addValue('source', 'Renewed')->execute();

    $inherited = Membership::get()->addSelect('status_id.is_current_member')->addWhere('owner_membership_id', '=', $owner['id'])->execute()->single();
    $this->assertTrue($inherited['status_id.is_current_member']);
  }

  /**
   * Updating the owner membership records an expired inherited membership for a relationship that ended while it ran.
   */
  public function testUpdateCreatesExpiredInheritedMembershipForRelationshipEndedDuringTerm(): void {
    $owner = $this->createCorporateMembershipWithEmployee('-1 month', '-6 months');
    $this->assertCount(0, Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute());

    Membership::update()->addWhere('id', '=', $owner['id'])->addValue('source', 'Renewed')->execute();

    $inherited = Membership::get()->addSelect('status_id:name')->addWhere('owner_membership_id', '=', $owner['id'])->execute()->single();
    $this->assertSame('Expired', $inherited['status_id:name']);
  }

  /**
   * A relationship that ended before the membership started passes nothing on, also to a deceased contact.
   */
  public function testUpdateIgnoresRelationshipOfDeceasedContactEndedBeforeTerm(): void {
    $owner = $this->createCorporateMembershipWithEmployee('-1 year');
    Contact::update(FALSE)->addWhere('id', '=', $this->ids['Contact']['employee'])->addValue('is_deceased', TRUE)->execute();

    Membership::update()->addWhere('id', '=', $owner['id'])->addValue('source', 'Renewed')->execute();

    $this->assertCount(0, Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute());
  }

  /**
   * A relationship that ended before the membership started passes nothing on.
   */
  public function testUpdateIgnoresRelationshipEndedBeforeTerm(): void {
    $owner = $this->createCorporateMembershipWithEmployee('-1 year');

    Membership::update()->addWhere('id', '=', $owner['id'])->addValue('source', 'Renewed')->execute();

    $this->assertCount(0, Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute());
  }

  /**
   * The deprecated add() saves the given membership only and leaves inherited memberships alone.
   */
  public function testAddLeavesInheritedMemberships(): void {
    $owner = $this->createCorporateMembershipWithEmployee(NULL);
    $inherited = Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute()->single();

    $params = ['id' => $owner['id'], 'source' => 'Corrected', 'skipRelatedMemberships' => FALSE];
    $errorLevel = error_reporting();
    // add() warns that it is deprecated; this test checks what it still does.
    error_reporting($errorLevel & ~E_USER_DEPRECATED);
    try {
      \CRM_Member_BAO_Membership::add($params);
    }
    finally {
      error_reporting($errorLevel);
    }

    $this->assertSame('Corrected', Membership::get()->addWhere('id', '=', $owner['id'])->execute()->single()['source']);
    $this->assertNull(Membership::get()->addWhere('id', '=', $inherited['id'])->execute()->single()['source']);
  }

  /**
   * The status job keeps the join date of inherited memberships.
   */
  public function testStatusJobKeepsJoinDateOfInheritedMembership(): void {
    $owner = $this->createCorporateMembershipWithEmployee(NULL);
    $inherited = Membership::get()->addWhere('owner_membership_id', '=', $owner['id'])->execute()->single();
    // A membership that ran out by the passing of time, inherited by someone who joined earlier.
    \CRM_Core_DAO::executeQuery("UPDATE civicrm_membership SET join_date = '2019-01-01', start_date = '2019-01-01', end_date = '2019-12-31' WHERE id = %1", [1 => [$owner['id'], 'Positive']]);
    \CRM_Core_DAO::executeQuery("UPDATE civicrm_membership SET join_date = '2015-06-01' WHERE id = %1", [1 => [$inherited['id'], 'Positive']]);

    \CRM_Member_BAO_Membership::updateAllMembershipStatus(['exclude_test_memberships' => TRUE, 'only_active_membership_types' => TRUE]);

    $after = Membership::get()->addSelect('join_date', 'status_id:name')->addWhere('id', '=', $inherited['id'])->execute()->single();
    $this->assertSame('Expired', $after['status_id:name']);
    $this->assertSame('2015-06-01', $after['join_date']);
  }

  private function createCorporateMembershipWithEmployee(?string $relationshipEndDate, string $joinDate = 'now'): array {
    $this->createTestEntity('Contact', ['organization_name' => 'Employer', 'contact_type' => 'Organization'], 'employer');
    $this->createTestEntity('Contact', ['first_name' => 'Employee', 'contact_type' => 'Individual'], 'employee');
    $employerTypeID = \CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_RelationshipType', 'Employee of', 'id', 'name_a_b');
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $this->ids['Contact']['employee'],
      'contact_id_b' => $this->ids['Contact']['employer'],
      'relationship_type_id' => $employerTypeID,
      'end_date' => $relationshipEndDate ? date('Y-m-d', strtotime($relationshipEndDate)) : NULL,
    ]);
    $this->createTestEntity('MembershipType', [
      'name' => 'Corporate',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
      'relationship_type_id' => [$employerTypeID],
      'relationship_direction' => ['b_a'],
    ]);
    $owner = $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['employer'],
      'membership_type_id:name' => 'Corporate',
      'join_date' => $joinDate,
    ]);
    return $owner;
  }

  private function createGeneralMembership(string $status, string $startDate, string $endDate, bool $isOverride = FALSE): array {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
    ]);
    $this->createTestEntity('Contact', ['first_name' => 'Bob', 'contact_type' => 'Individual']);
    return $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['default'],
      'membership_type_id:name' => 'General',
      'join_date' => $startDate,
      'start_date' => $startDate,
      'end_date' => $endDate,
      'status_id:name' => $status,
      'is_override' => $isOverride,
    ]);
  }

  private function getStatusName(int $membershipID): string {
    return Membership::get()->addSelect('status_id:name')->addWhere('id', '=', $membershipID)->execute()->single()['status_id:name'];
  }

}
