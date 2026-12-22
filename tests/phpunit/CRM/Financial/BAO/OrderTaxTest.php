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
use Civi\Api4\LineItem;
use Civi\Api4\Order;
use Civi\Order\Event\AlterTaxRateEvent;

/**
 * Tax calculation and the 'civi.financial.alterTaxRate' event.
 *
 * Without listener the financial type rate must apply everywhere, as before.
 * With a listener its rate must apply everywhere the tax is calculated.
 *
 * @group headless
 */
class CRM_Financial_BAO_OrderTaxTest extends CiviUnitTestCase {

  /**
   * Contact IDs received by the listener.
   *
   * @var array
   */
  private array $contactIDs = [];

  /**
   * @var callable|null
   */
  private $listener;

  /**
   * Quebec sales taxes, applied by the test listener.
   *
   * @var array
   */
  private array $quebecTaxes = [
    ['name' => 'GST', 'rate' => 5],
    ['name' => 'QST', 'rate' => 9.975],
  ];

  public function setUp(): void {
    parent::setUp();
    $this->enableTaxAndInvoicing();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Donation'));
  }

  public function tearDown(): void {
    $this->removeListener();
    // Financial entities first: the tax accounts can't be deleted while transactions use them.
    $this->quickCleanUpFinancialEntities();
    $this->disableTaxAndInvoicing();
    parent::tearDown();
  }

  public function testAllocateTaxAmount(): void {
    $details = CRM_Financial_BAO_Order::allocateTaxAmount($this->quebecTaxes, 29.95);
    $this->assertSame([10.0, 19.95], array_column($details, 'amount'));

    $details = CRM_Financial_BAO_Order::allocateTaxAmount([['rate' => 1], ['rate' => 1], ['rate' => 1]], 1);
    $this->assertSame([0.33, 0.33, 0.34], array_column($details, 'amount'));
  }

  public function testFinancialTypeRateWithoutListener(): void {
    $lineItem = ['financial_type_id' => $this->getFinancialTypeID('Donation'), 'line_total' => 200];
    $this->assertSame(['tax_rate' => 10.0], CRM_Financial_BAO_Order::getTaxForLineItem($lineItem));
    CRM_Financial_BAO_Order::applyTaxToLineItem($lineItem);
    $this->assertSame(10.0, $lineItem['tax_rate']);
    $this->assertArrayNotHasKey('tax_details', $lineItem);

    $lineItem = ['financial_type_id' => $this->getFinancialTypeID('Member Dues')];
    $this->assertSame(['tax_rate' => 0.0], CRM_Financial_BAO_Order::getTaxForLineItem($lineItem));
  }

  /**
   * The listener is only invoked for financial types with a sales tax account.
   */
  public function testListenerNotInvokedWithoutSalesTaxAccount(): void {
    $this->addListener(fn(AlterTaxRateEvent $event) => $event->setTaxRate(20));
    $lineItem = ['financial_type_id' => $this->getFinancialTypeID('Member Dues')];
    $this->assertSame(0.0, CRM_Financial_BAO_Order::getTaxForLineItem($lineItem)['tax_rate']);
    $this->assertSame([], $this->contactIDs);
  }

  public function testInvalidTaxDetails(): void {
    $this->addListener(fn(AlterTaxRateEvent $event) => $event->setTaxDetails([['name' => 'GST', 'rate' => 150]]));
    $this->expectException(CRM_Core_Exception::class);
    CRM_Financial_BAO_Order::getTaxForLineItem(['financial_type_id' => $this->getFinancialTypeID('Donation')]);
  }

  /**
   * Without listener an order is calculated with the financial type rate and
   * no tax details are stored.
   */
  public function testOrderWithoutListener(): void {
    $priceFieldValueID = $this->createPriceFieldValue(200);
    $order = $this->createOrder($this->individualCreate(), $priceFieldValueID);

    $this->assertContributionAmounts($order['id'], 220, 20);
    $lineItem = $this->getLineItem($order['id']);
    $this->assertSame(20.0, $lineItem['tax_amount']);
    $this->assertNull($lineItem['tax_details']);
    $this->assertSame(10.0, $this->getLegacyLineItem($order['id'])['tax_rate']);
    $this->assertSame(10.0, $this->getPriceOption($priceFieldValueID)['tax_rate']);

    $membershipTypeID = $this->membershipTypeCreate(['financial_type_id' => $this->getFinancialTypeID('Donation'), 'minimum_fee' => 200]);
    $membershipType = CRM_Member_BAO_MembershipType::getMembershipType($membershipTypeID);
    $this->assertSame(10.0, $membershipType['tax_rate']);
    $this->assertEquals(220, round($membershipType['minimum_fee_with_tax'], 2));
  }

  /**
   * Tax components set by a listener are used and stored everywhere.
   */
  public function testListenerTaxDetailsAreAppliedConsistently(): void {
    $this->addListener(fn(AlterTaxRateEvent $event) => $event->setTaxDetails($this->quebecTaxes));
    $financialTypeID = $this->getFinancialTypeID('Donation');
    $expectedDetails = [
      ['name' => 'GST', 'rate' => 5, 'amount' => 10],
      ['name' => 'QST', 'rate' => 9.975, 'amount' => 19.95],
    ];

    $lineItem = ['financial_type_id' => $financialTypeID, 'line_total' => 200];
    $this->assertEquals(['tax_rate' => 14.975, 'tax_details' => $expectedDetails], CRM_Financial_BAO_Order::getTaxForLineItem($lineItem));
    CRM_Financial_BAO_Order::applyTaxToLineItem($lineItem);
    $this->assertSame(14.975, $lineItem['tax_rate']);
    $this->assertEquals($expectedDetails, $lineItem['tax_details']);

    // Price set and membership type metadata is generic, so it keeps the configured rate.
    $this->contactIDs = [];
    $priceFieldValueID = $this->createPriceFieldValue(200);
    $this->assertSame(10.0, $this->getPriceOption($priceFieldValueID)['tax_rate']);
    $membershipTypeID = $this->membershipTypeCreate(['financial_type_id' => $financialTypeID, 'minimum_fee' => 200]);
    $this->assertSame(10.0, CRM_Member_BAO_MembershipType::getMembershipType($membershipTypeID)['tax_rate']);
    $this->assertSame([], $this->contactIDs);

    // Price options of an order, as displayed on forms.
    $contactID = $this->individualCreate();
    $order = new CRM_Financial_BAO_Order();
    $order->setContactID($contactID);
    $order->setPriceSetID($this->ids['PriceSet']['default']);
    $option = $order->getPriceFieldsMetadata()[$this->ids['PriceField']['default']]['options'][$priceFieldValueID];
    $this->assertSame(14.975, $option['tax_rate']);
    $this->assertEquals(29.95, round($option['tax_amount'], 2));
    $this->assertSame([$contactID], $this->contactIDs);

    // Order api.
    $order = $this->createOrder($contactID, $priceFieldValueID);
    $this->assertContributionAmounts($order['id'], 229.95, 29.95);
    $lineItem = $this->getLineItem($order['id']);
    $this->assertSame(29.95, $lineItem['tax_amount']);
    $this->assertEquals($expectedDetails, $lineItem['tax_details']);
    $this->assertContains($contactID, $this->contactIDs);

    // Contribution api, without line items.
    $contribution = $this->callAPISuccess('Contribution', 'create', [
      'contact_id' => $contactID,
      'financial_type_id' => $financialTypeID,
      'total_amount' => 200,
    ]);
    $this->assertContributionAmounts($contribution['id'], 229.95, 29.95);
    $this->assertEquals($expectedDetails, $this->getLineItem($contribution['id'])['tax_details']);

    // Once stored, the tax no longer depends on the listener.
    $this->removeListener();
    $this->assertSame(14.975, $this->getLegacyLineItem($order['id'])['tax_rate']);
    $params = [
      'id' => $lineItem['id'],
      'label' => 'Updated',
      'financial_type_id' => $financialTypeID,
      'line_total' => 200,
    ];
    CRM_Price_BAO_LineItem::create($params);
    $lineItem = $this->getLineItem($order['id']);
    $this->assertSame(29.95, $lineItem['tax_amount']);
    $this->assertEquals($expectedDetails, $lineItem['tax_details']);
  }

  /**
   * A listener that only changes the rate gets the rate stored as a single component.
   */
  public function testListenerTaxRate(): void {
    $this->addListener(fn(AlterTaxRateEvent $event) => $event->setTaxRate(7));
    $expectedDetails = [['name' => 'Sales Tax', 'rate' => 7, 'amount' => 14]];
    $lineItem = ['financial_type_id' => $this->getFinancialTypeID('Donation'), 'line_total' => 200];
    $this->assertEquals(['tax_rate' => 7.0, 'tax_details' => $expectedDetails], CRM_Financial_BAO_Order::getTaxForLineItem($lineItem));

    $order = $this->createOrder($this->individualCreate(), $this->createPriceFieldValue(200));
    $this->assertContributionAmounts($order['id'], 214, 14);
    $this->assertEquals($expectedDetails, $this->getLineItem($order['id'])['tax_details']);
  }

  /**
   * The rate can depend on the transaction, e.g. on the contact's address.
   */
  public function testListenerTaxRateDependingOnContact(): void {
    $exemptContactID = $this->individualCreate([], 'exempt');
    $this->addListener(function(AlterTaxRateEvent $event) use ($exemptContactID) {
      if ($event->getContactID() === $exemptContactID) {
        $event->setTaxRate(0);
      }
    });
    $priceFieldValueID = $this->createPriceFieldValue(200);

    $order = $this->createOrder($this->individualCreate(), $priceFieldValueID);
    $this->assertContributionAmounts($order['id'], 220, 20);
    $this->assertNull($this->getLineItem($order['id'])['tax_details']);

    $order = $this->createOrder($exemptContactID, $priceFieldValueID);
    $this->assertContributionAmounts($order['id'], 200, 0);
    $this->assertEquals([['name' => 'Sales Tax', 'rate' => 0, 'amount' => 0]], $this->getLineItem($order['id'])['tax_details']);
    $this->assertSame(0.0, $this->getLegacyLineItem($order['id'])['tax_rate']);
  }

  /**
   * @param callable $callback
   */
  private function addListener(callable $callback): void {
    $this->listener = function(AlterTaxRateEvent $event) use ($callback) {
      $this->contactIDs[] = $event->getContactID();
      $callback($event);
    };
    Civi::dispatcher()->addListener('civi.financial.alterTaxRate', $this->listener);
  }

  private function removeListener(): void {
    if ($this->listener) {
      Civi::dispatcher()->removeListener('civi.financial.alterTaxRate', $this->listener);
      $this->listener = NULL;
    }
  }

  /**
   * Create a price option of the Donation financial type.
   *
   * @param float $amount
   *
   * @return int
   */
  private function createPriceFieldValue(float $amount): int {
    $priceSet = $this->createTestEntity('PriceSet', [
      'title' => 'Taxed price set',
      'name' => 'taxed_price_set',
      'extends:name' => ['CiviContribute'],
      'financial_type_id:name' => 'Donation',
    ]);
    $priceField = $this->createTestEntity('PriceField', [
      'price_set_id' => $priceSet['id'],
      'label' => 'Ticket',
      'name' => 'ticket',
      'html_type' => 'Radio',
      'financial_type_id:name' => 'Donation',
    ]);
    return $this->createTestEntity('PriceFieldValue', [
      'price_field_id' => $priceField['id'],
      'label' => 'Ticket',
      'name' => 'ticket',
      'amount' => $amount,
      'financial_type_id:name' => 'Donation',
    ])['id'];
  }

  /**
   * @param int $priceFieldValueID
   *
   * @return array
   */
  private function getPriceOption(int $priceFieldValueID): array {
    $priceFieldID = $this->ids['PriceField']['default'];
    $priceSet = CRM_Price_BAO_PriceSet::getCachedPriceSetDetail($this->ids['PriceSet']['default']);
    return $priceSet['fields'][$priceFieldID]['options'][$priceFieldValueID];
  }

  /**
   * @param int $contactID
   * @param int $priceFieldValueID
   *
   * @return array
   */
  private function createOrder(int $contactID, int $priceFieldValueID): array {
    return Order::create()
      ->setContributionValues([
        'contact_id' => $contactID,
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'price_field_id' => $this->ids['PriceField']['default'],
        'price_field_value_id' => $priceFieldValueID,
      ])
      ->execute()->single();
  }

  /**
   * @param int $contributionID
   *
   * @return array
   */
  private function getLineItem(int $contributionID): array {
    return LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
  }

  /**
   * Get the line item as loaded by legacy code (e.g. for invoices).
   *
   * @param int $contributionID
   *
   * @return array
   */
  private function getLegacyLineItem(int $contributionID): array {
    $lineItems = CRM_Price_BAO_LineItem::getLineItems($contributionID, 'contribution', FALSE, TRUE, TRUE);
    return reset($lineItems);
  }

  /**
   * @param int $contributionID
   * @param float $totalAmount
   * @param float $taxAmount
   */
  private function assertContributionAmounts(int $contributionID, float $totalAmount, float $taxAmount): void {
    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('total_amount', 'tax_amount')
      ->execute()->single();
    $this->assertSame($totalAmount, $contribution['total_amount']);
    $this->assertSame($taxAmount, $contribution['tax_amount']);
  }

}
