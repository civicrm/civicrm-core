<?php

declare(strict_types = 1);
use Civi\Api4\Contribution;
use Civi\Api4\LineItem;
use Civi\Api4\Participant;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\UFField;
use Civi\Api4\UFGroup;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;

/**
 *  Test CRM_Event_Form_Registration functions.
 *
 * @package   CiviCRM
 * @group headless
 */
class CRM_Event_Form_Registration_ConfirmTest extends CiviUnitTestCase {

  use CRMTraits_Event_ScenarioTrait;
  use CRMTraits_Financial_PriceSetTrait;
  use CRMTraits_Profile_ProfileTrait;
  use FormTrait;

  /**
   * Parameters passed to the payment processor, captured by capturePaymentParameters().
   *
   * @var array
   */
  private array $paymentProcessorParams = [];

  public function tearDown(): void {
    $this->revertTemplateToReservedTemplate();
    $this->quickCleanUpFinancialEntities();
    Civi::settings()->set('event_show_payment_on_confirm', []);
    Civi::settings()->revert('allow_price_selection_during_approval_registration');
    CRM_Core_Config::singleton()->userSystem = new CRM_Utils_System_UnitTests();
    $this->cleanupCustomGroups();
    parent::tearDown();
  }

  /**
   * Initial test of submit function.
   */
  public function testSubmit(): void {
    $this->submitPaidEvent(['is_show_calendar_links' => TRUE]);
    $this->assertMailSentContainingStrings([
      'Dear Kim,',
      'Thank you for your registration.',
      'This is a confirmation that your registration has been received and your status has been updated to Registered.',
      'Friday September 16th, 2022 12:00 PM-Saturday September 17th, 2022 12:00 PM',
      'Add event to Google Calendar',
    ]);
  }

  /**
   * Test the event currency is passed to the payment processor.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/7032
   */
  public function testSubmitPassesEventCurrency(): void {
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', [$this, 'capturePaymentParameters']);
    $this->submitPaidEvent(['currency' => 'GBP']);
    $this->assertSame('GBP', $this->paymentProcessorParams['currency']);
    $this->assertSame('GBP', $this->paymentProcessorParams['currencyID']);
  }

  /**
   * Test the primary contact and a description are passed to the payment processor.
   */
  public function testSubmitPassesContactAndDescription(): void {
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', [$this, 'capturePaymentParameters']);
    $this->submitPaidEvent(['title' => 'Annual Dinner']);
    $contactID = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID('PaidEvent'))
      ->execute()->single()['contact_id'];
    $this->assertSame($contactID, $this->paymentProcessorParams['contactID']);
    $this->assertSame('Online Event Registration: Annual Dinner', $this->paymentProcessorParams['description']);
  }

  public function capturePaymentParameters($paymentObject, &$rawParams, &$cookedParams): void {
    $this->paymentProcessorParams = $rawParams;
  }

  public function assertSentMailHasStrings(array $strings): void {
    foreach ($strings as $string) {
      $this->assertSentMailHasString($string);
    }
  }

  public function assertSentMailHasString(string $string): void {
    $this->assertStringContainsString($string, $this->sentMail[0]);
  }

  /**
   * Test mail does not have calendar links if 'is_show_calendar_links = FALSE'
   */
  public function testNoCalendarLinks() : void {
    $this->submitPaidEvent(['is_show_calendar_links' => FALSE]);
    $this->assertMailSentNotContainingStrings([
      'Download iCalendar entry for this event',
      'Add event to Google Calendar',
      'civicrm/event/ical',
    ]);
  }

  public function assertSentMailNotHasStrings(array $strings): void {
    foreach ($strings as $string) {
      $this->assertSentMailNotHasString($string);
    }
  }

  public function assertSentMailNotHasString(string $string): void {
    $this->assertStringNotContainsString($string, $this->sentMail[0]);
  }

  /**
   * Initial test of submit function for paid event.
   *
   * @throws \CRM_Core_Exception
   *
   * @dataProvider getThousandSeparators
   */
  public function testPaidSubmit(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $paymentProcessorID = $this->processorCreate();
    /** @var \CRM_Core_Payment_Dummy $processor */
    $processor = Civi\Payment\System::singleton()->getById($paymentProcessorID);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 1, 'payment_status' => 'Completed', 'fee_amount' => 1.67]);
    $event = $this->eventCreatePaid([
      'payment_processor' => [$paymentProcessorID],
      'selfcancelxfer_time' => 72,
    ]);
    $form = $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id']);
    $form->processForm();
    $this->assertCardDetailsDiscarded();
    $this->assertNotEmpty($form->getLineItems());
    $this->assertSame(300.0, $form->getTotalAmount());
    $this->callAPISuccessGetCount('Participant', [], 1);
    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $this->assertSame('300.00', $contribution['total_amount']);
    $this->assertSame('1.67', $contribution['fee_amount']);
    $this->assertSame('298.33', $contribution['net_amount']);
    $this->assertNotEmpty($contribution['receipt_date']);
    $this->assertNotContains(' (multiple participants)', $contribution['amount_level']);
    $lastFinancialTrxnId = CRM_Core_BAO_FinancialTrxn::getFinancialTrxnId($contribution['id'], 'DESC');
    $financialTrxn = $this->callAPISuccessGetSingle(
      'FinancialTrxn',
      [
        'id' => $lastFinancialTrxnId['financialTrxnId'],
        'return' => ['payment_processor_id', 'card_type_id.label', 'pan_truncation'],
      ]
    );
    $this->assertEquals($paymentProcessorID, $financialTrxn['payment_processor_id']);
    $this->assertSame('Visa', $financialTrxn['card_type_id.label']);
    $this->assertSame('1111', $financialTrxn['pan_truncation']);

    // This looks like it's missing an item for the main contribution - but just locking in current behaviour.
    $financialItems = $this->callAPISuccess('FinancialItem', 'get', [
      'return' => ['description', 'financial_account_id', 'amount', 'contact_id', 'currency', 'status_id', 'entity_table', 'entity_id'],
      'sequential' => 1,
    ])['values'];

    $entityFinancialTrxns = $this->callAPISuccess('EntityFinancialTrxn', 'get', ['sequential' => 1])['values'];

    $this->assertAPIArrayComparison([
      'entity_table' => 'civicrm_contribution',
      'entity_id' => $contribution['id'],
      'financial_trxn_id' => $financialTrxn['id'],
      'amount' => '300.00',
    ], $entityFinancialTrxns[0], ['id']);

    $this->assertAPIArrayComparison([
      'entity_table' => 'civicrm_contribution',
      'entity_id' => $contribution['id'],
      'financial_trxn_id' => $financialTrxn['id'] + 1,
      'amount' => '1.67',
    ], $entityFinancialTrxns[1], ['id']);

    $this->assertAPIArrayComparison([
      'entity_table' => 'civicrm_financial_item',
      'entity_id' => $financialItems[0]['id'],
      'financial_trxn_id' => $financialTrxn['id'] + 1,
      'amount' => '1.67',
    ], $entityFinancialTrxns[2], ['id', 'entity_id']);
    $this->assertMailSentContainingHeaderString('Registration Confirmation - Annual CiviCRM meet');
    $this->assertMailSentContainingStrings([
      'Event Information and Location',
      'Visa',
      '************1111',
      'This is a confirmation that your registration has been received and your status has been updated to <strong>Registered</strong>',
      'You may transfer your registration to another participant or cancel your registration up to 72 hours before the event',
    ]);
    $this->assertMailSentNotContainingString('Cancellations are not refundable.');
  }

  /**
   * Test that a declined payment does not leave the participant counted as registered.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6965
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaidSubmitDeclinedPayment(): void {
    $paymentProcessorID = $this->processorCreate();
    /** @var \CRM_Core_Payment_Dummy $processor */
    $processor = Civi\Payment\System::singleton()->getById($paymentProcessorID);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 'failed', 'message' => 'Insufficient funds']);
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);
    $form = $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id']);
    $form->processForm();

    $participant = Participant::get(FALSE)
      ->addSelect('status_id.is_counted')
      ->execute()->single();
    $this->assertFalse($participant['status_id.is_counted']);
    $this->assertSame('Failed', Contribution::get(FALSE)
      ->addSelect('contribution_status_id:name')
      ->execute()->single()['contribution_status_id:name']);
    $this->assertMailSentCount(0);
  }

  /**
   * A live, date-windowed Discount record (see CRM_Core_BAO_Discount)
   * redirects the whole registration onto its own price set -
   * CRM_Event_Form_Registration::getPriceSetID() picks it up via
   * getDiscountID(), ahead of the event's normal price set. Confirm the
   * online registration flow actually follows that redirection and charges
   * the discounted amount, not the event's normal one.
   */
  public function testSubmitWithDiscount(): void {
    $event = $this->eventCreatePaid();
    $this->addDiscountPriceSet();
    $form = $this->getFormWrapper([
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'priceSetId' => $this->ids['PriceSet']['discount'],
      $this->getPriceFieldFormLabel('discount') => $this->ids['PriceFieldValue']['discount_standard'],
      'payment_processor_id' => 0,
    ], $event['id']);
    $form->processForm();

    $this->assertSame(150.0, $form->getTotalAmount());
    $participant = Participant::get(FALSE)
      ->addSelect('fee_amount', 'fee_level', 'discount_id')
      ->execute()->single();
    $this->assertSame(150.0, $participant['fee_amount']);
    $this->assertEquals($this->ids['Discount']['discount'], $participant['discount_id']);
    $this->assertStringContainsString('Standard Rate', implode(' ', $participant['fee_level']));
  }

  /**
   * getPriceSetID() is the public getter through which the discount
   * redirection is actually exposed (getDiscountID(), which it delegates
   * to, is protected) - check it directly, independent of a full
   * registration submission.
   */
  public function testGetPriceSetIDUsesDiscount(): void {
    $event = $this->eventCreatePaid();
    $this->addDiscountPriceSet();
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], ['id' => $event['id']]);
    $form->processForm($form::BUILT);
    $this->assertEquals($this->ids['PriceSet']['discount'], $form->getPriceSetID());
  }

  /**
   * CRM_Event_Form_Registration::getSource() returns the same system-generated
   * description for every participant in a registration, regardless of which
   * one it is - confirm that's actually what gets saved for both the primary
   * and an additional participant.
   */
  public function testSourceIsConsistentAcrossParticipants(): void {
    $event = $this->eventCreatePaid();
    // Build the chain directly, rather than via getFormWrapper(), which
    // already appends Confirm - adding an additional participant after that
    // would process Confirm before the additional participant's own
    // postProcess() has run (FormWrapper runs subsequent forms in the order
    // they were added), which can't happen in the real wizard.
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'additional_participants' => 1,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Pat',
        'last_name' => 'Participant',
        'email-Primary' => 'pat@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou');
    $form->processForm();

    $sources = array_unique(Participant::get(FALSE)->addSelect('source')->execute()->column('source'));
    $this->assertEquals(['Online Event Registration: ' . $event['title']], $sources);

    // processContribution() shares the same getSource() call for the contribution's own source.
    $this->assertEquals(
      'Online Event Registration: ' . $event['title'],
      Contribution::get(FALSE)->addSelect('source')->execute()->single()['source']
    );
    // The ThankYou page gets the additional participant from the saved participant ids.
    $this->assertSame(['pat@example.com'], $form->getTemplateVariable('participantInfo'));
  }

  /**
   * An additional participant matching an existing contact under the event's
   * dedupe rule is registered against that contact.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/7005
   */
  public function testAdditionalParticipantMatchesExistingContact(): void {
    $event = $this->eventCreatePaid();
    $existingContactID = $this->individualCreate([
      'first_name' => 'Pat',
      'last_name' => 'Participant',
      'email' => 'pat@example.com',
    ], 'existing');

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'additional_participants' => 1,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Pat',
        'last_name' => 'Participant',
        'email-Primary' => 'pat@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();

    $additionalParticipant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $event['id'])
      ->addWhere('registered_by_id', 'IS NOT NULL')
      ->execute()->single();
    $this->assertSame($existingContactID, $additionalParticipant['contact_id']);
  }

  /**
   * Test a CMS account is only created for the participant who requested one.
   */
  public function testCreateCMSUserOnlyForRequestingParticipant(): void {
    $event = $this->eventCreatePaid();
    UFGroup::update(FALSE)
      ->addWhere('id', '=', $this->ids['UFGroup']['PaidEvent_pre_PaidEvent'])
      ->addValue('is_cms_user', 1)
      ->execute();
    $userSystem = $this->getMockBuilder(CRM_Utils_System_UnitTests::class)
      ->onlyMethods(['isUserRegistrationPermitted', 'getLoginURL', 'createUser'])
      ->getMock();
    $userSystem->method('isUserRegistrationPermitted')->willReturn(TRUE);
    $userSystem->method('getLoginURL')->willReturn('');
    $userSystem->expects($this->once())
      ->method('createUser')
      ->with($this->callback(fn(array $params) => $params['cms_name'] === 'kim'))
      ->willReturn(999);
    CRM_Core_Config::singleton()->userSystem = $userSystem;

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'cms_create_account' => 1,
      'cms_name' => 'kim',
      'additional_participants' => 1,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Pat',
        'last_name' => 'Participant',
        'email-Primary' => 'pat@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();

    $this->assertCount(2, Participant::get(FALSE)->addWhere('event_id', '=', $event['id'])->execute());
  }

  /**
   * The DAO save path truncates (and ellipsifies) over-long string fields
   * itself - see CRM_Core_DAO::copyValues() - so getSource() does not need
   * to do that itself.
   */
  public function testSourceIsTruncatedOnSaveWithoutExplicitEllipsify(): void {
    $longTitle = str_repeat('Annual CiviCRM Meet ', 10);
    $event = $this->eventCreatePaid(['title' => $longTitle]);
    $this->submitForm($event['id'], [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
    ]);

    $maxLength = CRM_Event_DAO_Participant::fields()['participant_source']['maxlength'];
    $source = Participant::get(FALSE)->addSelect('source')->execute()->single()['source'];
    $this->assertEquals(CRM_Utils_String::ellipsify('Online Event Registration: ' . $longTitle, $maxLength), $source);
    $this->assertLessThanOrEqual($maxLength, strlen($source));
  }

  /**
   * 'participant_source' is an importable Participant field, so a site can
   * add it to the registration profile - if they have, the registrant's
   * own submitted value should be used instead of the system-generated
   * description.
   */
  public function testSourceUsesSubmittedProfileValueWhenPresent(): void {
    $event = $this->eventCreatePaid();
    UFField::create(FALSE)->setValues([
      'uf_group_id:name' => 'PaidEvent_post',
      'field_name' => 'participant_source',
      'label' => 'Source',
    ])->execute();

    $this->submitForm($event['id'], [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'participant_source' => 'Referred by a friend',
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_free'],
    ]);

    $source = Participant::get(FALSE)->addSelect('source')->execute()->single()['source'];
    $this->assertSame('Referred by a friend', $source);
  }

  /**
   * Tests payment processor receives contactID when registering for paid event from waitlist.
   *
   * https://github.com/civicrm/civicrm-core/pull/23358, https://lab.civicrm.org/extensions/stripe/-/issues/347
   */
  public function testWaitlistRegistrationContactIDParam(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', [$this, 'checkPaymentParameters']);
    $paymentProcessorID = $this->processorCreate();
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);
    // Add someone to the waitlist.
    $waitlistContactID = $this->individualCreate();
    $waitlistParticipantID = $this->participantCreate(['event_id' => $event['id'], 'contact_id' => $waitlistContactID, 'status_id.name' => 'On waitlist']);

    $waitlistParticipant = $this->callAPISuccess('Participant', 'getsingle', ['id' => $waitlistParticipantID, 'return' => ['participant_status']]);
    $this->assertSame('On waitlist', $waitlistParticipant['participant_status'], 'Invalid participant status. Expecting: On waitlist');
    $this->submitForm($this->getEventID(), [
      'first_name' => 'bob',
      'last_name' => 'smith',
      'email-Primary' => 'bob@example.com',
      'credit_card_number' => '4111111111111111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => '1',
        'Y' => date('Y') + 1,
      ],
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'Bob',
      'billing_middle_name' => '',
      'billing_last_name' => 'Smith',
      "billing_street_address-$billingLocationTypeID" => 'p',
      "billing_city-$billingLocationTypeID" => 'p',
      "billing_state_province_id-$billingLocationTypeID" => '1061',
      "billing_postal_code-$billingLocationTypeID" => '7',
      "billing_country_id-$billingLocationTypeID" => '1228',
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'payment_processor_id' => $paymentProcessorID,
      'participant_id' => $waitlistParticipantID,
      "billing_state_province-$billingLocationTypeID" => 'AP',
      "billing_country-$billingLocationTypeID" => 'US',
      'hidden_processor' => 1,
    ], 'live');
    $waitlistParticipant = $this->callAPISuccess('Participant', 'getsingle', ['id' => $waitlistParticipantID, 'return' => ['participant_status']]);
    $this->assertSame('Registered', $waitlistParticipant['participant_status'], 'Invalid participant status. Expecting: Registered');
  }

  /**
   * Test that a new registration against a full, waitlist-enabled paid
   * event is assigned 'On waitlist' status, and that is_pay_later is
   * forced off even though pay-later (no payment processor) was selected.
   *
   * @throws \CRM_Core_Exception
   */
  public function testWaitlistStatusAndPayLaterOnNewPaidRegistration(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_participant_status_type SET is_active = 1');
    $this->eventCreatePaid(['has_waitlist' => 1, 'max_participants' => 1]);
    $this->participantCreate(['event_id' => $this->getEventID()]);

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Waitlisted',
      'last_name' => 'Person',
      'email-Primary' => 'waitlisted@example.com',
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();

    $participant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID())
      ->addWhere('contact_id.first_name', '=', 'Waitlisted')
      ->addSelect('status_id:name', 'is_pay_later')
      ->execute()->single();

    $this->assertSame('On waitlist', $participant['status_id:name']);
    $this->assertFalse($participant['is_pay_later']);
  }

  /**
   * Test that a participant who is skipped part-way through registration
   * does not have their price selection counted in the total.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTaxMultipleParticipantSkippingSecond(): void {
    $this->createLoggedInUser();
    $this->createScenarioMultipleParticipantPendingWithTaxSkippingSecond();
    $participants = Participant::get()
      ->addWhere('event_id', '=', $this->getEventID())
      ->addSelect('contact_id', 'contact_id.job_title')->execute();
    $this->assertCount(2, $participants);
    $contribution = $this->callAPISuccessGetSingle(
      'Contribution',
      [
        'return' => ['tax_amount', 'total_amount', 'amount_level'],
      ]
    );
    $this->assertSame('50.00', $contribution['tax_amount'], 'Invalid Tax amount.');
    $this->assertSame('550.00', $contribution['total_amount'], 'Invalid Tax amount.');
  }

  /**
   * The only additional participant being dropped via the 'Skip
   * Participant' button must not count towards the "real" participant
   * total that decides whether '(multiple participants)' is appended to
   * the fee level label - only the primary actually registers here, so
   * the label must be left alone.
   *
   * @throws \CRM_Core_Exception
   */
  public function testFeeLabelExcludesFullySkippedAdditionalParticipant(): void {
    $event = $this->eventCreatePaid();
    $this->getFormWrapper([
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'demo@example.com',
      'additional_participants' => 1,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ], $event['id'], '', [
      [
        'first_name' => 'Pat',
        'last_name' => 'Participant',
        'email-Primary' => 'pat@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_student'],
        // Clicking 'Skip Participant' submits this key (see
        // AdditionalParticipant::buildQuickForm()) - the price selection
        // above must be dropped entirely, not just excluded from the total.
        '_qf_Participant_1_next_skip' => 'Skip Participant',
      ],
    ])->processForm();

    $this->callAPISuccessGetCount('Participant', [], 1);
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['return' => ['total_amount', 'amount_level']]);
    $this->assertSame('300.00', $contribution['total_amount']);
    $this->assertEquals(['Standard Rate - 1'], $contribution['amount_level']);
  }

  /**
   * Resuming a Pending registration with fewer additional participants
   * than originally submitted must cancel the one(s) no longer present -
   * CRM-4320, via Confirm::cancelParticipantsRemovedFromSubmission().
   *
   * $_additionalParticipantIds is populated positionally (see
   * AdditionalParticipant::preProcess(), which reads
   * $this->_additionalParticipantIds[$participantNo]) - the resubmitted
   * Participant_1 page matches the first of the two original additional
   * participants by position, leaving the second one dropped and due for
   * cancellation.
   *
   * @throws \CRM_Core_Exception
   */
  public function testResumePendingRegistrationCancelsDroppedAdditionalParticipant(): void {
    $event = $this->eventCreateUnpaid();
    $primaryContactID = $this->individualCreate([], 'primary');
    $primaryParticipantID = $this->participantCreate([
      'event_id' => $event['id'],
      'contact_id' => $primaryContactID,
      'status_id.name' => 'Pending from incomplete transaction',
    ]);
    $keepContactID = $this->individualCreate([], 'keep');
    $keepParticipantID = $this->participantCreate([
      'event_id' => $event['id'],
      'contact_id' => $keepContactID,
      'registered_by_id' => $primaryParticipantID,
      'status_id.name' => 'Pending from incomplete transaction',
    ]);
    $dropContactID = $this->individualCreate([], 'drop');
    $dropParticipantID = $this->participantCreate([
      'event_id' => $event['id'],
      'contact_id' => $dropContactID,
      'registered_by_id' => $primaryParticipantID,
      'status_id.name' => 'Pending from incomplete transaction',
    ]);

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Primary',
      'last_name' => 'Person',
      'email-Primary' => 'primary@example.com',
      'additional_participants' => 1,
    ], [
      'id' => $event['id'],
      'cid' => $primaryContactID,
      'participantId' => $primaryParticipantID,
    ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Keep',
        'last_name' => 'Participant',
        'email-Primary' => 'keep@example.com',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();

    $statuses = Participant::get(FALSE)
      ->addWhere('id', 'IN', [$keepParticipantID, $dropParticipantID])
      ->addSelect('status_id:name')
      ->execute()
      ->indexBy('id');

    $this->assertNotEquals('Cancelled', $statuses[$keepParticipantID]['status_id:name']);
    $this->assertSame('Cancelled', $statuses[$dropParticipantID]['status_id:name']);
  }

  public function checkPaymentParameters($paymentObject, $parameters): void {
    $requiredFields = ['contactID', 'amount', 'invoiceID', 'currency', 'billing_first_name', 'billing_last_name'];
    foreach ($requiredFields as $field) {
      $this->assertNotEmpty($parameters[$field], $field . ' is required to have a value');
    }
  }

  /**
   * Test for Tax amount for multiple participant.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTaxMultipleParticipant(): void {
    $this->createLoggedInUser();
    $this->createScenarioMultipleParticipantPendingWithTax();
    $participants = Participant::get()
      ->addWhere('event_id', '=', $this->getEventID())
      ->addSelect('contact_id', 'contact_id.job_title')->execute();
    $this->assertCount(3, $participants);
    $contribution = $this->callAPISuccessGetSingle(
      'Contribution',
      [
        'return' => ['tax_amount', 'total_amount', 'amount_level'],
      ]
    );
    $this->assertContains(' (multiple participants)', $contribution['amount_level']);
    $this->assertSame('60.00', $contribution['tax_amount'], 'Invalid Tax amount.');
    $this->assertSame('660.00', $contribution['total_amount'], 'Invalid Tax amount.');
    $mailSent = $this->sentMail;
    $this->assertCount(3, $mailSent, 'Three mails should have been sent to the 3 participants.');

    // The first one is the primary & has the job titles for all 3.
    $this->assertStringContainsString('Dear Participant1', $mailSent[0]['body']);
    $this->assertStringContainsString('job_title	oracle', $mailSent[0]['body']);
    $this->assertStringContainsString('job_title	wizard', $mailSent[0]['body']);
    $this->assertStringContainsString('job_title	seer', $mailSent[0]['body']);

    // The second has only it's own job title.
    $this->assertStringContainsString('Dear Participant2', $mailSent[1]['body']);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[1]['body']);
    $this->assertStringContainsString('job_title	wizard', $mailSent[1]['body']);
    $this->assertStringNotContainsString('job_title	seer', $mailSent[1]['body']);

    // The third has only it's own job title.
    $this->assertStringContainsString('Dear Participant3', $mailSent[2]['body']);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[2]['body']);
    $this->assertStringNotContainsString('job_title	wizard', $mailSent[2]['body']);
    $this->assertStringContainsString('job_title	seer', $mailSent[2]['body']);

    $mut = new CiviMailUtils($this);
    $this->validateAllContributions();
    $this->validateAllPayments();
    $this->callAPISuccess('Payment', 'create', ['total_amount' => 990, 'payment_type_id' => 'Cash', 'contribution_id' => $contribution['id']]);
    $mailSent = $mut->getAllMessages();
    $this->assertCount(3, $mailSent);

    $this->assertStringContainsString('Registered', $mailSent[0]);

    $this->assertStringContainsString('Dear Participant1', $mailSent[2]);
    $this->assertStringContainsString('job_title	oracle', $mailSent[2]);
    $this->assertStringContainsString('job_title	wizard', $mailSent[2]);
    $this->assertStringContainsString('job_title	seer', $mailSent[2]);
    $this->assertStringNotContainsString('Participant 4', $mailSent[2]);

    $this->assertStringContainsString('Dear Participant2', $mailSent[0]);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[0]);
    $this->assertStringContainsString('job_title	wizard', $mailSent[0]);
    $this->assertStringNotContainsString('job_title	seer', $mailSent[0]);

    $this->assertStringContainsString('Dear Participant3', $mailSent[1]);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[1]);
    $this->assertStringNotContainsString('job_title	wizard', $mailSent[1]);
    $this->assertStringContainsString('job_title	seer', $mailSent[1]);
  }

  /**
   * Test price set level participant count with multiple participants.
   *
   * In this scenario each price field value has a participant count
   * and the total (7) exceeds the available places (6).
   *
   * @throws \CRM_Core_Exception
   */
  public function testEventFullHandlingMultipleParticipants(): void {
    $paymentProcessorID = $this->paymentProcessorCreate();
    $this->eventCreatePaid(['max_participants' => 6, 'processor_id' => $paymentProcessorID]);
    $participantCount = [
      'standard' => 1,
      'student' => 4,
      'free' => NULL,
      'student_plus' => 2,
    ];
    foreach ($participantCount as $key => $count) {
      PriceFieldValue::update(FALSE)
        ->addWhere('id', '=', $this->ids['PriceFieldValue']['PaidEvent_' . $key])
        ->setValues(['count' => $count])->execute();
    }
    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 3,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'payment_processor_id' => 0,
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'job_title' => 'wizard',
        'email-Primary' => 'participant2@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant-free',
        'last_name' => 'Free Loader',
        'job_title' => 'hobo',
        'email-Primary' => 'participant-free@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_free'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant3',
        'last_name' => 'LastName',
        'job_title' => 'seer',
        'email-Primary' => 'participant3@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student_plus'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    // nothing to see here - just a no-fail test at this stage.
  }

  /**
   * Test stock template for multiple participant.
   *
   * The goal is to ensure the profile details for all are
   * on the first contact and the relevant contact are
   * on the other 2.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailMultipleParticipant(): void {
    $this->createScenarioMultipleParticipantPendingFreeEvent();
    $mailSent = $this->sentMail;
    // The second and 3rd emails have the job title for their participant,
    // but not the others
    $this->assertStringContainsString('job_title	wizard', $mailSent[1]['body']);
    $this->assertStringContainsString('job_title	seer', $mailSent[2]['body']);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[1]['body']);
    $this->assertStringNotContainsString('job_title	oracle', $mailSent[2]['body']);

    // The first participant, has the title for all 3.
    $this->assertStringContainsString('job_title	oracle', $mailSent[0]['body']);
    $this->assertStringContainsString('job_title	seer', $mailSent[0]['body']);
    $this->assertStringContainsString('job_title	wizard', $mailSent[0]['body']);

  }

  /**
   * Test the additional participants' profile section headers use the
   * public (frontend) title rather than the admin title.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailMultipleParticipantProfileTitleIsFrontEndTitle(): void {
    $this->createScenarioMultipleParticipantPendingFreeEvent();
    $mailSent = $this->sentMail;
    $this->assertStringContainsString('Public Event Pre Profile (Additional)', $mailSent[0]['body']);
    $this->assertStringNotContainsString('>Event Pre Profile (Additional)', $mailSent[0]['body']);
  }

  /**
   * Test for https://lab.civicrm.org/dev/core/-/work_items/6744
   *
   * When the additional participant's own profile has a field that doesn't
   * exist on the primary's profile (e.g. a 'relationship to primary' field),
   * that field should appear in the additional participant's own
   * confirmation email. Conversely a field that only exists on the
   * primary's own profile should not appear in the additional participant's
   * email at all.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailAdditionalParticipantOwnProfileFields(): void {
    $this->eventCreateUnpaid();
    // Only on the additional participant's own pre-profile - simulates a
    // field like 'Relationship' that only makes sense for additional
    // participants.
    $this->createTestEntity('UFField', [
      'uf_group_id' => $this->ids['UFGroup']['event_pre_additional_event'],
      'field_name' => 'nick_name',
      'label' => 'nick_name',
    ], 'nick_name');
    // Only on the primary's own pre-profile - simulates a field like
    // 'Primary Address' that an additional participant never sees or fills in.
    $this->createTestEntity('UFField', [
      'uf_group_id' => $this->ids['UFGroup']['event_pre_event'],
      'field_name' => 'middle_name',
      'label' => 'middle_name',
    ], 'middle_name');

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'middle_name' => 'PrimaryOnlyField',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 1,
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'nick_name' => 'AdditionalOnlyField',
        'email-Primary' => 'participant2@example.com',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    $mailSent = $form->getMail();

    // Sanity check - the primary's own field shows up in the primary's own email.
    $this->assertStringContainsString('middle_name	PrimaryOnlyField', $mailSent[0]['body']);

    // The additional participant's own email should show their own answer
    // for a field that only exists on their own profile ...
    $this->assertStringContainsString('nick_name	AdditionalOnlyField', $mailSent[1]['body']);
    // ... and should not show the primary-only field or its value at all.
    $this->assertStringNotContainsString('middle_name', $mailSent[1]['body']);
    $this->assertStringNotContainsString('PrimaryOnlyField', $mailSent[1]['body']);
  }

  /**
   * Test stock template for multiple participant.
   *
   * The goal is to ensure no leakage.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailParticipant(): void {
    $this->createScenarioMultipleParticipantPendingWithTax();
    $mailSent = $this->sentMail;
    // amounts paid = [300, 100, 200];
    // The first participant, as the primary participant, (only) will have the full total in the email
    $this->assertStringContainsString('$600', $mailSent[0]['body']);
    $this->assertStringNotContainsString('$600', $mailSent[1]['body']);
    $this->assertStringNotContainsString('$600', $mailSent[2]['body']);

    // The $100 paid by the second participant will be in the emails to the primary but and second participant
    $this->assertStringContainsString('$100', $mailSent[0]['body']);
    $this->assertStringContainsString('$100', $mailSent[1]['body']);
    $this->assertStringNotContainsString('$100', $mailSent[2]['body']);

    // The $200 paid by the second participant will be in the emails to the primary but and third participant
    $this->assertStringContainsString('$200', $mailSent[0]['body']);
    $this->assertStringNotContainsString('$200', $mailSent[1]['body']);
    $this->assertStringContainsString('$200', $mailSent[2]['body']);
  }

  /**
   * dev/core#6995: only the primary participant's confirmation has the invoice attached.
   */
  public function testMailMultipleParticipantInvoiceToPrimaryOnly(): void {
    $this->enableTaxAndInvoicing();
    $this->createScenarioMultipleParticipantPendingWithTax();
    $this->assertCount(3, $this->sentMail);
    $this->assertStringContainsString('Invoice.pdf', $this->sentMail[0]['body']);
    $this->assertStringNotContainsString('Invoice.pdf', $this->sentMail[1]['body']);
    $this->assertStringNotContainsString('Invoice.pdf', $this->sentMail[2]['body']);
  }

  /**
   * dev/core#7030: primary participant's confirmation has the invoice attached, even
   * when only additional participants have a fee amount.
   */
  public function testMailMultipleParticipantInvoiceToPrimaryEvenIfNoPrimaryFee(): void {
    $this->enableTaxAndInvoicing();
    $this->createScenarioMultipleParticipantPendingWithTaxNoPrimaryFee();
    // Verify that the primary participant has no line items.
    $this->assertCount(0, LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addWhere('entity_id', '=', $this->ids['Participant']['primary'])
      ->execute()
    );
    // Verify that the additional participant has a line item linked to a contribution.
    $this->assertCount(1, LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addWhere('entity_id', '=', $this->ids['Participant']['participant_1'])
      ->addWhere('contribution_id', 'IS NOT NULL')
      ->execute()
    );
    // Verify 2 emails sent.
    $this->assertCount(2, $this->sentMail);
    // Primary participant email should contain both the '200' student line item, and an invoice attachment.
    $this->assertStringContainsString('200', $this->sentMail[0]['body']);
    $this->assertStringContainsString('Invoice.pdf', $this->sentMail[0]['body']);
    // Additional participant email should contain the '200' student line item, but no invoice attachment.
    $this->assertStringContainsString('200', $this->sentMail[1]['body']);
    $this->assertStringNotContainsString('Invoice.pdf', $this->sentMail[1]['body']);
  }

  /**
   * Test online registration for event with no price options selected as per CRM-19964.
   */
  public function testOnlineRegistrationNoPrice(): void {
    $this->processorCreate(['is_default' => TRUE, 'user_name' => 'Test', 'is_test' => FALSE]);
    $paymentProcessorID = $this->processorCreate(['is_default' => TRUE, 'user_name' => 'Test', 'is_test' => TRUE]);
    $params = [
      'start_date' => date('YmdHis', strtotime('+ 1 week')),
      'end_date' => date('YmdHis', strtotime('+ 1 year')),
      'registration_start_date' => date('YmdHis', strtotime('- 1 day')),
      'registration_end_date' => date('YmdHis', strtotime('+ 1 year')),
      'payment_processor_id' => $paymentProcessorID,
      'is_monetary' => TRUE,
      'financial_type_id' => 'Event Fee',
    ];
    $event = $this->eventCreatePaid($params);
    $this->createPriceSet('price_set_test', [], ['html_type' => 'Text', 'is_required' => FALSE], [
      1 => ['label' => 'Price Field', 'name' => 'price_field', 'amount' => 100],
    ]);
    $priceSetID = $this->ids['PriceSet']['price_set_test'];
    $this->addPriceSetToEntity('civicrm_event', $event['id'], $priceSetID);
    // Create online event registration.
    $this->submitForm(
      $event['id'], [
        'first_name' => 'Bruce',
        'last_name' => 'Wayne',
        'email-Primary' => 'bruce@gotham.com',
        'price_' . $this->ids['PriceField']['price_set_test'] => 0,
        'priceSetId' => $priceSetID,
        'payment_processor_id' => $paymentProcessorID,
        'button' => '_qf_Register_upload',
      ]
    );
    $contribution = $this->callAPISuccess('Contribution', 'get', ['invoice_id' => '57adc34957a29171948e8643ce906332']);
    $this->assertSame(0, $contribution['count'], 'Contribution should not be created for zero fee event registration when no price field selected.');
  }

  /**
   * Test that genuinely selecting a $0 price option does not require a
   * payment method / billing details on the Confirm page, when the event
   * is configured to show payment on confirm.
   *
   * https://lab.civicrm.org/dev/core/-/issues/6785
   */
  public function testOnlineRegistrationZeroFeeOptionShowPaymentOnConfirm(): void {
    Civi::settings()->set('event_show_payment_on_confirm', ['all']);
    $paymentProcessorID = $this->processorCreate(['is_default' => TRUE, 'user_name' => 'Test', 'is_test' => TRUE]);
    $event = $this->eventCreatePaid(['payment_processor' => $paymentProcessorID]);

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Bruce',
      'last_name' => 'Wayne',
      'email-Primary' => 'bruce@gotham.com',
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_free'],
      'priceSetId' => $this->ids['PriceSet']['PaidEvent'],
      'payment_processor_id' => $paymentProcessorID,
      'button' => '_qf_Register_upload',
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm', [
        'payment_processor_id' => $paymentProcessorID,
      ])->processForm();

    $this->assertValidationError(['Confirm' => []]);
  }

  /**
   * Test an Int checkbox participant field in the event profile saves its option values.
   *
   * With '.' as the thousands separator, un-localizing the checkbox array as a
   * number used to fatal.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/7007
   */
  public function testSubmitIntCheckboxCustomFieldInProfile(): void {
    $this->setCurrencySeparators('.');
    $this->eventCreateUnpaid();
    $this->createTestEntity('CustomGroup', [
      'title' => 'Participant extras',
      'extends' => 'Participant',
    ]);
    $customField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $this->ids['CustomGroup']['default'],
      'label' => 'Sessions',
      'data_type' => 'Int',
      'html_type' => 'CheckBox',
      'option_values' => [7 => 'Seven', 9 => 'Nine', 13 => 'Thirteen'],
    ]);
    $this->createTestEntity('UFField', [
      'uf_group_id' => $this->ids['UFGroup']['event_post_post_event'],
      'field_name' => 'custom_' . $customField['id'],
      'field_type' => 'Participant',
      'label' => 'Sessions',
      'visibility' => 'Public Pages and Listings',
      'is_active' => TRUE,
    ]);

    $this->getFormWrapper([
      'email-Primary' => 'demo@example.com',
      'custom_' . $customField['id'] => [7 => 1, 9 => 1, 13 => 0],
    ], $this->getEventID())->processForm();

    $participant = Participant::get(FALSE)
      ->addSelect('Participant_extras.Sessions')
      ->addWhere('event_id', '=', $this->getEventID())
      ->execute()->single();
    $this->assertSame([7, 9], $participant['Participant_extras.Sessions']);
  }

  /**
   * Test the Confirm page displays the submitted profile values.
   *
   * @throws \CRM_Core_Exception
   */
  public function testAssignProfiles(): void {
    $event = $this->eventCreateUnpaid();
    $form = $this->getFormWrapper([
      'email-Primary' => 'demo@example.com',
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'job_title' => 'Tester',
    ], $event['id']);
    $form->processForm();

    $profile = $form->getTemplateVariable('primaryParticipantProfile');
    $this->assertSame(['email' => 'demo@example.com'], $profile['CustomPre']);
    $this->assertSame('Public Event Pre Profile', $profile['CustomPreGroupTitle']);
    $this->assertSame(['first_name' => 'Kim', 'last_name' => 'Reality'], $profile['CustomPost'][$this->ids['UFGroup']['event_post_event']]);
    $this->assertSame(['job_title' => 'Tester'], $profile['CustomPost'][$this->ids['UFGroup']['event_post_post_event']]);
  }

  /**
   * Create an event with a "pre" profile
   *
   * @throws \CRM_Core_Exception
   */
  private function submitEventWithNoteInProfile($note): void {
    if (empty($this->ids['Event'])) {
      $this->eventCreateUnpaid();
      $this->addUFField($this->ids['UFGroup']['event_post_post_event'], 'note', 'Contact', 'Comment');
    }

    $form = $this->getFormWrapper([
      'email-Primary' => 'demo@example.com',
      'note' => $note,
      'job_title' => 'Magician',
    ], $this->getEventID());
    $form->processForm();
    $form->checkTemplateVariable('primaryParticipantProfile', [
      'CustomPre' => ['email' => 'demo@example.com'],
      'CustomPreGroupTitle' => 'Public Event Pre Profile',
      'CustomPost' => [
        $this->ids['UFGroup']['event_post_event'] => ['first_name' => NULL, 'last_name' => NULL],
        $this->ids['UFGroup']['event_post_post_event'] => ['Comment' => $note, 'job_title' => 'Magician'],
      ],
      'CustomPostGroupTitle' => [
        $this->ids['UFGroup']['event_post_event'] => ['groupTitle' => 'Public Event Post Profile'],
        $this->ids['UFGroup']['event_post_post_event'] => ['groupTitle' => 'Public Event Post Post Profile'],
      ],
    ]);
  }

  /**
   * Add a field to the specified profile
   *
   * @return array
   *   API result array
   */
  private function addUFField(int $ufGroupID, string $fieldName, string $fieldType, string $fieldLabel): array {
    $params = [
      'field_name' => $fieldName,
      'field_type' => $fieldType,
      'visibility' => 'Public Pages and Listings',
      'weight' => 1,
      'label' => $fieldLabel,
      'is_searchable' => 1,
      'is_active' => 1,
      'uf_group_id' => $ufGroupID,
    ];
    return $this->callAPISuccess('UFField', 'create', $params);
  }

  /**
   * /dev/event#10
   * Test submission with a note in the profile, ensuring the confirmation
   * email reflects the submitted value
   *
   * @throws \CRM_Core_Exception
   */
  public function testNoteSubmission(): void {
    // Create an event with an attached profile containing a note
    $this->submitEventWithNoteInProfile('This is note 1');
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertMailSentContainingStrings(['Comment', 'This is note 1']);
    $this->callAPISuccess('Participant', 'delete', ['id' => $participant['id']]);

    //now that the contact has one note, register this contact again with a different note
    //and confirm that the note shown in the email is the current one
    // Create an event with an attached profile containing a note
    $this->submitEventWithNoteInProfile('This is note 2');
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertMailSentContainingStrings(['Comment', 'This is note 2']);
    $this->callAPISuccess('Participant', 'delete', ['id' => $participant['id']]);

    //finally, submit a blank note and confirm that the note shown in the email is blank
    $this->submitEventWithNoteInProfile('');
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertMailSentNotContainingString('This is note');
    $this->callAPISuccess('Participant', 'delete', ['id' => $participant['id']]);
  }

  /**
   * Ensure we send to the submitted email, not the primary email, if different.
   *
   * event#64.
   */
  public function testSubmitNonPrimaryEmail(): void {
    $event = $this->eventCreateUnpaid();
    $this->submitForm($event['id'], [
      'first_name' => 'Kim',
      'last_name' => 'Price',
      'email-Other' => 'nonprimaryemail@example.com',
      'email-Primary' => 'demo@example.com',
    ]);
    $this->assertMailSentContainingHeaderString('nonprimaryemail@example.com');
  }

  /**
   * Submit the confirm form.
   *
   * Note that historically the passed parameters were 'set' on the form and
   * thus needed to mimic the form's internal workings. The form now
   * treats the `$submittedValues` as if they were submitted by the user, which
   * more robustly tests the form processing.
   *
   * @param int $eventID
   * @param array $submittedValues Submitted Values
   * @param string $mode
   */
  protected function submitForm(int $eventID, array $submittedValues, string $mode = ''): void {
    $form = $this->getFormWrapper($submittedValues, $eventID, $mode);
    $form->processForm();
  }

  /**
   * Submit a paid event with some default values.
   */
  protected function submitPaidEvent(array $eventParams = [], array $submitValues = []): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->dummyProcessorCreate();
    $event = $this->eventCreatePaid(['payment_processor' => [$this->ids['PaymentProcessor']['dummy_live']], 'confirm_email_text' => '', 'is_pay_later' => FALSE, 'start_date' => '2022-09-16 12:00', 'end_date' => '2022-09-17 12:00'] + $eventParams);
    $this->submitForm($event['id'], array_merge([
      'email-Primary' => 'demo@example.com',
      'credit_card_number' => '4111111111111111',
      'cvv2' => '123',
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'Kim',
      'billing_middle_name' => '',
      'billing_last_name' => 'Reality',
      "billing_street_address-$billingLocationTypeID" => 'p',
      "billing_city-$billingLocationTypeID" => 'p',
      "billing_state_province_id-$billingLocationTypeID" => '1061',
      "billing_postal_code-$billingLocationTypeID" => '7',
      "billing_country_id-$billingLocationTypeID" => '1228',
      'priceSetId' => $this->ids['PriceSet']['PaidEvent'],
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy_live'],
      'year' => '2019',
      'month' => '1',
      'button' => '_qf_Register_upload',
      "billing_state_province-$billingLocationTypeID" => 'AP',
      "billing_country-$billingLocationTypeID" => 'US',
    ], $submitValues));
  }

  /**
   * Visitors who are not logged in can register for a paid event.
   */
  public function testPaidSubmitAsAnonymousUser(): void {
    $this->setPermissions(['register for events', 'profile create', 'profile view']);
    $this->submitPaidEvent();
    $this->assertCount(1, Participant::get(FALSE)->execute());
    $this->assertCount(1, Contribution::get(FALSE)->execute());
  }

  /**
   * Ensure an email is sent when confirm is disabled for unpaid events.
   */
  public function testSubmitUnpaidEventNoConfirm(): void {
    $this->eventCreateUnpaid(['is_confirm_enabled' => FALSE]);
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'email-Primary' => 'demo@example.com',
    ], ['id' => $this->getEventID()]);
    $form->processForm();
    $this->assertMailSentContainingStrings(['Event']);
  }

  /**
   * Test that a new registration against a full, waitlist-enabled free
   * event with the confirmation screen disabled - so it is processed via
   * processRegistration() rather than Confirm::postProcess() - is still
   * assigned 'On waitlist' status.
   *
   * @throws \CRM_Core_Exception
   */
  public function testWaitlistStatusViaProcessRegistration(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_participant_status_type SET is_active = 1');
    $event = $this->eventCreateUnpaid([
      'is_confirm_enabled' => FALSE,
      'has_waitlist' => 1,
      'max_participants' => 1,
    ]);
    $this->participantCreate(['event_id' => $event['id']]);

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Waitlisted',
      'last_name' => 'Person',
      'email-Primary' => 'waitlisted@example.com',
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou');
    $form->processForm();

    $participant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $event['id'])
      ->addWhere('contact_id.first_name', '=', 'Waitlisted')
      ->addSelect('status_id:name')
      ->execute()->single();

    $this->assertSame('On waitlist', $participant['status_id:name']);
    // processRegistration() saves the participant ids for the ThankYou page.
    $this->assertTrue($form->getTemplateVariable('isOnWaitlist'));
  }

  /**
   * Test a registration awaiting approval gets the approval email, not the waitlist one.
   */
  public function testRequiresApprovalConfirmationEmail(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_participant_status_type SET is_active = 1');
    $event = $this->eventCreateUnpaid([
      'requires_approval' => 1,
      'is_email_confirm' => 1,
    ]);
    $this->submitForm($event['id'], [
      'first_name' => 'Approval',
      'last_name' => 'Seeker',
      'email-Primary' => 'approval@example.com',
    ]);

    $participant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $event['id'])
      ->addSelect('status_id:name')
      ->execute()->single();
    $this->assertSame('Awaiting approval', $participant['status_id:name']);
    $this->assertMailSentContainingHeaderString('Registration Request Confirmation');
    $this->assertMailSentNotContainingString('Wait List Confirmation');
  }

  /**
   * Test the price chosen while awaiting approval is kept when the waitlist javascript bypasses payment.
   *
   * On an event with a waitlist and spaces left, the Register page javascript
   * sets bypass_payment for registrations requiring approval.
   */
  public function testPriceSelectionDuringApprovalWithBypassPayment(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_participant_status_type SET is_active = 1');
    Civi::settings()->set('allow_price_selection_during_approval_registration', TRUE);
    $event = $this->eventCreatePaid(['requires_approval' => TRUE, 'has_waitlist' => TRUE]);
    $this->submitForm($event['id'], [
      'email-Primary' => 'approval@example.com',
      'priceSetId' => $this->ids['PriceSet']['PaidEvent'],
      $this->getPriceFieldFormLabel('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'bypass_payment' => 1,
    ]);

    $participant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $event['id'])
      ->addSelect('status_id:name', 'fee_amount')
      ->execute()->single();
    $this->assertSame('Awaiting approval', $participant['status_id:name']);
    $this->assertSame(100.0, $participant['fee_amount']);
  }

  /**
   * Test price selection during approval does not show prices on a full event.
   */
  public function testPriceSelectionDuringApprovalSuppressedWhenEventFull(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_participant_status_type SET is_active = 1');
    Civi::settings()->set('allow_price_selection_during_approval_registration', TRUE);
    $event = $this->eventCreatePaid(['requires_approval' => TRUE, 'has_waitlist' => TRUE, 'max_participants' => 1]);
    $this->participantCreate(['event_id' => $event['id'], 'status_id.name' => 'Registered']);

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], ['id' => $event['id']])
      ->processForm(FormWrapper::BUILT);
    $form->checkTemplateVariable('suppressPriceSelection', TRUE);
  }

  /**
   * Test that the ThankYou page does not fatal error for a free event
   * (which has no price set at all) on a site with invoicing enabled.
   *
   * getOrder() requires a price set id (Order::setPriceSetID() takes a
   * non-nullable int), so anything that calls it must check hasOrder()
   * first on an event that might have no price set.
   *
   * @throws \CRM_Core_Exception
   */
  public function testFreeEventThankYouPageWithInvoicingEnabled(): void {
    Civi::settings()->set('invoicing', TRUE);
    $event = $this->eventCreateUnpaid();

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'email-Primary' => 'participant1@example.com',
    ], ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou')
      ->processForm();

    $this->callAPISuccessGetCount('Participant', ['event_id' => $event['id']], 1);
  }

  /**
   * Test that getContributionID() returns the contribution created for a
   * paid, real-time-processed registration, and that the ThankYou page's
   * line items are sourced from it (via Order::setExistingContributionID())
   * rather than reconstructed from resubmitted multi-page form data.
   *
   * @throws \CRM_Core_Exception
   */
  public function testThankYouPageLineItemsFromContribution(): void {
    $paymentProcessorID = $this->processorCreate();
    /** @var \CRM_Core_Payment_Dummy $processor */
    $processor = Civi\Payment\System::singleton()->getById($paymentProcessorID);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 1, 'payment_status' => 'Completed']);
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);

    $form = $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id'])
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou');
    $form->processForm();

    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $this->assertEquals($contribution['id'], $form->getContributionID());

    $lineItem = $this->callAPISuccessGetSingle('LineItem', ['contribution_id' => $contribution['id']]);
    $this->assertSame('300.00', $lineItem['line_total']);
    // Confirm discards the card details, so the ThankYou page displays them from the payment.
    $this->assertSame('Visa', $form->getTemplateVariable('credit_card_type'));
    $this->assertSame('************1111', $form->getTemplateVariable('credit_card_number'));
    // Only the profile values are retained to display.
    $profileValues = $form->getValueSetOnForm('submittedProfileValues');
    $this->assertSame([0], array_keys($profileValues));
    $this->assertSame('demo@example.com', $profileValues[0]['email-Primary']);
    $this->assertArrayNotHasKey('credit_card_number', $profileValues[0]);
    $this->assertArrayNotHasKey('price_' . $this->getPriceFieldID('PaidEvent'), $profileValues[0]);
    $this->assertSame('demo@example.com', $form->getTemplateVariable('email'));
  }

  /**
   * Test the ThankYou page can be refreshed, without the registration being submitted again.
   *
   * Only the values the page needs are kept in the session.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/5648
   *
   * @throws \CRM_Core_Exception
   */
  public function testThankYouPageRefresh(): void {
    $paymentProcessorID = $this->processorCreate();
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);
    $form = $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'processor_token' => 'secret-token',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id'])
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou');
    $form->processForm();
    $qfKey = $form->getQFKey();
    $session = serialize($_SESSION);
    foreach (['4111111111111111', 'cvv2', 'credit_card_exp_date', 'secret-token', 'billing_street_address'] as $discarded) {
      $this->assertStringNotContainsString($discarded, $session);
    }

    $_POST = [];
    $_GET = $_REQUEST = ['_qf_ThankYou_display' => 'true', 'qfKey' => $qfKey];
    $controller = new CRM_Event_Controller_Registration();
    $this->assertEquals($event['id'], $controller->get('id'));
    $thankYou = $controller->getPage('ThankYou');
    $thankYou->preProcess();
    $thankYou->buildForm();
    $smarty = CRM_Core_Smarty::singleton();
    $this->assertSame('demo@example.com', $smarty->getTemplateVars('email'));
    $this->assertSame('************1111', $smarty->getTemplateVars('credit_card_number'));
    $this->assertSame(300.0, $smarty->getTemplateVars('totalAmount'));
    $this->assertSame(['email' => 'demo@example.com'], $smarty->getTemplateVars('primaryParticipantProfile')['CustomPre']);

    // FormWrapper does not record that the pages were valid, as submitting them in a browser does.
    $data = &$controller->container();
    $data['valid'] = array_fill_keys(['Register', 'Confirm'], TRUE);
    $_GET = $_REQUEST = ['_qf_Confirm_next' => '1', 'qfKey' => $qfKey];
    $controller = new CRM_Event_Controller_Registration();
    $controller->getPage('ThankYou')->updateAttributes(['action' => '/civicrm/event/register']);
    try {
      $controller->run();
      $this->fail('Resubmitting a complete registration should redirect to the ThankYou page.');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $this->assertStringContainsString('_qf_ThankYou_display=true', $e->errorData['url']);
    }
    $this->callAPISuccessGetCount('Participant', ['event_id' => $event['id']], 1);
  }

  /**
   * Test a buildForm hook can call the contribution getters on the ThankYou page.
   *
   * The ThankYou form uses CRM_Contribute_Form_ContributeFormTrait, whose
   * stubs throw unless the form overrides them.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/7044
   */
  public function testThankYouPageContributeFormTraitMethodsInBuildFormHook(): void {
    $valuesSeenByHook = [];
    $this->hookClass->setHook('civicrm_buildForm', function (string $formName, $form) use (&$valuesSeenByHook): void {
      if ($form instanceof CRM_Event_Form_Registration_ThankYou) {
        $valuesSeenByHook[] = [
          'contribution_page_id' => $form->getContributionPageID(),
          'contribution_page_title' => $form->getContributionPageValue('title'),
          'contribution_recur_id' => $form->getContributionRecurID(),
          'contribution_recur_amount' => $form->getContributionRecurValue('amount'),
          'pledge_block_id' => $form->getPledgeBlockID(),
          'pledge_block_max_reminders' => $form->getPledgeBlockValue('max_reminders'),
        ];
      }
    });
    $paymentProcessorID = $this->processorCreate();
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);

    $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id'])
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou')
      ->processForm();

    $this->assertSame([
      [
        'contribution_page_id' => NULL,
        'contribution_page_title' => NULL,
        'contribution_recur_id' => NULL,
        'contribution_recur_amount' => NULL,
        'pledge_block_id' => NULL,
        'pledge_block_max_reminders' => NULL,
      ],
    ], $valuesSeenByHook);
  }

  /**
   * Test the tax rate shown on the ThankYou page has no trailing zeros.
   *
   * The rate is stored as DECIMAL(10,8) so is read from the database as
   * '7.00000000'.
   */
  public function testThankYouPageTaxRateFormat(): void {
    $paymentProcessorID = $this->processorCreate();
    $event = $this->eventCreatePaid(['payment_processor' => [$paymentProcessorID]]);
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Event Fee'), ['tax_rate' => 7]);
    unset(\Civi::$statics['CRM_Core_PseudoConstant']['taxRates']);

    $form = $this->getFormWrapper([
      'first_name' => 'k',
      'last_name' => 'p',
      'email-Primary' => 'demo@example.com',
      'price_' . $this->getPriceFieldID('PaidEvent') => $this->ids['PriceFieldValue']['PaidEvent_standard'],
    ] + $this->getCreditCardParameters($paymentProcessorID), $event['id'])
      ->addSubsequentForm('CRM_Event_Form_Registration_ThankYou');
    $form->processForm();

    $lineItems = $form->getTemplateVariable('lineItem')[$this->ids['PriceSet']['PaidEvent']];
    $this->assertSame(7.0, reset($lineItems)['tax_rate']);
  }

  public function testRegistrationWithoutCiviContributeEnabled(): void {
    $event = $this->eventCreateUnpaid([
      'has_waitlist' => 1,
      'max_participants' => 1,
      'start_date' => 20351021,
      'end_date' => 20351023,
      'registration_end_date' => 20351015,
    ]);
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviContribute');
    $this->submitForm($event['id'], [
      'first_name' => 'Bruce No Contribute',
      'last_name' => 'Wayne',
      'email-Primary' => 'bruce@gotham.com',
      'is_primary' => 1,
      'is_pay_later' => 0,
    ]);
    $this->assertMailSentContainingStrings([
      'Dear Bruce No Contribute,',
      'Thank you for your registration.',
      'This is a confirmation that your registration has been received and your status has been updated to Registered.',
    ]);
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviContribute');
  }

  /**
   * @param array $submittedValues
   * @param int $eventID
   * @param string $mode
   * @param array $additionalParticipantValues
   *   Submitted values for each additional participant, in order - these
   *   must run before Confirm, matching the real wizard.
   *
   * @return \Civi\Test\FormWrappers\EventFormOnline
   */
  public function getFormWrapper(array $submittedValues, int $eventID, string $mode = '', array $additionalParticipantValues = []) {
    $urlParameters = ['id' => $eventID];
    if ($mode !== '') {
      $urlParameters['mode'] = $mode;
    }
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register',
      $submittedValues,
      $urlParameters);
    foreach ($additionalParticipantValues as $participantValues) {
      $form->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', $participantValues);
    }
    return $form->addSubsequentForm('CRM_Event_Form_Registration_Confirm');
  }

  /**
   * Assert the card number, security code & expiry date are not left in the session.
   */
  private function assertCardDetailsDiscarded(): void {
    $cardFields = array_flip(['credit_card_number', 'cvv2', 'credit_card_exp_date']);
    foreach ($_SESSION as $key => $container) {
      if (str_ends_with($key, '_container')) {
        // The values of each page, and the primary participant's params.
        $submittedValues = $container['values'] ?? [];
        $submittedValues[] = $container['params'][0] ?? [];
        foreach ($submittedValues as $values) {
          $this->assertEmpty(array_intersect_key((array) $values, $cardFields));
        }
      }
    }
    $this->assertStringNotContainsString('4111111111111111', serialize($_SESSION));
  }

  /**
   * @param int $paymentProcessorID
   *
   * @return array
   */
  public function getCreditCardParameters(int $paymentProcessorID): array {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    return [
      'credit_card_number' => '4111111111111111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => '1',
        'Y' => date('Y') + 1,
      ],
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      "billing_state_province-$billingLocationTypeID" => 'AP',
      "billing_country-$billingLocationTypeID" => 'US',
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'p',
      'billing_middle_name' => '',
      'billing_last_name' => 'p',
      "billing_street_address-$billingLocationTypeID" => 'p',
      "billing_city-$billingLocationTypeID" => 'p',
      "billing_state_province_id-$billingLocationTypeID" => '1061',
      "billing_postal_code-$billingLocationTypeID" => '7',
      "billing_country_id-$billingLocationTypeID" => '1228',
      'payment_processor_id' => $paymentProcessorID,
      'hidden_processor' => '1',
    ];
  }

}
