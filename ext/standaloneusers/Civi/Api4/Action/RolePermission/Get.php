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

namespace Civi\Api4\Action\RolePermission;

use Civi\Api4\Generic\BasicGetAction;
use CRM_Standaloneusers_BAO_Role;

class Get extends BasicGetAction {

  protected function getRecords() {
    $permissions = (array) \Civi\Api4\Permission::get(FALSE)
      ->addWhere('is_synthetic', '=', FALSE)
      ->addWhere('is_active', '=', TRUE)
      ->execute()->indexBy('name');
    $roles = \Civi\Api4\Role::get(FALSE)
      ->addSelect('name', 'permissions')
      ->addWhere('name', '!=', CRM_Standaloneusers_BAO_Role::SUPERADMIN_ROLE_NAME)
      ->execute()->column('permissions', 'name');
    $result = [];
    foreach ($permissions as $permissionName => $permission) {
      $row = $permission;
      foreach ($roles as $role => $rolePermissions) {
        $row["granted_$role"] = in_array($permissionName, $rolePermissions);
        $row["implied_$role"] = FALSE;
      }
      $result[$permissionName] = $row;
    }
    // Add implied permissions
    foreach ($permissions as $permissionName => $permission) {
      if ($permission['implies']) {
        self::addImpliedPermissions($result, $permissions, $roles, $permissionName, $permission['implies']);
      }
    }
    // Duplicate child rows for every parent when hierarchical fields are selected
    if (array_intersect(['_depth', '_descendents'], $this->getSelect())) {
      return self::expandMultiParentRows($result, $permissions);
    }
    return $result;
  }

  /**
   * Expand each permission row into one row per active, non-synthetic parent.
   */
  private static function expandMultiParentRows(array $result, array $permissions): array {
    $parentsByChild = [];
    foreach ($permissions as $permissionName => $permission) {
      if (!empty($permission['parent']) && $permission['parent'] !== $permissionName && isset($result[$permission['parent']])) {
        $parentsByChild[$permissionName][$permission['parent']] = $permission['parent'];
      }
      foreach ($permission['implies'] ?? [] as $impliedName) {
        if ($impliedName !== $permissionName && isset($result[$impliedName])) {
          $parentsByChild[$impliedName][$permissionName] = $permissionName;
        }
      }
    }
    $expanded = [];
    foreach ($result as $permissionName => $row) {
      if (empty($parentsByChild[$permissionName])) {
        $expanded[] = $row;
      }
      else {
        foreach ($parentsByChild[$permissionName] as $parentName) {
          $row['parent'] = $parentName;
          $expanded[] = $row;
        }
      }
    }
    return $expanded;
  }

  private static function addImpliedPermissions(array &$result, array $permissions, array $roles, string $permissionName, array $impliedPermissions) {
    foreach ($impliedPermissions as $impliedName) {
      foreach ($roles as $role => $rolePermissions) {
        if (in_array($permissionName, $rolePermissions) && isset($result[$impliedName])) {
          $result[$impliedName]["implied_$role"] = TRUE;
        }
      }
      if (!empty($permissions[$impliedName]['implies'])) {
        self::addImpliedPermissions($result, $permissions, $roles, $permissionName, $permissions[$impliedName]['implies']);
      }
    }
  }

}
