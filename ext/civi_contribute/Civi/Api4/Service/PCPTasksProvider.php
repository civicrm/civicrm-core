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

namespace Civi\Api4\Service;

use Civi\Core\Attribute\CiviEventListener;
use CRM_Contribute_ExtensionUtil as E;
use Civi\Core\Event\GenericHookEvent;

/**
 * Approve and Reject tasks for Personal Campaign Pages.
 *
 * Changing the status emails the supporter (see CRM_PCP_BAO_PCP::self_hook_civicrm_post).
 */
class PCPTasksProvider {

  /**
   * @param \Civi\Core\Event\GenericHookEvent $event
   */
  #[CiviEventListener(event: 'hook_civicrm_searchKitTasks')]
  public function addPCPTasks(GenericHookEvent $event): void {
    // Only offered to users who can update PCPs (the core `update` task is added on the same condition)
    if (empty($event->tasks['PCP']['update'])) {
      return;
    }
    $event->tasks['PCP']['approve'] = [
      'title' => E::ts('Approve Personal Campaign Pages'),
      'icon' => 'fa-check',
      'apiBatch' => [
        'action' => 'update',
        'params' => [
          'values' => ['status_id:name' => 'Approved'],
          'where' => [['status_id:name', '!=', 'Approved']],
        ],
        'confirmMsg' => E::ts('Approve %1 %2? The supporters will be notified by email.'),
        'runMsg' => E::ts('Approving %1 %2...'),
        'successMsg' => E::ts('Successfully approved %1 %2.'),
        'errorMsg' => E::ts('An error occurred while attempting to approve %1 %2.'),
      ],
    ];
    $event->tasks['PCP']['reject'] = [
      'title' => E::ts('Reject Personal Campaign Pages'),
      'icon' => 'fa-ban',
      'apiBatch' => [
        'action' => 'update',
        'params' => [
          'values' => ['status_id:name' => 'Not Approved'],
          'where' => [['status_id:name', '!=', 'Not Approved']],
        ],
        'confirmMsg' => E::ts('Reject %1 %2? The supporters will be notified by email.'),
        'runMsg' => E::ts('Rejecting %1 %2...'),
        'successMsg' => E::ts('Successfully rejected %1 %2.'),
        'errorMsg' => E::ts('An error occurred while attempting to reject %1 %2.'),
      ],
    ];
  }

}
