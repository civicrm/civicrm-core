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
 * Checks shared by the price set, price field and price option forms.
 */
trait CRM_Price_Form_PriceSetCheckTrait {

  /**
   * Check the price set exists, belongs to this domain and, when changing it, that it isn't reserved.
   *
   * @param int $setId
   * @param bool $isChange
   *   TRUE when the form changes the set, its fields or its options.
   */
  protected function checkPriceSet(int $setId, bool $isChange): void {
    if (!$setId || !CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceSet', $setId, 'id')) {
      CRM_Core_Error::statusBounce(ts('Price set not found.'), CRM_Utils_System::url('civicrm/admin/price', 'reset=1'));
    }
    CRM_Price_BAO_PriceSet::checkPermission($setId);
    if ($isChange && CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceSet', $setId, 'is_reserved')) {
      CRM_Core_Error::statusBounce(ts('Reserved price sets cannot be changed.'), CRM_Utils_System::url('civicrm/admin/price', 'reset=1'));
    }
  }

  /**
   * Get the id of the price set a price field belongs to.
   *
   * @param int $fieldId
   *
   * @return int
   */
  protected function getPriceSetIdForField(int $fieldId): int {
    $setId = $fieldId ? (int) CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceField', $fieldId, 'price_set_id') : 0;
    if (!$setId) {
      CRM_Core_Error::statusBounce(ts('Price field not found.'), CRM_Utils_System::url('civicrm/admin/price', 'reset=1'));
    }
    return $setId;
  }

  /**
   * Assign what uses the price set, for the "in use" listing (CRM/Price/Page/table.tpl).
   *
   * @param int $setId
   *
   * @return array
   *   Tables using the price set, keyed by table name; empty if it isn't used.
   */
  protected function assignPriceSetUsedBy(int $setId): array {
    $usedBy = CRM_Price_BAO_PriceSet::getUsedBy($setId);
    $contexts = [];
    foreach (['Event' => 'civicrm_event', 'Contribution' => 'civicrm_contribution_page', 'EventTemplate' => 'civicrm_event_template'] as $name => $table) {
      if (array_key_exists($table, $usedBy)) {
        $contexts[] = $name;
      }
    }
    $this->assign('usedBy', $usedBy);
    $this->assign('contexts', $contexts);
    return $usedBy;
  }

  /**
   * Return to this url after the form, unless a page embedding the form has set one.
   *
   * @param string $url
   */
  protected function setReturnUrl(string $url): void {
    if (!$this->controller->getEmbedded()) {
      CRM_Core_Session::singleton()->pushUserContext($url);
    }
  }

}
