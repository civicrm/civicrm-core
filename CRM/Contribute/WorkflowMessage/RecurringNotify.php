<?php

use Civi\Api4\LineItem;

/**
 * Notification sent when a recurring contribution starts or ends.
 *
 * @support template-only
 * @method $this setRecurTxnType(string $recurTxnType)
 * @method $this setAutoRenewMembership(bool $autoRenewMembership)
 */
class CRM_Contribute_WorkflowMessage_RecurringNotify extends Civi\WorkflowMessage\GenericWorkflowMessage {
  use CRM_Contribute_WorkflowMessage_RecurringTrait;

  public const WORKFLOW = 'contribution_recurring_notify';

  /**
   * The recurring contribution has started.
   */
  public const START = 'START';

  /**
   * The recurring contribution has ended.
   */
  public const END = 'END';

  /**
   * Whether the recurring contribution is starting or ending.
   *
   * self::START or self::END.
   *
   * @var string
   * @scope tplParams as recur_txnType
   */
  public $recurTxnType;

  /**
   * Is the recurring contribution paying for an auto-renewing membership.
   *
   * @var bool|null
   * @scope tplParams as auto_renew_membership
   */
  public $autoRenewMembership;

  /**
   * Get whether the recurring contribution is paying for an auto-renewing membership.
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  public function getAutoRenewMembership(): bool {
    if (!isset($this->autoRenewMembership)) {
      $this->autoRenewMembership = $this->contributionRecurId && LineItem::get(FALSE)
        ->addWhere('contribution_id.contribution_recur_id', '=', $this->contributionRecurId)
        ->addWhere('entity_table', '=', 'civicrm_membership')
        ->addSelect('id')
        ->setLimit(1)
        ->execute()->count() > 0;
    }
    return $this->autoRenewMembership;
  }

}
