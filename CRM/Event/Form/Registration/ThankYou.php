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
    $finalAmount = $this->get('finalAmount');
    $this->assign('finalAmount', $finalAmount);
    $participantInfo = $this->get('participantInfo');
    $this->assign('part', $this->get('part'));
    $this->assign('participantInfo', $participantInfo);
    $customGroup = $this->get('customProfile');
    $this->assign('customProfile', $customGroup);

    CRM_Event_Form_Registration_Confirm::assignProfiles($this);

    $this->setTitle($this->getEventValue('thankyou_title'));
  }

  /**
   * Is the registration left awaiting approval?
   *
   * The participant has been saved by the time this page loads, so its status
   * gives the answer. A participant who completed an approved registration
   * has moved out of the Pending class, so the event setting and
   * $_allowConfirmation no longer reflect it.
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  public function isRequireApproval(): bool {
    $this->_requireApproval = $this->getParticipantValue('status_id:name') === 'Awaiting approval';
    return $this->_requireApproval;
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

    $this->assignToTemplate();

    $invoicing = \Civi::settings()->get('invoicing');

    $totalAmount = 0;
    if ($this->hasOrder()) {
      $order = $this->getOrder();
      $order->setExistingContributionID($this->getContributionID());
      $lineItems = $order->getLineItems();
      $totalAmount = $order->getTotalAmount();

      if ($lineItems && !CRM_Core_DAO::getFieldValue('CRM_Price_DAO_PriceSet', $order->getPriceSetID(), 'is_quick_config')) {
        $this->assign('lineItem', [$order->getPriceSetID() => $lineItems]);
      }
      if ($invoicing) {
        $this->assign('taxTerm', \Civi::settings()->get('tax_term'));
        $this->assign('totalTaxAmount', $order->getTotalTaxAmount());
      }
    }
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

    //lets give meaningful status message, CRM-4320.
    $isOnWaitlist = FALSE;
    if ($this->_allowWaitlist && !$this->_allowConfirmation) {
      $isOnWaitlist = TRUE;
    }
    $this->assign('isOnWaitlist', $isOnWaitlist);
    $this->assign('isRequireApproval', $this->isRequireApproval());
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
   * @param string $value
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
