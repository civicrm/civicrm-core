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
 * Tests for 6.23 upgrade logic.
 *
 * @group headless
 */
class CRM_Upgrade_Incremental_php_SixTwentyThreeTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  public static function localToUtcCases(): array {
    return [
      'summer (DST)' => ['Australia/Sydney', '2026-01-15 10:00:00', '2026-01-14 23:00:00'],
      'winter' => ['Australia/Sydney', '2026-07-15 10:00:00', '2026-07-15 00:00:00'],
      'last second before spring-forward' => ['Australia/Sydney', '2026-10-04 01:59:59', '2026-10-03 15:59:59'],
      'in the spring-forward gap' => ['Australia/Sydney', '2026-10-04 02:30:00', '2026-10-03 16:30:00'],
      'first second after the gap' => ['Australia/Sydney', '2026-10-04 03:00:00', '2026-10-03 16:00:00'],
      'repeated fall-back hour: first occurrence' => ['Australia/Sydney', '2026-04-05 02:30:00', '2026-04-04 15:30:00'],
      'after the fall-back hour' => ['Australia/Sydney', '2026-04-05 03:00:00', '2026-04-04 17:00:00'],
      'northern summer' => ['America/New_York', '2026-07-04 12:00:00', '2026-07-04 16:00:00'],
      'northern repeated hour' => ['America/New_York', '2026-11-01 01:30:00', '2026-11-01 05:30:00'],
      'no DST' => ['Asia/Kolkata', '2026-07-04 12:00:00', '2026-07-04 06:30:00'],
      'manual offset' => ['Etc/GMT-10', '2026-07-04 12:00:00', '2026-07-04 02:00:00'],
      'UTC' => ['UTC', '2026-07-04 12:00:00', '2026-07-04 12:00:00'],
    ];
  }

  /**
   * @dataProvider localToUtcCases
   */
  public function testLocalToUtcSql(string $timeZone, string $local, string $expected): void {
    // Cover several years, so the expression has many transitions to pick from.
    $sql = CRM_Upgrade_Incremental_php_SixTwentyThree::localToUtcSql('d', $timeZone, '2019-01-01 00:00:00', '2027-12-31 00:00:00');
    $this->assertSame($expected, CRM_Core_DAO::singleValueQuery("SELECT $sql FROM (SELECT CAST(%1 AS DATETIME) AS d) t", [1 => [$local, 'String']]));
  }

  /**
   * The Change Log row gets the current time from the column default,
   * whatever PHP's default timezone is.
   */
  public function testLogModifiedDateIsCurrentTime(): void {
    $this->assertSame('timestamp', strtolower(CRM_Core_DAO::singleValueQuery("SELECT DATA_TYPE FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'civicrm_log' AND COLUMN_NAME = 'modified_date'")));
    $previous = date_default_timezone_get();
    date_default_timezone_set('Pacific/Kiritimati');
    try {
      $contactID = $this->individualCreate();
      CRM_Core_BAO_Log::$_processed = NULL;
      CRM_Core_BAO_Log::register($contactID, 'civicrm_contact', $contactID, $contactID);
    }
    finally {
      date_default_timezone_set($previous);
    }
    $stored = (int) CRM_Core_DAO::singleValueQuery('SELECT UNIX_TIMESTAMP(modified_date) FROM civicrm_log WHERE entity_id = %1 ORDER BY id DESC LIMIT 1', [1 => [$contactID, 'Integer']]);
    $this->assertEqualsWithDelta(time(), $stored, 60);
  }

  /**
   * Until the database is upgraded, modified_date is a DATETIME without a
   * default, so the writers must still give it the current CMS time.
   */
  public function testModifiedDateToWriteBeforeUpgrade(): void {
    $this->assertNull(CRM_Core_BAO_Log::getModifiedDateToWrite());
    $previousTz = date_default_timezone_get();
    $previousVersion = CRM_Core_BAO_Domain::version();
    date_default_timezone_set('Pacific/Kiritimati');
    Civi::$statics['CRM_Core_BAO_Domain']['version'] = '6.22.0';
    try {
      $value = CRM_Core_BAO_Log::getModifiedDateToWrite();
      $expected = (new DateTime('now', new DateTimeZone('Pacific/Kiritimati')))->getTimestamp();
      $this->assertEqualsWithDelta($expected, DateTime::createFromFormat('YmdHis', $value, new DateTimeZone('Pacific/Kiritimati'))->getTimestamp(), 60);
    }
    finally {
      Civi::$statics['CRM_Core_BAO_Domain']['version'] = $previousVersion;
      date_default_timezone_set($previousTz);
    }
  }

}
