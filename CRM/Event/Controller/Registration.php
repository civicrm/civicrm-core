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
 * Class CRM_Event_Controller_Registration
 */
class CRM_Event_Controller_Registration extends CRM_Core_Controller {

  /**
   * Class constructor.
   *
   * @param string $title
   * @param bool|int $action
   * @param bool $modal
   */
  public function __construct($title = NULL, $action = CRM_Core_Action::NONE, $modal = TRUE) {
    parent::__construct($title, $modal);

    $this->_stateMachine = new CRM_Event_StateMachine_Registration($this, $action);

    // create and instantiate the pages
    $this->addPages($this->_stateMachine, $action);

    $config = CRM_Core_Config::singleton();

    //changes for custom data type File
    $uploadNames = $this->get('uploadNames');
    if (is_array($uploadNames) && !empty($uploadNames)) {
      $this->addActions($config->customFileUploadDir, $uploadNames);
    }
    else {
      // add all the actions
      $this->addActions();
    }
  }

  /**
   * Process the request.
   *
   * Once the registration is complete only the thank you page is available. Going
   * back to (or resubmitting) an earlier page would register the participant again.
   *
   * @return mixed
   */
  public function run() {
    if ($this->get('registrationComplete') && $this->getActionName()[0] !== 'ThankYou') {
      return $this->_pages['ThankYou']->handle('jump');
    }
    return parent::run();
  }

  /**
   * Mark the registration as complete, keeping only what the thank you page displays.
   *
   * Everything else is discarded, including any payment details, tokens or
   * passwords. The page can then be refreshed, but values which are not listed
   * here will not be available when it is.
   *
   * @param string[] $profileFields
   *   Names of the profile fields displayed on the thank you page.
   *
   * @internal
   */
  public function completeRegistration(array $profileFields): void {
    $state = [];
    foreach ([
      'id',
      'action',
      'participantId',
      'participantIDs',
      'additionalParticipantIds',
      'contributionID',
      'pcpId',
      'values',
      'fields',
      'priceSetId',
      'paymentProcessor',
      'payLaterLabel',
      'isEventFull',
      'allowWaitlist',
      'requireApproval',
      'availableRegistrations',
      'finalAmount',
      'part',
      'participantInfo',
      'customProfile',
      'hookDiscount',
    ] as $name) {
      $state[$name] = $this->get($name);
    }
    $state['params'] = $this->filterSubmittedValues($this->get('params') ?? [], $profileFields);
    $pageValues = $this->filterSubmittedValues($this->container()['values'], $profileFields);
    $validPages = $this->container()['valid'];

    $this->reset();

    $data = &$this->container();
    $data['values'] = $pageValues;
    $data['valid'] = $validPages;
    foreach ($state as $name => $value) {
      $this->set($name, $value);
    }
    $this->set('registrationComplete', TRUE);
  }

  /**
   * Filter submitted values to those the thank you page needs.
   *
   * @param array $submissions
   *   Submitted values, keyed by page or participant number.
   * @param string[] $profileFields
   *
   * @return array
   */
  private function filterSubmittedValues(array $submissions, array $profileFields): array {
    $allowedFields = [];
    foreach ($profileFields as $name) {
      // Some profile fields are displayed along with a second, related, field.
      array_push($allowedFields, $name, "{$name}_time", "{$name}_custom", "{$name}-provider_id");
      if (str_starts_with($name, 'phone-')) {
        $allowedFields[] = str_replace('phone', 'phone_ext', $name);
      }
    }
    $allowedFields = array_flip($allowedFields);
    $allowedPatterns = '/^(' . implode('|', [
      // Fees. The payment processor determines whether this is pay later.
      'price_\d+',
      'priceSetId',
      'amount',
      'amount_level',
      'payment_processor_id',
      'credit_card_type',
      'trxn_id',
      'receive_date',
      // Number of participants, and whether each was skipped.
      'additional_participants',
      '_qf_Participant_\d+_next_skip',
      // Email, billing name and address.
      'email-\w+',
      'billing_(first|middle|last)_name',
      '(billing_)?(street_address|city|postal_code|state_province|country)(_id)?-\d+',
    ]) . ')$/';

    foreach ($submissions as &$values) {
      // Participants who were skipped have the string 'skip' here.
      if (!is_array($values)) {
        continue;
      }
      $cardNumber = $values['credit_card_number'] ?? NULL;
      $values = array_filter($values, fn($name) => isset($allowedFields[$name]) || preg_match($allowedPatterns, $name), ARRAY_FILTER_USE_KEY);
      if ($cardNumber) {
        // Only the last 4 digits are displayed.
        $values['credit_card_number'] = CRM_Utils_System::mungeCreditCard($cardNumber);
      }
    }
    return $submissions;
  }

  public function invalidKey() {
    $this->invalidKeyRedirect();
  }

}
