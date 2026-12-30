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

namespace Civi\Search;

use Civi\Api4\Action\SearchDisplay\AbstractRunAction;
use Civi\Api4\Entity;
use Civi\Api4\Query\SqlEquation;
use Civi\Api4\Query\SqlFunction;
use Civi\Api4\SearchDisplay;
use Civi\Api4\Tag;
use Civi\Api4\Utils\CoreUtil;
use CRM_Search_ExtensionUtil as E;

/**
 * Class Admin
 * @package Civi\Search
 */
class Admin {

  /**
   * Returns clientside data needed for the `crmSearchAdmin` Angular module.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  public static function getAdminSettings(): array {
    // Check minimum permission needed to reach this
    if (!\CRM_Core_Permission::check('manage own search_kit')) {
      return [];
    }
    $cacheKey = \Civi::cache('metadata')->get('search_kit_admin_settings_key');
    if (!$cacheKey) {
      $cacheKey = uniqid();
      \Civi::cache('metadata')->set('search_kit_admin_settings_key', $cacheKey);
    }
    $data = [
      'defaultPagerSize' => (int) \Civi::settings()->get('default_pager_size'),
      'modules' => \CRM_Core_BAO_Managed::getBaseModules(),
      'cacheKey' => $cacheKey,
      'tags' => Tag::get()
        ->addSelect('id', 'label', 'color', 'is_selectable', 'description')
        ->addWhere('used_for', 'CONTAINS', 'civicrm_saved_search')
        ->execute(),
    ];
    return $data;
  }

  /**
   * Returns system metadata needed for the `crmSearchAdmin` Angular module.
   *
   * Note: All dynamic data returned by this function MUST be derived from the `metadata` cache (or Civi::$statics).
   * Flushing that one cache must be sufficient to make this function return fresh data.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  public static function getAdminMetadata(): array {
    // Check minimum permission needed to reach this
    if (!\CRM_Core_Permission::check('manage own search_kit')) {
      return [];
    }
    $schema = self::getSchema();
    $data = [
      'schema' => self::addImplicitFKFields($schema),
      'joins' => self::getJoins($schema),
      'pseudoFields' => AbstractRunAction::getPseudoFields(),
      'operators' => \CRM_Utils_Array::makeNonAssociative(self::getOperators()),
      'permissions' => \CRM_Core_Permission::getPermissionList(['group', 'IN', ['civicrm', 'cms', 'userRole']]),
      'functions' => self::getSqlFunctions(),
      'displayTypes' => Display::getDisplayTypes(['id', 'name', 'label', 'description', 'icon', 'grouping']),
      'styles' => \CRM_Utils_Array::makeNonAssociative(self::getStyles()),
      'defaultDisplay' => SearchDisplay::getDefault(FALSE)->setSavedSearch(['id' => NULL])->execute()->first(),
      'defaultDistanceUnit' => \CRM_Utils_Address::getDefaultDistanceUnit(),
      'optionAttributes' => \CRM_Core_SelectValues::optionAttributes(),
      'jobFrequency' => \Civi\Api4\Job::getFields()
        ->addWhere('name', '=', 'run_frequency')
        ->setLoadOptions(['id', 'label'])
        ->execute()->first()['options'],
      'dateFormats' => self::getDateFormats(),
      'setOperations' => \CRM_Core_SelectValues::setOperations(),
      'numberAttributes' => [
        \NumberFormatter::MAX_FRACTION_DIGITS => E::ts('Max Decimal Places'),
        \NumberFormatter::MIN_FRACTION_DIGITS => E::ts('Min Decimal Places'),
      ],
    ];
    return $data;
  }

  /**
   * Returns operators supported by SearchKit with translated labels.
   *
   * This is a subset of APIv4 operators; some redundant ones are omitted for clarity.
   *
   * @return string[]
   */
  public static function getOperators():array {
    return [
      '=' => '=',
      '!=' => '≠',
      '>' => '>',
      '<' => '<',
      '>=' => '≥',
      '<=' => '≤',
      'CONTAINS' => E::ts('Contains All'),
      'NOT CONTAINS' => E::ts("Doesn't Contain All"),
      'CONTAINS ONE OF' => E::ts('Contains Any'),
      'NOT CONTAINS ONE OF' => E::ts("Doesn't Contain Any"),
      'IN' => E::ts('Is One Of'),
      'NOT IN' => E::ts('Not One Of'),
      'LIKE' => E::ts('Is Like'),
      'NOT LIKE' => E::ts('Not Like'),
      'REGEXP' => E::ts('Matches Pattern'),
      'NOT REGEXP' => E::ts("Doesn't Match Pattern"),
      'REGEXP BINARY' => E::ts('Matches Pattern (case-sensitive)'),
      'NOT REGEXP BINARY' => E::ts("Doesn't Match Pattern (case-sensitive)"),
      'BETWEEN' => E::ts('Is Between'),
      'NOT BETWEEN' => E::ts('Not Between'),
      'IS EMPTY' => E::ts('Is Empty'),
      'IS NOT EMPTY' => E::ts('Not Empty'),
      'IS NOT NULL' => E::ts('Any Value'),
      'IS NULL' => E::ts('No Value'),
    ];
  }

  /**
   * Returns list of css style names (based on Bootstrap3).
   *
   * @return string[]
   */
  public static function getStyles():array {
    return [
      'default' => E::ts('Default'),
      'primary' => E::ts('Primary'),
      'secondary' => E::ts('Secondary'),
      'success' => E::ts('Success'),
      'info' => E::ts('Info'),
      'warning' => E::ts('Warning'),
      'danger' => E::ts('Danger'),
    ];
  }

  /**
   * Fetch all entities the current user has permission to `get`.
   *
   * @return array[]
   * @throws \CRM_Core_Exception
   */
  public static function getSchema(): array {
    $schema = [];
    $entities = Entity::get()
      ->addSelect('name', 'title', 'title_plural', 'bridge_title', 'type', 'primary_key', 'description', 'label_field', 'parent_field', 'search_fields', 'icon', 'dao', 'bridge', 'ui_join_filters', 'searchable', 'order_by', 'facade_of')
      ->addWhere('searchable', '!=', 'none')
      ->addOrderBy('title_plural')
      ->execute();
    foreach ($entities as $entity) {
      // Skip if entity doesn't have a 'get' action or the user doesn't have permission to use get.
      // Permission for 'getActions' itself is not required.
      if (in_array('get', CoreUtil::getAllowedEntityActions($entity['name']), TRUE)) {
        $getAction = civicrm_api4($entity['name'], 'getActions', [
          'checkPermissions' => FALSE,
          'where' => [['name', '=', 'get']],
          'select' => ['params', 'ui_params'],
        ])->single();
        // Add links with translatable titles
        $links = Display::getEntityLinks($entity['name']);
        if ($links) {
          $entity['links'] = array_values($links);
        }
        try {
          $getFields = civicrm_api4($entity['name'], 'getFields', [
            'select' => ['name', 'title', 'label', 'description', 'type', 'options', 'input_type', 'input_attrs', 'data_type', 'serialize', 'entity', 'fk_entity', 'fk_column', 'dfk_entities', 'readonly', 'operators', 'suffixes', 'nullable', 'default_value'],
            'where' => [['deprecated', '=', FALSE], ['name', 'NOT IN', ['api_key', 'hash']]],
            'orderBy' => ['label' => 'ASC'],
          ])->indexBy('name');
        }
        catch (\CRM_Core_Exception $e) {
          \Civi::log()->warning('Entity could not be loaded', ['entity' => $entity['name']]);
          continue;
        }
        $entity['fields'] = [];
        foreach ($getFields as $field) {
          $field['fieldName'] = $field['name'];
          // Few fields have a default, so omit it from the rest to keep the metadata small
          if (!isset($field['default_value'])) {
            unset($field['default_value']);
          }
          // Hack for RelationshipCache to make Relationship fields editable
          if ($entity['name'] === 'RelationshipCache') {
            if (in_array($field['name'], ['is_active', 'start_date', 'end_date'])) {
              $field['readonly'] = FALSE;
            }
          }
          $entity['fields'][] = $field;
        }
        $entity['default_columns'] = self::getDefaultColumns($entity, $getFields);
        $params = $getAction['params'];
        // Entity must support at least these params or it is too weird for search kit
        if (!array_diff(['select', 'where', 'orderBy', 'limit', 'offset'], array_keys($params))) {
          \CRM_Utils_Array::remove($params, 'checkPermissions', 'debug', 'chain', 'language', 'select', 'where', 'orderBy', 'limit', 'offset');
          foreach ($getAction['ui_params'] as $uiParam) {
            $entity['ui_params'][] = $uiParam + $params[$uiParam['name']];
          }
          $schema[$entity['name']] = ['params' => array_keys($params)] + $entity;
        }
      }
    }
    return $schema;
  }

  /**
   * Build default columns - these are used when creating a new search with this entity
   *
   * @param array $entity
   * @param iterable $getFields
   * @return array
   */
  private static function getDefaultColumns(array $entity, iterable $getFields): array {
    // Start with id & label
    $defaultColumns = array_merge(
      $entity['primary_key'] ?? [],
      $entity['search_fields'] ?? []
    );
    $possibleColumns = [];
    // Include grouping fields like "event_type_id"
    foreach ((array) (CoreUtil::getCustomGroupExtends($entity['name'])['grouping'] ?? []) as $column) {
      $possibleColumns[$column] = "$column:label";
    }
    // Other possible relevant columns... now we're just guessing
    //
    // TODO: these can be specified using the @searchColumns annotation on
    // the Api4 entity class so would probably be better to specify sensible
    // options for core entities explicitly - which allows you to order logically too
    $possibleColumns['description'] = 'description';
    // E.g. "activity_status_id"
    $possibleColumns[strtolower($entity['name']) . 'status_id'] = strtolower($entity['name']) . 'status_id:label';
    $possibleColumns['start_date'] = 'start_date';
    $possibleColumns['end_date'] = 'end_date';
    $possibleColumns['is_active'] = 'is_active';
    foreach ($possibleColumns as $fieldName => $columnName) {
      if (
        (str_contains($columnName, ':') && !empty($getFields[$fieldName]['options'])) ||
        (!str_contains($columnName, ':') && !empty($getFields[$fieldName]))
      ) {
        $defaultColumns[] = $columnName;
      }
    }
    // `array_unique` messes with the index so reset it with `array_values` so it cleanly encodes to a json array
    return array_values(array_unique($defaultColumns));
  }

  /**
   * Add in FK fields for implicit joins.
   *
   * For example, add a `campaign_id.title` field to the Contribution entity.
   *
   * @param array $schema
   * @return array
   */
  private static function addImplicitFKFields(array $schema):array {
    foreach ($schema as &$entity) {
      if ($entity['searchable'] !== 'bridge') {
        foreach (array_reverse($entity['fields'] ?? [], TRUE) as $index => $field) {
          if (!empty($field['fk_entity']) && !$field['options'] && !$field['suffixes'] && !empty($schema[$field['fk_entity']]['search_fields'])) {
            $labelFields = array_unique(array_merge($schema[$field['fk_entity']]['search_fields'], (array) ($schema[$field['fk_entity']]['label_field'] ?? [])));
            $isCustom = strpos($field['name'], '.');
            // Custom fields: append "Contact ID" etc. to original field label
            if ($isCustom) {
              $idField = array_column($schema[$field['fk_entity']]['fields'], NULL, 'name')['id'];
              $entity['fields'][$index]['label'] .= ' ' . $idField['title'];
            }
            // DAO fields: use title instead of label since it represents the id (title usually ends in ID but label does not)
            else {
              $entity['fields'][$index]['label'] = $field['title'];
              // Multivalued pseudo-fields (e.g. Activity.target_contact_id) do not support implicit joins
              if (!empty($field['serialize'])) {
                continue;
              }
            }
            foreach ($labelFields as $labelField) {
              // Add the label field from the other entity to this entity's list of fields
              $newField = \CRM_Utils_Array::findAll($schema[$field['fk_entity']]['fields'], ['name' => $labelField])[0] ?? NULL;
              if ($newField) {
                $newField['name'] = $field['name'] . '.' . $labelField;
                $newField['label'] = $field['label'] . ' ' . $newField['label'];
                $newField['implicit_join'] = $field['fk_entity'];
                array_splice($entity['fields'], $index + 1, 0, [$newField]);
              }
            }
          }
        }
        // Useful address fields (see ContactSchemaMapSubscriber)
        if ($entity['name'] === 'Contact') {
          $addressFields = ['city', 'state_province_id', 'country_id', 'street_address', 'postal_code', 'supplemental_address_1'];
          foreach ($addressFields as $fieldName) {
            foreach (['primary', 'billing'] as $type) {
              $newField = \CRM_Utils_Array::findAll($schema['Address']['fields'], ['name' => $fieldName])[0];
              $newField['name'] = "address_$type.$fieldName";
              $arg = [1 => $newField['label']];
              $newField['label'] = $type === 'primary' ? ts('Address (primary) %1', $arg) : ts('Address (billing) %1', $arg);
              $entity['fields'][] = $newField;
            }
          }
        }
        // Contact ID of primary membership.
        if ($entity['name'] === 'Membership') {
          $ownerMembershipField = \CRM_Utils_Array::findAll($schema['Membership']['fields'], ['name' => 'owner_membership_id'])[0];
          $newField = \CRM_Utils_Array::findAll($schema['Membership']['fields'], ['name' => 'contact_id'])[0];
          $newField['name'] = 'owner_membership_id.contact_id';
          $newField['label'] = ($ownerMembershipField['input_attrs']['label'] ?? $ownerMembershipField['label']) . ' ' . $newField['label'];
          array_splice(
            $entity['fields'],
            array_search('owner_membership_id', array_column($entity['fields'], 'name')) + 1,
            0,
            [$newField]
          );
        }
      }
    }
    return array_values($schema);
  }

  /**
   * Find all the ways each entity can be joined.
   *
   * @param array $allowedEntities
   * @return array
   */
  public static function getJoins(array $allowedEntities):array {
    $joins = [];
    foreach ($allowedEntities as $entity) {
      $isVirtualEntity = (bool) array_intersect(['CustomValue', 'SavedSearch', 'SqlView'], $entity['type']);

      // Normal DAO entities (excludes virtual entities)
      // FIXME: At this point DAO entities have enough metadata that using getReferenceColumns()
      // is no longer necessary and they could be handled the same as virtual entities.
      // So this entire block could, in theory, be removed in favor of the foreach loop below.
      // Just need a solid before/after comparison to ensure the output stays stable.
      if (!empty($entity['dao']) && !$isVirtualEntity) {
        /** @var \CRM_Core_DAO $daoClass */
        $daoClass = $entity['dao'];
        $references = $daoClass::getReferenceColumns();
        $fields = array_column($entity['fields'], NULL, 'name');
        $bridge = in_array('EntityBridge', $entity['type']) ? $entity['name'] : NULL;

        // Non-bridge joins directly between 2 entities
        if ($entity['searchable'] !== 'bridge') {
          foreach ($references as $reference) {
            $keyField = $fields[$reference->getReferenceKey()] ?? NULL;
            if (
              // Sanity check - keyField must exist
              !$keyField ||
              // Exclude any joins that are better represented by pseudoconstants
              is_a($reference, 'CRM_Core_Reference_OptionValue') ||
              // Sanity check - table should match
              $daoClass::getTableName() !== $reference->getReferenceTable()
            ) {
              continue;
            }
            // Dynamic references use a column like "entity_table" (for normal joins this value will be null)
            $dynamicCol = $reference->getTypeColumn();

            // For dynamic references getTargetEntities will return multiple targets; for normal joins this loop will only run once
            foreach ($reference->getTargetEntities() as $dynamicValue => $targetEntityName) {
              if (!isset($allowedEntities[$targetEntityName])) {
                // Skip if target entity doesn't exist
                continue;
              }
              $targetEntity = $allowedEntities[$targetEntityName];
              $isSelf = $targetEntityName === $entity['name'];
              // Add the straight 1-1 join (but only if it's not a reference to itself, those can be done with implicit joins)
              if (!$isSelf) {
                $alias = $entity['name'] . '_' . $targetEntityName . '_' . $keyField['name'];

                // For LineItem we have contribution_id and entity_id=contribution_id when entity_table=civicrm_contribution
                // They are the same and it is confusing to have two joins in the SearchKit UI.
                // Aliases: LineItem_Contribution_contribution_id and LineItem_Contribution_entity_id
                if ($alias === 'LineItem_Contribution_entity_id') {
                  // LineItem.entity_id === LineItem.contribution_id if LineItem.entity_table='civicrm_contribution'
                  // Don't show the duplicate join - see https://github.com/civicrm/civicrm-core/pull/35495
                  continue;
                }

                $joins[$entity['name']][] = [
                  'label' => $entity['title'] . ' ' . ($dynamicCol ? $targetEntity['title'] : $keyField['label']),
                  'description' => '',
                  'entity' => $targetEntityName,
                  'conditions' => self::getJoinConditions($keyField['name'], $alias . '.' . $reference->getTargetKey(), $dynamicValue, $dynamicCol),
                  'defaults' => self::getDirectJoinDefaults($alias, $targetEntity['fields']),
                  'alias' => $alias,
                  'multi' => FALSE,
                ];
              }
              // Flip the conditions & add the reverse (1-n) join
              $alias = $targetEntityName . '_' . $entity['name'] . '_' . $keyField['name'];
              $joins[$targetEntityName][] = [
                'label' => ($isSelf ? $keyField['label'] : $targetEntity['title']) . ' ' . $entity['title_plural'],
                'description' => $dynamicCol || $isSelf ? '' : $keyField['label'],
                'entity' => $entity['name'],
                'conditions' => self::getJoinConditions($reference->getTargetKey(), $alias . '.' . $keyField['name'], $dynamicValue, $dynamicCol ? $alias . '.' . $dynamicCol : NULL),
                'defaults' => self::getJoinDefaults($alias, $entity),
                'alias' => $alias,
                'multi' => TRUE,
              ];
            }
          }
        }
        // Bridge joins go through an intermediary table
        if ($bridge && !empty($entity['bridge'])) {
          foreach ($entity['bridge'] as $targetKey => $bridgeInfo) {
            $baseKey = $bridgeInfo['to'];
            $reference = self::getReference($targetKey, $references);
            $dynamicCol = $reference->getTypeColumn();
            $keyField = $fields[$reference->getReferenceKey()] ?? NULL;
            foreach ($reference->getTargetEntities() as $dynamicValue => $targetEntityName) {
              $targetEntity = $allowedEntities[$targetEntityName] ?? NULL;
              $fkEntity = $fields[$baseKey]['fk_entity'] ?? '';
              $baseEntity = $allowedEntities[$fkEntity] ?? NULL;
              if (!$targetEntity || !$baseEntity) {
                continue;
              }
              // Add joins for the two entities that connect through this bridge (n-n)
              $targetsTitle = $bridgeInfo['label'] ?? $targetEntity['title_plural'];
              $alias = $baseEntity['name'] . "_{$bridge}_" . $targetEntityName;
              $joins[$baseEntity['name']][] = [
                'label' => $baseEntity['title'] . ' ' . $targetsTitle,
                'description' => $bridgeInfo['description'] ?? E::ts('Multiple %1 per %2', [1 => $targetsTitle, 2 => $baseEntity['title']]),
                'entity' => $targetEntityName,
                'conditions' => array_merge(
                  [$bridge],
                  self::getJoinConditions('id', $alias . '.' . $baseKey)
                ),
                'defaults' => self::getJoinDefaults($alias, $targetEntity, $entity),
                'bridge' => $bridge,
                'alias' => $alias,
                'multi' => TRUE,
              ];
              // Back-fill the reverse join if declared
              if ($dynamicCol && $keyField && !empty($entity['bridge'][$baseKey])) {
                $alias = $targetEntityName . "_{$bridge}_" . $baseEntity['name'];
                $joins[$targetEntityName][] = [
                  'label' => $targetEntity['title'] . ' ' . ($entity['bridge'][$baseKey]['label'] ?? $baseEntity['title_plural']),
                  'description' => $entity['bridge'][$reference->getReferenceKey()]['description'] ?? E::ts('Multiple %1 per %2', [1 => $baseEntity['title_plural'], 2 => $targetEntity['title']]),
                  'entity' => $baseEntity['name'],
                  'conditions' => array_merge(
                    [$bridge],
                    self::getJoinConditions($reference->getTargetKey(), $alias . '.' . $keyField['name'], $dynamicValue, $alias . '.' . $dynamicCol)
                  ),
                  'defaults' => self::getJoinDefaults($alias, $baseEntity, $entity),
                  'bridge' => $bridge,
                  'alias' => $alias,
                  'multi' => TRUE,
                ];
              }
            }
          }
        }
      }

      // This handles joins for custom fields and virtual entities which don't have a DAO.
      foreach ($entity['fields'] as $field) {
        // FIXME: See comment above: this loop should be able to handle every entity.
        // Above block could be removed and the first part of this conditional
        // `($field['type'] === 'Custom' || $isVirtualEntity)` can be removed.
        if (($field['type'] === 'Custom' || $isVirtualEntity) && ($field['fk_entity'] || !empty($field['dfk_entities'])) && in_array($field['input_type'], ['EntityRef', 'File'], TRUE)) {
          $dynamicCol = $field['input_attrs']['control_field'] ?? NULL;
          $targets = $field['dfk_entities'] ?? ($field['fk_entity'] ? ['' => $field['fk_entity']] : []);
          foreach ($targets as $dynamicValue => $targetEntity) {
            if (!$targetEntity || !isset($allowedEntities[$targetEntity])) {
              continue;
            }
            $entityRefJoins = self::getEntityRefJoins($entity, $field, $targetEntity, $dynamicCol ? $dynamicValue : NULL, $dynamicCol);
            foreach ($entityRefJoins as $joinEntity => $joinInfo) {
              $joins[$joinEntity][] = $joinInfo;
            }
          }
        }
      }
    }
    // Facades (e.g. Individual) share the joins of their parent entity (e.g. Contact)
    foreach ($allowedEntities as $entity) {
      if (!empty($entity['facade_of']) && isset($joins[$entity['facade_of']])) {
        $joins += [$entity['name'] => []];
        $joins[$entity['name']] = array_merge($joins[$entity['name']], $joins[$entity['facade_of']]);
      }
    }

    \Civi::dispatcher()->dispatch('civi.searchkit.joins', \Civi\Core\Event\GenericHookEvent::create([
      'joins' => &$joins,
    ]));
    return $joins;
  }

  /**
   * Get joins for non-DAO entities, e.g. entityReference custom fields, and the entity_id field in
   * multi-record custom groups.
   *
   * Note: This duplicates some of the logic in the main loop of self::getJoins, but the idea is to eventually
   * consolidate the 2 functions, so we are bringing this one up to parity with the other.
   *
   * @return array[]
   */
  public static function getEntityRefJoins(array $entity, array $field, ?string $targetEntity = NULL, ?string $dynamicValue = NULL, ?string $dynamicCol = NULL): array {
    $targetEntity = $targetEntity ?? $field['fk_entity'];
    if (!$targetEntity) {
      return [];
    }
    $exploded = explode('.', $field['name']);
    $bareFieldName = array_reverse($exploded)[0];
    $targetKey = $field['fk_column'] ?? 'id';
    $alias = "{$entity['name']}_{$targetEntity}_$bareFieldName";
    $joins = [];
    // For LineItem we have contribution_id and entity_id=contribution_id when entity_table=civicrm_contribution
    // They are the same and it is confusing to have two joins in the SearchKit UI.
    // Aliases: LineItem_Contribution_contribution_id and LineItem_Contribution_entity_id
    if ($alias !== 'LineItem_Contribution_entity_id') {
      $targetFields = (array) civicrm_api4($targetEntity, 'getFields', [
        'checkPermissions' => FALSE,
        'select' => ['name', 'type', 'data_type', 'default_value'],
        'where' => [['name', '=', 'is_deleted']],
      ]);
      $joins[$entity['name']] = [
        'label' => $entity['title'] . ' ' . ($dynamicCol ? \Civi\Api4\Utils\CoreUtil::getInfoItem($targetEntity, 'title') : $field['label']),
        'description' => $dynamicCol ? '' : $field['description'],
        'entity' => $targetEntity,
        'conditions' => self::getJoinConditions($field['name'], $alias . '.' . $targetKey, $dynamicValue, $dynamicCol),
        'defaults' => self::getDirectJoinDefaults($alias, $targetFields),
        'alias' => $alias,
        'multi' => FALSE,
      ];
    }
    // Do reverse join if not the same entity
    if ($entity['name'] !== $targetEntity) {
      $alias = "{$targetEntity}_{$entity['name']}_$bareFieldName";
      $joins[$targetEntity] = [
        'label' => ($dynamicCol ? \Civi\Api4\Utils\CoreUtil::getInfoItem($targetEntity, 'title') . ' ' : '') . $entity['title_plural'],
        'description' => $dynamicCol ? '' : ($entity['description'] ?? ''),
        'entity' => $entity['name'],
        'conditions' => self::getJoinConditions($targetKey, "$alias.{$field['name']}", $dynamicValue, $dynamicCol ? $alias . '.' . $dynamicCol : NULL),
        'defaults' => self::getJoinDefaults($alias, $entity),
        'alias' => $alias,
        'multi' => TRUE,
      ];
    }
    return $joins;
  }

  /**
   * Find the reference for a given fieldName.
   *
   * @param string $fieldName
   * @param \CRM_Core_Reference_Basic[] $references
   * @return \CRM_Core_Reference_Basic
   */
  private static function getReference(string $fieldName, array $references) {
    foreach ($references as $reference) {
      if ($reference->getReferenceKey() === $fieldName) {
        return $reference;
      }
    }
  }

  /**
   * Fill in boilerplate join clause with supplied values.
   *
   * @return array[]
   */
  private static function getJoinConditions(string $nearCol, string $farCol, ?string $dynamicValue = NULL, ?string $dynamicCol = NULL):array {
    $conditions = [
      [
        $nearCol,
        '=',
        $farCol,
      ],
    ];
    if ($dynamicCol) {
      $conditions[] = [
        $dynamicCol,
        '=',
        "'$dynamicValue'",
      ];
    }
    return $conditions;
  }

  /**
   * Calculate default conditions for a join to multiple records (1-n or n-n).
   *
   * These leave out the same records as APIv4 does by default when getting the entity directly (e.g. deleted or test),
   * plus any `@ui_join_filters` of the entity: a comma-separated list of `field` or `field=value`.
   * Without a value, a boolean field defaults to TRUE and any other field to the first of its options.
   *
   * @param string $alias
   * @param array ...$entities
   *
   * @return array[]
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\NotImplementedException
   */
  private static function getJoinDefaults(string $alias, ...$entities): array {
    $conditions = [];
    foreach ($entities as $entity) {
      $fields = array_column($entity['fields'], NULL, 'name');
      foreach ($entity['ui_join_filters'] ?? [] as $filter) {
        [$fieldExpr, $value] = array_pad(explode('=', $filter, 2), 2, NULL);
        [$fieldName, $suffix] = array_pad(explode(':', $fieldExpr), 2, NULL);
        $field = $fields[$fieldName] ?? NULL;
        // Fields of a bridge and its target share an alias, so only the first of the same name is usable
        if (!$field || isset($conditions[$fieldName])) {
          continue;
        }
        if ($field['data_type'] === 'Boolean') {
          $value = ['TRUE' => TRUE, 'FALSE' => FALSE][strtoupper($value ?? 'TRUE')] ?? NULL;
          if ($value === NULL) {
            \Civi::log()->warning('Ignoring invalid value in @ui_join_filters: must be TRUE or FALSE', ['entity' => $entity['name'], 'filter' => $filter]);
            continue;
          }
        }
        elseif ($value !== NULL) {
          // Quote the value, otherwise the ON clause would treat it as a field name
          $value = json_encode($value);
        }
        elseif (!empty($field['options'])) {
          $options = civicrm_api4($entity['name'], 'getFields', [
            'select' => ['options'],
            'where' => [['name', '=', $fieldName]],
            'loadOptions' => ['name'],
          ])->first()['options'] ?? NULL;
          if (!empty($options[0])) {
            $suffix = 'name';
            $value = json_encode($options[0]['name']);
          }
        }
        $conditions[$fieldName] = [
          $alias . '.' . $fieldName . ($suffix ? ":$suffix" : ''),
          '=',
          $value ?? '',
        ];
      }
      foreach (self::getApiDefaultFilters($entity['fields']) as $fieldName => $value) {
        $conditions[$fieldName] ??= [$alias . '.' . $fieldName, '=', $value];
      }
    }
    return array_values($conditions);
  }

  /**
   * Calculate default conditions for a direct join to a single record (n-1).
   *
   * Only `is_deleted` applies. Other filters would hide details of the record being referenced,
   * e.g. the financial type of an old contribution if that type has since been disabled.
   *
   * @param string $alias
   * @param array[] $targetFields
   *
   * @return array[]
   */
  private static function getDirectJoinDefaults(string $alias, array $targetFields): array {
    $filters = self::getApiDefaultFilters($targetFields);
    return isset($filters['is_deleted']) ? [[$alias . '.is_deleted', '=', $filters['is_deleted']]] : [];
  }

  /**
   * Get the boolean filters, e.g. `is_deleted = FALSE`, which APIv4 `get` applies unless told otherwise.
   *
   * @see \Civi\Api4\Service\Spec\Provider\GetActionDefaultsProvider
   *
   * @param array[] $fields
   *
   * @return bool[]
   *   Default values keyed by field name.
   */
  private static function getApiDefaultFilters(array $fields): array {
    $filters = array_filter($fields, fn($field) => $field['type'] === 'Field' && $field['data_type'] === 'Boolean' && isset($field['default_value']));
    return array_column($filters, 'default_value', 'name');
  }

  /**
   * Get all sql functions that can be used in SearchKit.
   *
   * Includes the generic "Arithmetic" pseudo-function.
   *
   * @return array
   */
  private static function getSqlFunctions():array {
    $functions = CoreUtil::getSqlFunctions();
    // Add faux function "e" for SqlEquations
    $functions[] = [
      'name' => 'e',
      'title' => ts('Arithmetic'),
      'description' => ts('Add, subtract, multiply, divide'),
      'category' => SqlFunction::CATEGORY_MATH,
      'data_type' => 'Number',
      'options' => FALSE,
      'params' => [
        [
          'label' => ts('Value'),
          'min_expr' => 1,
          'max_expr' => 1,
          'must_be' => ['SqlField', 'SqlNumber'],
        ],
        [
          'label' => ts('Value'),
          'min_expr' => 1,
          'max_expr' => 99,
          'flag_before' => array_combine(SqlEquation::$arithmeticOperators, SqlEquation::$arithmeticOperators),
          'must_be' => ['SqlField', 'SqlNumber'],
        ],
      ],
    ];
    foreach ($functions as &$function) {
      // Normalize this property name to match fields data_type
      $function['data_type'] = $function['dataType'] ?? NULL;
      unset($function['dataType']);
      if ($function['data_type'] === 'Date') {
        $function['input_type'] = 'Date';
      }
      // Filter out empty param properties (simplifies the javascript which treats empty arrays/objects as != null)
      foreach ($function['params'] as $i => $param) {
        $function['params'][$i] = array_filter($param);
      }
    }
    usort($functions, function($a, $b) {
      return $a['title'] <=> $b['title'];
    });
    return $functions;
  }

  private static function getDateFormats(): array {
    return \Civi\Api4\Setting::getFields(FALSE)
      ->addWhere('name', 'LIKE', 'dateformat%')
      ->execute()
      ->indexBy('name')
      ->column('title');
  }

}
