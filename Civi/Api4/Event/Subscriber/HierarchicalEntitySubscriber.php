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

use Civi\Core\Attribute\CiviEventListener;
use Civi\API\Event\Event;
use Civi\API\Event\ExceptionEvent;
use Civi\API\Event\PrepareEvent;
use Civi\API\Event\RespondEvent;
use Civi\Api4\Generic\AbstractGetAction;
use Civi\Api4\Generic\CachedDAOGetAction;
use Civi\Api4\Generic\DAOGetAction;
use Civi\Api4\Utils\CoreUtil;
use Civi\Api4\Utils\FormattingUtil;

/**
 * Intercept api.get actions for HierarchicalEntities
 *
 * If the `_depth` or `_descendents` field is present in the select clause,
 * this populates them and sorts results into hierarchical order.
 */
class HierarchicalEntitySubscriber {

  private static array $requestState = [];

  private static array $parentFieldCache = [];

  private static array $_extraFields = ['_depth', '_descendents'];

  /**
   * Preprocess
   */
  #[CiviEventListener(event: 'civi.api.prepare', priority: 100)]
  public function onApiPrepare(PrepareEvent $event): void {
    if (!$this->applies($event)) {
      return;
    }

    /** @var \Civi\Api4\Generic\AbstractGetAction $apiRequest */
    $apiRequest = $event->getApiRequest();
    $originalLimit = $apiRequest->getLimit();
    $originalOffset = $apiRequest->getOffset();
    $originalSelect = $apiRequest->getSelect();

    $entityName = $apiRequest->getEntityName();
    $parentField = $this->getParentField($entityName);
    $idName = $parentField['fk_column'] ?? CoreUtil::getIdFieldName($entityName);

    $requiredFields = [$idName, $parentField['name']];
    if (!empty($parentField['dfk_entities']) && !empty($parentField['input_attrs']['control_field'])) {
      $requiredFields[] = $parentField['input_attrs']['control_field'];
    }

    $needsHydration = FALSE;
    $baseRequest = NULL;

    // Two-phase query optimization:
    // If the query is paginated ($originalLimit > 0) and requests expensive fields beyond
    // what is needed to construct and sort the hierarchy, defer fetching those fields
    // until after the page has been sliced in onApiRespond.
    if ($this->shouldUseTwoPhaseQuery($apiRequest)) {
      $minimalSelect = array_unique(array_merge(
        $requiredFields,
        array_intersect($originalSelect, array_merge(self::$_extraFields, ['row_count']))
      ));
      $orderByFields = array_keys($apiRequest->getOrderBy());
      if ($orderByFields) {
        foreach ($originalSelect as $selectExpr) {
          if (preg_match('/\s+AS\s+(`?\w+`?)$/i', $selectExpr, $matches) && in_array(trim($matches[1], '`'), $orderByFields, TRUE)) {
            $minimalSelect[] = $selectExpr;
          }
        }
      }
      if (array_diff($originalSelect, $minimalSelect)) {
        $needsHydration = TRUE;
        $baseRequest = clone $apiRequest;
        $apiRequest->setSelect($minimalSelect);
      }
    }

    if (!$needsHydration) {
      // Ensure id & parent are selected for use in postprocessing
      $apiRequest->setSelect(array_unique(array_merge($originalSelect, $requiredFields)));
    }

    // Remove limit & offset because we need to process every entity in the tree
    $apiRequest->setLimit(0);
    $apiRequest->setOffset(0);

    self::$requestState[$event->getRequestId()] = [
      'originalLimit' => $originalLimit,
      'originalOffset' => $originalOffset,
      'originalSelect' => $originalSelect,
      'needsHydration' => $needsHydration,
      'baseRequest' => $baseRequest,
      'idName' => $idName,
    ];
  }

  /**
   * Postprocess
   */
  #[CiviEventListener(event: 'civi.api.respond', priority: 100)]
  public function onApiRespond(RespondEvent $event): void {
    $requestId = $event->getRequestId();
    $state = self::$requestState[$requestId] ?? NULL;
    unset(self::$requestState[$requestId]);
    if (!$state) {
      return;
    }

    /** @var \Civi\Api4\Generic\AbstractGetAction $apiRequest */
    $apiRequest = $event->getApiRequest();
    $result = $event->getResponse();
    if (!$result->count()) {
      self::restoreRequest($apiRequest, $state);
      return;
    }

    [
      'originalLimit' => $originalLimit,
      'originalOffset' => $originalOffset,
      'originalSelect' => $originalSelect,
      'idName' => $idName,
    ] = $state;

    $entityName = $apiRequest->getEntityName();
    $records = $result->getArrayCopy();
    $parentField = $this->getParentField($entityName);
    $parentName = $parentField['name'];

    // If the parentField uses a DFK, check if the original entity is excluded via the where clause
    // If so, an extra query will be needed to fetch the children
    $dfkControlName = !empty($parentField['dfk_entities']) ? ($parentField['input_attrs']['control_field'] ?? NULL) : NULL;
    [$dfkValue, $needsExtraDfkQuery, $whereClause] = $this->scanDfkWhereClause($apiRequest->getWhere(), $entityName, $parentName, $dfkControlName);

    $maxRows = $originalLimit > 0 ? ($originalOffset ?: 0) + $originalLimit : PHP_INT_MAX;
    $topLevel = [];
    $childrenByParent = [];

    if (!$needsExtraDfkQuery) {
      $allRecordIds = array_flip(array_column($records, $idName));
      $hasParentIds = [];
      foreach ($records as $record) {
        $hasParent = FALSE;
        if (!$dfkValue || $record[$dfkControlName] == $dfkValue) {
          foreach (array_unique((array) ($record[$parentName] ?? NULL)) as $parentId) {
            if (isset($allRecordIds[$parentId])) {
              $childrenByParent[$parentId][] = $record;
              $hasParent = TRUE;
              $hasParentIds[$record[$idName]] = TRUE;
            }
          }
        }
        if (!$hasParent) {
          $topLevel[$record[$idName]] = $record;
        }
      }
      // Exclude duplicate child rows from top-level if another parent matched in this result set
      $topLevel = array_diff_key($topLevel, $hasParentIds);
    }
    else {
      $topLevel = array_column($records, NULL, $idName);
    }
    if ($originalLimit > 0) {
      $topLevel = array_slice($topLevel, 0, $maxRows, TRUE);
    }
    if ($needsExtraDfkQuery) {
      $parentIds = array_keys($topLevel);
      $childQuery = clone $apiRequest;
      $childQuery->setSelect(array_diff($apiRequest->getSelect(), self::$_extraFields));
      while ($parentIds) {
        $childQuery->setWhere(array_merge($whereClause, [[$parentName, 'IN', $parentIds]]));
        $newChildren = $childQuery->execute();
        $parentIds = [];
        foreach ($newChildren as $child) {
          $childrenByParent[$child[$parentName]][] = $child;
          $parentIds[] = $child[$idName];
        }
      }
    }

    $countOnly = !$originalLimit && array_values(array_diff($originalSelect, self::$_extraFields)) === ['row_count'];
    $needsDescendents = $countOnly || in_array('_descendents', $originalSelect, TRUE);
    [$flattened, $totalRows] = self::flattenTree($topLevel, $childrenByParent, $idName, $countOnly ? 0 : $maxRows, $needsDescendents);

    if ($originalOffset > 0) {
      $flattened = array_slice($flattened, $originalOffset, $originalLimit ?: NULL);
    }

    // Hydrate deferred fields for the sliced records on this page
    if ($state['needsHydration'] && $flattened && $state['baseRequest']) {
      $hydrationSelect = array_diff($originalSelect, self::$_extraFields, ['row_count']);
      if (!in_array($idName, $hydrationSelect, TRUE)) {
        $hydrationSelect[] = $idName;
      }

      $hydrationQuery = clone $state['baseRequest'];
      $hydrationQuery->setSelect($hydrationSelect);
      $hydrationQuery->setWhere([[$idName, 'IN', array_unique(array_column($flattened, $idName))]]);
      $hydrationQuery->setLimit(0);
      $hydrationQuery->setOffset(0);
      $hydrationQuery->setOrderBy([]);

      $hydrated = $hydrationQuery->execute()->indexBy($idName);
      $extraKeys = array_flip(self::$_extraFields);
      foreach ($flattened as &$record) {
        $id = $record[$idName];
        if (isset($hydrated[$id])) {
          $record = array_merge((array) $hydrated[$id], array_intersect_key($record, $extraKeys));
        }
      }
      unset($record);
    }

    $result->exchangeArray($flattened);
    $result->rowCount = $countOnly ? $totalRows : count($flattened);

    self::restoreRequest($apiRequest, $state);
  }

  #[CiviEventListener(event: 'civi.api.exception', priority: 100)]
  public function onApiException(ExceptionEvent $event): void {
    $requestId = $event->getRequestId();
    $state = self::$requestState[$requestId] ?? NULL;
    unset(self::$requestState[$requestId]);
    if ($state) {
      self::restoreRequest($event->getApiRequest(), $state);
    }
  }

  /**
   * Put back the select, limit & offset that onApiPrepare replaced.
   */
  private static function restoreRequest(AbstractGetAction $apiRequest, array $state): void {
    $apiRequest
      ->setSelect($state['originalSelect'])
      ->setLimit($state['originalLimit'])
      ->setOffset($state['originalOffset']);
  }

  /**
   * For a parent field that is a DFK, find where the where clause filters on the control field.
   *
   * @return array
   *   [$dfkValue, $needsExtraDfkQuery, $whereClause] where $whereClause is
   *   rewritten for fetching children: the control field is pinned to this entity
   *   and any filter on the parent field is removed.
   */
  private function scanDfkWhereClause(array $whereClause, string $entityName, string $parentName, ?string $dfkControlName): array {
    if (!$dfkControlName) {
      return [NULL, FALSE, $whereClause];
    }
    $dfkOptions = array_column(\Civi::entity($entityName)->getOptions($dfkControlName), NULL, 'name');
    $dfkValue = $dfkOptions[$entityName]['id'];
    $needsExtraDfkQuery = FALSE;
    foreach ($whereClause as $index => $clause) {
      if (!is_array($clause)) {
        continue;
      }
      if (!empty($clause[2]) && empty($clause[3]) && in_array($clause[1], ['=', 'IN'], TRUE) && ($clause[0] === $dfkControlName || str_starts_with($clause[0], "$dfkControlName:"))) {
        $suffix = FormattingUtil::getSuffix($clause[0]) ?? 'id';
        $needsExtraDfkQuery = !in_array($dfkOptions[$entityName][$suffix], (array) $clause[2], TRUE);
        $whereClause[$index] = [$dfkControlName, '=', $dfkValue];
      }
      if ($clause[0] === $parentName || str_starts_with($clause[0], "$parentName:")) {
        unset($whereClause[$index]);
      }
    }
    return [$dfkValue, $needsExtraDfkQuery, $whereClause];
  }

  /**
   * Flattens the tree in pre-order DFS, computing `_depth` and `_descendents`.
   *
   * Emits at most $maxRows rows (0 for count-only). When $needsDescendents is set,
   * keeps walking past that limit to count descendants (memoized per subtree).
   *
   * @return array
   *   [$flattened, $totalRows]
   */
  private static function flattenTree(array $topLevel, array $childrenByParent, string $idName, int $maxRows, bool $needsDescendents): array {
    $flattened = [];
    $memo = [];
    // Ids on the current path, for cycle detection
    $visited = [];

    // Returns the number of descendants of $node.
    // Sets $cycleDetected if a cycle was skipped anywhere in its subtree: such a
    // count depends on the path taken, so neither it nor its ancestors are memoized.
    $flattenNode = function (array $node, int $depth, bool &$cycleDetected) use (&$flattenNode, &$flattened, &$memo, &$visited, $childrenByParent, $idName, $maxRows, $needsDescendents): int {
      $id = $node[$idName];
      $cycleDetected = FALSE;
      $emit = count($flattened) < $maxRows;
      if (!$emit && !$needsDescendents) {
        return 0;
      }
      if (!$emit && isset($memo[$id])) {
        return $memo[$id];
      }
      if ($emit) {
        $node['_depth'] = $depth;
        $node['_descendents'] = 0;
        $pos = count($flattened);
        $flattened[] = $node;
      }

      $visited[$id] = TRUE;
      $descendents = 0;
      foreach ($childrenByParent[$id] ?? [] as $child) {
        if (isset($visited[$child[$idName]])) {
          $cycleDetected = TRUE;
          continue;
        }
        $childCycleDetected = FALSE;
        $descendents += 1 + $flattenNode($child, $depth + 1, $childCycleDetected);
        $cycleDetected = $cycleDetected || $childCycleDetected;
        if (!$needsDescendents && count($flattened) >= $maxRows) {
          break;
        }
      }
      unset($visited[$id]);

      if ($emit) {
        $flattened[$pos]['_descendents'] = $descendents;
      }
      if ($needsDescendents && !$cycleDetected) {
        $memo[$id] = $descendents;
      }
      return $descendents;
    };

    $totalRows = 0;
    foreach ($topLevel as $node) {
      // A $maxRows of 0 means count-only: walk every node without emitting any
      if ($maxRows && count($flattened) >= $maxRows) {
        break;
      }
      $cycleDetected = FALSE;
      $totalRows += 1 + $flattenNode($node, 0, $cycleDetected);
    }
    return [$flattened, $totalRows];
  }

  /**
   * Determine whether a paginated get action should defer fetching expensive SELECT fields
   * until after the hierarchy has been constructed and sliced.
   */
  private function shouldUseTwoPhaseQuery(AbstractGetAction $apiRequest): bool {
    if (!$apiRequest instanceof DAOGetAction || $apiRequest->getLimit() <= 0 || $apiRequest->getHaving() || $apiRequest->getGroupBy()) {
      return FALSE;
    }
    if ($apiRequest instanceof CachedDAOGetAction && $apiRequest->willUseCache()) {
      return FALSE;
    }
    $basicFields = array_keys(\Civi::entity($apiRequest->getEntityName())->getFields());
    $cheapFields = array_merge($basicFields, self::$_extraFields, ['row_count']);
    return (bool) array_diff($apiRequest->getSelect(), $cheapFields);
  }

  private function applies(Event $event): bool {
    $apiRequest = $event->getApiRequest();
    return $apiRequest['version'] == 4 &&
      is_a($apiRequest, 'Civi\Api4\Generic\AbstractGetAction') &&
      CoreUtil::isType($apiRequest->getEntityName(), 'HierarchicalEntity') &&
      array_intersect(self::$_extraFields, $apiRequest->getSelect());
  }

  private function getParentField(string $entityName): array {
    return self::$parentFieldCache[$entityName] ??= civicrm_api4($entityName, 'getFields', [
      'checkPermissions' => FALSE,
      'where' => [['name', '=', CoreUtil::getInfoItem($entityName, 'parent_field')]],
    ])->first();
  }

}
