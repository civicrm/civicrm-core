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

namespace Civi\Order\Event;

use Civi\Core\Event\GenericHookEvent;

/**
 * Event 'civi.financial.alterTaxRate'.
 *
 * Fired after the default tax rate of a line item has been determined
 * from its financial type, allowing extensions to change it (e.g. based on
 * the contact's address or the event location).
 *
 * Listeners can only change the taxes through setTaxRate() and setTaxDetails().
 * The line item itself is read-only.
 *
 * Only fired for financial types that have a sales tax account, as that is
 * where the tax is booked.
 *
 * Listeners must return the same taxes for the same line item and contact,
 * as the tax may be calculated more than once (price display, order
 * calculation, line item save).
 *
 * @see \CRM_Financial_BAO_Order::getTaxForLineItem()
 */
class AlterTaxRateEvent extends GenericHookEvent {

  /**
   * The line item, or the part of it known at the time (e.g. only
   * financial_type_id and price_field_value_id when displaying a price set).
   *
   * @var array
   */
  private array $lineItem;

  /**
   * @var int|null
   */
  private ?int $contactID;

  /**
   * @var int|null
   */
  private ?int $eventID;

  /**
   * Rate defined by the financial type, before any listener.
   *
   * @var float
   */
  private float $defaultTaxRate;

  /**
   * Current overall rate, as a percentage.
   *
   * @var float
   */
  private float $taxRate;

  /**
   * Optional breakdown, as a list of ['name' => string, 'rate' => float].
   *
   * Empty unless a listener sets it.
   *
   * @var array
   */
  private array $taxDetails = [];

  /**
   * @param array $lineItem
   * @param int|null $contactID
   * @param float $defaultTaxRate
   * @param int|null $eventID
   */
  public function __construct(array $lineItem, ?int $contactID, float $defaultTaxRate, ?int $eventID = NULL) {
    $this->lineItem = $lineItem;
    $this->contactID = $contactID;
    $this->eventID = $eventID;
    $this->defaultTaxRate = $defaultTaxRate;
    $this->taxRate = $defaultTaxRate;
  }

  /**
   * @return array
   */
  public function getLineItem(): array {
    return $this->lineItem;
  }

  /**
   * The paying contact, if known.
   *
   * @return int|null
   */
  public function getContactID(): ?int {
    return $this->contactID;
  }

  /**
   * The event registered for, if any.
   *
   * @return int|null
   */
  public function getEventID(): ?int {
    return $this->eventID;
  }

  /**
   * @return float
   */
  public function getDefaultTaxRate(): float {
    return $this->defaultTaxRate;
  }

  /**
   * @return float
   */
  public function getTaxRate(): float {
    return $this->taxRate;
  }

  /**
   * @return array
   */
  public function getTaxDetails(): array {
    return $this->taxDetails;
  }

  /**
   * Set a single tax rate, replacing any existing details.
   *
   * Core will generate a single default tax entry from this rate.
   * Use setTaxDetails() instead when several taxes apply.
   *
   * @param float $taxRate
   *   Percentage, e.g. 14.975.
   *
   * @throws \CRM_Core_Exception
   */
  public function setTaxRate(float $taxRate): void {
    self::assertValidRate($taxRate);
    $this->taxRate = $taxRate;
    $this->taxDetails = [];
  }

  /**
   * Set the list of taxes. The overall tax rate becomes the sum of their rates.
   *
   * @param array $taxDetails
   *   List of ['name' => string, 'rate' => float].
   *
   * @throws \CRM_Core_Exception
   */
  public function setTaxDetails(array $taxDetails): void {
    $clean = [];
    $total = 0.0;
    foreach ($taxDetails as $tax) {
      if (empty($tax['name']) || !isset($tax['rate']) || !is_numeric($tax['rate'])) {
        throw new \CRM_Core_Exception('Each tax requires a name and a numeric rate.');
      }
      $rate = (float) $tax['rate'];
      self::assertValidRate($rate);
      $clean[] = ['name' => (string) $tax['name'], 'rate' => $rate];
      $total += $rate;
    }
    self::assertValidRate($total);
    $this->taxDetails = $clean;
    $this->taxRate = $total;
  }

  /**
   * @inheritDoc
   */
  public function getHookValues() {
    return [$this->lineItem, $this->contactID, $this->taxRate, $this->taxDetails];
  }

  /**
   * @param float $rate
   *
   * @throws \CRM_Core_Exception
   */
  private static function assertValidRate(float $rate): void {
    if ($rate < 0 || $rate > 100) {
      throw new \CRM_Core_Exception("Invalid tax rate $rate.");
    }
  }

}
