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
    // The SMS Providers screen moved to the new civi_sms extension; enable it so existing sites keep it.
    $this->addExtensionTask('Enable CiviSMS extension', ['civi_sms']);
    $this->addTask('Keep "member_use_civicrm_membership_payment_table" enabled on existing sites', 'keepMembershipPaymentTableEnabled');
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

  /**
   * Keep the membership payment table in use on sites upgrading to 6.23.
   *
   * The setting now defaults to disabled, but extensions may still read the table, so only new installs start without it. Domains that set it explicitly are left alone.
   *
   * @return bool
   */
  public static function keepMembershipPaymentTableEnabled(): bool {
    $domainIDs = CRM_Core_DAO::executeQuery('SELECT id FROM civicrm_domain')->fetchMap('id', 'id');
    foreach ($domainIDs as $domainID) {
      $settings = Civi::settings((int) $domainID);
      if (!$settings->hasExplicit('member_use_civicrm_membership_payment_table')) {
        $settings->set('member_use_civicrm_membership_payment_table', TRUE);
      }
    }
    return TRUE;
  }

}
