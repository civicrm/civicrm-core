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

namespace Civi\Api4\Action\Mailing;

use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use Civi\Api4\Mailing;
use Civi\FlexMailer\Validator;
use CRM_Mailing_ExtensionUtil as E;

/**
 * Submit a draft mailing for sending.
 *
 * Checks that the mailing can be sent, works out its recipients with
 * Mailing.calculateRecipients, with its smart groups rebuilt, and schedules it.
 * When the CiviMail workflow is on, the mailing is also approved if the user may
 * approve mailings, and otherwise waits for approval. With checkPermissions off
 * it is always approved.
 *
 * With checkPermissions off, as from cron or the command line, the recipients are
 * everyone in the mailing's groups, not only the contacts the current user may see.
 *
 * @method $this setId(int $id)
 * @method int getId()
 * @method $this setScheduledDate(string $scheduledDate)
 * @method string getScheduledDate()
 * @method $this setApprovalNote(string $approvalNote)
 * @method string|null getApprovalNote()
 */
class Submit extends AbstractAction {

  use DraftMailingTrait;

  /**
   * When to send the mailing, in any format strtotime() reads. Empty means now.
   *
   * @var string
   */
  protected $scheduledDate = 'now';

  /**
   * Note to store with the approval.
   *
   * @var string|null
   */
  protected $approvalNote;

  public function _run(Result $result) {
    // Stop a second submit of the same mailing, e.g. a retry after a timeout,
    // from scheduling it twice.
    $lock = \Civi::lockManager()->acquire("data.mailing.submit.{$this->id}");
    if (!$lock->isAcquired()) {
      throw new \CRM_Core_Exception(E::ts('This mailing is already being submitted.'));
    }
    try {
      $this->scheduleMailing();
    }
    finally {
      $lock->release();
    }
    $result[] = Mailing::get(FALSE)
      ->addWhere('id', '=', $this->id)
      ->execute()->single();
  }

  private function scheduleMailing(): void {
    $mailing = $this->getDraftMailing(['created_id']);
    if (in_array($mailing['mailing_type'], ['experiment', 'winner'], TRUE)) {
      throw new \CRM_Core_Exception(E::ts('This mailing is part of an A/B test. Use MailingAB.submit instead.'), 'ab-test');
    }
    $scheduledTime = strtotime($this->scheduledDate ?: 'now');
    if ($scheduledTime === FALSE) {
      throw new \CRM_Core_Exception(E::ts('Cannot read scheduled date "%1".', [1 => $this->scheduledDate]));
    }

    $errors = Validator::createAndRun(['id' => $this->id]);
    if ($errors) {
      throw new \CRM_Core_Exception(E::ts('Mailing cannot be sent. There are missing or invalid fields (%1).', [1 => implode(',', array_keys($errors))]), 'cannot-send', $errors);
    }

    $recipientCount = Mailing::calculateRecipients($this->getCheckPermissions())
      ->setId($this->id)
      ->setRefreshGroups(TRUE)
      ->execute()->single()['recipient_count'];
    if (!$recipientCount) {
      throw new \CRM_Core_Exception(E::ts('Mailing has no recipients.'), 'no-recipients');
    }

    // Without a user (cron, the command line) the mailing is scheduled in the
    // name of its creator, or the domain contact. The Bulk Email activity is
    // only recorded when there is a scheduler.
    $contactID = \CRM_Core_Session::getLoggedInContactID()
      ?: $mailing['created_id']
      ?: \CRM_Core_BAO_Domain::getDomain()->contact_id;
    $params = [
      'id' => $this->id,
      'scheduled_date' => date('YmdHis', $scheduledTime),
      'scheduled_id' => $contactID,
      // Recipients were worked out above.
      '_skip_evil_bao_auto_recipients_' => TRUE,
    ];
    if ($this->mayApprove()) {
      $params += [
        'approval_date' => date('YmdHis'),
        'approver_id' => $contactID,
        'approval_status_id' => \CRM_Core_PseudoConstant::getKey('CRM_Mailing_BAO_Mailing', 'approval_status_id', 'Approved'),
        'approval_note' => $this->approvalNote ?? '',
      ];
    }
    else {
      // An approval from before the mailing went back to draft no longer applies.
      $params += [
        'approval_date' => 'null',
        'approver_id' => 'null',
        'approval_status_id' => 'null',
        'approval_note' => 'null',
      ];
    }
    // The BAO commits the mailing as Scheduled before it creates the job.
    \CRM_Core_Transaction::create()->run(fn() => \CRM_Mailing_BAO_Mailing::create($params));
  }

  /**
   * Whether the submit also approves the mailing.
   *
   * Always when permissions are not checked, or when the CiviMail workflow is off.
   */
  private function mayApprove(): bool {
    return !$this->getCheckPermissions()
      || !\CRM_Mailing_Info::workflowEnabled()
      || \CRM_Core_Permission::check([['access CiviMail', 'approve mailings']]);
  }

}
