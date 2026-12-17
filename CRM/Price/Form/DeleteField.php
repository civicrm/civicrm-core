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
 * This class is to build the form for Deleting Group
 */
class CRM_Price_Form_DeleteField extends CRM_Core_Form {

  use CRM_Price_Form_PriceSetCheckTrait;

  /**
   * The field id.
   *
   * @var int
   */
  protected $_fid;

  /**
   * The label of the field being deleted.
   *
   * (Not $_title, which CRM_Core_Form::setTitle() uses for the page title.)
   *
   * @var string
   */
  protected $fieldLabel;

  /**
   * What uses the field's price set, if anything (its fields can't be deleted then).
   *
   * @var array
   */
  protected $usedBy = [];

  /**
   * Set up variables to build the form.
   *
   * @return void
   * @access protected
   */
  public function preProcess() {
    $this->_fid = (int) CRM_Utils_Request::retrieve('fid', 'Positive', $this);
    $setId = $this->getPriceSetIdForField($this->_fid);
    $this->checkPriceSet($setId, TRUE);
    $this->setReturnUrl(CRM_Utils_System::url('civicrm/admin/price/field', "reset=1&action=browse&sid=$setId", FALSE, "/?sid=$setId"));
    $this->usedBy = $this->assignPriceSetUsedBy($setId);

    $this->fieldLabel = CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceField',
      $this->_fid,
      'label', 'id'
    );

    $this->assign('title', $this->fieldLabel);

    $this->setTitle(ts('Confirm Price Field Delete'));
  }

  /**
   * Build the form object.
   *
   * @return void
   */
  public function buildQuickForm() {
    if ($this->usedBy) {
      $this->addButtons([
        [
          'type' => 'cancel',
          'name' => ts('Done'),
          'isDefault' => TRUE,
        ],
      ]);
      return;
    }
    $this->addButtons([
      [
        'type' => 'next',
        'name' => ts('Delete Price Field'),
        'isDefault' => TRUE,
      ],
      [
        'type' => 'cancel',
        'name' => ts('Cancel'),
      ],
    ]);
  }

  /**
   * Process the form when submitted.
   *
   * @return void
   */
  public function postProcess() {
    if ($this->usedBy) {
      return;
    }
    if (CRM_Price_BAO_PriceField::deleteField($this->_fid)) {
      CRM_Core_Session::setStatus(ts("The Price Field '%1' has been deleted.", [1 => $this->fieldLabel]), '', 'success');
    }
  }

}
