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
use Civi\Api4\FinancialItem;
use Civi\Api4\LineItem;
use Civi\Order\Event\AlterTaxRateEvent;

/**
 * Applies GST + QST through 'civi.financial.alterTaxRate' and checks the result.
 *
 * Taxes only apply when the event has a contact, so the recorded taxes show
 * that the contact reached the listener.
 */
trait CRMTraits_Financial_SalesTaxListenerTrait {

  /**
   * Events received by the listener.
   *
   * @var \Civi\Order\Event\AlterTaxRateEvent[]
   */
  protected array $taxEvents = [];

  /**
   * Amount received by the payment processor.
   *
   * @var float|null
   */
  protected ?float $chargedAmount = NULL;

  /**
   * @var callable|null
   */
  private $taxListener;

  /**
   * Add a tax account to the financial types and listen to the tax event.
   *
   * @param string[] $financialTypes
   */
  protected function addSalesTaxListener(array $financialTypes): void {
    $this->enableTaxAndInvoicing();
    foreach ($financialTypes as $financialType) {
      $this->addTaxAccountToFinancialType($this->getFinancialTypeID($financialType));
    }
    $this->taxListener = function (AlterTaxRateEvent $event): void {
      $this->taxEvents[] = $event;
      if ($event->getContactID()) {
        $event->setTaxDetails([['name' => 'GST', 'rate' => 5], ['name' => 'QST', 'rate' => 9.975]]);
      }
      else {
        $event->setTaxRate(0);
      }
    };
    Civi::dispatcher()->addListener('civi.financial.alterTaxRate', $this->taxListener);
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', [$this, 'recordPaymentProcessorAmount']);
  }

  /**
   * Stop listening, before tearDown() cleans up the financial entities.
   *
   * @after
   */
  public function removeSalesTaxListener(): void {
    if ($this->taxListener) {
      Civi::dispatcher()->removeListener('civi.financial.alterTaxRate', $this->taxListener);
      $this->taxListener = NULL;
    }
  }

  /**
   * Implements hook_civicrm_alterPaymentProcessorParams().
   */
  public function recordPaymentProcessorAmount($paymentObject, &$rawParams, $cookedParams): void {
    $this->chargedAmount = (float) ($rawParams['amount'] ?? $rawParams['total_amount']);
  }

  /**
   * Assert the contribution, its line items and financial items include GST + QST.
   *
   * @param int $contributionID
   * @param float $expectedTaxAmount
   */
  protected function assertSalesTaxRecorded(int $contributionID, float $expectedTaxAmount): void {
    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('total_amount', 'tax_amount')
      ->execute()->single();
    $lineItems = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->addSelect('line_total', 'tax_amount', 'tax_details')
      ->execute();
    $this->assertNotCount(0, $lineItems);

    $lineTotal = 0;
    foreach ($lineItems as $lineItem) {
      $lineTotal += $lineItem['line_total'];
      if (!$lineItem['line_total']) {
        continue;
      }
      $this->assertSame(['GST', 'QST'], array_column($lineItem['tax_details'], 'name'));
      $this->assertEquals($lineItem['tax_amount'], round(array_sum(array_column($lineItem['tax_details'], 'amount')), 2));
    }
    $this->assertEquals($expectedTaxAmount, $contribution['tax_amount']);
    $this->assertEquals(round($lineTotal + $expectedTaxAmount, 2), $contribution['total_amount']);

    $taxItems = FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', 'IN', $lineItems->column('id'))
      ->addWhere('financial_account_id.is_tax', '=', TRUE)
      ->addSelect('amount')
      ->execute();
    $this->assertEquals($expectedTaxAmount, round(array_sum($taxItems->column('amount')), 2));
  }

  /**
   * Assert the payment processor was asked for the amount including taxes.
   *
   * The amount is compared in cents, as charged by payment processors.
   *
   * @param int $contributionID
   */
  protected function assertPaymentProcessorAmountIncludesTax(int $contributionID): void {
    $totalAmount = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('total_amount')
      ->execute()->single()['total_amount'];
    $this->assertSame((float) $totalAmount, round($this->chargedAmount, 2));
  }

  /**
   * Assert the tax events received the paying contact, and no other contact.
   *
   * @param int $contactID
   */
  protected function assertTaxEventsHaveContact(int $contactID): void {
    $contactIDs = array_unique(array_filter(array_map(fn($event) => $event->getContactID(), $this->taxEvents)));
    $this->assertSame([$contactID], array_values($contactIDs));
  }

  /**
   * Assert the tax events received the event registered for, and no other event.
   *
   * @param int $eventID
   */
  protected function assertTaxEventsHaveEvent(int $eventID): void {
    $eventIDs = array_unique(array_filter(array_map(fn($event) => $event->getEventID(), $this->taxEvents)));
    $this->assertSame([$eventID], array_values($eventIDs));
  }

}
