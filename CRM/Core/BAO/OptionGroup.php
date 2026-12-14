<?php
use Civi\API\Event\AuthorizeEvent;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Event\AuthorizeRecordEvent;
use Civi\Core\Attribute\CiviEventListener;

/*
+--------------------------------------------------------------------+
| Copyright CiviCRM LLC. All rights reserved.                        |
|                                                                    |
| This work is published under the GNU AGPLv3 license with some      |
| permitted exceptions and without any warranty. For full license    |
| and copyright information, see https://civicrm.org/licensing       |
+--------------------------------------------------------------------+
 */

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_Core_BAO_OptionGroup extends CRM_Core_DAO_OptionGroup {

  /**
   * Get the suffixes supported by a given option group.
   */
  public static function getOptionValueFields(string $optionGroupName): array {
    $cache = Civi::cache('metadata');
    $optionValueFields = $cache->get('optionValueFields');
    if (!is_array($optionValueFields)) {
      $optionValueFields = [];
      // Don't cache option groups that just use the default of 'name,label,description'
      $query = "SELECT name, option_value_fields FROM civicrm_option_group WHERE option_value_fields IS NOT NULL AND option_value_fields != 'name,label,description'";
      $dao = CRM_Core_DAO::executeQuery($query);
      while ($dao->fetch()) {
        $optionValueFields[$dao->name] = explode(',', $dao->option_value_fields);
      }
      $cache->set('optionValueFields', $optionValueFields);
    }
    return $optionValueFields[$optionGroupName] ?? ['name', 'label', 'description'];
  }

  /**
   * @deprecated
   * @param array $params
   * @param array $defaults
   * @return self|null
   */
  public static function retrieve($params, &$defaults) {
    return self::commonRetrieve(self::class, $params, $defaults);
  }

  /**
   * @deprecated
   * @return CRM_Core_DAO_OptionGroup
   */
  public static function add($params) {
    CRM_Core_Error::deprecatedFunctionWarning('writeRecord');
    return self::writeRecord($params);
  }

  /**
   * Callback for hook_civicrm_pre().
   * @param \Civi\Core\Event\PreEvent $event
   * @throws CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_pre::{self}')]
  public static function self_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event) {
    if ($event->action === 'delete') {
      // need to delete all option value field before deleting group
      \Civi\Api4\OptionValue::delete(FALSE)
        ->addWhere('option_group_id', '=', $event->id)
        ->execute();
    }
  }

  /**
   * Check the group's extra permissions when changing an option group (APIv4).
   *
   * Some groups need more than the entity permissions to change their values.
   * Changing, renaming or deleting the group itself needs the same permissions.
   *
   * @see CRM_Core_BAO_OptionValue::getWritePermissions()
   * @see \Civi\Api4\Utils\CoreUtil::checkAccessRecord
   */
  #[CiviEventListener(event: 'civi.api4.authorizeRecord::{self}')]
  public static function self_civi_api4_authorizeRecord(AuthorizeRecordEvent $e): void {
    if (!self::checkWriteAccess($e->getRecord(), $e->getUserID())) {
      $e->setAuthorized(FALSE);
    }
  }

  /**
   * Check the group's extra permissions when changing an option group (APIv3).
   *
   * APIv3 doesn't use authorizeRecord. This runs before the entity permission check.
   *
   * @see CRM_Core_BAO_OptionValue::getWritePermissions()
   */
  #[CiviEventListener(event: 'civi.api.authorize', priority: 0)]
  public static function onApiAuthorize(AuthorizeEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] != 3 || $request['entity'] !== 'OptionGroup' || empty($request['params']['check_permissions'])) {
      return;
    }
    if (str_starts_with(strtolower($request['action']), 'get')) {
      return;
    }
    if (!self::checkWriteAccess($request['params'], CRM_Core_Session::getLoggedInContactID())) {
      throw new UnauthorizedException(ts('You do not have permission to change this option group.'));
    }
  }

  /**
   * Check the extra permissions for a write to an option group.
   *
   * Both the stored name (for an update or delete) and any new name are checked,
   * so renaming a group can't get round them.
   *
   * @param array $record
   *   Values being written, as passed to APIv3 or APIv4.
   * @param int|null $userID
   *
   * @return bool
   */
  private static function checkWriteAccess(array $record, ?int $userID): bool {
    $groupNames = [];
    if (!empty($record['id']) && is_numeric($record['id'])) {
      $groupNames[] = self::getNameById((int) $record['id']);
    }
    if (isset($record['name']) && is_scalar($record['name'])) {
      $groupNames[] = (string) $record['name'];
    }
    foreach (array_unique(array_filter($groupNames)) as $groupName) {
      $permissions = CRM_Core_BAO_OptionValue::getWritePermissions($groupName);
      if ($permissions && !CRM_Core_Permission::check($permissions, $userID)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Callback for hook_civicrm_post().
   * @param \Civi\Core\Event\PostEvent $event
   * @throws CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_post::{self}')]
  public static function self_hook_civicrm_post(\Civi\Core\Event\PostEvent $event) {
    Civi::cache('metadata')->clear();
  }

  /**
   * Get title of the option group.
   *
   * @param int $optionGroupId
   *   Id of the Option Group.
   *
   * @return string
   *   title
   */
  public static function getTitle($optionGroupId) {
    $optionGroup = new CRM_Core_DAO_OptionGroup();
    $optionGroup->id = $optionGroupId;
    $optionGroup->find(TRUE);
    return $optionGroup->name;
  }

  /**
   * Get DataType for a specified option Group
   *
   * @param int $optionGroupId
   *   Id of the Option Group.
   *
   * @return string|null
   *   Data Type
   */
  public static function getDataType($optionGroupId) {
    $optionGroup = new CRM_Core_DAO_OptionGroup();
    $optionGroup->id = $optionGroupId;
    $optionGroup->find(TRUE);
    return $optionGroup->data_type;
  }

  /**
   * Ensure an option group exists.
   *
   * This function is intended to be called from the upgrade script to ensure
   * that an option group exists, without hitting an error if it already exists.
   *
   * This is sympathetic to sites who might pre-add it.
   *
   * @param array $params
   *
   * @return int
   *   ID of the option group.
   */
  public static function ensureOptionGroupExists($params) {
    $existingValues = civicrm_api3('OptionGroup', 'get', [
      'name' => $params['name'],
      'return' => 'id',
    ]);
    if (!$existingValues['count']) {
      $result = civicrm_api3('OptionGroup', 'create', $params);
      return $result['id'];
    }
    else {
      return $existingValues['id'];
    }
  }

  /**
   * Get the title of an option group by name.
   *
   * @param string $name
   *   The name value for the option group table.
   *
   * @return string
   *   The relevant title.
   */
  public static function getTitleByName($name) {
    $groups = self::getTitlesByNames();
    return $groups[$name];
  }

  /**
   * Get a cached mapping of all group titles indexed by their unique name.
   *
   * We tend to only have a limited number of option groups so memory caching
   * makes more sense than multiple look-ups.
   *
   * @return array
   *   Array of all group titles by name.
   *   e.g
   *   array('activity_status' => 'Activity Status', 'msg_mode' => 'Message Mode'....)
   */
  public static function getTitlesByNames() {
    if (!isset(\Civi::$statics[__CLASS__]) || !isset(\Civi::$statics[__CLASS__]['titles_by_name'])) {
      $dao = CRM_Core_DAO::executeQuery("SELECT name, title FROM civicrm_option_group");
      while ($dao->fetch()) {
        \Civi::$statics[__CLASS__]['titles_by_name'][$dao->name] = $dao->title;
      }
    }
    return \Civi::$statics[__CLASS__]['titles_by_name'];
  }

  /**
   * Get the id of an option group from its name.
   *
   * @param string $name
   *
   * @return int|null
   *   NULL if no option group has this name.
   */
  public static function getIdByName(string $name): ?int {
    return array_search($name, self::getIdNameMap(), TRUE) ?: NULL;
  }

  /**
   * Get the name of an option group from its id.
   *
   * @param int $id
   *
   * @return string|null
   *   NULL if no option group has this id.
   */
  public static function getNameById(int $id): ?string {
    return self::getIdNameMap()[$id] ?? NULL;
  }

  /**
   * Every option group's name by id, from the metadata cache.
   *
   * @return array<int, string>
   */
  private static function getIdNameMap(): array {
    $cache = Civi::cache('metadata');
    $map = $cache->get('optionGroupIdNameMap');
    if (!is_array($map)) {
      $map = CRM_Core_DAO::executeQuery('SELECT `id`, `name` FROM civicrm_option_group')
        ->fetchMap('id', 'name');
      $cache->set('optionGroupIdNameMap', $map);
    }
    return $map;
  }

  /**
   * Set the given values to active, and set all other values to inactive.
   *
   * @param string $optionGroupName
   *   e.g "languages"
   * @param string[] $activeValues
   *   e.g. array("en_CA","fr_CA")
   */
  public static function setActiveValues($optionGroupName, $activeValues) {
    $params = [
      1 => [$optionGroupName, 'String'],
    ];

    // convert activeValues into placeholders / params in the query
    $placeholders = [];
    $i = count($params) + 1;
    foreach ($activeValues as $value) {
      $placeholders[] = "%{$i}";
      $params[$i] = [$value, 'String'];
      $i++;
    }
    $placeholders = implode(', ', $placeholders);

    CRM_Core_DAO::executeQuery("
UPDATE civicrm_option_value cov
       LEFT JOIN civicrm_option_group cog ON cov.option_group_id = cog.id
SET cov.is_active = CASE WHEN cov.name IN ({$placeholders}) THEN 1 ELSE 0 END
WHERE cog.name = %1",
      $params
    );
  }

}
