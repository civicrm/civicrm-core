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
use Civi\Api4\EntityFinancialTrxn;
use Civi\Api4\FinancialTrxn;
use Civi\Api4\OptionValue;
use Civi\Api4\Payment;

/**
 * Class CRM_Core_BAO_FinancialTrxnTest
 * @group headless
 */
class CRM_Core_BAO_FinancialTrxnTest extends CiviUnitTestCase {
  use CRMTraits_Financial_OrderTrait;

  protected $_apiversion = 4;

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Check method create().
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreate(): void {
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'financial_type_id:name' => 'Donation',
      'total_amount' => 100,
    ]);
    $financialTrxn = CRM_Core_BAO_FinancialTrxn::create([
      'contribution_id' => $contribution['id'],
      'to_financial_account_id' => $this->getFinancialAccountID('Donation'),
      'trxn_date' => 20091021184930,
      'trxn_type' => 'Debit',
      'total_amount' => 10,
      'net_amount' => 90.00,
      'currency' => 'USD',
      'payment_processor' => 'Dummy',
      'trxn_id' => 'test_01014000',
    ]);

    $this->assertSame(10.0, FinancialTrxn::get(FALSE)
      ->addWhere('id', '=', $financialTrxn->id)
      ->addSelect('total_amount')
      ->execute()->single()['total_amount']);
  }

  /**
   * Test the paid_amount is updated when a pay later contribution is completed.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaidAmount(): void {
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'financial_type_id:name' => 'Donation',
      'contribution_status_id:name' => 'Pending',
      'payment_instrument_id:name' => 'Credit Card',
      'is_pay_later' => TRUE,
      'receive_date' => '2008-05-22',
      'total_amount' => 200.00,
      'fee_amount' => 5,
      'net_amount' => 195,
    ]);
    $this->assertSame(0.0, $this->getContributionValue($contribution['id'], 'paid_amount'));

    Contribution::update(FALSE)
      ->addWhere('id', '=', $contribution['id'])
      ->addValue('contribution_status_id:name', 'Completed')
      ->execute();
    $this->assertSame(200.0, $this->getContributionValue($contribution['id'], 'paid_amount'));
  }

  /**
   * Test the paid_amount on a participant order with more than one payment.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaidAmountParticipantOrder(): void {
    $orderID = $this->createPartiallyPaidParticipantOrder()['id'];
    Payment::create(FALSE)
      ->addValue('contribution_id', $orderID)
      ->addValue('total_amount', 100.00)
      ->execute();
    $this->assertSame(250.0, $this->getContributionValue($orderID, 'paid_amount'));
  }

  /**
   * Test for createDeferredTrxn().
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateDeferredTrxn(): void {
    Civi::settings()->set('deferred_revenue_enabled', TRUE);
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'receive_date' => '2016-01-20',
      'total_amount' => 622,
      'financial_type_id:name' => 'Event Fee',
      'contribution_status_id:name' => 'Pending',
    ]);
    Payment::create(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 622)
      ->addValue('trxn_date', '2016-01-20')
      ->execute();
    $lineItems[1] = CRM_Price_BAO_LineItem::getLineItemsByContributionID($contribution['id']);
    $lineItemId = key($lineItems[1]);
    $lineItems[1][$lineItemId]['financial_item_id'] = CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_financial_item WHERE entity_table = 'civicrm_line_item' AND entity_id = {$lineItemId}");

    $paymentTrxn = FinancialTrxn::get(FALSE)
      ->addWhere('total_amount', '=', 622)
      ->execute()->single();
    $this->assertSame('20160120', date('Ymd', strtotime($paymentTrxn['trxn_date'])));

    $contributionObj = $this->getContributionObject($contribution['id']);
    $contributionObj->revenue_recognition_date = date('Ymd', strtotime('+1 month'));
    CRM_Core_BAO_FinancialTrxn::createDeferredTrxn($lineItems, $contributionObj);
    $deferredTrxn = FinancialTrxn::get(FALSE)
      ->addWhere('total_amount', '=', 622)
      ->addWhere('id', '!=', $paymentTrxn['id'])
      ->execute()->single();
    $this->assertSame(date('Ymd', strtotime('+1 month')), date('Ymd', strtotime($deferredTrxn['trxn_date'])));
  }

  /**
   * Test the v3 Contribution api updates the card details on the latest payment.
   */
  public function testUpdateCreditCardDetailsUsingContributionAPI(): void {
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'receive_date' => '2016-01-20',
      'total_amount' => 100,
      'financial_type_id:name' => 'Donation',
    ]);
    $paymentTrxn = $this->getLatestPaymentTrxn($contribution['id']);
    $this->assertNull($paymentTrxn['card_type_id']);
    $this->assertNull($paymentTrxn['pan_truncation']);

    $this->callApiV3Success('Contribution', 'create', [
      'card_type_id' => $this->getMasterCardTypeID(),
      'pan_truncation' => '4567',
      'id' => $contribution['id'],
    ]);
    $paymentTrxn = $this->getLatestPaymentTrxn($contribution['id']);
    $this->assertSame($this->getMasterCardTypeID(), $paymentTrxn['card_type_id']);
    $this->assertSame('4567', $paymentTrxn['pan_truncation']);
  }

  /**
   * Test for updateCreditCardDetails().
   *
   * @throws \CRM_Core_Exception
   */
  public function testUpdateCreditCardDetails(): void {
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'receive_date' => '2016-01-20',
      'total_amount' => 100,
      'financial_type_id:name' => 'Donation',
    ]);
    $paymentTrxn = $this->getLatestPaymentTrxn($contribution['id']);
    $this->assertNull($paymentTrxn['card_type_id']);
    $this->assertNull($paymentTrxn['pan_truncation']);

    CRM_Core_BAO_FinancialTrxn::updateCreditCardDetails($contribution['id'], 4567, $this->getMasterCardTypeID());
    $paymentTrxn = $this->getLatestPaymentTrxn($contribution['id']);
    $this->assertSame($this->getMasterCardTypeID(), $paymentTrxn['card_type_id']);
    $this->assertSame('4567', $paymentTrxn['pan_truncation']);
  }

  /**
   * Test the balance_amount reflects a partial payment.
   *
   * @throws \CRM_Core_Exception
   */
  public function testBalanceAmount(): void {
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'currency' => 'USD',
      'financial_type_id:name' => 'Donation',
      'contribution_status_id:name' => 'Pending',
      'payment_instrument_id:name' => 'Check',
      'total_amount' => 300.00,
      'fee_amount' => 0.00,
      'net_amount' => 300.00,
    ]);
    Payment::create(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 299.99)
      ->execute();
    $this->assertSame(0.01, $this->getContributionValue($contribution['id'], 'balance_amount'));
  }

  /**
   * Test that financial trxns for fee amounts have the correct financial account.
   *
   * @throws \CRM_Core_Exception
   */
  public function testFeeAmountTrxns(): void {
    // The fee trxn should use the credit card's financial account, not that of
    // the default payment method.
    $expectedFinancialAccountID = $this->getPaymentInstrumentFinancialAccountID(['name' => 'Credit Card']);
    $defaultFinancialAccountID = $this->getPaymentInstrumentFinancialAccountID(['is_default' => TRUE]);
    // If these two are the same, there's no bug but this test is no longer valid and needs rewriting.
    $this->assertNotEquals($expectedFinancialAccountID, $defaultFinancialAccountID, 'invalid test: Financial Account ID of credit card matches default payment method Financial Account ID');

    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $this->individualCreate(),
      'total_amount' => 100,
      'financial_type_id:name' => 'Donation',
      'payment_instrument_id:name' => 'Credit Card',
      'fee_amount' => 3,
    ]);
    $this->assertSame($expectedFinancialAccountID, $this->getFeeTrxnFromAccountID($contribution['id'], 3));

    // dev/financial#160 - ensure the from_financial_account_id is correct on a trxn generated by a contribution edit.
    Contribution::update(FALSE)
      ->addWhere('id', '=', $contribution['id'])
      ->addValue('fee_amount', 5)
      ->execute();
    // 2 = 5 - 3.
    $this->assertSame($expectedFinancialAccountID, $this->getFeeTrxnFromAccountID($contribution['id'], 2));
  }

  /**
   * Get a calculated value (e.g. paid_amount, balance_amount) for a contribution.
   *
   * @param int $contributionID
   * @param string $field
   *
   * @return mixed
   * @throws \CRM_Core_Exception
   */
  private function getContributionValue(int $contributionID, string $field) {
    return Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect($field)
      ->execute()->single()[$field];
  }

  /**
   * Get the most recent payment trxn for a contribution.
   *
   * @param int $contributionID
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  private function getLatestPaymentTrxn(int $contributionID): array {
    return FinancialTrxn::get(FALSE)
      ->addJoin('EntityFinancialTrxn AS entity_financial_trxn', 'INNER', ['id', '=', 'entity_financial_trxn.financial_trxn_id'])
      ->addWhere('entity_financial_trxn.entity_table', '=', 'civicrm_contribution')
      ->addWhere('entity_financial_trxn.entity_id', '=', $contributionID)
      ->addWhere('is_payment', '=', TRUE)
      ->addSelect('card_type_id', 'pan_truncation')
      ->addOrderBy('id', 'DESC')
      ->setLimit(1)
      ->execute()->single();
  }

  private function getMasterCardTypeID(): int {
    return (int) CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_FinancialTrxn', 'card_type_id', 'MasterCard');
  }

  /**
   * Get the financial account for a payment instrument.
   *
   * @param array $criteria
   *   Field => value to identify the payment instrument option value.
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  private function getPaymentInstrumentFinancialAccountID(array $criteria): int {
    $optionValue = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'payment_instrument');
    foreach ($criteria as $field => $value) {
      $optionValue->addWhere($field, '=', $value);
    }
    return EntityFinancialAccount::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_option_value')
      ->addWhere('entity_id', '=', $optionValue->execute()->single()['id'])
      ->addSelect('financial_account_id')
      ->execute()->single()['financial_account_id'];
  }

  /**
   * Get the from financial account of the fee trxn of the given amount.
   *
   * @param int $contributionID
   * @param float $feeAmount
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  private function getFeeTrxnFromAccountID(int $contributionID, float $feeAmount): int {
    return EntityFinancialTrxn::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contribution')
      ->addWhere('entity_id', '=', $contributionID)
      ->addWhere('financial_trxn_id.total_amount', '=', $feeAmount)
      ->addSelect('financial_trxn_id.from_financial_account_id')
      ->execute()->first()['financial_trxn_id.from_financial_account_id'];
  }

}
