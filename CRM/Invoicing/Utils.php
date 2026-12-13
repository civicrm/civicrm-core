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
class CRM_Invoicing_Utils {

  /**
   * Function to call when invoicing is toggled on or off.
   *
   * We add or remove invoicing from the user dashboard here. Turning invoicing
   * off also stops invoices being emailed automatically, as the settings form
   * does.
   *
   * @param bool $oldValue
   * @param bool $newValue
   * @param array $metadata
   *
   * @throws \CRM_Core_Exception
   */
  public static function onToggle($oldValue, $newValue, $metadata) {
    if ($oldValue == $newValue) {
      return;
    }
    $existingUserViewOptions = CRM_Utils_Array::explodePadded(Civi::settings()->get('user_dashboard_options')) ?? [];
    $invoiceKey = CRM_Core_OptionGroup::getRowValues('user_dashboard_options', 'Invoices / Credit Notes')['value'];
    $existingIndex = array_search($invoiceKey, $existingUserViewOptions);

    if ($newValue && $existingIndex === FALSE) {
      $existingUserViewOptions[] = $invoiceKey;
    }
    elseif (!$newValue && $existingIndex !== FALSE) {
      unset($existingUserViewOptions[$existingIndex]);
    }
    Civi::settings()->set('user_dashboard_options', CRM_Utils_Array::implodePadded(array_values($existingUserViewOptions)));
    if (!$newValue) {
      Civi::settings()->set('invoice_is_email_pdf', FALSE);
    }
  }

  /**
   * Function to call to determine if invoicing is enabled.
   *
   * Use Civi::settings()->get('invoicing_enabled') instead.
   *
   * @deprecated in 5.68 will be removed around 6.28.
   */
  public static function isInvoicingEnabled() {
    CRM_Core_Error::deprecatedFunctionWarning("Civi::settings()->get('invoicing_enabled')");
    return Civi::settings()->get('invoicing_enabled');
  }

  /**
   * Function to get the tax term.
   *
   * Use Civi::settings()->get('tax_term') instead.
   *
   * @deprecated in 5.68 will be removed around 6.28.
   */
  public static function getTaxTerm() {
    CRM_Core_Error::deprecatedFunctionWarning("Civi::settings()->get('tax_term')");
    return Civi::settings()->get('tax_term');
  }

}
