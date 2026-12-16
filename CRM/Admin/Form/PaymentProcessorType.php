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

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\PaymentProcessorType;

/**
 * This class generates form components for Payment Processor Type.
 */
class CRM_Admin_Form_PaymentProcessorType extends CRM_Admin_Form {
  public $_id = NULL;

  protected $_fields = NULL;

  /**
   * @var bool
   */
  public $submitOnce = TRUE;

  /**
   * @return string
   */
  public function getDefaultEntity() {
    return 'PaymentProcessorType';
  }

  public function preProcess() {
    parent::preProcess();

    $this->_fields = [
      [
        'name' => 'name',
        'label' => ts('Name'),
        'required' => TRUE,
      ],
      [
        'name' => 'title',
        'label' => ts('Title'),
        'required' => TRUE,
      ],
      [
        'name' => 'billing_mode',
        'type' => 'number',
        'label' => ts('Billing Mode'),
        'required' => TRUE,
        'rule' => 'positiveInteger',
        'msg' => ts('Enter a positive integer'),
      ],
      [
        'name' => 'description',
        'label' => ts('Description'),
      ],
      [
        'name' => 'user_name_label',
        'label' => ts('User Name Label'),
      ],
      [
        'name' => 'password_label',
        'label' => ts('Password Label'),
      ],
      [
        'name' => 'signature_label',
        'label' => ts('Signature Label'),
      ],
      [
        'name' => 'subject_label',
        'label' => ts('Subject Label'),
      ],
      [
        'name' => 'class_name',
        'label' => ts('PHP class name'),
        'required' => TRUE,
      ],
      [
        'name' => 'url_site_default',
        'label' => ts('Live Site URL'),
        'required' => TRUE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_api_default',
        'label' => ts('Live API URL'),
        'required' => FALSE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_recur_default',
        'label' => ts('Live Recurring Payments URL'),
        'required' => TRUE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_button_default',
        'label' => ts('Live Button URL'),
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_site_test_default',
        'label' => ts('Test Site URL'),
        'required' => TRUE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_api_test_default',
        'label' => ts('Test API URL'),
        'required' => FALSE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_recur_test_default',
        'label' => ts('Test Recurring Payments URL'),
        'required' => TRUE,
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'url_button_test_default',
        'label' => ts('Test Button URL'),
        'rule' => 'url',
        'msg' => ts('Enter a valid URL'),
      ],
      [
        'name' => 'is_active',
        'label' => ts('Is this Payment Processor Type active?'),
        'type' => 'advcheckbox',
      ],
      [
        'name' => 'is_default',
        'label' => ts('Is this Payment Processor Type the default?'),
        'type' => 'advcheckbox',
      ],
      [
        'name' => 'is_recur',
        'label' => ts('Does this Payment Processor Type support recurring donations?'),
        'type' => 'advcheckbox',
      ],
    ];
  }

  /**
   * Build the form object.
   *
   * @param bool $check
   */
  public function buildQuickForm($check = FALSE) {
    parent::buildQuickForm();

    if ($this->_action & CRM_Core_Action::DELETE) {
      return;
    }

    $attributes = CRM_Core_DAO::getAttribute('CRM_Financial_DAO_PaymentProcessorType');

    foreach ($this->_fields as $field) {
      $required = $field['required'] ?? FALSE;
      $type = $field['type'] ?? 'text';
      $this->add($type, $field['name'],
        $field['label'], $type !== 'advcheckbox' ? $attributes['name'] : NULL, $required
      );
      if (!empty($field['rule'])) {
        $this->addRule($field['name'], $field['msg'], $field['rule']);
      }
    }
  }

  /**
   * @return array
   */
  public function setDefaultValues() {
    $defaults = [];

    if (!$this->_id) {
      $defaults['is_active'] = $defaults['is_default'] = 1;
      $defaults['user_name_label'] = ts('User Name');
      $defaults['password_label'] = ts('Password');
      $defaults['signature_label'] = ts('Signature');
      $defaults['subject_label'] = ts('Subject');
      return $defaults;
    }

    $dao = new CRM_Financial_DAO_PaymentProcessorType();
    $dao->id = $this->_id;

    if (!$dao->find(TRUE)) {
      return $defaults;
    }

    CRM_Core_DAO::storeValues($dao, $defaults);

    return $defaults;
  }

  /**
   * Process the form submission.
   *
   * Writes go through APIv4 so the form enforces the same permissions as the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function postProcess() {
    if ($this->_action & CRM_Core_Action::DELETE) {
      try {
        PaymentProcessorType::delete()
          ->addWhere('id', '=', $this->_id)
          ->execute();
        CRM_Core_Session::setStatus(ts('Selected Payment Processor type has been deleted.'), '', 'success');
      }
      catch (UnauthorizedException $e) {
        throw $e;
      }
      catch (CRM_Core_Exception $e) {
        CRM_Core_Session::setStatus($e->getMessage(), ts('Deletion Error'), 'error');
      }
      return;
    }

    $values = $this->controller->exportValues($this->_name);

    $record = $this->_id ? ['id' => $this->_id] : [];
    foreach ($this->_fields as $field) {
      $value = trim($values[$field['name']] ?? '');
      $record[$field['name']] = $value === '' ? NULL : $value;
    }

    PaymentProcessorType::save()
      ->addRecord($record)
      ->execute();
  }

}
