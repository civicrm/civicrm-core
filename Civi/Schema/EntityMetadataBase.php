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

namespace Civi\Schema;

use Civi\Core\Resolver;

abstract class EntityMetadataBase implements EntityMetadataInterface {

  /**
   * @var string
   */
  protected string $entityName;

  public function __construct(string $entityName) {
    $this->entityName = $entityName;
  }

  /**
   * @return array{name: string, table: string, class: string, module: string, getInfo: callable, getPaths: callable, getIndices: callable, getFields: callable, metaProvider: callable, storageProvider: callable}
   */
  protected function getEntity(): array {
    return EntityRepository::getEntity($this->entityName);
  }

  public function getOptions(string $fieldName, array $values = [], bool $includeDisabled = FALSE, bool $checkPermissions = FALSE, ?int $userId = NULL, bool $isView = FALSE): ?array {
    $loaded = $this->loadOptions($fieldName, $values, $includeDisabled, $checkPermissions, $userId, $isView);
    $options = $this->applyOptionsHook($fieldName, $loaded, $values, $includeDisabled, $checkPermissions, $userId, $isView);
    return $this->finishOptions($fieldName, $options, $options !== $loaded);
  }

  /**
   * The parameters given to option callbacks, condition providers and `hook_civicrm_fieldOptions`.
   */
  private function getOptionsParams(array $values, bool $includeDisabled, bool $checkPermissions, ?int $userId, bool $isView): array {
    return [
      'entity' => $this->entityName,
      'context' => 'full',
      'values' => $values,
      'include_disabled' => $includeDisabled,
      'check_permissions' => $checkPermissions,
      'user_id' => $userId,
      'is_view' => $isView,
    ];
  }

  /**
   * First step of getOptions(): get the list from where the field says it is.
   *
   * @return array|null
   *   Options keyed by id, as yet unseen by `hook_civicrm_fieldOptions`.
   *
   * @internal
   */
  public function loadOptions(string $fieldName, array $values, bool $includeDisabled, bool $checkPermissions, ?int $userId, bool $isView): ?array {
    $field = \Civi::entity($this->entityName)->getField($fieldName);
    $options = NULL;
    $hookParams = $this->getOptionsParams($values, $includeDisabled, $checkPermissions, $userId, $isView);
    $field['pseudoconstant']['condition'] = (array) ($field['pseudoconstant']['condition'] ?? []);
    if (!empty($field['pseudoconstant']['condition_provider'])) {
      $this->addOptionConditionsFromProvider($fieldName, $field, $hookParams);
    }
    if ($checkPermissions && !empty($field['pseudoconstant']['table'])) {
      $this->addOptionConditionsFromACL($field, $userId);
    }
    if (!empty($field['pseudoconstant']['option_group_name'])) {
      $this->addOptionGroupParams($field);
    }
    if (!empty($field['pseudoconstant']['callback'])) {
      $callbackValues = call_user_func(Resolver::singleton()->get($field['pseudoconstant']['callback']), $fieldName, $hookParams);
      $options = self::formatOptionValues($callbackValues);
    }
    elseif (!empty($field['pseudoconstant']['table'])) {
      $options = self::getSqlOptions($field, $includeDisabled);
    }
    elseif (\CRM_Utils_Schema::getDataType($field) === 'Boolean') {
      $options = self::formatOptionValues(\CRM_Core_SelectValues::boolean());
    }
    return $options;
  }

  /**
   * Second step of getOptions(): allow hooks to alter or overwrite the option list.
   *
   * @internal
   */
  public function applyOptionsHook(string $fieldName, ?array $options, array $values, bool $includeDisabled, bool $checkPermissions, ?int $userId, bool $isView): ?array {
    $hookParams = $this->getOptionsParams($values, $includeDisabled, $checkPermissions, $userId, $isView);
    \CRM_Utils_Hook::fieldOptions($this->entityName, $fieldName, $options, $hookParams);
    return $options;
  }

  /**
   * Last step of getOptions(): put the list in its returned form.
   *
   * @param string $fieldName
   * @param array|null $options
   * @param bool $wasAltered
   *   Did a hook change the list?
   *
   * @internal
   */
  public function finishOptions(string $fieldName, ?array $options, bool $wasAltered): ?array {
    if (!isset($options)) {
      return NULL;
    }
    // If options were altered via hook, re-normalize the format
    if ($wasAltered) {
      $options = self::formatOptionValues($options);
    }
    return $this->postProcessOptions($fieldName, array_values($options));
  }

  /**
   * Allows an entity to reorder or relabel a finished option list.
   *
   * @param string $fieldName
   * @param array $options
   * @return array
   */
  protected function postProcessOptions(string $fieldName, array $options): array {
    return $options;
  }

  /**
   * Which other values of a record does loadOptions() read to get the options of this field?
   *
   * Only a `callback` or `condition_provider` can read them, and only if its signature
   * accepts the parameters holding them. What such a function reads is then taken from:
   * - `depends_on` in the field's pseudoconstant: the names of the values it reads,
   *   e.g. `[]` if it only reads settings.
   * - Otherwise the chain of control fields: e.g. a state depends on the country, and so
   *   a county depends on both. These functions may look up a value which is not given.
   *
   * Records with the same values for these get the same list from loadOptions().
   * This says nothing of `hook_civicrm_fieldOptions`, which may read anything.
   *
   * @return array<string, bool>|null
   *   [name of value => is it looked up from the record when not given].
   *   NULL if what the list depends on is unknown.
   *
   * @internal
   */
  public function getOptionsDependencies(string $fieldName): ?array {
    $entity = \Civi::entity($this->entityName);
    $field = $entity->getField($fieldName);
    $pseudoconstant = $field['pseudoconstant'] ?? [];
    $readsValues = FALSE;
    // The values are in the 2nd argument of a callback and in the 3rd of a condition_provider
    foreach (['callback' => 2, 'condition_provider' => 3] as $type => $position) {
      if (!empty($pseudoconstant[$type])) {
        $function = new \ReflectionFunction(\Closure::fromCallable(Resolver::singleton()->get($pseudoconstant[$type])));
        $readsValues = $readsValues || $function->isVariadic() || $function->getNumberOfParameters() >= $position;
      }
    }
    if (!$readsValues) {
      return [];
    }
    if (isset($pseudoconstant['depends_on'])) {
      return array_fill_keys($pseudoconstant['depends_on'], FALSE);
    }
    $controlFields = [];
    while (!empty($field['input_attrs']['control_field']) && !isset($controlFields[$field['input_attrs']['control_field']])) {
      $controlFieldName = $field['input_attrs']['control_field'];
      $controlFields[$controlFieldName] = TRUE;
      $field = $entity->getField($controlFieldName);
    }
    return $controlFields ?: NULL;
  }

  private function addOptionConditionsFromACL(array &$field, ?int $userId): void {
    $entity = \Civi::table($field['pseudoconstant']['table']);
    $dao = $entity->getMeta('class');
    if ($dao) {
      $bao = \CRM_Core_DAO_AllCoreTables::getBAOClassName($dao);
      $conditions = $bao::getSelectWhereClause($field['pseudoconstant']['table'], $entity->getMeta('name'), [], $userId);
      foreach ($conditions as $condition) {
        if ($condition) {
          $field['pseudoconstant']['condition'][] = $condition;
        }
      }
    }
  }

  private function addOptionConditionsFromProvider(string $fieldName, array &$field, array $hookParams) {
    $fragment = \CRM_Utils_SQL_Select::fragment();
    $callback = Resolver::singleton()->get($field['pseudoconstant']['condition_provider']);
    $callback($fieldName, $fragment, $hookParams);
    foreach ($fragment->getWhere() as $condition) {
      $field['pseudoconstant']['condition'][] = $condition;
    }
    unset($field['pseudoconstant']['condition_provider']);
  }

  private function addOptionGroupParams(array &$field) {
    $groupName = $field['pseudoconstant']['option_group_name'];
    $groupId = \CRM_Core_BAO_OptionGroup::getIdByName($groupName) ?? 0;

    $field['pseudoconstant']['table'] = 'civicrm_option_value';
    $field['pseudoconstant']['condition'][] = "option_group_id = $groupId";

    // Set default selectors (allowing for overrides)
    $field['pseudoconstant'] += ['key_column' => 'value'];

    $optionValueFields = \CRM_Core_BAO_OptionGroup::getOptionValueFields($groupName);
    foreach ($optionValueFields as $optionValueField) {
      $field['pseudoconstant'] += ["{$optionValueField}_column" => $optionValueField];
    }
  }

  private function formatOptionValues(array $optionValues): array {
    foreach ($optionValues as $id => $optionValue) {
      if (!is_array($optionValue)) {
        // Convert scalar values to array format
        $optionValues[$id] = [
          'id' => $id,
          'name' => $id,
          'label' => $optionValue,
        ];
      }
      else {
        // Ensure each option has a name and label
        $optionValues[$id]['name'] ??= $optionValue['id'];
        $optionValues[$id]['label'] ??= $optionValue['name'];
      }
    }
    return $optionValues;
  }

  private function getSqlOptions(array $field, bool $includeDisabled = FALSE): array {
    $pseudoconstant = $field['pseudoconstant'];
    $cacheKey = 'EntityMetadataGetSqlOptions' . \CRM_Core_Config::domainID() . '_' . \CRM_Core_I18n::getLocale() . md5(json_encode($pseudoconstant));
    $entity = \Civi::table($pseudoconstant['table']);
    $cache = \Civi::cache('metadata');
    $options = $cache->get($cacheKey);
    if (!isset($options)) {
      $options = [];
      $fields = $entity->getSupportedFields();
      $select = \CRM_Utils_SQL_Select::from($pseudoconstant['table']);
      // Ensure key_column, name_column and label_column are set
      $idCol = $pseudoconstant['key_column'] ?? $entity->getMeta('primary_key');
      $pseudoconstant['name_column'] ??= (isset($fields['name']) ? 'name' : $idCol);
      $pseudoconstant['label_column'] ??= $pseudoconstant['name_column'];
      $select->select(["$idCol AS id"]);
      foreach (array_keys(\CRM_Core_SelectValues::optionAttributes()) as $prop) {
        if (isset($pseudoconstant["{$prop}_column"], $fields[$pseudoconstant["{$prop}_column"]])) {
          $propColumn = $pseudoconstant["{$prop}_column"];
          $select->select("`$propColumn` AS `$prop`");
        }
      }
      // Select is_active for filtering
      if (isset($fields['is_active'])) {
        $select->select('`is_active`');
      }
      if (isset($fields['is_reserved'])) {
        $select->select('`is_reserved`');
      }
      // Also component_id for filtering (this is legacy, the new way for extensions to add options is via hook)
      if (isset($fields['component_id'])) {
        $select->select('`component_id`');
      }
      // Order by: prefer order_column; or else 'weight' column; or else label_column; or as a last resort, $idCol
      $orderColumns = array_filter([$pseudoconstant['order_column'] ?? NULL, 'weight', $pseudoconstant['label_column'] ?? NULL, $idCol]);
      foreach ($orderColumns as $orderColumn) {
        if (isset($fields[$orderColumn])) {
          $select->orderBy($orderColumn);
          break;
        }
      }
      // Filter on domain, but only if field is required
      if (!empty($fields['domain_id']['required'])) {
        $select->where('`domain_id` = #dom', ['#dom' => \CRM_Core_Config::domainID()]);
      }
      if (!empty($pseudoconstant['condition'])) {
        $select->where($pseudoconstant['condition']);
      }
      $result = $select->execute()->fetchAll();
      foreach ($result as $option) {
        if (\CRM_Utils_Schema::getDataType($fields[$idCol]) === 'Integer' || \CRM_Utils_Schema::getDataType($field) === 'Integer') {
          $option['id'] = (int) $option['id'];
        }
        $options[$option['id']] = $option;
      }
      $cache->set($cacheKey, $options);
    }
    // Filter out disabled options
    if (!$includeDisabled) {
      foreach ($options as $id => $option) {
        if ((isset($option['is_active']) && !$option['is_active']) || (!empty($option['component_id']) && !\CRM_Core_Component::isIdEnabled($option['component_id']))) {
          unset($options[$id]);
        }
      }
    }
    return $options;
  }

  /**
   * Retrieves the custom fields associated with the entity, in the same format as returned by `getFields()`
   *
   * @param array $customGroupFilters
   *   Optional. Additional filters to apply when retrieving custom groups. Defaults to an empty array.
   * @return array[]
   *   The array keys are formatted as "customGroup.fieldName", and the array values are associative arrays containing the field details.
   */
  public function getCustomFields(array $customGroupFilters = []): array {
    $customFields = [];
    $customGroupFilters += ['extends' => $this->entityName, 'is_active' => TRUE];
    $inputTypeMap = [
      'Link' => 'Url',
      'Autocomplete-Select' => 'EntityRef',
    ];
    foreach (\CRM_Core_BAO_CustomGroup::getAll($customGroupFilters) as $customGroup) {
      foreach ($customGroup['fields'] as $customField) {
        $fieldName = $customGroup['name'] . '.' . $customField['name'];
        $field = [
          'title' => $customField['label'],
          'sql_type' => \CRM_Core_BAO_CustomValueTable::fieldToSQLType($customField['data_type'], $customField['text_length'], !empty($customField['serialize']), $customField['fk_entity'] ?? NULL),
          'data_type' => \CRM_Core_BAO_CustomField::getDataTypeString($customField),
          'input_type' => $inputTypeMap[$customField['html_type']] ?? $customField['html_type'],
          'input_attrs' => [
            'label' => $customGroup['title'] . ': ' . $customField['label'],
          ],
          'default' => $customField['default_value'],
          'help_pre' => $customField['help_pre'],
          'help_post' => $customField['help_post'],
          'required' => !empty($customField['is_required']),
          'usage' => ['export', 'duplicate_matching', 'token'],
          'readonly' => !empty($customField['is_view']),
          'serialize' => $customField['serialize'] ?: NULL,
          'custom_field_id' => $customField['id'],
          'table_name' => $customGroup['table_name'],
          'column_name' => $customField['column_name'],
        ];
        if ($customField['data_type'] === 'File') {
          $field['input_attrs']['file_is_public'] = $customField['file_is_public'];
        }
        if (empty($customField['is_view'])) {
          $field['usage'][] = 'import';
        }
        // The column length is a hard limit regardless of input type.
        if (str_contains($field['sql_type'], 'char(')) {
          $field['input_attrs']['maxlength'] = (int) \CRM_Core_BAO_SchemaHandler::getFieldLength($field['sql_type']);
        }
        if ($field['input_type'] == 'TextArea') {
          $field['input_attrs']['rows'] = (int) ($customField['note_rows'] ?? 4);
          $field['input_attrs']['cols'] = (int) ($customField['note_columns'] ?? 60);
        }
        // Date/time settings
        if ($field['input_type'] == 'Select Date') {
          $field['input_attrs']['time'] = empty($customField['time_format']) ? FALSE : ($customField['time_format'] == 1 ? 12 : 24);
          $field['input_attrs']['date'] = $customField['date_format'];
          $field['input_attrs']['start_date_years'] = isset($customField['start_date_years']) ? (int) $customField['start_date_years'] : NULL;
          $field['input_attrs']['end_date_years'] = isset($customField['end_date_years']) ? (int) $customField['end_date_years'] : NULL;
        }
        // Number input for numeric fields
        if ($field['input_type'] === 'Text' && in_array($customField['data_type'], ['Int', 'Float', 'Money'], TRUE)) {
          $field['input_type'] = 'Number';
          // Todo: make 'step' configurable for the custom field
          $field['input_attrs']['step'] = $customField['data_type'] === 'Int' ? 1 : 'any';
        }
        // Unserialize filters from url-arg-style string
        if (!empty($customField['filter'])) {
          $filter = $customField['filter'];
          // Also accept a raw APIv4 `where` clause (e.g. copy/pasted from the API Explorer)
          // for filters more complex than a flat list of `field=value` pairs.
          if (str_starts_with($filter, '[')) {
            $where = json_decode($filter, TRUE);
            if (is_array($where)) {
              // Accept either a full list of clauses (`[["field", "op", "value"], ...]`)
              // or a single bare clause (`["field", "op", "value"]`) pasted on its own.
              if (isset($where[0]) && !is_array($where[0])) {
                $where = [$where];
              }
              $field['input_attrs']['where'] = $where;
            }
          }
          else {
            $customGroupFilters = explode('&', $filter);
            foreach ($customGroupFilters as $filterPart) {
              if (str_contains($filterPart, '=')) {
                [$filterKey, $filterValue] = explode('=', $filterPart, 2);
                // Convert legacy ContactRef filter to EntityRef format
                if ($customField['data_type'] === 'ContactReference') {
                  $filterKey = $filterKey === 'group' ? 'groups' : $filterKey;
                  if ($filterKey === 'action') {
                    continue;
                  }
                }
                // A comma-separated value means "match any of these" - pass as an array so the
                // query builder can use IN/CONTAINS instead of a literal (and always-failing) match.
                $field['input_attrs']['filter'][$filterKey] = str_contains($filterValue, ',') ? explode(',', $filterValue) : $filterValue;
              }
            }
          }
        }
        // Re-use options from address entity
        if ($customField['data_type'] === 'StateProvince' || $customField['data_type'] === 'Country') {
          $addressFieldName = \CRM_Utils_String::convertStringToSnakeCase($customField['data_type']) . '_id';
          $addressField = \Civi::entity('Address')->getField($addressFieldName);
          $field['pseudoconstant'] = $addressField['pseudoconstant'];
        }
        if ($customField['data_type'] === 'Currency') {
          $field['pseudoconstant'] = [
            'option_group_name' => 'currencies_enabled',
          ];
        }
        // Set FK for EntityRef, ContactRef & File fields
        $fkEntity = \CRM_Core_BAO_CustomField::getFkEntity($customField);
        if ($fkEntity) {
          $onDelete = empty($customField['fk_entity_on_delete']) ? 'SET NULL' : strtoupper(str_replace('_', ' ', $customField['fk_entity_on_delete']));
          $field['entity_reference'] = [
            'entity' => $fkEntity,
            'key' => $fkEntity === 'Currency' ? 'name' : 'id',
            'on_delete' => $onDelete,
          ];
        }
        // A custom placeholder (from `attributes`) reaches the legacy QuickForm widget for free
        // (parsed generically at the top of addQuickFormElement()) - do the same here for APIv4/Afform.
        if ($customField['data_type'] === 'EntityReference' && !empty($customField['attributes'])) {
          $placeholder = \CRM_Core_BAO_CustomField::attributesFromString($customField['attributes'])['placeholder'] ?? NULL;
          if ($placeholder) {
            $field['input_attrs']['placeholder'] = $placeholder;
          }
        }
        if ($customField['option_group_id']) {
          // Options for Select, Radio, Checkbox
          $field['pseudoconstant'] = [
            'option_group_name' => \CRM_Core_BAO_OptionGroup::getNameById($customField['option_group_id']),
          ];
          // Autocomplete-select
          if ($field['input_type'] === 'EntityRef') {
            $field['entity_reference'] = [
              'entity' => 'OptionValue',
              'key' => 'value',
            ];
            $field['input_attrs']['filter']['option_group_id'] = $customField['option_group_id'];
            // Retain option list but don't prefetch since the widget is autocomplete
            $field['pseudoconstant']['prefetch'] = 'disabled';
          }
        }
        // Control field
        if (isset($customField['control_field'])) {
          $field['input_attrs']['control_field'] = $customField['control_field'];
        }
        $customFields[$fieldName] = $field;
      }
    }
    return $customFields;
  }

}
