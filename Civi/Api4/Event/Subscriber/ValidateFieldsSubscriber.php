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

use Civi\API\Event\PrepareEvent;
use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\AbstractCreateAction;
use Civi\Api4\Generic\AbstractSaveAction;
use Civi\Api4\Generic\AbstractUpdateAction;
use Civi\Api4\Generic\BasicReplaceAction;
use Civi\Api4\Utils\CoreUtil;

/**
 * Validate field inputs based on annotations in the action class
 *
 * @service civi.api4.validateFields
 */
class ValidateFieldsSubscriber extends Generic\AbstractPrepareSubscriber {

  /**
   * @return array
   */
  public static function getSubscribedEvents(): array {
    return [
      // Validating between W_EARLY and W_MIDDLE allows other event subscribers to
      // alter params without constraint (only params added W_EARLY will be validated).
      'civi.api.prepare' => [['onApiPrepare', 50]],
    ];
  }

  /**
   * @param \Civi\API\Event\PrepareEvent $event
   * @throws \Exception
   */
  public function onApiPrepare(PrepareEvent $event) {
    /** @var \Civi\Api4\Generic\AbstractAction $apiRequest */
    $apiRequest = $event->getApiRequest();
    if (is_a($apiRequest, 'Civi\Api4\Generic\AbstractAction')) {
      foreach ($apiRequest->getParamRules() as $param => $info) {
        $getParam = 'get' . ucfirst($param);
        $value = $apiRequest->$getParam();
        // Required fields
        if (!empty($info['required']) && ($value === NULL || $value === '' || $value === [] || $value === FALSE)) {
          throw new \CRM_Core_Exception('Parameter "' . $param . '" is required.');
        }
        if (!empty($info['type']) && !self::checkType($value, $info['type'])) {
          throw new \CRM_Core_Exception('Parameter "' . $param . '" is not of the correct type. Expecting ' . implode(' or ', $info['type']) . '.');
        }
        if (!empty($info['deprecated']) && isset($value)) {
          \CRM_Core_Error::deprecatedWarning('APIv4 ' . $apiRequest->getEntityName() . ".$param parameter is deprecated.");
        }
      }
      self::checkUnknownValueKeys($apiRequest);
    }
  }

  /**
   * Warn about write values whose keys name no field on the entity.
   *
   * @param \Civi\Api4\Generic\AbstractAction $apiRequest
   */
  private static function checkUnknownValueKeys(AbstractAction $apiRequest): void {
    if (!in_array($apiRequest->getActionName(), ['create', 'update', 'save', 'replace'], TRUE)) {
      return;
    }
    if ($apiRequest instanceof AbstractCreateAction || $apiRequest instanceof AbstractUpdateAction) {
      $valueSets = [$apiRequest->getValues()];
    }
    elseif ($apiRequest instanceof AbstractSaveAction || $apiRequest instanceof BasicReplaceAction) {
      $valueSets = array_merge([$apiRequest->getDefaults()], $apiRequest->getRecords());
    }
    else {
      return;
    }
    $unknown = self::unknownValueKeys($apiRequest, $valueSets);
    if ($unknown) {
      \CRM_Core_Error::deprecatedWarning('APIv4 ' . $apiRequest->getEntityName() . '.' . $apiRequest->getActionName() . ' received unknown fields: ' . implode(', ', $unknown) . '.');
    }
  }

  /**
   * Keys of a DAO entity's write values that name no field, e.g. a misspelt `is_monetory`: they are never saved.
   *
   * A key counts as a field with a suffix (`status_id:name`), as a lookup through a field (`contact_id.external_identifier`)
   * and as a custom field in any form the write accepts (`custom_12`).
   *
   * @param \Civi\Api4\Generic\AbstractAction $apiRequest
   * @param array $records
   * @return string[]
   */
  private static function unknownValueKeys(AbstractAction $apiRequest, array $records): array {
    if (!CoreUtil::isType($apiRequest->getEntityName(), 'DAOEntity')) {
      return [];
    }
    // Columns of a disabled component are missing from getFields but are still saved.
    $entityName = $apiRequest->getEntityName();
    $columns = \Civi\Schema\EntityRepository::entityExists($entityName)
      ? \Civi::entity($entityName)->getSupportedFields()
      : [];
    $unknown = [];
    foreach ($records as $record) {
      // An update writes through the same BAO as a create, so the create spec names its fields too.
      $fields = \Civi::service('spec_gatherer')->getAllFields($apiRequest->getEntityName(), 'create', (array) $record) + $columns;
      foreach (array_keys((array) $record) as $key) {
        $name = is_string($key) ? explode(':', $key)[0] : NULL;
        if ($name !== NULL && !isset($fields[$name]) && !isset($fields[explode('.', $name)[0]]) && !\CRM_Core_BAO_CustomField::getFieldByName($name)) {
          $unknown[$key] = $key;
        }
      }
    }
    return array_values($unknown);
  }

  /**
   * Validate variable type on input
   *
   * @param $value
   * @param $types
   * @return bool
   * @throws \CRM_Core_Exception
   */
  public static function checkType($value, $types) {
    if ($value === NULL) {
      return TRUE;
    }
    // Api4 only accepts scalar/array params
    if (is_object($value)) {
      return FALSE;
    }
    foreach ($types as $type) {
      // Typed array, e.g. `string[]`
      if (str_ends_with($type, '[]')) {
        $itemType = substr($type, 0, -2);
        // Unlike the param itself, items are not implicitly nullable
        $isInvalid = fn($item) => ($item === NULL && $itemType !== 'mixed') || !self::checkType($item, [$itemType]);
        if (is_array($value) && !array_filter($value, $isInvalid)) {
          return TRUE;
        }
        continue;
      }
      switch ($type) {
        case 'array':
        case 'bool':
        case 'string':
          $tester = 'is_' . $type;
          if ($tester($value)) {
            return TRUE;
          }
          break;

        case 'int':
          if (\CRM_Utils_Rule::integer($value)) {
            return TRUE;
          }
          break;

        case 'float':
          if (\CRM_Utils_Rule::numeric($value)) {
            return TRUE;
          }
          break;

        case 'mixed':
          return TRUE;

        default:
          // Quoted literal, e.g. the '*' in `bool|array|'*'`
          if (preg_match("/^'.*'$/", $type)) {
            if (is_string($value) && $type === "'$value'") {
              return TRUE;
            }
            break;
          }
          throw new \CRM_Core_Exception('Unknown parameter type: ' . $type);
      }
    }
    return FALSE;
  }

}
