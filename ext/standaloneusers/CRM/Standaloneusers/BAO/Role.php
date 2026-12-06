<?php
use Civi\Core\Attribute\CiviEventListener;
/**
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

use Civi\Api4\Event\AuthorizeRecordEvent;
use CRM_Standaloneusers_ExtensionUtil as E;

class CRM_Standaloneusers_BAO_Role extends CRM_Standaloneusers_DAO_Role {

  public const SUPERADMIN_ROLE_NAME = 'admin';

  public const ANONYMOUS_ROLE_NAME = 'everyone';

  /**
   * Event fired before an action is taken on a Role record.
   *
   * Removes unchanged fields which affect cached role options so the post hook
   * can avoid unnecessary cache clears and managed-entity reconciliation.
   *
   * @param \Civi\Core\Event\PreEvent $event
   */
  #[CiviEventListener(event: 'hook_civicrm_pre::{self}')]
  public static function self_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event): void {
    if ($event->action !== 'edit' || !$event->id) {
      return;
    }
    if (!isset($event->params['name']) && !isset($event->params['label']) && !isset($event->params['is_active'])) {
      return;
    }
    $existing = CRM_Core_DAO::executeQuery(
      'SELECT name, label, is_active FROM civicrm_role WHERE id = %1',
      [1 => [$event->id, 'Integer']]
    )->fetchAll()[0] ?? NULL;
    if (!$existing) {
      return;
    }
    if (isset($event->params['name']) && $event->params['name'] === $existing['name']) {
      unset($event->params['name']);
    }
    if (isset($event->params['label']) && $event->params['label'] === $existing['label']) {
      unset($event->params['label']);
    }
    if (isset($event->params['is_active']) && (bool) $event->params['is_active'] === (bool) $existing['is_active']) {
      unset($event->params['is_active']);
    }
  }

  /**
   * Event fired after an action is taken on a Role record.
   * @param \Civi\Core\Event\PostEvent $event
   */
  #[CiviEventListener(event: 'hook_civicrm_post::{self}')]
  public static function self_hook_civicrm_post(\Civi\Core\Event\PostEvent $event) {
    // The cached role options only contain name, label and is_active; changing
    // permissions does not affect them. Avoid a full metadata-cache flush for
    // permission-only updates, such as cleanup of stale extension permissions.
    $affectsRoleOptions = $event->action === 'delete' || $event->action === 'create' ||
      ($event->action === 'edit' && (
        isset($event->params['name']) || isset($event->params['label']) || isset($event->params['is_active'])
      ));
    if ($affectsRoleOptions) {
      Civi::cache('metadata')->clear();
      // Rebuild role-based search displays if they will be affected by this action.
      \Civi\Api4\Managed::reconcile(FALSE)
        ->addModule(E::LONG_NAME)
        ->execute();
    }
  }

  /**
   * Check access permission
   *
   * Note that $e->getRecord() returns the data passed INTO the API, e.g. if it
   * has a 'name' key, then the value is that passed into the API (e.g. for an
   * update action), not the current value.
   *
   * @param \Civi\Api4\Event\AuthorizeRecordEvent $e
   * @see \Civi\Api4\Utils\CoreUtil::checkAccessRecord
   */
  #[CiviEventListener(event: 'civi.api4.authorizeRecord::{self}')]
  public static function self_civi_api4_authorizeRecord(AuthorizeRecordEvent $e): void {
    $record = $e->getRecord();
    $action = $e->getActionName();
    if (!in_array($action, ['delete', 'update'], TRUE)) {
      // We only care about these actions.
      return;
    }

    // Load the role name from the record that is to be updated/deleted.
    $storedRoleName = CRM_Core_DAO::getFieldValue(self::class, $record['id'], 'name');

    switch ($storedRoleName) {
      // Protect the admin role: it must have access to everything.
      case self::SUPERADMIN_ROLE_NAME:
        $e->setAuthorized(FALSE);
        return;

      // Protect the everyone role
      case self::ANONYMOUS_ROLE_NAME:
        if ($action === 'delete') {
          // Do not allow deletion of the everyone role.
          $e->setAuthorized(FALSE);
        }
        // Updates: Disallow changing name and is_active
        if (array_intersect(['name', 'is_active'], array_keys($record))) {
          $e->setAuthorized(FALSE);
        }
        return;
    }
  }

}
