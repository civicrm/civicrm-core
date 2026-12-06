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

use Civi\Core\Attribute\CiviEventListener;
use Civi\Core\Event\GenericHookEvent;
use Civi\Core\Event\PostEvent;

/**
 * Add SearchKit displays for CustomGroups
 *
 * @see \Civi\Api4\Action\CustomGroup\GetSearchKit
 */
class CustomGroupDisplaySubscriber {

  #[CiviEventListener(event: 'hook_civicrm_managed', priority: \Civi\API\Events::W_EARLY)]
  public function registerSearchKits(GenericHookEvent $e): void {
    if ($e->modules && !in_array('civicrm', $e->modules, TRUE)) {
      return;
    }

    // for now we only fetch for Groups that have a Tab
    $declarationsByGroup = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('is_active', '=', TRUE)
      ->addWhere('is_multiple', '=', TRUE)
      ->addWhere('style', 'IN', ['Tab', 'Tab with table'])
      ->execute()
      ->column('managed');

    foreach ($declarationsByGroup as $declarations) {
      array_push($e->entities, ...$declarations);
    }
  }

  #[CiviEventListener(event: 'hook_civicrm_post::CustomGroup', priority: -100)]
  public function onGroupChange(PostEvent $e): void {
    // $e->object->name is sometimes NULL because hook_civicrm_post gets passed an incomplete object for update ops;
    // but on delete the DB row is already gone, so check $e->object->name first.
    $groupName = $e->object->name ?? (\CRM_Core_BAO_CustomGroup::getGroup(['id' => $e->id])['name'] ?? NULL);
    if ($groupName) {
      $this->reconcileGroup($groupName);
    }
  }

  protected function reconcileGroup(string $groupName): void {
    $declarations = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', $groupName)
      ->addWhere('is_active', '=', TRUE)
      ->addWhere('is_multiple', '=', TRUE)
      ->addWhere('style', 'IN', ['Tab', 'Tab with table'])
      ->execute()
      ->first()['managed'] ?? NULL;

    if (!$declarations) {
      // if this group wasn't a multi / tab group then it never had any search kits
      // in which case nothing to do
      // BUT if this group was deactivated or deleted there may be search kits to clean up
      // - delete the saved search, any linked saved searches should be deleted by cascade
      // - we need to also delete the managed records, to prevent this being treated as
      //   a deliberate deletion (which prevents recreation if the group is re-enabled)
      // - don't delete if the user has mode local edits so we dont destroy these
      //   (the search might be a bit broken if the group has been deleted - but this
      //   is not uncommon with searchkits)
      \Civi\Api4\SavedSearch::delete(FALSE)
        ->addWhere('name', '=', "Custom_{$groupName}_Search")
        ->addWhere('base_module', 'IN', ['civicrm', 'civicrm_admin_ui'])
        ->addWhere('local_modified_date', 'IS EMPTY')
        ->execute();
      // Delete the managed record second, because this will clear the base_module,
      // causing the above SavedSearch::delete WHERE clause to match nothing if run afterward.
      \Civi\Api4\Managed::delete(FALSE)
        ->addWhere('module', 'IN', ['civicrm', 'civicrm_admin_ui'])
        ->addWhere('name', 'IN', ["SavedSearch_Custom_{$groupName}_Search", "SavedSearch_Custom_{$groupName}_Search_SearchDisplay_Custom_{$groupName}_Tab"])
        ->execute();
      return;
    }

    \CRM_Core_ManagedEntities::singleton()->reconcileDeclarations($declarations);
  }

  #[CiviEventListener(event: 'hook_civicrm_post::CustomField', priority: -100)]
  public function onFieldChange(PostEvent $e): void {
    // NOTE: group should still exist even if deleting field
    $groupId = $e->object->custom_group_id;
    $groupName = \CRM_Core_BAO_CustomGroup::getGroup(['id' => $groupId])['name'] ?? NULL;
    if ($groupName) {
      $this->reconcileGroup($groupName);
    }
  }

}
