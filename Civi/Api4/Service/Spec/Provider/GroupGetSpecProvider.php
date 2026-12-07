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

namespace Civi\Api4\Service\Spec\Provider;

use Civi\Api4\Query\Api4SelectQuery;
use Civi\Api4\Service\Spec\FieldSpec;
use Civi\Api4\Service\Spec\RequestSpec;

/**
 * @service
 * @internal
 */
class GroupGetSpecProvider extends \Civi\Core\Service\AutoService implements Generic\SpecProviderInterface {

  /**
   * @param \Civi\Api4\Service\Spec\RequestSpec $spec
   *
   * @throws \CRM_Core_Exception
   */
  public function modifySpec(RequestSpec $spec): void {
    // Calculated field counts contacts in group
    $field = new FieldSpec('contact_count', 'Group', 'Integer');
    $field->setLabel(ts('Contact Count'))
      ->setDescription(ts('Number of contacts in group'))
      ->setColumnName('id')
      ->setReadonly(TRUE)
      ->setSqlRenderer([__CLASS__, 'countContacts']);
    $spec->addFieldSpec($field);

    // Calculated field to check smart group cache status
    $field = new FieldSpec('cache_expired', 'Group', 'Boolean');
    $field->setLabel(ts('Cache Expired'))
      ->setDescription(ts('Is the smart group cache expired'))
      ->setColumnName('cache_date')
      ->setReadonly(TRUE)
      ->setSqlRenderer([__CLASS__, 'getCacheExpiredSQL']);
    $spec->addFieldSpec($field);
  }

  /**
   * @param string $entity
   * @param string $action
   *
   * @return bool
   */
  public function applies($entity, $action): bool {
    return $entity === 'Group' && in_array($action, ['get', 'refresh'], TRUE);
  }

  /**
   * Generate SQL for counting contacts
   * in static and smart groups
   *
   * @return string
   */
  public static function countContacts(array $field, Api4SelectQuery $query): string {
    $aclClause = '';
    if ($query->getCheckPermissions()) {
      $aclSubquery = \CRM_Contact_BAO_Contact_Permission::cacheSubquery();
      if ($aclSubquery) {
        $aclClause = "AND c.`id` $aclSubquery";
      }
    }
    return "COALESCE(
      NULLIF((SELECT COUNT(gcc.contact_id) FROM `civicrm_group_contact_cache` gcc INNER JOIN `civicrm_contact` c ON c.`id` = gcc.`contact_id` WHERE gcc.`group_id` = {$field['sql_name']} AND c.`is_deleted` = 0 $aclClause), 0),
      (SELECT COUNT(gc.contact_id) FROM `civicrm_group_contact` gc INNER JOIN `civicrm_contact` c ON c.`id` = gc.`contact_id` WHERE gc.`group_id` = {$field['sql_name']} AND gc.`status` = 'Added' AND c.`is_deleted` = 0 $aclClause)
    )";
  }

  /**
   * Generate SQL for checking cache expiration for smart groups and parent groups
   *
   * @return string
   */
  public static function getCacheExpiredSQL(array $field): string {
    $smartGroupCacheTimeoutDateTime = \CRM_Contact_BAO_GroupContactCache::getCacheInvalidDateTime();
    $cacheDate = $field['sql_name'];
    $savedSearchId = substr_replace($field['sql_name'], 'saved_search_id', -11, -1);
    $children = substr_replace($field['sql_name'], 'children', -11, -1);
    return "IF(($savedSearchId IS NULL AND $children IS NULL) OR $cacheDate > $smartGroupCacheTimeoutDateTime, 0, 1)";
  }

}
