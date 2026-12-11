<?php

namespace Civi\Contribute;

use Civi\Api4\Contribution;
use Civi\Checkout\AfformCheckoutOptionInterface;
use Civi\Checkout\CheckoutOption;
use Civi\Checkout\CheckoutSession;

class TestCheckoutOption extends CheckoutOption implements AfformCheckoutOptionInterface {

  /**
   * Set by tests that need the option to resolve to a real PaymentProcessor.
   *
   * @var int|null
   */
  public ?int $paymentProcessorID = NULL;

  /**
   * Whether the last checkout started inside a database transaction.
   *
   * @var bool|null
   */
  public static ?bool $startedInTransaction = NULL;

  public function getLabel(): string {
    return 'TEST';
  }

  public function getPaymentProcessorId(bool $testMode = FALSE): ?int {
    return $this->paymentProcessorID;
  }

  public function startCheckout(CheckoutSession $session): void {
    self::$startedInTransaction = \CRM_Core_Transaction::isActive();
    $session->setPendingUrl("https://now.go.to/{$session->getContributionId()}");
    $session->setResponseItem('test_session_token', $session->tokenise());
    // Report the schedule a payment processor would see when starting checkout.
    $session->setResponseItem('test_recur', Contribution::get(FALSE)
      ->addSelect('contribution_recur_id', 'contribution_recur_id.frequency_unit', 'contribution_recur_id.frequency_interval')
      ->addWhere('id', '=', $session->getContributionId())
      ->execute()
      ->single());
  }

  public function validate($e): void {
    $submittedValues = $e->getSubmittedValues();

    $contributionAmount = $submittedValues['Contribution1'][0]['fields']['default_contribution_amount.contribution_amount'];
    $currency = $submittedValues['Contribution1'][0]['fields']['currency'];

    if ($currency === 'USD' && $contributionAmount > 10) {
      $e->addError('No payments over 10 USD');
    }
  }

  public function getAfformModule(): ?string {
    return NULL;
  }

  public function getAfformSettings(bool $testMode): array {
    return [];
  }

}
