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
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_SMS_Page_Callback {

  public function run() {
    $providerID = CRM_Utils_Request::retrieveValue('provider_id', 'Positive');
    $mailingID = CRM_Utils_Request::retrieveValue('mailing_id', 'Positive');
    $providerName = CRM_Utils_Request::retrieveValue('provider', 'String');
    if (!is_string($providerName)) {
      $providerName = NULL;
    }

    if (!$providerID && $mailingID) {
      $providerID = CRM_Core_DAO::getFieldValue('CRM_Mailing_DAO_Mailing', $mailingID, 'sms_provider_id', 'id');
    }

    if ($providerID) {
      $filter = ['id' => $providerID];
    }
    elseif ($providerName) {
      $filter = ['name' => $providerName];
    }
    else {
      throw new CRM_Core_Exception('Provider not known or not provided.');
    }

    // Require an active configured SMS provider before dispatching callbacks.
    $activeProviders = CRM_SMS_BAO_SmsProvider::getProviders(NULL, $filter, TRUE);
    if (empty($activeProviders)) {
      throw new CRM_Core_Exception('No active SMS provider found.');
    }

    $providerParams = [];
    if ($providerID) {
      $providerParams['provider_id'] = (int) $providerID;
    }
    if ($mailingID) {
      $providerParams['mailing_id'] = (int) $mailingID;
    }
    if ($providerName) {
      $providerParams['provider'] = $providerName;
    }

    $provider = CRM_SMS_Provider::singleton($providerParams);

    if (array_key_exists('status', $_REQUEST)) {
      $provider->callback();
    }
    else {
      $provider->inbound();
    }
  }

}
