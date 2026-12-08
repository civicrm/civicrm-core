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
    $this->addTask(ts('Install PaymentprocessorWebhook entity'), 'installPaymentprocessorWebhookEntity', '6.23.alpha1.PaymentprocessorWebhook.entityType.php');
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
   * Install the PaymentprocessorWebhook table, unless the mjwshared extension already created it.
   *
   * Uses Civi::schemaHelper() because the upgrader's own createEntityTable() applies i18n rewriting,
   * which points the foreign key at a locale view on multilingual sites, and MySQL rejects that.
   *
   * @param \CRM_Queue_TaskContext $ctx
   * @param string $fileName
   * @return bool
   */
  public static function installPaymentprocessorWebhookEntity($ctx, string $fileName): bool {
    if (CRM_Core_DAO::checkTableExists('civicrm_paymentprocessor_webhook')) {
      return TRUE;
    }
    return \Civi::schemaHelper()->createEntityTable('CRM/Upgrade/Incremental/schema/' . $fileName);
  }

}
