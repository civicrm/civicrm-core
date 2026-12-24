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

namespace Civi\Api4\Service\Links;

trait LinksProviderTrait {

  /**
   * Given a set of links, find the one with the specified ui_action
   *
   * @param $links
   * @param $uiAction
   * @return int|null
   */
  protected static function getActionIndex($links, $uiAction): ?int {
    foreach ($links as $index => $link) {
      if (($link['ui_action'] ?? NULL) === $uiAction || str_contains($link['path'] ?? '', "action=$uiAction")) {
        return $index;
      }
    }
    return NULL;
  }

  /**
   * Look up a field of a record, for when the request did not supply it.
   *
   * The lookup is cached, because each link of a row is requested separately.
   *
   * @internal
   * @param string $entityName
   * @param mixed $searchValue
   * @param string $fieldName
   * @param string $searchField
   * @return string|int|null
   */
  protected static function lookupField(string $entityName, $searchValue, string $fieldName, string $searchField = 'id') {
    if (!$searchValue || !is_numeric($searchValue)) {
      return NULL;
    }
    $daoName = \CRM_Core_DAO_AllCoreTables::getDAONameForEntity($entityName);
    return \CRM_Core_DAO::getFieldValue($daoName, $searchValue, $fieldName, $searchField);
  }

  /**
   * Get the name of an option from its id.
   *
   * @internal
   * @param string $entityName
   * @param string $fieldName
   * @param mixed $optionId
   */
  protected static function getOptionName(string $entityName, string $fieldName, $optionId): ?string {
    if (!is_numeric($optionId)) {
      return NULL;
    }
    $options = \Civi::entity($entityName)->getOptions($fieldName, [], TRUE);
    return array_column($options, 'name', 'id')[$optionId] ?? NULL;
  }

}
