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

use Civi\Api4\Contribution;
use Civi\Api4\EntityFinancialAccount;
use Civi\Api4\LineItem;
use Civi\Api4\OptionValue;
use Civi\Api4\Participant;
use Civi\Api4\Payment;

/**
 * Class CRM_Event_BAO_AdditionalPaymentTest
 *
 * @group headless
 */
class CRM_Event_BAO_AdditionalPaymentTest extends CiviUnitTestCase {

  use CRMTraits_Financial_OrderTrait;

  protected $_apiversion = 4;

  /**
   * Contact ID.
   *
   * @var int
   */
  protected $contactID;

  /**
   * Event ID.
   *
   * @var int
   */
  protected $eventID;

  /**
   * Set up.
   */
  public function setUp(): void {
    parent::setUp();
    $this->contactID = $this->individualCreate();
    $event = $this->eventCreatePaid();
    $this->eventID = $event['id'];
  }

  /**
   * Cleanup after test.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    if (!empty($this->ids['OptionValue'])) {
      OptionValue::delete(FALSE)
        ->addWhere('id', 'IN', $this->ids['OptionValue'])
        ->execute();
    }
    parent::tearDown();
  }

  /**
   * Helper function to record participant with paid contribution.
   *
   * @param float $amountPaid
   * @param array $participantValues
   * @param array $contributionValues
   *
   * @return array
   */
  protected function addParticipantWithPayment(float $amountPaid, array $participantValues = [], array $contributionValues = []): array {
    $order = $this->createSingleParticipantOrder(array_merge([
      'contact_id' => $this->contactID,
      'status_id:name' => 'Partially paid',
      'is_pay_later' => FALSE,
      'source' => 'Event_' . $this->eventID,
    ], $participantValues), array_merge([
      'source' => 'Fall Fundraiser Dinner: Offline registration',
      'receive_date' => date('Y-m-d'),
      'receipt_date' => date('Y-m-d'),
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
    ], $contributionValues));
    $this->ids['Contribution']['PaidEvent'] = $order['id'];
    if ($amountPaid) {
      Payment::create(FALSE)
        ->addValue('contribution_id', $order['id'])
        ->addValue('total_amount', $amountPaid)
        ->execute();
    }

    $participant = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->eventID)
      ->addSelect('id', 'status_id:name')
      ->execute()->single();
    $this->assertCount(1, LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $order['id'])
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addWhere('entity_id', '=', $participant['id'])
      ->execute());

    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $order['id'])
      ->addSelect('contact_id', 'paid_amount', 'total_amount', 'balance_amount', 'contribution_status_id:name')
      ->execute()->single();
    $this->assertSame(100.0, $contribution['total_amount']);
    $this->assertSame($amountPaid, $contribution['paid_amount'], 'Amount paid is not correct');
    $this->assertSame(100 - $amountPaid, $contribution['balance_amount'], 'Balance is not correct');
    $this->assertSame($amountPaid > 0 ? 'Partially paid' : 'Pending', $contribution['contribution_status_id:name'], 'Contribution status is not correct');

    return [
      'participant' => $participant,
      'contribution' => $contribution,
    ];
  }

  /**
   * See https://lab.civicrm.org/dev/core/issues/153
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentWithCustomPaymentInstrument(): void {
    // Create undetermined Payment Instrument
    $paymentInstrumentID = $this->createPaymentInstrument(['label' => 'Undetermined'], 'Accounts Receivable');

    // record pending payment for an event
    $this->addParticipantWithPayment(0, ['is_pay_later' => TRUE], ['payment_instrument_id' => $paymentInstrumentID]);
    $contributionID = $this->ids['Contribution']['PaidEvent'];

    // make additional payment via 'Record Payment' form
    $this->getTestForm('CRM_Contribute_Form_AdditionalPayment', [
      'total_amount' => 100,
      'currency' => 'USD',
      'trxn_date' => '2017-04-11 13:05:11',
      'payment_processor_id' => 0,
      'payment_instrument_id' => $this->getPaymentInstrumentID('Check'),
      'check_number' => '#123',
    ], ['id' => $contributionID])->processForm();

    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('paid_amount', 'total_amount', 'balance_amount', 'contribution_status_id:name')
      ->execute()
      ->single();

    $this->assertSame(100.0, $contribution['total_amount']);
    $this->assertSame(100.0, $contribution['paid_amount'], 'Amount paid is not correct');
    $this->assertSame(0.0, $contribution['balance_amount'], 'Balance is not correct');
    $this->assertSame('Completed', $contribution['contribution_status_id:name'], 'Contribution status is not correct');
  }

  /**
   * Create Payment Instrument.
   *
   * @param array $params
   * @param string $financialAccountName
   *
   * @return int
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  protected function createPaymentInstrument(array $params = [], string $financialAccountName = 'Donation'): int {
    $paymentInstrument = OptionValue::create(FALSE)
      ->setValues(array_merge([
        'label' => 'Payment Instrument - new',
        'option_group_id:name' => 'payment_instrument',
        'is_active' => TRUE,
      ], $params))
      ->execute()->single();
    $this->ids['OptionValue'][] = $paymentInstrument['id'];

    EntityFinancialAccount::create(FALSE)
      ->setValues([
        'entity_table' => 'civicrm_option_value',
        'entity_id' => $paymentInstrument['id'],
        'account_relationship:name' => 'Asset Account is',
        'financial_account_id:name' => $financialAccountName,
      ])
      ->execute();

    return (int) $paymentInstrument['value'];
  }

  /**
   * @see https://issues.civicrm.org/jira/browse/CRM-13964
   *
   * @throws \CRM_Core_Exception
   */
  public function testAddPartialPayment(): void {
    // First add an unrelated contribution since otherwise the contribution and
    // participant ids are all 1 so they might match by accident.
    $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate([], 0, TRUE),
      'financial_type_id:name' => 'Donation',
      'total_amount' => 10,
    ], 'unrelated');

    $result = $this->addParticipantWithPayment(60.0);
    $this->assertSame('Partially paid', $result['participant']['status_id:name']);

    // Check the record payment link has the right id and that it doesn't
    // match by accident.
    $this->assertNotEquals($this->ids['Contribution']['PaidEvent'], $result['participant']['id']);
    $paymentInfo = CRM_Contribute_BAO_Contribution::getPaymentInfo($this->ids['Contribution']['PaidEvent']);
    $this->assertSame('Record Payment', $paymentInfo['payment_links'][0]['title']);
    $this->assertEquals($this->ids['Contribution']['PaidEvent'], $paymentInfo['payment_links'][0]['qs']['id']);
  }

  /**
   * Test owed/refund info is listed on view payments.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTransactionInfo(): void {
    $result = $this->addParticipantWithPayment(80.0);
    $contributionID = $result['contribution']['id'];

    Payment::create(FALSE)
      ->setValues([
        'contribution_id' => $contributionID,
        'total_amount' => 20,
        'payment_instrument_id:name' => 'Cash',
      ])
      ->execute();

    //Change selection to a lower amount.
    $this->getTestForm('CRM_Event_Form_ParticipantFeeSelection', [
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      'status_id' => $this->getParticipantStatusID('Registered'),
    ], [
      'id' => $result['participant']['id'],
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm();
    Payment::create(FALSE)
      ->setValues([
        'contribution_id' => $contributionID,
        'total_amount' => -50,
        'payment_instrument_id:name' => 'Cash',
      ])
      ->execute();
    $paymentInfo = CRM_Contribute_BAO_Contribution::getPaymentInfo($result['participant']['id'], 'event', TRUE);
    $transaction = $paymentInfo['transaction'];

    // Assert all transaction(owed and refund) are listed on view payments.
    $this->assertCount(3, $transaction, 'Transaction Details is not proper');
    $this->assertSame('80.00', $transaction[0]['total_amount']);
    $this->assertSame('Completed', $transaction[0]['status']);

    $this->assertSame('20.00', $transaction[1]['total_amount']);
    $this->assertSame('Completed', $transaction[1]['status']);

    $this->assertSame('-50.00', $transaction[2]['total_amount']);
    $this->assertSame('Refunded Label**', $transaction[2]['status']);
  }

}
