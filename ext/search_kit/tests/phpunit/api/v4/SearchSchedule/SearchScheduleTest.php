<?php
namespace api\v4\SearchSchedule;

use Civi\Api4\SearchSchedule;
use Civi\Test\EntityTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SearchScheduleTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  use EntityTrait;

  /**
   * Event listeners registered during a test, as [eventName, callable] pairs.
   *
   * Dispatcher listeners are not rolled back by TransactionalInterface, so they
   * must be removed explicitly or they leak into later tests.
   *
   * @var array
   */
  private array $registeredListeners = [];

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  protected function tearDown(): void {
    foreach ($this->registeredListeners as [$eventName, $listener]) {
      \Civi::dispatcher()->removeListener($eventName, $listener);
    }
    $this->registeredListeners = [];
    parent::tearDown();
  }

  /**
   * Registers an event listener and tracks it for removal in tearDown().
   */
  private function addScheduleListener(string $eventName, callable $listener): void {
    \Civi::dispatcher()->addListener($eventName, $listener);
    $this->registeredListeners[] = [$eventName, $listener];
  }

  /**
   * Helper to set up a SavedSearch and SearchDisplay fixture.
   */
  private function createDisplayFixture(string $key = 'test'): array {
    $savedSearch = $this->createTestEntity('SavedSearch', [
      'name' => 'Search_' . $key,
      'label' => 'Search ' . $key,
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name'],
      ],
    ], 'savedSearch_' . $key);

    $display = $this->createTestEntity('SearchDisplay', [
      'name' => 'display_' . $key,
      'label' => 'Display ' . $key,
      'saved_search_id' => $savedSearch['id'],
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'columns' => [
          ['key' => 'id', 'label' => 'ID'],
          ['key' => 'display_name', 'label' => 'Name'],
        ],
      ],
    ], 'display_' . $key);

    return [$savedSearch, $display];
  }

  /**
   * Like createDisplayFixture, but the saved search matches no contacts.
   */
  private function createEmptyDisplayFixture(string $key = 'empty'): array {
    $savedSearch = $this->createTestEntity('SavedSearch', [
      'name' => 'Search_' . $key,
      'label' => 'Search ' . $key,
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name'],
        'where' => [['last_name', '=', 'ZZ_No_Such_Contact_ZZ']],
      ],
    ], 'savedSearch_' . $key);

    $display = $this->createTestEntity('SearchDisplay', [
      'name' => 'display_' . $key,
      'label' => 'Display ' . $key,
      'saved_search_id' => $savedSearch['id'],
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'columns' => [
          ['key' => 'id', 'label' => 'ID'],
          ['key' => 'display_name', 'label' => 'Name'],
        ],
      ],
    ], 'display_' . $key);

    return [$savedSearch, $display];
  }

  public function testCreateAndAutoCalculateNextRun(): void {
    [, $display] = $this->createDisplayFixture('calc');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Test',
      'last_name' => 'Recipient',
      'email_primary.email' => 'recipient@example.com',
    ], 'contact_calc');

    // 1. Future start_date sets next_run to start_date
    $futureStart = date('Y-m-d H:i:s', strtotime('+5 days'));
    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Future Schedule',
        'subject' => 'Weekly Report',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'week',
        'frequency_interval' => 1,
        'start_date' => $futureStart,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $refreshedCreated = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertSame($futureStart, $refreshedCreated['next_run']);

    // 2. Updating non-timing field (e.g. subject) preserves next_run
    SearchSchedule::update(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->addValue('subject', 'Updated Subject')
      ->execute();

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertSame($futureStart, $refreshed['next_run']);
    $this->assertSame('Updated Subject', $refreshed['subject']);

    // 3. Updating timing field (start_date) recalculates next_run
    $newStart = date('Y-m-d H:i:s', strtotime('+10 days'));
    SearchSchedule::update(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->addValue('start_date', $newStart)
      ->execute();

    $refreshedTiming = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertSame($newStart, $refreshedTiming['next_run']);

    // 4. Inactivating sets next_run to NULL
    SearchSchedule::update(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->addValue('is_active', FALSE)
      ->execute();

    $inactivated = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertNull($inactivated['next_run']);

    // 5. Re-activating calculates next_run
    SearchSchedule::update(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->addValue('is_active', TRUE)
      ->execute();

    $reactivated = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertNotNull($reactivated['next_run']);
  }

  public function testSendDue(): void {
    [, $display] = $this->createDisplayFixture('send');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Report',
      'last_name' => 'Viewer',
      'email_primary.email' => 'viewer@example.com',
    ], 'contact_send');

    // Create schedule due in the past
    $pastDate = date('Y-m-d H:i:s', strtotime('-2 hours'));
    $dueSchedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Due Schedule',
        'subject' => 'Due Report',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'next_run' => $pastDate,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    // Create schedule due in the future
    $futureDate = date('Y-m-d H:i:s', strtotime('+2 days'));
    $futureSchedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Future Schedule',
        'subject' => 'Future Report',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => $futureDate,
        'next_run' => $futureDate,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    // Run sendDue
    $results = SearchSchedule::sendDue(FALSE)->execute();

    $sentIds = array_column((array) $results, 'id');
    $this->assertContains($dueSchedule['id'], $sentIds);
    $this->assertNotContains($futureSchedule['id'], $sentIds);

    // Verify due schedule updated last_run and advanced next_run
    $refreshedDue = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $dueSchedule['id'])
      ->execute()
      ->single();

    $this->assertNotNull($refreshedDue['last_run']);
    $this->assertGreaterThan($pastDate, $refreshedDue['next_run']);

    // Verify future schedule untouched
    $refreshedFuture = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $futureSchedule['id'])
      ->execute()
      ->single();

    $this->assertNull($refreshedFuture['last_run']);
    $this->assertSame($futureDate, $refreshedFuture['next_run']);
  }

  public function testSendDueResilienceOnFailure(): void {
    [, $display] = $this->createDisplayFixture('fail');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Fail',
      'last_name' => 'Test',
      'email_primary.email' => 'fail@example.com',
    ], 'contact_fail');

    // Schedule configured with invalid format that triggers failure during file processing
    $pastDate = date('Y-m-d H:i:s', strtotime('-1 hour'));
    $badSchedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Failing Schedule',
        'subject' => 'Will Fail',
        'recipients' => [$contact['id']],
        'format' => 'unsupported_fmt',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'next_run' => $pastDate,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $results = SearchSchedule::sendDue(FALSE)
      ->setScheduleId($badSchedule['id'])
      ->execute();

    $this->assertCount(1, $results);
    $this->assertSame('error', $results[0]['status']);

    // Schedule next_run must still advance so it does not loop infinitely
    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $badSchedule['id'])
      ->execute()
      ->single();

    $this->assertGreaterThan($pastDate, $refreshed['next_run']);
    $this->assertNotNull($refreshed['last_run']);
  }

  /**
   * A listener on civi.searchKit.nextRun can override the computed next run,
   * which is how an extension plugs in cron-style or other custom frequencies.
   */
  public function testNextRunListenerOverride(): void {
    [, $display] = $this->createDisplayFixture('override');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Override',
      'last_name' => 'Recipient',
      'email_primary.email' => 'override@example.com',
    ], 'contact_override');

    $fixedNextRun = '2035-01-01 09:00:00';
    $this->addScheduleListener('civi.searchKit.nextRun', function ($event) use ($fixedNextRun) {
      $event->nextRun = $fixedNextRun;
    });

    // Built-in weekly math would land next_run a week out; the listener wins.
    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Override Schedule',
        'subject' => 'Overridden',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'week',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    // Assert the stored value verbatim: APIv4 returns a canonical datetime string.
    $this->assertSame($fixedNextRun, $refreshed['next_run']);
  }

  /**
   * A listener may return a DateTimeInterface or a loosely-formatted date
   * string; either is normalized to a canonical 'Y-m-d H:i:s' next_run.
   */
  public function testNextRunListenerNormalizesValue(): void {
    [, $display] = $this->createDisplayFixture('normalize');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Normalize',
      'last_name' => 'Recipient',
      'email_primary.email' => 'normalize@example.com',
    ], 'contact_normalize');

    // A DateTime object and a human-written string both land as canonical.
    $returns = new \DateTime('2035-06-15 14:30:00');
    $this->addScheduleListener('civi.searchKit.nextRun', function ($event) use (&$returns) {
      $event->nextRun = $returns;
    });

    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Normalize Schedule',
        'subject' => 'Normalized',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'week',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();
    // Assert verbatim: the point of this test is that the column holds a
    // canonical 'Y-m-d H:i:s' string, so do not re-normalize before comparing.
    $this->assertSame('2035-06-15 14:30:00', $refreshed['next_run']);

    // Re-run with a loosely-formatted string to confirm it is parsed too.
    $returns = '15 June 2035 2:30 PM';
    SearchSchedule::update(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->addValue('start_date', date('Y-m-d H:i:s', strtotime('-2 days')))
      ->execute();

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();
    $this->assertSame('2035-06-15 14:30:00', $refreshed['next_run']);
  }

  /**
   * A listener that returns a value that is not a parseable date is rejected,
   * rather than writing garbage into the next_run column.
   */
  public function testNextRunListenerRejectsInvalidValue(): void {
    [, $display] = $this->createDisplayFixture('invalid');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Invalid',
      'last_name' => 'Recipient',
      'email_primary.email' => 'invalid@example.com',
    ], 'contact_invalid');

    $this->addScheduleListener('civi.searchKit.nextRun', function ($event) {
      $event->nextRun = 'not a real date';
    });

    $this->expectException(\CRM_Core_Exception::class);
    SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Invalid Schedule',
        'subject' => 'Invalid',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'week',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'is_active' => TRUE,
      ])
      ->execute();
  }

  /**
   * A listener that claims the calculation (handled = TRUE) and leaves next_run
   * NULL ends the schedule, so it has no further runs.
   */
  public function testNextRunListenerEndsSchedule(): void {
    [, $display] = $this->createDisplayFixture('end');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'End',
      'last_name' => 'Recipient',
      'email_primary.email' => 'end@example.com',
    ], 'contact_end');

    $this->addScheduleListener('civi.searchKit.nextRun', function ($event) {
      // Take control but report no further runs.
      $event->handled = TRUE;
    });

    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Ending Schedule',
        'subject' => 'Ending',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'week',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    $this->assertNull($refreshed['next_run']);
  }

  /**
   * A listener on civi.searchKit.send can veto an individual send. The schedule
   * is not emailed, but its next_run still advances so it stays on cadence.
   */
  public function testBeforeSendListenerSkips(): void {
    [, $display] = $this->createDisplayFixture('skip');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Skip',
      'last_name' => 'Recipient',
      'email_primary.email' => 'skip@example.com',
    ], 'contact_skip');

    $this->addScheduleListener('civi.searchKit.send', function ($event) {
      $event->skip = TRUE;
    });

    $pastDate = date('Y-m-d H:i:s', strtotime('-2 hours'));
    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Skippable Schedule',
        'subject' => 'Maybe Skipped',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'next_run' => $pastDate,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $results = SearchSchedule::sendDue(FALSE)
      ->setScheduleId($schedule['id'])
      ->execute();

    $this->assertCount(1, $results);
    $this->assertSame('skipped', $results[0]['status']);

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();

    // next_run advanced past the due time; nothing was sent, so last_run is untouched.
    $this->assertGreaterThan($pastDate, $refreshed['next_run']);
    $this->assertNull($refreshed['last_run']);
  }

  /**
   * The report is rendered as the schedule's owner (created_id), so the data
   * query runs under that contact's ACLs rather than the empty cron user.
   */
  public function testSendDueImpersonatesOwner(): void {
    [, $display] = $this->createDisplayFixture('owner');

    $owner = $this->createTestEntity('Contact', [
      'first_name' => 'Owner',
      'last_name' => 'Contact',
      'email_primary.email' => 'owner@example.com',
    ], 'contact_owner');

    // created_id defaults to the logged-in contact, so create as the owner.
    $session = \CRM_Core_Session::singleton();
    $previousUser = $session->get('userID');
    $session->set('userID', $owner['id']);
    try {
      $pastDate = date('Y-m-d H:i:s', strtotime('-1 hour'));
      $schedule = SearchSchedule::create(FALSE)
        ->setValues([
          'search_display_id' => $display['id'],
          'label' => 'Owned Schedule',
          'subject' => 'Owned Report',
          'recipients' => [$owner['id']],
          'format' => 'csv',
          'frequency_unit' => 'day',
          'frequency_interval' => 1,
          'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
          'next_run' => $pastDate,
          'is_active' => TRUE,
        ])
        ->execute()
        ->single();
    }
    finally {
      // An unattended cron run has no logged-in user.
      $session->set('userID', NULL);
    }

    $this->assertSame($owner['id'], $schedule['created_id']);

    // Capture the ACL user id the Contact data query runs under.
    $seenUserIds = [];
    $this->addScheduleListener('hook_civicrm_selectWhereClause', function ($event) use (&$seenUserIds) {
      if ($event->entity === 'Contact') {
        $seenUserIds[] = $event->userId;
      }
    });

    try {
      $results = SearchSchedule::sendDue(FALSE)
        ->setScheduleId($schedule['id'])
        ->execute();
    }
    finally {
      $session->set('userID', $previousUser);
    }

    $this->assertSame('sent', $results[0]['status']);
    // Impersonation put the owner behind the query, not the empty cron user.
    $this->assertContains($owner['id'], $seenUserIds);
  }

  /**
   * The emailed attachment contains only the rows the schedule's owner is
   * permitted to see. The owner's ACL hides two of the three matching contacts,
   * and those rows are absent from the CSV - proving the report is filtered by
   * the owner's permissions, not the unrestricted cron context.
   */
  public function testScheduledReportAttachmentRespectsOwnerAcls(): void {
    [$owner, $display] = $this->createAclReportFixture(FALSE);
    $emailed = $this->captureEmailedAttachments();

    $session = \CRM_Core_Session::singleton();
    $previousUser = $session->get('userID');
    try {
      $schedule = $this->createScheduleAsOwner((int) $owner['id'], (int) $display['id']);
      $results = SearchSchedule::sendDue(FALSE)
        ->setScheduleId($schedule['id'])
        ->execute();
    }
    finally {
      $session->set('userID', $previousUser);
    }

    $this->assertSame('sent', $results[0]['status']);
    // alterMailParams fires more than once per send; the same report is
    // captured each time, so dedupe to assert a single logical email.
    $uniqueReports = array_values(array_unique((array) $emailed));
    $this->assertCount(1, $uniqueReports);
    $csv = $uniqueReports[0];
    $this->assertStringContainsString('Visible SchedAclTarget', $csv);
    $this->assertStringNotContainsString('HiddenOne SchedAclTarget', $csv);
    $this->assertStringNotContainsString('HiddenTwo SchedAclTarget', $csv);
  }

  /**
   * Documents the acl_bypass gap: a display flagged acl_bypass skips the
   * permission check on its data query, so the scheduled report emails every
   * matching row even though the owner's ACL would hide two of them. Reachable
   * by an 'administer search_kit' user pointing a schedule at an acl_bypass
   * display that a super-admin created.
   */
  public function testScheduledReportLeaksWithAclBypassDisplay(): void {
    [$owner, $display] = $this->createAclReportFixture(TRUE);
    $emailed = $this->captureEmailedAttachments();

    $session = \CRM_Core_Session::singleton();
    $previousUser = $session->get('userID');
    try {
      $schedule = $this->createScheduleAsOwner((int) $owner['id'], (int) $display['id']);
      $results = SearchSchedule::sendDue(FALSE)
        ->setScheduleId($schedule['id'])
        ->execute();
    }
    finally {
      $session->set('userID', $previousUser);
    }

    $this->assertSame('sent', $results[0]['status']);
    // alterMailParams fires more than once per send; the same report is
    // captured each time, so dedupe to assert a single logical email.
    $uniqueReports = array_values(array_unique((array) $emailed));
    $this->assertCount(1, $uniqueReports);
    $csv = $uniqueReports[0];
    // acl_bypass ignores the owner's ACL, so every matching row is emailed.
    $this->assertStringContainsString('Visible SchedAclTarget', $csv);
    $this->assertStringContainsString('HiddenOne SchedAclTarget', $csv);
    $this->assertStringContainsString('HiddenTwo SchedAclTarget', $csv);
  }

  /**
   * Builds three "SchedAclTarget" contacts (one visible, two hidden), an owner
   * who may see only the visible target plus themselves (so they remain a valid
   * report recipient), a saved search listing the targets, and a display over
   * it. Registers the owner's ACL as a selectWhereClause listener that applies
   * only while a query runs as the owner.
   *
   * @param bool $aclBypass
   *   Whether the display skips permission checks and ACLs on its data query.
   * @return array
   *   [owner, display]
   */
  private function createAclReportFixture(bool $aclBypass): array {
    $visible = $this->createTestEntity('Contact', [
      'first_name' => 'Visible',
      'last_name' => 'SchedAclTarget',
    ], 'acl_visible');
    $this->createTestEntity('Contact', [
      'first_name' => 'HiddenOne',
      'last_name' => 'SchedAclTarget',
    ], 'acl_hidden1');
    $this->createTestEntity('Contact', [
      'first_name' => 'HiddenTwo',
      'last_name' => 'SchedAclTarget',
    ], 'acl_hidden2');
    $owner = $this->createTestEntity('Contact', [
      'first_name' => 'Report',
      'last_name' => 'Owner',
      'email_primary.email' => 'owner@example.com',
    ], 'acl_owner');

    $savedSearch = $this->createTestEntity('SavedSearch', [
      'name' => 'Search_acl',
      'label' => 'Search acl',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name'],
        'where' => [['last_name', '=', 'SchedAclTarget']],
      ],
    ], 'acl_savedSearch');
    $display = $this->createTestEntity('SearchDisplay', [
      'name' => 'display_acl',
      'label' => 'Display acl',
      'saved_search_id' => $savedSearch['id'],
      'type' => 'table',
      'acl_bypass' => $aclBypass,
      'settings' => [
        'actions' => TRUE,
        'columns' => [
          ['key' => 'id', 'label' => 'ID', 'type' => 'field'],
          ['key' => 'display_name', 'label' => 'Name', 'type' => 'field'],
        ],
      ],
    ], 'acl_display');

    $ownerId = (int) $owner['id'];
    $visibleId = (int) $visible['id'];
    $this->addScheduleListener('hook_civicrm_selectWhereClause', function ($event) use ($ownerId, $visibleId) {
      if ($event->entity === 'Contact' && (int) $event->userId === $ownerId) {
        $event->clauses['id'][] = "IN ($visibleId, $ownerId)";
      }
    });

    return [$owner, $display];
  }

  /**
   * Records the content of every file attached to outgoing mail, read while the
   * message is being sent (before any temp-file cleanup). The returned object
   * fills as mail is sent during the test.
   */
  private function captureEmailedAttachments(): \ArrayObject {
    $reports = new \ArrayObject();
    $this->addScheduleListener('hook_civicrm_alterMailParams', function ($event) use ($reports) {
      foreach ($event->params['attachments'] ?? [] as $attachment) {
        if (!empty($attachment['fullPath']) && is_readable($attachment['fullPath'])) {
          $reports[] = file_get_contents($attachment['fullPath']);
        }
      }
    });
    return $reports;
  }

  /**
   * Creates an active, past-due schedule for the given display, owned by the
   * given contact (created_id defaults to the logged-in contact). Leaves the
   * session with no logged-in user, as an unattended cron run would have.
   */
  private function createScheduleAsOwner(int $ownerId, int $displayId): array {
    $session = \CRM_Core_Session::singleton();
    $session->set('userID', $ownerId);
    try {
      return SearchSchedule::create(FALSE)
        ->setValues([
          'search_display_id' => $displayId,
          'label' => 'ACL Report',
          'subject' => 'ACL Report',
          'recipients' => [$ownerId],
          'format' => 'csv',
          'frequency_unit' => 'day',
          'frequency_interval' => 1,
          'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
          'next_run' => date('Y-m-d H:i:s', strtotime('-1 hour')),
          'is_active' => TRUE,
        ])
        ->execute()
        ->single();
    }
    finally {
      $session->set('userID', NULL);
    }
  }

  /**
   * By default a report with no results is skipped rather than emailed, so the
   * schedule keeps its cadence without sending empty files.
   */
  public function testSendDueSkipsWhenEmpty(): void {
    [, $display] = $this->createEmptyDisplayFixture('skipempty');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'Empty',
      'last_name' => 'Recipient',
      'email_primary.email' => 'empty@example.com',
    ], 'contact_skipempty');

    $pastDate = date('Y-m-d H:i:s', strtotime('-1 hour'));
    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Empty Schedule',
        'subject' => 'Empty Report',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'next_run' => $pastDate,
        'is_active' => TRUE,
      ])
      ->execute()
      ->single();

    $results = SearchSchedule::sendDue(FALSE)
      ->setScheduleId($schedule['id'])
      ->execute();

    $this->assertSame('skipped', $results[0]['status']);
    $this->assertSame('no_results', $results[0]['reason']);

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();
    // Advanced to keep cadence, but nothing was sent.
    $this->assertGreaterThan($pastDate, $refreshed['next_run']);
    $this->assertNull($refreshed['last_run']);
  }

  /**
   * With send_when_empty enabled, an empty report is still emailed so the
   * recipients know the run happened and simply had no data.
   */
  public function testSendDueSendsWhenEmptyIfConfigured(): void {
    [, $display] = $this->createEmptyDisplayFixture('sendempty');
    $contact = $this->createTestEntity('Contact', [
      'first_name' => 'SendEmpty',
      'last_name' => 'Recipient',
      'email_primary.email' => 'sendempty@example.com',
    ], 'contact_sendempty');

    $pastDate = date('Y-m-d H:i:s', strtotime('-1 hour'));
    $schedule = SearchSchedule::create(FALSE)
      ->setValues([
        'search_display_id' => $display['id'],
        'label' => 'Empty But Send',
        'subject' => 'Empty Report',
        'recipients' => [$contact['id']],
        'format' => 'csv',
        'frequency_unit' => 'day',
        'frequency_interval' => 1,
        'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
        'next_run' => $pastDate,
        'is_active' => TRUE,
        'send_when_empty' => TRUE,
      ])
      ->execute()
      ->single();

    $this->assertTrue($schedule['send_when_empty']);

    $results = SearchSchedule::sendDue(FALSE)
      ->setScheduleId($schedule['id'])
      ->execute();

    $this->assertSame('sent', $results[0]['status']);

    $refreshed = SearchSchedule::get(FALSE)
      ->addWhere('id', '=', $schedule['id'])
      ->execute()
      ->single();
    $this->assertNotNull($refreshed['last_run']);
  }

  /**
   * The schedule's "Filters" section should narrow the emailed report. The
   * editor stores filters as search-clause arrays ([field, op, value]); sendDue
   * merges them into the search's WHERE. A filter that matches nothing empties
   * the report (skipped unless send_when_empty), while a matching filter still
   * has results and is sent.
   */
  public function testScheduleFiltersNarrowTheReport(): void {
    [, $display] = $this->createDisplayFixture('filt');
    $keep = $this->createTestEntity('Contact', [
      'first_name' => 'Keeper',
      'last_name' => 'Filtered',
      'email_primary.email' => 'keeper@example.com',
    ], 'contact_keep');
    $this->createTestEntity('Contact', [
      'first_name' => 'Dropme',
      'last_name' => 'Filtered',
      'email_primary.email' => 'dropme@example.com',
    ], 'contact_drop');

    $sendWithFilters = function (array $filters) use ($display) {
      $pastDate = date('Y-m-d H:i:s', strtotime('-1 hour'));
      $schedule = SearchSchedule::create(FALSE)
        ->setValues([
          'search_display_id' => $display['id'],
          'label' => 'Filtered Schedule',
          'subject' => 'Filtered Report',
          'recipients' => [$this->getTestEntityID('Contact', 'contact_keep')],
          'format' => 'csv',
          'frequency_unit' => 'day',
          'frequency_interval' => 1,
          'start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
          'next_run' => $pastDate,
          'is_active' => TRUE,
          'filters' => $filters,
        ])
        ->execute()
        ->single();
      return SearchSchedule::sendDue(FALSE)
        ->setScheduleId($schedule['id'])
        ->execute()[0];
    };

    // A filter that matches a real contact leaves results, so the report sends.
    $matched = $sendWithFilters([['display_name', '=', $keep['display_name']]]);
    $this->assertSame('sent', $matched['status']);

    // A filter that matches nothing empties the report, so it is skipped. If the
    // filter were ignored the full contact list would remain and it would send.
    $empty = $sendWithFilters([['display_name', '=', 'No Such Contact ZZ']]);
    $this->assertSame('skipped', $empty['status']);
    $this->assertSame('no_results', $empty['reason']);
  }

}
