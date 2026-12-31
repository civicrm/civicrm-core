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
   * @return void
   * @throws \CRM_Core_Exception
   */
  public function preProcess(): void {
    parent::preProcess();
    $this->_params = $this->get('params');

    CRM_Event_Form_Registration_Confirm::assignProfiles($this);

    $this->setTitle($this->getEventValue('thankyou_title'));
  }

  /**
   * Overwrite action, since we are only showing elements in frozen mode
   * no help display needed
   *
   * @return int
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
   * @return void
   * @throws \CRM_Core_Exception
   */
  public function buildQuickForm() {
    // Assign the email address from a contact id lookup as in CRM_Event_BAO_Event->sendMail()
    $primaryContactId = $this->getParticipantValue('contact_id');
    $email = NULL;
    if ($primaryContactId) {
      $email = CRM_Utils_Array::valueByRegexKey('/^email-/', current($this->_params));
      if (!$email) {
        $email = CRM_Contact_BAO_Contact::getPrimaryEmail($primaryContactId);
      }
    }
    $this->assign('email', $email ?? NULL);
    $this->assign('eventConfirmText', $this->isPaidEvent() ? $this->getPaymentProcessorObject()->getText('eventConfirmText', []) : '');
    $this->assign('eventConfirmEmailText', ($email && $this->isPaidEvent()) ? $this->getPaymentProcessorObject()->getText('eventConfirmEmailText', ['email' => $email]) : '');

    $this->assign('billingName', $this->getContributionValue('address_id.name'));
    $this->assign('address', $this->getBillingAddress());
    $panTruncation = $this->getFinancialTrxnValue('pan_truncation');
    $this->assign('credit_card_type', $this->getFinancialTrxnValue('card_type_id:label'));
    $this->assign('credit_card_number', $panTruncation ? '************' . $panTruncation : NULL);

    $isPayLater = (bool) $this->getContributionValue('is_pay_later');
    $this->assign('is_pay_later', $isPayLater);
    $this->assign('pay_later_text', $isPayLater ? $this->getEventValue('pay_later_text') : FALSE);
    $this->assign('pay_later_receipt', $isPayLater ? $this->getEventValue('pay_later_receipt') : NULL);
    $this->assign('is_email_confirm', $this->getEventValue('is_email_confirm'));
    $this->assign('thankYouText', $this->getEventValue('thankyou_text'));
    $this->assign('thankYouFooterText', $this->getEventValue('thankyou_footer_text'));
    $this->assign('currencyID', $this->getCurrency());
    $this->assign('participantIDs', $this->_participantIDS);
    $this->assign('amount', $this->getContributionValue('total_amount'));
    $this->assign('amount_level', $this->getContributionValue('amount_level'));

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
    $this->assign('totalAmount', $totalAmount);

    $hookDiscount = $this->get('hookDiscount');
    if ($hookDiscount) {
      $this->assign('hookDiscount', $hookDiscount);
    }

    $this->assign('receive_date', $this->getContributionValue('contribution_status_id:name') === 'Completed' ? $this->getContributionValue('receive_date') : NULL);
    $this->assign('trxn_id', $this->getContributionValue('trxn_id'));
    $this->assign('isAmountzero', $totalAmount <= 0);

    $defaults = [];
    $fields = [];
    if (!empty($this->_fields)) {
      foreach ($this->_fields as $name => $dontCare) {
        $fields[$name] = 1;
      }
    }
    $fields['state_province'] = $fields['country'] = $fields['email'] = 1;
    foreach ($fields as $name => $dontCare) {
      if (isset($this->_params[0][$name])) {
        $defaults[$name] = $this->_params[0][$name];
        if (str_starts_with($name, 'custom_')) {
          $timeField = "{$name}_time";
          if (isset($this->_params[0][$timeField])) {
            $defaults[$timeField] = $this->_params[0][$timeField];
          }
        }
        elseif (in_array($name, CRM_Contact_BAO_Contact::$_greetingTypes)
          && !empty($this->_params[0][$name . '_custom'])
        ) {
          $defaults[$name . '_custom'] = $this->_params[0][$name . '_custom'];
        }
      }
    }

    $this->_submitValues = array_merge($this->_submitValues, $defaults);
    $this->setDefaults($defaults);

    $extensionHtml = [];

    $this->assign('extensionHtml', $extensionHtml);
    $this->assign('iCal', CRM_Event_BAO_Event::getICalLinks($this->_eventId));
    $this->assign('isShowICalIconsInline', TRUE);

    $this->freeze();

    $participantStatus = $this->getParticipantValue('status_id:name');
    $this->assign('isOnWaitlist', $participantStatus === 'On waitlist');
    $this->assign('isRequireApproval', $participantStatus === 'Awaiting approval');
    $this->assign('participantInfo', $this->getAdditionalParticipantNames());
    $this->assign('pcpLink', $this->getPCPBlockID() ? CRM_Utils_System::url('civicrm/contribute/campaign', 'action=add&reset=1&pageId=' . $this->getEventID() . '&component=event') : NULL);
    $this->assign('pcpLinkText', $this->getPCPBlockID() ? $this->getPCPBlockValue('link_text') : NULL);

    // Assign Participant Count to Lineitem Table
    $this->assign('pricesetFieldsCount', CRM_Price_BAO_PriceSet::getPricesetCount($this->_priceSetId));

    // can we blow away the session now to prevent hackery
    $contributionID = $this->getContributionID();
    $this->controller->reset();
    // Re-establish this for unit tests - in the future we hope
    // to NOT blow away everything but to keep a few safe values to allow
    // the thank you page to be refreshed.
    $this->controller->set('contributionID', $contributionID);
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
    if (count($this->_participantIDS ?? []) > 1) {
      foreach ($this->_participantIDS as $index => $participantID) {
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
    foreach (array_keys(array_diff_key($this->_participantIDS ?? [], [0 => TRUE])) as $index) {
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
