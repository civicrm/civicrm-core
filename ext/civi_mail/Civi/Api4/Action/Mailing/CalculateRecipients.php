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

/**
 * Work out who a draft mailing will go to.
 *
 * Refreshes the mailing's smart groups and rebuilds its recipient list from
 * its included and excluded groups and mailings. The mailing is not scheduled.
 *
 * With checkPermissions off, as from cron or the command line, the recipients
 * are everyone in the mailing's groups, not only the contacts the current user
 * may see.
 *
 * @method $this setId(int $id)
 * @method int getId()
 */
class CalculateRecipients extends AbstractAction {

  use DraftMailingTrait;

  public function _run(Result $result) {
    $this->getDraftMailing();

    \CRM_Mailing_BAO_Mailing::refreshMailingGroupCache($this->id, $this->getCheckPermissions());
    \CRM_Mailing_BAO_Mailing::getRecipients($this->id, $this->getCheckPermissions());

    $result[] = [
      'id' => $this->id,
      'recipient_count' => (int) \CRM_Mailing_BAO_MailingRecipients::mailingSize($this->id),
    ];
  }

}
