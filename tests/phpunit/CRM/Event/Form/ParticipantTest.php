<?php

declare(strict_types = 1);
use Civi\Api4\Activity;
use Civi\Api4\Address;
use Civi\Api4\Contribution;
use Civi\Api4\Event;
use Civi\Api4\FinancialItem;
use Civi\Api4\LineItem;
use Civi\Api4\LocBlock;
use Civi\Api4\MessageTemplate;
use Civi\Api4\Participant;
use Civi\Api4\Payment;
use Civi\Api4\Phone;
use Civi\Api4\PriceFieldValue;
use Civi\Payment\System;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\FormWrappers\EventFormParticipant;

/**
 *  Test CRM_Event_Form_Registration functions.
 *
 * @package   CiviCRM
 * @group headless
 */
class CRM_Event_Form_ParticipantTest extends CiviUnitTestCase {

  use FormTrait;
  use CRMTraits_Financial_OrderTrait;
  use CRMTraits_Financial_PriceSetTrait;
  use CRMTraits_Custom_CustomDataTrait;
  use CRMTraits_Financial_SalesTaxListenerTrait;

  public function tearDown(): void {
    $this->cleanupCustomGroups();
    $this->quickCleanup(['civicrm_custom_group', 'civicrm_custom_field']);
    $this->quickCleanUpFinancialEntities();
    $this->revertTemplateToReservedTemplate();
    parent::tearDown();
  }

  /**
   * Initial test of submit function.
   *
   * @throws \Exception
   */
  public function testSubmit(): void {
    $form = $this->getForm([], [
      'register_date' => date('Ymd'),
      'status_id' => $this->getParticipantStatusID('Registered'),
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
    ])->postProcess();
    $this->assertEquals($this->getEventID(), $form->getEventID());
    $this->callAPISuccessGetSingle('Participant', ['id' => $form->getParticipantID()]);
  }

  public function testSubmitWithExistingParticipant(): void {
    $submittedValues = [
      'register_date' => date('Ymd'),
      'status_id' => $this->getParticipantStatusID('Registered'),
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
    ];
    $form = $this->getForm([], $submittedValues)->postProcess();
    $this->assertEquals($this->getEventID(), $form->getEventID());
    $this->callAPISuccessGetSingle('Participant', ['id' => $form->getParticipantID()]);

    $this->getTestForm('CRM_Event_Form_Participant',
      $submittedValues + [
        'event_id' => $this->getEventID(),
        'contact_id' => $this->getContactID(),
      ],
      ['action' => 'add']
    )->processForm(FormWrapper::VALIDATED);
    $this->assertValidationError(['event_id' => "This contact has already been assigned to this event."]);
  }

  public function testSubmitDualRole(): void {
    $this->getForm([], [
      'status_id' => $this->getParticipantStatusID('Registered'),
      'register_date' => date('Ymd'),
      'send_receipt' => 1,
      'from_email_address' => 'admin@email.com',
      'role_id' => [
        CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Volunteer'),
        CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Speaker'),
      ],
    ])->postProcess();
    $participant = \Civi\Api4\Participant::get()
      ->addSelect('role_id:name')
      ->addOrderBy('id', 'DESC')
      ->execute()
      ->first();
    $this->assertEqualsCanonicalizing(['Volunteer', 'Speaker'], $participant['role_id:name']);

    $activity = Activity::get(FALSE)
      ->addWhere('activity_type_id:name', '=', 'Email')
      ->addSelect('subject')
      ->execute()->single();
    $this->assertStringContainsString('Volunteer, Speaker', $activity['subject']);
    $this->assertStringContainsString(CRM_Core_PseudoConstant::getLabel('CRM_Event_BAO_Participant', 'status_id', $this->getParticipantStatusID('Registered')), $activity['subject']);
  }

  public function testSubmitWithCustomData(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Participant', 'extends_entity_column_id' => 1, 'extends_entity_column_value' => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Volunteer')]);
    $email = $this->getForm([], [
      'status_id' => $this->getParticipantStatusID('Registered'),
      'register_date' => date('Ymd'),
      'send_receipt' => 1,
      'from_email_address' => 'admin@email.com',
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Volunteer')],
      $this->getCustomFieldName() => 'Random thing',
    ])->postProcess()->getFirstMailBody();
    $this->assertStringContainsStrings($email, ['Enter text here', 'Random thing', 'Group with field text']);
  }

  /**
   * Test that custom data submitted with a paid, record-contribution
   * registration is saved against the participant - this goes through
   * saveOrder() rather than the addParticipant() path testSubmitWithCustomData()
   * covers.
   */
  public function testSubmitWithCustomDataAndRecordContribution(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Participant', 'extends_entity_column_id' => 1, 'extends_entity_column_value' => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')]);
    $this->getForm(['is_monetary' => TRUE], [
      $this->getCustomFieldName() => 'Random thing',
    ])->postProcess();
    $participant = \Civi\Api4\Participant::get()
      ->addSelect($this->getCustomFieldName('text', 4))
      ->addOrderBy('id', 'DESC')
      ->execute()
      ->first();
    $this->assertSame('Random thing', $participant[$this->getCustomFieldName('text', 4)]);
  }

  /**
   * Test checkbox custom field values are saved as option values, not 0/1 flags.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/7007
   */
  public function testSubmitWithCheckboxCustomData(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Participant'], 'checkbox');
    $checkboxField = $this->getCustomFieldName('checkbox');
    $submittedValues = [
      'status_id' => $this->getParticipantStatusID('Registered'),
      'register_date' => date('Ymd'),
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
    ];
    $participantID = $this->getForm([], $submittedValues + [
      $checkboxField => ['L' => 1, 'P' => 0, 'M' => 1],
    ])->postProcess()->getParticipantID();
    $this->assertSame(['L', 'M'], $this->getParticipantCheckboxValue($participantID));

    $this->getTestForm('CRM_Event_Form_Participant', $submittedValues + [
      'event_id' => $this->getEventID(),
      'contact_id' => $this->ids['Contact']['event'],
      $checkboxField => ['L' => 1, 'P' => 1, 'M' => 1],
    ], [
      'id' => $participantID,
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm();
    $this->assertSame(['L', 'P', 'M'], $this->getParticipantCheckboxValue($participantID));
  }

  private function getParticipantCheckboxValue(int $participantID): array {
    return Participant::get(FALSE)
      ->addSelect($this->getCustomFieldName('checkbox', 4))
      ->addWhere('id', '=', $participantID)
      ->execute()->single()[$this->getCustomFieldName('checkbox', 4)];
  }

  /**
   * Test that a contribution custom token does not cause a crash when there is no contribution.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitUnpaidPriceChangeWithContributionToken(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Contribution']);
    MessageTemplate::update()
      ->addWhere('is_default', '=', TRUE)
      ->addWhere('is_reserved', '=', FALSE)
      ->addWhere('workflow_name', '=', 'event_offline_receipt')
      ->setValues(['msg_subject' => 'hey {contribution.' . $this->getCustomFieldName() . '}you'])
      ->execute();
    $this->getForm(['is_monetary' => FALSE], [
      'register_date' => date('Ymd'),
      'status_id' => $this->getParticipantStatusID('Registered'),
      'send_receipt' => '1',
      'from_email_address' => '"mailer" <mail@example.org>',
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
    ])->postProcess();
    $this->assertMailSentContainingHeaderString('hey you');
  }

  /**
   * Test financial items pending transaction is later altered.
   *
   * @throws \Exception
   */
  public function testSubmitUnpaidPriceChangeWhileStillPending(): void {
    $this->eventCreatePaid();
    $this->getTestForm('CRM_Event_Form_Participant', [
      'register_date' => date('Ymd'),
      'payment_processor_id' => 0,
      'record_contribution' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'check_number' => '879',
      'receive_date' => '2020-01-31 00:51:00',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'trxn_id' => '',
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending'),
      'total_amount' => '20',
      'send_receipt' => '1',
      'from_email_address' => '"FIXME" <info@EXAMPLE.ORG>',
      'receipt_text' => 'Contact the Development Department if you need to make any changes to your registration.',
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Pending from pay later'),
      'source' => 'I wrote this',
      'note' => 'I wrote a note',
      'event_id' => $this->getEventID(),
    ], ['cid' => $this->individualCreate()])
      ->postProcess();
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['version' => 4]);
    $this->assertSame(2, $contribution['contribution_status_id']);
    $this->assertTrue($contribution['is_pay_later']);
    $this->callAPISuccessGetSingle('FinancialItem', []);

    $lineItem = LineItem::get()
      ->addWhere('entity_id', '=', $participant['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addOrderBy('id')
      ->execute()->first();
    $this->assertSame(100.0, $lineItem['line_total']);
    $financialItems = $this->callAPISuccess('FinancialItem', 'get', []);
    $sum = 0;
    foreach ($financialItems['values'] as $financialItem) {
      $sum += $financialItem['amount'];
    }
    $this->assertSame(100.0, $sum);
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertSame('100.00', $participant['participant_fee_amount']);

    $this->getTestForm('CRM_Event_Form_ParticipantFeeSelection', [
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_family_package'],
      'status_id' => $participant['participant_status_id'],
    ], [
      'id' => $participant['id'],
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm();
    // Check that no payment records have been created.
    // In https://lab.civicrm.org/dev/financial/issues/94 we had an issue where payments were created when none happened.
    $payments = $this->callAPISuccess('Payment', 'get', [])['values'];
    $this->assertCount(0, $payments);
    $lineItems = LineItem::get()
      ->addWhere('entity_id', '=', $participant['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addOrderBy('id')
      ->execute();
    // Participants is updated to 0 but line remains.
    $this->assertSame(0.0, $lineItems[0]['line_total']);
    $this->assertSame(1550.55, $lineItems[1]['line_total']);
    $financialItems = $this->callAPISuccess('FinancialItem', 'get', []);

    $sum = 0;
    foreach ($financialItems['values'] as $financialItem) {
      $sum += $financialItem['amount'];
    }
    $this->assertSame(1550.55, $sum);
  }

  /**
   * Test that a non-deductible amount configured on the selected price
   * field value is copied onto the Contribution created for a paid,
   * record-contribution registration.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/6808
   *
   * @throws \Exception
   */
  public function testSubmitRecordContributionSetsNonDeductibleAmount(): void {
    $this->eventCreatePaid();
    PriceFieldValue::update(FALSE)
      ->addWhere('id', '=', $this->ids['PriceFieldValue']['PaidEvent_student'])
      ->setValues(['non_deductible_amount' => 30])
      ->execute();

    $this->getTestForm('CRM_Event_Form_Participant', [
      'register_date' => date('Ymd'),
      'payment_processor_id' => 0,
      'record_contribution' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'check_number' => '879',
      'receive_date' => '2020-01-31 00:51:00',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'trxn_id' => '',
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed'),
      'total_amount' => '100',
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Registered'),
      'source' => 'I wrote this',
      'event_id' => $this->getEventID(),
      '_qf_default' => '',
    ], ['cid' => $this->individualCreate()])
      ->processForm();

    $contribution = Contribution::get(FALSE)->addSelect('non_deductible_amount')->execute()->single();
    $this->assertSame(30.0, $contribution['non_deductible_amount']);
  }

  /**
   * Test fee_amount altered while changed in a pending state.
   *
   * See https://lab.civicrm.org/dev/core/-/issues/5289
   *
   * @throws \Exception
   */
  public function testSubmitNoContributionPlusPriceChange(): void {
    $this->eventCreatePaid([], ['is_quick_config' => TRUE]);
    $params = [
      'register_date' => date('Ymd'),
      'record_contribution' => FALSE,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'send_receipt' => FALSE,
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Pending from pay later'),
      'source' => 'I wrote this',
      'event_id' => $this->getEventID(),
      'contact_id' => $this->individualCreate(),
      '_qf_default' => '',
    ];
    $this->getTestForm('CRM_Event_Form_Participant', $params)->processForm();

    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertSame('100.00', $participant['participant_fee_amount']);

    $params[$this->getPriceFieldKey()] = $this->ids['PriceFieldValue']['PaidEvent_standard'];
    $this->getTestForm('CRM_Event_Form_Participant', $params, ['id' => $participant['id']])->processForm();

    $participant = $this->callAPISuccessGetSingle('Participant', ['id' => $participant['id']]);
    $this->assertSame('300.00', $participant['participant_fee_amount']);
  }

  /**
   * Test registering for a paid event with price set options selected but
   * 'Record Contribution' unchecked (no contribution recorded).
   *
   * The participant record gets fee_amount/fee_level set directly, and a
   * LineItem row is written straight against the participant (no
   * contribution exists to attach it to), with no FinancialItem created -
   * only the saveOrder()/processPriceSet() path (record_contribution
   * checked, or an online payment) creates FinancialItem rows.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitNoContributionDoesCreateLineItem(): void {
    $this->eventCreatePaid([], ['is_quick_config' => TRUE]);
    $params = [
      'register_date' => date('Ymd'),
      'record_contribution' => FALSE,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'send_receipt' => FALSE,
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Registered'),
      'source' => 'I wrote this',
      'event_id' => $this->getEventID(),
      'contact_id' => $this->individualCreate(),
      '_qf_default' => '',
    ];
    $this->getTestForm('CRM_Event_Form_Participant', $params)->processForm();

    $participant = Participant::get()->addWhere('event_id', '=', $this->getEventID())->execute()->single();
    $this->assertSame(100.0, $participant['fee_amount']);

    $lineItems = LineItem::get()
      ->addWhere('entity_id', '=', $participant['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->execute();
    $this->assertCount(1, $lineItems);
    $this->assertCount(0, FinancialItem::get()->addWhere('id', '>', 0)->execute());
  }

  /**
   * Test that re-submitting an already-paid participant (e.g. to change
   * status only, with no new payment/contribution) does not duplicate line
   * items.
   *
   * The price fields are still submitted on this second pass (the form
   * re-submits the current selection), which reaches addParticipant() again,
   * but since the participant already has a contribution, isReplaceLineItems()
   * is false there, so the existing contribution-linked line item must be
   * left alone rather than duplicated.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitEditExistingContributionParticipantDoesNotDuplicateLineItem(): void {
    $this->eventCreatePaid([], ['is_quick_config' => TRUE]);
    $params = [
      'register_date' => date('Ymd'),
      'payment_processor_id' => 0,
      'record_contribution' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'check_number' => '879',
      'trxn_id' => '',
      'receive_date' => '2020-01-31 00:51:00',
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending'),
      'send_receipt' => FALSE,
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Pending from pay later'),
      'source' => 'I wrote this',
      'event_id' => $this->getEventID(),
      'contact_id' => $this->individualCreate(),
      '_qf_default' => '',
    ];
    $this->getTestForm('CRM_Event_Form_Participant', $params)->processForm();

    $participant = Participant::get()->addWhere('event_id', '=', $this->getEventID())->execute()->single();
    $this->assertCount(1, LineItem::get()
      ->addWhere('entity_id', '=', $participant['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->execute());

    $params['record_contribution'] = FALSE;
    $params['status_id'] = $this->getParticipantStatusID('Attended');
    $this->getTestForm('CRM_Event_Form_Participant', $params, ['id' => $participant['id']])->processForm();

    $lineItems = LineItem::get()
      ->addWhere('entity_id', '=', $participant['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->execute();
    $this->assertCount(1, $lineItems);
  }

  /**
   * (dev/core#310) : Test to ensure payments are correctly allocated, when
   * an event fee is changed for a multi-line item event registration
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentAllocationOnMultiLineItemEvent(): void {
    // USE-CASE :
    // 1. Create a Price set with two price fields
    // 2. Register for a Event using both the price field A($55 - qty 1) and B($10 - qty 1)
    // 3. Now after registration, edit the participant, change the fee of price B from $10 to $50 (i.e. change qty from 1 to 5)
    // 4. After submission check that related contribution's status is changed to 'Partially Paid'
    // 5. Record the additional amount which $40 ($50-$10)
    // Expected : Check the amount of new Financial Item created is $40
    $this->createParticipantRecordsFromTwoFieldPriceSet();

    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->getTestForm('CRM_Event_Form_ParticipantFeeSelection', [
      // The 1 & 5 refer to qty as they are text fields.
      'price_' . $this->ids['PriceField']['first_text_field'] => 5,
      'price_' . $this->ids['PriceField']['second_text_field'] => 1,
      'status_id' => $participant['participant_status_id'],
    ], [
      'id' => $participant['id'],
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm();

    $financialItems = $this->callAPISuccess('FinancialItem', 'get', [])['values'];
    $sum = 0;
    foreach ($financialItems as $financialItem) {
      $sum += $financialItem['amount'];
    }
    $this->assertSame(105.0, $sum);
    $this->assertCount(3, $financialItems);

    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $this->assertSame('Partially paid', $contribution['contribution_status']);

    $this->callAPISuccess('Payment', 'create', [
      'contribution_id' => $contribution['id'],
      'participant_id' => $participant['id'],
      'total_amount' => 40.00,
      'currency' => 'USD',
      'payment_instrument_id' => 'Check',
      'check_number' => '#123',
    ]);

    $result = $this->callAPISuccess('EntityFinancialTrxn', 'get', ['entity_table' => 'civicrm_financial_item', 'sequential' => 1, 'return' => ['entity_table', 'amount']])['values'];
    $this->assertSame('40.00', $result[2]['amount']);
    $this->assertCount(4, $result);
  }

  /**
   * Initial test of submit function.
   *
   * @param string $thousandSeparator
   *
   * @dataProvider getThousandSeparators
   *
   * @throws \Exception
   */
  public function testSubmitWithPayment(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $paymentProcessorID = $this->processorCreate(['is_test' => 0]);
    $form = $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Donation')], $this->getSubmitParamsForCreditCardPayment($paymentProcessorID), TRUE, 'live');
    $this->assertStringContainsStrings($form->getFirstMailBody(), [
      'Junko Adams<br/>',
      '790L Lincoln St S<br />
Baltimore, NY 10545<br />
United States',
    ]);
    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertSame('2018-09-04 00:00:00', $participant['participant_register_date']);
    $this->assertSame('Offline Registration for Event: Annual CiviCRM meet by:', $participant['participant_source']);
    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $this->assertSame('20.00', $contribution['total_amount']);
    $this->assertEquals(['Family Deal - 1'], $contribution['amount_level']);
    $this->assertSame('Debit Card', $contribution['payment_instrument']);
    $this->assertNotEmpty($contribution['receipt_date']);
    // Just check it's not something weird like 1970 without getting into flakey-precise.
    $this->assertGreaterThan(strtotime('yesterday'), strtotime($contribution['receipt_date']));
    $lineItem = $this->callAPISuccessGetSingle('LineItem', []);
    $expected = [
      'contribution_id' => $contribution['id'],
      'entity_table' => 'civicrm_participant',
      'qty' => 1,
      'label' => 'Family Deal',
      'unit_price' => 20,
      'line_total' => 20,
      'participant_count' => 0,
      'price_field_id' => $this->getPriceFieldID(),
      'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_family_package'],
      'tax_amount' => 0,
      // Interestingly the financial_type_id set in this test is ignored but currently locking in what is happening with this test so setting to 'actual'
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
    ];
    foreach ($expected as $key => $value) {
      $this->assertEquals($value, $lineItem[$key], $key);
    }
  }

  /**
   * Taxes altered by a listener are recorded and charged with a credit card.
   */
  public function testSubmitWithPaymentAndSalesTaxListener(): void {
    $this->addSalesTaxListener(['Event Fee']);
    $paymentProcessorID = $this->processorCreate(['is_test' => 0]);
    $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Event Fee')], $this->getSubmitParamsForCreditCardPayment($paymentProcessorID), TRUE, 'live');
    // The total amount of 20 includes the taxes.
    $contributionID = (int) $this->callAPISuccessGetValue('Contribution', ['return' => 'id']);
    $this->assertSalesTaxRecorded($contributionID, 2.6);
    $this->assertPaymentProcessorAmountIncludesTax($contributionID);
    $this->assertTaxEventsHaveContact($this->ids['Contact']['event']);
    $this->assertTaxEventsHaveEvent($this->getEventID('PaidEvent'));
  }

  /**
   * Initial test of submit function.
   *
   * @param string $thousandSeparator
   *
   * @dataProvider getThousandSeparators
   *
   * @throws \Exception
   */
  public function testSubmitWithFailedPayment(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $paymentProcessorID = $this->processorCreate(['is_test' => 0]);
    System::singleton()->getById($paymentProcessorID)->setDoDirectPaymentResult(['payment_status_id' => 'failed']);
    $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Donation')], $this->getSubmitParamsForCreditCardPayment($paymentProcessorID), TRUE, 'live');
    $this->assertPrematureExit();
  }

  /**
   * Test that a payment processor result that is not 'Completed' does not
   * cause the contribution to be recorded as Completed.
   *
   * Not every declined or unsettled payment causes the payment processor to
   * throw an exception - some (e.g. an e-check awaiting bank clearance) return
   * a result with a payment_status of 'Pending' instead. The registration
   * should not be recorded as paid in full in that case.
   *
   * See https://lab.civicrm.org/dev/core/-/work_items/6651
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitWithPendingProcessorPayment(): void {
    $paymentProcessorID = $this->processorCreate(['is_test' => 0]);
    System::singleton()->getById($paymentProcessorID)->setDoDirectPaymentResult(['message' => 'Awaiting bank clearance']);
    $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Donation')], $this->getSubmitParamsForCreditCardPayment($paymentProcessorID), TRUE, 'live');

    $contribution = Contribution::get(FALSE)->addSelect('contribution_status_id:name')->execute()->single();
    $this->assertSame('Pending', $contribution['contribution_status_id:name']);
    $payments = Payment::get(FALSE)->execute();
    $this->assertCount(0, $payments);
  }

  /**
   * Test offline participant mail.
   *
   * @param string $thousandSeparator
   *
   * @dataProvider getThousandSeparators
   * @throws CRM_Core_Exception
   */
  public function testParticipantOfflineReceipt(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $this->swapMessageTemplateForTestTemplate('event_offline_receipt', 'text');
    $this->swapMessageTemplateForTestTemplate('event_offline_receipt');
    // Create an email associated with the logged in contact
    $loggedInContactID = $this->createLoggedInUser();
    $email = $this->callAPISuccess('Email', 'create', [
      'contact_id' => $loggedInContactID,
      'is_primary' => 1,
      'email' => 'testLoggedInReceiptEmail@civicrm.org',
      'location_type_id' => $this->getLocationTypeID('Home'),
    ]);

    //Modify html to contain event_type_id token.
    $result = $this->callAPISuccess('MessageTemplate', 'get', [
      'sequential' => 1,
      'return' => ['id', 'msg_html'],
      'workflow_name' => 'event_offline_receipt',
      'is_default' => 1,
    ]);
    $oldMsg = $result['values'][0]['msg_html'];
    $newMsg = substr_replace($oldMsg, '<p>Test event type - {event.event_type_id}</p>', 0, 0);
    $this->callAPISuccess('MessageTemplate', 'create', [
      'id' => $result['id'],
      'msg_html' => $newMsg,
    ]);

    // Use the email created as the from email ensuring we are passing a numeric from to test dev/core#1069
    $this->setCurrencySeparators($thousandSeparator);
    $paymentProcessorID = $this->processorCreate(['is_test' => 0]);
    $submitParams = $this->getSubmitParamsForCreditCardPayment($paymentProcessorID);
    $submitParams['from_email_address'] = $email['id'];
    $message = $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Donation'), 'pay_later_receipt' => 'pay us'], $submitParams, TRUE, 'Live')->getFirstMail();
    $participantID = Participant::get()->addWhere('event_id', '=', $this->getEventID('PaidEvent'))->execute()->first()['id'];
    //Check if type is correctly populated in mails.
    //Also check the string email is present not numeric from.
    $this->assertStringContainsStrings($message['headers'] . $message['body'], [
      'contactID:::' . $this->getContactID(),
      'contact.id:::' . $this->getContactID(),
      'eventID:::' . $this->getEventID('PaidEvent'),
      'event.id:::' . $this->getEventID('PaidEvent'),
      'participantID:::' . $participantID,
      'participant.id:::' . $participantID,
      '<p>Test event type - 1</p>',
      'event.title:::Annual CiviCRM meet',
      'participant.status_id:name:::Registered',
      'testloggedinreceiptemail@civicrm.org',
      'event.pay_later_receipt:::pay us',
      $this->formatMoneyInput(20.00),
      'event.loc_block_id.phone_id.phone:::1235',
      'event.loc_block_id.phone_id.phone_type_id:label:::Mobile',
      'event.loc_block_id.phone_id.phone_ext:::456',
      'event.confirm_email_text::Just do it',
      'contribution.total_amount:::' . Civi::format()->money(20.00),
      'contribution.total_amount|raw:::20.00',
      'contribution.paid_amount:::' . Civi::format()->money(20.00),
      'contribution.paid_amount|raw:::20.00',
      'contribution.balance_amount:::' . Civi::format()->money(0),
      'contribution.balance_amount|raw is zero:::Yes',
      'contribution.balance_amount|raw string is zero:::Yes',
      'contribution.balance_amount|boolean:::No',
      'contribution.paid_amount|boolean:::Yes',
      '<p>Test event type - 1</p>event.location:8 Baker Street<br />
Upstairs<br />
London,',
    ]);

    $this->callAPISuccess('Email', 'delete', ['id' => $email['id']]);
  }

  public function assertStringContainsStrings(string $string, array $expectedStrings): void {
    foreach ($expectedStrings as $expectedString) {
      $this->assertStringContainsString($expectedString, $string);
    }
  }

  /**
   * Get prepared form object.
   *
   * @param array $eventParams
   * @param array $submittedValues
   * @param bool $isQuickConfig
   * @param string $mode
   *
   * @return \Civi\Test\FormWrappers\EventFormParticipant
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  protected function getForm(array $eventParams = [], array $submittedValues = [], bool $isQuickConfig = FALSE, string $mode = ''): EventFormParticipant {
    $submittedValues['contact_id'] = $this->ids['Contact']['event'] = $this->individualCreate();

    if (!empty($eventParams['is_monetary'])) {
      $phone = Phone::create()->setValues(['phone' => '1235', 'phone_type_id:name' => 'Mobile', 'phone_ext' => '456'])->execute()->first();
      $address = Address::create()->setValues(['street_address' => '8 Baker Street', 'supplemental_address_1' => 'Upstairs', 'city' => 'London'])->execute()->first();
      $locationBlockID = LocBlock::create()->setValues(['phone_id' => $phone['id'], 'address_id' => $address['id']])->execute()->first()['id'];
      $event = $this->eventCreatePaid(array_merge([
        'loc_block_id' => $locationBlockID,
        'confirm_email_text' => "Just do it\n Now",
        'is_show_location' => TRUE,
      ], $eventParams), ['is_quick_config' => $isQuickConfig]);
      $submittedValues = array_merge($this->getRecordContributionParams('Partially paid'), $submittedValues);
    }
    else {
      $event = $this->eventCreateUnpaid($eventParams);
    }
    $submittedValues['event_id'] = $event['id'];
    $submittedValues['_qf_default'] = 'Builder:refresh';
    $submittedValues['receipt_text'] = 'Contact the Development Department if you need to make any changes to your registration.';
    $urlParameters = ['cid' => $submittedValues['contact_id']];
    if ($mode !== '') {
      $urlParameters['mode'] = $mode;
    }
    return $this->getTestForm('CRM_Event_Form_Participant', $submittedValues, $urlParameters)->processForm(FormWrapper::BUILT);
  }

  /**
   * Submit the participant form.
   *
   * @param array $eventParams
   * @param array $submittedValues
   * @param bool $isQuickConfig
   * @param string $mode
   *
   * @return \Civi\Test\FormWrappers\EventFormParticipant
   */
  protected function submitForm(array $eventParams = [], array $submittedValues = [], bool $isQuickConfig = FALSE, string $mode = ''): EventFormParticipant {
    $form = $this->getForm($eventParams, $submittedValues, $isQuickConfig, $mode);
    $form->processForm();
    return $form;
  }

  /**
   * Create a Price set with two price field of type Text.
   *
   * Financial Type:  'Event Fee' and 'Event Fee 2' respectively.
   *
   * @throws \CRM_Core_Exception
   */
  protected function createParticipantRecordsFromTwoFieldPriceSet(): void {
    $this->eventCreatePaid();
    $textFieldsToCreate = [['amount' => 10, 'label' => 'First Text field'], ['amount' => 55, 'label' => 'Second Text field']];
    foreach ($textFieldsToCreate as $fieldToCreate) {
      $fieldParams = [
        'option_label' => ['1' => 'Price Field'],
        'option_value' => ['1' => $fieldToCreate['amount']],
        'option_name' => ['1' => $fieldToCreate['amount']],
        'option_amount' => ['1' => $fieldToCreate['amount']],
        'option_weight' => ['1' => $fieldToCreate['amount']],
        'is_display_amounts' => 1,
        'price_set_id' => $this->getPriceSetID('PaidEvent'),
        'is_enter_qty' => 1,
        'html_type' => 'Text',
        'financial_type_id' => $this->getFinancialTypeID('Campaign Contribution'),
      ];
      $fieldParams['label'] = $fieldToCreate['label'];
      $fieldParams['name'] = CRM_Utils_String::titleToVar($fieldToCreate['label']);
      $fieldParams['price'] = $fieldToCreate['amount'];
      $this->ids['PriceField'][strtolower($fieldParams['name'])] = $textPriceFieldID = $this->callAPISuccess('PriceField', 'create', $fieldParams)['id'];
      $this->ids['PriceFieldValue'][strtolower($fieldParams['name'])] = (int) $this->callAPISuccess('PriceFieldValue', 'getsingle', ['price_field_id' => $textPriceFieldID])['id'];
    }

    $_REQUEST['cid'] = $this->individualCreate();
    /** @var CRM_Event_Form_Participant $form */
    $form = $this->getFormObject('CRM_Event_Form_Participant', [
      'register_date' => date('Ymd'),
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2018-09-01',
      'status_id' => $this->getParticipantStatusID('Pending from pay later'),
      'role_id' => [1],
      'event_id' => $this->getEventID('PaidEvent'),
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'price_' . $this->ids['PriceField']['first_text_field'] => [$this->ids['PriceFieldValue']['first_text_field'] => 1],
      'price_' . $this->ids['PriceField']['second_text_field'] => [$this->ids['PriceFieldValue']['second_text_field'] => 1],
      'amount_level' => 'Too much',
      'fee_amount' => 65,
      'total_amount' => 65,
      'payment_processor_id' => 0,
      'record_contribution' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed'),
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'check_number' => '879',
      'send_receipt' => '1',
      'from_email_address' => 'admin@example.com',
    ]);
    $form->preProcess();
    $form->buildForm();
    $form->postProcess();
  }

  /**
   * Get params for submit function.
   *
   * @param int $paymentProcessorID
   *
   * @return array
   */
  private function getSubmitParamsForCreditCardPayment(int $paymentProcessorID): array {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    return [
      'register_date' => '2018-09-04',
      'status_id' => $this->getParticipantStatusID('Registered'),
      'credit_card_number' => '4444333322221111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => 9,
        'Y' => date('Y', strtotime('+ 1 year')),
      ],
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'Junko',
      'billing_middle_name' => '',
      'billing_last_name' => 'Adams',
      "billing_street_address-$billingLocationTypeID" => '790L Lincoln St S',
      "billing_city-$billingLocationTypeID" => 'Baltimore',
      "billing_state_province_id-$billingLocationTypeID" => 1031,
      "billing_postal_code-$billingLocationTypeID" => 10545,
      "billing_country_id-$billingLocationTypeID" => 1228,
      'payment_processor_id' => $paymentProcessorID,
      'from_email_address' => '"FIXME" <info@EXAMPLE.ORG>',
      'send_receipt' => 1,
      'receipt_text' => '',
      'source' => '',
    ];
  }

  /**
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitWithDeferredRecognition(): void {
    Civi::settings()->set('deferred_revenue_enabled', TRUE);
    $futureDate = ((int) date('Y')) + 1 . '-09-20';
    $this->submitForm(['is_monetary' => 1, 'financial_type_id' => $this->getFinancialTypeID('Donation'), 'start_date' => $futureDate], [
      'record_contribution' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
    ]);
    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    // Api doesn't retrieve it & we don't much want to change that as we want to feature freeze BAO_Query.
    $this->assertEquals($futureDate . ' 00:00:00', CRM_Core_DAO::singleValueQuery("SELECT revenue_recognition_date FROM civicrm_contribution WHERE id = {$contribution['id']}"));
  }

  /**
   * Test submitting a partially paid event registration.
   *
   * In this case the participant status is selected as 'partially paid' and
   * a contribution is created for the full amount with a payment equal to the
   * entered amount.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @param bool $isQuickConfig
   */
  public function testSubmitPartialPayment(bool $isQuickConfig): void {
    $this->swapMessageTemplateForInput('event_offline_receipt', '', 'text');
    $email = $this->submitForm(['is_monetary' => 1, 'start_date' => '2023-02-15 15:00', 'end_date' => '2023-02-15 18:00'], [
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed'),
      'total_amount' => '20',
      'send_receipt' => '1',
      'contact_id' => $this->getContactID(),
      'register_date' => '2020-01-31 00:50:00',
      'role_id' => [0 => CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID('Partially paid'),
      'source' => 'I wrote this',
      'note' => 'I wrote a note',
    ], $isQuickConfig)->getFirstMail();
    $this->assertPartialPaymentResult($isQuickConfig, $email);
  }

  /**
   * Test submitting a partially paid event registration, recording a pending contribution.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @param bool $isQuickConfig
   */
  public function testSubmitPendingPartiallyPaidAddPayment(bool $isQuickConfig): void {
    $message = $this->submitForm(['is_monetary' => 1, 'start_date' => '2023-02-15 15:00', 'end_date' => '2023-02-15 18:00'], [], $isQuickConfig)->getFirstMail();
    $this->callAPISuccess('Payment', 'create', [
      'contribution_id' => $this->callAPISuccessGetValue('Contribution', ['return' => 'id']),
      'total_amount'  => 20,
      'check_number' => '879',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
    ]);
    $this->assertPartialPaymentResult($isQuickConfig, $message, FALSE);
  }

  /**
   * Test submitting a pending contribution on an event and then adding a partial payment.
   *
   * This tests
   *
   * @dataProvider getBooleanDataProvider
   *
   * @param bool $isQuickConfig
   */
  public function testSubmitPendingAddPayment(bool $isQuickConfig): void {
    $this->swapMessageTemplateForInput('event_offline_receipt', '', 'text');
    $message = $this->submitForm(['is_monetary' => 1, 'start_date' => '2023-02-15 15:00', 'end_date' => '2023-02-15 18:00'], [], $isQuickConfig)->getFirstMail();
    $this->callAPISuccess('Payment', 'create', [
      'contribution_id' => $this->callAPISuccessGetValue('Contribution', ['return' => 'id']),
      'total_amount'  => 20,
      'check_number' => '879',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
    ]);
    $this->assertPartialPaymentResult($isQuickConfig, $message, FALSE);
  }

  /**
   * @param bool $isQuickConfig
   * @param array $message
   * @param bool $isPartPaymentMadeOnParticipantForm
   *   Was a completed contribution entered on the participant form.
   *   If an amount that is less than the total owing was paid on the participant form
   *   then any receipt triggered from that form would have the amount paid and balance.
   */
  protected function assertPartialPaymentResult(bool $isQuickConfig, array $message, bool $isPartPaymentMadeOnParticipantForm = TRUE): void {
    $paymentInstrumentID = $this->getPaymentInstrumentID('Check');
    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $expected = [
      'contact_id' => $this->getContactID(),
      'total_amount' => '1550.55',
      'fee_amount' => '0.00',
      'net_amount' => '1550.55',
      'contribution_source' => 'I wrote this',
      'amount_level' => '',
      'is_template' => '0',
      'financial_type' => 'Event Fee',
      'payment_instrument' => 'Check',
      'contribution_status' => 'Partially paid',
      'check_number' => '879',
    ];
    $this->assertAttributesEquals($expected, $contribution);

    $participant = $this->callAPISuccessGetSingle('Participant', []);
    $this->assertAttributesEquals([
      'contact_id' => $this->getContactID(),
      'event_title' => 'Annual CiviCRM meet',
      'participant_fee_level' => [0 => 'Family Deal - 1'],
      'participant_fee_amount' => '1550.55',
      'participant_fee_currency' => 'USD',
      'event_type' => 'Conference',
      'participant_status' => 'Partially paid',
      'participant_role' => 'Attendee',
      'participant_source' => 'I wrote this',
      'participant_note' => 'I wrote a note',
      'participant_is_pay_later' => '0',
    ], $participant);
    $lineItem = $this->callAPISuccessGetSingle('LineItem', []);
    $this->assertAttributesEquals([
      'entity_table' => 'civicrm_participant',
      'entity_id' => $participant['id'],
      'contribution_id' => $contribution['id'],
      'price_field_id' => $this->getPriceFieldID(),
      'label' => 'Family Deal',
      'qty' => '1.00',
      'unit_price' => '1550.55',
      'line_total' => '1550.55',
      'participant_count' => '0',
      'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_family_package'],
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'tax_amount' => '0.00',
    ], $lineItem);

    $payment = $this->callAPISuccessGetSingle('FinancialTrxn', ['is_payment' => 1]);
    $this->assertAttributesEquals([
      'to_financial_account_id' => $this->getFinancialAccountID('Deposit Bank Account'),
      'from_financial_account_id' => $this->getFinancialAccountID('Accounts Receivable'),
      'total_amount' => 20,
      'fee_amount' => '0.00',
      'net_amount' => 20,
      'currency' => 'USD',
      'status_id' => '1',
      'payment_instrument_id' => $paymentInstrumentID,
      'check_number' => '879',
    ], $payment);

    $financialItem = $this->callAPISuccessGetSingle('FinancialItem', []);
    $this->assertAttributesEquals([
      'description' => 'Family Deal',
      'contact_id' => $this->getContactID(),
      'amount' => 1550.55,
      'currency' => 'USD',
      'status_id' => CRM_Core_PseudoConstant::getKey('CRM_Financial_BAO_FinancialItem', 'status_id', 'Partially paid'),
      'entity_table' => 'civicrm_line_item',
      'entity_id' => $lineItem['id'],
      'financial_account_id' => $this->getFinancialAccountID('Event Fee'),
    ], $financialItem);

    $this->assertStringContainsStrings($message['headers'] . $message['body'], [
      'From: "FIXME" <info@EXAMPLE.ORG>',
      'To: "Mr. Anthony Anderson II" <anthony_anderson@civicrm.org>',
      'Subject: Event Confirmation - Annual CiviCRM meet - Mr. Anthony Anderson II',
      'Dear Anthony',
      'Contact the Development Department if you need to make any changes to your registration.',
      'Event Information and Location',
      'Annual CiviCRM meet',
      'Registered Email',
      'Contact the Development Department if you need to make any changes to your registration.',
      $this->formatMoneyInput(1550.55),
      $isQuickConfig ? ' Family Deal' : 'Fundraising Dinner - Family Deal',
      $isPartPaymentMadeOnParticipantForm ? 'Total Paid' : '',
      $isPartPaymentMadeOnParticipantForm ? $this->formatMoneyInput(20.00) : '',
      $isPartPaymentMadeOnParticipantForm ? 'Balance' : '',
      $isPartPaymentMadeOnParticipantForm ? $this->formatMoneyInput(1530.55) : $this->formatMoneyInput(1550.55),
      'February 15th, 2023  3:00 PM- 6:00 PM',
      'Check Number',
      '879',
    ]);
  }

  /**
   * Get the price field id that has been created for the test.
   *
   * @return int
   */
  protected function getPriceFieldID(): int {
    return (int) reset($this->ids['PriceField']);
  }

  /**
   * Get the array key for the configured price field.
   *
   * @return string
   */
  protected function getPriceFieldKey(): string {
    return 'price_' . $this->getPriceFieldID();
  }

  /**
   * Get the price field value id that has been created for the test.
   *
   * @return int
   */
  protected function getPriceFieldValueID(): int {
    return (int) $this->ids['PriceFieldValue']['PaidEvent_standard'];
  }

  /**
   * Get the parameters for recording a contribution.
   *
   * @param string $participantStatus
   *
   * @return array
   */
  protected function getRecordContributionParams(string $participantStatus): array {
    return [
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      $this->getPriceFieldKey() => $this->ids['PriceFieldValue']['PaidEvent_family_package'],
      'check_number' => '879',
      'record_contribution' => '1',
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'receive_date' => '2020-01-31 00:51:00',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'trxn_id' => '',
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending'),
      'total_amount' => '20',
      'send_receipt' => '1',
      'from_email_address' => '"FIXME" <info@EXAMPLE.ORG>',
      'receipt_text' => 'Contact the Development Department if you need to make any changes to your registration.',
      'register_date' => '2020-01-31 00:50:00',
      'role_id' => [CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'role_id', 'Attendee')],
      'status_id' => $this->getParticipantStatusID($participantStatus),
      'source' => 'I wrote this',
      'note' => 'I wrote a note',
    ];
  }

  /**
   * Check if participant is transferred correctly.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTransferParticipantRegistration(): void {
    $this->swapMessageTemplateForInput('event_online_receipt', '{domain.name} {contact.first_name}');

    $this->createEventOrder();
    Event::update()->addWhere('id', '=', $this->getEventID())->setValues([
      'start_date' => 'next week',
      'allow_selfcancelxfer' => TRUE,
    ])->execute();
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['return' => 'id']);
    $toContactID = $this->individualCreate([], 'to');
    $participantId = CRM_Core_DAO::getFieldValue('CRM_Event_BAO_ParticipantPayment', $contribution['id'], 'participant_id', 'contribution_id');
    $mail = $this->getTestForm('CRM_Event_Form_SelfSvcTransfer', [
      'contact_id' => $toContactID,
    ], [
      'pid' => $participantId,
      'is_backoffice' => 1,
    ])->processForm()->getFirstMailBody();
    $this->assertStringContainsString('Default Domain Name Anthony', $mail);
    $this->revertTemplateToReservedTemplate();

    //Assert participant is transferred to $toContactId.
    $participant = $this->callAPISuccess('Participant', 'getsingle', [
      'return' => ['transferred_to_contact_id'],
      'id' => $participantId,
    ]);
    $this->assertEquals($participant['transferred_to_contact_id'], $toContactID);

    //Assert $toContactId has a new registration.
    $toParticipant = $this->callAPISuccess('Participant', 'getsingle', [
      'contact_id' => $toContactID,
    ]);
    $this->assertEquals($toParticipant['participant_registered_by_id'], $participantId);

    //Check line item count of the contribution id remains the same.
    $lineItems = CRM_Price_BAO_LineItem::getLineItemsByContributionID($contribution['id']);
    $this->assertCount(2, $lineItems);
    // There should be 2 participant payments on the contribution & 0 others existing.
    $this->callAPISuccessGetCount('ParticipantPayment', ['contribution_id' => $contribution['id']], 2);
    $this->callAPISuccessGetCount('ParticipantPayment', [], 2);
    $this->callAPISuccessGetCount('ParticipantPayment', ['participant_id' => $toParticipant['id']], 1);
    $this->callAPISuccessGetCount('ParticipantPayment', ['participant_id' => $participantId], 0);
  }

  /**
   * Editing a transferred registration should not require price fields to be
   * re-submitted.
   *
   * Regression test for https://lab.civicrm.org/dev/core/-/work_items/6813 -
   * getExistingContributionID() deferred to registered_by_id, which (after a
   * transfer) points at the cancelled original participant whose line item no
   * longer has a contribution_id, so it wrongly concluded there was no linked
   * contribution and required price fields to be (re)selected.
   *
   * @throws \CRM_Core_Exception
   */
  public function testEditTransferredParticipantRegistrationDoesNotRequirePriceSetReselection(): void {
    $this->createEventOrder();
    Event::update()->addWhere('id', '=', $this->getEventID())->setValues([
      'start_date' => 'next week',
      'allow_selfcancelxfer' => TRUE,
    ])->execute();
    $participantId = $this->ids['Participant'][0];
    $toContactID = $this->individualCreate([], 'to');

    $this->getTestForm('CRM_Event_Form_SelfSvcTransfer', [
      'contact_id' => $toContactID,
    ], [
      'pid' => $participantId,
      'is_backoffice' => 1,
    ])->processForm();

    $toParticipant = Participant::get(FALSE)
      ->addWhere('contact_id', '=', $toContactID)
      ->execute()->single();

    // Submit the Edit form with no price_* fields, as happens when clicking
    // Save without changing anything on the (blank) Fees section.
    $this->getTestForm('CRM_Event_Form_Participant', [
      'event_id' => $this->getEventID(),
      'register_date' => date('Ymd'),
      'status_id' => $toParticipant['status_id'],
      'role_id' => [$toParticipant['role_id']],
      'contact_id' => $toParticipant['contact_id'],
      'source' => 'test',
    ], [
      'id' => $toParticipant['id'],
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm(FormWrapper::VALIDATED);

    $this->assertValidationError([]);
  }

  /**
   * Get created contact ID.
   *
   * @return int
   */
  protected function getContactID(): int {
    if (empty($this->ids['Contact']['event'])) {
      $this->ids['Contact']['event'] = $this->individualCreate([]);
    }
    return $this->ids['Contact']['event'];
  }

}
