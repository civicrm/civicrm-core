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
 * Upgrade logic for the 6.23.x series.
 *
 * Each minor version in the series is handled by either a `6.23.x.mysql.tpl` file,
 * or a function in this class named `upgrade_6_23_x`.
 * If only a .tpl file exists for a version, it will be run automatically.
 * If the function exists, it must explicitly add the 'runSql' task if there is a corresponding .mysql.tpl.
 *
 * This class may also implement `setPreUpgradeMessage()` and `setPostUpgradeMessage()` functions.
 */
class CRM_Upgrade_Incremental_php_SixTwentyThree extends CRM_Upgrade_Incremental_Base {

  /**
   * Upgrade step; adds tasks including 'runSql'.
   *
   * @param string $rev
   *   The version number matching this function name
   */
  public function upgrade_6_23_alpha1($rev): void {
    $this->addTask(ts('Upgrade DB to %1: SQL', [1 => $rev]), 'runSql', $rev);
    $this->addTask('Add Legal Name to the individual name fields in Display Preferences', 'addLegalNameEditOption');
    $this->addLogModifiedDateTimestampTasks();
  }

  /**
   * Number of civicrm_log ids converted per task.
   */
  const LOG_BATCH_SIZE = 100000;

  /**
   * Convert civicrm_log.modified_date from DATETIME (CMS local time) to TIMESTAMP.
   *
   * The local values are converted to UTC into a temporary TIMESTAMP column, in
   * batches, then that column replaces the old one. The offset for each value is
   * the one in force at that local time in the CMS timezone, so rows from both
   * halves of daylight saving convert correctly, without MySQL's time zone
   * tables. Filling a separate column keeps a retried batch from converting
   * twice.
   *
   * Rows that were written in UTC (e.g. when WordPress booted CiviCRM without
   * setting the timezone) cannot be told apart and stay offset by the same amount.
   */
  private function addLogModifiedDateTimestampTasks(): void {
    if (self::getLogModifiedDateType() !== 'datetime') {
      return;
    }
    $this->addTask('Change Log: add temporary UTC modified date', 'addLogModifiedDateUtcColumn');
    $range = CRM_Core_DAO::executeQuery('SELECT MIN(id) AS min_id, MAX(id) AS max_id FROM civicrm_log');
    $range->fetch();
    if ($range->max_id) {
      for ($start = (int) $range->min_id; $start <= (int) $range->max_id; $start += self::LOG_BATCH_SIZE) {
        $end = min($start + self::LOG_BATCH_SIZE - 1, (int) $range->max_id);
        $this->addTask("Change Log: convert modified dates to UTC (ids $start - $end)", 'convertLogModifiedDates', $start, $end);
      }
    }
    $this->addTask('Change Log: store modified date as a timestamp', 'swapLogModifiedDateColumn', (int) $range->max_id);
  }

  /**
   * @return string|null
   *   Lower-case DATA_TYPE of civicrm_log.modified_date.
   */
  private static function getLogModifiedDateType(): ?string {
    $type = CRM_Core_DAO::singleValueQuery("SELECT DATA_TYPE FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'civicrm_log' AND COLUMN_NAME = 'modified_date'");
    return $type ? strtolower($type) : NULL;
  }

  public static function addLogModifiedDateUtcColumn(CRM_Queue_TaskContext $ctx): bool {
    return self::addColumn($ctx, 'civicrm_log', 'modified_date_utc', 'timestamp NULL DEFAULT NULL');
  }

  /**
   * Fill modified_date_utc for one range of ids.
   */
  public static function convertLogModifiedDates(CRM_Queue_TaskContext $ctx, int $startId, int $endId): bool {
    if (self::getLogModifiedDateType() !== 'datetime') {
      return TRUE;
    }
    $range = CRM_Core_DAO::executeQuery('SELECT MIN(modified_date) AS min_date, MAX(modified_date) AS max_date
      FROM civicrm_log WHERE id BETWEEN %1 AND %2', [1 => [$startId, 'Integer'], 2 => [$endId, 'Integer']]);
    $range->fetch();
    if (!$range->min_date) {
      return TRUE;
    }
    $utc = self::localToUtcSql('modified_date', CRM_Core_Config::singleton()->userSystem->getTimeZoneString(), $range->min_date, $range->max_date);
    // TIMESTAMP holds 1970-01-01 00:00:01 to 2038-01-19 03:14:07 UTC. Anything
    // outside that is not a real modification time; store NULL rather than fail.
    $previousTz = CRM_Core_DAO::singleValueQuery('SELECT @@session.time_zone');
    CRM_Core_DAO::executeQuery("SET time_zone = '+00:00'");
    try {
      CRM_Core_DAO::executeQuery("UPDATE civicrm_log
        SET modified_date_utc = IF($utc BETWEEN '1970-01-01 00:00:01' AND '2038-01-19 03:14:07', $utc, NULL)
        WHERE id BETWEEN %1 AND %2", [1 => [$startId, 'Integer'], 2 => [$endId, 'Integer']]);
    }
    finally {
      CRM_Core_DAO::executeQuery('SET time_zone = %1', [1 => [$previousTz, 'String']]);
    }
    return TRUE;
  }

  /**
   * Build a SQL expression converting a local DATETIME column to UTC.
   *
   * @param string $column
   * @param string $timeZone
   *   CMS timezone, e.g. 'Australia/Sydney' or '+10:00'.
   * @param string $minDate
   *   Earliest local value to cover.
   * @param string $maxDate
   *   Latest local value to cover.
   *
   * @return string
   *   E.g. "CASE WHEN modified_date < '2026-04-05 03:00:00' THEN modified_date - INTERVAL 39600 SECOND ELSE modified_date - INTERVAL 36000 SECOND END".
   *   A local time in a "spring forward" gap is read with the old offset
   *   (02:30 becomes 03:30), and one in a repeated "fall back" hour as its
   *   first occurrence.
   */
  public static function localToUtcSql(string $column, string $timeZone, string $minDate, string $maxDate): string {
    try {
      $tz = new DateTimeZone($timeZone ?: 'UTC');
    }
    catch (Exception $e) {
      $tz = new DateTimeZone('UTC');
    }
    $utc = new DateTimeZone('UTC');
    // Widen by two days so the offsets at both ends are known whatever the timezone.
    $begin = (new DateTime($minDate, $utc))->modify('-2 days')->getTimestamp();
    $end = (new DateTime($maxDate, $utc))->modify('+2 days')->getTimestamp();
    $transitions = $tz->getTransitions($begin, $end) ?: [['ts' => $begin, 'offset' => $tz->getOffset(new DateTime('@' . $begin))]];
    $offset = (int) $transitions[0]['offset'];
    $sql = 'CASE';
    foreach (array_slice($transitions, 1) as $transition) {
      // Local time from which the new offset applies: the end of the gap when
      // clocks go forward, the end of the first occurrence when they go back.
      $boundary = gmdate('Y-m-d H:i:s', $transition['ts'] + max($offset, (int) $transition['offset']));
      $sql .= " WHEN $column < '$boundary' THEN $column - INTERVAL $offset SECOND";
      $offset = (int) $transition['offset'];
    }
    if ($sql === 'CASE') {
      return "$column - INTERVAL $offset SECOND";
    }
    return "$sql ELSE $column - INTERVAL $offset SECOND END";
  }

  /**
   * Replace the DATETIME modified_date with the converted TIMESTAMP column.
   */
  public static function swapLogModifiedDateColumn(CRM_Queue_TaskContext $ctx, int $convertedUpTo = 0): bool {
    if (self::getLogModifiedDateType() !== 'datetime') {
      return TRUE;
    }
    // Rows written while the upgrade ran.
    $maxId = (int) CRM_Core_DAO::singleValueQuery('SELECT MAX(id) FROM civicrm_log');
    if ($maxId > $convertedUpTo) {
      self::convertLogModifiedDates($ctx, $convertedUpTo + 1, $maxId);
    }
    $fieldSql = Civi::schemaHelper()->arrayToSql(Civi::entity('Log')->getField('modified_date'));
    CRM_Core_DAO::executeQuery("ALTER TABLE civicrm_log
      DROP COLUMN modified_date,
      CHANGE modified_date_utc modified_date $fieldSql AFTER modified_id", [], TRUE, NULL, FALSE, FALSE);
    return TRUE;
  }

  /**
   * Add Legal Name as an individual name field that can be switched on in Display Preferences.
   */
  public static function addLegalNameEditOption(): bool {
    \CRM_Core_BAO_OptionValue::ensureOptionValueExists([
      'option_group_id' => 'contact_edit_options',
      'name' => 'Legal Name',
      'label' => ts('Legal Name'),
      'value' => 18,
      'filter' => 2,
      'is_reserved' => 1,
    ]);
    return TRUE;
  }

}
