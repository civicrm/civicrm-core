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
    $this->addTask('Add column "LineItem.tax_details"', 'alterSchemaField', 'LineItem', 'tax_details', [
      'title' => ts('Tax Details'),
      'sql_type' => 'text',
      'input_type' => 'TextArea',
      'description' => ts('Breakdown of the tax amount by tax component (rate, amount...), when it differs from the rate of the financial type.'),
      'add' => '6.23',
      'serialize' => CRM_Core_DAO::SERIALIZE_JSON,
    ]);
  }

}
