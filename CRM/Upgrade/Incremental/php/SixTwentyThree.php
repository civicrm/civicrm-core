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
    $this->addTask('Migrate version check Job to setting', 'migrateVersionCheckJobToSetting');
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

  public static function migrateVersionCheckJobToSetting(): bool {
    $alreadyMigrated = \CRM_Core_DAO::singleValueQuery('SELECT COUNT(id) FROM civicrm_setting WHERE name = "core_version_check"');
    if ($alreadyMigrated) {
      // if there is already an explicit value for the setting (true or false) then dont migrate again
      // (maintains idempotency)
      return TRUE;
    }
    \CRM_Core_DAO::executeQuery('INSERT INTO civicrm_setting (name, value, domain_id) SELECT "core_version_check", is_active, domain_id FROM civicrm_job WHERE api_entity LIKE "job" AND api_action LIKE "version_check"');
    \CRM_Core_DAO::executeQuery('DELETE FROM civicrm_job WHERE api_entity LIKE "job" AND api_action LIKE "version_check"');
    return TRUE;
  }

}
