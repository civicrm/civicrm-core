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

/**
 * This class generates form components for previewing custom data
 *
 */
class CRM_Price_Form_Preview extends CRM_Core_Form {

  use CRM_Price_Form_PriceSetCheckTrait;

  /**
   * The price set being previewed.
   *
   * @var int
   */
  protected $groupId;

  /**
   * The price field being previewed, if only one.
   *
   * @var int|null
   */
  protected $fieldId;

  /**
   * The group tree data.
   *
   * @var array
   */
  protected $_groupTree;

  /**
   * Pre processing work done here.
   *
   * gets session variables for group or field id
   *
   * @return void
   */
  public function preProcess() {
    // The set and field come from the url (or from a page embedding this form)
    $fieldId = CRM_Utils_Request::retrieve('fid', 'Positive', $this) ?: $this->get('fieldId');
    $groupId = $fieldId ? $this->getPriceSetIdForField($fieldId) : (CRM_Utils_Request::retrieve('sid', 'Positive', $this) ?: $this->get('groupId'));
    if (!$groupId) {
      CRM_Core_Error::statusBounce(ts('Price set not found.'), CRM_Utils_System::url('civicrm/admin/price', 'reset=1'));
    }
    $this->checkPriceSet($groupId, FALSE);
    $this->groupId = (int) $groupId;
    $this->fieldId = $fieldId ? (int) $fieldId : NULL;
    if ($fieldId || CRM_Utils_Request::retrieve('context', 'Alphanumeric', $this) === 'field') {
      $this->setReturnUrl(CRM_Utils_System::url('civicrm/admin/price/field', "reset=1&action=browse&sid={$groupId}", FALSE, "/?sid={$groupId}"));
    }
    else {
      $this->setReturnUrl(CRM_Utils_System::url('civicrm/admin/price', 'reset=1'));
    }

    if ($fieldId) {
      $groupTree = CRM_Price_BAO_PriceSet::getSetDetail($groupId);
      $this->_groupTree[$groupId]['fields'][$fieldId] = $groupTree[$groupId]['fields'][$fieldId];
      $this->assign('preview_type', 'field');
      $url = CRM_Utils_System::url('civicrm/admin/price/field', "reset=1&action=browse&sid={$groupId}", FALSE, "/?sid={$groupId}");
      $breadCrumb = [
        [
          'title' => ts('Price Set Fields'),
          'url' => $url,
        ],
      ];
    }
    else {
      // group preview
      $this->_groupTree = CRM_Price_BAO_PriceSet::getSetDetail($groupId);
      $this->assign('preview_type', 'group');
      $this->assign('setTitle', CRM_Price_BAO_PriceSet::getTitle($groupId));
      $url = CRM_Utils_System::url('civicrm/admin/price', 'reset=1');
      $breadCrumb = [
        [
          'title' => ts('Price Sets'),
          'url' => $url,
        ],
      ];
    }
    CRM_Utils_System::appendBreadCrumb($breadCrumb);
  }

  /**
   * Set the default form values.
   *
   * @return array
   *   the default array reference
   */
  public function setDefaultValues() {
    $defaults = [];
    $groupId = $this->groupId;
    if (!empty($this->_groupTree[$groupId]['fields'])) {
      foreach ($this->_groupTree[$groupId]['fields'] as $key => $val) {
        foreach ($val['options'] as $keys => $values) {
          if ($values['is_default']) {
            if ($val['html_type'] == 'CheckBox') {
              $defaults["price_{$key}"][$keys] = 1;
            }
            else {
              $defaults["price_{$key}"] = $keys;
            }
          }
        }
      }
    }
    return $defaults;
  }

  /**
   * Build the form object.
   *
   * @return void
   */
  public function buildQuickForm() {
    $this->assign('groupTree', $this->_groupTree);

    // add the form elements

    foreach ($this->_groupTree as $group) {
      if (is_array($group['fields']) && !empty($group['fields'])) {
        foreach ($group['fields'] as $field) {
          $fieldId = $field['id'];
          $elementName = 'price_' . $fieldId;
          if (!empty($field['options'])) {
            CRM_Price_BAO_PriceField::addQuickFormElement($this, $elementName, $fieldId, FALSE, $field['is_required']);
          }
        }
      }
    }

    $this->addButtons([
      [
        'type' => 'cancel',
        'name' => ts('Done with Preview'),
        'isDefault' => TRUE,
      ],
    ]);
  }

}
