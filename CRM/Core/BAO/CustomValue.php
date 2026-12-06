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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

use Civi\Api4\Event\AuthorizeRecordEvent;
use Civi\Core\Attribute\CiviEventListener;

/**
 * Business objects for managing custom data values.
 */
class CRM_Core_BAO_CustomValue extends CRM_Core_DAO {

  /**
   * Validate a value against a CustomField type.
   *
   * @param string $type
   *   The type of the data.
   * @param string $value
   *   The data to be validated.
   *
   * @return bool
   *   True if the value is of the specified type
   */
  public static function typecheck($type, $value) {
    switch ($type) {
      case 'Memo':
        return TRUE;

      case 'String':
        return CRM_Utils_Rule::string($value);

      case 'Int':
        return CRM_Utils_Rule::integer($value);

      case 'Float':
      case 'Money':
        return CRM_Utils_Rule::numeric($value);

      case 'Date':
        if (is_numeric($value)) {
          return CRM_Utils_Rule::dateTime($value);
        }
        else {
          return CRM_Utils_Rule::date($value);
        }
      case 'Boolean':
        return CRM_Utils_Rule::boolean($value);

      case 'ContactReference':
      case 'EntityReference':
        return CRM_Utils_Rule::positiveInteger($value);

      case 'StateProvince':

        //fix for multi select state, CRM-3437
        $valid = FALSE;
        $mulValues = explode(',', $value);
        foreach ($mulValues as $key => $state) {
          $valid = array_key_exists(strtolower(trim($state)),
              array_change_key_case(array_flip(CRM_Core_PseudoConstant::stateProvinceAbbreviation()), CASE_LOWER)
            ) || array_key_exists(strtolower(trim($state)),
              array_change_key_case(array_flip(CRM_Core_PseudoConstant::stateProvince()), CASE_LOWER)
            );
          if (!$valid) {
            break;
          }
        }
        return $valid;

      case 'Country':

        //fix multi select country, CRM-3437
        $valid = FALSE;
        $mulValues = explode(',', $value);
        foreach ($mulValues as $key => $country) {
          $valid = array_key_exists(strtolower(trim($country)),
              array_change_key_case(array_flip(CRM_Core_PseudoConstant::countryIsoCode()), CASE_LOWER)
            ) || array_key_exists(strtolower(trim($country)),
              array_change_key_case(array_flip(CRM_Core_PseudoConstant::country()), CASE_LOWER)
            );
          if (!$valid) {
            break;
          }
        }
        return $valid;

      case 'Link':
        return CRM_Utils_Rule::url($value);
    }
    return FALSE;
  }

  /**
   * Given a 'civicrm' type string, return the mysql data store area
   *
   * @param string $type
   *   The civicrm type string.
   *
   * @return string|null
   *   the mysql data store placeholder
   */
  public static function typeToField($type) {
    switch ($type) {
      case 'String':
      case 'File':
        return 'char_data';

      case 'Boolean':
      case 'Int':
      case 'StateProvince':
      case 'Country':
      case 'Auto-complete':
        return 'int_data';

      case 'Float':
        return 'float_data';

      case 'Money':
        return 'decimal_data';

      case 'Memo':
        return 'memo_data';

      case 'Date':
        return 'date_data';

      case 'Link':
        return 'char_data';

      default:
        return NULL;
    }
  }

  /**
   * @param array $formValues
   * @return null
   */
  public static function fixCustomFieldValue(&$formValues) {
    if (empty($formValues)) {
      return NULL;
    }
    foreach (array_keys($formValues) as $key) {
      if (!str_starts_with($key, 'custom_')) {
        continue;
      }
      elseif (empty($formValues[$key])) {
        continue;
      }

      $field = CRM_Core_BAO_CustomField::getField((int) substr($key, 7));
      $htmlType = $field['html_type'] ?? NULL;
      $dataType = $field['data_type'] ?? NULL;

      if (is_array($formValues[$key])) {
        if (!in_array(key($formValues[$key]), CRM_Core_DAO::acceptedSQLOperators(), TRUE)) {
          $formValues[$key] = ['IN' => $formValues[$key]];
        }
      }
      elseif (($htmlType == 'TextArea' ||
          ($htmlType == 'Text' && $dataType == 'String')
        ) && str_contains($formValues[$key], '%')
      ) {
        $formValues[$key] = ['LIKE' => $formValues[$key]];
      }
      elseif ($htmlType == 'Autocomplete-Select' && !empty($formValues[$key]) && is_string($formValues[$key]) && (strpos($formValues[$key], ',') != FALSE)) {
        $formValues[$key] = ['IN' => explode(',', $formValues[$key])];
      }
    }
  }

  /**
   * Delete option value give an option value and custom group id.
   *
   * @param int $customValueID
   *   Custom value ID.
   * @param int $customGroupID
   *   Custom group ID.
   * @param int|null $checkEntityID
   *   Optional entity ID to ensure the custom value belongs to.
   *
   * @throws \CRM_Core_Exception
   */
  public static function deleteCustomValue($customValueID, $customGroupID, ?int $checkEntityID = NULL) {
    // first we need to find custom value table, from custom group ID
    $tableName = CRM_Core_BAO_CustomGroup::getGroup(['id' => $customGroupID])['table_name'] ?? NULL;
    if (!$tableName) {
      return;
    }

    // Retrieve the $entityId so we can pass that to the hook.
    $entityID = (int) CRM_Core_DAO::singleValueQuery("SELECT entity_id FROM `{$tableName}` WHERE id = %1", [
      1 => [$customValueID, 'Integer'],
    ]);

    if ($checkEntityID && $entityID !== $checkEntityID) {
      throw new CRM_Core_Exception('Custom value does not belong to the specified entity.');
    }

    // delete custom value from corresponding custom value table
    $sql = "DELETE FROM `{$tableName}` WHERE id = %1";
    CRM_Core_DAO::executeQuery($sql, [1 => [$customValueID, 'Integer']]);

    CRM_Utils_Hook::custom('delete',
      (int) $customGroupID,
      $entityID,
      $customValueID
    );
  }

  /**
   * ACL clause for an APIv4 custom pseudo-entity (aka multi-record custom group).
   * @param string|null $entityName
   * @param int|null $userId
   * @param array $conditions
   * @return array
   */
  public function addSelectWhereClause(?string $entityName = NULL, ?int $userId = NULL, array $conditions = []): array {
    // Some legacy code omits $entityName, in which case fall-back on 'Contact' which until 2023
    // was the only type of entity that could be extended by multi-record custom groups.
    $groupName = \Civi\Api4\Utils\CoreUtil::getCustomGroupName((string) $entityName);
    $joinEntity = $groupName ? CRM_Core_BAO_CustomGroup::getEntityForGroup($groupName) : 'Contact';
    $clauses = [
      'entity_id' => CRM_Utils_SQL::mergeSubquery($joinEntity),
    ];
    CRM_Utils_Hook::selectWhereClause($entityName ?? $this, $clauses);
    return $clauses;
  }

  /**
   * Access check for multi-record custom pseudo-entities
   * @see \Civi\Api4\Utils\CoreUtil::checkAccessRecord
   */
  #[CiviEventListener(event: 'civi.api4.authorizeRecord')]
  public static function on_civi_api4_authorizeRecord(AuthorizeRecordEvent $e): void {
    $groupName = \Civi\Api4\Utils\CoreUtil::getCustomGroupName($e->getEntityName());
    if (!$groupName) {
      return;
    }

    // This check implements two rules: you must have access to the specific custom-data-group - and to the underlying record (e.g. Contact).
    $record = $e->getRecord();
    $userID = $e->getUserID();
    $action = $e->getActionName();

    // Expecting APIv4-style entity name
    $customGroup = \CRM_Core_BAO_CustomGroup::getGroup(['name' => $groupName]);
    if (!$customGroup) {
      throw new \CRM_Core_Exception("Custom group $groupName not found");
    }
    $extends = \CRM_Core_BAO_CustomGroup::getEntityFromExtends($customGroup['extends']);
    $id = $customGroup['id'];

    $actionType = $action === 'get' ? CRM_Core_Permission::VIEW : CRM_Core_Permission::EDIT;
    if (!\CRM_Core_BAO_CustomGroup::checkGroupAccess($id, $actionType, $userID)) {
      $e->setAuthorized(FALSE);
      return;
    }

    $delegatedAction = $action === 'get' ? 'get' : 'update';
    $storedEid = NULL;

    // When referencing an existing record, verify access to the stored target entity
    if (!empty($record['id'])) {
      $tableName = $customGroup['table_name'];
      $storedEid = CRM_Core_DAO::singleValueQuery("SELECT entity_id FROM `$tableName` WHERE id = " . (int) $record['id']);
      if ($storedEid && !\Civi\Api4\Utils\CoreUtil::checkAccessDelegated($extends, $delegatedAction, ['id' => $storedEid], $userID)) {
        $e->setAuthorized(FALSE);
        return;
      }
      // entity_id on an existing custom value cannot be reassigned to another entity
      if ($storedEid && isset($record['entity_id']) && (int) $record['entity_id'] !== (int) $storedEid) {
        $e->setAuthorized(FALSE);
        return;
      }
    }

    $eid = $record['entity_id'] ?? $storedEid ?? NULL;
    $e->setAuthorized(\Civi\Api4\Utils\CoreUtil::checkAccessDelegated($extends, $delegatedAction, ['id' => $eid], $userID));
  }

}
