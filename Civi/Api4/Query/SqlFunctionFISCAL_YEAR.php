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

namespace Civi\Api4\Query;

/**
 * Sql function
 */
class SqlFunctionFISCAL_YEAR extends SqlFunction {

  protected static $category = self::CATEGORY_PARTIAL_DATE;

  protected static $dataType = 'Integer';

  protected static function params(): array {
    return [
      [
        'max_expr' => 1,
        'optional' => FALSE,
      ],
    ];
  }

  /**
   * @return string
   */
  public static function getTitle(): string {
    return ts('Fiscal Year');
  }

  /**
   * @return string
   */
  public static function getDescription(): string {
    return ts('The fiscal year for a date (based on when the fiscal year ends).');
  }

  /**
   * @inheritDoc
   */
  public static function renderExpression(string $output): string {
    $fiscalYearStart = \Civi::settings()->get('fiscalYearStart');
    $monthOffset = ((int) ($fiscalYearStart['M'] ?? 1)) - 1;
    $dayOffset = ((int) ($fiscalYearStart['d'] ?? 1)) - 1;
    if ($monthOffset > 0) {
      $output = "DATE_SUB($output, INTERVAL $monthOffset MONTH)";
    }
    if ($dayOffset > 0) {
      $output = "DATE_SUB($output, INTERVAL $dayOffset DAY)";
    }
    return ($monthOffset > 0 || $dayOffset > 0) ? "YEAR($output) + 1" : "YEAR($output)";
  }

}
