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
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
use Civi\Api4\LineItem;
use Civi\Api4\Participant;

/**
 * This class generates form components for processing Event.
 */
class CRM_Event_Form_Registration extends CRM_Core_Form {

  use CRM_Financial_Form_FrontEndPaymentFormTrait;
  use CRM_Event_Form_EventFormTrait;
  use CRM_Financial_Form_PaymentProcessorFormTrait;
  use CRM_Custom_Form_CustomDataTrait;

  /**
   * The id of the event we are processing.
   *
   * @var int
   *
   * @deprecated access via `getEventID`
   */
  public $_eventId;

  private CRM_Financial_BAO_Order $order;

  private array $optionsCount;

  /**
   * Array of payment related fields to potentially display on this form (generally credit card or debit card fields).
   *
   * This is rendered via billingBlock.tpl.
   *
   * @var array
   */
  public $_paymentFields = [];

  private array $lineItems;

  private array $eventProfileIDs;

  protected function getOrder(): CRM_Financial_BAO_Order {
    if (!isset($this->order)) {
      $this->initializeOrder();
    }
    return $this->order;
  }

  /**
   * Is there a price set to build an Order from.
   *
   * getOrder() requires a price set id (initializeOrder() passes
   * getPriceSetID() to Order::setPriceSetID(), which takes a non-nullable
   * int) - call this first wherever an event might not have one, e.g. a
   * free event with no price set at all.
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  protected function hasOrder(): bool {
    return (bool) $this->getPriceSetID();
  }

  /**
   * Get all the submitted values for all the forms in the sequence.
   *
   * @return array
   */
  protected function getAllSubmittedValues(): array {
    $moneyFieldNames = $this->getPriceMoneyFieldNames();
    $allSubmittedValues = ['Register' => $this->getMainFormValues()];
    foreach (array_keys($this->controller->getStateMachine()->getPages() ?? []) as $pageKey) {
      $pageName = str_replace('CRM_Event_Form_Registration_', '', $pageKey);
      if (str_starts_with($pageName, 'Participant_')) {
        // The 'Skip Participant' button is built with type 'next', subName
        // 'skip' (see AdditionalParticipant::buildQuickForm()) - if that's
        // the button this participant page was submitted with, they've
        // opted out and their price selection must not be counted.
        if (!str_ends_with($this->controller->getButtonName($pageName), 'skip')) {
          $allSubmittedValues[$pageName] = $this->controller->exportValues($pageName);
        }
      }
      if ($pageName === $this->getName()) {
        // The pages are in wizard order - anything from here on has not
        // necessarily been submitted yet (we may be mid-way through this
        // very page), and anything before this point must already have been,
        // since the wizard doesn't allow skipping ahead.
        break;
      }
    }
    foreach ($allSubmittedValues as &$values) {
      foreach ($moneyFieldNames as $moneyFieldName) {
        if (isset($values[$moneyFieldName])) {
          $values[$moneyFieldName] = CRM_Utils_Rule::cleanMoney($values[$moneyFieldName]);
        }
      }
      $values = $this->cleanSubmittedCustomFieldValues($values);
    }
    return $allSubmittedValues;
  }

  /**
   * Get the participant numbers actually present in this submission
   * (0 = primary, 1+ = additional) - when 'Skip Participant' button
   * is used they are excluded.
   *
   * @return int[]
   */
  protected function getSubmittedParticipantNumbers(): array {
    $participantNumbers = [];
    foreach (array_keys($this->getAllSubmittedValues()) as $pageName) {
      $participantNumbers[] = $pageName === 'Register' ? 0 : (int) substr($pageName, strlen('Participant_'));
    }
    return $participantNumbers;
  }

  /**
   * Get the combined submitted values for the 'Main' trio of pages
   * (Register, Confirm, ThankYou).
   *
   * These three pages together describe the overall registration / the
   * primary participant, rather than being three separate participants -
   * Confirm and ThankYou never resubmit price or profile fields (those only
   * ever live on Register), but Confirm can add its own fields (e.g. payment
   * fields, when isShowPaymentOnConfirm() is TRUE) which need to take
   * precedence. Reading via exportValues() (session-backed) rather than a
   * live object also means this is reliable regardless of whether Register/
   * Confirm ran in this request or an earlier one in the same wizard.
   *
   * @return array
   */
  protected function getMainFormValues(): array {
    $values = [];
    // Confirm/ThankYou may not have been reached (or even exist, e.g. when
    // is_confirm_enabled is FALSE) yet - only pull in pages the container
    // actually has an entry for, since exportValues() errors on one that
    // doesn't.
    foreach (['Register', 'Confirm', 'ThankYou'] as $pageName) {
      if (isset($this->controller->container()['values'][$pageName])) {
        $values = array_merge($values, $this->controller->exportValues($pageName));
      }
    }
    return $values;
  }

  /**
   * Get the price_<id> field names that are Text (free-entry money amount)
   * fields, for cleaning localised money input from raw form exports before
   * it reaches the Order (see getAllSubmittedValues()).
   *
   * This is metadata-driven (price set fields, shared by every page in this
   * wizard) rather than reading $this->submittableMoneyFields, since that
   * property is only populated for whichever page actually went through
   * buildQuickForm() in the current request.
   *
   * @return string[]
   *
   * @throws \CRM_Core_Exception
   */
  protected function getPriceMoneyFieldNames(): array {
    if (!$this->getPriceSetID()) {
      return [];
    }
    $fieldNames = [];
    foreach ($this->getPriceFieldMetaData() as $priceField) {
      if ($priceField['html_type'] === 'Text') {
        $fieldNames[] = 'price_' . $priceField['id'];
      }
    }
    return $fieldNames;
  }

  /**
   * Get the selected Event ID.
   *
   * @return int|null
   *
   * @throws \CRM_Core_Exception
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   */
  public function getEventID(): int {
    if (!$this->_eventId) {
      try {
        $this->_eventId = (int) CRM_Utils_Request::retrieve('id', 'Positive', $this, TRUE);
      }
      catch (CRM_Core_Exception $e) {
        CRM_Utils_System::sendInvalidRequestResponse(ts('Missing Event ID'));
      }
      // this is the first time we are hitting this, so check for permissions here
      if (!CRM_Core_Permission::event(CRM_Core_Permission::EDIT, $this->_eventId, 'register for events')) {
        CRM_Core_Error::statusBounce(ts('You do not have permission to register for this event'), $this->getInfoPageUrl());
      }
    }
    return $this->_eventId;
  }

  /**
   * Set price field metadata.
   */
  protected function setPriceFieldMetaData(array $metadata): void {
    $this->_values['fee'] = $this->_priceSet['fields'] = $metadata;
  }

  /**
   * Get price field metadata.
   *
   * The returned value is an array of arrays where each array
   * is an id-keyed price field and an 'options' key has been added to that
   * arry for any options.
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @return array
   */
  public function getPriceFieldMetaData(): array {
    if (!empty($this->_values['fee'])) {
      return $this->_values['fee'];
    }
    if (!empty($this->_priceSet['fields'])) {
      return $this->_priceSet['fields'];
    }
    return $this->getOrder()->getPriceFieldsMetadata();
  }

  /**
   * The array of ids of all the participant we are processing.
   *
   * @var int
   */
  protected $_participantIDS = NULL;

  /**
   * The id of the participant we are processing.
   *
   * @var int
   */
  protected $_participantId;

  /**
   * Is participant able to walk registration wizard.
   *
   * @var bool
   */
  public $_allowConfirmation;

  /**
   * Is participant requires approval.
   *
   * @var bool
   */
  public $_requireApproval;

  /**
   * Is event configured for waitlist.
   *
   * @var bool
   */
  public $_allowWaitlist;

  /**
   * Store additional participant ids.
   * when there are pre-registered.
   *
   * @var array
   */
  public $_additionalParticipantIds;

  /**
   * The values for the contribution db object.
   *
   * @var array
   *
   * @deprecated - try to avoid.
   */
  public $_values;

  /**
   * The paymentProcessor attributes for this page.
   *
   * @var array
   */
  public $_paymentProcessor;

  /**
   * The params submitted by the form and computed by the app.
   *
   * @var array
   */
  protected $_params;

  /**
   * The fields involved in this contribution page.
   *
   * @var array
   */
  public $_fields;

  /**
   * The billing location id for this contribution page.
   *
   * @var int
   */
  public $_bltID;

  /**
   * Price Set ID, if the new price set method is used
   *
   * @var int
   */
  public $_priceSetId = NULL;

  /**
   * Array of fields for the price set.
   *
   * @var array
   */
  public $_priceSet;

  public $_action;

  public $_pcpId;

  /**
   * Is event already full.
   *
   * @var bool
   *
   */
  public $_isEventFull;

  /**
   * @var array
   * @deprecated
   */
  public $_lineItem;

  public $_lineItemParticipantsCount;

  public $_availableRegistrations;

  /**
   * @var bool
   * @deprecated
   */
  public $_isBillingAddressRequiredForPayLater;

  /**
   * Is this a back office form
   *
   * @var bool
   */
  public $isBackOffice = FALSE;

  /**
   * Payment instrument iD for the transaction.
   *
   * This will generally be drawn from the payment processor and is ignored for
   * front end forms.
   *
   * @var int
   */
  public $paymentInstrumentID;

  /**
   * Should the payment element be shown on the confirm page instead of the first page?
   *
   * @var bool
   */
  protected $showPaymentOnConfirm = FALSE;

  /**
   * Set variables up before form is built.
   *
   * @throws \CRM_Core_Exception
   */
  public function preProcess() {
    $this->setTitle($this->getEventValue('title'));
    $this->_action = CRM_Utils_Request::retrieve('action', 'Alphanumeric', $this, FALSE, CRM_Core_Action::ADD);
    //CRM-4320
    $this->_participantId = CRM_Utils_Request::retrieve('participantId', 'Positive', $this);
    $this->setPaymentMode();
    $this->assign('isShowAdminVisibilityFields', CRM_Core_Permission::check('administer CiviCRM'));
    $this->_values = $this->get('values');
    $this->_fields = $this->get('fields');
    $this->_bltID = $this->get('bltID');
    $this->_paymentProcessor = $this->get('paymentProcessor');
    $this->_priceSetId = $this->get('priceSetId');
    $this->_priceSet = $this->get('priceSet');
    $this->_lineItem = $this->get('lineItem');
    $this->_isEventFull = $this->get('isEventFull');
    $this->_lineItemParticipantsCount = $this->get('lineItemParticipants');
    if (!is_array($this->_lineItem)) {
      $this->_lineItem = [];
    }
    if (!is_array($this->_lineItemParticipantsCount)) {
      $this->_lineItemParticipantsCount = [];
    }
    $this->_availableRegistrations = $this->get('availableRegistrations');
    $this->_participantIDS = $this->get('participantIDs');

    // Required for currency formatting in the JS layer
    // this is a temporary fix intended to resolve a regression quickly
    // And assigning moneyFormat for js layer formatting
    // will only work until that is done.
    // https://github.com/civicrm/civicrm-core/pull/19151
    $this->assign('moneyFormat', CRM_Utils_Money::format(1234.56, $this->getCurrency()));

    //check if participant allow to walk registration wizard.
    $this->_allowConfirmation = $this->_participantId && $this->getParticipantValue('status_id.class') === 'Pending';
    $this->assign('currency', $this->getCurrency());
    // check for Approval
    $this->_requireApproval = $this->get('requireApproval');

    // check for waitlisting.
    $this->_allowWaitlist = $this->get('allowWaitlist');

    //get the additional participant ids.
    $this->_additionalParticipantIds = $this->get('additionalParticipantIds');

    $this->showPaymentOnConfirm = $this->isShowPaymentOnConfirm();
    $this->assign('showPaymentOnConfirm', $this->showPaymentOnConfirm);
    $priceSetID = $this->getPriceSetID();
    if ($priceSetID) {
      $this->_priceSet = $this->getOrder()->getPriceSetMetadata();
      $this->setPriceFieldMetaData($this->getOrder()->getPriceFieldsMetadata());
      $this->assign('quickConfig', $this->isQuickConfig());
    }

    // If there is money involved the call to setPriceFieldMetaData will have set the key 'fee'.
    // 'fee' is a duplicate of other properties but some places still refer to it
    // $this->getPriceFieldsMetadata() is the recommended interaction.
    if (!$this->_values || count($this->_values) === 1) {

      // get all the values from the dao object
      $this->_values = $this->_fields = [];
      // ensure 'fee' is set since it just got wiped out
      if ($this->getPriceSetID()) {
        $this->setPriceFieldMetaData($this->getOrder()->getPriceFieldsMetadata());
      }
      //retrieve event information
      $params = ['id' => $this->getEventID()];
      CRM_Event_BAO_Event::retrieve($params, $this->_values['event']);

      $this->checkValidEvent();
      //check for additional participants.
      if ($this->_allowConfirmation && $this->_values['event']['is_multiple_registrations']) {
        $additionalParticipantIds = CRM_Event_BAO_Participant::getAdditionalParticipantIds($this->_participantId);
        $cnt = 1;
        foreach ($additionalParticipantIds as $additionalParticipantId) {
          $this->_additionalParticipantIds[$cnt] = $additionalParticipantId;
          $cnt++;
        }
        $this->set('additionalParticipantIds', $this->_additionalParticipantIds);
      }

      $eventFull = CRM_Event_BAO_Participant::eventFull($this->getEventID(), FALSE,
        $this->_values['event']['has_waitlist'] ?? NULL
      );

      $this->_allowWaitlist = $this->_isEventFull = FALSE;
      if ($eventFull && !$this->_allowConfirmation) {
        $this->_isEventFull = TRUE;
        //lets redirecting to info only when to waiting list.
        $this->_allowWaitlist = $this->_values['event']['has_waitlist'] ?? NULL;
        if (!$this->_allowWaitlist) {
          CRM_Utils_System::redirect($this->getInfoPageUrl());
        }
      }
      $this->set('isEventFull', $this->_isEventFull);
      $this->set('allowWaitlist', $this->_allowWaitlist);

      //check for require requires approval.
      $this->_requireApproval = FALSE;
      if (!empty($this->_values['event']['requires_approval']) && !$this->_allowConfirmation) {
        $this->_requireApproval = TRUE;
      }
      $this->set('requireApproval', $this->_requireApproval);

      if (isset($this->_values['event']['default_role_id'])) {
        $participant_role = CRM_Core_OptionGroup::values('participant_role');
        $this->_values['event']['participant_role'] = $participant_role["{$this->_values['event']['default_role_id']}"];
      }
      $isPayLater = $this->getEventValue('is_pay_later');
      $this->setPayLaterLabel($isPayLater ? $this->_values['event']['pay_later_text'] : '');
      //check for various combinations for paylater, payment
      //process with paid event.
      if ($this->isPaidEvent() && (!$isPayLater || !empty($this->_values['event']['payment_processor']))) {
        $this->_paymentProcessorIDs = explode(CRM_Core_DAO::VALUE_SEPARATOR, CRM_Utils_Array::value('payment_processor',
          $this->_values['event']
        ));
        $this->assignPaymentProcessor($isPayLater);
      }

      if ($this->isPaidEvent()) {
        $this->initEventFee();
      }

      // Shared code (e.g. CRM_Core_Payment_ProcessorForm, CRM_Event_BAO_Event::sendMail()) reads the profile ids from $_values.
      $this->_values['custom_pre_id'] = $this->getPreProfileID();
      $this->_values['custom_post_id'] = $this->getPostProfileIDs();
      if ($this->getEventValue('is_multiple_registrations')) {
        $this->_values['additional_custom_pre_id'] = $this->getPreProfileID(1);
        $this->_values['additional_custom_post_id'] = $this->getPostProfileIDs(1);
      }

      $this->assignBillingType();

      if ($this->isPaidEvent()) {
        CRM_Core_Payment_Form::setPaymentFieldsByProcessor($this, $this->_paymentProcessor);
      }
      $params = ['entity_id' => $this->_eventId, 'entity_table' => 'civicrm_event'];
      $this->_values['location'] = CRM_Core_BAO_Location::getValues($params, TRUE);

      $this->set('values', $this->_values);
      $this->set('fields', $this->_fields);

      $this->_availableRegistrations
        = CRM_Event_BAO_Participant::eventFull(
        $this->_values['event']['id'], TRUE,
        $this->_values['event']['has_waitlist'] ?? NULL
      );
      $this->set('availableRegistrations', $this->_availableRegistrations);
    }
    $this->assign('paymentProcessor', $this->_paymentProcessor);

    // check if this is a paypal auto return and redirect accordingly
    if (CRM_Core_Payment::paypalRedirect($this->_paymentProcessor)) {
      $url = CRM_Utils_System::url('civicrm/event/register',
        "_qf_ThankYou_display=1&qfKey={$this->controller->_key}"
      );
      CRM_Utils_System::redirect($url);
    }

    $this->assign('paidEvent', $this->isPaidEvent());
    // we do not want to display recently viewed items on Registration pages
    $this->assign('displayRecent', FALSE);

    $isShowLocation = $this->_values['event']['is_show_location'] ?? NULL;
    $this->assign('isShowLocation', $isShowLocation);
    // Handle PCP
    $pcpId = CRM_Utils_Request::retrieve('pcpId', 'Positive', $this);
    if ($pcpId) {
      $pcp = CRM_PCP_BAO_PCP::handlePcp($pcpId, 'event', $this->_values['event']);
      $this->_pcpId = $pcp['pcpId'];
      $this->_values['event']['intro_text'] = $pcp['pcpInfo']['intro_text'] ?? NULL;
    }

    // assign all event properties so wizard templates can display event info.
    $this->assign('event', $this->_values['event']);
    $this->assign('location', $this->_values['location']);
    $this->assign('bltID', $this->_bltID);
    $isShowLocation = $this->_values['event']['is_show_location'] ?? NULL;
    $this->assign('isShowLocation', $isShowLocation);
    CRM_Contribute_BAO_Contribution_Utils::overrideDefaultCurrency($this->_values['event']);

    // Set the same value for is_billing_required as contribution page so code can be shared.
    $this->_values['is_billing_required'] = $this->_values['event']['is_billing_required'] ?? NULL;
    // check if billing block is required for pay later
    // note that I have started removing the use of isBillingAddressRequiredForPayLater in favour of letting
    // the CRM_Core_Payment_Manual class handle it - but there are ~300 references to it in the code base so only
    // removing in very limited cases.
    if ($this->getEventValue('is_pay_later')) {
      $this->_isBillingAddressRequiredForPayLater = $this->_values['event']['is_billing_required'] ?? NULL;
      $this->assign('isBillingAddressRequiredForPayLater', $this->_isBillingAddressRequiredForPayLater);
    }

    // set the noindex metatag for non-public events
    if (!$this->getEventValue('is_public')) {
      CRM_Utils_System::setNoRobotsFlag();
    }

  }

  /**
   * @return bool
   */
  protected function isProcessRegistrationInRealTime(): bool {
    return !$this->_allowWaitlist && !$this->_requireApproval;
  }

  /**
   * Assign the minimal set of variables to the template.
   */
  public function assignToTemplate() {
    //process only primary participant params
    $this->_params = $this->get('params');
    if (isset($this->_params[0])) {
      $params = $this->_params[0];
    }
    $name = '';
    if (!empty($params['billing_first_name'])) {
      $name = $params['billing_first_name'];
    }

    if (!empty($params['billing_middle_name'])) {
      $name .= " {$params['billing_middle_name']}";
    }

    if (!empty($params['billing_last_name'])) {
      $name .= " {$params['billing_last_name']}";
    }
    $this->assign('billingName', $name);
    $this->set('name', $name);

    $vars = [
      'amount',
      'credit_card_type',
      'trxn_id',
      'amount_level',
      'receive_date',
    ];

    foreach ($vars as $v) {
      if (!empty($params[$v])) {
        if ($v === 'receive_date') {
          $this->assign($v, CRM_Utils_Date::mysqlToIso($params[$v]));
        }
        else {
          $this->assign($v, $params[$v]);
        }
      }
      elseif (empty($params['amount'])) {
        $this->assign($v, $params[$v] ?? NULL);
      }
    }
    $this->assign('currencyID', $this->getCurrency());

    $this->assign('address', CRM_Utils_Address::getFormattedBillingAddressFieldsFromParameters($params));

    $this->assign('credit_card_type', $this->getSubmittedValue('credit_card_type'));
    if ($this->getSubmittedValue('credit_card_exp_date')) {
      $date = CRM_Utils_Date::format($this->getSubmittedValue('credit_card_exp_date'));
      $date = CRM_Utils_Date::mysqlToIso($date);
    }
    $this->assign('credit_card_exp_date', $date ?? NULL);
    $this->assign('credit_card_number',
      CRM_Utils_System::mungeCreditCard($this->getSubmittedValue('credit_card_number') ?? '')
    );

    $this->assign('is_email_confirm', $this->_values['event']['is_email_confirm'] ?? NULL);
    // assign pay later stuff
    $isPayLater = $this->isPayLater();
    $this->assign('is_pay_later', $isPayLater);
    $this->assign('pay_later_text', $isPayLater ? $this->getPayLaterLabel() : FALSE);
    $this->assign('pay_later_receipt', $isPayLater ? $this->_values['event']['pay_later_receipt'] : NULL);

    // also assign all participantIDs to the template
    // useful in generating confirmation numbers if needed
    $this->assign('participantIDs', $this->_participantIDS);
  }

  /**
   * Add the custom fields.
   *
   * @param int $id
   * @param string $name
   */
  public function buildCustom($id, $name) {
    if ($name === 'customPost' || $name === 'additionalCustomPost') {
      $this->assign('postPageProfiles', []);
    }
    $this->assign($name, []);
    if (!$id) {
      return;
    }

    $cid = CRM_Utils_Request::retrieve('cid', 'Positive', $this);
    $contactID = CRM_Core_Session::getLoggedInContactID();
    $fields = [];

    // we don't allow conflicting fields to be
    // configured via profile
    $fieldsToIgnore = [
      'participant_fee_amount' => 1,
      'participant_fee_level' => 1,
    ];
    if ($contactID) {
      //FIX CRM-9653
      if (is_array($id)) {
        $fields = [];
        foreach ($id as $profileID) {
          $field = CRM_Core_BAO_UFGroup::getFields($profileID, FALSE, CRM_Core_Action::ADD,
            NULL, NULL, FALSE, NULL,
            FALSE, NULL, CRM_Core_Permission::CREATE,
            'field_name', TRUE
          );
          $fields = array_merge($fields, $field);
        }
      }
      else {
        if (CRM_Core_BAO_UFGroup::filterUFGroups($id, $contactID)) {
          $fields = CRM_Core_BAO_UFGroup::getFields($id, FALSE, CRM_Core_Action::ADD,
            NULL, NULL, FALSE, NULL,
            FALSE, NULL, CRM_Core_Permission::CREATE,
            'field_name', TRUE
          );
        }
      }
    }
    else {
      $fields = CRM_Core_BAO_UFGroup::getFields($id, FALSE, CRM_Core_Action::ADD,
        NULL, NULL, FALSE, NULL,
        FALSE, NULL, CRM_Core_Permission::CREATE,
        'field_name', TRUE
      );
    }

    if (array_intersect_key($fields, $fieldsToIgnore)) {
      $fields = array_diff_key($fields, $fieldsToIgnore);
      CRM_Core_Session::setStatus(ts('Some of the profile fields cannot be configured for this page.'));
    }

    if (!empty($this->_fields)) {
      $fields = @array_diff_assoc($fields, $this->_fields);
    }

    if (empty($this->_params[0]['additional_participants']) &&
      is_null($cid)
    ) {
      CRM_Core_BAO_Address::checkContactSharedAddressFields($fields, $contactID);
    }
    if ($name === 'customPost' || $name === 'additionalCustomPost') {
      $postPageProfiles = [];
      foreach ($fields as $fieldName => $field) {
        $postPageProfiles[$field['groupName']][$fieldName] = $field;
      }
      $this->assign('postPageProfiles', $postPageProfiles);
    }
    // We still assign the customPost in the way we used to because we haven't ruled out being
    // used after the register form - but in the register form it is overwritten by a for-each
    // with the smarty code.
    $this->assign($name, $fields);
    if (is_array($fields)) {
      $button = substr($this->controller->getButtonName(), -4);
      foreach ($fields as $key => $field) {
        //make the field optional if primary participant
        //have been skip the additional participant.
        if ($button == 'skip') {
          $field['is_required'] = FALSE;
        }
        CRM_Core_BAO_UFGroup::buildProfile($this, $field, CRM_Profile_Form::MODE_CREATE, $contactID, TRUE);

        $this->_fields[$key] = $field;
      }
    }
  }

  /**
   * Initiate event fee.
   *
   * @internal function has had several recent signature changes & is expected to be eventually removed.
   */
  private function initEventFee(): void {
    //get option max value info.
    $optionsMaxValueTotal = 0;
    $optionsMaxValueDetails = [];

    if ($this->isMaxValueValidationRequired()) {
      foreach ($this->getPriceFieldMetaData() as $field) {
        foreach ($field['options'] as $option) {
          $maxVal = $option['max_value'] ?? 0;
          $optionsMaxValueDetails['fields'][$field['id']]['options'][$option['id']] = $maxVal;
          $optionsMaxValueTotal += $maxVal;
        }
      }
      $this->_priceSet['optionsMaxValueDetails'] = $optionsMaxValueDetails;
    }
    $this->set('priceSet', $this->_priceSet);
  }

  protected function initializeOrder(): void {
    $this->order = new CRM_Financial_BAO_Order();
    $this->order->setPriceSetID($this->getPriceSetID());
    $this->order->setIsExcludeExpiredFields(TRUE);
    $this->order->setForm($this);
    $this->order->setPriceSelectionFromUnfilteredMultiFormInput($this->getAllSubmittedValues());
    array_push($this->submittableMoneyFields, ...$this->getPriceMoneyFieldNames());
  }

  /**
   * Reset the order to reflect the price selections submitted so far across
   * all forms (Register + any Participant_N pages submitted up to now).
   *
   * This is needed because `getOrder()` memoizes its Order the first time
   * it's called - which, for the Register page, happens early in its own
   * preProcess(), before any additional participant has submitted anything.
   * Anything that needs the final, combined totals (e.g. getLineItems())
   * must call this first to bring that memoized Order up to date.
   *
   * @throws \CRM_Core_Exception
   */
  protected function resetOrder(): void {
    $order = $this->getOrder();
    $order->setPriceSelectionFromUnfilteredMultiFormInput($this->getAllSubmittedValues());
    $order->recalculateLineItems();
  }

  /**
   * Get the contact id for the registration.
   *
   * @param array $fields
   * @param bool $isAdditional
   *
   * @return int|null
   * @throws \CRM_Core_Exception
   */
  protected function getRegistrationContactID($fields, $isAdditional) {
    $contactID = NULL;
    if (!$isAdditional) {
      $contactID = $this->getContactID();
    }
    if (!$contactID && is_array($fields) && $fields) {
      $contactID = CRM_Contact_BAO_Contact::getFirstDuplicateContact($fields, 'Individual', 'Unsupervised', [], FALSE, $this->getEventValue('dedupe_rule_group_id'), ['event_id' => $this->getEventID()]);
    }
    return $contactID;
  }

  /**
   * @param int $participantNum
   *
   * @return float|null
   * @throws \CRM_Core_Exception
   */
  public function getFeeAmountForParticipant(int $participantNum): ?float {
    if (!$this->hasOrder()) {
      return NULL;
    }
    return $this->getOrder()->getTotalAmountForIdentifier($this->getParticipantPageName($participantNum));
  }

  /**
   * Get the line items submitted for a given participant.
   *
   * @param int $participantNum
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  public function getLineItemsForParticipant(int $participantNum): array {
    if (!$this->hasOrder()) {
      return [];
    }
    return $this->getOrder()->getLineItemsForIdentifier($this->getParticipantPageName($participantNum));
  }

  /**
   * Get the fee level text to register a participant with.
   *
   * Does not reproduce any adjustment hook_civicrm_eventDiscount might have
   * made to this - that hook is documented upstream as outdated and unused,
   * and nothing in core ever sets the fields it would need to react to.
   *
   * @param int $participantNumber
   *
   * @return string|null
   * @throws \CRM_Core_Exception
   */
  public function getAmountLevelForParticipant(int $participantNumber): ?string {
    if (!$this->getPriceSetID()) {
      return NULL;
    }
    $amountLevel = $this->getOrder()->getAmountLevelForIdentifier($this->getParticipantPageName($participantNumber));
    if ($participantNumber === 0 && $this->getLineItems() && $this->isProcessRegistrationInRealTime()
      && count($this->getAllSubmittedValues()) > 1
    ) {
      $amountLevel .= ' ' . ts('(multiple participants)') . CRM_Core_DAO::VALUE_SEPARATOR;
    }
    return $amountLevel;
  }

  protected function createCMSUser(int $participantNum, int $contactID): void {
    // create CMS user
    if ($this->getSubmittedParticipantValue('cms_create_account', $participantNum)) {
      $participantRecord = $this->getSubmittedParticipantValues($participantNum);
      $participantRecord['contactID'] = $contactID;

      $billingEmail = 'email-' . CRM_Core_BAO_LocationType::getBilling();
      if (array_key_exists($billingEmail, $participantRecord)) {
        $mail = $billingEmail;
      }
      else {
        foreach ($participantRecord as $name => $dontCare) {
          if (str_starts_with($name, 'email')) {
            $mail = $name;
            break;
          }
        }
      }

      // we should use primary email for
      // 1. pay later participant.
      // 2. waiting list participant.
      // 3. require approval participant.
      if (!empty($participantRecord['is_pay_later']) ||
        $this->_allowWaitlist || $this->_requireApproval
      ) {
        $mail = 'email-Primary';
      }

      if (!CRM_Core_BAO_CMSUser::create($participantRecord, $mail)) {
        CRM_Core_Error::statusBounce(ts('Your profile is not saved and Account is not created.'));
      }
    }
  }

  /**
   * @param int|null $contactID
   * @param int $participantNumber
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  protected function saveContact(?int $contactID, int $participantNumber): int {
    $fields = array_fill_keys($this->getProfileFieldNames($participantNumber), 1);
    $params = $this->getSubmittedParticipantValues($participantNumber);

    // If there's no 'first_name' in the profile then overwrite the names from
    // the billing fields (if they are set)
    if (is_array($fields)) {
      if (!array_key_exists('first_name', $fields)) {
        $nameFields = ['first_name', 'middle_name', 'last_name'];
        foreach ($nameFields as $name) {
          $fields[$name] = 1;
          if (array_key_exists("billing_$name", $params)) {
            $params[$name] = $params["billing_{$name}"];
            $params['preserveDBName'] = TRUE;
          }
        }
      }
    }

    // Add the billing names to the billing address, if a billing name is set
    $billingLocationTypeID = CRM_Core_BAO_LocationType::getBilling();
    if (!empty($params['billing_first_name'])) {
      $params["address_name-{$billingLocationTypeID}"] = $params['billing_first_name'] . ' ' . ($params['billing_middle_name'] ?? '') . ' ' . ($params['billing_last_name'] ?? '');
      $fields["address_name-{$billingLocationTypeID}"] = 1;
    }

    $fields["email-{$billingLocationTypeID}"] = 1;
    $fields['email-Primary'] = 1;

    //if its pay later or additional participant set email address as primary.
    // Note that it seems this function may have been broken and then
    // accidentally started working - causing https://lab.civicrm.org/dev/core/-/issues/5330 was
    // I can't see what changed...
    if (empty($params['email-Primary']) && (!empty($params['is_pay_later']) || empty($params['is_primary']) ||
        !$this->isPaidEvent() ||
        $this->_allowWaitlist ||
        $this->_requireApproval
      ) && !empty($params["email-{$billingLocationTypeID}"])
    ) {
      $params['email-Primary'] = $params["email-{$billingLocationTypeID}"];
    }
    //for free event or additional participant, dont create billing email address.
    if (empty($params['is_primary'])) {
      unset($params["email-" . CRM_Core_BAO_LocationType::getBilling()]);
    }
    // get the add to groups
    $addToGroups = [];
    $profiles = $this->getProfileIDs($participantNumber);
    if (!empty($profiles)) {
      $uFGroups = \Civi\Api4\UFGroup::get(FALSE)
        ->addSelect('add_to_group_id')
        ->addWhere('id', 'IN', $profiles)
        ->execute();
      foreach ($uFGroups as $uFGroup) {
        if (!empty($uFGroup['add_to_group_id'])) {
          $addToGroups[$uFGroup['add_to_group_id']] = $uFGroup['add_to_group_id'];
        }
      }
    }

    // check for profile double opt-in and get groups to be subscribed
    $subscribeGroupIds = CRM_Core_BAO_UFGroup::getDoubleOptInGroupIds($params, $contactID);

    foreach ($addToGroups as $k) {
      if (array_key_exists($k, $subscribeGroupIds)) {
        unset($addToGroups[$k]);
      }
    }

    // since we are directly adding contact to group lets unset it from mailing
    if (!empty($addToGroups)) {
      foreach ($addToGroups as $groupId) {
        if (isset($subscribeGroupIds[$groupId])) {
          unset($subscribeGroupIds[$groupId]);
        }
      }
    }
    if ($contactID) {
      $ctype = CRM_Core_DAO::getFieldValue(
        'CRM_Contact_DAO_Contact',
        $contactID,
        'contact_type'
      );

      if (array_key_exists('contact_id', $params) && empty($params['contact_id'])) {
        // we unset this here because the downstream function ignores the contactID we give it
        // if it is set & it is difficult to understand the implications of 'fixing' this downstream
        // but if we are passing a contact id into this function it's reasonable to assume we don't
        // want it ignored
        unset($params['contact_id']);
      }

      $contactID = CRM_Contact_BAO_Contact::createProfileContact(
        $params,
        $fields,
        $contactID,
        $addToGroups,
        NULL,
        $ctype,
        TRUE
      );
    }
    else {

      foreach (CRM_Contact_BAO_Contact::$_greetingTypes as $greeting) {
        if (!isset($params[$greeting . '_id'])) {
          $params[$greeting . '_id'] = CRM_Contact_BAO_Contact_Utils::defaultGreeting('Individual', $greeting);
        }
      }

      $contactID = CRM_Contact_BAO_Contact::createProfileContact($params,
        $fields,
        NULL,
        $addToGroups,
        NULL,
        NULL,
        TRUE
      );
      $this->set('contactID', $contactID);
    }

    //get email primary first if exist
    $subscriptionEmail = ['email' => $params['email-Primary'] ?? NULL];
    if (!$subscriptionEmail['email']) {
      $subscriptionEmail['email'] = $params['email-' . CRM_Core_BAO_LocationType::getBilling()] ?? NULL;
    }
    // subscribing contact to groups
    if (!empty($subscribeGroupIds) && $subscriptionEmail['email']) {
      CRM_Mailing_Event_BAO_MailingEventSubscribe::commonSubscribe($subscribeGroupIds, $subscriptionEmail, $contactID);
    }
    // lets store the contactID in the session
    // we dont store in userID in case the user is doing multiple
    // transactions etc
    // for things like tell a friend
    if (!$this->getContactID() && $participantNumber === 0) {
      CRM_Core_Session::singleton()->set('transaction.userID', $contactID);
    }
    return $contactID;
  }

  /**
   * This is a throw-away object to calculate values, to allow it to validate
   * input values during submission.
   *
   * @param array $fields
   *   Submitted values.
   *
   * @return \CRM_Financial_BAO_Order
   * @throws \CRM_Core_Exception
   */
  protected function getOrderForValidatingInput(array $fields): CRM_Financial_BAO_Order {
    $order = new CRM_Financial_BAO_Order();
    $order->setPriceSetID($this->getPriceSetID());
    $order->setIsExcludeExpiredFields(TRUE);
    $order->setForm($this);
    $order->setPriceSelectionFromUnfilteredInput($fields);
    return $order;
  }

  /**
   * Get the form context.
   *
   * This is important for passing to the buildAmount hook as CiviDiscount checks it.
   *
   * @return string
   */
  public function getFormContext(): string {
    return 'event';
  }

  /**
   * Process the participant.
   *
   * @param int $contactID
   * @param $participantNumber
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  protected function addParticipant($contactID, $participantNumber): int {
    $transaction = new CRM_Core_Transaction();

    $participantID = (int) Participant::save(FALSE)->addRecord($this->getParticipantParams($contactID, $participantNumber))->execute()->single()['id'];
    $this->_participantIDS[$participantNumber] = $participantID;
    $transaction->commit();

    return $participantID;
  }

  /**
   * Get the params for creating or updating a participant record.
   *
   * @param int $contactID
   * @param $participantNumber
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  protected function getParticipantParams($contactID, $participantNumber): array {
    $participantParams = [
      'id' => $this->getExistingParticipantID($participantNumber),
      'contact_id' => $contactID,
      'event_id' => $this->getEventID(),
      'status_id' => $this->getParticipantStatusID($participantNumber),
      'role_id' => $this->getRoleID($participantNumber),
      'source' => $this->getSource($participantNumber),
      'fee_level' => $this->getAmountLevelForParticipant($participantNumber),
      'is_pay_later' => $this->getIsPayLaterForParticipant($participantNumber),
      'fee_amount' => $this->getFeeAmountForParticipant($participantNumber),
      'registered_by_id' => $this->getRegisteredByID($participantNumber),
      'fee_currency' => $this->getCurrency(),
      'campaign_id' => $this->getCampaignID($participantNumber),
      'is_test' => $this->isTest(),
    ] + $this->getSubmittedCustomFields(4, 'Participant', $this->getSubmittedParticipantValues($participantNumber));
    // On a fresh registration there is no existing participant row to preserve
    // register_date from, and the field has no db-level default.
    if (empty($participantParams['id'])) {
      $participantParams['register_date'] = date('YmdHis');
    }

    $note = $this->getSubmittedParticipantValue('note', $participantNumber) ?: $this->getSubmittedParticipantValue('participant_note', $participantNumber);
    if (!empty($note)) {
      $participantParams['note'] = $note;
    }

    $participantParams['discount_id'] = $this->getDiscountID();

    return $participantParams;
  }

  /**
   * Get the price set fields that participant count applies to.
   *
   * If no fields in the price set have a count added to them then then all count as 1 and count
   * is ignored. But if it is set for any then we need to consider the count for all. If it is
   * unset it counts as zero.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  public function getPriceSetFieldsSubjectToParticipantCount(): array {
    //get the price set fields participant count.
    //get option count info.
    $optionsCountDetails = [];
    if ($this->getOrder()->isUseParticipantCount()) {
      foreach ($this->getOrder()->getPriceFieldsMetadata() as $field) {
        foreach ($field['options'] as $option) {
          $count = $option['count'] ?? 0;
          $optionsCountDetails[$field['id']]['options'][$option['id']] = $count;
        }
      }
    }
    return $optionsCountDetails;
  }

  /**
   * Get the array of price field value IDs on the form that 'count' as
   * full, which will be frozen.
   *
   * Exclude any options that have currently been selected, in a select, for the participant.
   *
   * @param array $field
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  protected function getOptionFullPriceFieldValues(array $field): array {
    $optionFullIds = [];
    $selectedSelectPriceFieldIds = [];
    if ($field['html_type'] === 'Select') {
      if ($this->getPrimaryParticipantID()) {
        $selectedSelectPriceFieldIds = LineItem::get(FALSE)
          ->addWhere('entity_table', '=', 'civicrm_participant')
          ->addWhere('entity_id', '=', $this->getPrimaryParticipantID())
          ->execute()->column('price_field_value_id');
      }
    }
    foreach ($field['options'] ?? [] as $option) {
      if ($this->getIsOptionFull($option) &&
        !(in_array($option['id'], $selectedSelectPriceFieldIds))
      ) {
        $optionFullIds[$option['id']] = $option['id'];
      }
    }
    return $optionFullIds;
  }

  /**
   * Is this option full?
   *
   * Excluding the current participant's saved options.
   *
   * @param array $option
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  protected function getIsOptionFull(array $option): bool {
    $maxValue = $option['max_value'] ?? 0;
    if (!$maxValue) {
      return FALSE;
    }
    $currentTotalCount = $this->getPriceSetOptionCount()[$option['id']] ?? 0;
    $usedSeatsCount = $this->getUsedSeatsCount($option['id']);
    $totalCount = $currentTotalCount + $usedSeatsCount;

    $currentParticipantNo = (int) substr($this->_name, 12);
    if ($usedSeatsCount >= $maxValue ||
        ($totalCount >= $maxValue && empty($this->_lineItem[$currentParticipantNo][$option['id']]['price_field_id']))
      ) {
      return TRUE;
    }
    return FALSE;
  }

  /**
   * Get the used seat count for the price value option
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  protected function getUsedSeatsCount(int $priceFieldValueID) : int {
    $skipParticipants = [];
    if (!empty($this->_allowConfirmation) && ($this->getParticipantID($this->getParticipantIndex()) || isset($this->_additionalParticipantId))) {
      // to skip current registered participants fields option count on confirmation.
      $skipParticipants[] = $this->_participantId;
      if (!empty($this->_additionalParticipantIds)) {
        $skipParticipants = array_merge($skipParticipants, $this->_additionalParticipantIds);
      }
    }
    $this->optionsCount = CRM_Event_BAO_Participant::priceSetOptionsCount($this->getEventID(), $skipParticipants);
    return $this->optionsCount[$priceFieldValueID] ?? 0;
  }

  /**
   * Calculate the total participant count as per params.
   *
   * @param array $params
   *   User params.
   * @param bool $skipCurrent
   *
   * @return int
   */
  protected function getParticipantCount($params, $skipCurrent = FALSE) {
    $totalCount = 0;
    $form = $this;
    if (!is_array($params) || empty($params)) {
      return $totalCount;
    }

    $priceSetId = $form->get('priceSetId');
    $addParticipantNum = substr($form->_name, 12);
    $priceSetFields = [];
    $hasPriceFieldsCount = FALSE;
    if ($priceSetId) {
      if ($this->getOrder()->isUseParticipantCount()) {
        $hasPriceFieldsCount = TRUE;
        $priceSetFields = $this->getPriceSetFieldsSubjectToParticipantCount();
      }
    }

    $singleFormParams = FALSE;
    foreach ($params as $key => $val) {
      if (!is_numeric($key)) {
        $singleFormParams = TRUE;
        break;
      }
    }

    //first format the params.
    if ($singleFormParams) {
      $params = self::formatPriceSetParams($form, $params);
      $params = [$params];
    }

    foreach ($params as $key => $values) {
      if (!is_numeric($key) ||
        $values == 'skip' ||
        ($skipCurrent && ($addParticipantNum == $key))
      ) {
        continue;
      }
      $count = 1;

      $usedCache = FALSE;
      $cacheCount = $form->_lineItemParticipantsCount[$key] ?? NULL;
      if ($cacheCount && is_numeric($cacheCount)) {
        $count = $cacheCount;
        $usedCache = TRUE;
      }

      if (!$usedCache && $hasPriceFieldsCount) {
        $count = 0;
        foreach ($values as $valKey => $value) {
          if (!str_contains($valKey, 'price_')) {
            continue;
          }
          $priceFieldId = substr($valKey, 6);
          if (!$priceFieldId ||
            !is_array($value) ||
            !array_key_exists($priceFieldId, $priceSetFields)
          ) {
            continue;
          }
          foreach ($value as $optId => $optVal) {
            $currentCount = (int) ($priceSetFields[$priceFieldId]['options'][$optId] ?? 0) * (int) $optVal;
            if ($currentCount) {
              $count += $currentCount;
            }
          }
        }
        if (!$count) {
          $count = 1;
        }
      }
      $totalCount += $count;
    }
    if (!$totalCount) {
      $totalCount = 1;
    }

    return $totalCount;
  }

  /**
   * Get id of participant being acted on.
   *
   * Index 0 (the default) is the primary participant. An additional
   * participant is retrieved by the 1-based index used in
   * $this->_additionalParticipantIds (see getParticipantIndex()) or, once
   * the participants have been saved, in getParticipantIDs().
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   */
  public function getParticipantID(int $index = 0): ?int {
    if ($index === 0) {
      return $this->_participantId ?? $this->getParticipantIDs()[0] ?? NULL;
    }
    return $this->_additionalParticipantIds[$index] ?? $this->getParticipantIDs()[$index] ?? NULL;
  }

  /**
   * Get the ids of the participants saved by this registration.
   *
   * @return int[]
   *   Keyed by participant number - 0 for the primary participant.
   *
   * @internal
   */
  public function getParticipantIDs(): array {
    return $this->_participantIDS ?? $this->get('participantIDs') ?? [];
  }

  /**
   * Get the primary participant ID.
   *
   * Wrapper for getParticipantID to make the intent clear.
   *
   * @return int|null
   */
  public function getPrimaryParticipantID(): ?int {
    return $this->getParticipantID();
  }

  /**
   * Get the index of the participant being acted on by the current step.
   *
   * 0 for the primary participant; overridden to return the 1-based
   * additional-participant index on the additional-participant step.
   */
  protected function getParticipantIndex(): int {
    return 0;
  }

  /**
   * Get id of the contribution covering this registration, if one was
   * created - set via Confirm::postProcess() once known, NULL for a free
   * event (no contribution is ever created) or if real-time processing
   * didn't reach contribution creation.
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @return int|null
   */
  public function getContributionID(): ?int {
    return $this->get('contributionID');
  }

  /**
   * Format user submitted price set params.
   *
   * Convert price set each param as an array.
   *
   * @param self $form
   * @param array $params
   *   An array of user submitted params.
   *
   * @return array
   *   Formatted price set params.
   */
  public static function formatPriceSetParams(&$form, $params) {
    if (!is_array($params) || empty($params)) {
      return $params;
    }

    $priceSetId = $form->get('priceSetId');
    if (!$priceSetId) {
      return $params;
    }
    $priceSetDetails = $form->get('priceSet');

    foreach ($params as $key => & $value) {
      if (str_contains($key, 'price_')) {
        $fieldId = substr($key, 6);
        if (!array_key_exists($fieldId, $priceSetDetails['fields']) ||
          is_array($value) ||
          !$value
        ) {
          continue;
        }
        $field = $priceSetDetails['fields'][$fieldId];
        if ($field['html_type'] == 'Text') {
          $fieldOption = current($field['options']);
          $value = [$fieldOption['id'] => $value];
        }
        else {
          $value = [$value => TRUE];
        }
      }
    }

    return $params;
  }

  /**
   * Calculate total count for each price set options.
   *
   * - currently selected by user.
   *
   * @return array
   *   array of each option w/ count total.
   */
  protected function getPriceSetOptionCount() {
    $form = $this;
    $params = $form->get('params');
    $priceSet = $form->get('priceSet');
    $priceSetId = $form->get('priceSetId');

    $optionsCount = [];
    if (!$priceSetId ||
      !is_array($priceSet) ||
      empty($priceSet) ||
      !is_array($params) ||
      empty($params)
    ) {
      return $optionsCount;
    }

    $priceSetFields = $this->getPriceSetFieldsSubjectToParticipantCount();

    $priceMaxFieldDetails = [];
    if ($this->isMaxValueValidationRequired()) {
      $priceMaxFieldDetails = $priceSet['optionsMaxValueDetails']['fields'];
    }

    $addParticipantNum = substr($form->_name, 12);
    foreach ($params as $pCnt => $values) {
      if ($values == 'skip' ||
        $pCnt === $addParticipantNum
      ) {
        continue;
      }

      foreach ($values as $valKey => $value) {
        if (!str_contains($valKey, 'price_')) {
          continue;
        }

        $priceFieldId = substr($valKey, 6);
        if (!$priceFieldId ||
          !is_array($value) ||
          !(array_key_exists($priceFieldId, $priceSetFields) || array_key_exists($priceFieldId, $priceMaxFieldDetails))
        ) {
          continue;
        }

        foreach ($value as $optId => $optVal) {
          if (($priceSet['fields'][$priceFieldId]['html_type'] ?? NULL) === 'Text') {
            $currentCount = $optVal;
          }
          else {
            $currentCount = 1;
          }

          if (isset($priceSetFields[$priceFieldId], $priceSetFields[$priceFieldId]['options'][$optId])) {
            $currentCount = $priceSetFields[$priceFieldId]['options'][$optId] * $optVal;
          }

          $optionsCount[$optId] = $currentCount + ($optionsCount[$optId] ?? 0);
        }
      }
    }

    return $optionsCount;
  }

  /**
   * Check template file exists.
   *
   * @param string|null $suffix
   *
   * @return string|null
   *   Template file path, else null
   */
  public function checkTemplateFileExists($suffix = NULL) {
    if ($this->_eventId) {
      $templateName = $this->_name;
      if (str_starts_with($templateName, 'Participant_')) {
        $templateName = 'AdditionalParticipant';
      }

      $templateFile = "CRM/Event/Form/Registration/{$this->_eventId}/{$templateName}.{$suffix}tpl";
      $template = CRM_Core_Form::getTemplate();
      if ($template->template_exists($templateFile)) {
        return $templateFile;
      }
    }
    return NULL;
  }

  /**
   * Get template file name.
   *
   * @return null|string
   */
  public function getTemplateFileName() {
    $fileName = $this->checkTemplateFileExists();
    return $fileName ?: parent::getTemplateFileName();
  }

  /**
   * Override extra template name.
   *
   * @return null|string
   */
  public function overrideExtraTemplateFileName() {
    $fileName = $this->checkTemplateFileExists('extra.');
    return $fileName ?: parent::overrideExtraTemplateFileName();
  }

  /**
   * Reset values for all options those are full.
   *
   * @param array $optionFullIds
   * @param CRM_Core_Form $form
   */
  public static function resetElementValue($optionFullIds, &$form) {
    if (!is_array($optionFullIds) ||
      empty($optionFullIds) ||
      !$form->isSubmitted()
    ) {
      return;
    }

    foreach ($optionFullIds as $fldId => $optIds) {
      $name = "price_$fldId";
      if (!$form->elementExists($name)) {
        continue;
      }

      $element = $form->getElement($name);
      $eleType = $element->getType();

      $resetSubmitted = FALSE;
      switch ($eleType) {
        case 'text':
          if ($element->getValue() && $element->isFrozen()) {
            $label = "{$element->getLabel()}<tt>(x)</tt>";
            $element->setLabel($label);
            $element->setPersistantFreeze();
            $resetSubmitted = TRUE;
          }
          break;

        case 'group':
          if (is_array($element->_elements)) {
            foreach ($element->_elements as $child) {
              $childType = $child->getType();
              $methodName = 'getName';
              if ($childType) {
                $methodName = 'getValue';
              }
              if (in_array($child->{$methodName}(), $optIds) && $child->isFrozen()) {
                $resetSubmitted = TRUE;
                $child->setPersistantFreeze();
              }
            }
          }
          break;

        case 'select':
          $value = $element->getValue();
          if (in_array($value[0], $optIds)) {
            foreach ($element->_options as $option) {
              if ($option['attr']['value'] === "crm_disabled_opt-{$value[0]}") {
                $placeholder = html_entity_decode($option['text'], ENT_QUOTES, "UTF-8");
                $element->updateAttributes(['placeholder' => $placeholder]);
                break;
              }
            }
            $resetSubmitted = TRUE;
          }
          break;
      }

      //finally unset values from submitted.
      if ($resetSubmitted) {
        self::resetSubmittedValue($name, $optIds, $form);
      }
    }
  }

  /**
   * Reset submitted value.
   *
   * @param string $elementName
   * @param array $optionIds
   * @param CRM_Core_Form $form
   */
  public static function resetSubmittedValue($elementName, $optionIds, &$form) {
    if (empty($elementName) ||
      !$form->elementExists($elementName) ||
      !$form->getSubmitValue($elementName)
    ) {
      return;
    }
    foreach (['constantValues', 'submitValues', 'defaultValues'] as $val) {
      $values = $form->{"_$val"};
      if (!is_array($values) || empty($values)) {
        continue;
      }
      $eleVal = $values[$elementName] ?? NULL;
      if (empty($eleVal)) {
        continue;
      }
      if (is_array($eleVal)) {
        $found = FALSE;
        foreach ($eleVal as $keyId => $ignore) {
          if (in_array($keyId, $optionIds)) {
            $found = TRUE;
            unset($values[$elementName][$keyId]);
          }
        }
        if ($found && empty($values[$elementName][$keyId])) {
          $values[$elementName][$keyId] = NULL;
        }
      }
      else {
        if (!empty($keyId)) {
          $values[$elementName][$keyId] = NULL;
        }
      }
    }
  }

  /**
   * Get the number of available spaces in the given event.
   *
   * @internal this is a transitional function to handle this form's
   * odd behaviour whereby sometimes the fetched value is text. We need to wean
   * the places that access it off this...
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  protected function getAvailableSpaces(): int {
    // non numeric would be 'event full text'....
    return is_numeric($this->_availableRegistrations) ? (int) $this->_availableRegistrations : 0;
  }

  /**
   * Validate price set submitted params for price option limit.
   *
   * User should select at least one price field option.
   *
   * @param array $params
   * @param int $priceSetId
   * @param array $priceSetDetails
   *
   * @return array
   */
  protected function validatePriceSet(array $params, $priceSetId, $priceSetDetails) {
    $errors = [];
    $hasOptMaxValue = FALSE;
    if (!is_array($params) || empty($params)) {
      return $errors;
    }
    if (
      !$priceSetId ||
      !is_array($priceSetDetails) ||
      empty($priceSetDetails)
    ) {
      return $errors;
    }

    $optionsMaxValueDetails = [];
    if (
      $this->isMaxValueValidationRequired()
    ) {
      $hasOptMaxValue = TRUE;
      $optionsMaxValueDetails = $priceSetDetails['optionsMaxValueDetails']['fields'];
    }

    $optionsCountDetails = $this->getPriceSetFieldsSubjectToParticipantCount();

    $optionMaxValues = $optionWithoutCurrentValues = $fieldSelected = [];
    $currentParticipantNo = (int) substr($this->_name, 12);
    foreach ($params as $pNum => $values) {
      if (!is_array($values) || $values == 'skip') {
        continue;
      }

      foreach ($values as $valKey => $value) {
        if (!str_contains($valKey, 'price_')) {
          continue;
        }
        $priceFieldId = substr($valKey, 6);
        $noneOptionValueSelected = FALSE;
        if (!$this->getPriceFieldMetaData()[$priceFieldId]['is_required'] && ($value == 0 || $value === '')) {
          $noneOptionValueSelected = TRUE;
        }

        if (
          !$priceFieldId ||
          (!$noneOptionValueSelected && !is_array($value))
        ) {
          continue;
        }

        $fieldSelected[$pNum] = TRUE;

        if (!$hasOptMaxValue || !is_array($value)) {
          continue;
        }

        foreach ($value as $optId => $optVal) {
          if (($this->getPriceFieldMetaData()[$priceFieldId]['html_type'] ?? NULL) === 'Text') {
            $currentMaxValue = $optVal;
          }
          else {
            $currentMaxValue = 1;
          }
          if (isset($optionsCountDetails[$priceFieldId], $optionsCountDetails[$priceFieldId]['options'][$optId])) {
            $currentMaxValue = (int) ($optionsCountDetails[$priceFieldId]['options'][$optId] ?? 0) * (int) $optVal;
          }
          $optionMaxValues[$priceFieldId][$optId] = $currentMaxValue + ($optionMaxValues[$priceFieldId][$optId] ?? 0);
          if ($pNum !== $currentParticipantNo) {
            $optionWithoutCurrentValues[$priceFieldId][$optId] = $currentMaxValue + ($optionWithoutCurrentValues[$priceFieldId][$optId] ?? 0);
          }
          $soldOutPnum[$optId] = $pNum;
        }
      }

      //validate for price field selection.
      if (empty($fieldSelected[$pNum])) {
        $errors[$pNum]['_qf_default'] = ts('Select at least one option.');
      }
    }

    //validate for option max value.
    foreach ($optionMaxValues as $fieldId => $values) {
      foreach ($values as $optId => $total) {
        $optMax = $optionsMaxValueDetails[$fieldId]['options'][$optId];
        $opDbCount = $this->getUsedSeatsCount($optId);
        $total += $opDbCount;
        $totalWithoutCurrent = $opDbCount + ($optionWithoutCurrentValues[$fieldId][$optId] ?? 0);
        if ($optMax && ($total > $optMax)) {
          if ($totalWithoutCurrent && ($totalWithoutCurrent >= $optMax)) {
            $errors[$soldOutPnum[$optId]]["price_{$fieldId}"]
              = ts('Sorry, this option is currently sold out.');
          }
          elseif (($optMax - $totalWithoutCurrent) == 1) {
            $errors[$soldOutPnum[$optId]]["price_{$fieldId}"]
              = ts('Sorry, currently only a single space is available for this option.');
          }
          else {
            $errors[$soldOutPnum[$optId]]["price_{$fieldId}"]
              = ts('Sorry, currently only %1 spaces are available for this option.', [1 => ($optMax - $totalWithoutCurrent)]);
          }
        }
      }
    }
    return $errors;
  }

  /**
   * Get the submitted value, accessing it from itself or any of Register, Confirm or ThankYou.
   *
   * Note that we need to be careful extending this to AdditionalParticipant as it could get
   * values from Register inappropriately (e.g from a profile relating to the primary contact).
   *
   * @return mixed|null
   */
  public function getSubmittedValue(string $fieldName) {
    // Fields that describe the registration as a whole, not a specific
    // participant - only ever collected on Register or Confirm, but every
    // page of the wizard (including AdditionalParticipant) needs to be able
    // to ask for them (e.g. isPayLater() resolving payment_processor_id).
    $mainFormOnlyFields = ['payment_processor_id'];
    if (in_array($this->getName(), ['Register', 'Confirm', 'ThankYou'], TRUE)
      || in_array($fieldName, $mainFormOnlyFields, TRUE)
    ) {
      // Register, Confirm & ThankYou together describe the overall
      // registration / the primary participant - treat them as one combined
      // 'Main' submission rather than three separate ones. This also covers
      // the isShowPaymentOnConfirm() case (payment fields added to Confirm's
      // own page) for free, since Confirm's own export is part of the merge.
      $value = $this->getMainFormValues()[$fieldName] ?? NULL;
    }
    else {
      // An AdditionalParticipant page is a separate, self-contained
      // submission - a field not present on it genuinely doesn't apply, and
      // must never silently resolve to the 'Main' form's data instead.
      $value = $this->controller->exportValues($this->getName())[$fieldName] ?? NULL;
      if (!isset($value)) {
        $value = parent::getSubmittedValue($fieldName);
      }
    }
    if (in_array($fieldName, $this->submittableMoneyFields, TRUE)) {
      return CRM_Utils_Rule::cleanMoney($value);
    }

    // Numeric fields are not in submittableMoneyFields (for now)
    $fieldRules = $this->_rules[$fieldName] ?? [];
    foreach ($fieldRules as $rule) {
      if ('money' === $rule['type']) {
        return CRM_Utils_Rule::cleanMoney($value);
      }
    }
    return $value;
  }

  /**
   * Get the id of the profile at the top of a participant's registration page.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @internal
   */
  public function getPreProfileID(int $participantNumber = 0): ?int {
    return $this->getEventProfileIDs()[$participantNumber ? 'additional' : 'primary']['pre'];
  }

  /**
   * Get the ids of the profiles at the bottom of a participant's registration page.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @return int[]
   *
   * @internal
   */
  public function getPostProfileIDs(int $participantNumber = 0): array {
    return $this->getEventProfileIDs()[$participantNumber ? 'additional' : 'primary']['post'];
  }

  /**
   * Get the ids of all the profiles on a participant's registration page, top first.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @return int[]
   *
   * @internal
   */
  public function getProfileIDs(int $participantNumber = 0): array {
    return array_values(array_filter(array_merge([$this->getPreProfileID($participantNumber)], $this->getPostProfileIDs($participantNumber))));
  }

  /**
   * Get the event's profile ids, for the primary participant and for additional participants.
   *
   * Additional participants use the module CiviEvent_Additional (CRM-4377).
   * Where there is no top profile for additional participants, they get the
   * primary participant's, unless it has been switched off with an inactive
   * profile join.
   *
   * @return array
   *   ['primary' => ['pre' => ?int, 'post' => int[]], 'additional' => [...]]
   */
  private function getEventProfileIDs(): array {
    if (!isset($this->eventProfileIDs)) {
      $ufJoinParams = ['entity_table' => 'civicrm_event', 'module' => 'CiviEvent', 'entity_id' => $this->getEventID()];
      [$preProfileID, $postProfileIDs] = CRM_Core_BAO_UFJoin::getUFGroupIds($ufJoinParams);
      $primary = ['pre' => $preProfileID ? (int) $preProfileID : NULL, 'post' => array_map('intval', $postProfileIDs)];
      $additional = ['pre' => NULL, 'post' => []];
      if ($this->getEventValue('is_multiple_registrations')) {
        $ufJoinParams['module'] = 'CiviEvent_Additional';
        [$preProfileID, $postProfileIDs, $isPreProfileActive] = CRM_Core_BAO_UFJoin::getUFGroupIds($ufJoinParams);
        if (!isset($isPreProfileActive)) {
          $additional['pre'] = $primary['pre'];
        }
        elseif ($isPreProfileActive) {
          $additional['pre'] = (int) $preProfileID;
        }
        $additional['post'] = array_map('intval', $postProfileIDs);
      }
      $this->eventProfileIDs = ['primary' => $primary, 'additional' => $additional];
    }
    return $this->eventProfileIDs;
  }

  /**
   * Get the values a participant submitted for the fields in their profiles.
   *
   * Once the registration is complete these are the only submitted values
   * retained to display.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @internal
   */
  public function getSubmittedProfileValues(int $participantNumber): array {
    $retainedProfileValues = $this->get('submittedProfileValues');
    if (is_array($retainedProfileValues)) {
      return $retainedProfileValues[$participantNumber] ?? [];
    }
    $submittedValues = $this->getSubmittedParticipantValues($participantNumber);
    $profileValues = [];
    foreach ($this->getProfileFieldNames($participantNumber) as $name) {
      // Some fields are displayed along with a related field.
      foreach ([$name, "{$name}-provider_id", str_replace('phone-', 'phone_ext-', $name)] as $key) {
        if (array_key_exists($key, $submittedValues)) {
          $profileValues[$key] = $submittedValues[$key];
        }
      }
    }
    return $profileValues;
  }

  /**
   * Retain the submitted profile values for display once the registration is complete.
   *
   * @internal
   */
  protected function retainSubmittedProfileValues(): void {
    $profileValues = [];
    foreach ($this->getSubmittedParticipantNumbers() as $participantNumber) {
      $profileValues[$participantNumber] = $this->getSubmittedProfileValues($participantNumber);
    }
    $this->set('submittedProfileValues', $profileValues);
  }

  /**
   * Get the names of the fields in a participant's profiles.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @internal
   */
  private function getProfileFieldNames(int $participantNumber): array {
    $fieldNames = [];
    foreach ($this->getProfileIDs($participantNumber) as $profileID) {
      $fieldNames = array_merge($fieldNames, array_keys(CRM_Core_BAO_UFGroup::getFields($profileID, FALSE, CRM_Core_Action::ADD)));
    }
    return $fieldNames;
  }

  /**
   * Get the id of the payment made for this registration, if any.
   *
   * @internal
   */
  public function getFinancialTrxnID(): ?int {
    return $this->get('financialTrxnID');
  }

  /**
   * Get a value from the payment made for this registration.
   *
   * @internal
   *
   * @return mixed
   * @throws \CRM_Core_Exception
   */
  public function getFinancialTrxnValue(string $fieldName) {
    if ($this->isDefined('FinancialTrxn')) {
      return $this->lookup('FinancialTrxn', $fieldName);
    }
    $id = $this->getFinancialTrxnID();
    if ($id) {
      $this->define('FinancialTrxn', 'FinancialTrxn', ['id' => $id]);
      return $this->lookup('FinancialTrxn', $fieldName);
    }
    return NULL;
  }

  /**
   * Discard the card number, security code & expiry date from the session.
   *
   * The card type & last 4 digits are saved on the payment.
   *
   * @internal
   */
  protected function discardCardDetails(): void {
    $cardFields = ['credit_card_number', 'cvv2', 'credit_card_exp_date'];
    $data = &$this->controller->container();
    foreach ($data['values'] as &$pageValues) {
      if (is_array($pageValues)) {
        $pageValues = array_diff_key($pageValues, array_flip($cardFields));
      }
    }
    $params = $this->get('params');
    if (is_array($params[0] ?? NULL)) {
      $params[0] = array_diff_key($params[0], array_flip($cardFields));
      $this->set('params', $params);
    }
  }

  /**
   * Get a submitted value for a specific participant.
   *
   * @param string $fieldName
   * @param int $participantIndex
   *   0 for the primary participant (Register/Confirm/ThankYou), 1+ for an
   *   additional participant (the Nth AdditionalParticipant page).
   *
   * @return mixed|null
   */
  public function getSubmittedParticipantValue(string $fieldName, int $participantIndex = 0) {
    return $this->getSubmittedParticipantValues($participantIndex)[$fieldName] ?? NULL;
  }

  /**
   * Get all submitted values for a specific participant.
   *
   * @param int $participantIndex
   *   0 for the primary participant (Register/Confirm/ThankYou), 1+ for an
   *   additional participant (the Nth AdditionalParticipant page).
   *
   * @return array
   */
  protected function getSubmittedParticipantValues(int $participantIndex = 0): array {
    $pageName = $this->getParticipantPageName($participantIndex);
    if ($participantIndex !== 0 && $this->getName() === $pageName) {
      return $this->getSubmittedValues();
    }
    return $this->getAllSubmittedValues()[$pageName] ?? [];
  }

  /**
   * @return string
   * @throws \Random\RandomException
   */
  protected function getInvoiceID(): string {
    if (!$this->get('invoiceID')) {
      // generate and set an invoiceID for this transaction
      $this->set('invoiceID', bin2hex(random_bytes(16)));
    }
    return $this->get('invoiceID');
  }

  /**
   * Get the name of the wizard page a participant's values are submitted
   * on - 'Register' for the primary (0), 'Participant_N' for additional
   * participants - matching the keys setPriceSelectionFromUnfilteredMultiFormInput()
   * tags line items with via getAllSubmittedValues(), and what
   * controller->exportValues() expects as a page name.
   *
   * @param int $participantNumber
   *
   * @return string
   */
  private function getParticipantPageName(int $participantNumber): string {
    return $participantNumber === 0 ? 'Register' : 'Participant_' . $participantNumber;
  }

  /**
   * Get the status to register a participant with.
   *
   * @param int $participantNumber
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  protected function getParticipantStatusID(int $participantNumber): int {
    return $this->getWaitlistOrApprovalStatusID()
      ?? $this->getPendingStatusID($participantNumber)
      ?? CRM_Core_PseudoConstant::getKey('CRM_Event_DAO_Participant', 'status_id', 'Registered');
  }

  /**
   * Get the status to register a participant with if the event is full
   * (and has a waitlist) or requires approval - these take priority over
   * any other status.
   *
   * @return int|null
   */
  protected function getWaitlistOrApprovalStatusID(): ?int {
    if ($this->_allowWaitlist) {
      return CRM_Core_PseudoConstant::getKey('CRM_Event_DAO_Participant', 'status_id', 'On waitlist');
    }
    if ($this->_requireApproval) {
      return CRM_Core_PseudoConstant::getKey('CRM_Event_DAO_Participant', 'status_id', 'Awaiting approval');
    }
    return NULL;
  }

  /**
   * Get the status to register a participant with if their registration
   * is paid and the order has a non-zero total.
   *
   * The participant is saved before the payment is attempted, so they stay
   * pending until the payment completes the order, which updates them to
   * 'Registered'. If the payment fails they are not counted towards the
   * event's capacity.
   *
   * @param int $participantNumber
   *
   * @return int|null
   * @throws \CRM_Core_Exception
   */
  protected function getPendingStatusID(int $participantNumber): ?int {
    // Per historical behaviour - we do not put registrations to pending if
    // the event has a cost (for ANY of the participants). In theory a primary
    // participant with a cost of $0 would be pending if one of the later ones had
    // a cost. Unclear if this is by design or oversight.
    if (!$this->isPaidEvent() || $this->getOrder()->getTotalAmount() == 0) {
      return NULL;
    }
    $isPayLater = $this->getIsPayLaterForParticipant($participantNumber);
    return CRM_Core_PseudoConstant::getKey('CRM_Event_DAO_Participant', 'status_id', $isPayLater ? 'Pending from pay later' : 'Pending from incomplete transaction');
  }

  /**
   * Is this participant's registration being processed as pay-later.
   *
   * @param int $participantNumber
   *
   * @return bool
   */
  protected function getIsPayLaterForParticipant(int $participantNumber): bool {
    if ($this->_allowWaitlist || $this->_requireApproval) {
      return FALSE;
    }
    if ($this->isShowPaymentOnConfirm()) {
      return $this->isPayLater();
    }
    return (bool) ($this->_params[$participantNumber]['is_pay_later'] ?? FALSE);
  }

  /**
   * Get the id of an existing participant row to update for this slot,
   * rather than creating a new one - set via Register.php/
   * AdditionalParticipant.php when re-walking an already-confirmed
   * registration (back button etc), or when the caller otherwise submitted
   * an explicit participant_id for this slot.
   *
   * @param int $participantNumber
   *
   * @return int|null
   */
  protected function getExistingParticipantID(int $participantNumber): ?int {
    return $this->_params[$participantNumber]['participant_id'] ?? NULL;
  }

  /**
   * Get the id of the primary registrant, for an additional participant's
   * registered_by_id - set once the primary has been created, before any
   * additional participant is processed.
   *
   * @param int $participantNumber
   *
   * @return int|null
   */
  protected function getRegisteredByID(int $participantNumber): ?int {
    return $participantNumber === 0 ? NULL : $this->getPrimaryParticipantID();
  }

  /**
   * Get the role to register a participant with.
   *
   * @param int $participantNumber
   *
   * @return int
   */
  protected function getRoleID(int $participantNumber): int {
    return $this->getSubmittedParticipantValue('participant_role', $participantNumber)
      ?: $this->getEventValue('default_role_id')
      ?: CRM_Event_BAO_Participant::getDefaultRoleID();
  }

  /**
   * Get the campaign to record against a participant (and their contribution).
   *
   * Priority is given to any submitted value, then to a value passed in the url,
   * then to the event default.
   *
   * @param int $participantNumber
   *
   * @return int|null
   */
  public function getCampaignID(int $participantNumber): ?int {
    $submittedValues = $this->getSubmittedParticipantValues($participantNumber);
    if (array_key_exists('participant_campaign_id', $submittedValues)) {
      return $submittedValues['participant_campaign_id'];
    }
    if ($this->get('campID')) {
      return $this->get('campID');
    }
    $campaignIDFromUrl = CRM_Utils_Request::retrieve('campID', 'Positive', $this);
    if ($campaignIDFromUrl) {
      if (CRM_Core_DAO::getFieldValue('CRM_Campaign_DAO_Campaign', $campaignIDFromUrl)) {
        return $campaignIDFromUrl;
      }
      $this->set('campID', NULL);
    }
    return $this->getEventValue('campaign_id');
  }

  /**
   * Get the source to record against a participant.
   *
   * 'participant_source' is an importable Participant field, so a site can
   * add it to the registration profile and let registrants fill it in
   * themselves - that submission takes precedence. Otherwise this falls
   * back to the same system-generated description for every participant.
   *
   * @param int $participantNumber
   *
   * @return string
   */
  public function getSource(int $participantNumber): string {
    return $this->getSubmittedParticipantValue('participant_source', $participantNumber)
      ?: ts('Online Event Registration: %1', [1 => $this->getEventValue('title')]);
  }

  /**
   * Check if event is valid.
   *
   * @todo - combine this with CRM_Event_BAO_Event::validRegistrationRequest
   * (probably extract relevant values here & call that with them & handle bounces & redirects here -as
   * those belong in the form layer)
   *
   */
  protected function checkValidEvent(): void {
    foreach (CRM_Event_BAO_Participant::validateEvent($this->getEventID()) as $error) {
      CRM_Core_Error::statusBounce(
        $error,
        $this->_values['event']['is_active'] ? $this->getInfoPageUrl() : CRM_Utils_System::url('civicrm/event/list', FALSE, NULL, FALSE, TRUE),
      );
    }
  }

  /**
   * Process Registration of free event.
   *
   * @param array $params
   *   Form values.
   *
   * @throws \CRM_Core_Exception
   */
  public function processRegistration($params) {
    // CRM-4320, lets build array of cancelled additional participant ids
    // those are drop or skip by primary at the time of confirmation.
    // get all in and then unset those are confirmed.
    $cancelledIds = $this->_additionalParticipantIds;

    $registerByID = NULL;
    foreach ($params as $key => $value) {
      if ($value != 'skip') {

        // setting register by Id and unset contactId.
        if (empty($value['is_primary'])) {
          $contactID = NULL;
          $registerByID = $this->getPrimaryParticipantID();
        }
        elseif (!empty($value['contact_id'])) {
          $contactID = $value['contact_id'];
        }
        else {
          $contactID = $this->getContactID();
        }

        $contactID = $this->saveContact($contactID, $key);

        $participantNum = $key;
        $participantRecord = $value;
        // add participant record
        $participantID = $this->addParticipant($contactID, $participantNum);

        if (!empty($participantRecord['is_primary'])) {
          // CRM-10032
          $this->_participantId = $participantID;

          if ($this->getParticipantValue('status_id.class') === 'Pending') {
            $this->_allowConfirmation = TRUE;
          }
          $participantRecord['participantID'] = $participantID;
          $this->set('primaryParticipant', $participantRecord);
        }

        $this->createCMSUser($participantNum, $contactID);

        //lets get additional participant id to cancel.
        if ($this->_allowConfirmation && is_array($cancelledIds)) {
          $additionalId = $value['participant_id'] ?? NULL;
          if ($additionalId && $key = array_search($additionalId, $cancelledIds)) {
            unset($cancelledIds[$key]);
          }
        }
      }
    }

    // update status and send mail to cancelled additional participants, CRM-4320
    if ($this->_allowConfirmation && is_array($cancelledIds) && !empty($cancelledIds)) {
      $cancelledId = array_search('Cancelled',
        CRM_Event_PseudoConstant::participantStatus(NULL, "class = 'Negative'")
      );
      CRM_Event_BAO_Participant::transitionParticipants($cancelledIds, $cancelledId);
    }
    $this->set('participantIDs', $this->_participantIDS);

    if (!$this->isPaidEvent() || $this->getPaymentProcessorObject()->supports('noReturn')
    ) {
      // Send mail Confirmation/Receipt.
      $this->sendMails($params);
    }
  }

  /**
   * Send Mail to participants.
   *
   * @throws \CRM_Core_Exception
   */
  private function sendMails($params) {
    $isTest = $this->isTest();

    //lets carry all participant params w/ values.
    foreach ($this->_participantIDS as $participantNum => $participantID) {
      //carry the participant submitted values.
      $this->_values['params'][$participantID] = $params[$participantNum];
    }

    //lets send  mails to all with meanigful text, CRM-4320.
    $this->assign('isRequireApproval', $this->_requireApproval);

    foreach ($this->_participantIDS as $participantID) {
      // Send Confirmation mail to Primary & additional Participants if exists
      CRM_Event_BAO_Event::sendMail(NULL, $this->_values, $participantID, $isTest);
    }
  }

  /**
   * Get redirect URL to send folks back to event info page is registration not available.
   *
   * @return string
   */
  private function getInfoPageUrl(): string {
    return CRM_Utils_System::url('civicrm/event/info', 'reset=1&id=' . $this->getEventID(),
      FALSE, NULL, FALSE, TRUE
    );
  }

  /**
   * Get the discount ID.
   *
   * @return int|null
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @noinspection PhpUnhandledExceptionInspection
   * @noinspection PhpDocMissingThrowsInspection
   */
  protected function getDiscountID(): ?int {
    $id = CRM_Core_BAO_Discount::findSet($this->getEventID(), 'civicrm_event');
    return $id ?: NULL;
  }

  /**
   * This function sets the default values for the form in edit/view mode.
   *
   * @return array
   */
  protected function setFeeDefaults(): array {
    $defaults = [];
    $billingLocationTypeID = CRM_Core_BAO_LocationType::getBilling();
    $participantID = $this->getParticipantID($this->getParticipantIndex());

    if ($participantID) {
      $ids = [];
      $params = ['id' => $participantID];

      CRM_Event_BAO_Participant::getValues($params, $defaults, $ids);
      $defaults += $defaults[$participantID];
      unset($defaults[$participantID]);
      if ($this->_action == CRM_Core_Action::UPDATE) {
        $this->assign('fee_amount', $defaults['fee_amount'] ?? NULL);
        $this->assign('fee_level', $defaults['fee_level'] ?? NULL);
      }
    }

    if ($this->_mode) {
      $config = CRM_Core_Config::singleton();
      // set default country from config if no country set
      if (empty($defaults["billing_country_id-{$billingLocationTypeID}"])) {
        $defaults["billing_country_id-{$billingLocationTypeID}"] = $config->defaultContactCountry;
      }

      if (empty($defaults["billing_state_province_id-{$billingLocationTypeID}"])) {
        $defaults["billing_state_province_id-{$billingLocationTypeID}"] = $config->defaultContactStateProvince;
      }

      $billingDefaults = $this->getProfileDefaults('Billing', $this->getContactID());
      $defaults = array_merge($defaults, $billingDefaults);
    }

    $discountId = $this->getDiscountID();

    if ($discountId) {
      $priceSetId = CRM_Core_DAO::getFieldValue('CRM_Core_BAO_Discount', $discountId, 'price_set_id');
    }
    else {
      $priceSetId = CRM_Price_BAO_PriceSet::getFor('civicrm_event', $this->_eventId);
    }

    if (($this->_action == CRM_Core_Action::ADD) && $this->getEventID() && $discountId) {
      // this case is for add mode, where we show discount automatically
      $defaults['discount_id'] = $discountId;
    }

    if ($priceSetId) {
      // get price set default values, CRM-4090
      $priceSetValues = $this->setDefaultPriceSet($participantID, $this->getEventID());
      if (!empty($priceSetValues)) {
        $defaults = array_merge($defaults, $priceSetValues);
      }

      if ($this->_action == CRM_Core_Action::ADD && !empty($this->_priceSet['fields'])) {
        foreach ($this->_priceSet['fields'] as $key => $val) {
          foreach ($val['options'] as $keys => $values) {
            if ($values['is_default']) {
              // Front-end registration forms never preselect a full option.
              if (!empty($values['is_full'])) {
                continue;
              }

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

      $this->assign('totalAmount', $defaults['fee_amount'] ?? NULL);
      if ($this->_action == CRM_Core_Action::UPDATE) {
        $fee_level = $defaults['fee_level'];
        CRM_Event_BAO_Participant::fixEventLevel($fee_level);
        $this->assign('fee_level', $fee_level);
        $this->assign('fee_amount', $defaults['fee_amount'] ?? NULL);
      }
    }

    //CRM-4453
    if (!empty($defaults['participant_fee_currency'])) {
      $this->assign('fee_currency', $defaults['participant_fee_currency']);
      $this->assign('currency', $defaults['participant_fee_currency']);
    }

    $defaults['contribution_status_id'] = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed');
    return $defaults;
  }

  /**
   * This function sets the default values for price set.
   *
   * @param int $participantID
   * @param int $eventID
   * @param bool $includeQtyZero
   *
   * @return array
   */
  private function setDefaultPriceSet($participantID, $eventID = NULL, $includeQtyZero = TRUE) {
    $defaults = [];
    if (!$eventID && $participantID) {
      $eventID = CRM_Core_DAO::getFieldValue('CRM_Event_DAO_Participant', $participantID, 'event_id');
    }
    if (!$participantID || !$eventID) {
      return $defaults;
    }

    // get price set ID.
    $priceSetID = CRM_Price_BAO_PriceSet::getFor('civicrm_event', $eventID);
    if (!$priceSetID) {
      return $defaults;
    }

    // use line items for setdefault price set fields, CRM-4090
    $lineItems[$participantID] = CRM_Price_BAO_LineItem::getLineItems($participantID, 'participant', FALSE, $includeQtyZero);

    if (is_array($lineItems[$participantID]) &&
      !CRM_Utils_System::isNull($lineItems[$participantID])
    ) {

      $priceFields = $htmlTypes = $optionValues = [];
      foreach ($lineItems[$participantID] as $lineId => $items) {
        $priceFieldId = $items['price_field_id'] ?? NULL;
        $priceOptionId = $items['price_field_value_id'] ?? NULL;
        if ($priceFieldId && $priceOptionId) {
          $priceFields[$priceFieldId][] = $priceOptionId;
        }
      }

      if (empty($priceFields)) {
        return $defaults;
      }

      // get all price set field html types.
      $sql = '
SELECT  id, html_type
  FROM  civicrm_price_field
 WHERE  id IN (' . implode(',', array_keys($priceFields)) . ')';
      $fieldDAO = CRM_Core_DAO::executeQuery($sql);
      while ($fieldDAO->fetch()) {
        $htmlTypes[$fieldDAO->id] = $fieldDAO->html_type;
      }

      foreach ($lineItems[$participantID] as $lineId => $items) {
        $fieldId = $items['price_field_id'];
        $htmlType = $htmlTypes[$fieldId] ?? NULL;
        if (!$htmlType) {
          continue;
        }

        if ($htmlType == 'Text') {
          $defaults["price_{$fieldId}"] = $items['qty'];
        }
        else {
          $fieldOptValues = $priceFields[$fieldId] ?? NULL;
          if (!is_array($fieldOptValues)) {
            continue;
          }

          foreach ($fieldOptValues as $optionId) {
            if ($htmlType == 'CheckBox') {
              $defaults["price_{$fieldId}"][$optionId] = TRUE;
            }
            else {
              $defaults["price_{$fieldId}"] = $optionId;
              break;
            }
          }
        }
      }
    }

    return $defaults;
  }

  /**
   * Get the price set ID for the event.
   *
   * @return int|null
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @noinspection PhpUnhandledExceptionInspection
   * @noinspection PhpDocMissingThrowsInspection
   */
  public function getPriceSetID(): ?int {
    // Once chosen, the price set stays the same for the rest of the registration.
    $this->_priceSetId ??= $this->get('priceSetId');
    if ($this->_priceSetId === NULL) {
      if ($this->getDiscountID()) {
        $this->_priceSetId = (int) CRM_Core_DAO::getFieldValue('CRM_Core_BAO_Discount', $this->getDiscountID(), 'price_set_id');
      }
      else {
        $this->_priceSetId = (int) CRM_Price_BAO_PriceSet::getFor('civicrm_event', $this->getEventID());
      }
      $this->set('priceSetId', $this->_priceSetId);
    }
    return $this->_priceSetId ?: NULL;
  }

  /**
   * Is the price set quick config.
   *
   * @return bool
   */
  public function isQuickConfig(): bool {
    return $this->getPriceSetID() && CRM_Price_BAO_PriceSet::isQuickConfig($this->getPriceSetID());
  }

  /**
   * Get the currency for the form.
   *
   * Rather historic - might have unneeded stuff
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  public function getCurrency() {
    $currency = $this->getEventValue('currency');
    if (empty($currency)) {
      // Is this valid? It comes from previously shared code.
      $currency = CRM_Utils_Request::retrieveValue('currency', 'String');
    }
    if (empty($currency)) {
      $currency = \Civi::settings()->get('defaultCurrency');
    }
    return $currency;
  }

  /**
   * Build the radio/text form elements for the amount field
   *
   * @internal function is not currently called by any extentions in our civi
   * 'universe' and is not supported for such use. Signature has changed & will
   * change again.
   *
   * @throws \CRM_Core_Exception
   */
  protected function buildAmount(): void {
    $form = $this;
    $feeFields = $this->getPriceFieldMetaData();

    //reset required if participant is skipped.
    $button = substr($form->controller->getButtonName(), -4);

    // This is probably not required now - normally loaded from event ....
    $form->add('hidden', 'priceSetId', $this->getPriceSetID());

    // CRM-14492 Admin price fields should show up on event registration if user has 'administer CiviCRM' permissions
    $adminFieldVisible = CRM_Core_Permission::check('administer CiviCRM data');
    $hideAdminValues = !CRM_Core_Permission::check('edit event participants');

    foreach ($feeFields as $field) {
      // public AND admin visibility fields are included for back-office registration and back-office change selections
      if (($field['visibility'] ?? NULL) === 'public' ||
        (($field['visibility'] ?? NULL) === 'admin' && $adminFieldVisible == TRUE)
      ) {
        $fieldId = $field['id'];
        $elementName = 'price_' . $fieldId;

        $isRequire = $field['is_required'] ?? NULL;
        if ($button === 'skip') {
          $isRequire = FALSE;
        }

        //user might modified w/ hook.
        $options = $field['options'] ?? NULL;

        if (!is_array($options)) {
          continue;
        }
        if ($hideAdminValues) {
          $publicVisibilityID = CRM_Price_BAO_PriceField::getVisibilityOptionID('public');
          $adminVisibilityID = CRM_Price_BAO_PriceField::getVisibilityOptionID('admin');

          foreach ($options as $key => $currentOption) {
            $optionVisibility = $currentOption['visibility_id'] ?? $publicVisibilityID;
            if ($optionVisibility == $adminVisibilityID) {
              unset($options[$key]);
            }
          }
        }

        $optionFullIds = $this->getOptionFullPriceFieldValues($field);

        //soft suppress required rule when option is full.
        if (!empty($optionFullIds) && (count($options) == count($optionFullIds))) {
          $isRequire = FALSE;
        }
        foreach ($options as $option) {
          $options[$option['id']]['is_full'] = $this->getIsOptionFull($option);
        }
        if (!empty($options)) {
          //build the element.
          CRM_Price_BAO_PriceField::addQuickFormElement($form,
            $elementName,
            $fieldId,
            FALSE,
            $isRequire,
            NULL,
            $options,
            $optionFullIds
          );
        }
      }
    }
  }

  /**
   * Is there a price field value configured with a maximum value.
   *
   * If so there will need to be a check to ensure the number used does not
   * exceed it.
   *
   * @return bool
   */
  protected function isMaxValueValidationRequired(): bool {
    foreach ($this->getPriceFieldMetaData() as $field) {
      foreach ($field['options'] as $priceValueOption) {
        if ($priceValueOption['max_value']) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Is this event configured to show the payment processors on the confirmation form?
   *
   * @return bool
   */
  protected function isShowPaymentOnConfirm(): bool {
    $showPaymentOnConfirm = (
      in_array($this->getEventID(), \Civi::settings()->get('event_show_payment_on_confirm')) ||
      in_array('all', \Civi::settings()->get('event_show_payment_on_confirm')) ||
      (in_array('multiparticipant', \Civi::settings()->get('event_show_payment_on_confirm')) && $this->getEventValue('is_multiple_registrations'))
    );

    return $showPaymentOnConfirm;
  }

  /**
   * Is this registration being processed as pay-later.
   *
   * Computed from the event's pay-later configuration and the resolved
   * payment_processor_id - always FALSE for a non-monetary event, since
   * payment_processor_id is never submitted there and the event's
   * is_pay_later flag can be left stale if the event was made free after
   * being monetary.
   *
   * @return bool
   */
  public function isPayLater(): bool {
    return $this->isPaidEvent() && $this->getEventValue('is_pay_later') && empty($this->getSubmittedValue('payment_processor_id'));
  }

  /**
   * @return bool
   * @throws \CRM_Core_Exception
   */
  protected function isPaidEvent(): bool {
    $isPaid = $this->getEventValue('is_monetary');
    if ($isPaid && !$this->getPriceFieldMetaData()) {
      CRM_Core_Error::statusBounce(ts("Click <a href='%1'>CiviEvent >> Manage Event >> Configure >> Event Fees</a> to configure the Fee Level(s) or Price Set for this event.", [1 => CRM_Utils_System::url('civicrm/event/manage/fee', 'reset=1&action=update&id=' . $this->_eventId)]), $this->getInfoPageUrl(), ts('No Fee Level(s) or Price Set is configured for this event.'));
    }
    return $isPaid;
  }

  /**
   * Get the line items for the whole order - including additional participants.
   *
   * @api Supported for external use.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getLineItems(): array {
    if (!isset($this->lineItems)) {
      $this->lineItems = [];
      if ($this->getPriceSetID()) {
        $this->resetOrder();
        $this->lineItems = $this->getOrder()->getLineItems();
      }
    }
    return $this->lineItems;
  }

  /**
   * Get the total amount for the order, computed from the actual submitted
   * price selection.
   *
   * Events with no price set at all (getPriceSetID() returns NULL) have
   * nothing to total and return 0.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  protected function getOrderTotalAmount(): float {
    if (!$this->getPriceSetID()) {
      return 0;
    }
    return $this->getOrder()->getTotalAmount();
  }

  /**
   * Get the total tax amount for the order, computed from the actual submitted
   * price selection.
   *
   * Events with no price set at all (getPriceSetID() returns NULL) have
   * nothing to total and return 0.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  protected function getOrderTotalTaxAmount(): float {
    if (!$this->getPriceSetID()) {
      return 0;
    }
    return $this->getOrder()->getTotalTaxAmount();
  }

}
