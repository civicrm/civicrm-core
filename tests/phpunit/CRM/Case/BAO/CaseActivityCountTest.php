<?php

use Civi\Api4\CaseActivity;
use Civi\Api4\CiviCase;
use Civi\Api4\Contact;

/**
 * @group headless
 */
class CRM_Case_BAO_CaseActivityCountTest extends CiviCaseTestCase {

  public function testAnyCountWithoutActivities(): void {
    $this->assertSame(0, CaseActivity::get(FALSE)
      ->addWhere('case_id', '=', $this->ids['Case']['fixture'])
      ->selectRowCount()->execute()->rowCount);

    foreach ([NULL, '', $this->caseCondition()] as $condition) {
      $this->assertCaseCount(1, 'any', $condition);
    }

    $sql = CRM_Case_BAO_Case::getCaseActivityCountQuery('any', $this->userID(), NULL, TRUE);
    $this->assertStringNotContainsString('civicrm_activity', $sql);
    $this->assertStringNotContainsString('civicrm_case_activity', $sql);
    $this->assertStringNotContainsString('civicrm_relationship', $sql);
    $this->assertStringNotContainsString('GROUP BY', $sql);
    $this->assertStringNotContainsString('ORDER BY', $sql);

    $cases = CRM_Case_BAO_Case::getCases(TRUE, ['type' => 'any', 'page' => 1, 'rp' => 1]);
    $this->assertSame(1, (int) $cases['total']);
    $this->assertArrayHasKey($this->ids['Case']['fixture'], $cases);
  }

  public function testAnyCountFiltersAndMultipleClients(): void {
    $secondClient = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'second_client');
    $deletedClient = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'is_deleted' => TRUE], 'deleted_client');
    foreach ([$secondClient, $deletedClient] as $client) {
      $this->createTestEntity('CaseContact', [
        'case_id' => $this->ids['Case']['fixture'],
        'contact_id' => $client['id'],
      ], 'client_' . $client['id']);
    }
    $this->createTestEntity('Phone', [
      'contact_id' => $secondClient['id'],
      'phone' => '123456789',
      'is_primary' => TRUE,
      'location_type_id:name' => 'Home',
    ]);
    $this->addActivity('Scheduled', '+1 day');
    $this->addActivity('Completed', '-1 day', TRUE);

    $this->createTestEntity('Case', [
      'case_type_id' => $this->caseTypeId,
      'contact_id' => [$deletedClient['id']],
      'subject' => 'Deleted client only',
    ], 'deleted_client_only');
    $this->createTestEntity('Case', [
      'case_type_id' => $this->caseTypeId,
      'contact_id' => [$secondClient['id']],
      'subject' => 'Deleted case',
      'is_deleted' => TRUE,
    ], 'deleted_case');
    $closedCase = $this->createTestEntity('Case', [
      'case_type_id:name' => 'adult_day_care_referral',
      'status_id:name' => 'Closed',
      'contact_id' => [$secondClient['id']],
      'subject' => 'Closed case of another type',
    ], 'closed_case');

    $filters = [
      [[], 2],
      [['case_type_id' => $this->caseTypeId], 1],
      [['status_id' => $closedCase['status_id']], 1],
      [['status_id' => CRM_Core_PseudoConstant::getKey('CRM_Case_BAO_Case', 'case_status_id', 'Open') . ',' . $closedCase['status_id']], 2],
      [['case_type_id' => $this->caseTypeId, 'status_id' => $closedCase['status_id']], 0],
      [['case_type_id' => $closedCase['case_type_id'], 'status_id' => $closedCase['status_id']], 1],
      [['case_type_id' => $this->caseTypeId . ',' . $closedCase['case_type_id']], 2],
    ];
    foreach ($filters as [$params, $expected]) {
      $condition = 'civicrm_case.is_deleted = 0 AND civicrm_contact.is_deleted <> 1';
      foreach ($params as $column => $values) {
        $condition .= " AND civicrm_case.$column IN ($values)";
      }
      $this->assertCaseCount($expected, 'any', $condition);
      unset(Civi::$statics['CRM_Case_BAO_Case']['totalCount']);
      $this->assertSame($expected, (int) CRM_Case_BAO_Case::getCases(TRUE, ['type' => 'any'] + $params, 'dashboard', TRUE));
    }
    $this->assertCaseCount(1, 'any', 'civicrm_case.is_deleted = 1');
  }

  /**
   * @dataProvider caseRoleProvider
   */
  public function testAnyCountCaseRoles(string $role, int $expected): void {
    $clientID = $this->ids['Contact']['site_admin'];
    $caseID = $this->ids['Case']['fixture'];
    $userID = $this->userID();
    $relationshipType = $this->createTestEntity('RelationshipType', [
      'name_a_b' => 'Count test role',
      'label_a_b' => 'Count test role',
      'name_b_a' => 'Count test reverse role',
      'label_b_a' => 'Count test reverse role',
    ]);
    $values = [
      'contact_id_a' => $clientID,
      'contact_id_b' => $userID,
      'case_id' => $caseID,
      'relationship_type_id' => $relationshipType['id'],
      'is_active' => TRUE,
    ];
    switch ($role) {
      case 'reverse':
        $values['contact_id_a'] = $userID;
        $values['contact_id_b'] = $clientID;
        break;

      case 'inactive':
        $values['is_active'] = FALSE;
        break;

      case 'another_case':
        $case = $this->createTestEntity('Case', [
          'case_type_id' => $this->caseTypeId,
          'status_id:name' => 'Closed',
          'contact_id' => [$clientID],
          'subject' => 'Another case for the same client',
        ], 'another_case');
        $values['case_id'] = $case['id'];
        break;

      case 'no_case':
        $values['case_id'] = NULL;
        break;

      case 'another_user':
      case 'non_client':
        $other = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'other');
        $values[$role === 'another_user' ? 'contact_id_b' : 'contact_id_a'] = $other['id'];
        break;

      case 'deleted_client':
        Contact::update(FALSE)->addWhere('id', '=', $clientID)->addValue('is_deleted', TRUE)->execute();
        // A live second client keeps this case visible in All Cases.
        $other = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'live_client');
        $this->createTestEntity('CaseContact', ['case_id' => $caseID, 'contact_id' => $other['id']], 'live_client');
        break;

      case 'deleted_case':
        CiviCase::update(FALSE)->addWhere('id', '=', $caseID)->addValue('is_deleted', TRUE)->execute();
        break;

      case 'multiple':
        $this->createTestEntity('Relationship', $values, 'forward');
        $other = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'second_client');
        $this->createTestEntity('CaseContact', ['case_id' => $caseID, 'contact_id' => $other['id']], 'second_client');
        $values['contact_id_a'] = $userID;
        $values['contact_id_b'] = $other['id'];
        break;
    }
    $this->createTestEntity('Relationship', $values, 'role');

    $condition = $this->caseCondition() . " AND (case_relationship.contact_id_b = $userID OR case_relationship.contact_id_a = $userID) AND case_relationship.is_active";
    $this->assertCaseCount($expected, 'any', $condition);

    // The other case is closed, so these counts only include the fixture case.
    $params = ['type' => 'any', 'status_id' => CRM_Core_PseudoConstant::getKey('CRM_Case_BAO_Case', 'case_status_id', 'Open')];
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access my cases and activities'];
    foreach ([FALSE, TRUE] as $allCases) {
      unset(Civi::$statics['CRM_Case_BAO_Case']['totalCount']);
      $this->assertSame($expected, (int) CRM_Case_BAO_Case::getCases($allCases, $params, 'dashboard', TRUE));
    }
  }

  public function testCountRequiresCaseAccess(): void {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [];
    $this->assertSame(0, CRM_Case_BAO_Case::getCases(TRUE, ['type' => 'any'], 'dashboard', TRUE));
    $this->assertSame([], CRM_Case_BAO_Case::getCases(TRUE, ['type' => 'any']));
  }

  public static function caseRoleProvider(): array {
    return [
      'active role' => ['forward', 1],
      'reverse active role' => ['reverse', 1],
      'inactive role' => ['inactive', 0],
      'role on another case' => ['another_case', 0],
      'relationship without a case' => ['no_case', 0],
      'role for another user' => ['another_user', 0],
      'relationship with a non-client' => ['non_client', 0],
      'role on a deleted client' => ['deleted_client', 0],
      'role on a deleted case' => ['deleted_case', 0],
      'roles on multiple clients' => ['multiple', 1],
    ];
  }

  public function testExistingCallersCanFilterActivitiesAndDisplayFields(): void {
    $activity = $this->addActivity('Completed', '-1 day');
    $this->createTestEntity('Phone', [
      'contact_id' => $this->ids['Contact']['site_admin'],
      'phone' => '987654321',
      'is_primary' => TRUE,
      'location_type_id:name' => 'Home',
    ]);
    foreach (["t_act.id = {$activity['id']}", "civicrm_phone.phone = '987654321'", 't_act.id IS NULL'] as $filter) {
      $condition = $this->caseCondition() . " AND $filter";
      $sql = CRM_Case_BAO_Case::getCaseActivityCountQuery('any', $this->userID(), $condition);
      $this->assertSame(sprintf(' SELECT COUNT(*) FROM (%s) temp ', CRM_Case_BAO_Case::getCaseActivityQuery('any', $this->userID(), $condition)), $sql);
      $this->assertSame($filter === 't_act.id IS NULL' ? 0 : 1, (int) CRM_Core_DAO::singleValueQuery($sql));
    }
  }

  public function testUpcomingAndRecentCountsUnchanged(): void {
    foreach (['upcoming', 'recent'] as $type) {
      $this->assertCaseCount(0, $type, $this->caseCondition());
    }
    $this->addActivity('Scheduled', '+1 day');
    $this->addActivity('Completed', '-1 day');
    foreach (['upcoming', 'recent'] as $type) {
      $this->assertCaseCount(1, $type, $this->caseCondition());
      $this->assertSame(
        CRM_Case_BAO_Case::getCaseActivityCountQuery($type, $this->userID(), $this->caseCondition()),
        CRM_Case_BAO_Case::getCaseActivityCountQuery($type, $this->userID(), $this->caseCondition(), TRUE)
      );
    }
  }

  private function assertCaseCount(int $expected, string $type, ?string $condition): void {
    $legacy = CRM_Case_BAO_Case::getCaseActivityCountQuery($type, $this->userID(), $condition);
    $optimized = CRM_Case_BAO_Case::getCaseActivityCountQuery($type, $this->userID(), $condition, TRUE);
    $this->assertSame($expected, (int) CRM_Core_DAO::singleValueQuery($legacy));
    $this->assertSame($expected, (int) CRM_Core_DAO::singleValueQuery($optimized));
  }

  private function caseCondition(): string {
    return "civicrm_case.id = {$this->ids['Case']['fixture']} AND civicrm_case.is_deleted = 0 AND civicrm_contact.is_deleted <> 1";
  }

  private function userID(): int {
    return (int) CRM_Core_Session::getLoggedInContactID();
  }

  private function addActivity(string $status, string $date, bool $isDeleted = FALSE): array {
    $activity = $this->createTestEntity('Activity', [
      'activity_type_id:name' => 'Follow up',
      'source_contact_id' => $this->userID(),
      'status_id:name' => $status,
      'activity_date_time' => date('Y-m-d H:i:s', strtotime($date)),
      'is_deleted' => $isDeleted,
    ], $status);
    $this->createTestEntity('CaseActivity', [
      'case_id' => $this->ids['Case']['fixture'],
      'activity_id' => $activity['id'],
    ], $status);
    return $activity;
  }

}
