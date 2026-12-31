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

  public function setPreUpgradeMessage(&$preUpgradeMessage, $rev, $currentVer = NULL) {
    if ($rev === '6.23.alpha1') {
      $preUpgradeMessage .= '<p>' . ts("Only the 'access all custom data' permission now bypasses custom field group ACLs. Roles with 'administer CiviCRM' or 'administer CiviCRM data' (or, on multisite, 'administer Multiple Organizations') but not 'access all custom data' will only see the custom field groups their ACLs grant, and will no longer be able to manage custom fields. Grant 'access all custom data' to any administrative role that should keep access to all custom data.") . '</p>';
    }
  }

  /**
   * Upgrade step; adds tasks including 'runSql'.
   *
   * @param string $rev
   *   The version number matching this function name
   */
  public function upgrade_6_23_alpha1($rev): void {
    $this->addTask(ts('Upgrade DB to %1: SQL', [1 => $rev]), 'runSql', $rev);
    $this->addTask('Delete old navigation setting values', 'deleteNavigationSettingValues');
    $this->addTask('Add Legal Name to the individual name fields in Display Preferences', 'addLegalNameEditOption');
    $this->addTask('Make OptionValue.is_default required', 'alterSchemaField', 'OptionValue', 'is_default', [
      'title' => ts('Option is Default?'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this the default option for the group?'),
      'add' => '1.5',
      'default' => FALSE,
      'input_attrs' => [
        'label' => ts('Default'),
      ],
    ]);
    $this->addTask('Make OptionValue.is_optgroup required', 'alterSchemaField', 'OptionValue', 'is_optgroup', [
      'title' => ts('Option is Header?'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this row simply a display header? Expected usage is to render these as OPTGROUP tags within a SELECT field list of options?'),
      'add' => '1.5',
      'default' => FALSE,
    ]);
    $this->addTask('Make OptionValue.is_reserved required', 'alterSchemaField', 'OptionValue', 'is_reserved', [
      'title' => ts('Option Is Reserved?'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this a predefined system object?'),
      'add' => '1.5',
      'default' => FALSE,
    ]);
    $this->addTask('Make OptionValue.is_active required', 'alterSchemaField', 'OptionValue', 'is_active', [
      'title' => ts('Option Is Active'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this option active?'),
      'add' => '1.5',
      'default' => TRUE,
      'input_attrs' => [
        'label' => ts('Enabled'),
      ],
    ]);
    $this->addTask('Make ContributionPage.is_partial_payment required', 'alterSchemaField', 'ContributionPage', 'is_partial_payment', [
      'title' => ts('Allow Partial Payment'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('is partial payment enabled for this online contribution page'),
      'add' => '4.3',
      'default' => FALSE,
    ]);
    $this->addTask('Make CustomField.is_active required', 'alterSchemaField', 'CustomField', 'is_active', [
      'title' => ts('Enabled'),
      'sql_type' => 'boolean',
      'input_type' => 'Toggle',
      'required' => TRUE,
      'description' => ts('Is this property active?'),
      'add' => '1.1',
      'default' => TRUE,
      'input_attrs' => [
        'label' => ts('Enabled'),
      ],
    ]);
    $this->addTask('Make Extension.is_active required', 'alterSchemaField', 'Extension', 'is_active', [
      'title' => ts('Extension is Active?'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this extension active?'),
      'add' => '4.2',
      'default' => TRUE,
      'input_attrs' => [
        'label' => ts('Enabled'),
      ],
    ]);
    $this->addTask('Make MembershipType.is_active required', 'alterSchemaField', 'MembershipType', 'is_active', [
      'title' => ts('Is Active'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'description' => ts('Is this membership_type enabled'),
      'add' => '1.5',
      'default' => TRUE,
      'input_attrs' => [
        'label' => ts('Enabled'),
      ],
    ]);
    $this->addTask('Default FinancialTrxn.trxn_date to the current time', 'alterSchemaField', 'FinancialTrxn', 'trxn_date', [
      'title' => ts('Financial Transaction Date'),
      'sql_type' => 'datetime',
      'input_type' => 'Select Date',
      'description' => ts('date transaction occurred'),
      'add' => '1.3',
      'default' => 'CURRENT_TIMESTAMP',
      'input_attrs' => [
        'format_type' => 'activityDateTime',
      ],
    ]);
    // The SMS Providers screen moved to the new civi_sms extension; enable it so existing sites keep it.
    $this->addExtensionTask('Enable CiviSMS extension', ['civi_sms']);
    $this->addTask('Keep "member_use_civicrm_membership_payment_table" enabled on existing sites', 'keepMembershipPaymentTableEnabled');
    $this->addTask('Make "search_mysql_fts" a global setting', 'consolidateFullTextSearchSetting');
    $this->addTask('Replace Smarty variables with contribution_recur tokens in the recurring notification template', 'replaceRecurringNotifyVariables');
    $this->addTask('Replace credit card Smarty variables with financial_trxn tokens in the event online receipt', 'replaceEventReceiptCardVariables');
  }

  public static function deleteNavigationSettingValues(): bool {
    \CRM_Core_DAO::executeQuery("DELETE FROM civicrm_setting WHERE name = 'navigation' AND contact_id IS NOT NULL;");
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

  /**
   * Replace the per-domain values of "search_mysql_fts" with one global value, and sync the indices with it.
   *
   * If any domain has turned it off then it is turned off everywhere, because the indices were dropped at that point.
   *
   * @internal
   * @return bool
   */
  public static function consolidateFullTextSearchSetting(): bool {
    $values = CRM_Core_DAO::executeQuery("SELECT id, value FROM civicrm_setting WHERE name = 'search_mysql_fts' AND value IS NOT NULL")
      ->fetchMap('id', 'value');
    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_setting WHERE name = 'search_mysql_fts'");

    if ($values) {
      $isActive = !in_array(FALSE, array_map(fn($value) => (bool) CRM_Utils_String::unserialize($value), $values), TRUE);
      CRM_Core_DAO::executeQuery("INSERT INTO civicrm_setting (name, value, domain_id, is_domain) VALUES ('search_mysql_fts', %1, NULL, 0)", [
        1 => [serialize($isActive), 'String'],
      ]);
    }

    \Civi\Core\Container::getBootService('settings_manager')->flush();
    \Civi\Schema\FullTextSearch::createOrDrop();
    return TRUE;
  }

  /**
   * Replace the recurring notification's Smarty variables with contribution_recur tokens.
   *
   * @internal
   * @return bool
   */
  public static function replaceRecurringNotifyVariables(): bool {
    $messageTemplates = new CRM_Upgrade_Incremental_MessageTemplates('6.23.alpha1');
    $swaps = [
      'ts 1=$recur_frequency_interval 2=$recur_frequency_unit 3=$recur_installments' => "ts 1=\\'{contribution_recur.frequency_interval}\\' 2=\\'{contribution_recur.frequency_unit:label}\\' 3=\\'{contribution_recur.installments}\\'",
      'ts 1=$recur_frequency_interval 2=$recur_frequency_unit' => "ts 1=\\'{contribution_recur.frequency_interval}\\' 2=\\'{contribution_recur.frequency_unit:label}\\'",
      'if $recur_installments ' => 'if {contribution_recur.installments|boolean}',
      '$recur_start_date|crmDate' => 'contribution_recur.start_date',
      '$recur_end_date|crmDate' => 'contribution_recur.end_date',
      '$recur_amount|crmMoney' => 'contribution_recur.amount',
      '$displayName' => 'contact.display_name',
    ];
    $variableTokens = [
      '$cancelSubscriptionUrl' => '{contribution_recur.cancel_url}',
      '$updateSubscriptionBillingUrl' => '{contribution_recur.update_billing_url}',
      '$updateSubscriptionUrl' => '{contribution_recur.update_url}',
      '$recur_installments' => '{contribution_recur.installments}',
      '$recur_frequency_interval' => '{contribution_recur.frequency_interval}',
      '$recur_frequency_unit' => '{contribution_recur.frequency_unit:label}',
      '$recur_start_date' => '{contribution_recur.start_date}',
      '$recur_end_date' => '{contribution_recur.end_date}',
      '$recur_amount' => '{contribution_recur.amount}',
    ];
    foreach ($variableTokens as $variable => $token) {
      $swaps['if ' . $variable] = 'if ' . substr($token, 0, -1) . '|boolean}';
      $swaps['ts 1=' . $variable] = "ts 1=\\'" . $token . "\\'";
      $swaps[$variable] = trim($token, '{}');
    }
    foreach ($swaps as $old => $new) {
      $messageTemplates->replaceTokenInTemplate('contribution_recurring_notify', $old, $new);
    }
    return TRUE;
  }

  /**
   * Replace the event online receipt's credit card Smarty variables with financial_trxn tokens.
   *
   * The expiry date is not saved on the payment, so it is removed. Conditions
   * on either of the other variables, as in previously shipped and
   * customised templates, become conditions on the payment's card digits.
   *
   * @internal
   * @return bool
   */
  public static function replaceEventReceiptCardVariables(): bool {
    $messageTemplates = new CRM_Upgrade_Incremental_MessageTemplates('6.23.alpha1');
    $workflow = 'event_online_receipt';
    $expiryDate = "{ts}Expires{/ts}: {\$credit_card_exp_date|truncate:7:\\'\\'|crmDate}";
    $messageTemplates->replaceStringInTemplate($workflow, "<br/>\n" . str_repeat(' ', 20) . $expiryDate, '');
    $messageTemplates->replaceStringInTemplate($workflow, $expiryDate, '');
    foreach (['$credit_card_type', '$credit_card_number'] as $variable) {
      foreach (['{if !empty(' . $variable . ')}', '{if ' . $variable . '}'] as $condition) {
        $messageTemplates->replaceTokenInTemplate($workflow, $condition, '{if {financial_trxn.pan_truncation|boolean}}');
      }
    }
    $messageTemplates->replaceStringInTemplate($workflow, '{$credit_card_number}', '************{financial_trxn.pan_truncation}');
    $messageTemplates->replaceTokenInTemplate($workflow, '$credit_card_type', 'financial_trxn.card_type_id:label');
    return TRUE;
  }

}
