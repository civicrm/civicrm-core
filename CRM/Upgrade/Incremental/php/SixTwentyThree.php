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
    $this->addTask(ts('Point the mjwshared webhook job at PaymentprocessorWebhook.process'), 'repointMjwsharedWebhookJob');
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

  /**
   * Point mjwshared's "Process PaymentProcessor Webhooks" job at core's PaymentprocessorWebhook.process.
   *
   * The managed-entity reconciler won't do this for a job an admin has edited ('update' => 'unmodified'),
   * and the old action goes when mjwshared is uninstalled. Keeps the admin's parameters; SQL rather
   * than the API so the job isn't flagged as locally modified.
   *
   * @param \CRM_Queue_TaskContext $ctx
   * @return bool
   */
  public static function repointMjwsharedWebhookJob($ctx): bool {
    // mjwshared < 1.6 called an APIv3 action with snake_case parameters.
    $v3Params = [
      'delete_old' => 'deleteOld',
      'event_id' => 'eventId',
      'time_limit' => 'timeLimit',
      'queue_limit' => 'queueLimit',
      'id' => 'id',
    ];
    $jobs = CRM_Core_DAO::executeQuery("SELECT id, api_action, parameters FROM civicrm_job
      WHERE api_entity = 'Job' AND api_action IN ('processPaymentprocessorWebhooks', 'process_paymentprocessor_webhooks')");
    while ($jobs->fetch()) {
      $parameters = $jobs->parameters;
      if ($jobs->api_action === 'process_paymentprocessor_webhooks') {
        $lines = ['version=4', 'checkPermissions=0'];
        foreach (preg_split('/\R/', (string) $parameters, -1, PREG_SPLIT_NO_EMPTY) as $line) {
          [$key, $value] = array_map('trim', explode('=', $line, 2)) + [1 => ''];
          if (isset($v3Params[$key]) && $value !== '') {
            $lines[] = $v3Params[$key] . '=' . $value;
          }
        }
        $parameters = implode("\n", $lines);
      }
      CRM_Core_DAO::executeQuery("UPDATE civicrm_job SET api_entity = 'PaymentprocessorWebhook', api_action = 'process', parameters = %1 WHERE id = %2", [
        1 => [$parameters, 'String'],
        2 => [$jobs->id, 'Positive'],
      ]);
    }
    return TRUE;
  }

}
