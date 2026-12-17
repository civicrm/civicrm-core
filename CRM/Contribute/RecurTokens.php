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

use Civi\Token\TokenRow;

/**
 * Class CRM_Contribute_RecurTokens
 *
 * Generate "contribution_recur.*" tokens.
 */
class CRM_Contribute_RecurTokens extends CRM_Core_EntityTokens {

  /**
   * Get the entity name for api v4 calls.
   *
   * @return string
   */
  protected function getApiEntityName(): string {
    return 'ContributionRecur';
  }

  /**
   * @return array
   */
  public function getCurrencyFieldName(): array {
    return ['currency'];
  }

  /**
   * Get tokens calculated from the recurring contribution's payment processor.
   *
   * @return array
   */
  protected function getBespokeTokens(): array {
    return [
      'cancel_url' => [
        'title' => ts('Cancel Recurring Contribution URL'),
        'name' => 'cancel_url',
        'type' => 'calculated',
        'options' => NULL,
        'data_type' => 'String',
        'audience' => 'user',
      ],
      'update_billing_url' => [
        'title' => ts('Update Recurring Contribution Billing URL'),
        'name' => 'update_billing_url',
        'type' => 'calculated',
        'options' => NULL,
        'data_type' => 'String',
        'audience' => 'user',
      ],
      'update_url' => [
        'title' => ts('Update Recurring Contribution URL'),
        'name' => 'update_url',
        'type' => 'calculated',
        'options' => NULL,
        'data_type' => 'String',
        'audience' => 'user',
      ],
    ];
  }

  /**
   * Map the subscription url tokens to the payment processor's subscriptionURL() action.
   *
   * @return string[]
   */
  private function getSubscriptionUrlActions(): array {
    return [
      'cancel_url' => 'cancel',
      'update_billing_url' => 'billing',
      'update_url' => 'update',
    ];
  }

  /**
   * @inheritDoc
   * @throws \CRM_Core_Exception
   */
  public function evaluateToken(TokenRow $row, $entity, $field, $prefetch = NULL) {
    $action = $this->getSubscriptionUrlActions()[$field] ?? NULL;
    if ($action) {
      $this->prefetch = (array) $prefetch;
      $row->format('text/plain')->tokens($entity, $field, $this->getSubscriptionUrl($row, $action));
      return;
    }
    parent::evaluateToken($row, $entity, $field, $prefetch);
  }

  /**
   * Get the url the contact can use to manage their recurring contribution.
   *
   * The payment processor determines which actions are available, and may
   * provide its own url for them.
   *
   * @param \Civi\Token\TokenRow $row
   * @param string $action
   *   cancel, billing or update.
   *
   * @return string
   */
  private function getSubscriptionUrl(TokenRow $row, string $action): string {
    $contributionRecurID = (int) $this->getFieldValue($row, 'id');
    $paymentProcessorID = (int) $this->getFieldValue($row, 'payment_processor_id');
    if (!$contributionRecurID || !$paymentProcessorID) {
      return '';
    }
    try {
      $paymentProcessor = \Civi\Payment\System::singleton()->getById($paymentProcessorID);
    }
    catch (CRM_Core_Exception $e) {
      return '';
    }
    return (string) $paymentProcessor->subscriptionURL($contributionRecurID, 'recur', $action);
  }

  /**
   * Get fields which need to be returned to render another token.
   *
   * @return array
   */
  public function getDependencies(): array {
    return array_fill_keys(array_keys($this->getSubscriptionUrlActions()), 'payment_processor_id');
  }

  /**
   * @param \Civi\Token\Event\TokenValueEvent $e
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  public function getPrefetchFields(\Civi\Token\Event\TokenValueEvent $e): array {
    return array_diff(parent::getPrefetchFields($e), array_keys($this->getSubscriptionUrlActions()));
  }

}
