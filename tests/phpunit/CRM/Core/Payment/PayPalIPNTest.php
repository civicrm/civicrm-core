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
use Civi\Api4\ContributionRecur;

/**
 * Class CRM_Core_Payment_PayPalProIPNTest
 * @group headless
 */
class CRM_Core_Payment_PayPalIPNTest extends CiviUnitTestCase {
  protected $_contributionID;
  protected $_financialTypeID;
  protected $_contactID;
  protected $_contributionRecurID;
  protected $_contributionPageID;
  protected $_paymentProcessorID;
  protected $_customFieldID;

  /**
   * Set up function.
   */
  public function setUp(): void {
    parent::setUp();
    $this->_financialTypeID = $this->getFinancialTypeID('Donation');
    $this->_paymentProcessorID = $this->paymentProcessorCreate(['is_test' => 0, 'payment_processor_type_id:name' => 'PayPal_Standard']);
    $this->_contactID = $this->individualCreate();
    $contributionPage = $this->callAPISuccess('ContributionPage', 'create', [
      'title' => 'Test Contribution Page',
      'financial_type_id' => $this->_financialTypeID,
      'currency' => 'USD',
      'payment_processor' => $this->_paymentProcessorID,
    ]);
    $this->_contributionPageID = $contributionPage['id'];
  }

  /**
   * Tear down function.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_campaign']);
    parent::tearDown();
  }

  /**
   * Test IPN response updates contribution and invoice is attached in mail reciept
   *
   * The scenario is that a pending contribution exists and the IPN call will update it to completed.
   * And also if Tax and Invoicing is enabled, this unit test ensure that invoice pdf is attached with email receipt
   *
   * @throws \CRM_Core_Exception
   */
  public function testInvoiceSentOnIPNPaymentSuccess(): void {
    $this->enableTaxAndInvoicing();

    $pendingStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending');
    $completedStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed');
    $params = [
      'payment_processor_id' => $this->_paymentProcessorID,
      'contact_id' => $this->_contactID,
      'trxn_id' => NULL,
      'invoice_id' => 'xyz',
      'contribution_status_id' => $pendingStatusID,
      'is_email_receipt' => TRUE,
    ];
    $this->_contributionID = $this->contributionCreate($params);
    $contribution = $this->callAPISuccess('contribution', 'get', ['id' => $this->_contributionID, 'sequential' => 1]);
    // assert that contribution created before handling payment via paypal standard has no transaction id set and pending status
    $this->assertSame('', $contribution['values'][0]['trxn_id']);
    $this->assertEquals($pendingStatusID, $contribution['values'][0]['contribution_status_id']);

    global $_REQUEST;
    $_REQUEST = ['q' => CRM_Utils_System::url('civicrm/payment/ipn/' . $this->_paymentProcessorID)] + $this->getPaypalTransaction();

    $mut = new CiviMailUtils($this, TRUE);
    $payment = Civi\Payment\System::singleton()->getByProcessor($this->callAPISuccessGetSingle('PaymentProcessor', ['id' => $this->_paymentProcessorID]));
    $payment->handlePaymentNotification();

    // Check if invoice pdf is attached with contribution mail reciept
    $mut->checkMailLog([
      'Content-Transfer-Encoding: base64',
      'Content-Type: application/pdf',
      'filename=Invoice.pdf',
    ]);
    $mut->stop();

    $contribution = $this->callAPISuccess('contribution', 'get', ['id' => $this->_contributionID, 'sequential' => 1]);
    // assert that contribution is completed after getting response from paypal standard which has transaction id set and completed status
    $this->assertEquals($_REQUEST['txn_id'], $contribution['values'][0]['trxn_id']);
    $this->assertEquals($completedStatusID, $contribution['values'][0]['contribution_status_id']);
  }

  public static function isEmailReceiptProvider(): array {
    return [
      'receipt enabled' => [TRUE],
      'receipt disabled' => [FALSE],
    ];
  }

  /**
   * A one-off IPN payment should only send a receipt if the contribution page is configured to.
   *
   * @dataProvider isEmailReceiptProvider
   */
  public function testOneOffIPNPaymentReceiptFollowsContributionPageSetting(bool $isEmailReceipt): void {
    $contributionPageID = $this->createTestEntity('ContributionPage', [
      'title' => 'PayPal receipt test page',
      'financial_type_id' => $this->_financialTypeID,
      'currency' => 'USD',
      'is_email_receipt' => $isEmailReceipt,
      'receipt_from_email' => 'receipts@example.org',
    ])['id'];
    $this->_contributionID = $this->createTestEntity('Contribution', [
      'contact_id' => $this->_contactID,
      'financial_type_id' => $this->_financialTypeID,
      'contribution_page_id' => $contributionPageID,
      'total_amount' => 100,
      'invoice_id' => 'xyz',
      'contribution_status_id:name' => 'Pending',
    ])['id'];

    global $_REQUEST;
    $_REQUEST = ['q' => CRM_Utils_System::url('civicrm/payment/ipn/' . $this->_paymentProcessorID)] + $this->getPaypalTransaction();

    $mut = new CiviMailUtils($this, TRUE);
    $payment = Civi\Payment\System::singleton()->getByProcessor($this->callAPISuccessGetSingle('PaymentProcessor', ['id' => $this->_paymentProcessorID]));
    $payment->handlePaymentNotification();

    $contributionStatus = Contribution::get(FALSE)
      ->addSelect('contribution_status_id:name')
      ->addWhere('id', '=', $this->_contributionID)
      ->execute()->single()['contribution_status_id:name'];
    $this->assertEquals('Completed', $contributionStatus);
    $this->assertCount($isEmailReceipt ? 1 : 0, $mut->getAllMessages());
  }

  /**
   * Test IPN response updates contribution_recur & contribution for first &
   * second contribution.
   *
   * The scenario is that a pending contribution exists and the first call will
   * update it to completed. The second will create a new contribution.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testIPNPaymentRecurSuccess(): void {
    $this->setupRecurringPaymentProcessorTransaction(
      ['is_email_receipt' => TRUE],
      ['total_amount' => '15.00', 'contribution_page_id' => $this->ids['ContributionPage'][0] ?? NULL]
    );
    $mut = new CiviMailUtils($this, TRUE);
    $paypalIPN = new CRM_Core_Payment_PayPalIPN($this->getPaypalRecurTransaction());
    $paypalIPN->main();
    $recur = ContributionRecur::get()
      ->addWhere('contact_id', '=', $this->_contactID)
      ->addSelect('contribution_status_id:name')
      ->execute()->first();
    $this->assertSame('In Progress', $recur['contribution_status_id:name']);
    $mut->checkMailLog(['https://www.sandbox.paypal.com/cgi-bin/webscr?cmd=_subscr-find'], ['civicrm/contribute/unsubscribe', 'civicrm/contribute/updatebilling']);
    $mut->stop();
    $contribution1 = $this->callAPISuccess('Contribution', 'getsingle', ['id' => $this->_contributionID]);
    $this->assertSame('1', $contribution1['contribution_status_id']);
    $this->assertSame('8XA571746W2698126', $contribution1['trxn_id']);
    // source gets set by processor
    $this->assertSame('Online Contribution:', substr($contribution1['contribution_source'], 0, 20));
    $contributionRecur = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $this->_contributionRecurID]);
    $this->assertSame('5', $contributionRecur['contribution_status_id']);
    $paypalIPN = new CRM_Core_Payment_PayPalIPN($this->getPaypalRecurSubsequentTransaction());
    $paypalIPN->main();
    $contributions = $this->callAPISuccess('contribution', 'get', [
      'contribution_recur_id' => $this->_contributionRecurID,
      'sequential' => 1,
    ]);
    $this->assertSame(2, $contributions['count']);
    $contribution2 = $contributions['values'][1];
    $this->assertSame('second_one', $contribution2['trxn_id']);
    $paramsThatShouldMatch = [
      'total_amount',
      'net_amount',
      'fee_amount',
      'payment_instrument',
      'payment_instrument_id',
      'financial_type',
      'financial_type_id',
    ];
    foreach ($paramsThatShouldMatch as $match) {
      $this->assertEquals($contribution1[$match], $contribution2[$match]);
    }
  }

  /**
   * Test IPN response updates contribution_recur & contribution for first &
   * second contribution.
   *
   * @throws \CRM_Core_Exception
   */
  public function testIPNPaymentMembershipRecurSuccess(): void {
    $durationUnit = 'year';
    $this->setupMembershipRecurringPaymentProcessorTransaction(['duration_unit' => $durationUnit, 'frequency_unit' => $durationUnit]);
    // setupMembershipRecurringPaymentProcessorTransaction creates a lineItem of 200.00
    //   so we expect IPN payment to match
    $paypalRecurParams['mc_gross'] = '200.00';
    $paypalIPN = new CRM_Core_Payment_PayPalIPN($this->getPaypalRecurTransaction($paypalRecurParams));
    $paypalIPN->main();
    $contribution = $this->callAPISuccess('contribution', 'getsingle', ['id' => $this->_contributionID]);
    $membershipEndDate = $this->callAPISuccessGetValue('membership', ['return' => 'end_date']);
    $this->assertSame('1', $contribution['contribution_status_id']);
    $this->assertSame('8XA571746W2698126', $contribution['trxn_id']);
    // source gets set by processor
    $this->assertSame(substr($contribution['contribution_source'], 0, 20), 'Online Contribution:');
    $contributionRecur = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $this->_contributionRecurID]);
    $this->assertSame('5', $contributionRecur['contribution_status_id']);
    $paypalIPN = new CRM_Core_Payment_PayPalIPN($this->getPaypalRecurSubsequentTransaction($paypalRecurParams));
    $paypalIPN->main();
    $renewedMembershipEndDate = $this->membershipRenewalDate($durationUnit, $membershipEndDate);
    $this->assertEquals($renewedMembershipEndDate, $this->callAPISuccessGetValue('membership', ['return' => 'end_date']));
    $contribution = $this->callAPISuccess('contribution', 'get', [
      'contribution_recur_id' => $this->_contributionRecurID,
      'sequential' => 1,
    ]);
    $this->assertSame(2, $contribution['count']);
    $this->assertSame('second_one', $contribution['values'][1]['trxn_id']);
    $this->callAPISuccessGetCount('line_item', [
      'entity_id' => $this->ids['membership'],
      'entity_table' => 'civicrm_membership',
    ], 2);
    $this->callAPISuccessGetSingle('line_item', [
      'contribution_id' => $contribution['values'][1]['id'],
      'entity_table' => 'civicrm_membership',
    ]);
    $this->callAPISuccessGetSingle('membership_payment', ['contribution_id' => $contribution['values'][1]['id']]);
  }

  /**
   * Get IPN style details for an incoming recurring transaction.
   *
   * @param array $params
   *
   * @return array
   */
  public function getPaypalRecurTransaction(array $params = []): array {
    return array_merge([
      'contactID' => $this->_contactID,
      'contributionID' => $this->ids['Contribution']['default'],
      'invoice' => 'xyz',
      'contributionRecurID' => $this->ids['ContributionRecur']['default'],
      'mc_gross' => '15.00',
      'module' => 'contribute',
      'payer_id' => '4NHU7ZUE92C',
      'payment_date' => '02:38:09 Dec 07, 2025 PST',
      'payment_status' => 'Completed',
      'receiver_email' => 'sunil._1183377782_biz_api1.webaccess.co.in',
      'txn_type' => 'subscr_payment',
      'last_name' => 'Roberts',
      'payment_fee' => '0.63',
      'mc_fee' => '0.63',
      'first_name' => 'Robert',
      'txn_id' => '8XA571746W2698126',
      'residence_country' => 'US',
    ], $params);
  }

  /**
   * Get IPN style details for an incoming paypal standard transaction.
   */
  public function getPaypalTransaction(): array {
    return [
      'contactID' => $this->_contactID,
      'contributionID' => $this->_contributionID,
      'invoice' => 'xyz',
      'mc_gross' => '100.00',
      'mc_fee' => '5.00',
      'settle_amount' => '95.00',
      'module' => 'contribute',
      'payer_id' => 'FV5ZW7TL874',
      'payment_date' => date('H:i:s M d, Y PST'),
      'payment_status' => 'Completed',
      'receiver_email' => 'sunil._1183377782_biz_api1.webaccess.co.in',
      'txn_type' => 'web_accept',
      'last_name' => 'Robert',
      'payment_fee' => '0.63',
      'first_name' => 'Robert',
      'txn_id' => '8XA571746W2698126',
      'residence_country' => 'US',
      'custom' => json_encode(['cgid' => 'test12345']),
    ];
  }

  /**
   * Get IPN-style details for a second incoming transaction.
   *
   * @return array
   */
  public function getPaypalRecurSubsequentTransaction(array $params = []): array {
    return array_merge(
      $this->getPaypalRecurTransaction(),
      ['txn_id' => 'second_one'],
      $params,
    );
  }

  /**
   * Test IPN response updates contribution and invoice is attached in mail
   * reciept Test also AlterIPNData intercepts at the right point and allows
   * for custom processing The scenario is that a pending contribution exists
   * and the IPN call will update it to completed. And also if Tax and
   * Invoicing is enabled, this unit test ensure that invoice pdf is attached
   * with email receipt
   *
   * @throws \CRM_Core_Exception
   */
  public function testHookAlterIPNDataOnIPNPaymentSuccess(): void {

    $pendingStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending');
    $completedStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed');
    $params = [
      'payment_processor_id' => $this->_paymentProcessorID,
      'contact_id' => $this->_contactID,
      'trxn_id' => NULL,
      'invoice_id' => 'xyz',
      'contribution_status_id' => $pendingStatusID,
      'is_email_receipt' => TRUE,
    ];
    $this->_contributionID = $this->contributionCreate($params);
    $this->createCustomField();
    $contribution = $this->callAPISuccessGetSingle('contribution', ['id' => $this->_contributionID]);
    // assert that contribution created before handling payment via paypal standard has no transaction id set and pending status
    $this->assertSame('', $contribution['trxn_id']);
    $this->assertEquals($pendingStatusID, $contribution['contribution_status_id']);
    $this->hookClass->setHook('civicrm_postIPNProcess', [$this, 'hookCiviCRMAlterIPNData']);
    global $_REQUEST;
    $_REQUEST = ['q' => CRM_Utils_System::url('civicrm/payment/ipn/' . $this->_paymentProcessorID)] + $this->getPaypalTransaction();

    CRM_Core_Payment::handlePaymentMethod('PaymentNotification', ['processor_id' => $this->_paymentProcessorID]);

    $contribution = $this->callAPISuccessGetSingle('Contribution', ['id' => $this->_contributionID, 'sequential' => 1]);
    // assert that contribution is completed after getting response from paypal standard which has transaction id set and completed status
    $this->assertEquals($_REQUEST['txn_id'], $contribution['trxn_id']);
    $this->assertEquals($completedStatusID, $contribution['contribution_status_id']);
    $this->assertSame('5.00', $contribution['fee_amount']);
    $this->assertSame('test12345', $contribution['custom_' . $this->ids['CustomField']['Contribution']]);
  }

  /**
   * Allow IPNs to validate when the supplied contact_id has been deleted from
   * the database but there is a valid contact id in the contribution recur
   * object or contribution object
   *
   * @throws \CRM_Core_Exception
   */
  public function testPayPalIPNSuccessDeletedContact(): void {
    $contactTobeDeleted = $this->individualCreate();
    $pendingStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending');
    $completedStatusID = CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Completed');
    $params = [
      'payment_processor_id' => $this->_paymentProcessorID,
      'contact_id' => $this->_contactID,
      'trxn_id' => NULL,
      'invoice_id' => 'xyz',
      'contribution_status_id' => 'Pending',
      'is_email_receipt' => TRUE,
    ];
    $this->_contributionID = $this->contributionCreate($params);
    $contribution = $this->callAPISuccess('contribution', 'get', ['id' => $this->_contributionID, 'sequential' => 1]);
    // assert that contribution created before handling payment via paypal standard has no transaction id set and pending status
    $this->assertSame('', $contribution['values'][0]['trxn_id']);
    $this->assertEquals($pendingStatusID, $contribution['values'][0]['contribution_status_id']);
    $payPalIPNParams = $this->getPaypalTransaction();
    $payPalIPNParams['contactID'] = $contactTobeDeleted;
    $this->callAPISuccess('Contact', 'delete', ['id' => $contactTobeDeleted, 'skip_undelete' => 1]);
    global $_REQUEST;
    $_REQUEST = ['q' => CRM_Utils_System::url('civicrm/payment/ipn/' . $this->_paymentProcessorID)] + $payPalIPNParams;
    // Now process the IPN noting that the contact id that was supplied with the IPN has been deleted but there is still a valid one on the contribution id
    CRM_Core_Payment::handlePaymentMethod('PaymentNotification', ['processor_id' => $this->_paymentProcessorID]);

    $contribution = $this->callAPISuccess('contribution', 'get', ['id' => $this->_contributionID, 'sequential' => 1]);
    // assert that contribution is completed after getting response from paypal standard which has transaction id set and completed status
    $this->assertEquals($_REQUEST['txn_id'], $contribution['values'][0]['trxn_id']);
    $this->assertEquals($completedStatusID, $contribution['values'][0]['contribution_status_id']);
  }

  /**
   * Test IPN response updates contribution_recur & contribution for first contribution
   *   matching on recur.processor_id = paypal.subscr_id
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testFirstIPNPaymentBySubscriptionID(): void {
    $this->setupRecurringPaymentProcessorTransaction(
      ['is_email_receipt' => TRUE, 'processor_id' => 'MYTESTSUBSCRIPTIONID'],
      ['total_amount' => '15.00', 'contribution_page_id' => $this->ids['ContributionPage'][0] ?? NULL]
    );
    $paypalIPN = new CRM_Core_Payment_PayPalIPN($this->getPaypalRecurTransaction([
      'contactID' => NULL,
      'contributionID' => NULL,
      'contributionRecurID' => NULL,
      'subscr_id' => 'MYTESTSUBSCRIPTIONID',
    ]));
    $paypalIPN->main();
    $recur = ContributionRecur::get()
      ->addWhere('contact_id', '=', $this->_contactID)
      ->addSelect('contribution_status_id:name')
      ->execute()->first();
    $this->assertSame('In Progress', $recur['contribution_status_id:name']);
    $contribution1 = $this->callAPISuccess('Contribution', 'getsingle', ['id' => $this->_contributionID]);
    $this->assertSame('1', $contribution1['contribution_status_id']);
    $this->assertSame('8XA571746W2698126', $contribution1['trxn_id']);
    $this->assertSame('0.63', $contribution1['fee_amount']);
    // source gets set by processor
    $this->assertSame('Online Contribution:', substr($contribution1['contribution_source'], 0, 20));
    $contributionRecur = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $this->_contributionRecurID]);
    $this->assertSame('5', $contributionRecur['contribution_status_id']);
  }

  /**
   * Store Custom data passed in from the PayPalIPN in a custom field
   */
  public function hookCiviCRMAlterIPNData($data): void {
    if (!empty($data['custom'])) {
      $customData = json_decode($data['custom'], TRUE);
      $customField = $this->callAPISuccess('CustomField', 'get', ['label' => 'TestCustomFieldIPNHook']);
      $this->callAPISuccess('Contribution', 'create', ['id' => $this->_contributionID, 'custom_' . $customField['id'] => $customData['cgid']]);
    }
  }

  /**
   * @return array
   */
  protected function createCustomField(): array {
    $customGroup = $this->customGroupCreate(['extends' => 'Contribution']);
    $fields = [
      'label' => 'TestCustomFieldIPNHook',
      'data_type' => 'String',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];
    $this->ids['CustomField']['Contribution'] = $this->callAPISuccess('CustomField', 'create', $fields)['id'];
    return $customGroup;
  }

}
