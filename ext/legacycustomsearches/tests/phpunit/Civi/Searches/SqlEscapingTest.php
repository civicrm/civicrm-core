<?php

namespace Civi\Searches;

use Civi\Test;
use Civi\Test\EntityTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use CRM_Core_Config;
use CRM_Core_DAO;
use CRM_Core_Session;
use PHPUnit\Framework\TestCase;

/**
 * Form values of legacy custom searches are not interpolated into SQL.
 *
 * @group headless
 */
class SqlEscapingTest extends TestCase implements HeadlessInterface, TransactionalInterface {

  use EntityTrait;

  /**
   * Shifts a far-future date into the past while keeping the quotes balanced.
   */
  private const DATE_PAYLOAD = "2999-01-01' - INTERVAL 2000 YEAR AND '1' <= '1";

  public function setUpHeadless(): Test\CiviEnvBuilder {
    return Test::headless()->install(['legacycustomsearches'])->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $userID = $this->createTestEntity('Individual', ['first_name' => 'admin', 'last_name' => 'Variant'], 'admin')['id'];
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'access CiviContribute', 'access CiviEvent'];
    CRM_Core_Session::singleton()->set('userID', $userID);
  }

  /**
   * Runs the SQL a search returns; the legacy classes declare none of their properties.
   *
   * @return int[]|string
   *   Sorted IDs, or 'refused: <message>' if building or running the query throws.
   */
  private function runSearch(callable $buildSql, string $column = 'contact_id') {
    $errorReporting = error_reporting(E_ALL & ~E_DEPRECATED);
    try {
      $ids = array_column(CRM_Core_DAO::executeQuery($buildSql())->fetchAll(), $column);
    }
    catch (\Throwable $e) {
      return 'refused: ' . $e->getMessage();
    }
    finally {
      error_reporting($errorReporting);
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    return $ids;
  }

  /**
   * Returns the IDs of a control search, failing on a refused query.
   */
  private function found($result): array {
    $this->assertIsArray($result, (string) json_encode($result));
    return $result;
  }

  private function assertNotInterpolated($result, int $id, string $message): void {
    $this->assertTrue((is_string($result) && !str_contains($result, 'DB Error')) || (!is_string($result) && !in_array($id, $result)), $message . ': ' . json_encode($result));
  }

  /**
   * Creates a tagged contact with a contribution paying for an event registration.
   */
  private function setUpRecords(): array {
    $contactID = $this->createTestEntity('Individual', ['first_name' => 'target', 'last_name' => 'Variant'], 'target')['id'];
    $tagID = $this->createTestEntity('Tag', ['name' => 'variant_tag', 'used_for' => 'civicrm_contact'])['id'];
    $this->createTestEntity('EntityTag', ['tag_id' => $tagID, 'entity_table' => 'civicrm_contact', 'entity_id' => $contactID]);
    $contributionID = $this->createTestEntity('Contribution', [
      'contact_id' => $contactID,
      'financial_type_id:name' => 'Donation',
      'total_amount' => 100,
      'receive_date' => '2020-06-01',
    ])['id'];
    $eventID = $this->createTestEntity('Event', ['title' => 'Variant event', 'event_type_id:name' => 'Conference', 'start_date' => '2020-07-01'])['id'];
    $participantID = $this->createTestEntity('Participant', ['contact_id' => $contactID, 'event_id' => $eventID, 'status_id:name' => 'Registered'])['id'];
    $payment = ['participant_id' => $participantID, 'contribution_id' => $contributionID];
    \CRM_Event_BAO_ParticipantPayment::create($payment);
    return ['contact' => $contactID, 'tag' => $tagID, 'event' => $eventID];
  }

  public static function dateSearchProvider(): array {
    return [
      'DateAdded' => ['CRM_Contact_Form_Search_Custom_DateAdded', 'contact_id'],
      'TagContributions' => ['CRM_Contact_Form_Search_Custom_TagContributions', 'contact_id'],
      'EventAggregate' => ['CRM_Contact_Form_Search_Custom_EventAggregate', 'event_id'],
    ];
  }

  /**
   * A start date is not interpolated into the SQL.
   *
   * @dataProvider dateSearchProvider
   */
  public function testStartDateIsNotInterpolated(string $class, string $column): void {
    $ids = $this->setUpRecords();
    $expected = $class === 'CRM_Contact_Form_Search_Custom_EventAggregate' ? $ids['event'] : $ids['contact'];
    $search = function (string $startDate) use ($class, $column, $ids) {
      $formValues = ['start_date' => $startDate, 'end_date' => '', 'tag' => $ids['tag'], 'event_id' => $ids['event']];
      return $this->runSearch(fn() => (new $class($formValues))->all(), $column);
    };

    // Controls: the record lies after 2000-01-01 and before 2999-01-01, in both date formats.
    $this->assertContains($expected, $this->found($search('2000-01-01')));
    $this->assertContains($expected, $this->found($search('20000101')));
    $this->assertNotContains($expected, $this->found($search('2999-01-01')));
    $this->assertNotInterpolated($search(self::DATE_PAYLOAD), $expected, "$class interpolates start_date");
  }

  public static function idSearchProvider(): array {
    return [
      'TagContributions tag' => ['CRM_Contact_Form_Search_Custom_TagContributions', 'contact_id', 'tag'],
      'EventAggregate event_id' => ['CRM_Contact_Form_Search_Custom_EventAggregate', 'event_id', 'event'],
    ];
  }

  /**
   * An ID filter is not interpolated into the SQL.
   *
   * @dataProvider idSearchProvider
   */
  public function testIdFilterIsNotInterpolated(string $class, string $column, string $key): void {
    $ids = $this->setUpRecords();
    $expected = $column === 'event_id' ? $ids['event'] : $ids['contact'];
    $field = $key === 'tag' ? 'tag' : 'event_id';
    $search = function ($value) use ($class, $column, $ids, $field) {
      $formValues = [$field => $value] + ['start_date' => '', 'end_date' => '', 'tag' => $ids['tag'], 'event_id' => $ids['event']];
      return $this->runSearch(fn() => (new $class($formValues))->all(), $column);
    };

    $this->assertContains($expected, $this->found($search((string) $ids[$key])));
    $this->assertNotContains($expected, $this->found($search('999999')));
    $this->assertNotInterpolated($search('999999 OR 1=1'), $expected, "$class interpolates $field");
  }

  public static function sybntAmountProvider(): array {
    return [
      'min_amount' => ['min_amount', '1', '999999.50', '999999 OR 1'],
      'max_amount' => ['max_amount', '100.00', '1.5', '1 OR 1'],
    ];
  }

  /**
   * ContribSYBNT amount limits are not interpolated into the SQL.
   *
   * @dataProvider sybntAmountProvider
   */
  public function testContribSybntAmountIsNotInterpolated(string $field, string $match, string $miss, string $payload): void {
    $ids = $this->setUpRecords();
    $search = fn(string $value) => $this->runSearch(function () use ($field, $value) {
      $formValues = [$field => $value];
      return (new \CRM_Contact_Form_Search_Custom_ContribSYBNT($formValues))->contactIDs();
    });

    $this->assertContains($ids['contact'], $this->found($search($match)));
    $this->assertNotContains($ids['contact'], $this->found($search($miss)));
    $this->assertNotInterpolated($search($payload), $ids['contact'], "ContribSYBNT interpolates $field");
  }

  /**
   * ContribSYBNT exclusion amounts are not interpolated into the SQL.
   */
  public function testContribSybntExcludeAmountIsNotInterpolated(): void {
    $ids = $this->setUpRecords();
    $search = fn(string $value) => $this->runSearch(function () use ($value) {
      $formValues = ['exclude_start_date' => '2000-01-01', 'exclude_end_date' => '2999-12-31', 'exclude_min_amount' => $value];
      return (new \CRM_Contact_Form_Search_Custom_ContribSYBNT($formValues))->contactIDs();
    });

    // Contacts with at least the exclusion amount in total are excluded.
    $this->assertNotContains($ids['contact'], $this->found($search('50.5')));
    $this->assertContains($ids['contact'], $this->found($search('500')));
    $this->assertNotInterpolated($search('50.5 AND 0'), $ids['contact'], 'ContribSYBNT interpolates exclude_min_amount');
  }

  public static function aggregateProvider(): array {
    return [
      'receive_date_low' => ['receive_date_low', '2020-01-01', '2021-01-01', self::DATE_PAYLOAD],
      'min_amount' => ['min_amount', '1,000', '5,000', '1 OR 1'],
    ];
  }

  /**
   * ContributionAggregate filters are not interpolated into the SQL.
   *
   * @dataProvider aggregateProvider
   */
  public function testContributionAggregateIsNotInterpolated(string $field, string $match, string $miss, string $payload): void {
    $ids = $this->setUpRecords();
    $this->createTestEntity('Contribution', [
      'contact_id' => $ids['contact'],
      'financial_type_id:name' => 'Donation',
      'total_amount' => 1000,
      'receive_date' => '2020-06-02',
    ]);
    $search = fn(string $value) => $this->runSearch(function () use ($field, $value) {
      $formValues = [$field => $value];
      return (new \CRM_Contact_Form_Search_Custom_ContributionAggregate($formValues))->all();
    });

    $this->assertContains($ids['contact'], $this->found($search($match)));
    $this->assertNotContains($ids['contact'], $this->found($search($miss)));
    $this->assertNotInterpolated($search($payload), $ids['contact'], "ContributionAggregate interpolates $field");
  }

}
