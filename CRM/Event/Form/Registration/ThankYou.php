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
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
use Civi\Api4\PCPBlock;

/**
 * This class generates form components for processing Event
 */
class CRM_Event_Form_Registration_ThankYou extends CRM_Event_Form_Registration {
  use CRM_Contribute_Form_ContributeFormTrait;

  /**
   * Get id of the contribution covering this registration.
   *
   * The trait's own stub otherwise takes precedence over the parent
   * class's implementation, since traits are resolved before inheritance.
   *
   * @return int|null
   */
  public function getContributionID(): ?int {
    return parent::getContributionID();
  }

  /**
   * Get id of the contribution page being acted on.
   *
   * Event registrations are not made through a contribution page. This
   * overrides the trait's stub, which throws.
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @return int|null
   */
  public function getContributionPageID(): ?int {
    return NULL;
  }

  /**
   * Get id of the recurring contribution being acted on.
   *
   * Event registrations do not create recurring contributions. This
   * overrides the trait's stub, which throws.
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @return int|null
   */
  public function getContributionRecurID(): ?int {
    return NULL;
  }

  /**
   * Get id of the pledge block being acted on.
   *
   * Events do not have pledge blocks. This overrides the trait's stub,
   * which throws.
   *
   * @api This function will not change in a minor release and is supported for
   * use outside of core. This annotation / external support for properties
   * is only given where there is specific test cover.
   *
   * @return int|null
   */
  public function getPledgeBlockID(): ?int {
    return NULL;
  }

  /**
   * Set variables up before form is built.
   *
   * @throws \CRM_Core_Exception
   */
  public function preProcess(): void {
    CRM_Contribute_BAO_Contribution_Utils::overrideDefaultCurrency(['currency' => $this->getCurrency()]);
    if (!$this->getEventValue('is_public')) {
      CRM_Utils_System::setNoRobotsFlag();
    }
    $this->setTitle($this->getEventValue('thankyou_title'));
  }

  /**
   * Get the payment processor selected for the registration.
   *
   * @throws \CRM_Core_Exception
   */
  protected function getPaymentProcessorObject(): CRM_Core_Payment {
    $paymentProcessorID = $this->getSelectedPaymentProcessorID();
    if (!$paymentProcessorID) {
      return new CRM_Core_Payment_Manual();
    }
    return CRM_Financial_BAO_PaymentProcessor::getPayment($paymentProcessorID, $this->isTest() ? 'test' : 'live')['object'];
  }

  /**
   * Get the id of the payment processor selected for the registration - 0 for pay later or none.
   *
   * @internal
   */
  private function getSelectedPaymentProcessorID(): int {
    return (int) ($this->get('paymentProcessorID') ?? $this->getSubmittedValue('payment_processor_id'));
  }

  /**
   * Is this a test registration.
   *
   * The registration has been made, so this comes from the participant
   * rather than the action the wizard was started with.
   *
   * @throws \CRM_Core_Exception
   */
  public function isTest(): bool {
    return (bool) $this->getParticipantValue('is_test');
  }

  /**
   * Overwrite action, since we are only showing elements in frozen mode
   * no help display needed
   *
   * @throws \CRM_Core_Exception
   */
  public function getAction(): int {
    if ($this->isTest()) {
      return CRM_Core_Action::VIEW | CRM_Core_Action::PREVIEW;
    }

    return CRM_Core_Action::VIEW;
  }

  /**
   * Build the form object.
   *
   * @throws \CRM_Core_Exception
   */
  public function buildQuickForm(): void {
    // The event. The title & date keys are those used by EventInfoBlock.tpl, which is shared with the Confirm page.
    $this->assign('eventInfo', [
      'id' => $this->getEventID(),
      'event_title' => $this->getEventValue('title'),
      'event_start_date' => $this->getEventValue('start_date'),
      'event_end_date' => $this->getEventValue('end_date'),
      'is_map' => $this->getEventValue('is_map'),
      'thankyou_text' => $this->getEventValue('thankyou_text'),
      'thankyou_footer_text' => $this->getEventValue('thankyou_footer_text'),
      'fee_label' => $this->getEventValue('fee_label'),
      'is_pay_later' => $this->getEventValue('is_pay_later'),
      'pay_later_receipt' => $this->getEventValue('pay_later_receipt'),
      'is_email_confirm' => $this->getEventValue('is_email_confirm'),
      'is_show_calendar_links' => $this->getEventValue('is_show_calendar_links'),
      'is_share' => $this->getEventValue('is_share'),
    ]);
    $this->assign('displayRecent', FALSE);
    $this->assign('iCal', CRM_Event_BAO_Event::getICalLinks($this->getEventID()));
    $this->assign('isShowICalIconsInline', TRUE);
    $this->assign('isShowLocation', $this->getEventValue('is_show_location'));
    $this->assign('location', CRM_Core_BAO_Location::getValues(['entity_id' => $this->getEventID(), 'entity_table' => 'civicrm_event'], TRUE));
    $this->assign('pcpLink', $this->getPCPBlockID() ? CRM_Utils_System::url('civicrm/contribute/campaign', 'action=add&reset=1&pageId=' . $this->getEventID() . '&component=event') : NULL);
    $this->assign('pcpLinkText', $this->getPCPBlockID() ? $this->getPCPBlockValue('link_text') : NULL);
    $this->assign('extensionHtml', []);

    // The participants.
    $email = $this->getEmail();
    $this->assign('email', $email);
    $participantStatus = $this->getParticipantValue('status_id:name');
    $this->assign('isOnWaitlist', $participantStatus === 'On waitlist');
    $this->assign('isRequireApproval', $participantStatus === 'Awaiting approval');
    $this->assign('participantIDs', $this->getParticipantIDs());
    $this->assign('participantInfo', $this->getAdditionalParticipantNames());
    $this->assignProfiles();

    // The fees and payment.
    $isPaidEvent = $this->isPaidEvent();
    $this->assign('paidEvent', $isPaidEvent);
    $this->assign('currency', $this->getCurrency());
    $this->assign('currencyID', $this->getCurrency());
    $this->assign('eventConfirmText', $isPaidEvent ? $this->getPaymentProcessorObject()->getText('eventConfirmText', []) : '');
    $this->assign('eventConfirmEmailText', ($email && $isPaidEvent) ? $this->getPaymentProcessorObject()->getText('eventConfirmEmailText', ['email' => $email]) : '');
    $this->assign('is_pay_later', (bool) $this->getContributionValue('is_pay_later'));

    $totalAmount = 0;
    $lineItems = [];
    if ($this->hasOrder()) {
      $order = $this->getOrder();
      $order->setExistingContributionID($this->getContributionID());
      $lineItems = $order->getLineItems();
      $totalAmount = $order->getTotalAmount();

      if ($lineItems && !$this->isQuickConfig()) {
        $this->assign('lineItem', [$order->getPriceSetID() => $lineItems]);
      }
      if (\Civi::settings()->get('invoicing')) {
        $this->assign('taxTerm', \Civi::settings()->get('tax_term'));
        $this->assign('totalTaxAmount', $order->getTotalTaxAmount());
      }
    }
    $this->assign('participantAmounts', $this->isQuickConfig() ? $this->getParticipantAmounts($lineItems) : []);
    $this->assign('pricesetFieldsCount', CRM_Price_BAO_PriceSet::getPricesetCount($this->getPriceSetID()));
    $this->assign('totalAmount', $totalAmount);
    $this->assign('isAmountzero', $totalAmount <= 0);
    $hookDiscount = $this->get('hookDiscount');
    if ($hookDiscount) {
      $this->assign('hookDiscount', $hookDiscount);
    }

    $this->assign('amount', $this->getContributionValue('total_amount'));
    $this->assign('amount_level', $this->getContributionValue('amount_level'));
    $this->assign('receive_date', $this->getContributionValue('contribution_status_id:name') === 'Completed' ? $this->getContributionValue('receive_date') : NULL);
    $this->assign('trxn_id', $this->getContributionValue('trxn_id'));
    $this->assign('billingName', $this->getContributionValue('address_id.name'));
    $this->assign('address', $this->getBillingAddress());
    $panTruncation = $this->getFinancialTrxnValue('pan_truncation');
    $this->assign('credit_card_type', $this->getFinancialTrxnValue('card_type_id:label'));
    $this->assign('credit_card_number', $panTruncation ? '************' . $panTruncation : NULL);

    $this->freeze();
    $this->completeRegistration();
  }

  /**
   * Mark the registration as complete, keeping only what this page needs to be displayed again.
   *
   * Everything else the registration put in the session, including any
   * payment details, is discarded. The registration controller then only
   * displays this page.
   *
   * @throws \CRM_Core_Exception
   */
  private function completeRegistration(): void {
    $profileValues = [];
    foreach (array_keys($this->getParticipantIDs()) as $participantNumber) {
      $profileValues[$participantNumber] = $this->getSubmittedProfileValues($participantNumber);
    }
    $retainedValues = [
      'id' => $this->getEventID(),
      'participantIDs' => $this->getParticipantIDs(),
      'contributionID' => $this->getContributionID(),
      'financialTrxnID' => $this->getFinancialTrxnID(),
      'priceSetId' => (int) $this->getPriceSetID(),
      'paymentProcessorID' => $this->getSelectedPaymentProcessorID(),
      'hookDiscount' => $this->get('hookDiscount'),
      'submittedProfileValues' => $profileValues,
    ];
    $validPages = $this->controller->container()['valid'] ?? [];

    $this->controller->reset();

    $data = &$this->controller->container();
    $data['valid'] = $validPages;
    foreach ($retainedValues as $name => $value) {
      $this->set($name, $value);
    }
    $this->set('registrationComplete', TRUE);
  }

  /**
   * Get the email address the confirmation is sent to.
   *
   * This is the submitted email, as in CRM_Event_BAO_Event::sendMail(), or
   * the primary participant's primary email.
   *
   * @throws \CRM_Core_Exception
   *
   * @internal
   */
  private function getEmail(): ?string {
    return CRM_Utils_Array::valueByRegexKey('/^email-/', $this->getSubmittedProfileValues(0))
      ?: $this->getParticipantValue('contact_id.email_primary.email');
  }

  /**
   * Assign the submitted profile values of each participant, for DisplayProfile.tpl.
   *
   * @throws \CRM_Core_Exception
   */
  private function assignProfiles(): void {
    $participantProfiles = [];
    foreach (array_keys($this->getParticipantIDs()) as $index => $participantNumber) {
      // Participants are numbered from 1 for display.
      $participantProfiles[$index + 1] = $this->getParticipantProfiles($participantNumber);
    }
    $participantProfiles = array_filter($participantProfiles);
    $this->assign('primaryParticipantProfile', $participantProfiles[1] ?? []);
    unset($participantProfiles[1]);
    $this->assign('addParticipantProfile', $participantProfiles);
  }

  /**
   * Get the display values & titles of a participant's profiles.
   *
   * @param int $participantNumber
   *   0 for the primary participant, 1+ for an additional participant.
   *
   * @return array
   *   Keyed CustomPre, CustomPreGroupTitle, CustomPost & CustomPostGroupTitle,
   *   prefixed with 'additional' for an additional participant.
   *
   * @throws \CRM_Core_Exception
   */
  private function getParticipantProfiles(int $participantNumber): array {
    $prefix = $participantNumber ? 'additional' : '';
    $submittedValues = $this->getSubmittedProfileValues($participantNumber);
    $profiles = [];
    $preProfileID = $this->getPreProfileID($participantNumber);
    if ($preProfileID) {
      $groupTitle = $values = [];
      CRM_Event_BAO_Event::displayProfile($submittedValues, $preProfileID, $groupTitle, $values);
      if ($values) {
        $profiles[$prefix . 'CustomPre'] = $values;
      }
      $profiles[$prefix . 'CustomPreGroupTitle'] = $groupTitle['groupTitle'] ?? NULL;
    }
    foreach ($this->getPostProfileIDs($participantNumber) as $profileID) {
      $groupTitle = $values = [];
      CRM_Event_BAO_Event::displayProfile($submittedValues, $profileID, $groupTitle, $values);
      $profiles[$prefix . 'CustomPost'][$profileID] = $values;
      $profiles[$prefix . 'CustomPostGroupTitle'][$profileID] = $groupTitle;
    }
    return $profiles;
  }

  /**
   * Get the formatted billing address saved on the contribution.
   *
   * @throws \CRM_Core_Exception
   *
   * @internal
   */
  private function getBillingAddress(): string {
    if (!$this->getContributionValue('address_id')) {
      return '';
    }
    return (string) CRM_Utils_Address::format([
      'street_address' => $this->getContributionValue('address_id.street_address'),
      'city' => $this->getContributionValue('address_id.city'),
      'postal_code' => $this->getContributionValue('address_id.postal_code'),
      'state_province' => $this->getContributionValue('address_id.state_province_id:abbr'),
      'state_province_name' => $this->getContributionValue('address_id.state_province_id:label'),
      'country' => $this->getContributionValue('address_id.country_id:abbr'),
    ]);
  }

  /**
   * Get the amount and label of each line item, for a quick config price set.
   *
   * The label includes the participant's name when there is more than one participant.
   *
   * @throws \CRM_Core_Exception
   *
   * @internal
   */
  private function getParticipantAmounts(array $lineItems): array {
    $participantNames = [];
    if (count($this->getParticipantIDs()) > 1) {
      foreach ($this->getParticipantIDs() as $index => $participantID) {
        $participantNames[$participantID] = $this->getParticipantValue('contact_id.display_name', $index);
      }
    }
    $amounts = [];
    foreach ($lineItems as $lineItem) {
      $participantName = ($lineItem['entity_table'] ?? NULL) === 'civicrm_participant' ? ($participantNames[$lineItem['entity_id']] ?? NULL) : NULL;
      $amounts[] = [
        'amount' => $lineItem['line_total'] + ($lineItem['tax_amount'] ?? 0),
        'label' => $participantName ? $lineItem['label'] . ' - ' . $participantName : $lineItem['label'],
      ];
    }
    return $amounts;
  }

  /**
   * Get the email, or failing that the name, of each additional participant.
   *
   * @throws \CRM_Core_Exception
   *
   * @internal
   */
  private function getAdditionalParticipantNames(): array {
    $names = [];
    foreach (array_keys(array_diff_key($this->getParticipantIDs(), [0 => TRUE])) as $index) {
      $names[] = $this->getParticipantValue('contact_id.email_primary.email', $index) ?: $this->getParticipantValue('contact_id.display_name', $index);
    }
    return $names;
  }

  /**
   * Process the form submission.
   *
   *
   * @return void
   */
  public function postProcess(): void {
  }

  /**
   * Return a descriptive name for the page, used in wizard header
   *
   * @return string
   */
  public function getTitle(): string {
    return ts('Thank You Page');
  }

  /**
   * @return int|null
   * @throws \CRM_Core_Exception
   */
  public function getPCPBlockID(): ?int {
    if (!$this->isDefined('PCPBlock')) {
      $pcpBlock = PCPBlock::get(FALSE)
        ->addWhere('entity_table', '=', 'civicrm_event')
        ->addWhere('entity_id', '=', $this->getEventID())
        ->addWhere('is_active', '=', TRUE)
        ->execute()->first();
      if (!$pcpBlock) {
        return NULL;
      }
      $this->define('PCPBlock', 'PCPBlock', $pcpBlock);
    }
    return $this->lookup('PCPBlock', 'id');
  }

  /**
   * Get a PCP Block value.
   *
   * @return mixed|null
   * @throws \CRM_Core_Exception
   * @todo - this should probably be on a trait & made public like similar getValue functions.
   */
  protected function getPCPBlockValue(string $value) {
    if (!$this->getPCPBlockID()) {
      return NULL;
    }
    return $this->lookup('PCPBlock', $value);
  }

}
