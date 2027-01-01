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

namespace Civi\Api4\Query;

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Service\Schema\Joinable\CustomGroupJoinable;
use Civi\Api4\Service\Schema\Joinable\ExtraJoinable;
use Civi\Api4\Service\Schema\Joinable\Joinable;
use Civi\Api4\Service\Schema\Joiner;
use Civi\Api4\Utils\FormattingUtil;
use Civi\Api4\Utils\CoreUtil;
use Civi\Api4\Utils\SelectUtil;
use Civi\Schema\EntityRepository;

/**
 * Constructs SELECT FROM queries for API4 GET actions.
 */
class Api4SelectQuery extends Api4Query {

  /**
   * Used to keep track of implicit join table aliases
   * @var array
   */
  protected $joinTree = [];

  /**
   * Used to create a unique table alias for each implicit join
   * @var int
   */
  protected $autoJoinSuffix = 0;

  /**
   * Many-to-one implicit joins which use custom sql instead of matching a foreign key.
   *
   * @var array<string, string>
   *   Path of the base entity (without trailing dot), keyed by table alias.
   */
  private $extraJoins = [];

  /**
   * @var array
   */
  protected $aclFields = [];

  /**
   * @var bool
   */
  public $forceSelectId = TRUE;

  /**
   * @var array{entity: string, alias: string, table: string, on: array, bridge: string|NULL}[]
   */
  private $explicitJoins = [];

  /**
   * @var array
   */
  private $entityAccess = [];

  /**
   * Explicit join currently being processed
   * @var array
   */
  private $openJoin;

  /**
   * @param \Civi\Api4\Generic\DAOGetAction $api
   */
  public function __construct($api) {
    parent::__construct($api);

    // Always select ID of main table unless grouping by something else
    $keys = (array) CoreUtil::getInfoItem($this->getEntity(), 'primary_key');
    $this->forceSelectId = !$this->isAggregateQuery() || array_intersect($this->getGroupBy(), $keys);

    // Build field lists
    foreach ($this->api->entityFields() as $field) {
      $field['sql_name'] = '`' . self::MAIN_TABLE_ALIAS . '`.`' . $field['column_name'] . '`';
      $this->addSpecField($field['name'], $field);
    }

    $tableExpr = CoreUtil::getTableExpr($this->getEntity());
    $this->query = \CRM_Utils_SQL_Select::from($tableExpr . ' ' . self::MAIN_TABLE_ALIAS);

    $this->fillEntityValues();

    $this->entityAccess[$this->getEntity()] = TRUE;

    // Add ACLs first to avoid redundant subclauses
    $this->query->where($this->getAclClause(self::MAIN_TABLE_ALIAS, $this->getEntity(), NULL, $this->getWhere()));

    // Add required conditions if specified by entity
    $requiredConditions = CoreUtil::getInfoItem($this->getEntity(), 'where') ?? [];
    foreach ($requiredConditions as $requiredField => $requiredValue) {
      $this->api->addWhere($requiredField, '=', $requiredValue);
    }

    // Add explicit joins. Other joins implied by dot notation may be added later
    $this->addExplicitJoins();
  }

  /**
   * Why walk when you can
   *
   * @return array
   */
  public function run(): array {
    $results = $this->getResults();
    FormattingUtil::formatOutputValues($results, $this->apiFieldSpec, 'get', $this->selectAliases, $this);
    return $results;
  }

  /**
   * @return int
   * @throws \CRM_Core_Exception
   */
  public function getCount() {
    $this->buildWhereClause();
    // If no having or groupBy, we only need to select count
    if (!$this->getHaving() && !$this->getGroupBy()) {
      $this->query->select('COUNT(*) AS `c`');
      $sql = $this->query->toSQL();
    }
    // Use a subquery to count groups from GROUP BY or results filtered by HAVING
    else {
      // With no HAVING, just select the last field grouped by
      if (!$this->getHaving()) {
        $select = array_slice($this->getGroupBy(), -1);
      }
      $this->buildSelectClause($select ?? NULL);
      $this->buildHavingClause();
      $this->buildGroupBy();
      $subquery = $this->query->toSQL();
      $sql = "SELECT count(*) AS `c` FROM ( $subquery ) AS `rows`";
    }
    $this->debug('sql', $sql);
    return (int) \CRM_Core_DAO::singleValueQuery($sql);
  }

  /**
   * @param array $select
   *   Array of select expressions; defaults to $this->getSelect
   * @throws \CRM_Core_Exception
   */
  protected function buildSelectClause($select = NULL) {
    // Use default if select not provided, exclude row_count which is handled elsewhere
    $select = array_diff($select ?? $this->getSelect(), ['row_count']);
    // An empty select is the same as *
    if (empty($select)) {
      $select = $this->selectMatchingFields('*');
    }
    else {
      if ($this->forceSelectId) {
        $keys = (array) CoreUtil::getInfoItem($this->getEntity(), 'primary_key');
        $select = array_merge($keys, $select);
      }

      // Expand the superstar 'custom.*' to select all fields in all custom groups
      $customStar = array_search('custom.*', array_values($select), TRUE);
      if ($customStar !== FALSE) {
        $customGroups = civicrm_api4($this->getEntity(), 'getFields', [
          'checkPermissions' => FALSE,
          'where' => [['custom_group', 'IS NOT NULL']],
        ], ['custom_group' => 'custom_group']);
        $customSelect = [];
        foreach ($customGroups as $groupName) {
          $customSelect[] = str_replace([' '], '_', $groupName) . '.*';
        }
        array_splice($select, $customStar, 1, $customSelect);
      }

      // Expand wildcards in joins (the api wrapper already expanded non-joined wildcards)
      $wildFields = array_filter($select, function($item) {
        return str_contains($item, '*') && str_contains($item, '.') && !str_contains($item, '(') && !str_contains($item, ' ');
      });

      foreach ($wildFields as $wildField) {
        $pos = array_search($wildField, array_values($select));
        // If the joined_entity.id isn't in the fieldspec already, autoJoinFK will attempt to add the entity.
        $fkField = substr($wildField, 0, strrpos($wildField, '.'));
        $fkEntity = $this->getField($fkField)['fk_entity'] ?? NULL;
        $id = $fkEntity ? CoreUtil::getIdFieldName($fkEntity) : 'id';
        $this->autoJoinFK($fkField . ".$id");
        $matches = $this->selectMatchingFields($wildField);
        array_splice($select, $pos, 1, $matches);
      }
      $select = array_unique($select);
    }
    foreach ($select as $item) {
      $this->addExprToSelectClause($item, TRUE);
    }
  }

  /**
   * Get all fields for SELECT clause matching a wildcard pattern
   *
   * @param $pattern
   * @return array
   */
  private function selectMatchingFields($pattern) {
    // Only core & custom fields can be selected
    $availableFields = array_filter($this->apiFieldSpec, function($field) {
      return is_array($field) && in_array($field['type'], ['Field', 'Custom'], TRUE);
    });
    return SelectUtil::getMatchingFields($pattern, array_keys($availableFields));
  }

  /**
   * Add ORDER BY to query
   */
  protected function buildOrderBy() {
    foreach ($this->getOrderBy() as $item => $dir) {
      if ($dir !== 'ASC' && $dir !== 'DESC') {
        throw new \CRM_Core_Exception("Invalid sort direction. Cannot order by $item $dir");
      }

      try {
        $expr = $this->getExpression($item);
        $column = $this->renderExpr($expr);

        // Use FIELD() function to sort on pseudoconstant values
        $suffix = strstr($item, ':');
        if ($suffix && $expr->getType() === 'SqlField') {
          $field = $this->getField($item);
          $options = FormattingUtil::getPseudoconstantList($field, $item);
          if ($options) {
            asort($options);
            $keys = \CRM_Core_DAO::escapeStrings(array_keys($options));

            // If the field is serialized, sort by the first option
            if (!empty($field['serialize'])) {
              $sep = \CRM_Core_DAO::VALUE_SEPARATOR;
              switch ($field['serialize']) {
                case \CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND:
                  $column = "SUBSTRING_INDEX(SUBSTRING($column, 2), '$sep', 1)";
                  break;

                case \CRM_Core_DAO::SERIALIZE_SEPARATOR_TRIMMED:
                  $column = "SUBSTRING_INDEX($column, '$sep', 1)";
                  break;

                case \CRM_Core_DAO::SERIALIZE_COMMA:
                  $column = "SUBSTRING_INDEX($column, ',', 1)";
                  break;

                default:
                  // Other serialization methods cannot be sorted
                  continue 2;
              }
            }
            $column = "FIELD($column, $keys)";
          }
        }
      }
      // If the expression could not be rendered, it might be a field alias
      catch (\CRM_Core_Exception $e) {
        // Silently ignore fields the user lacks permission to see
        if (is_a($e, 'Civi\API\Exception\UnauthorizedException')) {
          $this->debug('unauthorized_fields', $item);
          continue;
        }
        if (!empty($this->selectAliases[$item])) {
          $column = '`' . $item . '`';
        }
        else {
          throw new \CRM_Core_Exception("Invalid field '{$item}'");
        }
      }

      $this->query->orderBy("$column $dir");
    }
  }

  /**
   * This takes all the where clauses that use `=` to build an array of known values which every record must have.
   *
   * This gets passed to `FormattingUtil::getPseudoconstantList` to evaluate conditional pseudoconstants.
   *
   * @throws \CRM_Core_Exception
   */
  private function fillEntityValues() {
    foreach ($this->getWhere() as $clause) {
      [$fieldName, $operator, $value] = array_pad($clause, 3, NULL);
      if (
        // If the operator is `=`
        $operator === '=' &&
        // And is using a literal value
        empty($clause[3]) &&
        // And references a field not a function
        !strpos($fieldName, ')')
      ) {
        $field = $this->getField($fieldName);
        if ($field) {
          // Resolve pseudoconstant suffix
          FormattingUtil::formatInputValue($value, $fieldName, $field, $this->entityValues, $operator);
          // If the operator is still `=` (so not a weird date range transformation)
          if ($operator === '=') {
            // Strip pseudoconstant suffix
            [$fieldNameOnly] = explode(':', $fieldName);
            $this->entityValues[$fieldNameOnly] = $value;
          }
        }
      }
    }
  }

  /**
   * Get acl clause for an entity
   *
   * @param string $tableAlias
   * @param string $entityName
   * @param array|null $stack
   * @param array[] $conditions
   * @return array
   */
  public function getAclClause(string $tableAlias, string $entityName, ?array $stack = NULL, array $conditions = []): array {
    if (!$this->getCheckPermissions()) {
      return [];
    }
    // Glean entity values from the WHERE or ON clause conditions
    $entityValues = [];
    foreach ($conditions as $condition) {
      [$fieldExpr, $operator, $valueExpr, $isExpr] = array_pad((array) $condition, 4, NULL);
      if (in_array($operator, ['=', 'IN'], TRUE)) {
        // If flag is set then value must be parsed as an expression
        if ($isExpr && is_string($valueExpr)) {
          $expr = SqlExpression::convert($valueExpr);
          if ($expr->getType() === 'SqlString') {
            // Strip surrounding quotes
            $valueExpr = substr($expr->getExpr(), 1, -1);
          }
          else {
            $valueExpr = $expr->getType() === 'SqlNumber' ? $expr->getExpr() : NULL;
          }
        }
        if (isset($valueExpr)) {
          [$fieldPath] = explode(':', $fieldExpr);
          $fieldSpec = $this->getField($fieldPath);
          $entityValues[$fieldPath] = $valueExpr;
          if ($fieldSpec) {
            FormattingUtil::formatInputValue($entityValues[$fieldPath], $fieldExpr, $fieldSpec, $entityValues, $operator);
          }
        }
      }
    }
    $baoName = CoreUtil::getBAOFromApiName($entityName);
    $bao = new $baoName();
    $rawClauses = $bao->addSelectWhereClause($entityName, NULL, $entityValues);
    if ($stack === NULL) {
      // Track field clauses added to the main entity
      $this->aclFields = array_keys(array_filter($rawClauses));
      if (isset($rawClauses['id']) && isset($this->apiFieldSpec['contact_id'])) {
        $this->aclFields[] = 'contact_id';
      }
    }
    // Dedupe these clauses with ones that have already been applied to the entity being joined on
    else {
      $stackLast = array_pop($stack);
      $stackPrev = array_pop($stack);
      $lastField = $stackLast;
      if ($stackLast && $stackPrev) {
        if (str_starts_with($lastField, "$tableAlias.")) {
          $joinPrefix = $tableAlias;
          $lastField = substr($lastField, strlen($tableAlias) + 1);
        }
        else {
          $lastField = str_contains($lastField, '.') ? substr(strrchr($lastField, '.'), 1) : $lastField;
          $joinPrefix = str_contains($stackLast, '.') ? substr($stackLast, 0, strrpos($stackLast, '.')) : $tableAlias;
        }
        foreach ($rawClauses as $fieldName => $clause) {
          if (($fieldName === $lastField || ($fieldName === 'id' && $lastField === 'contact_id')) && (in_array($stackPrev, $this->aclFields, TRUE) || ($stackPrev === 'contact_id' && in_array('id', $this->aclFields, TRUE)))) {
            if ($fieldName === 'id' && $lastField === 'contact_id' && isset($rawClauses['id'][0]) && is_array($rawClauses['id'][0])) {
              unset($rawClauses['id'][0]);
            }
            else {
              unset($rawClauses[$fieldName]);
            }
            $this->aclFields[] = $stackLast;
          }
          $this->aclFields[] = $joinPrefix . '.' . $fieldName;
        }
      }
    }
    $clauses = $baoName::formatSelectWhereClauses($rawClauses, $tableAlias, $baoName::getSupportedFields());
    return array_filter($clauses);
  }

  /**
   * Fetch a field from the getFields list
   *
   * @param string $expr
   * @param bool $strict
   *   In strict mode, this will throw an exception if the field doesn't exist
   *
   * @return array|null
   * @throws \CRM_Core_Exception
   * @throws UnauthorizedException
   */
  public function getField(string $expr, bool $strict = FALSE):? array {
    // If the expression contains a pseudoconstant filter like activity_type_id:label,
    // strip it to look up the base field name, then add the field:filter key to apiFieldSpec
    $col = strpos($expr, ':');
    $fieldName = $col ? substr($expr, 0, $col) : $expr;
    // Perform join if field not yet available - this will add it to apiFieldSpec
    if (!isset($this->apiFieldSpec[$fieldName]) && strpos($fieldName, '.')) {
      $this->autoJoinFK($fieldName);
    }
    $field = $this->apiFieldSpec[$fieldName] ?? NULL;
    if (!$field) {
      $this->debug($field === FALSE ? 'unauthorized_fields' : 'undefined_fields', $fieldName);
    }
    if ($strict && $field === NULL) {
      throw new \CRM_Core_Exception("Invalid field '$fieldName'");
    }
    if ($strict && $field === FALSE) {
      throw new UnauthorizedException("Unauthorized field '$fieldName'");
    }
    if ($field) {
      $this->apiFieldSpec[$expr] = $field;
    }
    return $field ?: NULL;
  }

  public function getFieldSibling(array $field, string $siblingFieldName) {
    $prefix = ($field['implicit_join'] ?? $field['explicit_join'] ?? '');
    $prefix = $prefix ? $prefix . '.' : '';
    return $this->getField($prefix . $siblingFieldName);
  }

  /**
   * Check the "gatekeeper" permissions for performing "get" on a given entity.
   *
   * @param $entity
   * @return bool
   */
  public function checkEntityAccess($entity) {
    if (!$this->getCheckPermissions()) {
      return CoreUtil::entityExists($entity);
    }
    if (!isset($this->entityAccess[$entity])) {
      $this->entityAccess[$entity] = CoreUtil::entityExists($entity) &&
        \Civi::service('civi_api_kernel')->runAuthorize($entity, 'get', ['version' => 4]);
    }
    return $this->entityAccess[$entity];
  }

  /**
   * Join onto other entities as specified by the api call.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\NotImplementedException
   */
  private function addExplicitJoins() {
    foreach ($this->getJoin() as $join) {
      // First item in the array is the entity name
      $entity = array_shift($join);
      // Which might contain an alias. Split on the keyword "AS"
      [$entity, $alias] = array_pad(explode(' AS ', $entity), 2, NULL);
      // Ensure permissions
      if (!$this->checkEntityAccess($entity)) {
        continue;
      }
      // Ensure alias is a safe string, and supply default if not given
      $alias = $alias ?: strtolower($entity);
      if ($alias === self::MAIN_TABLE_ALIAS || !preg_match('/^[-\w]{1,256}$/', $alias)) {
        throw new \CRM_Core_Exception('Illegal join alias: "' . $alias . '"');
      }
      // First item in the array is a boolean indicating if the join is required (aka INNER or LEFT).
      // The rest are join conditions.
      $side = array_shift($join);
      // If omitted, supply default (LEFT); and legacy support for boolean values
      if (!is_string($side)) {
        $side = $side ? 'INNER' : 'LEFT';
      }
      if (!in_array($side, ['INNER', 'LEFT', 'EXCLUDE'])) {
        throw new \CRM_Core_Exception("Illegal value for join side: '$side'.");
      }
      if ($side === 'EXCLUDE') {
        $side = 'LEFT';
        $this->api->addWhere("$alias.id", 'IS NULL');
      }
      // Add required conditions if specified by entity
      $requiredConditions = CoreUtil::getInfoItem($entity, 'where') ?? [];
      foreach ($requiredConditions as $requiredField => $requiredValue) {
        $join[] = [$alias . '.' . $requiredField, '=', "'$requiredValue'"];
      }
      // Add all fields from joined entity to spec
      $joinEntityGet = \Civi\API\Request::create($entity, 'get', ['version' => 4, 'checkPermissions' => $this->getCheckPermissions()]);
      $joinEntityFields = $joinEntityGet->entityFields();
      foreach ($joinEntityFields as $field) {
        $field['sql_name'] = '`' . $alias . '`.`' . $field['column_name'] . '`';
        $field['explicit_join'] = $alias;
        $this->addSpecField($alias . '.' . $field['name'], $field);
      }
      $tableName = CoreUtil::getTableName($entity);
      $tableExpr = CoreUtil::getTableExpr($entity);
      $this->startNewJoin($tableExpr, $alias);
      // Save join info to be retrieved by $this->getExplicitJoin()
      $joinOn = array_filter(array_filter($join, 'is_array'));
      $this->explicitJoins[$alias] = [
        'entity' => $entity,
        'alias' => $alias,
        'table' => $tableName,
        'bridge' => NULL,
        'on' => $joinOn,
      ];
      // If the first condition is a string, it's the name of a bridge entity
      if (!empty($join[0]) && is_string($join[0]) && \CRM_Utils_Rule::alphanumeric($join[0])) {
        $conditions = $this->addBridgeJoin($join, $entity, $alias);
      }
      else {
        $conditions = $this->getJoinConditions($join, $entity, $alias, $joinEntityFields);
        foreach ($joinOn as $clause) {
          $conditions[] = $this->treeWalkClauses($clause, 'ON');
        }
      }
      $this->finishJoin($side, $conditions);
    }
  }

  /**
   * Supply conditions for an explicit join.
   *
   * @param array $joinTree
   * @param string $joinEntity
   * @param string $alias
   * @param array $joinEntityFields
   * @return array
   */
  private function getJoinConditions($joinTree, $joinEntity, $alias, $joinEntityFields) {
    $conditions = [];
    // Used to dedupe acl clauses
    $aclStack = [];
    // See if the ON clause already contains an FK reference to joinEntity
    $explicitFK = array_filter($joinTree, function($clause) use ($alias, $joinEntity, $joinEntityFields, &$aclStack) {
      [$sideA, $op, $sideB, $isExpr] = array_pad((array) $clause, 4, TRUE);
      if ($op !== '=' || !$isExpr || !is_string($sideB) || !strlen($sideB)) {
        return FALSE;
      }
      foreach ([2 => $sideA, 0 => $sideB] as $otherSide => $expr) {
        if (!str_starts_with($expr, "$alias.")) {
          continue;
        }
        $joinFieldName = str_replace("$alias.", '', $expr);
        if (!preg_match('/^[_a-z0-9.]+$/i', $clause[$otherSide])) {
          continue;
        }
        $otherSideField = $this->getField($clause[$otherSide]);
        $otherSideEntity = $otherSideField['entity'] ?? $this->getEntity();
        // Resolve to table names to accurately compare facade entities like "Individual"
        $otherSideTable = CoreUtil::getTableName($otherSideEntity);
        $joinTable = CoreUtil::getTableName($joinEntity);

        $isFK = FALSE;
        // 1. Other side has FK pointing to joinEntity (e.g. Contact.primary_email_id -> Email.id)
        if (!empty($otherSideField['fk_entity']) && CoreUtil::getTableName($otherSideField['fk_entity']) === $joinTable) {
          $isFK = $joinFieldName === ($otherSideField['fk_column'] ?? 'id');
        }
        // 2. Joined field has FK pointing to other side entity (e.g. Email.contact_id -> Contact.id)
        elseif (!empty($joinEntityFields[$joinFieldName]['fk_entity']) && CoreUtil::getTableName($joinEntityFields[$joinFieldName]['fk_entity']) === $otherSideTable) {
          $isFK = ($otherSideField['name'] ?? $clause[$otherSide]) === ($joinEntityFields[$joinFieldName]['fk_column'] ?? 'id');
        }
        // 3. Dynamic FK on joined entity (e.g. ActivityContact.contact_id with dfk_entities)
        elseif (!empty($joinEntityFields[$joinFieldName]['dfk_entities']) && (in_array($otherSideEntity, $joinEntityFields[$joinFieldName]['dfk_entities'], TRUE) || in_array(CoreUtil::getApiNameFromTableName($otherSideTable), $joinEntityFields[$joinFieldName]['dfk_entities'], TRUE))) {
          $isFK = TRUE;
        }
        // 4. Link to a unique field of joinEntity from a field that is not a known FK (e.g. SepaMandate.entity_id -> Contribution.id)
        // Counts as explicit so no FK condition is guessed; without $aclStack the joined entity keeps all its ACL clauses.
        // A literal value is a filter, not a link, so it does not count.
        elseif ($otherSideField && $this->isUniqueField($joinTable, $joinFieldName)) {
          return TRUE;
        }
        // 5. Both sides reference the same entity (e.g. Email.contact_id = GroupContact.contact_id)
        // Counts as explicit like case 4, so the joined entity keeps all its ACL clauses.
        elseif (!empty($otherSideField['fk_entity']) && !empty($joinEntityFields[$joinFieldName]['fk_entity'])
          && CoreUtil::getTableName($otherSideField['fk_entity']) === CoreUtil::getTableName($joinEntityFields[$joinFieldName]['fk_entity'])
          && ($otherSideField['fk_column'] ?? 'id') === ($joinEntityFields[$joinFieldName]['fk_column'] ?? 'id')
        ) {
          return TRUE;
        }

        if ($isFK) {
          $aclStack = [$clause[$otherSide], $expr];
          return TRUE;
        }
      }
      return FALSE;
    });
    // If we're not explicitly referencing the ID (or some other FK field) of the joinEntity, search for a default
    // FIXME: This guesswork ought to emit a deprecation notice. SearchKit doesn't use it.
    if (!$explicitFK) {
      foreach ($this->apiFieldSpec as $name => $field) {
        if (!is_array($field) || $field['type'] !== 'Field') {
          continue;
        }
        $fkColumn = $field['fk_column'] ?? 'id';
        if ($field['entity'] !== $joinEntity && $field['fk_entity'] === $joinEntity) {
          $conditions[] = $this->treeWalkClauses([$name, '=', "$alias.$fkColumn"], 'ON');
        }
        elseif (str_starts_with($name, "$alias.") && substr_count($name, '.') === 1 && $field['fk_entity'] === $this->getEntity()) {
          $conditions[] = $this->treeWalkClauses([$name, '=', $fkColumn], 'ON');
          $aclStack = ['id', $name];
        }
      }
      // Hmm, if we came up with > 1 condition, then it's ambiguous how it should be joined so we won't return anything but the generic ACLs
      if (count($conditions) > 1) {
        $aclStack = [];
        $conditions = [];
      }
    }
    // Gather join conditions to help optimize aclClause
    $joinOn = [];
    foreach ($joinTree as $clause) {
      if (is_array($clause) && isset($clause[2])) {
        // Set 4th param ($isExpr) default to TRUE because this is an ON clause
        $joinOn[] = array_pad($clause, 4, TRUE);
      }
    }
    $acls = array_values($this->getAclClause($alias, $joinEntity, $aclStack, $joinOn));
    return array_merge($acls, $conditions);
  }

  /**
   * Whether one value of the field identifies at most one record: a single-column primary key or unique index.
   *
   * @param string|null $tableName
   * @param string $fieldName
   * @return bool
   */
  private function isUniqueField(?string $tableName, string $fieldName): bool {
    if ($fieldName === 'id') {
      return TRUE;
    }
    if (!$tableName || !EntityRepository::tableExists($tableName)) {
      return FALSE;
    }
    $entity = \Civi::table($tableName);
    if ($entity->getMeta('primary_keys') === [$fieldName]) {
      return TRUE;
    }
    foreach ((array) $entity->getMeta('indices') as $index) {
      if (!empty($index['unique']) && array_keys($index['fields'] ?? []) === [$fieldName]) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Join via a Bridge table using a join within a join
   *
   * This creates a double-join in sql that appears to the API user like a single join.
   *
   * @param array $joinTree
   * @param string $joinEntity
   * @param string $alias
   * @throws \CRM_Core_Exception
   */
  protected function addBridgeJoin($joinTree, $joinEntity, $alias) {
    $bridgeEntity = array_shift($joinTree);
    $this->explicitJoins[$alias]['bridge'] = $bridgeEntity;

    $bridgeAlias = $alias . '_via_' . strtolower($bridgeEntity);

    $joinTableExpr = CoreUtil::getTableExpr($joinEntity);
    $bridgeTableExpr = CoreUtil::getTableExpr($bridgeEntity);
    [$baseRef, $joinRef] = $this->getBridgeRefs($bridgeEntity, $joinEntity);

    $this->registerBridgeJoinFields($bridgeEntity, $joinRef, $baseRef, $alias, $bridgeAlias);

    // Used to dedupe acl clauses
    $aclStack = [];

    $linkConditions = $this->getBridgeLinkConditions($bridgeAlias, $alias, $joinEntity, $joinRef);

    $bridgeConditions = $this->getBridgeJoinConditions($joinTree, $baseRef, $alias, $bridgeAlias, $bridgeEntity, $aclStack);

    $acls = array_values($this->getAclClause($alias, $joinEntity, $aclStack));

    // Info needed to attach custom fields to the bridge entity instead of the base entity
    // because the custom fields are joined first and the base entity might not be added yet.
    // @see Joinable::getConditionsForJoin
    $this->openJoin['bridgeAlias'] = $bridgeAlias;
    $this->openJoin['bridgeKey'] = $joinRef->getReferenceKey();
    $this->openJoin['bridgeCondition'] = array_intersect_key($linkConditions, [1 => 1]);

    // Info needed for joining custom fields extending the bridge entity
    $this->explicitJoins[$alias]['bridge_table_alias'] = $bridgeAlias;

    $outerConditions = [];
    foreach (array_filter($joinTree) as $clause) {
      $outerConditions[] = $this->treeWalkClauses($clause, 'ON');
    }

    // Invert the join so all nested joins will link to the bridge entity
    $this->openJoin['table'] = $bridgeTableExpr;
    $this->openJoin['alias'] = $bridgeAlias;

    // Add main table as inner join
    $innerConditions = array_merge($linkConditions, $acls);
    $this->addJoin('INNER', $joinTableExpr, $alias, $bridgeAlias, $innerConditions);
    return array_merge($outerConditions, $bridgeConditions);
  }

  /**
   * Get the table name and 2 reference columns from a bridge entity
   *
   * @param string $bridgeEntity
   * @param string $joinEntity
   * @return array
   * @throws \CRM_Core_Exception
   */
  private function getBridgeRefs(string $bridgeEntity, string $joinEntity): array {
    $bridges = CoreUtil::getInfoItem($bridgeEntity, 'bridge') ?? [];
    /** @var \CRM_Core_DAO $bridgeDAO */
    $bridgeDAO = CoreUtil::getInfoItem($bridgeEntity, 'dao');
    $bridgeEntityFields = \Civi\API\Request::create($bridgeEntity, 'get', ['version' => 4, 'checkPermissions' => $this->getCheckPermissions()])->entityFields();

    // Get the 2 bridge reference columns as CRM_Core_Reference_* objects
    $referenceColumns = $bridgeDAO::getReferenceColumns();
    foreach ($referenceColumns as $joinRef) {
      $refKey = $joinRef->getReferenceKey();
      if (array_key_exists($refKey, $bridges) && in_array($joinEntity, $joinRef->getTargetEntities())) {
        if (!empty($bridgeEntityFields[$refKey]['fk_entity']) && $joinEntity !== $bridgeEntityFields[$refKey]['fk_entity']) {
          continue;
        }
        foreach ($bridgeDAO::getReferenceColumns() as $baseRef) {
          if ($baseRef->getReferenceKey() === $bridges[$refKey]['to']) {
            return [$baseRef, $joinRef];
          }
        }
      }
    }
    throw new \CRM_Core_Exception("Unable to join $bridgeEntity to $joinEntity");
  }

  /**
   * Get the clause to link bridge entity with join entity
   *
   * @param string $bridgeAlias
   * @param string $joinAlias
   * @param string $joinEntity
   * @param \CRM_Core_Reference_Basic $joinRef
   * @return array
   */
  private function getBridgeLinkConditions(string $bridgeAlias, string $joinAlias, string $joinEntity, \CRM_Core_Reference_Basic $joinRef): array {
    $linkConditions = [
      "`$bridgeAlias`.`{$joinRef->getReferenceKey()}` = `$joinAlias`.`{$joinRef->getTargetKey()}`",
    ];
    // For dynamic references, also add the type column (e.g. `entity_table`)
    if ($joinRef->getTypeColumn()) {
      $dfkOption = array_search($joinEntity, $joinRef->getTargetEntities());
      $linkConditions[] = "`$bridgeAlias`.`{$joinRef->getTypeColumn()}` = '$dfkOption'";
    }
    return $linkConditions;
  }

  /**
   * Register fields (other than bridge FK fields) from the bridge entity as if they belong to the join entity
   *
   * @param $bridgeEntity
   * @param $joinRef
   * @param $baseRef
   * @param string $alias
   * @param string $bridgeAlias
   */
  private function registerBridgeJoinFields($bridgeEntity, $joinRef, $baseRef, string $alias, string $bridgeAlias): void {
    $bridgeFkFields = [$joinRef->getReferenceKey(), $joinRef->getTypeColumn(), $baseRef->getReferenceKey(), $baseRef->getTypeColumn()];
    $bridgeEntityClass = CoreUtil::getApiClass($bridgeEntity);
    $bridgeIdColumn = CoreUtil::getIdFieldName($bridgeEntity);
    foreach ($bridgeEntityClass::get($this->getCheckPermissions())->entityFields() as $name => $field) {
      if ($name === $bridgeIdColumn || in_array($name, $bridgeFkFields, TRUE)) {
        continue;
      }
      // Fields get a sql alias pointing to the bridge entity,
      $field['sql_name'] = '`' . $bridgeAlias . '`.`' . $field['column_name'] . '`';
      $field['explicit_join'] = $alias;
      $this->addSpecField($alias . '.' . $name, $field);
    }
  }

  /**
   * Extract bridge join conditions from the joinTree if any, else supply default conditions for join to base entity
   *
   * @param array $joinTree
   * @param \CRM_Core_Reference_Basic $baseRef
   * @param string $alias
   * @param string $bridgeAlias
   * @param string $bridgeEntity
   * @param array $aclStack
   * @return string[]
   * @throws \CRM_Core_Exception
   */
  private function getBridgeJoinConditions(array &$joinTree, \CRM_Core_Reference_Basic $baseRef, string $alias, string $bridgeAlias, string $bridgeEntity, array &$aclStack): array {
    $bridgeConditions = [];
    // Find explicit bridge join conditions and move them out of the joinTree
    $joinTree = array_filter($joinTree, function ($clause) use ($baseRef, $alias, $bridgeAlias, &$bridgeConditions, &$aclStack) {
      [$sideA, $op, $sideB] = array_pad((array) $clause, 3, NULL);
      // Skip AND/OR/NOT branches
      if (!$sideB) {
        return TRUE;
      }
      // If this condition makes an explicit link between the bridge and another entity
      if ($op === '=' && $sideB && ($sideA === "$alias.{$baseRef->getReferenceKey()}" || $sideB === "$alias.{$baseRef->getReferenceKey()}")) {
        $expr = $sideA === "$alias.{$baseRef->getReferenceKey()}" ? $sideB : $sideA;
        $bridgeConditions[] = "`$bridgeAlias`.`{$baseRef->getReferenceKey()}` = " . $this->getExpression($expr)->render($this);
        $aclStack = [$expr, $bridgeAlias . '.' . $baseRef->getReferenceKey()];
        return FALSE;
      }
      // Explicit link with dynamic "entity_table" column
      elseif ($op === '=' && $baseRef->getTypeColumn() && ($sideA === "$alias.{$baseRef->getTypeColumn()}" || $sideB === "$alias.{$baseRef->getTypeColumn()}")) {
        $expr = $sideA === "$alias.{$baseRef->getTypeColumn()}" ? $sideB : $sideA;
        $bridgeConditions[] = "`$bridgeAlias`.`{$baseRef->getTypeColumn()}` = " . $this->getExpression($expr)->render($this);
        return FALSE;
      }
      return TRUE;
    });
    // If no bridge conditions were specified, link it to the base entity
    if (!$bridgeConditions) {
      if (!in_array($this->getEntity(), $baseRef->getTargetEntities())) {
        throw new \CRM_Core_Exception("Unable to join $bridgeEntity to " . $this->getEntity());
      }
      $bridgeConditions[] = "`$bridgeAlias`.`{$baseRef->getReferenceKey()}` = a.`{$baseRef->getTargetKey()}`";
      $aclStack = [$baseRef->getTargetKey(), $bridgeAlias . '.' . $baseRef->getReferenceKey()];
      if ($baseRef->getTypeColumn()) {
        $dfkOption = array_search($this->getEntity(), $baseRef->getTargetEntities());
        $bridgeConditions[] = "`$bridgeAlias`.`{$baseRef->getTypeColumn()}` = '$dfkOption'";
      }
    }
    return $bridgeConditions;
  }

  /**
   * Joins a path and adds all fields in the joined entity to apiFieldSpec
   *
   * @param $key
   */
  protected function autoJoinFK($key) {
    if (isset($this->apiFieldSpec[$key])) {
      return;
    }
    $joiner = new Joiner(CoreUtil::getSchemaMap());

    $pathArray = explode('.', $key);
    // The last item in the path is the field name. We don't care about that; we'll add all fields from the joined entity.
    array_pop($pathArray);

    $baseTableAlias = $this::MAIN_TABLE_ALIAS;

    // If the first item is the name of an explicit join, use it as the base & shift it off the path
    $explicitJoin = $this->getExplicitJoin($pathArray[0]);
    if ($explicitJoin) {
      $baseTableAlias = array_shift($pathArray);
    }
    $explicitJoinPrefix = $explicitJoin ? $explicitJoin['alias'] . '.' : '';

    // Ensure joinTree array contains base table
    $this->joinTree[$baseTableAlias]['#table_alias'] = $baseTableAlias;
    $this->joinTree[$baseTableAlias]['#path'] = $explicitJoinPrefix;
    // During iteration this variable will refer to the current position in the tree
    $joinTreeNode =& $this->joinTree[$baseTableAlias];

    $useBridgeTable = FALSE;
    $baseTable = $explicitJoin['table'] ?? $this->getFrom();
    // The base table may not resolve to a string - e.g. getFrom() returns
    // NULL when the entity's table mapping is not available yet.
    // Joiner::getPath() is typed `string $baseTable`, so passing NULL would
    // throw an uncaught \TypeError rather than the \CRM_Core_Exception handled
    // below. Since the select clause silently ignores unknown fields (see the
    // fallback in the catch block), this function should not throw - bail out
    // gracefully instead of fataling.
    if (!is_string($baseTable)) {
      return;
    }
    try {
      $joinPath = $joiner->getPath($baseTable, $pathArray);
    }
    catch (\CRM_Core_Exception $e) {
      if (!empty($explicitJoin['bridge'])) {
        // Try looking up custom field in bridge entity instead
        try {
          $useBridgeTable = TRUE;
          $joinPath = $joiner->getPath(CoreUtil::getTableName($explicitJoin['bridge']), $pathArray);
        }
        catch (\CRM_Core_Exception $e) {
          return;
        }
      }
      else {
        // Because the select clause silently ignores unknown fields, this function shouldn't throw exceptions
        return;
      }
    }

    foreach ($joinPath as $joinName => $link) {
      if (!isset($joinTreeNode[$joinName])) {
        $target = $link->getTargetTable();
        $tableAlias = $link->getAlias() . '_' . ++$this->autoJoinSuffix;
        $isCustom = $link instanceof CustomGroupJoinable;

        $joinTreeNode[$joinName] = [
          '#table_alias' => $tableAlias,
          '#path' => $joinTreeNode['#path'] . $joinName . '.',
        ];
        $joinEntity = CoreUtil::getApiNameFromTableName($target);

        if ($joinEntity && !$this->checkEntityAccess($joinEntity)) {
          return;
        }
        if ($this->getCheckPermissions() && $isCustom) {
          // Check access to custom group
          $allowedGroup = \CRM_Core_BAO_CustomGroup::getGroup(['table_name' => $link->getTargetTable()], \CRM_Core_Permission::VIEW);
          if (!$allowedGroup) {
            return;
          }
        }
        if ($link->isDeprecatedBy()) {
          $deprecatedAlias = $link->getAlias();
          \CRM_Core_Error::deprecatedWarning("Deprecated join alias '$deprecatedAlias' used in APIv4 {$this->getEntity()} join to $joinEntity. Should be changed to '{$link->isDeprecatedBy()}'.");
        }
        $virtualField = $link->getSerialize();
        $baseTableAlias = $joinTreeNode['#table_alias'];
        if ($useBridgeTable) {
          // When joining custom fields that directly extend the bridge entity
          $baseTableAlias = $explicitJoin['bridge_table_alias'];
        }

        // Cache field info for retrieval by $this->getField()
        foreach ($link->getEntityFields() as $fieldArray) {
          // Set sql name of field, using column name for real joins
          if (!$virtualField) {
            $fieldArray['sql_name'] = '`' . $tableAlias . '`.`' . $fieldArray['column_name'] . '`';
          }
          // For virtual joins on serialized fields, the callback function will need the sql name of the serialized field
          // @see self::renderSerializedJoin()
          else {
            $fieldArray['sql_name'] = '`' . $baseTableAlias . '`.`' . $link->getBaseColumn() . '`';
          }
          $fieldArray['implicit_join'] = rtrim($joinTreeNode[$joinName]['#path'], '.');
          $fieldArray['explicit_join'] = $explicitJoin ? $explicitJoin['alias'] : NULL;
          // Custom fields will already have the group name prefixed
          $fieldName = $isCustom ? explode('.', $fieldArray['name'])[1] : $fieldArray['name'];
          $this->addSpecField($joinTreeNode[$joinName]['#path'] . $fieldName, $fieldArray);
        }

        // Serialized joins are rendered by this::renderSerializedJoin. Don't add their tables.
        if (!$virtualField) {
          $conditions = $link->getConditionsForJoin($baseTableAlias, $tableAlias, $this->openJoin);
          if ($joinEntity) {
            // ExtraJoinable uses custom join conditions rather than direct column equality,
            // so its base column cannot be used to dedupe ACL clauses with the target entity.
            $aclStack = $link instanceof ExtraJoinable ? [] : [
              $joinTreeNode['#path'] . $link->getBaseColumn(),
              $joinTreeNode[$joinName]['#path'] . $link->getTargetColumn(),
            ];
            $conditions = array_merge($conditions, $this->getAclClause($tableAlias, $joinEntity, $aclStack));
          }
          $this->addJoin('LEFT', $target, $tableAlias, $baseTableAlias, $conditions);
          if ($link instanceof ExtraJoinable && $link->getJoinType() === Joinable::JOIN_TYPE_MANY_TO_ONE) {
            $this->extraJoins[$tableAlias] = rtrim($joinTreeNode['#path'], '.');
          }
        }

      }
      $joinTreeNode =& $joinTreeNode[$joinName];
      $useBridgeTable = FALSE;
    }
  }

  /**
   * Add GROUP BY clause to query
   *
   * MySQL can't tell that a join using custom sql (e.g. `Activity.case_id`) has only one match per base record,
   * so with ONLY_FULL_GROUP_BY it won't select from the joined table when grouping by the base record.
   * Adding the id of the joined table satisfies MySQL without affecting how rows are grouped.
   */
  protected function buildGroupBy() {
    parent::buildGroupBy();
    foreach ($this->extraJoins as $tableAlias => $basePath) {
      if ($this->isGroupedByRecord($basePath)) {
        $this->query->groupBy("`$tableAlias`.`id`");
      }
    }
  }

  /**
   * Does each group contain only one record of the entity at this path?
   *
   * True if grouped by the id of that entity, or of an entity it is implicitly joined from.
   *
   * @param string $path
   *   Explicit join alias and/or implicit join path. Empty string for the main entity.
   */
  private function isGroupedByRecord(string $path): bool {
    $groupBy = $this->getGroupBy();
    while ($path !== '') {
      if (in_array($path, $groupBy, TRUE) || in_array("$path.id", $groupBy, TRUE)) {
        return TRUE;
      }
      if ($this->getExplicitJoin($path)) {
        return FALSE;
      }
      $path = str_contains($path, '.') ? substr($path, 0, strrpos($path, '.')) : '';
    }
    return in_array(CoreUtil::getIdFieldName($this->getEntity()), $groupBy, TRUE);
  }

  /**
   * Begins a new join; as long as it's "open" then additional joins will nest inside it.
   */
  private function startNewJoin(string $tableExpr, string $joinAlias): void {
    $this->openJoin = [
      'table' => $tableExpr,
      'alias' => $joinAlias,
      'subjoins' => [],
    ];
  }

  private function finishJoin(string $side, $conditions): void {
    $tableAlias = $this->openJoin['alias'];
    $tableExpr = $this->openJoin['table'];
    $subjoinClause = '';
    foreach ($this->openJoin['subjoins'] as $subjoin) {
      $subjoinClause .= " INNER JOIN {$subjoin['table']} `{$subjoin['alias']}` ON (" . implode(' AND ', $subjoin['conditions']) . ")";
    }
    $this->query->join($tableAlias, "$side JOIN ($tableExpr `$tableAlias`$subjoinClause)\n  ON " . implode("\n  AND ", $conditions));
    $this->openJoin = NULL;
  }

  /**
   * @param string $side
   * @param string $tableExpr
   * @param string $tableAlias
   * @param string $baseTableAlias
   * @param array $conditions
   */
  private function addJoin(string $side, string $tableExpr, string $tableAlias, string $baseTableAlias, array $conditions): void {
    // If this join is based off the current open join, incorporate it
    if ($baseTableAlias === ($this->openJoin['alias'] ?? NULL) || $baseTableAlias === ($this->openJoin['bridgeAlias'] ?? NULL)) {
      $this->openJoin['subjoins'][] = [
        'table' => $tableExpr,
        'alias' => $tableAlias,
        'conditions' => $conditions,
      ];
    }
    else {
      $this->query->join($tableAlias, "$side JOIN $tableExpr `$tableAlias`\n  ON " . implode("\n  AND ", $conditions));
    }
  }

  /**
   * Performs a virtual join with a serialized field using FIND_IN_SET
   *
   * @param array $field
   * @return string
   */
  public static function renderSerializedJoin(array $field): string {
    $sep = \CRM_Core_DAO::VALUE_SEPARATOR;
    $id = CoreUtil::getIdFieldName($field['entity']);
    $searchFn = "FIND_IN_SET(`{$field['table_name']}`.`$id`, REPLACE({$field['sql_name']}, '$sep', ','))";
    return "(
      SELECT GROUP_CONCAT(
        `{$field['column_name']}`
        ORDER BY $searchFn
        SEPARATOR '$sep'
      )
      FROM `{$field['table_name']}`
      WHERE $searchFn
    )";
  }

  /**
   * @return FALSE|string
   */
  public function getFrom() {
    return CoreUtil::getTableName($this->getEntity());
  }

  /**
   * @return string
   */
  public function getEntity() {
    return $this->api->getEntityName();
  }

  /**
   * @param string $alias
   * @return array{entity: string, alias: string, table: string, on: array, bridge: string|NULL}|NULL
   */
  public function getExplicitJoin($alias) {
    return $this->explicitJoins[$alias] ?? NULL;
  }

  /**
   * @return array{entity: string, alias: string, table: string, on: array, bridge: string|NULL}[]
   */
  public function getExplicitJoins(): array {
    return $this->explicitJoins;
  }

  /**
   * If a join is based on another join, return the name of the other.
   *
   * @param string $joinAlias
   * @return string|null
   */
  public function getJoinParent(string $joinAlias): ?string {
    $join = $this->getExplicitJoin($joinAlias);
    foreach ($join['on'] ?? [] as $clause) {
      $prefix = $join['alias'] . '.';
      if (
        count($clause) === 3 && $clause[1] === '=' &&
        (str_starts_with($clause[0], $prefix) || str_starts_with($clause[2], $prefix))
      ) {
        $otherField = str_starts_with($clause[0], $prefix) ? $clause[2] : $clause[0];
        [$otherJoin] = explode('.', $otherField);
        if (str_contains($otherField, '.') && $this->getExplicitJoin($otherJoin)) {
          return $otherJoin;
        }
      }
    }
    return NULL;
  }

  /**
   * Returns rendered expression or alias if it is already aliased in the SELECT clause.
   *
   * @param $expr
   * @return mixed|string
   */
  protected function renderExpr($expr) {
    $exprVal = explode(':', $expr->getExpr())[0];
    // If this expression is already aliased in the select clause, use the existing alias.
    // This allows calculated fields to be reused in SELECT, GROUP BY and ORDER BY.
    foreach ($this->selectAliases as $alias => $selectVal) {
      $selectVal = explode(':', $selectVal)[0];
      if ($alias !== $selectVal && $exprVal === $selectVal) {
        return "`$alias`";
      }
    }
    return $expr->render($this);
  }

}
