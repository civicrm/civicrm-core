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


namespace api\v4\Action;

use api\v4\Api4TestBase;
use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\CustomGroup;
use Civi\Api4\Query\SqlFunctionFILESIZE;
use Civi\Api4\Utils\CoreUtil;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SqlFunctionTest extends Api4TestBase implements TransactionalInterface {

  /**
   * Session group_concat_max_len to restore after a test has lowered it.
   *
   * @var int|null
   */
  private $originalGroupConcatMaxLen;

  public function tearDown(): void {
    \Civi::settings()->revert('fiscalYearStart');
    if ($this->originalGroupConcatMaxLen !== NULL) {
      \CRM_Core_DAO::executeQuery('SET SESSION group_concat_max_len = ' . $this->originalGroupConcatMaxLen);
    }
    parent::tearDown();
  }

  public function testGetFunctions(): void {
    $functions = array_column(CoreUtil::getSqlFunctions(), NULL, 'name');
    $this->assertArrayHasKey('SUM', $functions);
    $this->assertArrayNotHasKey('', $functions);
    $this->assertArrayNotHasKey('SqlFunction', $functions);
    $this->assertSame(1, $functions['MAX']['params'][0]['min_expr']);
    $this->assertSame(1, $functions['MAX']['params'][0]['max_expr']);
    $this->assertFalse($functions['YEAR']['options']);
    $this->assertFalse($functions['FISCAL_YEAR']['options']);
    $this->assertSame('Integer', $functions['FISCAL_YEAR']['dataType']);
    $this->assertSame(1, $functions['MONTH']['options'][0]['id']);
    $this->assertSame(12, $functions['MONTH']['options'][11]['id']);
  }

  public function testGroupAggregates(): void {
    $donationID = $this->getFinancialTypeID('Donation');
    $cid = Contact::create(FALSE)->addValue('first_name', 'bill')->execute()->first()['id'];
    Contribution::save(FALSE)
      ->setDefaults(['contact_id' => $cid, 'financial_type_id:name' => 'Donation'])
      ->setRecords([
        ['total_amount' => 100, 'receive_date' => '2020-01-01'],
        ['total_amount' => 200, 'receive_date' => '2020-02-01'],
        ['total_amount' => 300, 'receive_date' => '2020-03-01', 'financial_type_id:name' => 'Member Dues'],
        ['total_amount' => 400, 'receive_date' => '2020-04-01', 'financial_type_id:name' => 'Event Fee'],
      ])
      ->execute();

    // Test GROUP_NTH
    $agg = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('GROUP_NTH(total_amount N= 2 ORDER BY id) AS second_amount')
      ->addSelect('GROUP_NTH(total_amount N= -2 ORDER BY id) AS second_to_last_amount')
      ->addSelect('GROUP_NTH(financial_type_id:name N= 1 ORDER BY id) AS first_type')
      ->addSelect('GROUP_NTH(financial_type_id:name N= 3 ORDER BY id) AS third_type')
      ->addSelect('GROUP_NTH(financial_type_id:name N= -1 ORDER BY id) AS last_type')
      ->addSelect('GROUP_NTH(financial_type_id:name N= 5 ORDER BY id) AS fifth_type')
      ->addSelect('GROUP_NTH(MONTH(receive_date):label N= 2 ORDER BY id) AS second_month')
      ->addSelect('COUNT(*) AS count')
      ->execute()
      ->first();

    $this->assertTrue(4 === $agg['count']);
    $this->assertSame(200.0, $agg['second_amount']);
    $this->assertSame(300.0, $agg['second_to_last_amount']);
    $this->assertSame('Donation', $agg['first_type']);
    $this->assertSame('Member Dues', $agg['third_type']);
    $this->assertSame('Event Fee', $agg['last_type']);
    $this->assertNull($agg['fifth_type']);
    $this->assertSame('February', $agg['second_month']);

    // Test AVG, SUM, MAX, MIN, COUNT
    $agg = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('AVG(total_amount) AS average')
      ->addSelect('SUM(total_amount)')
      ->addSelect('MAX(total_amount)')
      ->addSelect('MIN(total_amount)')
      ->addSelect('COUNT(*) AS count')
      ->addOrderBy('average')
      ->execute()
      ->first();
    $this->assertTrue(250.0 === $agg['average']);
    $this->assertTrue(1000.0 === $agg['SUM:total_amount']);
    $this->assertTrue(400.0 === $agg['MAX:total_amount']);
    $this->assertTrue(100.0 === $agg['MIN:total_amount']);
    $this->assertTrue(4 === $agg['count']);

    // Test GROUP_CONCAT
    $agg = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('GROUP_CONCAT(financial_type_id:name)')
      ->addSelect('GROUP_CONCAT(financial_type_id)')
      ->addSelect('COUNT(*) AS count')
      ->execute()
      ->first();

    $this->assertTrue(4 === $agg['count']);
    $this->assertContains('Donation', $agg['GROUP_CONCAT:financial_type_id:name']);
    foreach ($agg['GROUP_CONCAT:financial_type_id'] as $type) {
      $this->assertTrue(is_int($type));
    }

    // Test GROUP_CONCAT with functions
    $agg = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addWhere('contact_id', '=', $cid)
      ->addSelect("GROUP_CONCAT(CONCAT(financial_type_id, ', ', contact_id, ', ', total_amount))")
      ->addSelect("GROUP_CONCAT((financial_type_id = $donationID)) AS is_donation")
      ->addSelect("GROUP_CONCAT(MONTH(receive_date):label) AS months")
      ->addSelect('COUNT(*) AS count')
      ->execute()
      ->first();

    $this->assertTrue(4 === $agg['count']);
    $this->assertContains($donationID . ', ' . $cid . ', 100.00', $agg['GROUP_CONCAT:financial_type_id_contact_id_total_amount']);
    $this->assertEquals([TRUE, TRUE, FALSE, FALSE], $agg['is_donation']);
    $this->assertEquals(['January', 'February', 'March', 'April'], $agg['months']);

    // Test GROUP_FIRST
    $agg = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('GROUP_FIRST(financial_type_id:name ORDER BY id) AS financial_type_1')
      ->addSelect("GROUP_FIRST((financial_type_id = $donationID) ORDER BY id) AS is_donation_1")
      ->addSelect("GROUP_FIRST((financial_type_id = $donationID) ORDER BY id DESC) AS is_donation_4")
      ->addSelect("GROUP_FIRST(MONTH(receive_date):label ORDER BY id) AS months")
      ->addSelect('COUNT(*) AS count')
      ->execute()
      ->first();

    $this->assertTrue(4 === $agg['count']);
    $this->assertSame('Donation', $agg['financial_type_1']);
    $this->assertSame('January', $agg['months']);
    $this->assertTrue($agg['is_donation_1']);
    $this->assertFalse($agg['is_donation_4']);
  }

  /**
   * Test that GROUP_FIRST on a Date field can be filtered correctly.
   *
   * MySQL's GROUP_CONCAT returns Date values as 'Y-m-d' strings. Without a fix,
   * the filter generates `col` > '20230301' (Ymd format), but when compared to
   * '2023-06-01' (Y-m-d format from GROUP_CONCAT), the '-' (ASCII 45) < '0' (ASCII 48)
   * at position 5 means all same-year dates sort incorrectly.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/6612
   */
  public function testGroupFirstDateFieldFilter(): void {
    $lastName = uniqid(__FUNCTION__);
    $contacts = $this->saveTestRecords('Individual', [
      'records' => [
        // All birth dates in the same year to expose the comparison bug.
        // Alpha: Feb — excluded by filter > 2023-03-01
        // Beta:  Jun — included
        // Gamma: Sep — included
        ['last_name' => $lastName, 'birth_date' => '2023-02-01'],
        ['last_name' => $lastName, 'birth_date' => '2023-06-01'],
        ['last_name' => $lastName, 'birth_date' => '2023-09-01'],
      ],
    ]);

    $result = Contact::get(FALSE)
      ->addSelect('id')
      ->addSelect('GROUP_FIRST(birth_date ORDER BY id ASC) AS GROUP_FIRST_birth_date')
      ->addGroupBy('id')
      ->addWhere('last_name', '=', $lastName)
      ->addHaving('GROUP_FIRST_birth_date', '>', '2023-03-01')
      ->execute();

    $this->assertCount(2, $result, 'Should return Beta and Gamma (birth dates after 2023-03-01)');
    $returnedIds = array_column((array) $result, 'id');
    $this->assertContains($contacts[1]['id'], $returnedIds, 'Beta (June) should be included');
    $this->assertContains($contacts[2]['id'], $returnedIds, 'Gamma (September) should be included');
    $this->assertNotContains($contacts[0]['id'], $returnedIds, 'Alpha (February) should be excluded');
  }

  public function testGroupConcatUnique(): void {
    $cid1 = $this->createTestRecord('Contact')['id'];
    $cid2 = $this->createTestRecord('Contact')['id'];

    $this->saveTestRecords('Address', [
      'records' => [
        ['contact_id' => $cid1, 'city' => 'A', 'location_type_id:name' => 'Home'],
        ['contact_id' => $cid1, 'city' => 'A', 'location_type_id:name' => 'Work'],
        ['contact_id' => $cid1, 'city' => 'B', 'location_type_id:name' => 'Main'],
      ],
    ]);
    $this->saveTestRecords('Email', [
      'records' => [
        ['contact_id' => $cid1, 'email' => 'test1@example.org', 'location_type_id:name' => 'Home'],
        ['contact_id' => $cid1, 'email' => 'test2@example.org', 'location_type_id:name' => 'Work'],
      ],
    ]);

    $result = Contact::get(FALSE)
      ->addSelect('GROUP_CONCAT(UNIQUE address.id) AS address_id')
      ->addSelect('GROUP_CONCAT(UNIQUE address.city) AS address_city')
      ->addSelect('GROUP_CONCAT(UNIQUE email.email) AS email')
      ->addGroupBy('id')
      ->addJoin('Address AS address', 'LEFT', ['id', '=', 'address.contact_id'])
      ->addJoin('Email AS email', 'LEFT', ['id', '=', 'email.contact_id'])
      ->addOrderBy('id')
      ->addWhere('id', 'IN', [$cid1, $cid2])
      ->execute();

    $this->assertEquals(['A', 'A', 'B'], $result[0]['address_city']);
    $this->assertEquals(['test1@example.org', 'test2@example.org'], $result[0]['email']);
  }

  /**
   * A grouping longer than MySQL's default group_concat_max_len of 1024 bytes is returned whole.
   */
  public function testGroupConcatLongerThanDefaultMaxLen(): void {
    $lastName = $this->createContactsWithLongLegalNames();
    $legalNames = $this->getLongLegalNames();

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addGroupBy('last_name')
      ->addSelect('GROUP_CONCAT(legal_name ORDER BY legal_name) AS legal_names')
      ->addSelect('GROUP_NTH(legal_name N= 10 ORDER BY legal_name) AS last_legal_name')
      ->execute()->single();

    $this->assertSame($legalNames, $result['legal_names']);
    $this->assertSame($legalNames[9], $result['last_legal_name']);
  }

  /**
   * The connection's GROUP_CONCAT limit is at least 1 MB, also on MySQL with its default of 1024 bytes.
   */
  public function testGroupConcatMaxLenIsAtLeastOneMegabyte(): void {
    $limit = (int) \CRM_Core_DAO::singleValueQuery('SELECT @@SESSION.group_concat_max_len');
    $this->assertGreaterThanOrEqual(1048576, $limit);
  }

  public static function groupConcatExpressions(): array {
    return [
      'List' => ['GROUP_CONCAT(legal_name ORDER BY legal_name) AS legal_names'],
      'last item' => ['GROUP_NTH(legal_name N= -1 ORDER BY legal_name) AS last_legal_name'],
      'first item and list' => ['GROUP_FIRST(legal_name ORDER BY legal_name) AS first_legal_name', 'GROUP_CONCAT(legal_name ORDER BY legal_name) AS legal_names'],
    ];
  }

  /**
   * A grouping cut off at group_concat_max_len fails instead of returning a partial or wrong value.
   *
   * @dataProvider groupConcatExpressions
   */
  public function testGroupConcatLongerThanMaxLenFails(string ...$select): void {
    $lastName = $this->createContactsWithLongLegalNames();
    $this->originalGroupConcatMaxLen = (int) \CRM_Core_DAO::singleValueQuery('SELECT @@SESSION.group_concat_max_len');
    \CRM_Core_DAO::executeQuery('SET SESSION group_concat_max_len = 1024');

    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('longer than group_concat_max_len (1024 bytes)');
    Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addGroupBy('last_name')
      ->addSelect(...$select)
      ->execute();
  }

  /**
   * The first item is returned even when the rest of the grouping is cut off at group_concat_max_len.
   */
  public function testGroupFirstLongerThanMaxLen(): void {
    $lastName = $this->createContactsWithLongLegalNames();
    $this->originalGroupConcatMaxLen = (int) \CRM_Core_DAO::singleValueQuery('SELECT @@SESSION.group_concat_max_len');
    \CRM_Core_DAO::executeQuery('SET SESSION group_concat_max_len = 1024');

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addGroupBy('last_name')
      ->addSelect('GROUP_FIRST(legal_name ORDER BY legal_name) AS first_legal_name')
      ->addSelect('GROUP_NTH(legal_name N= 1 ORDER BY legal_name) AS nth_legal_name')
      ->execute()->single();

    $this->assertSame($this->getLongLegalNames()[0], $result['first_legal_name']);
    $this->assertSame($this->getLongLegalNames()[0], $result['nth_legal_name']);
  }

  /**
   * Ten names of 120 characters add up to more than 1200 bytes.
   */
  private function getLongLegalNames(): array {
    return array_map(fn($letter) => str_repeat($letter, 120), range('a', 'j'));
  }

  private function createContactsWithLongLegalNames(): string {
    $lastName = uniqid();
    $this->saveTestRecords('Contact', [
      'records' => array_map(fn($legalName) => ['last_name' => $lastName, 'legal_name' => $legalName], $this->getLongLegalNames()),
    ]);
    return $lastName;
  }

  /**
   * An unknown option value keeps its position in a GROUP_CONCAT of labels.
   */
  public function testGroupConcatLabelWithUnknownOption(): void {
    $lastName = uniqid();
    $this->saveTestRecords('Contact', [
      'records' => [
        ['last_name' => $lastName, 'preferred_language' => 'en_US'],
        ['last_name' => $lastName, 'preferred_language' => 'en_XX'],
        ['last_name' => $lastName, 'preferred_language' => 'fr_FR'],
      ],
    ]);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addGroupBy('last_name')
      ->addSelect('GROUP_CONCAT(preferred_language:label ORDER BY preferred_language) AS labels')
      ->addSelect('GROUP_CONCAT(preferred_language ORDER BY preferred_language) AS codes')
      ->execute()->single();

    $this->assertSame(['en_US', 'en_XX', 'fr_FR'], $result['codes']);
    $this->assertSame(['English (United States)', NULL, 'French (France)'], $result['labels']);
  }

  public function testGroupHaving(): void {
    $cid = Contact::create(FALSE)->addValue('first_name', 'donor')->execute()->first()['id'];
    Contribution::save(FALSE)
      ->setDefaults(['contact_id' => $cid, 'financial_type_id:name' => 'Donation'])
      ->setRecords([
        ['total_amount' => 100, 'receive_date' => '2020-02-02'],
        ['total_amount' => 200, 'receive_date' => '2020-02-02'],
        ['total_amount' => 300, 'receive_date' => '2020-03-03'],
        ['total_amount' => 400, 'receive_date' => '2020-04-04'],
      ])
      ->execute();
    $result = Contribution::get(FALSE)
      ->addGroupBy('contact_id')
      ->addGroupBy('receive_date')
      ->addSelect('contact_id')
      ->addSelect('receive_date')
      ->addSelect('AVG(total_amount) AS average')
      ->addSelect('SUM(total_amount)')
      ->addSelect('MAX(total_amount)')
      ->addSelect('MIN(total_amount)')
      ->addSelect('COUNT(*) AS count')
      ->addOrderBy('receive_date')
      ->addHaving('contact_id', '=', $cid)
      ->addHaving('receive_date', '<', '2020-04-01')
      ->execute();
    $this->assertCount(2, $result);
    $this->assertSame(150.0, $result[0]['average']);
    $this->assertSame(300.0, $result[1]['average']);
    $this->assertSame(300.0, $result[0]['SUM:total_amount']);
    $this->assertSame(300.0, $result[1]['SUM:total_amount']);
    $this->assertSame(200.0, $result[0]['MAX:total_amount']);
    $this->assertSame(100.0, $result[0]['MIN:total_amount']);
    $this->assertSame(2, $result[0]['count']);
    $this->assertSame(1, $result[1]['count']);

    $result = (array) civicrm_api4('Contribution', 'get', [
      'checkPermissions' => FALSE,
      'groupBy' => ['contact_id', 'receive_date'],
      'select' => ['contact_id', 'DATE(receive_date)', 'SUM(total_amount)'],
      'orderBy' => ['receive_date' => 'ASC'],
      'where' => [
        ['contact_id', '=', $cid],
      ],
      'having' => [
        ['SUM(total_amount)', '>', 300],
      ],
    ], ['DATE:receive_date' => 'SUM:total_amount']);
    $this->assertCount(1, $result);
    $this->assertEquals(['2020-04-04' => 400], $result);
  }

  /**
   * HAVING clauses that compare a Timestamp/Date-valued aggregate function (e.g. GROUP_FIRST,
   * which is implemented as SUBSTRING_INDEX(GROUP_CONCAT(...))) against a date must not degrade
   * into a lexicographic string comparison. MySQL's GROUP_CONCAT always returns a string, so
   * without a cast back to a real date type, `'2020-02-02 00:00:00' > '20200101000000'`
   * evaluates FALSE (the `-` character sorts before any digit), incorrectly excluding rows whose
   * date actually is later than the filter.
   */
  public function testGroupHavingWithDateAggregateFunction(): void {
    $cid = Contact::create(FALSE)->addValue('first_name', 'donor')->execute()->first()['id'];
    Contribution::save(FALSE)
      ->setDefaults(['contact_id' => $cid, 'financial_type_id:name' => 'Donation'])
      ->setRecords([
        // Earliest receive_date is in the same year as, but chronologically after, the HAVING
        // filter below. This is exactly the case a naive string comparison gets wrong.
        ['total_amount' => 100, 'receive_date' => '2020-02-02'],
        ['total_amount' => 200, 'receive_date' => '2020-09-23'],
        ['total_amount' => 300, 'receive_date' => '2025-02-08'],
      ])
      ->execute();

    // Timestamp field (Contribution.receive_date) via GROUP_FIRST.
    $result = Contribution::get(FALSE)
      ->addSelect('contact_id', 'GROUP_FIRST(receive_date ORDER BY receive_date ASC) AS first_date')
      ->addWhere('contact_id', '=', $cid)
      ->addGroupBy('contact_id')
      ->addHaving('first_date', '>', '2020-01-01')
      ->execute();
    $this->assertCount(1, $result);
    $this->assertSame('2020-02-02 00:00:00', $result[0]['first_date']);

    // Same query but the HAVING filter should correctly exclude when the earliest date is not
    // actually after the filter.
    $result = Contribution::get(FALSE)
      ->addSelect('contact_id', 'GROUP_FIRST(receive_date ORDER BY receive_date ASC) AS first_date')
      ->addWhere('contact_id', '=', $cid)
      ->addGroupBy('contact_id')
      ->addHaving('first_date', '>', '2020-02-02')
      ->execute();
    $this->assertCount(0, $result);

    // Date field (Contact.birth_date, grouped across 2 contacts sharing a nick_name) via
    // GROUP_FIRST, to cover the 'Date' (not just 'Timestamp') cast branch.
    $group = uniqid('havingDateGroup');
    Contact::create(FALSE)
      ->addValue('first_name', 'donorA')
      ->addValue('nick_name', $group)
      ->addValue('birth_date', '2020-02-02')
      ->execute();
    Contact::create(FALSE)
      ->addValue('first_name', 'donorB')
      ->addValue('nick_name', $group)
      ->addValue('birth_date', '2020-05-05')
      ->execute();

    $result = Contact::get(FALSE)
      ->addSelect('nick_name', 'GROUP_FIRST(birth_date ORDER BY birth_date ASC) AS first_birth')
      ->addWhere('nick_name', '=', $group)
      ->addGroupBy('nick_name')
      ->addHaving('first_birth', '>', '2020-01-01')
      ->execute();
    $this->assertCount(1, $result);
    $this->assertSame('2020-02-02', $result[0]['first_birth']);
  }

  public function testComparisonFunctions(): void {
    $cid = Contact::create(FALSE)
      ->addValue('first_name', 'hello')
      ->execute()->first()['id'];
    $sampleData = [
      ['subject' => 'abc', 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $cid, 'duration' => 123, 'location' => 'abc', 'activity_date_time' => '2025-02-01 01:00:00'],
      ['subject' => 'xyz', 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $cid, 'location' => 'abc', 'is_deleted' => 1, 'activity_date_time' => '2025-02-01 01:00:03'],
      ['subject' => 'def', 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $cid, 'duration' => 456, 'location' => 'abc', 'activity_date_time' => '2025-02-01 03:00:00'],
    ];

    $aids = Activity::save(FALSE)
      ->setRecords($sampleData)
      ->execute()->column('id');

    $result = Activity::get(FALSE)
      ->addWhere('id', 'IN', $aids)
      ->addSelect('IF(is_deleted, 1, 0) AS trashed')
      ->addSelect('NULLIF(subject, location) AS nullif_subject_is_location')
      ->addSelect('NULLIF(duration, 456) AS nullif_duration_is_456')
      ->addSelect('COALESCE(duration, location) AS coalesce_duration_location')
      ->addSelect('GREATEST(duration, 0200) AS greatest_of_duration_or_200')
      ->addSelect('LEAST(duration, 300) AS least_of_duration_and_300')
      ->addSelect('ISNULL(duration) AS duration_isnull')
      ->addSelect('ISNOTNULL(duration) AS duration_isnotnull')
      ->addSelect('IFNULL(duration, 2) AS ifnull_duration_2')
      ->addSelect('created_date')
      ->addSelect('activity_date_time')
      ->addSelect('TIMESTAMPDIFF(SECOND, created_date, activity_date_time) AS time_diff')
      ->addOrderBy('id')
      ->execute()->indexBy('id');

    $this->assertCount(3, $result);
    $this->assertSame(0, $result[$aids[0]]['trashed']);
    $this->assertSame(1, $result[$aids[1]]['trashed']);
    $this->assertSame(0, $result[$aids[2]]['trashed']);

    $this->assertNull($result[$aids[0]]['nullif_subject_is_location']);
    $this->assertSame('xyz', $result[$aids[1]]['nullif_subject_is_location']);
    $this->assertSame('def', $result[$aids[2]]['nullif_subject_is_location']);

    $this->assertSame(123, $result[$aids[0]]['nullif_duration_is_456']);
    $this->assertNull($result[$aids[1]]['nullif_duration_is_456']);
    $this->assertNull($result[$aids[2]]['nullif_duration_is_456']);

    $this->assertSame('123', $result[$aids[0]]['coalesce_duration_location']);
    $this->assertSame('abc', $result[$aids[1]]['coalesce_duration_location']);
    $this->assertSame('456', $result[$aids[2]]['coalesce_duration_location']);

    $this->assertSame(200, $result[$aids[0]]['greatest_of_duration_or_200']);
    $this->assertNull($result[$aids[1]]['greatest_of_duration_or_200']);
    $this->assertSame(456, $result[$aids[2]]['greatest_of_duration_or_200']);

    $this->assertSame(123, $result[$aids[0]]['least_of_duration_and_300']);
    $this->assertNull($result[$aids[1]]['least_of_duration_and_300']);
    $this->assertSame(300, $result[$aids[2]]['least_of_duration_and_300']);

    $this->assertFalse($result[$aids[0]]['duration_isnull']);
    $this->assertTrue($result[$aids[1]]['duration_isnull']);
    $this->assertFalse($result[$aids[2]]['duration_isnull']);

    $this->assertTrue($result[$aids[0]]['duration_isnotnull']);
    $this->assertFalse($result[$aids[1]]['duration_isnotnull']);
    $this->assertTrue($result[$aids[2]]['duration_isnotnull']);

    $this->assertSame(123, $result[$aids[0]]['ifnull_duration_2']);
    $this->assertSame(2, $result[$aids[1]]['ifnull_duration_2']);
    $this->assertSame(456, $result[$aids[2]]['ifnull_duration_2']);

    // Calculate expected TIMESTAMPDIFF
    foreach ($aids as $aid) {
      // Calculate difference between created_date and activity_date_time
      $origin = new \DateTimeImmutable($result[$aid]['created_date']);
      $target = new \DateTimeImmutable($result[$aid]['activity_date_time']);
      $diffInSeconds = $target->getTimestamp() - $origin->getTimestamp();

      // The behaviors of TIMESTAMPDIFF() and DateTimeImmutable->getTimestamp() are
      // fundamentally misaligned because
      // (1) the input columns created_date (TIMESTAMP) and activity_date_time (DATETIME) have different TZ handling, and
      // (2) https://lab.civicrm.org/dev/core/-/issues/3121 means that MySQL cannot identify appropriate DST offsets.
      // If your organization's jurisdiction does not observe DST, then maybe you don't care.
      // Similarly, if you're only interested in high-level differences (days/months/years), then DST is a rounding error.
      // But in general, until the timezone situation is better, you have to expect TIMESTAMPDIFF() to give flaky outputs.

      // $this->assertEquals($diffInSeconds, $result[$aid]['time_diff']);
      $this->assertTrue(
        in_array($result[$aid]['time_diff'], [$diffInSeconds, $diffInSeconds + 3600, $diffInSeconds - 3600])
      );

    }
  }

  public function testStringFunctions(): void {
    $sampleData = [
      ['first_name' => 'abc', 'middle_name' => 'Q', 'last_name' => 'tester1', 'source' => '123'],
    ];
    $cid = Contact::save(FALSE)
      ->setRecords($sampleData)
      ->execute()->first()['id'];

    $result = Contact::get(FALSE)
      ->addWhere('id', '=', $cid)
      ->addSelect('CONCAT_WS("|", first_name, middle_name, last_name) AS concat_ws')
      ->addSelect('REPLACE(first_name, "c", "cdef") AS new_first')
      ->addSelect('UPPER(first_name)')
      ->addSelect('LOWER(middle_name)')
      ->addSelect('LEFT(last_name, 3) AS left_last')
      ->addSelect('RIGHT(last_name, 3) AS right_last')
      ->addSelect('SUBSTRING(last_name, 2, 3) AS sub_last')
      ->execute()->first();

    $this->assertSame('abc|Q|tester1', $result['concat_ws']);
    $this->assertSame('abcdef', $result['new_first']);
    $this->assertSame('ABC', $result['UPPER:first_name']);
    $this->assertSame('q', $result['LOWER:middle_name']);
    $this->assertSame('tes', $result['left_last']);
    $this->assertSame('er1', $result['right_last']);
    $this->assertSame('est', $result['sub_last']);
  }

  public function testDateFunctions(): void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'abc', 'last_name' => $lastName, 'birth_date' => '2009-11-11'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => '2010-01-01'],
    ];
    $contacts = $this->saveTestRecords('Contact', [
      'records' => $sampleData,
    ]);

    $result = Contact::get(FALSE)
      ->addSelect('DATEDIFF("2010-01-01", birth_date) AS diff')
      ->addSelect('YEAR(birth_date) AS year')
      ->addSelect('QUARTER(birth_date) AS quarter')
      ->addSelect('MONTH(birth_date) AS month')
      ->addSelect('MONTH(birth_date):label AS month_name')
      ->addSelect('MONTH(birth_date):label')
      ->addSelect('EXTRACT(YEAR_MONTH FROM birth_date) AS year_month')
      ->addSelect('DATE_SUB(birth_date, INTERVAL 1 YEAR) AS birth_date_minus_1_year')
      ->addSelect('DATE_ADD(birth_date, INTERVAL 1 YEAR) AS birth_date_plus_1_year')
      ->addSelect('DAYOFWEEK(birth_date) AS day_number')
      ->addSelect('DAYOFWEEK(birth_date):label AS day_name')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute();

    $this->assertSame(51, $result[0]['diff']);
    $this->assertSame(2009, $result[0]['year']);
    $this->assertSame(4, $result[0]['quarter']);
    $this->assertSame(11, $result[0]['month']);
    $this->assertSame('November', $result[0]['month_name']);
    $this->assertSame('November', $result[0]['MONTH:birth_date:label']);
    $this->assertSame('200911', $result[0]['year_month']);
    $this->assertSame('2008-11-11', $result[0]['birth_date_minus_1_year']);
    $this->assertSame('2010-11-11', $result[0]['birth_date_plus_1_year']);
    $this->assertSame(4, $result[0]['day_number']);
    $this->assertSame('Wednesday', $result[0]['day_name']);

    $this->assertSame(0, $result[1]['diff']);
    $this->assertSame(2010, $result[1]['year']);
    $this->assertSame(1, $result[1]['quarter']);
    $this->assertSame(1, $result[1]['month']);
    $this->assertSame('January', $result[1]['month_name']);
    $this->assertSame('January', $result[1]['MONTH:birth_date:label']);
    $this->assertSame('201001', $result[1]['year_month']);
    $this->assertSame('2009-01-01', $result[1]['birth_date_minus_1_year']);
    $this->assertSame('2011-01-01', $result[1]['birth_date_plus_1_year']);
    $this->assertSame(6, $result[1]['day_number']);
    $this->assertSame('Friday', $result[1]['day_name']);
  }

  public function testAnniversaryFunctions(): void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'abc', 'last_name' => $lastName, 'birth_date' => '2001-02-28'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => '2000-02-29'],
    ];
    $contacts = $this->saveTestRecords('Contact', [
      'records' => $sampleData,
    ]);

    $result = Contact::get(FALSE)
      ->addSelect('birth_date')
      ->addSelect('next_birthday')
      ->addSelect('NEXTANNIV(birth_date) AS next_birthday_date')
      ->addSelect('DAYSTOANNIV(birth_date) AS next_birthday_count')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute();

    $this->assertSame('2001-02-28', $result[0]['birth_date']);
    $this->assertSame('2000-02-29', $result[1]['birth_date']);
    $this->assertNotNull($result[0]['next_birthday']);
    $this->assertNotNull($result[1]['next_birthday']);
    $this->assertNotNull($result[0]['next_birthday_count']);
    $this->assertNotNull($result[1]['next_birthday_count']);
    $this->assertNotNull($result[0]['next_birthday_date']);
    $this->assertNotNull($result[1]['next_birthday_date']);
    $this->assertEquals($result[0]['next_birthday'], $result[0]['next_birthday_count']);
    $this->assertEquals($result[1]['next_birthday'], $result[1]['next_birthday_count']);

    // Check upcoming birthday is a date in the future
    $this->assertGreaterThanOrEqual(date('Y-m-d'), $result[0]['next_birthday_date']);
    [$y, $md] = explode('-', $result[0]['next_birthday_date'], 2);
    $this->assertSame('02-28', $md);

    // This birthday falls on a leap year.
    [$y, $md] = explode('-', $result[1]['next_birthday_date'], 2);
    $this->assertGreaterThanOrEqual(date('Y'), $y);
    // If the upcoming date falls on a leap year, we expect feb 29 to be returned
    if ((new \IntlGregorianCalendar())->isLeapYear($y)) {
      $this->assertSame('02-29', $md);
    }
    // Otherwise it should return feb 28
    else {
      $this->assertSame('02-28', $md);
    }
  }

  public function testIncorrectNumberOfArguments(): void {
    try {
      Activity::get(FALSE)
        ->addSelect('IF(is_deleted) AS whoops')
        ->execute();
      $this->fail('Api should have thrown exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Missing param 2 for SQL function IF', $e->getMessage());
    }

    try {
      Activity::get(FALSE)
        ->addSelect('NULLIF(is_deleted, 1, 2) AS whoops')
        ->execute();
      $this->fail('Api should have thrown exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Too many arguments given for SQL function NULLIF', $e->getMessage());
    }

    try {
      Activity::get(FALSE)
        ->addSelect('CONCAT_WS(",", ) AS whoops')
        ->execute();
      $this->fail('Api should have thrown exception');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Too few arguments to param 2 for SQL function CONCAT_WS', $e->getMessage());
    }
  }

  public function testCurrentDate(): void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'abc', 'last_name' => $lastName, 'birth_date' => 'now'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => 'now - 1 year'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => 'now - 10 year'],
    ];
    Contact::save(FALSE)
      ->setRecords($sampleData)
      ->execute();

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('birth_date', '=', 'CURDATE()', TRUE)
      ->selectRowCount()
      ->execute();
    $this->assertCount(1, $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('birth_date', '<', 'DATE(NOW())', TRUE)
      ->selectRowCount()
      ->execute();
    $this->assertCount(2, $result);
  }

  public function testRandFunction(): void {
    Contact::save(FALSE)
      ->setRecords(array_fill(0, 6, []))
      ->execute();

    $result = Contact::get(FALSE)
      ->addSelect('RAND() AS rand')
      ->addOrderBy('RAND()')
      ->setDebug(TRUE)
      ->setLimit(6)
      ->execute();

    // Random numbers should have been ordered from least to greatest
    $this->assertGreaterThanOrEqual($result[0]['rand'], $result[1]['rand']);
    $this->assertGreaterThanOrEqual($result[1]['rand'], $result[2]['rand']);
    $this->assertGreaterThanOrEqual($result[2]['rand'], $result[3]['rand']);
    $this->assertGreaterThanOrEqual($result[3]['rand'], $result[4]['rand']);
    $this->assertGreaterThanOrEqual($result[4]['rand'], $result[5]['rand']);
  }

  public function testDateInWhereClause(): void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'abc', 'last_name' => $lastName, 'birth_date' => '2009-11-11'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => '2009-01-01'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => '2010-01-01'],
    ];
    Contact::save(FALSE)
      ->setRecords($sampleData)
      ->execute();

    // Should work with isExpression=FALSE
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('YEAR(birth_date)', '=', 2009)
      ->selectRowCount()
      ->execute();
    $this->assertCount(2, $result);

    // Should work with isExpression=TRUE
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('YEAR(birth_date)', '=', 2009, TRUE)
      ->selectRowCount()
      ->execute();
    $this->assertCount(2, $result);

    // Try an expression in the value
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('MONTH(birth_date)', '=', 'MONTH("2030-11-12")', TRUE)
      ->addSelect('birth_date')
      ->execute()->single();
    $this->assertSame('2009-11-11', $result['birth_date']);

    // Try in GROUP_BY
    $result = Contact::get(FALSE)
      ->addSelect('COUNT(id) AS counted')
      ->addWhere('last_name', '=', $lastName)
      ->addGroupBy('EXTRACT(YEAR FROM birth_date)')
      ->execute();
    $this->assertCount(2, $result);
  }

  public function testJsonExtract(): void {
    CustomGroup::delete(FALSE)->addWhere('id', '>', 0)->execute();
    \Civi\Api4\CustomGroup::create(FALSE)
      ->addValue('name', 'json_test')
      ->addValue('title', 'Json test')
      ->addChain('json_object', \Civi\Api4\CustomField::create(FALSE)
        ->addValue('html_type', 'Text')
        ->addValue('name', 'json_object')
        ->addValue('label', 'Json test object field')
        ->addValue('custom_group_id', '$id')
      )
      ->addChain('json_array', \Civi\Api4\CustomField::create(FALSE)
        ->addValue('html_type', 'Text')
        ->addValue('name', 'json_array')
        ->addValue('label', 'Json test array field')
        ->addValue('custom_group_id', '$id')
      )
      ->execute();

    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      [
        'first_name' => 'abc',
        'last_name' => $lastName,
        'json_test.json_object' => json_encode(['a' => 1, 'b' => 'one', 'Contact Country' => 'United Kingdon']),
        'json_test.json_array' => json_encode([1, 2, 3]),
      ],
      [
        'first_name' => 'def',
        'last_name' => $lastName,
        'json_test.json_object' => json_encode(['a' => 2, 'b' => 'two', 'Contact Country' => 'United States']),
        'json_test.json_array' => json_encode([4, 15, 9]),
      ],
    ];
    Contact::save(FALSE)
      ->setRecords($sampleData)
      ->execute();

    // Test JSON_EXTRACT in select
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addSelect('JSON_EXTRACT(json_test.json_object, "$.a") AS a')
      ->addSelect('JSON_EXTRACT(json_test.json_object, "$.b") AS b')
      ->addSelect('JSON_EXTRACT(json_test.json_object, "Contact Country") AS country')
      ->addSelect('JSON_EXTRACT(json_test.json_array, "$[0]") AS first_element')
      ->addSelect('JSON_EXTRACT(json_test.json_array, "$[1]") AS second_element')
      ->addSelect('JSON_EXTRACT(json_test.json_array, "$[2]") AS third_element')
      ->addOrderBy('id')
      ->execute();

    $this->assertCount(2, $result);
    $this->assertSame('1', $result[0]['a']);
    $this->assertSame('one', $result[0]['b']);
    $this->assertSame('United Kingdon', $result[0]['country']);
    $this->assertSame('1', $result[0]['first_element']);
    $this->assertSame('2', $result[0]['second_element']);
    $this->assertSame('3', $result[0]['third_element']);

    $this->assertSame('2', $result[1]['a']);
    $this->assertSame('two', $result[1]['b']);
    $this->assertSame('United States', $result[1]['country']);
    $this->assertSame('4', $result[1]['first_element']);
    $this->assertSame('15', $result[1]['second_element']);
    $this->assertSame('9', $result[1]['third_element']);
  }

  public function testFileSizeFormat(): void {
    $cases = [
      [0, '0 B'],
      [1023, '1,023 B'],
      [1024, '1 KiB'],
      [1536, '1.5 KiB'],
      [1024 ** 2 - 1, '1 MiB'],
      [1023.6 * 1024, '1 MiB'],
      [1023.5, '1 KiB'],
      [1023.4 * 1024, '1,023 KiB'],
      [9.44 * 1024 ** 3, '9.4 GiB'],
      [9.96 * 1024 ** 3, '10 GiB'],
      [13000 * 1024 ** 2, '13 GiB'],
      [-300 * 1024 ** 2, '-300 MiB'],
      [2.5 * 1024 ** 4, '2.5 TiB'],
    ];
    foreach ($cases as [$bytes, $expected]) {
      $this->assertSame($expected, SqlFunctionFILESIZE::format($bytes), "$bytes bytes");
    }
  }

  public function testFileSizeSortsByNumber(): void {
    $cid = Contact::create(FALSE)->addValue('first_name', 'bill')->execute()->first()['id'];
    Contribution::save(FALSE)
      ->setDefaults(['contact_id' => $cid, 'financial_type_id:name' => 'Donation'])
      ->setRecords([
        ['total_amount' => 13000],
        ['total_amount' => 850],
        ['total_amount' => 9626, 'financial_type_id:name' => 'Member Dues'],
      ])
      ->execute();

    $result = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('FILESIZE(MiB, total_amount) AS size', 'FILESIZE(KiB, (total_amount - 850)) AS over')
      ->addOrderBy('size', 'DESC')
      ->execute();
    // As text, "850 MiB" would sort first.
    $this->assertSame(['13 GiB', '9.4 GiB', '850 MiB'], $result->column('size'));
    $this->assertSame(['12 MiB', '8.6 MiB', '0 B'], $result->column('over'));

    $result = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $cid)
      ->addSelect('financial_type_id', 'FILESIZE(MiB, SUM(total_amount)) AS size')
      ->addGroupBy('financial_type_id')
      ->addOrderBy('size', 'ASC')
      ->execute();
    $this->assertSame(['9.4 GiB', '14 GiB'], $result->column('size'));
  }

  /**
   * Ensures field data is formatted correctly within the IF() function.
   */
  public function testSqlFunctionIfDataType(): void {
    $cid = Contact::create(FALSE)
      ->addValue('first_name', 'hello')
      ->addValue('birth_date', '2020-05-05')
      ->addValue('is_opt_out', TRUE)
      ->addValue('preferred_communication_method:name', ['Phone', 'Email'])
      ->execute()->first()['id'];

    $result = Contact::get(FALSE)
      ->addWhere('id', '=', $cid)
      ->addSelect('IF(is_deleted, "Yes", "No") AS string_lit')
      ->addSelect('IF(is_deleted, "Yes", first_name) AS string_field')
      ->addSelect('IF(is_deleted, 10, 20) AS int_val')
      ->addSelect('IF(is_deleted, 0, id) AS int_field')
      ->addSelect('IF(is_deleted, 1.5, 2.5) AS float_val')
      ->addSelect('IF(is_deleted, created_date, birth_date) AS date_val')
      ->addSelect('IF(is_deleted, is_deleted, is_opt_out) AS bool_val')
      ->addSelect('IF(is_deleted, NULL, preferred_communication_method:name) AS array_val')
      ->execute()->first();

    $this->assertSame('No', $result['string_lit']);
    $this->assertSame('hello', $result['string_field']);
    $this->assertSame(20, $result['int_val']);
    $this->assertSame((int) $cid, $result['int_field']);
    $this->assertSame(2.5, $result['float_val']);
    $this->assertSame('2020-05-05 00:00:00', $result['date_val']);

    $this->assertSame(TRUE, $result['bool_val']);
    $this->assertSame(['Phone', 'Email'], $result['array_val']);
  }

  public function testFiscalYearFunction(): void {
    $lastName = uniqid(__FUNCTION__);
    $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'a', 'last_name' => $lastName, 'birth_date' => '2020-01-01'],
        ['first_name' => 'b', 'last_name' => $lastName, 'birth_date' => '2020-04-14'],
        ['first_name' => 'c', 'last_name' => $lastName, 'birth_date' => '2020-04-15'],
        ['first_name' => 'd', 'last_name' => $lastName, 'birth_date' => '2020-06-30'],
        ['first_name' => 'e', 'last_name' => $lastName, 'birth_date' => '2020-07-01'],
        ['first_name' => 'f', 'last_name' => $lastName, 'birth_date' => NULL],
      ],
    ]);

    // Default Jan 1 acts like YEAR()
    \Civi::settings()->revert('fiscalYearStart');
    $result = Contact::get(FALSE)
      ->addSelect('FISCAL_YEAR(birth_date) AS fy')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute()
      ->column('fy');
    $this->assertSame([2020, 2020, 2020, 2020, 2020, NULL], $result);

    // July 1 fiscal year start
    \Civi::settings()->set('fiscalYearStart', ['M' => 7, 'd' => 1]);
    $result = Contact::get(FALSE)
      ->addSelect('FISCAL_YEAR(birth_date) AS fy')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute()
      ->column('fy');
    $this->assertSame([2020, 2020, 2020, 2020, 2021, NULL], $result);

    // Mid-month April 15 fiscal year start
    \Civi::settings()->set('fiscalYearStart', ['M' => 4, 'd' => 15]);
    $result = Contact::get(FALSE)
      ->addSelect('FISCAL_YEAR(birth_date) AS fy')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute()
      ->column('fy');
    $this->assertSame([2020, 2020, 2021, 2021, 2021, NULL], $result);

    // WHERE with integer and with date string, plus GROUP BY
    $count = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('FISCAL_YEAR(birth_date)', '=', 2021)
      ->selectRowCount()
      ->execute()
      ->count();
    $this->assertSame(3, $count);

    $count = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('FISCAL_YEAR(birth_date)', '=', '2020-05-01')
      ->selectRowCount()
      ->execute()
      ->count();
    $this->assertSame(3, $count);

    $grouped = Contact::get(FALSE)
      ->addSelect('FISCAL_YEAR(birth_date) AS fy', 'COUNT(id) AS counted')
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('birth_date', 'IS NOT NULL')
      ->addGroupBy('FISCAL_YEAR(birth_date)')
      ->addOrderBy('fy')
      ->execute();
    $this->assertSame([
      ['fy' => 2020, 'counted' => 2],
      ['fy' => 2021, 'counted' => 3],
    ], (array) $grouped);
  }

}
