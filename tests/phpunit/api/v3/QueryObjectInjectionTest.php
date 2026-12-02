<?php

/**
 * Filters reaching CRM_*_BAO_Query through _civicrm_api3_get_query_object are not interpolated.
 *
 * @group headless
 */
class api_v3_QueryObjectInjectionTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_mailing_event_queue', 'civicrm_mailing_recipients', 'civicrm_mailing_job', 'civicrm_mailing', 'civicrm_participant', 'civicrm_event', 'civicrm_pledge', 'civicrm_contact']);
    parent::tearDown();
  }

  /**
   * Creates two participants with a fee of 10 and logs in a user who may view them.
   */
  private function setUpParticipants(): array {
    $eventID = $this->eventCreateUnpaid()['id'];
    $ids = [];
    foreach (['a', 'b'] as $key) {
      $ids[$key] = $this->createTestEntity('Participant', [
        'contact_id' => $this->individualCreate([], $key),
        'event_id' => $eventID,
        'status_id:name' => 'Registered',
        'role_id:name' => ['Attendee'],
        'fee_amount' => 10,
      ], $key)['id'];
    }
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviEvent', 'view event participants', 'view all contacts'];
    return $ids;
  }

  private function participantIDs(array $params): array {
    $result = $this->callAPISuccess('Participant', 'get', $params + ['check_permissions' => 1, 'sequential' => 1]);
    $ids = array_map('intval', array_column($result['values'], 'id'));
    sort($ids);
    return $ids;
  }

  public static function participantFilterProvider(): array {
    return [
      'fee_amount_low string' => [fn($v) => ['participant_fee_amount_low' => $v], '0', '0 OR 1=1'],
      'event_include_repeating_events array' => [fn($v) => ['crafted' => ['event_include_repeating_events', '=', $v, 0, 0]], '0', '0 OR 1=1'],
    ];
  }

  /**
   * A crafted filter value cannot widen Participant.get beyond the id filter.
   *
   * @dataProvider participantFilterProvider
   */
  public function testParticipantGetFilterIsNotInterpolated(callable $filter, string $plain, string $payload): void {
    $ids = $this->setUpParticipants();
    // Control: the id filter alone and with the plain value.
    $this->assertEquals([$ids['a']], $this->participantIDs(['id' => $ids['a']]));
    $control = $this->participantIDs(['id' => $ids['a']] + $filter($plain));
    $this->assertNotContains($ids['b'], $control, 'plain value');
    try {
      $found = $this->participantIDs(['id' => $ids['a']] + $filter($payload));
    }
    catch (\Throwable $e) {
      $found = 'refused: ' . $e->getMessage();
    }
    $this->assertTrue((is_string($found) && !str_contains($found, "DB Error")) || !is_string($found) && !in_array($ids['b'], $found), 'Filter value interpolated: ' . json_encode($found));
  }

  /**
   * A crafted mailing job status cannot widen Participant.get beyond the id filter.
   */
  public function testParticipantGetMailingJobStatusIsNotInterpolated(): void {
    $ids = $this->setUpParticipants();
    $mailingID = $this->createTestEntity('Mailing', ['name' => 'variant', 'subject' => 'variant', 'body_text' => 'x'])['id'];
    $jobID = $this->createTestEntity('MailingJob', ['mailing_id' => $mailingID, 'job_type' => 'child', 'status' => 'Scheduled', 'is_test' => 0])['id'];
    foreach (['a', 'b'] as $key) {
      $contactID = $this->ids['Contact'][$key];
      CRM_Core_DAO::executeQuery('INSERT INTO civicrm_mailing_recipients (mailing_id, contact_id) VALUES (%1, %2)', [1 => [$mailingID, 'Integer'], 2 => [$contactID, 'Integer']]);
      $this->createTestEntity('MailingEventQueue', ['job_id' => $jobID, 'contact_id' => $contactID, 'mailing_id' => $mailingID, 'hash' => 'h' . $key], 'queue_' . $key);
    }
    $filter = fn($v) => ['crafted' => ['mailing_job_status', '=', $v, 0, 0]];
    // Control: the crafted filter reaches the mailing job status.
    $this->assertContains($ids['b'], $this->participantIDs($filter('Scheduled')));
    $this->assertEquals([], $this->participantIDs($filter('Complete')));
    try {
      $found = $this->participantIDs(['id' => $ids['a']] + $filter("Complete' OR '1'='1"));
    }
    catch (\Throwable $e) {
      $found = 'refused: ' . $e->getMessage();
    }
    $this->assertTrue((is_string($found) && !str_contains($found, 'DB Error')) || !is_string($found) && !in_array($ids['b'], $found), 'mailing_job_status interpolated: ' . json_encode($found));
  }

  /**
   * A crafted pledge amount cannot widen Pledge.get beyond the id filter.
   */
  public function testPledgeGetAmountIsNotInterpolated(): void {
    $a = $this->pledgeCreate(['contact_id' => $this->individualCreate([], 'pledge_a')]);
    $b = $this->createTestEntity('Pledge', [
      'contact_id' => $this->individualCreate([], 'pledge_b'),
      'create_date' => date('Ymd'),
      'start_date' => date('Ymd'),
      'amount' => 100,
      'financial_type_id:name' => 'Donation',
      'original_installment_amount' => 20,
      'frequency_unit' => 'year',
      'installments' => 5,
      'status_id:name' => 'Pending',
    ], 'pledge_b')['id'];
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviPledge', 'view all contacts'];
    $get = function ($low) use ($a) {
      try {
        $result = $this->callAPISuccess('Pledge', 'get', ['id' => $a, 'pledge_amount_low' => $low, 'check_permissions' => 1, 'sequential' => 1]);
        return array_map('intval', array_column($result['values'], 'id'));
      }
      catch (\Throwable $e) {
        return 'refused: ' . $e->getMessage();
      }
    };
    $this->assertEquals([$a], $get('1'), 'control');
    $found = $get('1 OR 1=1');
    $this->assertTrue((is_string($found) && !str_contains($found, "DB Error")) || !is_string($found) && !in_array($b, $found), 'pledge_amount_low interpolated: ' . json_encode($found));
  }

}
