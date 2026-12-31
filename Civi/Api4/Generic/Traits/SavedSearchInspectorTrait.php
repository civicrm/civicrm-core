<?php

namespace Civi\Api4\Generic\Traits;

use Civi\API\Exception\UnauthorizedException;
use Civi\API\Request;
use Civi\Api4\Action\SearchDisplay\AbstractRunAction;
use Civi\Api4\Query\Api4SelectQuery;
use Civi\Api4\Query\SqlEquation;
use Civi\Api4\Query\SqlExpression;
use Civi\Api4\Query\SqlField;
use Civi\Api4\Query\SqlFunction;
use Civi\Api4\SavedSearch;
use Civi\Api4\Utils\CoreUtil;

/**
 * Trait for requiring a savedSearch as a param plus util functions for inspecting it.
 *
 * @method $this setSavedSearch(array|string $savedSearch)
 * @method array|string getSavedSearch()
 * @package Civi\Api4\Action\SearchDisplay
 */
trait SavedSearchInspectorTrait {

  /**
   * Either the name of the savedSearch or an array containing the savedSearch definition (for preview mode)
   * @var string|array
   * @required
   */
  protected $savedSearch;

  /**
   * @var array{select: array, where: array, having: array, orderBy: array, limit: int, offset: int, checkPermissions: bool, debug: bool}
   */
  protected $_apiParams;

  /**
   * @var \Civi\Api4\Query\Api4SelectQuery
   */
  private $_selectQuery;

  /**
   * @var array
   */
  private $_selectClause;

  /**
   * @var array
   */
  private $_searchEntityFields;

  /**
   * @var array
   */
  private $_joinMap;

  /**
   * @var array|null
   */
  private $_actionableEntities;

  /**
   * @var array|null
   */
  private $_rowKeyFields;

  /**
   * @var bool|null
   */
  private $_hasAggregateSelect;

  private $_savedSearchParam;

  private $_displayParam;

  /**
   * If SavedSearch is supplied as a string, this will load it as an array
   * @param int|null $id
   * @throws UnauthorizedException
   * @throws \CRM_Core_Exception
   */
  protected function loadSavedSearch(?int $id = NULL) {
    // Stash original
    if (!$id && is_string($this->savedSearch)) {
      $this->_savedSearchParam = $this->savedSearch;
    }
    if ($id || is_string($this->savedSearch)) {
      $this->savedSearch = SavedSearch::get(FALSE)
        ->addWhere($id ? 'id' : 'name', '=', $id ?: $this->savedSearch)
        ->execute()->single();
    }
    if (is_array($this->savedSearch)) {
      // Ensure array keys are always defined even for unsaved "preview" mode
      $this->savedSearch += [
        'id' => NULL,
        'name' => NULL,
        'api_params' => [],
      ];
      $this->savedSearch['api_params'] += ['version' => 4, 'select' => [], 'where' => []];
    }
    // Reset internal cached metadata
    $this->_selectQuery = $this->_selectClause = $this->_searchEntityFields = $this->_joinMap = NULL;
    $this->_actionableEntities = $this->_rowKeyFields = $this->_hasAggregateSelect = NULL;
    $this->_apiParams = ($this->savedSearch['api_params'] ?? []) + ['select' => [], 'where' => []];
  }

  /**
   * Loads display if not already an array
   */
  protected function loadSearchDisplay(): void {
    // Display name given
    if (is_string($this->display)) {
      $this->_displayParam = $this->display;
      $this->display = \Civi\Api4\SearchDisplay::get(FALSE)
        ->setSelect(['*', 'type:name'])
        ->addWhere('name', '=', $this->display)
        ->addWhere('saved_search_id', '=', $this->savedSearch['id'])
        ->execute()->single();
    }
    // Null given - use default display
    elseif (is_null($this->display)) {
      $this->display = \Civi\Api4\SearchDisplay::getDefault(FALSE)
        ->addSelect('*', 'type:name')
        ->setSavedSearch($this->savedSearch)
        ->setContext([
          'filters' => $this->filters ?? NULL,
          'formName' => $this->formName ?? NULL,
          'fieldName' => $this->fieldName ?? NULL,
        ])
        // Set by AutocompleteAction
        ->setType($this->_displayType ?? 'table')
        ->execute()->first();
    }
    if (is_array($this->display)) {
      // Ensure array keys are always defined even for unsaved "preview" mode
      $this->display += [
        'id' => NULL,
        'name' => NULL,
      ];
    }
    $this->_rowKeyFields = NULL;
  }

  /**
   * Returns field definition for a given field or NULL if not found
   * @param $fieldName
   * @return array|null
   */
  protected function getField($fieldName) {
    [$fieldName] = explode(':', $fieldName);
    return $this->getQuery() ?
      $this->getQuery()->getField($fieldName, FALSE) :
      ($this->getEntityFields()[$fieldName] ?? NULL);
  }

  /**
   * @param string $joinAlias
   *   Alias of the join, with or without the trailing dot
   * @return array{entity: string, alias: string, table: string, bridge: string|NULL}|NULL
   */
  protected function getJoin(string $joinAlias) {
    return $this->getQuery() ? $this->getQuery()->getExplicitJoin(rtrim($joinAlias, '.')) : NULL;
  }

  /**
   * @return array{entity: string, alias: string, table: string, on: array, bridge: string|NULL}[]
   */
  protected function getJoins() {
    return $this->getQuery() ? $this->getQuery()->getExplicitJoins() : [];
  }

  /**
   * Returns a Query object for the search entity, or FALSE if it doesn't have a DAO
   *
   * @return \Civi\Api4\Query\Api4SelectQuery|null
   */
  private function getQuery():? Api4SelectQuery {
    if (!isset($this->_selectQuery) && !empty($this->savedSearch['api_entity'])) {
      if (!CoreUtil::isType($this->savedSearch['api_entity'], 'DAOEntity')) {
        $this->_selectQuery = FALSE;
        return NULL;
      }
      $api = Request::create($this->savedSearch['api_entity'], 'get', $this->savedSearch['api_params']);
      $this->_selectQuery = new Api4SelectQuery($api);
    }
    return $this->_selectQuery ?: NULL;
  }

  /**
   * Used as a fallback for non-DAO entities which don't use the Query object
   *
   * @return array
   */
  private function getEntityFields() {
    if (!isset($this->_searchEntityFields) && !empty($this->savedSearch['api_entity'])) {
      $this->_searchEntityFields = Request::create($this->savedSearch['api_entity'], 'get', $this->savedSearch['api_params'])
        ->entityFields();
    }
    return $this->_searchEntityFields;
  }

  /**
   * Returns the select clause enhanced with metadata
   *
   * @return array{fields: array, expr: SqlExpression, dataType: string}[]
   */
  public function getSelectClause() {
    if (!isset($this->_selectClause)) {
      $this->_selectClause = [];
      foreach ($this->_apiParams['select'] as $selectExpr) {
        $this->_selectClause += $this->parseSelectExpression($selectExpr);
      }
    }
    return $this->_selectClause;
  }

  /**
   * @param string $selectExpr
   * @return array
   */
  private function parseSelectExpression(string $selectExpr): array {
    $expr = SqlExpression::convert($selectExpr, TRUE);
    $item = [
      'fields' => [],
      'expr' => $expr,
      'dataType' => $expr->getDataType(),
    ];
    foreach ($expr->getFields() as $fieldAlias) {
      $fieldMeta = $this->getField($fieldAlias);
      if ($fieldMeta) {
        $item['fields'][$fieldAlias] = $fieldMeta;
      }
    }
    if (!isset($item['dataType']) && $item['fields']) {
      $item['dataType'] = \CRM_Utils_Array::first($item['fields'])['data_type'];
    }
    return [$expr->getAlias() => $item];
  }

  /**
   * @param string $key
   * @return array{fields: array, expr: SqlExpression, dataType: string}|NULL
   */
  protected function getSelectExpression($key) {
    $key = explode(' AS ', $key)[1] ?? $key;
    return $this->getSelectClause()[$key] ?? NULL;
  }

  /**
   * Determines if a column belongs to an aggregate grouping
   * @param string $fieldPath
   * @return bool
   */
  protected function canAggregate($fieldPath) {
    // Disregard suffix
    [$fieldPath] = explode(':', $fieldPath);
    $field = $this->getField($fieldPath);
    $apiParams = $this->savedSearch['api_params'] ?? [];

    // If the field doesn't exist, never
    if (!$field) {
      return FALSE;
    }
    // If the query has no groupBy, fields can only aggregate if the select clause contains an aggregate function
    if (empty($apiParams['groupBy'])) {
      if (!isset($this->_hasAggregateSelect)) {
        $this->_hasAggregateSelect = FALSE;
        foreach ($apiParams['select'] ?? [] as $selectExpr) {
          $expr = SqlExpression::convert($selectExpr, TRUE);
          if ($expr instanceof SqlFunction && $expr->getCategory() === SqlFunction::CATEGORY_AGGREGATE) {
            $this->_hasAggregateSelect = TRUE;
            break;
          }
        }
      }
      return $this->_hasAggregateSelect;
    }
    // If the column is used for a groupBy, no
    if (in_array($fieldPath, $apiParams['groupBy'])) {
      return FALSE;
    }
    // If this is an FK field and its target entity's id is in groupBy (e.g. `contact_id.id`), no
    if (!empty($field['fk_entity']) && in_array($fieldPath . '.' . CoreUtil::getIdFieldName($field['fk_entity']), $apiParams['groupBy'])) {
      return FALSE;
    }
    // If the entity this field belongs to is being grouped by its id, no
    $prefix = substr($fieldPath, 0, 0 - strlen($field['name']));
    if (in_array($prefix . CoreUtil::getIdFieldName($field['entity']), $apiParams['groupBy'])) {
      return FALSE;
    }

    // If this is an implicit join, walk up parent FK fields to see if any parent or parent's entity id is grouped
    while (str_ends_with($fieldPath, '.' . $field['name'])) {
      $baseFieldPath = substr($fieldPath, 0, -strlen('.' . $field['name']));
      $baseField = $this->getField($baseFieldPath);
      if (!$baseField) {
        break;
      }
      if (in_array($baseFieldPath, $apiParams['groupBy'])) {
        return FALSE;
      }
      $basePrefix = substr($baseFieldPath, 0, 0 - strlen($baseField['name']));
      if (in_array($basePrefix . CoreUtil::getIdFieldName($baseField['entity']), $apiParams['groupBy'])) {
        return FALSE;
      }
      $fieldPath = $baseFieldPath;
      $field = $baseField;
    }

    return TRUE;
  }

  /**
   * Returns all non-aggregated entities in the savedSearch that support row-level actions.
   *
   * @return array<string, array{alias: string, entity: string, label: string, idField: string, isJoin: bool}>
   */
  protected function getActionableEntities(): array {
    if (isset($this->_actionableEntities)) {
      return $this->_actionableEntities;
    }
    $entities = [];
    $mainEntity = $this->savedSearch['api_entity'] ?? NULL;
    if (!$mainEntity || !CoreUtil::entityExists($mainEntity)) {
      return $this->_actionableEntities = $entities;
    }
    // Hack to support relationships
    $resolvedMain = ($mainEntity === 'RelationshipCache') ? 'Relationship' : $mainEntity;
    $mainIdField = ($mainEntity === 'RelationshipCache') ? 'relationship_id' : CoreUtil::getIdFieldName($mainEntity);
    if (!$this->canAggregate($mainIdField)) {
      $entities[''] = [
        'alias' => '',
        'entity' => $resolvedMain,
        'label' => CoreUtil::getInfoItem($resolvedMain, 'title_plural'),
        'idField' => $mainIdField,
        'isJoin' => FALSE,
      ];
    }

    // Explicit joins (skip EXCLUDE joins)
    $excludeJoins = [];
    foreach ($this->savedSearch['api_params']['join'] ?? [] as $joinClause) {
      if (($joinClause[1] ?? 'LEFT') === 'EXCLUDE') {
        $alias = explode(' AS ', $joinClause[0])[1] ?? NULL;
        if ($alias) {
          $excludeJoins[] = $alias;
        }
      }
    }
    foreach ($this->getJoins() as $join) {
      $alias = $join['alias'];
      if (in_array($alias, $excludeJoins, TRUE)) {
        continue;
      }
      $joinEntity = ($join['entity'] === 'RelationshipCache') ? 'Relationship' : $join['entity'];
      $joinPk = ($join['entity'] === 'RelationshipCache') ? 'relationship_id' : CoreUtil::getIdFieldName($join['entity']);
      $idField = "$alias.$joinPk";
      if (!$this->canAggregate($idField)) {
        $entities[$alias] = [
          'alias' => $alias,
          'entity' => $joinEntity,
          'label' => $this->getJoinLabel($alias),
          'idField' => $idField,
          'isJoin' => TRUE,
        ];
      }
    }

    // Implicit joins / FK fields in select and groupBy
    $apiParams = $this->savedSearch['api_params'] ?? [];
    $groupBy = $apiParams['groupBy'] ?? [];
    $select = $apiParams['select'] ?? [];
    foreach (array_merge($select, $groupBy) as $exprStr) {
      if (!is_string($exprStr) || str_contains($exprStr, ' AS ') || str_contains($exprStr, '(')) {
        continue;
      }
      [$fieldPath, $suffix] = array_pad(explode(':', $exprStr, 2), 2, NULL);
      $field = $this->getField($fieldPath);
      if (!$field || !in_array($field['type'] ?? '', ['Field', 'Custom'], TRUE)) {
        continue;
      }
      $fkAlias = NULL;
      $fkField = NULL;
      if (!empty($field['fk_entity']) && !$suffix) {
        $fkAlias = $fieldPath;
        $fkField = $field;
      }
      elseif (!empty($field['implicit_join']) && empty($field['custom_field_id'])) {
        $basePath = substr($fieldPath, 0, -1 - strlen($field['name']));
        $baseField = $basePath ? $this->getField($basePath) : NULL;
        if ($baseField && !empty($baseField['fk_entity'])) {
          $fkAlias = $basePath;
          $fkField = $baseField;
        }
      }
      if (!$fkAlias || isset($entities[$fkAlias])) {
        continue;
      }
      $fkEntity = $fkField['fk_entity'];
      $resolvedFkEntity = ($fkEntity === 'RelationshipCache') ? 'Relationship' : $fkEntity;
      if (!CoreUtil::entityExists($resolvedFkEntity) || CoreUtil::getInfoItem($fkEntity, 'searchable') === 'none') {
        continue;
      }
      if ($this->canAggregate($fkAlias)) {
        continue;
      }
      $pk = ($fkEntity === 'RelationshipCache') ? 'relationship_id' : CoreUtil::getIdFieldName($fkEntity);
      $pkPath = "$fkAlias.$pk";
      if (in_array($pkPath, $groupBy, TRUE)) {
        $idField = $pkPath;
      }
      elseif (in_array($fkAlias, $groupBy, TRUE)) {
        $idField = $fkAlias;
      }
      elseif (in_array($pkPath, $select, TRUE)) {
        $idField = $pkPath;
      }
      else {
        $idField = $fkAlias;
      }
      $label = $fkField['input_attrs']['label'] ?? $fkField['label'];
      if (!empty($fkField['explicit_join'])) {
        $label = $this->getJoinLabel($fkField['explicit_join']) . ': ' . $label;
      }
      $entities[$fkAlias] = [
        'alias' => $fkAlias,
        'entity' => $resolvedFkEntity,
        'label' => $label,
        'idField' => $idField,
        'isJoin' => FALSE,
      ];
    }

    return $this->_actionableEntities = $entities;
  }

  /**
   * Returns the subset of actionable entities enabled in display.settings.actions_entities.
   *
   * Defaults to the primary entity (`''`) if actionable, or the first actionable entity otherwise.
   *
   * @return array<string, array{alias: string, entity: string, label: string, idField: string, isJoin: bool}>
   */
  protected function getEnabledActionEntities(): array {
    $actionable = $this->getActionableEntities();
    if (!$actionable) {
      return [];
    }
    $configured = isset($this->display) ? ($this->display['settings']['actions_entities'] ?? NULL) : NULL;
    if (is_array($configured)) {
      if ($configured === []) {
        return [];
      }
      $enabled = array_intersect_key($actionable, array_flip($configured));
      if ($enabled) {
        return $enabled;
      }
    }
    if (isset($actionable[''])) {
      return ['' => $actionable['']];
    }
    $firstKey = array_key_first($actionable);
    return [$firstKey => $actionable[$firstKey]];
  }

  /**
   * Returns ordered map of entity alias => idFieldPath for constructing row keys.
   *
   * @return array<string, string>
   */
  protected function getRowKeyFields(): array {
    if (isset($this->_rowKeyFields)) {
      return $this->_rowKeyFields;
    }
    $actionable = $this->getActionableEntities();
    if (!$actionable) {
      return $this->_rowKeyFields = [];
    }
    $keys = [];
    // Primary row key: '' if actionable, else first actionable entity (e.g. groupBy joined/FK PK)
    if (isset($actionable[''])) {
      $keys[''] = $actionable['']['idField'];
    }
    else {
      $firstKey = array_key_first($actionable);
      $keys[$firstKey] = $actionable[$firstKey]['idField'];
    }
    // Additional entities enabled in actions_entities (when actions are enabled)
    if (!empty($this->display['settings']['actions'])) {
      foreach ($this->getEnabledActionEntities() as $alias => $info) {
        $keys[$alias] = $info['idField'];
      }
    }
    // Additional actionable entities referenced by in-row task links
    foreach ($this->display['settings']['columns'] ?? [] as $column) {
      $links = !empty($column['links']) ? $column['links'] : (!empty($column['link']) ? [$column['link']] : []);
      foreach ($links as $link) {
        if (!empty($link['task']) && empty($link['path'])) {
          $alias = $link['join'] ?? '';
          if (isset($actionable[$alias])) {
            $keys[$alias] = $actionable[$alias]['idField'];
          }
        }
      }
    }
    return $this->_rowKeyFields = $keys;
  }

  /**
   * Compute the row key value from a result record.
   *
   * @param array $record
   * @return int|string|null
   */
  protected function getRowKey(array $record) {
    $fields = $this->getRowKeyFields();
    if (count($fields) === 1) {
      $field = reset($fields);
      return $record[$field] ?? NULL;
    }
    if (count($fields) > 1) {
      return implode(',', array_map(fn($field) => $record[$field] ?? '', $fields));
    }
    return NULL;
  }

  private function renameIfAggregate(string $fieldPath, bool $asSelect = FALSE): string {
    $renamed = $fieldPath;
    if ($this->canAggregate($fieldPath)) {
      $renamed = 'GROUP_CONCAT_' . str_replace(['.', ':'], '_', $fieldPath);
      if ($asSelect) {
        $renamed = "GROUP_CONCAT(UNIQUE $fieldPath) AS $renamed";
      }
    }
    return $renamed;
  }

  /**
   * @param string|array $fieldName
   *   If multiple field names are given they will be combined in an OR clause
   * @param mixed $value
   *   Filter value
   * @param array|null $formFields
   *   Afform filters
   */
  protected function applyFilter($fieldName, $value, ?array $formFields = NULL) {
    // Global setting determines if % wildcard should be added to both sides (default) or only the end of a search string
    $prefixWithWildcard = \Civi::settings()->get('includeWildCardInName');

    $fieldNames = (array) $fieldName;

    // Resolve bridge join FK fields to their queryable equivalents
    $fieldNames = array_map(function($name) {
      return $this->resolveBridgeJoinFilter($name) ?? $name;
    }, $fieldNames);

    // Based on the first field, decide which clause to add this condition to
    $fieldName = $fieldNames[0];
    $field = $this->getField($fieldName);
    // If field is not found it must be an aggregated column & belongs in the HAVING clause.
    if (!$field) {
      $this->_apiParams += ['having' => []];
      $clause =& $this->_apiParams['having'];
    }
    // If form filter specified a target join
    elseif (!empty($formFields[$fieldName]['defn']['join_clause'])) {
      foreach ($this->_apiParams['join'] ?? [] as $idx => $join) {
        if ((explode(' AS ', $join[0])[1] ?? '') === $formFields[$fieldName]['defn']['join_clause']) {
          $clause =& $this->_apiParams['join'][$idx];
        }
      }
    }
    // If field belongs to an EXCLUDE join, it should be added as a join condition
    else {
      $prefix = strpos($fieldName, '.') ? explode('.', $fieldName)[0] : NULL;
      foreach ($this->_apiParams['join'] ?? [] as $idx => $join) {
        if (($join[1] ?? 'LEFT') === 'EXCLUDE' && (explode(' AS ', $join[0])[1] ?? '') === $prefix) {
          $clause =& $this->_apiParams['join'][$idx];
        }
      }
    }
    // Default: add filter to WHERE clause
    if (!isset($clause)) {
      $clause =& $this->_apiParams['where'];
    }

    $filterClauses = [];

    foreach ($fieldNames as $fieldName) {
      // If the filter is an alias, it needs to be fetched from the select clause
      $selectExpr = $this->getSelectExpression($fieldName);
      // Else parse the expression directly
      $expr = $selectExpr['expr'] ?? SqlExpression::convert($fieldName);
      $dataType = $expr->getRenderedDataType($this->getQuery());
      $operators = CoreUtil::getOperators();
      if (is_a($expr, SqlField::class)) {
        $field = $this->getField($fieldName);
        $operators = array_values($field['operators'] ?? []) ?: CoreUtil::getOperators();
        $options = $field['options'] ?? NULL;
        // Fallback in case getQuery wasn't available
        $dataType ??= $field['data_type'] ?? NULL;
      }
      elseif (is_a($expr, SqlFunction::class)) {
        $options = $expr->getOptions();
      }
      // Array is either associative `OP => VAL` or sequential `IN (...)`
      if (is_array($value)) {
        $value = array_filter($value, [$this, 'hasValue']);
        // If array does not contain operators as keys, assume array of values
        if (array_diff_key($value, array_flip(CoreUtil::getOperators()))) {
          // Use IN for regular fields
          if ($dataType !== 'Array') {
            $op = in_array('IN', $operators, TRUE) ? 'IN' : $operators[0];
            $filterClauses[] = [$fieldName, $op, $value, FALSE];
          }
          // Use an OR group of CONTAINS for array fields
          else {
            $op = in_array('CONTAINS', $operators, TRUE) ? 'CONTAINS' : $operators[0];
            $orGroup = [];
            foreach ($value as $val) {
              $orGroup[] = [$fieldName, $op, $val, FALSE];
            }
            $filterClauses[] = ['OR', $orGroup];
          }
        }
        // Operator => Value array
        else {
          $andGroup = [];
          foreach ($value as $operator => $val) {
            $andGroup[] = [$fieldName, $operator, $val, FALSE];
          }
          if (count($andGroup) === 1) {
            $filterClauses[] = $andGroup[0];
          }
          elseif (count($andGroup) > 1) {
            $filterClauses[] = ['AND', $andGroup];
          }
        }
      }
      elseif ($dataType === 'Array' && in_array('CONTAINS', $operators, TRUE)) {
        $filterClauses[] = [$fieldName, 'CONTAINS', $value, FALSE];
      }
      elseif ((!empty($options) || in_array($dataType, ['Integer', 'Boolean', 'Date', 'Timestamp'])) && in_array('=', $operators, TRUE)) {
        $filterClauses[] = [$fieldName, '=', $value, FALSE];
      }
      elseif ($prefixWithWildcard && in_array('CONTAINS', $operators, TRUE)) {
        $filterClauses[] = [$fieldName, 'CONTAINS', $value, FALSE];
      }
      elseif (in_array('LIKE', $operators, TRUE)) {
        $filterClauses[] = [$fieldName, 'LIKE', $value . '%', FALSE];
      }
      elseif (in_array('IN', $operators, TRUE)) {
        $filterClauses[] = [$fieldName, 'IN', (array) $value, FALSE];
      }
      else {
        $op = in_array('=', $operators, TRUE) ? '=' : $operators[0];
        $filterClauses[] = [$fieldName, $op, $value, FALSE];
      }
    }
    // Single field
    if (count($filterClauses) === 1) {
      $clause[] = $filterClauses[0];
    }
    else {
      $clause[] = ['OR', $filterClauses];
    }
  }

  /**
   * Checks if a filter contains a non-empty value
   *
   * "Empty" search values are [], '', and NULL.
   * Also recursively checks arrays to ensure they contain at least one non-empty value.
   *
   * @param $value
   * @return bool
   */
  protected function hasValue($value) {
    return $value !== '' && $value !== NULL && (!is_array($value) || array_filter($value, [$this, 'hasValue']));
  }

  /**
   * Search a string for all square bracket tokens and return their contents (without the brackets or qualifiers)
   *
   * @param string $str
   * @return array
   */
  protected function getTokens(string $str): array {
    return array_column(\CRM_Utils_String::getSquareTokens($str), 'content');
  }

  /**
   * Only SearchKit admins can use unsecured "preview mode" and pass an array for savedSearch or display
   *
   * @throws UnauthorizedException
   */
  protected function checkPermissionToLoadSearch() {
    if (
      (is_array($this->savedSearch) || (isset($this->display) && is_array($this->display))) && $this->checkPermissions &&
      !\CRM_Core_Permission::check('manage own search_kit')
    ) {
      throw new UnauthorizedException('Access denied');
    }
  }

  /**
   * @param \Civi\Api4\Query\SqlExpression $expr
   * @return string
   */
  protected function getColumnLabel(SqlExpression $expr) {
    if ($expr instanceof SqlFunction) {
      $args = [];
      foreach ($expr->getArgs() as $arg) {
        foreach ($arg['expr'] ?? [] as $ex) {
          $args[] = $this->getColumnLabel($ex);
        }
      }
      return '(' . $expr->getTitle() . ')' . ($args ? ' ' . implode(',', array_filter($args)) : '');
    }
    if ($expr instanceof SqlEquation) {
      $args = [];
      foreach ($expr->getArgs() as $arg) {
        if (is_array($arg) && !empty($arg['expr'])) {
          $args[] = $this->getColumnLabel(SqlExpression::convert($arg['expr']));
        }
      }
      return '(' . implode(',', array_filter($args)) . ')';
    }
    elseif ($expr instanceof SqlField) {
      $field = $this->getField($expr->getExpr());
      if (!$field) {
        $pseudoFields = array_column(AbstractRunAction::getPseudoFields(), NULL, 'name');
        $field = $pseudoFields[$expr->getExpr()] ?? NULL;
      }
      $label = '';
      if (!empty($field['explicit_join'])) {
        $label = $this->getJoinLabel($field['explicit_join']) . ': ';
      }
      if (!empty($field['implicit_join']) && empty($field['custom_field_id'])) {
        $field = $this->getField(substr($expr->getAlias(), 0, -1 - strlen($field['name'])));
      }
      // The search may refer to a field which does not exist, e.g. a deleted custom field
      return $label . ($field['label'] ?? $expr->getExpr());
    }
    else {
      return NULL;
    }
  }

  /**
   * @param string $joinAlias
   * @return string
   */
  protected function getJoinLabel($joinAlias) {
    if (!isset($this->_joinMap)) {
      $this->_joinMap = [];
      $joinCount = [$this->savedSearch['api_entity'] => 1];
      foreach ($this->savedSearch['api_params']['join'] ?? [] as $join) {
        [$entityName, $alias] = explode(' AS ', $join[0]);
        $num = '';
        if (!empty($joinCount[$entityName])) {
          $num = ' ' . (++$joinCount[$entityName]);
        }
        else {
          $joinCount[$entityName] = 1;
        }
        $label = CoreUtil::getInfoItem($entityName, 'title');
        $this->_joinMap[$alias] = $this->savedSearch['form_values']['join'][$alias] ?? "$label$num";
      }
    }
    return $this->_joinMap[$joinAlias];
  }
  
  protected function getSavedSearchParam(): array|string {
    return $this->_savedSearchParam ?? $this->savedSearch;
  }

  protected function getDisplayParam(): array|string|null {
    return $this->_displayParam ?? $this->display;
  }

  /**
   * Resolve a bridge join FK field to its queryable equivalent.
   *
   * Bridge joins connect two entities through a bridge table. The bridge
   * entity's FK fields are not directly queryable through the join alias,
   * but they map to real fields on either the base or target entity.
   *
   * For example, with join "Contact AS Alias, INNER, RelationshipCache"
   * and ON condition ["id", "=", "Alias.far_contact_id"]:
   *   - Alias.far_contact_id → id (base entity field, from ON condition)
   *   - Alias.near_contact_id → Alias.id (target entity FK, from bridge metadata)
   *
   * @param string $fieldExpr e.g. 'Contact_RelationshipCache_Contact_01.near_contact_id'
   * @return string|null Resolved field expression, or NULL if not a bridge field
   */
  protected function resolveBridgeJoinFilter(string $fieldExpr): ?string {
    if (!str_contains($fieldExpr, '.')) {
      return NULL;
    }

    [$prefix, $fieldName] = explode('.', $fieldExpr, 2);
    // Strip pseudoconstant suffix
    [$bareFieldName] = explode(':', $fieldName);

    foreach ($this->savedSearch['api_params']['join'] ?? [] as $join) {
      // Parse "Entity AS alias" from join[0]
      $parts = explode(' AS ', $join[0]);
      if (count($parts) < 2) {
        continue;
      }
      $targetEntity = trim($parts[0]);
      $alias = trim($parts[1]);

      if ($alias !== $prefix) {
        continue;
      }

      // Only process bridge joins (join[2] contains the bridge entity name)
      $bridgeEntity = $join[2] ?? NULL;
      if (!$bridgeEntity) {
        return NULL;
      }

      // Search ON conditions for a direct mapping of this field
      // e.g. ["id", "=", "Alias.far_contact_id"] means far_contact_id → id
      for ($i = 3; $i < count($join); $i++) {
        $condition = $join[$i];
        if (!is_array($condition) || count($condition) < 3 || $condition[1] !== '=') {
          continue;
        }
        // alias.bridgeField = baseField
        if (($condition[0] === $fieldExpr || $condition[0] === "$alias.$bareFieldName")
          && is_string($condition[2]) && !str_contains($condition[2], '.')) {
          return $condition[2];
        }
        // baseField = alias.bridgeField
        if (($condition[2] === $fieldExpr || $condition[2] === "$alias.$bareFieldName")
          && is_string($condition[0]) && !str_contains($condition[0], '.')) {
          return $condition[0];
        }
      }

      // Field not found in ON conditions — check if it's an FK on the
      // bridge entity pointing to the target entity. If so, it maps
      // to the target entity's id field through the join alias.
      try {
        $bridgeFieldInfo = civicrm_api4($bridgeEntity, 'getFields', [
          'checkPermissions' => FALSE,
          'where' => [['name', '=', $bareFieldName]],
          'select' => ['fk_entity'],
        ])->first();

        if ($bridgeFieldInfo && ($bridgeFieldInfo['fk_entity'] ?? NULL) === $targetEntity) {
          return $alias . '.' . CoreUtil::getIdFieldName($targetEntity);
        }
      }
      catch (\Exception $e) {
        // If metadata lookup fails, don't attempt translation
        return NULL;
      }

      return NULL;
    }

    return NULL;
  }

}
