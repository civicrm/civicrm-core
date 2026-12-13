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
use CRM_Mailing_ExtensionUtil as E;

/**
 * Work out who a draft mailing will go to.
 *
 * Rebuilds the mailing's recipient list from its included and excluded groups
 * and mailings. The mailing is not scheduled.
 *
 * With checkPermissions off, as from cron or the command line, the recipients
 * are everyone in the mailing's groups, not only the contacts the current user
 * may see.
 *
 * @method $this setId(int $id)
 * @method int getId()
 * @method $this setRefreshGroups(bool $refreshGroups)
 * @method bool getRefreshGroups()
 */
class CalculateRecipients extends AbstractAction {

  use DraftMailingTrait;

  /**
   * Rebuild the cache of the mailing's smart groups first.
   *
   * Otherwise a smart group's cache is only built when it is empty or has been
   * flushed, which is enough for a count and much cheaper on a large site.
   *
   * @var bool
   */
  protected $refreshGroups = FALSE;

  public function _run(Result $result) {
    $mailing = $this->getDraftMailing();
    // An A/B test's final mailing stays a draft while the test runs, holding
    // the recipients set aside for it. Rebuilding its list would replace them.
    if ($mailing['mailing_type'] === 'winner') {
      throw new \CRM_Core_Exception(E::ts('This is the final mailing of an A/B test. Its recipients are set when the test is submitted.'), 'ab-test');
    }

    if ($this->refreshGroups) {
      \CRM_Mailing_BAO_Mailing::refreshMailingGroupCache($this->id, $this->getCheckPermissions());
    }
    \CRM_Mailing_BAO_Mailing::getRecipients($this->id, $this->getCheckPermissions());

    $result[] = [
      'id' => $this->id,
      'recipient_count' => (int) \CRM_Mailing_BAO_MailingRecipients::mailingSize($this->id),
    ];
  }

}
