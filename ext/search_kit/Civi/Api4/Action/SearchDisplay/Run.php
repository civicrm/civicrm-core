<?php

namespace Civi\Api4\Action\SearchDisplay;

use Civi\Api4\Generic\Result;
use Civi\API\Request;
use Civi\Api4\Query\Api4SelectQuery;
use Civi\Api4\Query\SqlExpression;
use Civi\Api4\Result\SearchDisplayRunResult;
use Civi\Api4\SearchDisplay;
use Civi\Api4\Utils\CoreUtil;
use Civi\Api4\Utils\FormattingUtil;
use CRM_Search_ExtensionUtil as E;

/**
 * Load the results for rendering a SearchDisplay.
 *
 * @method $this setReturn(string $return)
 * @method string getReturn()
 * @method $this setLimit(int $limit)
 * @method int getLimit()
 * @package Civi\Api4\Action\SearchDisplay
 */
class Run extends AbstractRunAction {

  /**
   * What part of the result to return. Possible values are:
   * - "row_count": just the total number of rows
   * - "id": the 'key' of every row
   * - "page:x": a single page
   * - "scroll:x": one 'page' of autocomplete results
   * - "tally": summary row
   * - "draggableWeight": for draggable sorting
   * - null: all rows
   * @var string
   */
  protected $return;

  /**
   * Number of results to return
   * @var int
   */
  protected $limit;

  /**
   * @param \Civi\Api4\Result\SearchDisplayRunResult $result
   * @throws \CRM_Core_Exception
   */
  protected function processResult(SearchDisplayRunResult $result) {
    $entityName = $this->savedSearch['api_entity'];
    $apiParams =& $this->_apiParams;

    $page = $index = NULL;

    $runMode = $this->return;
    if (is_string($runMode) && str_contains($runMode, ':')) {
      // e.g. `page:2`, `scroll:3`
      [$runMode, $page] = explode(':', $runMode);
    }

    if ($runMode === 'facet_counts') {
      $facets = $this->getAfformFacetFields();
      if (!$facets) {
        throw new \CRM_Core_Exception("SavedSearch.run return=facet_counts, but there are no facet fields");
      }

      // we remove facet field values from filters (so we can show the counts if that
      // option isnt selected)
      $facetFilters = \array_intersect_key($this->getFilters(), array_flip($facets));
      $this->setFilters(array_diff_key($this->getFilters(), $facetFilters));
    }
    // This looks like an unused variable but is not.
    // The CRM_Utils_AutoClean instance must be stored or it will be destoyed immediately.
    $autoClean = $this->applyTimeout();

    // Row counts on an Afform can skip links.
    if ($runMode !== 'row_count' || !$this->afform) {
      $this->preprocessLinks();
    }
    $this->augmentSelectClause();
    $this->applyFilters();

    switch ($runMode) {
      case 'tally':
        $result[] = $this->getTally();
        return;

      case 'facet_counts':
        // add facet fields to the group by in order to summarise counts
        $apiParams['groupBy'] = array_merge($apiParams['groupBy'] ?? [], $facets);

        // remove unnecessary selects (if there is having they might be needed)
        if (empty($apiParams['having'])) {
          $apiParams['select'] = [];
        }

        // select the facet values and the row count
        $key = CoreUtil::getIdFieldName($entityName);
        $apiParams['select'] = \array_merge($apiParams['select'], $facets, ["COUNT(DISTINCT $key)"]);

        // remove unnecessary orders and incompatible limits
        unset($apiParams['orderBy'], $apiParams['limit']);

        $apiResult = $this->runGet($entityName, $apiParams, $index);
        $result->exchangeArray($this->processFacetCountResult((array) $apiResult, $key, $facets, $facetFilters));
        return;

      case 'id':
        $keyFields = array_values($this->getRowKeyFields());
        if (!$keyFields) {
          $result->exchangeArray([]);
          return;
        }
        if (empty($apiParams['having'])) {
          $apiParams['select'] = [];
        }
        foreach ($keyFields as $keyField) {
          if (!in_array($keyField, $apiParams['select'], TRUE)) {
            $apiParams['select'][] = $keyField;
          }
        }
        unset($apiParams['orderBy'], $apiParams['limit']);
        break;

      case 'row_count':
        if (empty($apiParams['having'])) {
          $apiParams['select'] = [];
        }
        // Hierarchical displays may expand multi-parent rows, so row_count must run through HierarchicalEntitySubscriber
        if (!empty($this->display['settings']['hierarchical']) && !in_array('_depth', $apiParams['select'], TRUE)) {
          $apiParams['select'][] = '_depth';
        }
        if (!in_array('row_count', $apiParams['select'], TRUE)) {
          $apiParams['select'][] = 'row_count';
        }
        unset($apiParams['orderBy'], $apiParams['limit']);
        break;

      case 'draggableWeight':
        // Used when refreshing after a drag-sort.
        /* @see InlineEdit::updateDraggableWeight */
        if (empty($this->display['settings']['draggable'])) {
          throw new \CRM_Core_Exception('Search display is not configured for draggable sorting.');
        }
        $idField = CoreUtil::getIdFieldName($entityName);
        $weightField = $this->display['settings']['draggable'];
        if (empty($apiParams['having'])) {
          $apiParams['select'] = [];
        }
        $apiParams['select'] = array_merge($apiParams['select'], [$idField, $weightField]);
        $index = [$idField => $weightField];
        break;

      case 'page':
      case 'scroll':
      case NULL:
        // Pager mode: `page:n`
        // AJAX scroll mode: `scroll:n`
        // Or NULL for unlimited results
        if (($this->display['settings']['pager'] ?? FALSE) !== FALSE && $runMode) {
          $limit = !empty($this->display['settings']['pager']['expose_limit']) && $this->limit ? $this->limit : NULL;
        }
        $apiParams['debug'] = $this->debug;
        $apiParams['limit'] = $limit ?? $this->display['settings']['limit'] ?? NULL;
        $apiParams['offset'] = $page ? $apiParams['limit'] * ($page - 1) : 0;
        // In scroll mode, add one extra to the limit as a lookahead to see if there are more results
        if ($apiParams['limit'] && $runMode === 'scroll') {
          $apiParams['limit']++;
        }
        $apiParams['orderBy'] = $this->getOrderByFromSort();
        // Add metadata needed for inline-editing
        if ($this->getActionName() === 'run' && $runMode === 'page') {
          $this->addEditableInfo($result);
        }
        if ($this->getActionName() === 'run') {
          $this->addSubsearchDisplaySettings($result);
        }
        break;

      default:
        throw new \CRM_Core_Exception("Unknown search mode '$runMode'");
    }

    $apiResult = $this->runGet($entityName, $apiParams, $index);

    // Copy over meta properties to this result
    $result->rowCount = $apiResult->rowCount;
    $result->debug = $apiResult->debug;

    if ($runMode === 'id') {
      $keys = [];
      foreach ($apiResult as $record) {
        $rowKey = $this->getRowKey($record);
        if (isset($rowKey)) {
          $keys[] = $rowKey;
        }
      }
      $result->exchangeArray(array_values(array_unique($keys)));
    }
    elseif ($runMode === 'row_count') {
      $result->exchangeArray([]);
    }
    elseif ($runMode === 'draggableWeight') {
      $result->exchangeArray($apiResult->getArrayCopy());
    }
    else {
      if ($runMode === 'scroll') {
        // Remove the extra result appended for the sake of infinite scrolling
        $result->setCountMatched($apiResult->countFetched());
        $apiResult = array_slice((array) $apiResult, 0, $apiParams['limit'] - 1);
      }
      elseif ($runMode === 'page') {
        $result->toolbar = $this->formatToolbar($result->rowCount);
      }
      $result->exchangeArray($this->formatResult($apiResult));
      $result->labels = $this->filterLabels;
    }
  }

  protected function runGet($entityName, $apiParams, $index): Result {
    try {
      return civicrm_api4($entityName, 'get', $apiParams, $index);
    }
    catch (\Civi\Core\Exception\DBQueryException $e) {
      // MySQL error 3024 = ER_QUERY_TIMEOUT; MariaDB error 1969 = ER_STATEMENT_TIMEOUT
      if (in_array($e->getSQLErrorCode(), [3024, 1969], TRUE)) {
        throw new \CRM_Core_Exception(
          E::ts('The search query timed out. Try narrowing your search or contact your administrator.'),
          'search_timeout'
        );
      }
      \Civi::log()->error('SearchDisplay.Run error: ' . get_class($e) . ": {$entityName}.get: [display_id] " . ($this->display['id'] ?? 'null') . ' [saved_search_id] ' . ($this->display['saved_search_id'] ?? 'null') . ' [label] ' . ($this->display['label'] ?? '') . ' [error] ' . $e->getMessage());
      throw $e;
    }
    catch (\Throwable $e) {
      \Civi::log()->error("SearchDisplay.Run error: " . get_class($e) . ": {$entityName}.get: [display_id] " . ($this->display['id'] ?? 'null') . ' [saved_search_id] ' . ($this->display['saved_search_id'] ?? 'null') . ' [label] ' . ($this->display['label'] ?? '') . ' [error] ' . $e->getMessage());
      throw $e;
    }
  }

  /**
   * @return array
   * @throws \CRM_Core_Exception
   */
  private function getTally(): array {
    $apiParams = $this->_apiParams;
    unset($apiParams['orderBy'], $apiParams['limit']);
    $select = [];
    $tallyFields = [];
    $columns = $this->display['settings']['columns'];
    foreach ($columns as $index => $col) {
      $key = $col['key'] ?? '';
      $tallyKey = 'tally_' . $index;
      if (!empty($col['tally']['fn']) && preg_match('/^[\w .:]+$/', $key)) {
        /* @var \Civi\Api4\Query\SqlFunction $sqlFnClass */
        $sqlFnClass = '\Civi\Api4\Query\SqlFunction' . $col['tally']['fn'];
        $fnArgs = ["`$key`"];
        // Add default args (e.g. `GROUP_CONCAT(SEPARATOR)`)
        foreach ($sqlFnClass::getParams() as $param) {
          $name = $param['name'] ?? '';
          if (!empty($param['api_default']['expr'])) {
            $fnArgs[] = $name . ' ' . implode(' ', $param['api_default']['expr']);
          }
          // Feed field as order by
          elseif ($name === 'ORDER BY') {
            $fnArgs[] = "ORDER BY `$key`";
          }
        }
        $select[] = $sqlFnClass::renderExpression(implode(' ', $fnArgs)) . " `$tallyKey`";
        $tallyFields[$key] = TRUE;
      }
    }
    if (!$select) {
      return [];
    }
    // The query is wrapped as a derived table below, so its column aliases must
    // be unique. SearchKit emits every implicitly-aggregated to-many column with
    // the same alias ("GROUP_CONCAT_"), which MySQL rejects (error 1060
    // "Duplicate column name"). Give any repeated alias on an expression column
    // (which, unlike a bare field, may be aliased) a unique name. Columns
    // referenced by a tally are left untouched so the outer aggregates resolve.
    $seenAliases = [];
    foreach ($apiParams['select'] as $i => $expr) {
      $sqlExpr = SqlExpression::convert($expr, TRUE);
      $alias = $sqlExpr->getAlias();
      if (!isset($seenAliases[$alias])) {
        $seenAliases[$alias] = TRUE;
      }
      elseif (!isset($tallyFields[$alias]) && str_contains($expr, '(')) {
        $apiParams['select'][$i] = $sqlExpr->getExpr() . ' AS dedupe_tally_col_' . $i;
      }
    }
    $api = Request::create($this->savedSearch['api_entity'], 'get', $apiParams);
    $api->setDefaultWhereClause();
    $queryObject = new Api4SelectQuery($api);
    $queryObject->forceSelectId = FALSE;
    $sql = $queryObject->getSql();
    $query = 'SELECT ' . implode(', ', $select) . "\nFROM (" . $sql . ")\n`api_query`";
    $dao = \CRM_Core_DAO::executeQuery($query);
    $dao->fetch();
    $tally = [];
    foreach ($columns as $index => $col) {
      if (!empty($col['tally']['fn']) && !empty($col['key'])) {
        $key = $col['key'];
        $tallyKey = 'tally_' . $index;
        $tally[$key] = $dao->$tallyKey ?? '';
        // Format value according to data type of function/field
        if (strlen($tally[$key])) {
          $sqlExpression = SqlExpression::convert($col['tally']['fn'] . "($key)");
          $selectExpression = $this->getSelectExpression($key);
          $fieldName = $selectExpression['expr']->getFields()[0] ?? '';
          $dataType = $selectExpression['dataType'] ?? NULL;
          $sqlExpression->formatOutputValue($dataType, $tally, $key);
          $field = $queryObject->getField($fieldName);
          // Expand pseudoconstant list
          if ($sqlExpression->supportsExpansion && $field && strpos($fieldName, ':')) {
            $fieldOptions = FormattingUtil::getPseudoconstantList($field, $fieldName);
            $tally[$key] = FormattingUtil::replacePseudoconstant($fieldOptions, $tally[$key]);
          }
          else {
            $tally[$key] = $this->formatViewValue($key, $tally[$key], $tally, $dataType, $col['format'] ?? NULL);
          }
        }
      }
    }
    $data = $tally;
    // Handle any rewrite tokens
    foreach ($columns as $col) {
      if (!empty($col['tally']['rewrite'])) {
        $key = $col['key'];
        $tally[$key] = $this->rewrite($col['tally']['rewrite'], $data, 'raw');
      }
    }
    return $tally;
  }

  /**
   * Add editable information to the SearchDisplayRunResult object.
   *
   * @param \Civi\Api4\Result\SearchDisplayRunResult $result
   *   The SearchDisplayRunResult object to add editable info to.
   */
  private function addEditableInfo(SearchDisplayRunResult $result): void {
    foreach ($this->display['settings']['columns'] as $column) {
      if (!empty($column['editable'])) {
        $result->editable[$column['key']] = $this->getEditableInfo($column);
      }
    }
  }

  private function formatToolbar(?int $rowCount): array {
    $toolbar = [];
    $settings = $this->display['settings'];
    // If no toolbar, early return
    if (empty($settings['toolbar']) && empty($settings['addButton']['path'])) {
      return [];
    }
    // There is no row data, but some values can be inferred from query filters
    $data = $this->getQueryData();
    // Support legacy 'addButton' setting
    if (empty($settings['toolbar']) && !empty($settings['addButton']['path'])) {
      $settings['toolbar'][] = $settings['addButton'] + ['style' => 'primary', 'target' => 'crm-popup'];
    }
    foreach ($settings['toolbar'] ?? [] as $button) {
      if (!$this->checkLinkConditions($button, $data, $rowCount)) {
        continue;
      }
      $button = $this->formatLink($button, $data, TRUE);
      if ($button) {
        $toolbar[] = $button;
      }
    }
    return $toolbar;
  }

  private function addSubsearchDisplaySettings(SearchDisplayRunResult $result): void {
    foreach ($this->display['settings']['columns'] as $col) {
      $searchName = $col['subsearch']['search'] ?? NULL;
      $displayName = $col['subsearch']['display'] ?? NULL;
      if ($searchName && $displayName) {
        $searchDisplay = SearchDisplay::get(FALSE)
          ->addSelect('settings', 'saved_search_id.api_entity', 'type')
          ->addWhere('name', '=', $displayName)
          ->addWhere('saved_search_id.name', '=', $searchName)
          ->execute()->first();
        if ($searchDisplay) {
          $result->subsearch ??= [];
          $result->subsearch["{$searchName}.{$displayName}"] = [
            'type' => $searchDisplay['type'],
            'api_entity' => $searchDisplay['saved_search_id.api_entity'],
            'settings' => $searchDisplay['settings'],
          ];
        }
      }
    }
  }

  private function processFacetCountResult(array $getResult, string $entityKey, array $facetFields, array $facetFilters): array {
    $countsByFacetByValue = [];

    foreach ($facetFields as $facetField) {

      $countsByFacetByValue[$facetField] = [];

      $otherFacetFilters = array_diff_key($facetFilters, [$facetField => TRUE]);

      foreach ($getResult as $countRow) {
        if (!$this->facetCountRowMatchesFilters($countRow, $otherFacetFilters)) {
          continue;
        }
        $facetValue = $countRow[$facetField];
        foreach ((array) $facetValue as $v) {
          // stringify to avoid munging false / 0 etc
          $valueIndex = \json_encode($v);
          $countsByFacetByValue[$facetField][$valueIndex] ??= 0;
          $countsByFacetByValue[$facetField][$valueIndex] += $countRow["COUNT:{$entityKey}"];
        }
      }
    }

    return $countsByFacetByValue;
  }

  private function facetCountRowMatchesFilters(array $countRow, array $filters): bool {

    foreach ($filters as $key => $filterValue) {
      $rowValue = $countRow[$key];

      if (!\array_intersect((array) $rowValue, (array) $filterValue)) {
        return FALSE;
      }
    }

    return TRUE;
  }

}
