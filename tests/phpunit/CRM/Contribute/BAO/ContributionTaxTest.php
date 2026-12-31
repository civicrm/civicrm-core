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
use Civi\Api4\EntityFinancialTrxn;
use Civi\Api4\FinancialItem;
use Civi\Api4\FinancialTrxn;
use Civi\Api4\Generic\Result;
use Civi\Api4\LineItem;
use Civi\Api4\Order;
use Civi\Api4\Payment;
use Civi\Test\ContributionPageTestTrait;

/**
 * Tax on contributions, including those made through a contribution page.
 *
 * @group headless
 */
class CRM_Contribute_BAO_ContributionTaxTest extends CiviUnitTestCase {
  use CRMTraits_Financial_OrderTrait;
  use CRMTraits_Financial_PriceSetTrait;
  use ContributionPageTestTrait;

  protected $_apiversion = 4;

  /**
   * @throws \CRM_Core_Exception
   */
  public function setUp(): void {
    parent::setUp();
    $this->ids['Contact']['individual'] = $this->individualCreate();
    $this->organizationCreate();
    $this->paymentProcessorCreate();
    $this->createTaxedFinancialType('full_tax', 'type_with_tax', 'vat full tax rate account', 20);
    $this->createTaxedFinancialType('half_tax', 'grass_variety_2', 'vat half tax_rate account', 5);
    $this->enableTaxAndInvoicing();
  }

  /**
   * Cleanup after function.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Create a financial type with a sales tax account.
   *
   * @param string $identifier
   * @param string $financialTypeName
   * @param string $taxAccountName
   * @param float $taxRate
   */
  private function createTaxedFinancialType(string $identifier, string $financialTypeName, string $taxAccountName, float $taxRate): void {
    $this->createTestEntity('FinancialAccount', [
      'name' => $taxAccountName,
      'contact_id' => $this->ids['Contact']['organization_0'],
      'financial_account_type_id:name' => 'Liability',
      'is_tax' => TRUE,
      'tax_rate' => $taxRate,
      'is_reserved' => FALSE,
      'is_active' => TRUE,
      'is_default' => FALSE,
    ], $identifier);
    $this->createTestEntity('FinancialType', [
      'name' => $financialTypeName,
      'is_reserved' => FALSE,
      'is_active' => TRUE,
    ], $identifier);
    $this->createTestEntity('EntityFinancialAccount', [
      'entity_table' => 'civicrm_financial_type',
      'entity_id' => $this->ids['FinancialType'][$identifier],
      'account_relationship:name' => 'Sales Tax Account is',
      'financial_account_id' => $this->ids['FinancialAccount'][$identifier],
    ], $identifier);
  }

  /**
   * Create a contribution page and a pending order for 100 against it.
   *
   * The order uses the financial type with 20% tax.
   *
   * @param array $contributionValues
   *
   * @return int
   *   Contribution ID.
   */
  private function createContributionPageOrder(array $contributionValues = []): int {
    $this->contributionPageCreatePaid([
      'title' => 'Test Contribution Page',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_processor' => [$this->ids['PaymentProcessor']['test']],
      'currency' => 'NZD',
      'goal_amount' => 350,
      'is_pay_later' => TRUE,
      'pay_later_text' => 'I will pay later',
      'pay_later_receipt' => 'I will pay later',
      'is_billing_required' => TRUE,
    ]);
    return Order::create(FALSE)
      ->setContributionValues($contributionValues + [
        'contact_id' => $this->ids['Contact']['individual'],
        'receive_date' => '2012-05-11',
        'financial_type_id' => $this->ids['FinancialType']['full_tax'],
        'contribution_page_id' => $this->getContributionPageID(),
        'trxn_id' => '12345',
        'invoice_id' => '67890',
        'source' => 'SSF',
      ])
      ->setLineItems([['line_total' => 100]])
      ->execute()->single()['id'];
  }

  /**
   * Test a contribution paid online through a contribution page.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionOnline(): void {
    $contributionID = $this->createContributionPageOrder();
    Payment::create(FALSE)
      ->setValues([
        'contribution_id' => $contributionID,
        'total_amount' => 120,
        'payment_processor_id' => $this->ids['PaymentProcessor']['test'],
        'trxn_id' => '12345',
      ])
      ->execute();

    $this->assertContributionValues($contributionID, 'Completed');
    $this->assertFinancialRecords($contributionID, 'Payment Processor Account', 'Completed', 'Paid');
  }

  /**
   * Create a contribution with line items of different financial types.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionWithMultipleLineItems(): void {
    // The price set has options of 100 and 200: 20% tax on the first, 5% on the second.
    $this->createContributionWithTwoLineItemsAgainstPriceSet([
      'contact_id' => $this->ids['Contact']['individual'],
      'total_amount' => 330,
    ], [$this->ids['FinancialType']['full_tax'], $this->ids['FinancialType']['half_tax']]);

    $lineItems = LineItem::get(FALSE)
      ->addWhere('contribution_id.contact_id', '=', $this->ids['Contact']['individual'])
      ->addOrderBy('id')
      ->execute();
    $this->assertCount(2, $lineItems);
    $this->assertSame([20.0, 10.0], $lineItems->column('tax_amount'));
  }

  /**
   * Test a pay later contribution through a contribution page.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionPayLaterOnline(): void {
    $contributionID = $this->createContributionPageOrder(['is_pay_later' => TRUE]);

    $this->assertContributionValues($contributionID, 'Pending');
    $this->assertFinancialRecords($contributionID, 'Accounts Receivable', 'Pending', 'Unpaid');
  }

  /**
   * Test a pending online contribution has no financial transaction until paid.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionPendingOnline(): void {
    $contributionID = $this->createContributionPageOrder();

    $this->assertContributionValues($contributionID, 'Pending');
    $this->assertCount(0, $this->getFinancialTransactions($contributionID), 'No Trxn to be created until IPN callback');
  }

  /**
   * Update a contribution.
   *
   * Function tests that line items, financial records are updated when
   * contribution amount is changed.
   *
   * @throws CRM_Core_Exception
   */
  public function testCreateUpdateContributionChangeTotal(): void {
    $contributionID = $this->createPaidOrder([
      'contact_id' => $this->ids['Contact']['individual'],
      'receive_date' => '2012-05-11',
      'financial_type_id:name' => 'type_with_tax',
      'source' => 'SSF',
    ], 100, ['total_amount' => 120]);
    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
    $this->assertSame(100.0, $lineItem['line_total']);
    $this->assertSame(20.0, $lineItem['tax_amount']);
    $this->assertSame(120.0, $this->getFinancialTransactionTotal($contributionID));

    Contribution::update(FALSE)
      ->addWhere('id', '=', $contributionID)
      // without tax rate i.e Donation
      ->setValues(['total_amount' => 300, 'financial_type_id:name' => 'Donation'])
      ->execute();

    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();

    $this->assertSame(300.0, $lineItem['line_total']);
    $this->assertCount(3, $this->getFinancialTransactions($contributionID));
    $this->assertSame(300.0, $this->getFinancialTransactionTotal($contributionID));
    $financialItems = FinancialItem::get(FALSE)
      ->addWhere('entity_id', '=', $lineItem['id'])
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addSelect('amount', 'financial_account_id:name', 'description')
      ->addOrderBy('id')
      ->execute();

    // The original 100 line item and the 20 sales tax on it, both reversed,
    // then a new item for the new line.
    $this->assertSame([100.0, 20.0, -100.0, -20.0, 300.0], $financialItems->column('amount'));
    $this->assertSame([
      'Contribution Amount',
      'Sales Tax',
      'Contribution Amount',
      'Sales Tax',
      'Contribution Amount',
    ], $financialItems->column('description'));
    $this->assertSame([
      'type_with_tax',
      'vat full tax rate account',
      'type_with_tax',
      'vat full tax rate account',
      'Donation',
    ], $financialItems->column('financial_account_id:name'));
  }

  /**
   * Assert the contribution created by createContributionPageOrder().
   *
   * @param int $contributionID
   * @param string $status
   *
   * @throws \CRM_Core_Exception
   */
  private function assertContributionValues(int $contributionID, string $status): void {
    $contribution = Contribution::get(FALSE)
      ->addSelect('contact_id', 'total_amount', 'tax_amount', 'financial_type_id', 'trxn_id', 'invoice_id', 'source', 'contribution_status_id:name')
      ->addWhere('id', '=', $contributionID)
      ->execute()->single();
    $this->assertSame($this->ids['Contact']['individual'], $contribution['contact_id']);
    $this->assertSame(120.0, $contribution['total_amount']);
    $this->assertSame(20.0, $contribution['tax_amount']);
    $this->assertSame($this->ids['FinancialType']['full_tax'], $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame($status, $contribution['contribution_status_id:name']);
  }

  /**
   * Assert the contribution's transaction and the financial item for its line.
   *
   * @param int $contributionID
   * @param string $toAccountName
   * @param string $transactionStatus
   * @param string $itemStatus
   *
   * @throws \CRM_Core_Exception
   */
  private function assertFinancialRecords(int $contributionID, string $toAccountName, string $transactionStatus, string $itemStatus): void {
    $transaction = $this->getFinancialTransactions($contributionID)->single();
    $this->assertSame($toAccountName, $transaction['to_financial_account_id:name']);
    $this->assertSame(120.0, $transaction['total_amount']);
    $this->assertSame($transactionStatus, $transaction['status_id:name']);

    $financialItemID = EntityFinancialTrxn::get(FALSE)
      ->addWhere('financial_trxn_id', '=', $transaction['id'])
      ->addWhere('entity_table', '=', 'civicrm_financial_item')
      ->addOrderBy('id')
      ->execute()->first()['entity_id'];
    $financialItem = FinancialItem::get(FALSE)
      ->addSelect('amount', 'status_id:name', 'financial_account_id:name')
      ->addWhere('id', '=', $financialItemID)
      ->execute()->single();
    $this->assertSame(100.0, $financialItem['amount']);
    $this->assertSame($itemStatus, $financialItem['status_id:name']);
    $this->assertSame('type_with_tax', $financialItem['financial_account_id:name']);
  }

  /**
   * Get the financial transactions for a contribution.
   *
   * @param int $contributionID
   *
   * @return \Civi\Api4\Generic\Result
   * @throws \CRM_Core_Exception
   */
  private function getFinancialTransactions(int $contributionID): Result {
    return FinancialTrxn::get(FALSE)
      ->addSelect('id', 'total_amount', 'to_financial_account_id:name', 'status_id:name')
      ->addJoin('EntityFinancialTrxn AS entity_financial_trxn', 'INNER', ['id', '=', 'entity_financial_trxn.financial_trxn_id'])
      ->addWhere('entity_financial_trxn.entity_table', '=', 'civicrm_contribution')
      ->addWhere('entity_financial_trxn.entity_id', '=', $contributionID)
      ->addOrderBy('id')
      ->execute();
  }

  /**
   * Get the sum of the financial transactions for a contribution.
   *
   * @param int $contributionID
   *
   * @return float
   * @throws \CRM_Core_Exception
   */
  private function getFinancialTransactionTotal(int $contributionID): float {
    return array_sum($this->getFinancialTransactions($contributionID)->column('total_amount'));
  }

}
