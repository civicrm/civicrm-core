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
class CRM_Core_BAO_OptionValue extends CRM_Core_DAO_OptionValue {

  /**
   * Create option value.
   *
   * Note that the create function calls 'add' but has more business logic.
   *
   * @param array $params
   *   Input parameters.
   *
   * @return CRM_Core_DAO_OptionValue
   * @throws \CRM_Core_Exception
   */
  public static function create($params) {
    if (empty($params['id'])) {
      self::setDefaults($params);
    }
    return CRM_Core_BAO_OptionValue::add($params);
  }

  /**
   * Set default Parameters.
   * This functions sets default parameters if not set:
   * - name & label are set to each other as required (it might make more sense for one
   * to be required but this would mean a change to the api level)
   * - weight & value will be set to their respective option groups next values
   * if nothing is passed in.
   *
   * Note this function does not check for presence of $params['id'] so should only be called
   * if 'id' is not present
   *
   * @param array $params
   */
  public static function setDefaults(&$params) {
    $params['label'] ??= $params['name'];
    $params['name'] ??= CRM_Utils_String::titleToVar($params['label']);
    $params['weight'] ??= self::getDefaultWeight($params);
    $params['value'] ??= self::getDefaultValue($params);
  }

  /**
   * Get next available value.
   * We will take the highest numeric value (or 0 if no numeric values exist)
   * and add one. The calling function is responsible for any
   * more complex decision making
   *
   * @param array $params
   *
   * @return int
   */
  public static function getDefaultWeight($params) {
    return (int) CRM_Utils_Weight::getDefaultWeight('CRM_Core_DAO_OptionValue',
      ['option_group_id' => $params['option_group_id']]);
  }

  /**
   * Get next available value.
   * We will take the highest numeric value (or 0 if no numeric values exist)
   * and add one. The calling function is responsible for any
   * more complex decision making
   * @param array $params
   */
  public static function getDefaultValue($params) {
    $bao = new CRM_Core_BAO_OptionValue();
    $bao->option_group_id = $params['option_group_id'];
    $bao->selectAdd();
    $bao->whereAdd("value REGEXP '^[0-9]+$'");
    $bao->selectAdd('(ROUND(COALESCE(MAX(CONVERT(value, UNSIGNED)),0)) +1) as nextvalue');
    $bao->find(TRUE);
    return $bao->nextvalue;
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
   * @deprecated - this bypasses hooks.
   * @param int $id
   * @param bool $is_active
   * @return bool
   */
  public static function setIsActive($id, $is_active) {
    return CRM_Core_DAO::setFieldValue('CRM_Core_DAO_OptionValue', $id, 'is_active', $is_active);
  }

  /**
   * Add an Option Value.
   *
   * @param array $params
   *   Reference array contains the values submitted by the form.
   *
   * @return \CRM_Core_DAO_OptionValue
   *
   * @throws \CRM_Core_Exception
   */
  public static function add(&$params) {
    $id = $params['id'] ?? NULL;

    // Update custom field data to reflect the new value
    if ($id && isset($params['value'])) {
      CRM_Core_BAO_CustomOption::updateValue($id, $params['value']);
    }

    // We need to have option_group_id populated for validation so load if necessary.
    if (empty($params['option_group_id'])) {
      $params['option_group_id'] = CRM_Core_DAO::getFieldValue('CRM_Core_DAO_OptionValue',
        $id, 'option_group_id', 'id'
      );
      if (!$params['option_group_id']) {
        throw new CRM_Core_Exception("Option value $id not found");
      }
    }
    $groupName = CRM_Core_BAO_OptionGroup::getNameById($params['option_group_id']);

    $op = $id ? 'edit' : 'create';
    CRM_Utils_Hook::pre($op, 'OptionValue', $id, $params);

    // action is taken depending upon the mode
    $optionValue = new CRM_Core_DAO_OptionValue();
    $optionValue->copyValues($params);

    $groupsSupportingDuplicateValues = ['languages'];
    if (!$id && !empty($params['value'])) {
      $dao = new CRM_Core_DAO_OptionValue();
      if (!in_array($groupName, $groupsSupportingDuplicateValues)) {
        $dao->value = $params['value'];
      }
      else {
        // CRM-21737 languages option group does not use unique values but unique names.
        $dao->name = $params['name'];
      }
      $dao->option_group_id = $params['option_group_id'];
      if ($dao->find(TRUE)) {
        throw new CRM_Core_Exception($groupName . ': Value already exists in the database: ' . ($dao->value ?? $dao->name));
      }
    }

    $optionValue->id = $id;
    $optionValue->save();
    $id = $optionValue->id;
    // When setting a default option, unset other options in this group as default
    // FIXME: The extra CRM_Utils_System::isNull is because the API will pass the string 'null'
    if (!empty($params['is_default']) && !CRM_Utils_System::isNull($params['is_default'])) {
      $optionValue->find(TRUE);
      self::updateOptionDefaults($params['option_group_id'], $optionValue->id, $optionValue, $groupName);
    }
    if (!empty($params['custom']) &&
      is_array($params['custom'])
    ) {
      CRM_Core_BAO_CustomValueTable::store($params['custom'], 'civicrm_option_value', $optionValue->id, $op);
    }

    Civi::cache('metadata')->clear();
    CRM_Core_PseudoConstant::flush();

    CRM_Utils_Hook::post($op, 'OptionValue', $id, $optionValue, $params);

    // Create relationship for payment instrument options
    if (!empty($params['financial_account_id'])) {
      $optionName = CRM_Core_BAO_OptionGroup::getNameById($params['option_group_id']);
      // Only create relationship for payment instrument options
      if ($optionName == 'payment_instrument') {
        $relationTypeId = civicrm_api3('OptionValue', 'getvalue', [
          'return' => 'value',
          'option_group_id' => 'account_relationship',
          'name' => 'Asset Account is',
        ]);
        $params = [
          'entity_table' => 'civicrm_option_value',
          'entity_id' => $optionValue->id,
          'account_relationship' => $relationTypeId,
          'financial_account_id' => $params['financial_account_id'],
        ];
        CRM_Financial_BAO_EntityFinancialAccount::add($params);
      }
    }
    return $optionValue;
  }

  /**
   * Delete Option Value.
   *
   * @param int $optionValueId
   *
   * @return bool
   * @deprecated
   */
  public static function del($optionValueId) {
    CRM_Core_Error::deprecatedFunctionWarning('deleteRecord');
    static::deleteRecord(['id' => $optionValueId]);
    return TRUE;
  }

  /**
   * Callback for hook_civicrm_pre().
   * @param \Civi\Core\Event\PreEvent $event
   * @throws CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_pre::{self}')]
  public static function self_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event) {
    if ($event->action === 'delete' && $event->id) {
      if (self::updateRecords($event->id, CRM_Core_Action::DELETE)) {
        Civi::cache('metadata')->clear();
        CRM_Core_PseudoConstant::flush();
      }
    }
  }

  /**
   * Permissions needed, on top of 'administer CiviCRM data', to change the values of an option group.
   *
   * Option values are data configuration. Groups that belong to a component also need
   * that component's permission, and sensitive groups need a stronger permission.
   * The options of custom fields are part of the custom field's definition, so changing
   * them needs 'access all custom data', like the custom field itself.
   *
   * @param string|null $groupName
   *
   * @return string[]
   *   Permissions that are all required.
   * @internal
   */
  public static function getWritePermissions(?string $groupName): array {
    $permissions = [
      'acl_role' => ['administer CiviCRM'],
      'safe_file_extension' => ['administer CiviCRM system'],
      'case_status' => ['administer CiviCase'],
      'encounter_medium' => ['administer CiviCase'],
      'redaction_rule' => ['administer CiviCase'],
      'campaign_type' => ['administer CiviCampaign'],
      'campaign_status' => ['administer CiviCampaign'],
      'engagement_index' => ['administer CiviCampaign'],
      'event_type' => ['access CiviEvent'],
      'participant_role' => ['access CiviEvent'],
      'participant_listing' => ['access CiviEvent'],
      'payment_instrument' => ['access CiviContribute'],
      'accept_creditcard' => ['access CiviContribute'],
      'soft_credit_type' => ['access CiviContribute'],
      'report_template' => ['administer Reports'],
    ];
    $groupPermissions = $permissions[$groupName] ?? [];
    if ($groupName && self::isCustomFieldOptionGroup($groupName)) {
      $groupPermissions[] = 'access all custom data';
    }
    return $groupPermissions;
  }

  /**
   * Is the option group used by any custom field?
   *
   * @param string $groupName
   *
   * @return bool
   */
  private static function isCustomFieldOptionGroup(string $groupName): bool {
    $groupId = CRM_Core_BAO_OptionGroup::getIdByName($groupName);
    if (!$groupId) {
      return FALSE;
    }
    foreach (CRM_Core_BAO_CustomGroup::getAll() as $customGroup) {
      if (in_array($groupId, array_column($customGroup['fields'], 'option_group_id'))) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Check the option group's extra permissions when changing a value (APIv4).
   *
   * @see self::getWritePermissions()
   * @see \Civi\Api4\Utils\CoreUtil::checkAccessRecord
   */
  #[CiviEventListener(event: 'civi.api4.authorizeRecord::{self}')]
  public static function self_civi_api4_authorizeRecord(AuthorizeRecordEvent $e): void {
    if (!self::checkGroupWriteAccess($e->getRecord(), $e->getUserID())) {
      $e->setAuthorized(FALSE);
    }
  }

  /**
   * Check the option group's extra permissions when changing a value (APIv3).
   *
   * APIv3 doesn't use authorizeRecord. This runs before the entity permission check.
   *
   * @see self::getWritePermissions()
   */
  #[CiviEventListener(event: 'civi.api.authorize', priority: 0)]
  public static function onApiAuthorize(AuthorizeEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] != 3 || $request['entity'] !== 'OptionValue' || empty($request['params']['check_permissions'])) {
      return;
    }
    if (str_starts_with(strtolower($request['action']), 'get')) {
      return;
    }
    if (!self::checkGroupWriteAccess($request['params'], CRM_Core_Session::getLoggedInContactID())) {
      throw new UnauthorizedException(ts('You do not have permission to change the options in this group.'));
    }
  }

  /**
   * Check the extra permissions of every option group a write touches.
   *
   * That's the value's stored group (for an update or delete) and the group it is saved to.
   *
   * @param array $record
   *   Values being written, as passed to APIv3 or APIv4.
   * @param int|null $userID
   *
   * @return bool
   */
  private static function checkGroupWriteAccess(array $record, ?int $userID): bool {
    $groupNames = [];
    if (!empty($record['id']) && is_numeric($record['id'])) {
      $storedGroupID = CRM_Core_DAO::getFieldValue(__CLASS__, $record['id'], 'option_group_id');
      if ($storedGroupID) {
        $groupNames[] = CRM_Core_BAO_OptionGroup::getNameById((int) $storedGroupID);
      }
    }
    foreach (['option_group_id', 'option_group_id:name', 'option_group_id.name', 'option_group_name'] as $key) {
      $group = $record[$key] ?? NULL;
      if (is_scalar($group) && $group !== '') {
        $groupNames[] = is_numeric($group) ? CRM_Core_BAO_OptionGroup::getNameById((int) $group) : (string) $group;
      }
    }
    foreach (array_unique(array_filter($groupNames)) as $groupName) {
      $permissions = self::getWritePermissions($groupName);
      if ($permissions && !CRM_Core_Permission::check($permissions, $userID)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Retrieve activity type label and description.
   *
   * @param int $activityTypeId
   *   Activity type id.
   *
   * @return array
   *   label and description
   */
  public static function getActivityTypeDetails($activityTypeId) {
    $query = "SELECT civicrm_option_value.label, civicrm_option_value.description
   FROM civicrm_option_value
        LEFT JOIN civicrm_option_group ON ( civicrm_option_value.option_group_id = civicrm_option_group.id )
   WHERE civicrm_option_group.name = 'activity_type'
         AND civicrm_option_value.value =  {$activityTypeId} ";

    $dao = CRM_Core_DAO::executeQuery($query);

    $dao->fetch();

    return [$dao->label, $dao->description];
  }

  /**
   * Get the Option Value title.
   *
   * @param int $id
   *   Id of Option Value.
   *
   * @return string
   *   title
   *
   */
  public static function getTitle($id) {
    return CRM_Core_DAO::getFieldValue('CRM_Core_DAO_OptionValue', $id, 'label');
  }

  /**
   * Updates contacts affected by the option value passed.
   *
   * @param int $optionValueId
   *   The option value id.
   * @param int $action
   *   The action describing whether prefix/suffix was UPDATED or DELETED.
   *
   * @return bool
   */
  public static function updateRecords(&$optionValueId, $action) {
    //finding group name
    $optionValue = new CRM_Core_DAO_OptionValue();
    $optionValue->id = $optionValueId;
    $optionValue->find(TRUE);

    $optionGroup = new CRM_Core_DAO_OptionGroup();
    $optionGroup->id = $optionValue->option_group_id;
    $optionGroup->find(TRUE);

    // group name
    $gName = $optionGroup->name;
    // value
    $value = $optionValue->value;

    // get the proper group name & affected field name
    // todo: this may no longer be needed for individuals - check inputs
    $individuals = [
      'gender' => 'gender_id',
      'individual_prefix' => 'prefix_id',
      'individual_suffix' => 'suffix_id',
      'communication_style' => 'communication_style_id',
      // Not only Individuals -- but the code seems to be generic for all contact types, despite the naming...
    ];
    $contributions = ['payment_instrument' => 'payment_instrument_id'];
    $activities = ['activity_type' => 'activity_type_id'];
    $participant = ['participant_role' => 'role_id'];
    $eventType = ['event_type' => 'event_type_id'];
    $aclRole = ['acl_role' => 'acl_role_id'];

    $all = array_merge($individuals, $contributions, $activities, $participant, $eventType, $aclRole);
    $fieldName = '';

    foreach ($all as $name => $id) {
      if ($gName == $name) {
        $fieldName = $id;
      }
    }
    if ($fieldName == '') {
      return TRUE;
    }

    if (array_key_exists($gName, $individuals)) {
      $contactDAO = new CRM_Contact_DAO_Contact();

      $contactDAO->$fieldName = $value;
      $contactDAO->find();

      while ($contactDAO->fetch()) {
        if ($action == CRM_Core_Action::DELETE) {
          $contact = new CRM_Contact_DAO_Contact();
          $contact->id = $contactDAO->id;
          $contact->find(TRUE);

          // make sure dates doesn't get reset
          $contact->birth_date = CRM_Utils_Date::isoToMysql($contact->birth_date);
          $contact->deceased_date = CRM_Utils_Date::isoToMysql($contact->deceased_date);
          $contact->$fieldName = 'NULL';
          $contact->save();
        }
      }

      return TRUE;
    }

    if (array_key_exists($gName, $contributions)) {
      $contribution = new CRM_Contribute_DAO_Contribution();
      $contribution->$fieldName = $value;
      $contribution->find();
      while ($contribution->fetch()) {
        if ($action == CRM_Core_Action::DELETE) {
          $contribution->$fieldName = 'NULL';
          $contribution->save();
        }
      }
      return TRUE;
    }

    if (array_key_exists($gName, $activities)) {
      $activity = new CRM_Activity_DAO_Activity();
      $activity->$fieldName = $value;
      $activity->find();
      while ($activity->fetch()) {
        $activity->delete();
      }
      return TRUE;
    }

    //delete participant role, type and event type option value
    if (array_key_exists($gName, $participant)) {
      $participantValue = new CRM_Event_DAO_Participant();
      $participantValue->$fieldName = $value;
      if ($participantValue->find(TRUE)) {
        return FALSE;
      }
      return TRUE;
    }

    //delete event type option value
    if (array_key_exists($gName, $eventType)) {
      $event = new CRM_Event_DAO_Event();
      $event->$fieldName = $value;
      if ($event->find(TRUE)) {
        return FALSE;
      }
      return TRUE;
    }

    //delete acl_role option value
    if (array_key_exists($gName, $aclRole)) {
      $entityRole = new CRM_ACL_DAO_EntityRole();
      $entityRole->$fieldName = $value;

      $aclDAO = new CRM_ACL_DAO_ACL();
      $aclDAO->entity_id = $value;
      if ($entityRole->find(TRUE) || $aclDAO->find(TRUE)) {
        return FALSE;
      }
      return TRUE;
    }
  }

  /**
   * Updates options values weights.
   *
   * @param int $opGroupId
   * @param array $opWeights
   *   Options value , weight pair.
   */
  public static function updateOptionWeights($opGroupId, $opWeights) {
    if (!is_array($opWeights) || empty($opWeights)) {
      return;
    }

    foreach ($opWeights as $opValue => $opWeight) {
      $optionValue = new CRM_Core_DAO_OptionValue();
      $optionValue->option_group_id = $opGroupId;
      $optionValue->value = $opValue;
      if ($optionValue->find(TRUE)) {
        $optionValue->weight = $opWeight;
        $optionValue->save();
      }
    }
  }

  /**
   * Get the values of all option values given an option group ID. Store in system cache
   * Does not take any filtering arguments. The object is to avoid hitting the DB and retrieve
   * from memory
   *
   * @param int $optionGroupID
   *   The option group for which we want the values from.
   *
   * @return array
   *   an array of array of values for this option group
   */
  public static function getOptionValuesArray($optionGroupID) {
    global $tsLocale;
    // check if we can get the field values from the system cache
    $cacheKey = "CRM_Core_BAO_OptionValue_OptionGroupID_{$optionGroupID}_$tsLocale";
    if (Civi::cache('metadata')->has($cacheKey)) {
      return Civi::cache('metadata')->get($cacheKey);
    }
    $dao = new CRM_Core_DAO_OptionValue();
    $dao->option_group_id = $optionGroupID;
    $dao->orderBy('weight ASC, label ASC');
    $dao->find();

    $optionValues = [];
    while ($dao->fetch()) {
      $optionValues[$dao->id] = [];
      CRM_Core_DAO::storeValues($dao, $optionValues[$dao->id]);
    }

    Civi::cache('metadata')->set($cacheKey, $optionValues);

    return $optionValues;
  }

  /**
   * Get the values of all option values given an option group ID as a key => value pair
   * Use above cached function to make it super efficient
   *
   * @param int $optionGroupID
   *   The option group for which we want the values from.
   *
   * @return array
   *   an associative array of label, value pairs
   */
  public static function getOptionValuesAssocArray($optionGroupID) {
    $optionValues = self::getOptionValuesArray($optionGroupID);

    $options = [];
    foreach ($optionValues as $id => $value) {
      $options[$value['value']] = $value['label'];
    }
    return $options;
  }

  /**
   * @deprecated since 6.23 will be removed around 6.29
   *
   * @param string $optionGroupName
   *   The option group name for which we want the values from.
   *
   * @return array
   *   an associative array of label, value pairs
   */
  public static function getOptionValuesAssocArrayFromName($optionGroupName) {
    CRM_Core_Error::deprecatedFunctionWarning('Civi::entity()->getOptions');
    $dao = new CRM_Core_DAO_OptionGroup();
    $dao->name = $optionGroupName;
    $dao->selectAdd();
    $dao->selectAdd('id');
    $dao->find(TRUE);
    $optionValues = self::getOptionValuesArray($dao->id);

    $options = [];
    foreach ($optionValues as $id => $value) {
      $options[$value['value']] = $value['label'];
    }
    return $options;
  }

  /**
   * Ensure an option value exists.
   *
   * This function is intended to be called from the upgrade script to ensure
   * that an option value exists, without hitting an error if it already exists.
   *
   * This is sympathetic to sites who might pre-add it.
   *
   * @param array $params the option value attributes.
   * @return array the option value attributes.
   */
  public static function ensureOptionValueExists($params) {
    $result = civicrm_api3('OptionValue', 'get', [
      'option_group_id' => $params['option_group_id'],
      'name' => $params['name'],
      'return' => ['id', 'value'],
      'sequential' => 1,
    ]);

    if (!$result['count']) {
      $result = civicrm_api3('OptionValue', 'create', $params);
    }

    return CRM_Utils_Array::first($result['values']);
  }

  /**
   * Update the default values of other options in the group when the new value is set to is_default.
   *
   * @param int $optionGroupID
   * @param int $id
   * @param \CRM_Core_DAO_OptionValue $optionValue
   * @param string $groupName
   */
  private static function updateOptionDefaults(int $optionGroupID, int $id, CRM_Core_DAO_OptionValue $optionValue, string $groupName): void {
    $query = 'UPDATE civicrm_option_value SET is_default = 0 WHERE option_group_id = %1 AND id <> %2';
    $queryParams = [1 => [$optionGroupID, 'Integer'], 2 => [$id, 'Integer']];

    if (in_array($groupName, ['email_greeting', 'postal_greeting', 'addressee'], TRUE)) {
      $variableNumber = count($queryParams) + 1;
      $query .= ' AND filter = %' . $variableNumber;
      $queryParams[$variableNumber] = [(int) $optionValue->filter, 'Integer'];
    }

    CRM_Core_DAO::executeQuery($query, $queryParams);
  }

}
