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

use Civi\Api4\Mailing;
use Civi\Api4\MailingJob;
use CRM_Mailing_ExtensionUtil as E;

/**
 * For actions that work on one draft mailing, given by $id.
 *
 * @internal
 */
trait DraftMailingTrait {

  /**
   * ID of the mailing.
   *
   * @var int
   * @required
   */
  protected $id;

  /**
   * Load the mailing, refusing anything that is not a plain draft.
   *
   * @param string[] $select
   *   Extra fields to return.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  protected function getDraftMailing(array $select = []): array {
    $mailing = Mailing::get($this->getCheckPermissions())
      ->addSelect('status', 'mailing_type', ...$select)
      ->addWhere('id', '=', $this->id)
      ->execute()->first();
    if (!$mailing) {
      throw new \CRM_Core_Exception(E::ts('Mailing %1 not found.', [1 => $this->id]));
    }
    if ($mailing['status'] !== 'Draft') {
      throw new \CRM_Core_Exception(E::ts('Only a draft mailing can be used here. This one is %1.', [1 => $mailing['status']]), 'not-draft');
    }
    if (in_array($mailing['mailing_type'], ['experiment', 'winner'], TRUE)) {
      throw new \CRM_Core_Exception(E::ts('This mailing is part of an A/B test. Use MailingAB.submit instead.'), 'ab-test');
    }
    // A draft never has a job. One can be left from a canceled mailing whose
    // status was not migrated.
    $jobCount = MailingJob::get(FALSE)
      ->selectRowCount()
      ->addWhere('mailing_id', '=', $this->id)
      ->addWhere('is_test', '=', FALSE)
      ->execute()->countMatched();
    if ($jobCount) {
      throw new \CRM_Core_Exception(E::ts('This mailing has already been scheduled.'), 'not-draft');
    }
    return $mailing;
  }

}
