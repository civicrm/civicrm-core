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
namespace Civi\API;

use Civi\Api4\Utils\CoreUtil;

/**
 * Class Request
 * @package Civi\API
 */
class Request {
  private static int $nextId = 1;

  /**
   * Create a formatted/normalized request object.
   *
   * @param string $entity
   *   API entity name.
   * @param string $action
   *   API action name.
   * @param array $params
   *   API parameters.
   *
   * @throws \Civi\API\Exception\NotImplementedException
   * @return \Civi\Api4\Generic\AbstractAction|array
   */
  public static function create(string $entity, string $action, array $params) {
    switch ($params['version'] ?? NULL) {
      case 3:
        return [
          'id' => self::getNextId(),
          'version' => 3,
          'params' => $params,
          'fields' => NULL,
          'entity' => self::normalizeEntityName($entity),
          'action' => self::normalizeActionName($action),
        ];

      case 4:
        if (!self::isValidApiName($entity) || !self::isValidApiName($action)) {
          throw new \Civi\API\Exception\NotImplementedException("API ($entity, $action) does not exist (or the extension it belongs to is not enabled).");
        }
        $className = CoreUtil::getApiClass($entity);
        $callable = [$className, $action];
        if (!$className || !is_callable($callable)) {
          throw new \Civi\API\Exception\NotImplementedException("API ($entity, $action) does not exist (or the extension it belongs to is not enabled).");
        }
        // Extra arguments used e.g. by dynamic entities like Multi-Record custom groups & the ECK extension
        $args = (array) CoreUtil::getInfoItem($entity, 'class_args');
        /** @var \Civi\Api4\Generic\AbstractAction $apiRequest */
        $apiRequest = call_user_func_array($callable, $args);
        if (!$apiRequest instanceof \Civi\Api4\Generic\AbstractAction) {
          throw new \Civi\API\Exception\NotImplementedException("API ($entity, $action) does not exist (or the extension it belongs to is not enabled).");
        }
        foreach ($params as $name => $param) {
          $apiRequest->set($name, $param);
        }
        return $apiRequest;

      default:
        throw new \Civi\API\Exception\NotImplementedException("Unknown api version");
    }
  }

  /**
   * Normalize entity to be CamelCase.
   *
   * APIv1-v3 munges entity/action names, and accepts any mixture of case and underscores.
   *
   * @param string $entity
   * @return string
   */
  public static function normalizeEntityName($entity) {
    return \CRM_Core_DAO_AllCoreTables::convertEntityNameToCamel(\CRM_Utils_String::munge($entity), TRUE);
  }

  /**
   * Normalize api action name to be lowercase.
   *
   * APIv1-v3 munges entity/action names, and accepts any mixture of case and underscores.
   *
   * @param $action
   * @param $version
   * @return string
   */
  public static function normalizeActionName($action) {
    return strtolower(\CRM_Utils_String::munge($action));
  }

  /**
   * Is this a plain PHP identifier suitable for an APIv4 entity or action name?
   *
   * APIv4 resolves these names to class names and methods. Reject namespace
   * separators and other path-like characters so request input cannot steer
   * class_exists() or dynamic dispatch toward unintended classes.
   *
   * @param string $name
   * @return bool
   */
  private static function isValidApiName(string $name): bool {
    return (bool) preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $name);
  }

  public static function getNextId(): int {
    return self::$nextId++;
  }

}
