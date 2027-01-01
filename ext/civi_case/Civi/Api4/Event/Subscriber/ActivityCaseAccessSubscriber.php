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

namespace Civi\Api4\Event\Subscriber;

use Civi\Api4\Event\AuthorizeRecordEvent;
use Civi\Api4\Utils\CoreUtil;
use Civi\Core\Attribute\CiviEventListener;

/**
 * Prevents filing activities on cases the user cannot access.
 *
 * @internal
 */
class ActivityCaseAccessSubscriber {

  #[CiviEventListener(event: 'civi.api4.authorizeRecord::Activity')]
  public static function authorizeCase(AuthorizeRecordEvent $e): void {
    $record = $e->getRecord();
    if (empty($record['case_id']) || !in_array($e->getActionName(), ['create', 'update'], TRUE)) {
      return;
    }
    $caseIds = (array) $record['case_id'];
    // Re-saving an activity without moving it does not require access to the case
    if (!empty($record['id'])) {
      $caseIds = array_diff($caseIds, \CRM_Case_BAO_Case::getCaseIdByActivityId($record['id'], FALSE));
    }
    foreach ($caseIds as $caseId) {
      if (!CoreUtil::checkAccessDelegated('Case', 'get', ['id' => $caseId], $e->getUserID())) {
        $e->setAuthorized(FALSE);
        return;
      }
    }
  }

}
