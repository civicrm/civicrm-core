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

use Civi\WorkflowMessage\GenericWorkflowMessage;

/**
 * Receipt sent when confirming a back office contribution.
 *
 * @support template-only
 *
 * @see \CRM_Batch_Form_Entry::processContribution()
 * @see \CRM_Contribute_Form_AdditionalInfo::emailReceipt()
 */
class CRM_Contribute_WorkflowMessage_ContributionOfflineReceipt extends GenericWorkflowMessage {
  use CRM_Contribute_WorkflowMessage_ContributionTrait;
  public const WORKFLOW = 'contribution_offline_receipt';

  /**
   * The soft credit type label of each soft credit.
   *
   * The template pairs each entry with the entry at the same key in
   * softCredits.
   *
   * @var array
   *
   * @scope tplParams as softCreditTypes
   */
  public $softCreditTypes;

  /**
   * The name and amount of each soft credit, keyed like softCreditTypes.
   *
   * @var array
   *
   * @scope tplParams as softCredits
   */
  public $softCreditDetails;

  /**
   * @return array
   */
  public function getSoftCreditTypes(): array {
    return $this->softCreditTypes ?? array_column($this->getSoftCredits(), 'soft_credit_type_id:label');
  }

  /**
   * @return array
   */
  public function getSoftCreditDetails(): array {
    return $this->softCreditDetails ?? $this->getSoftCreditNamesAndAmounts();
  }

}
