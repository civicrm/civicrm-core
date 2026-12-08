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
    $this->addTask('Split the Tax and Invoicing setting into separate Tax and Invoicing settings', 'splitTaxAndInvoicingSetting');
  }

  /**
   * Copy the old combined 'invoicing' setting into 'tax_enabled' and
   * 'invoicing_enabled', for each domain, so sites keep both on or both off,
   * then remove it: it is now computed from them.
   *
   * Plain SQL, so the settings' change callbacks do not run mid-upgrade.
   */
  public static function splitTaxAndInvoicingSetting(): bool {
    foreach (['tax_enabled', 'invoicing_enabled'] as $name) {
      CRM_Core_DAO::executeQuery("
        INSERT INTO civicrm_setting (name, value, domain_id, contact_id, is_domain, component_id, created_date, created_id)
        SELECT %1, old.value, old.domain_id, old.contact_id, old.is_domain, old.component_id, NOW(), old.created_id
        FROM civicrm_setting old
        LEFT JOIN civicrm_setting existing ON existing.name = %1 AND existing.domain_id <=> old.domain_id AND existing.contact_id <=> old.contact_id
        WHERE old.name = 'invoicing' AND existing.id IS NULL
      ", [1 => [$name, 'String']]);
    }
    // 'invoicing' is now computed from the new settings, not stored.
    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_setting WHERE name = 'invoicing'");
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
