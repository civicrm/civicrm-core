<?php

namespace Civi\Api4\Action\Afform;

use Civi\Afform\Event\AfformEntitySortEvent;
use Civi\Afform\Event\AfformPrefillEvent;
use Civi\Afform\Event\AfformSubmitEvent;
use Civi\Afform\Event\AfformSubmittedEvent;
use Civi\Afform\FormDataModel;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\AfformSubmission;
use Civi\Api4\File;
use Civi\Api4\Generic\BasicGetAction;
use Civi\Api4\Generic\Result;
use Civi\Api4\Utils\CoreUtil;
use CRM_Afform_ExtensionUtil as E;

/**
 * Shared functionality for form submission pre & post processing.
 * @package Civi\Api4\Action\Afform
 *
 * @method $this setFillMode(string $fillMode) Set entity/form fill mode.
 * @method string getFillMode()
 */
abstract class AbstractProcessor extends \Civi\Api4\Generic\AbstractAction {

  /**
   * Relative-date values in conditionals: "@now"/"@now±N" (days from today) and "@field:[token]"/"@field:[token]±N"
   * (days from another date field). The path may be empty if the admin chose "relative to another field" but no field.
   */
  private const RELATIVE_DATE_NOW = '/^@now([+-]\d+)?$/';
  private const RELATIVE_DATE_FIELD = '/^@field:(\[[^\]]*\])?([+-]\d+)?$/';

  /**
   * Form name
   * @var string
   * @required
   */
  protected $name;

  /**
   * Arguments present when loading the form
   * @var array
   */
  protected $args = [];

  /**
   * Mode indicates what is being prefilled.
   *
   * Either the entire form, or a specific entity, or a join for an entity.
   *
   * @var string
   * @options form,entity,join
   */
  protected $fillMode = 'form';

  /**
   * @var array
   */
  protected $_afform;

  /**
   * Contact id resolved by getSubmitterContactID(), or FALSE before it has been resolved.
   *
   * @var int|null|false
   */
  private $_submitterContactId = FALSE;

  /**
   * @var \Civi\Afform\FormDataModel
   *   List of entities declared by this form.
   */
  protected $_formDataModel;

  /**
   * Ids of each autoloaded entity.
   *
   * Each key in the array corresponds to the name of an entity,
   * and the value is an array of arrays
   * (because of `<af-repeat>` all entities are treated as if they may be multi)
   * E.g. $entityIds['Individual1'] = [['id' => 1, 'joins' => ['Email' => [['id' => 1], ['id' => 2]]];
   *
   * @var array
   */
  protected $_entityIds = [];

  /**
   * Action taken ('create' or 'update') for each saved entity and join.
   *
   * @var array
   */
  protected $_entityActions = [];

  /**
   * Ids of contacts identified by a dedupe rule instead of by the submitter.
   *
   * @var int[]
   */
  protected $_dedupeMatchedContactIds = [];

  /**
   * Values of each entity that is submitted on the form.
   * Eg. $entityValues['Contribution1'][0]['fields']['field1' => 1, 'field2' => 2]
   *
   * @var array
   */
  protected $_entityValues = [];

  /**
   * Values for the submission tokens.
   * Eg. $entityValues['FormProcessor_MyFormProcessor'][0]['input.first_name' => 'john', 'action.create_contact.id' => 2]
   *
   * @var array
   */
  protected $_submissionTokenValues = [];

  /**
   * Record that a contact was identified by a dedupe rule.
   */
  public function addDedupeMatchedContactId(int $contactId): void {
    $this->_dedupeMatchedContactIds[] = $contactId;
  }

  /**
   * A dedupe match shows that the submitter knows the matching values, not that they are this contact.
   */
  public function isDedupeMatchedContact(int $contactId): bool {
    return in_array($contactId, $this->_dedupeMatchedContactIds, TRUE);
  }

  /**
   * Get the submitted values from all the entities on the form
   *
   * @return array
   */
  public function getSubmittedValues() {
    return $this->_entityValues;
  }

  protected array $_response = [];

  /**
   * Records of each form entity as the 'civi.afform.submit' listeners left them
   *
   * @var array[]
   */
  protected array $_submittedRecords = [];

  /**
   * Line items gathered from entities on the form - for payment processing
   *
   * @var array[]
   */
  protected array $_lineItems = [];

  /**
   * @param \Civi\Api4\Generic\Result $result
   * @throws \CRM_Core_Exception
   */
  public function _run(Result $result) {
    $this->_afform = civicrm_api4('Afform', 'get', [
      'select' => ['*', 'submit_currently_open', 'submit_limit_per_user', 'user_submission_count'],
      'where' => [['name', '=', $this->name]],
    ])->first();
    // Either the form doesn't exist or user lacks permission
    if (!$this->_afform) {
      throw new UnauthorizedException(E::ts('You do not have permission to submit this form'), ['show_detailed_error' => TRUE]);
    }
    if (empty($this->_afform['submit_currently_open'])) {
      if (!empty($this->_afform['submit_limit_per_user']) && (($this->_afform['user_submission_count'] ?? 0) >= $this->_afform['submit_limit_per_user'])) {
        throw new UnauthorizedException(E::ts('You have reached the maximum number of submissions for this form.'));
      }
      throw new UnauthorizedException(E::ts('This form is not currently open for submissions.'), ['show_detailed_error' => TRUE]);
    }

    // Set args based on extra data in authx bearer token. E.g. a link to the form could contain a case id when the link
    // is send by email from the manage case screen.
    $session = \CRM_Core_Session::singleton();
    $authx = $session->get('authx');
    if ($authx && isset($authx['jwt']['afformArgs'])) {
      // It could be that afformArgs is stdClass
      // so this way we convert it to an array.
      $afformOptions = json_decode(json_encode($authx['jwt']['afformArgs']), TRUE);
      if (is_array($afformOptions)) {
        foreach ($afformOptions as $afformOption => $afformOptionValue) {
          $this->args[$afformOption] = $afformOptionValue;
        }
      }
    }

    $this->_formDataModel = new FormDataModel($this->_afform['layout']);
    $this->loadEntities();
    // TODO: use _response more consistently
    $result->exchangeArray($this->processForm());
  }

  /**
   * Id of the stored submission being completed, if this is not a fresh submission.
   *
   * @return int|null
   */
  protected function getSubmissionId() {
    return $this->args['sid'] ?? NULL;
  }

  /**
   * Contact id that this form is being filled in on behalf of.
   *
   * Normally the logged-in user, but a stored submission is completed by someone else -
   * an admin processing a form held back for manual processing, or the anonymous request
   * behind an email-verification link. The values in it belong to the contact who
   * submitted it, so resolving to whoever is processing it writes their answers onto the
   * wrong contact.
   *
   * The lookup inherits this action's permission setting, so an untrusted request cannot
   * act as another contact by passing their submission id.
   *
   * @return int|null
   */
  public function getSubmitterContactID(): ?int {
    if ($this->_submitterContactId === FALSE) {
      $submissionId = $this->getSubmissionId();
      if (!$submissionId) {
        $this->_submitterContactId = \CRM_Core_Session::getLoggedInContactID() ?: NULL;
      }
      else {
        $submission = AfformSubmission::get($this->getCheckPermissions())
          ->addSelect('contact_id')
          ->addWhere('id', '=', $submissionId)
          ->addWhere('afform_name', '=', $this->name)
          ->execute()->first();
        // Falling back to the current user here would write the submitted values onto
        // whoever is processing the form, so refuse rather than act as the wrong contact
        if (!$submission) {
          throw new UnauthorizedException(E::ts('Submission %1 is not available to process.', [1 => $submissionId]));
        }
        // An anonymous submission has no contact, so nothing is autofilled
        $this->_submitterContactId = $submission['contact_id'] ?: NULL;
      }
    }
    return $this->_submitterContactId;
  }

  /**
   * Load all entities
   */
  protected function loadEntities() {
    // When loading a single join for an entity, only that entity needs to be processed
    if ($this->fillMode === 'join') {
      $entityNames = array_keys(array_intersect_key($this->args, $this->_formDataModel->getEntities()));
    }
    // When loading the whole form, process every entity in order of dependencies.
    // also when filling a single entity from an autocomplete, as that may affect other entities.
    else {
      $sortEvent = new AfformEntitySortEvent($this->_afform, $this->_formDataModel, $this);
      \Civi::dispatcher()->dispatch('civi.afform.sort.prefill', $sortEvent);
      $entityNames = $sortEvent->getSorted();
    }

    foreach ($entityNames as $entityName) {
      $ids = (array) ($this->args[$entityName] ?? []);

      $entity = $this->_formDataModel->getEntity($entityName);
      if (!$entity['type']) {
        // E.g. the 'extra' entity.
        continue;
      }
      $this->_entityIds[$entityName] = [];
      $idField = CoreUtil::getIdFieldName($entity['type']);

      foreach ($ids as $num => $id) {
        // Url args may be scalar - convert to array format
        if (is_scalar($id)) {
          $ids[$num] = [$idField => $id];
        }
      }
      if ($ids) {
        // Load entity join via autocomplete e.g. Address.id
        if ($this->fillMode === 'join') {
          $this->loadJoin($entity, $ids);
        }
        // Load entity via url arg or autocomplete input
        else {
          $matchField = self::getNestedKey($ids) ?: $idField;
          $matchFieldDefn = $this->_formDataModel->getField($entity['type'], $matchField, 'create');
          $autofillMode = $matchFieldDefn['input_attrs']['autofill'] ?? NULL;
          // If 'update' (or 'create' in special cases like 'template_id') is allowed, load entity.
          if (!empty($entity['actions'][$autofillMode])) {
            if (!empty($entity['url-autofill'])) {
              $this->loadEntity($entity, $ids, $autofillMode);
            }
            elseif (isset($entity['fields'][$matchField])) {
              // Without url-autofill, an id may only come from the field, so it must be one the field offers
              $this->loadEntity($entity, $this->filterByAutocomplete($entity['type'], $entity['name'], $ids, $matchField), $autofillMode);
            }
          }
        }
      }
      $this->_entityValues[$entityName] ??= [];
      $event = new AfformPrefillEvent($this->_afform, $this->_formDataModel, $this, $entity['type'], $entityName, $this->_entityIds, $this->_entityValues[$entityName]);
      \Civi::dispatcher()->dispatch('civi.afform.prefill', $event);
      if ($event->getRecords()) {
        $this->_entityValues[$entityName] = $event->getRecords();
      }
      else {
        unset($this->_entityValues[$entityName]);
      }
    }
  }

  /**
   * Unload a certain entity.
   *
   * @param array $entity
   * @return void
   */
  public function unloadEntity(array $entity) {
    unset($this->_entityIds[$entity['name']]);
    unset($this->_entityValues[$entity['name']]);
    unset($this->_submissionTokenValues[$entity['name']]);
  }

  /**
   * Fetch all data needed to display a given entity on this form
   *
   * @param array $entity
   *   Afform entity definition
   * @param array[] $values
   *   Array of value arrays. Each must be the primary key, e.g.
   *   ```
   *   [
   *     ['id' => 123],
   *     ['id' => 456],
   *   ]
   *   ```
   *   In theory we could include other stuff in the values, but it's not currently supported.
   * @param string $mode
   *   'update' or 'create' ('create' is only used in special cases like `Event.template_id`)
   */
  public function loadEntity(array $entity, array $values, string $mode = 'update'): void {
    // Backward-compat, prior to 5.78 $values was an array of ids
    if (isset($values[0]) && is_scalar($values[0])) {
      \CRM_Core_Error::deprecatedWarning("Afform.loadEntity should be called with an array of values (array of ids was provided for {$entity['type']})");
      $idField = CoreUtil::getIdFieldName($entity['type']);
      foreach ($values as $key => $value) {
        $values[$key] = [$idField => $value];
      }
    }

    // Limit number of records based on af-repeat settings
    // If 'min' is set then it is repeatable, and max will either be a number or NULL for unlimited.
    if (isset($entity['min'], $entity['max'])) {
      $values = array_slice($values, 0, $entity['max'], TRUE);
    }
    $matchField = self::getNestedKey($values);
    if (!$matchField) {
      return;
    }
    $keys = array_combine(array_keys($values), array_column($values, $matchField));
    // In create mode, use id as the key
    $keyField = $mode === 'create' ? CoreUtil::getIdFieldName($entity['name']) : $matchField;

    if ($keys && !empty($entity['fields'][$keyField]['defn']['saved_search'])) {
      $keys = $this->validateBySavedSearch($entity['name'], $entity['type'], $keys, $matchField);
    }
    if (!$keys) {
      return;
    }
    $result = $this->apiGet($entity['name'], $entity['type'], $entity['fields'], $keyField, [
      'where' => [[$keyField, 'IN', $keys]],
    ]);
    $idField = CoreUtil::getIdFieldName($entity['type']);
    foreach ($keys as $index => $key) {
      $entityId = $result[$key][$idField] ?? NULL;
      // In create mode, swap id with matchField
      if ($mode === 'create') {
        if (isset($result[$key][$idField])) {
          $result[$key][$matchField] = $result[$key][$idField];
          unset($result[$key][$idField]);
        }
      }
      else {
        $this->_entityIds[$entity['name']][$index] = [
          $idField => $entityId,
          'joins' => [],
        ];
      }
      if (!empty($result[$key])) {
        $data = ['fields' => $result[$key]];
        foreach ($entity['joins'] ?? [] as $joinEntity => $join) {
          $joinAllowedAction = self::getJoinAllowedAction($entity, $joinEntity);
          if ($joinAllowedAction['update']) {
            $data['joins'][$joinEntity] = $this->loadJoins($joinEntity, $entity, $entityId, $index);
          }
        }
        $this->_entityValues[$entity['name']][$index] = $data;
      }
    }
  }

  /**
   * Finds all joins after loading an entity.
   */
  public function loadJoins(string $joinEntity, array $afEntity, $entityId, $index): array {
    $joinIdField = CoreUtil::getIdFieldName($joinEntity);
    $join = $afEntity['joins'][$joinEntity];
    $multipleLocationBlocks = is_array($join['data']['location_type_id'] ?? NULL);
    // As many records as a submission saves: `max` (0 for unlimited) when repeating, else one per af-join element
    $limit = isset($join['af-repeat']) ? ($join['max'] ?? 0) : $join['#count'];
    // Remove limit when handling multiple location blocks
    if ($multipleLocationBlocks) {
      $limit = 0;
    }
    $where = self::getJoinWhereClause($this->_formDataModel, $afEntity['name'], $joinEntity, $entityId);
    if ($where) {
      $joinResult = $this->getJoinResult($afEntity, $joinEntity, $join, $where, $limit);
    }
    else {
      $joinResult = [];
    }
    // Sort into multiple location blocks
    if ($multipleLocationBlocks) {
      $items = array_column($joinResult, NULL, 'location_type_id');
      $joinResult = [];
      foreach ($join['data']['location_type_id'] as $locationType) {
        $joinResult[] = $items[$locationType] ?? NULL;
      }
    }
    $this->_entityIds[$afEntity['name']][$index]['joins'][$joinEntity] = \CRM_Utils_Array::filterColumns($joinResult, [$joinIdField]);
    return array_values($joinResult);
  }

  /**
   * Directly loads a join entity e.g. from an autocomplete field in the join block.
   */
  private function loadJoin(array $afEntity, array $values): void {
    foreach ($values as $entityIndex => $value) {
      foreach ($value['joins'] as $joinEntity => $joins) {
        $joinIdField = CoreUtil::getIdFieldName($joinEntity);
        $joinInfo = $afEntity['joins'][$joinEntity] ?? [];
        foreach ($joins as $joinIndex => $join) {
          foreach ($join as $fieldName => $fieldValue) {
            // Only "existing entity" fields may be used to look up a record
            $fieldDefn = $this->_formDataModel->getField($joinEntity, $fieldName, 'create');
            if (!empty($joinInfo['fields'][$fieldName]) && !empty($fieldDefn['input_attrs']['autofill']) &&
              $this->filterByAutocomplete($joinEntity, $afEntity['name'] . '+' . $joinEntity, [[$fieldName => $fieldValue]], $fieldName)
            ) {
              $where = [[$fieldName, '=', $fieldValue]];
              $joinResult = \CRM_Utils_Array::first($this->getJoinResult($afEntity, $joinEntity, $joinInfo, $where, 1));
              if ($joinResult) {
                $this->_entityIds[$afEntity['name']][$entityIndex]['joins'][$joinEntity][$joinIndex][$joinIdField] = $joinResult[$joinIdField];
                $this->_entityValues[$afEntity['name']][$entityIndex]['joins'][$joinEntity][$joinIndex] = $joinResult;
              }
            }
          }
        }
      }
    }
  }

  public function getJoinResult(array $afEntity, string $joinEntity, array $join, array $where, int $limit): array {
    $joinIdField = CoreUtil::getIdFieldName($joinEntity);
    $joinResult = $this->apiGet($afEntity['name'], $joinEntity, $join['fields'] + ($join['data'] ?? []), $joinIdField, [
      'where' => $where,
      'limit' => $limit,
      'orderBy' => self::getEntityField($joinEntity, 'is_primary') ? ['is_primary' => 'DESC'] : [],
    ]);
    // Validate autocomplete fields
    if ($joinResult && !empty($join['fields'][$joinIdField]['defn']['saved_search'])) {
      $keys = array_combine(array_keys($joinResult), array_column($joinResult, $joinIdField));
      $keys = $this->validateBySavedSearch($afEntity['name'] . '+' . $joinEntity, $joinEntity, $keys, $joinIdField);
      $joinResult = array_intersect_key($joinResult, $keys);
    }
    return $joinResult;
  }

  /**
   * Delegated by loadEntity to call API.get and fill in additional info
   *
   * @param string $afEntityName
   *   e.g. Individual1
   * @param string $apiEntityName
   *   Not necessarily the api of the afEntity, in the case of joins it will be different.
   * @param array $entityFields
   * @param string $keyField
   * @param array $params
   * @return array
   */
  private function apiGet($afEntityName, $apiEntityName, $entityFields, string $keyField, $params) {
    $api4 = $this->_formDataModel->getSecureApi4($afEntityName);
    $idField = CoreUtil::getIdFieldName($apiEntityName);
    // Ensure 'id' is selected
    $params['select'] = array_unique(array_merge([$idField], array_keys($entityFields)));
    $result = (array) $api4($apiEntityName, 'get', $params)->indexBy($keyField);
    // Fill additional info about file fields
    $fileFields = $this->getFileFields($apiEntityName, $entityFields);
    foreach ($fileFields as $fieldName => $fieldDefn) {
      foreach ($result as &$item) {
        if (!empty($item[$fieldName])) {
          $fileInfo = $this->getFileInfo($item[$fieldName], $afEntityName);
          $item[$fieldName] = $fileInfo;
        }
      }
    }
    return $result;
  }

  protected function getFileInfo(int $fileId, string $afEntityName):? array {
    $select = ['id', 'file_name', 'icon'];
    if ($this->canViewFileAttachments($afEntityName)) {
      $select[] = 'url';
    }
    return File::get(FALSE)
      ->setSelect($select)
      ->addWhere('id', '=', $fileId)
      ->execute()->first();
  }

  private function canViewFileAttachments(string $afEntityName): bool {
    $afEntity = $this->_formDataModel->getEntity($afEntityName);
    return ($afEntity['security'] === 'FBAC' || \CRM_Core_Permission::check('access uploaded files'));
  }

  protected static function getFileFields(?string $entityName, array $entityFields): array {
    if (!$entityFields || !$entityName) {
      return [];
    }
    return civicrm_api4($entityName, 'getFields', [
      'checkPermissions' => FALSE,
      'action' => 'create',
      'select' => ['name'],
      'where' => [['name', 'IN', array_keys($entityFields)], ['fk_entity', '=', 'File']],
    ])->column('name', 'name');
  }

  /**
   * Keep only the values whose $matchField the form field's autocomplete offers to the current user.
   */
  private function filterByAutocomplete(string $apiEntity, string $afEntityName, array $values, string $matchField): array {
    $ids = array_filter(array_column($values, $matchField), 'is_scalar');
    if (!$ids) {
      return [];
    }
    $offered = (array) civicrm_api4($apiEntity, 'autocomplete', [
      'ids' => array_values($ids),
      'formName' => 'afform:' . $this->name,
      'fieldName' => $afEntityName . ':' . $matchField,
    ])->column('id');
    return array_filter($values, fn($value) => in_array($value[$matchField] ?? NULL, $offered));
  }

  /**
   * Validate that given id(s) are actually returned by the Autocomplete API
   *
   * @param string $afEntityName
   * @param string $apiEntity
   * @param array $ids
   * @param string $matchField
   * @return array
   * @throws \CRM_Core_Exception
   */
  private function validateBySavedSearch(string $afEntityName, string $apiEntity, array $ids, string $matchField) {
    $fetched = civicrm_api4($apiEntity, 'autocomplete', [
      'ids' => $ids,
      'formName' => 'afform:' . $this->name,
      'fieldName' => $afEntityName . ':' . $matchField,
    ])->indexBy($matchField);
    $validIds = [];
    // Preserve keys
    foreach ($ids as $index => $id) {
      if (isset($fetched[$id])) {
        $validIds[$index] = $id;
      }
    }
    return $validIds;
  }

  /**
   * @return array
   */
  abstract protected function processForm();

  /**
   * Gets the clause for looking up join entities, or NULL if not available.
   *
   * Joins can come in two styles:
   *  - Forward FK e.g. Event.loc_block_id => LocBlock
   *  - Reverse FK e.g. Contact <= Email.contact_id
   *
   * @param \Civi\Afform\FormDataModel $formDataModel
   * @param string $mainEntityName
   * @param string $joinEntityType
   * @param int|string $mainEntityId
   * @return array[]
   * @throws \CRM_Core_Exception
   */
  protected static function getJoinWhereClause(FormDataModel $formDataModel, string $mainEntityName, string $joinEntityType, $mainEntityId): ?array {
    $entity = $formDataModel->getEntity($mainEntityName);
    $mainEntityType = CoreUtil::resolveFacade($entity['type']);
    $params = [];

    // Forward FK e.g. Event.loc_block_id => LocBlock
    $forwardFkField = self::getFkField($mainEntityType, $joinEntityType);
    if ($forwardFkField) {
      $joinIdField = $forwardFkField['fk_column'];
      $mainEntityJoinValue = civicrm_api4($mainEntityType, 'get', [
        'checkPermissions' => FALSE,
        'where' => [['id', '=', $mainEntityId]],
        'select' => [$forwardFkField['name']],
      ])->first();
      if (!empty($mainEntityJoinValue[$forwardFkField['name']])) {
        $params[] = [$joinIdField, '=', $mainEntityJoinValue[$forwardFkField['name']] ?? 0];
        return $params;
      }
      return NULL;
    }

    // Reverse FK e.g. Contact <= Email.contact_id
    // Add data as clauses e.g. `is_primary: true`
    foreach ($entity['joins'][$joinEntityType]['data'] ?? [] as $key => $val) {
      $op = is_array($val) ? 'IN' : '=';
      $params[] = [$key, $op, $val];
    }

    $reverseFkField = self::getFkField($joinEntityType, $mainEntityType);
    if ($reverseFkField) {
      $params[] = [$reverseFkField['name'], '=', $mainEntityId];
      // Handle dynamic foreign keys e.g. `entity_table` + `entity_id`
      if (!empty($reverseFkField['dfk_entities'])) {
        $params[] = [$reverseFkField['input_attrs']['control_field'], '=', array_search($mainEntityType, $reverseFkField['dfk_entities'])];
      }
    }
    return $params;
  }

  protected static function getFkField($mainEntity, $otherEntity): ?array {
    // A facade (e.g. Individual) can be referenced by FKs to its parent (e.g. Contact)
    $fkEntities = array_unique([$otherEntity, CoreUtil::resolveFacade($otherEntity)]);
    foreach (self::getEntityFields($mainEntity) as $field) {
      if ($field['type'] === 'Field' && empty($field['custom_field_id']) &&
        (in_array($field['fk_entity'], $fkEntities, TRUE) || array_intersect($fkEntities, $field['dfk_entities'] ?? []))
      ) {
        return $field;
      }
    }
    return NULL;
  }

  /**
   * Get field definition for a given entity
   *
   * @param string $entityName
   * @param string $fieldName
   * @return array|null
   * @throws \CRM_Core_Exception
   */
  public static function getEntityField(string $entityName, string $fieldName) {
    return self::getEntityFields($entityName)[$fieldName] ?? NULL;
  }

  /**
   * Get all fields for a given entity
   *
   * @param string $entityName
   * @return array
   * @throws \CRM_Core_Exception
   */
  public static function getEntityFields(string $entityName): array {
    \Civi::$statics[__CLASS__][__FUNCTION__][$entityName] ??= (array) civicrm_api4($entityName, 'getFields', [
      'checkPermissions' => FALSE,
      'action' => 'create',
    ])->indexBy('name');
    return \Civi::$statics[__CLASS__][__FUNCTION__][$entityName];
  }

  /**
   * @return array
   */
  public function getArgs():array {
    return $this->args;
  }

  /**
   * @param array $args
   * @return $this
   */
  public function setArgs(array $args) {
    $this->args = $args;
    return $this;
  }

  /**
   * @return string
   */
  public function getName(): ?string {
    return $this->name;
  }

  /**
   * @param string $name
   * @return $this
   */
  public function setName(string $name) {
    $this->name = $name;
    return $this;
  }

  /**
   * Replace Entity reference fields with the id of the referenced entity.
   * @param string $entityName
   * @param $records
   */
  protected function replaceReferences($entityName, $records) {
    $entityNames = array_diff(array_keys($this->_entityIds), [$entityName]);
    $entityType = $this->_formDataModel->getEntity($entityName)['type'];
    foreach ($records as $key => $record) {
      foreach ($record['fields'] as $field => $value) {
        if (array_intersect($entityNames, (array) $value) && $this->getEntityField($entityType, $field)['input_type'] === 'EntityRef') {
          if (is_array($value)) {
            foreach ($value as $val) {
              if (in_array($val, $entityNames, TRUE)) {
                $refIds = array_filter(array_column($this->_entityIds[$val], 'id'));
                // replace the reference element in the field value array with found id(s)
                $refPosition = array_search($val, $records[$key]['fields'][$field]);
                array_splice($records[$key]['fields'][$field], $refPosition, 1, $refIds);
              }
            }
          }
          else {
            $records[$key]['fields'][$field] = $this->_entityIds[$value][0]['id'] ?? NULL;
          }
        }
      }
    }
    return $records;
  }

  /**
   * Replace relative date filter values (e.g. "this.day") submitted for Date/Timestamp
   * fields with the absolute date they represent.
   *
   * Afform fields such as a Hidden field with an `afform_default` can carry a relative
   * date filter value through to submission; the entity's create action expects an
   * absolute date.
   *
   * @param string $entityType
   * @param array $records
   * @return array
   */
  protected function replaceRelativeDates(string $entityType, array $records): array {
    foreach ($records as $key => $record) {
      foreach ($record['fields'] as $field => $value) {
        if (!is_string($value) || !array_key_exists($value, (array) \CRM_Core_OptionGroup::values('relative_date_filters'))) {
          continue;
        }
        $dataType = $this->getEntityField($entityType, $field)['data_type'] ?? NULL;
        if (in_array($dataType, ['Date', 'Timestamp'], TRUE)) {
          // Open-ended filters (e.g. "earlier.day") have no 'from', only a 'to' - fall
          // back to it rather than overwriting the field with an empty value.
          [$from, $to] = \CRM_Utils_Date::getFromTo($value);
          if ($from || $to) {
            $records[$key]['fields'][$field] = $from ?: $to;
          }
        }
      }
    }
    return $records;
  }

  /**
   * @param array $records
   * @param string $entityName
   */
  protected function fillIdFields(array &$records, string $entityName): void {
    foreach ($records as $index => &$record) {
      if (empty($record['fields']['id']) && !empty($this->_entityIds[$entityName][$index]['id'])) {
        $record['fields']['id'] = $this->_entityIds[$entityName][$index]['id'];
      }
    }
  }

  /**
   * Recursively add entity IDs to the values.
   */
  protected function combineValuesAndIds($values, $ids, $isJoin = FALSE) {
    $combined = [];
    $values += array_fill_keys(array_keys($ids), []);
    foreach ($values as $name => $value) {
      foreach ($value as $idx => $val) {
        $idData = $ids[$name][$idx] ?? [];
        if (!$isJoin) {
          $idData['joins'] = $this->combineValuesAndIds($val['joins'] ?? [], $idData['joins'] ?? [], TRUE);
        }
        // $item = array_merge($isJoin ? $val : ($val['fields'] ?? []), $idData);
        if (is_array($val) || empty($val)) {
          $item = array_merge(($val ?? []), $idData);
          $combined[$name][$idx] = $item;
        }
        else {
          $combined[$name][$idx] = $val;
        }
      }
    }
    return $combined;
  }

  /**
   * Preprocess submitted values
   */
  public function preprocessSubmittedValues(array $submittedValues) {
    $entityValues = [];
    foreach ($this->_formDataModel->getEntities() as $entityName => $entity) {
      $entityValues[$entityName] = [];
      // Gather submitted field values from $values['fields'] and sub-entities from $values['joins']
      $submittableFields = $this->getSubmittableFields($entity['fields']);
      $fileFields = $this->getFileFields($entity['type'], $submittableFields);
      $records = $submittedValues[$entityName] ?? [];
      // "extra" is not a real entity so it needs to be reshaped to pass the `!is_array` so we can validate required fields.
      if (!$entity['type']) {
        $records = [$records];
      }
      foreach ($records as $recordIndex => $values) {
        if (!is_array($values)) {
          // For "extra" we might have $values['fields'] if we added any extra fields.
          // But, if we have eg. recaptcha we will have $values['recaptcha2'] and might
          //   not have $values['fields']. The below code **requires** $values['fields']
          //   and must be run to pass the extra field values through to submit etc.
          continue;
        }
        // Use default values from DisplayOnly fields + submittable fields on the form.
        // Hidden field defaults are appended last so they only fill fields the
        // client omitted (submitted values take precedence over them).
        $values['fields'] = $this->getForcedDefaultValues($entity['fields']) +
          array_intersect_key($values['fields'] ?? [], $submittableFields) +
          $this->getHiddenDefaultValues($entity['fields']);
        // Pass through per-slot "extra" field values (from a repeating fieldset only).
        // These do not correspond to entity fields, so they are not schema-filtered;
        // they travel alongside 'fields' for submit subscribers to read from
        // $record['extras']. processGenericEntity only touches $record['fields'],
        // so extras sit harmlessly beside it and need not be stripped.
        if (empty($entity['af-repeat']) || !isset($values['extras']) || !is_array($values['extras'])) {
          unset($values['extras']);
        }
        // Special handling for file fields
        $formDefaults = $this->getForcedDefaultValues($entity['fields']) + $this->getHiddenDefaultValues($entity['fields']);
        $recordId = $entity['type'] ? ($values['fields'][CoreUtil::getIdFieldName($entity['type'])] ?? NULL) : NULL;
        foreach ($fileFields as $fileFieldName) {
          $assertKnownFileId = fn($fileId) => $this->assertKnownFileId($fileId, $entityName, $entity['type'], $recordId, $fileFieldName, $formDefaults[$fileFieldName] ?? NULL);
          if (!empty($values['fields'][$fileFieldName]) && is_scalar($values['fields'][$fileFieldName])) {
            $assertKnownFileId($values['fields'][$fileFieldName]);
          }
          if (isset($values['fields'][$fileFieldName]) && is_array($values['fields'][$fileFieldName])) {
            // Keep file id
            if (isset($values['fields'][$fileFieldName]['id'])) {
              $assertKnownFileId($values['fields'][$fileFieldName]['id']);
              $values['fields'][$fileFieldName] = $values['fields'][$fileFieldName]['id'];
            }
            // File was deleted
            elseif (array_key_exists('id', $values['fields'][$fileFieldName])) {
              $values['fields'][$fileFieldName] = '';
            }
          }
        }
        // Only accept joins set on the form
        $values['joins'] = array_intersect_key($values['joins'] ?? [], $entity['joins'] ?? []);
        foreach ($values['joins'] as $joinEntity => &$joinValues) {
          // Only accept values from join fields on the form
          $allowedFields = $this->getAllowedJoinFields($entity['joins'][$joinEntity]);
          $fileFields = $this->getFileFields($joinEntity, $allowedFields);
          // $vals could be NULL when a join is in a repeating group.
          // Then $joinValues[0] = null and $joinValues[1] = array
          $joinValues = array_filter($joinValues, fn($vals) => $vals !== NULL);
          // Enforce the limit set by join[max], or one record per af-join element without af-repeat
          $join = $entity['joins'][$joinEntity];
          $maxRecords = isset($join['af-repeat']) ? ($join['max'] ?? NULL) : $join['#count'];
          $joinValues = array_slice($joinValues, 0, $maxRecords, TRUE);
          foreach ($joinValues as $index => $vals) {
            // As with the main entity, use default values from DisplayOnly fields + values from submittable fields
            $joinValues[$index] = $this->getForcedDefaultValues($entity['joins'][$joinEntity]['fields'] ?? []);
            $joinValues[$index] += array_intersect_key($vals, $allowedFields);
            // Fill in Hidden field defaults the client omitted (does not override submitted values)
            $joinValues[$index] += $this->getHiddenDefaultValues($entity['joins'][$joinEntity]['fields'] ?? []);
            // Unset prefilled file fields
            foreach ($fileFields as $fileFieldName) {
              if (isset($joinValues[$index][$fileFieldName]) && is_array($joinValues[$index][$fileFieldName])) {
                // File was unchanged
                if (isset($joinValues[$index][$fileFieldName]['file_name'])) {
                  unset($joinValues[$index][$fileFieldName]);
                }
                // File was deleted
                elseif (array_key_exists('file_name', $joinValues[$index][$fileFieldName])) {
                  $joinValues[$index][$fileFieldName] = '';
                }
                else {
                  $joinValues[$index][$fileFieldName] = $joinValues[$index][$fileFieldName]['id'] ?? '';
                }
              }
              $idField = CoreUtil::getIdFieldName($joinEntity);
              if (!empty($joinValues[$index][$fileFieldName]) && is_scalar($joinValues[$index][$fileFieldName])) {
                $joinDefaults = $this->getForcedDefaultValues($entity['joins'][$joinEntity]['fields'] ?? []) + $this->getHiddenDefaultValues($entity['joins'][$joinEntity]['fields'] ?? []);
                $this->assertKnownFileId($joinValues[$index][$fileFieldName], $entityName, $joinEntity, $joinValues[$index][$idField] ?? NULL, $fileFieldName, $joinDefaults[$fileFieldName] ?? NULL, $joinEntity);
              }
              // Creating new record, add placeholder value so the file upload will have an id
              if (empty($joinValues[$index][$idField])) {
                $joinValues[$index][$fileFieldName] = '';
              }
            }

            // Merge in pre-set data
            foreach ($entity['joins'][$joinEntity]['data'] ?? [] as $dataKey => $dataVal) {
              // For multiple location blocks, values will be in an array (see FormDataModel::parseFields)
              if (is_array($dataVal) && array_key_exists($index, $dataVal)) {
                $joinValues[$index][$dataKey] = $dataVal[$index];
              }
              else {
                $joinValues[$index][$dataKey] = $dataVal;
              }
            }
          }
        }
        $entityValues[$entityName][] = $values;
      }
      if (!empty($entity['data'])) {
        // If no submitted values but data exists, fill the minimum number of records
        for ($index = 0; $index < $entity['min']; $index++) {
          $entityValues[$entityName][$index] ??= ['fields' => []];
        }
        // Predetermined values override submitted values
        foreach ($entityValues[$entityName] as $index => $vals) {
          $entityValues[$entityName][$index]['fields'] = $entity['data'] + $vals['fields'];
        }
      }
    }

    return $entityValues;
  }

  /**
   * A file id sent by the client is kept only if the file is already in that field or was uploaded by the current user.
   *
   * @param mixed $fileId
   * @param string $entityName
   *   Name of the form entity, e.g. 'Individual1'
   * @param string $apiEntity
   *   Entity that holds the field: the form entity's type, or the join entity
   * @param mixed $recordId
   *   Id of the submitted record, if it exists already
   * @param string $fieldName
   * @param mixed $formDefault
   *   Value the form itself sets for this field
   * @param string|null $joinEntity
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  protected function assertKnownFileId($fileId, string $entityName, string $apiEntity, $recordId, string $fieldName, $formDefault = NULL, ?string $joinEntity = NULL): void {
    $fileIdOf = fn($value) => is_array($value) ? ($value['id'] ?? NULL) : $value;
    $knownIds = [$fileIdOf($formDefault)];
    // Records loaded for this form
    foreach ($this->_entityValues[$entityName] ?? [] as $loaded) {
      $loadedRecords = $joinEntity ? ($loaded['joins'][$joinEntity] ?? []) : [$loaded['fields'] ?? []];
      foreach ($loadedRecords as $loadedRecord) {
        $knownIds[] = $fileIdOf($loadedRecord[$fieldName] ?? NULL);
      }
    }
    $isKnown = function () use (&$knownIds, $fileId) {
      return in_array((string) $fileId, array_map('strval', array_filter($knownIds)), TRUE);
    };
    // A join record vouches for a file only if it was loaded for this form entity:
    // saveJoins() drops the id of any other record and saves a new one instead.
    if ($joinEntity && $recordId) {
      $joinIdField = CoreUtil::getIdFieldName($joinEntity);
      $loadedJoinIds = [];
      foreach ($this->_entityIds[$entityName] ?? [] as $loadedIds) {
        $loadedJoinIds = array_merge($loadedJoinIds, array_column($loadedIds['joins'][$joinEntity] ?? [], $joinIdField));
      }
      if (!in_array((string) $recordId, array_map('strval', $loadedJoinIds), TRUE)) {
        $recordId = NULL;
      }
    }
    if (!$isKnown() && $recordId) {
      $stored = civicrm_api4($apiEntity, 'get', [
        'checkPermissions' => FALSE,
        'select' => [$fieldName],
        'where' => [[CoreUtil::getIdFieldName($apiEntity), '=', $recordId]],
      ])->first();
      $knownIds[] = $fileIdOf($stored[$fieldName] ?? NULL);
    }
    $userId = \CRM_Core_Session::getLoggedInContactID();
    if (!$isKnown() && $userId) {
      // A file the user uploaded, e.g. to a draft of this form
      $knownIds[] = File::get(FALSE)
        ->addSelect('id')
        ->addWhere('id', '=', $fileId)
        ->addWhere('created_id', '=', $userId)
        ->execute()->first()['id'] ?? NULL;
    }
    if (!$isKnown()) {
      throw new UnauthorizedException(E::ts('File %1 is not attached to this record.', [1 => $fileId]));
    }
  }

  /**
   * Filter draft submission values to exclude non-submittable fields (e.g. DisplayOnly).
   */
  public function filterDraftValues(array $submittedValues): array {
    $filtered = [];
    foreach ($this->_formDataModel->getEntities() as $entityName => $entity) {
      if (!isset($submittedValues[$entityName])) {
        continue;
      }
      $allowedFields = $this->getAllowedEntityFields($entity);
      // Form-level "extra" entity is a flat associative array: ['fields' => [...]]
      if (!$entity['type']) {
        if (isset($submittedValues[$entityName]['fields']) && is_array($submittedValues[$entityName]['fields'])) {
          $filtered[$entityName]['fields'] = array_intersect_key($submittedValues[$entityName]['fields'], $allowedFields);
        }
        continue;
      }
      if (!is_array($submittedValues[$entityName])) {
        continue;
      }
      $filtered[$entityName] = [];
      foreach ($submittedValues[$entityName] as $recordIndex => $record) {
        if (!is_array($record)) {
          continue;
        }
        $filteredRecord = [];
        if (isset($record['fields']) && is_array($record['fields'])) {
          $filteredRecord['fields'] = array_intersect_key($record['fields'], $allowedFields);
        }
        if (isset($record['extras']) && is_array($record['extras'])) {
          $filteredRecord['extras'] = $record['extras'];
        }
        if (isset($record['joins']) && is_array($record['joins'])) {
          $filteredRecord['joins'] = [];
          foreach ($entity['joins'] ?? [] as $joinEntity => $joinDefn) {
            if (empty($record['joins'][$joinEntity]) || !is_array($record['joins'][$joinEntity])) {
              continue;
            }
            $allowedJoinFields = $this->getAllowedJoinFields($joinDefn);
            foreach ($record['joins'][$joinEntity] as $joinIndex => $joinRecord) {
              if (is_array($joinRecord)) {
                $filteredRecord['joins'][$joinEntity][$joinIndex] = array_intersect_key($joinRecord, $allowedJoinFields);
              }
            }
          }
        }
        $filtered[$entityName][$recordIndex] = $filteredRecord;
      }
    }
    return $filtered;
  }

  /**
   * Return allowed submittable fields for an entity on the form.
   *
   * @param array $entity
   * @return array
   */
  protected function getAllowedEntityFields(array $entity): array {
    $allowed = $this->getSubmittableFields($entity['fields'] ?? []);
    if (!empty($entity['type'])) {
      $idField = CoreUtil::getIdFieldName($entity['type']);
      $allowed[$idField] = TRUE;
    }
    return $allowed;
  }

  /**
   * Return allowed submittable fields for a joined entity on the form.
   *
   * @param array $joinDefn
   * @return array
   */
  protected function getAllowedJoinFields(array $joinDefn): array {
    $allowed = $this->getSubmittableFields($joinDefn['fields'] ?? []);
    if (!empty($joinDefn['type'])) {
      $idField = CoreUtil::getIdFieldName($joinDefn['type']);
      $allowed[$idField] = TRUE;
    }
    return $allowed;
  }

  /**
   * Return names of submittable fields (not DisplayOnly)
   *
   * TODO: Should filter out conditionally hidden fields too.
   *
   * @param array $fields
   * @return array
   */
  protected function getSubmittableFields(array $fields): array {
    return array_filter($fields, function ($field) {
      $inputType = $field['defn']['input_type'] ?? NULL;
      return $inputType !== 'DisplayOnly';
    });
  }

  /**
   * Get default values from DisplayOnly fields
   *
   * @param array $fields
   * @return array
   */
  protected function getForcedDefaultValues(array $fields): array {
    $values = [];
    foreach ($fields as $field) {
      $inputType = $field['defn']['input_type'] ?? NULL;
      if ($inputType === 'DisplayOnly' && isset($field['defn']['afform_default'])) {
        $values[$field['name']] = $field['defn']['afform_default'];
      }
    }
    return $values;
  }

  /**
   * Get default values from Hidden fields
   *
   * @param array $fields
   * @return array
   */
  protected function getHiddenDefaultValues(array $fields): array {
    $values = [];
    foreach ($fields as $field) {
      $inputType = $field['defn']['input_type'] ?? NULL;
      if ($inputType === 'Hidden' && isset($field['defn']['afform_default'])) {
        $values[$field['name']] = $field['defn']['afform_default'];
      }
    }
    return $values;
  }

  /**
   * Process form data
   */
  public function processFormData(array $entityValues) {
    $sortEvent = new AfformEntitySortEvent($this->_afform, $this->_formDataModel, $this, $entityValues);
    \Civi::dispatcher()->dispatch('civi.afform.sort.submit', $sortEvent);
    $sortedEntityNames = $sortEvent->getSorted();

    foreach ($sortedEntityNames as $entityName) {
      $entityType = $this->_formDataModel->getEntity($entityName)['type'];
      $records = $this->replaceReferences($entityName, $entityValues[$entityName]);
      $records = $this->replaceRelativeDates($entityType, $records);
      $this->fillIdFields($records, $entityName);
      $event = new AfformSubmitEvent($this->_afform, $this->_formDataModel, $this, $records, $entityType, $entityName, $this->_entityIds, $this->_entityActions);
      try {
        \Civi::dispatcher()->dispatch('civi.afform.submit', $event);
        $this->_submittedRecords[$entityName] = $event->records;
      }
      catch (\Throwable $e) {
        \Civi::log('afform')->error('Afform: ' . $event->getAfform()['name'] . ': civi.afform.submit crashed with error: ' . $e->getMessage());
        throw $e;
      }
    }
  }

  /**
   * Dispatch 'civi.afform.submitted' once the saved records are committed.
   * Inside an enclosing transaction that is on its commit, too late to add response items.
   */
  protected function dispatchSubmitted(): void {
    $event = new AfformSubmittedEvent($this->_afform, $this->_formDataModel, $this, $this->_entityIds, $this->_submittedRecords);
    $dispatch = fn() => \Civi::dispatcher()->dispatch('civi.afform.submitted', $event);
    if (\CRM_Core_Transaction::isActive()) {
      \CRM_Core_Transaction::addCallback(\CRM_Core_Transaction::PHASE_POST_COMMIT, $dispatch);
    }
    else {
      $dispatch();
    }
  }

  /**
   * Given a nested array like `[0 => ['id' => 123]]`,
   * this returns the first key from the inner array, e.g. `'id'`.
   * @param array $values
   * @return int|string|null
   */
  protected static function getNestedKey(array $values) {
    $firstValue = \CRM_Utils_Array::first(array_filter($values));
    return is_array($firstValue) && $firstValue ? array_keys($firstValue)[0] : NULL;
  }

  /**
   * Set a key in the api response
   *
   * Note: key should be recognised by the afForm controller
   * expected keys are:
   *   token, redirect, message
   *
   * @param string $key
   * @param mixed $value
   */
  public function setResponseItem(string $key, $value): void {
    $this->_response[$key] = $value;
  }

  /**
   * Retrieve stashed line items
   * @return array
   */
  public function getLineItems(): array {
    return $this->_lineItems;
  }

  /**
   * Stash line items from across form entities
   * @param array $lineItem
   */
  public function addLineItem(array $lineItem): void {
    $this->_lineItems[] = $lineItem;
  }

  /**
   * Set the submission token values for a given entity and index.
   *
   * @param string $entityName
   *   The entity
   * @param int $index
   *   The index of the entity (0 for single value entitie; otherwise the index of the multi value entity)
   * @param array $tokenValues
   *   An array containing the token name as the key and the token value as the value.
   */
  public function setSubmissionTokenValues(string $entityName, int $index, array $tokenValues) {
    $this->_submissionTokenValues[$entityName][$index] = $tokenValues;
  }

  /**
   * Rerturn the current set submission token values.
   */
  public function getSubmissionTokenValues(): array {
    return $this->_submissionTokenValues;
  }

  /**
   * Function to get allowed action of a join entity
   *
   * @param array $mainEntity
   * @param string $joinEntityName
   *
   * @return array{update: bool, delete: bool}
   */
  public static function getJoinAllowedAction(array $mainEntity, string $joinEntityName) {
    $actions = ["update" => TRUE, "delete" => TRUE];
    if (array_key_exists('actions', $mainEntity['joins'][$joinEntityName])) {
      $actions = array_merge($actions, $mainEntity['joins'][$joinEntityName]['actions']);
    }

    return $actions;
  }

  /**
   * Function to replace tokens with entity values in e.g. redirect urls
   *
   * Most tokens look like [Participant1.0.id]
   *
   * Except for special case of JWT submission token [token]
   *
   * @param string $text
   * @param string $format
   *   Context the values are inserted into: 'html' or 'url'.
   *
   * @return string
   */
  public function replaceTokens(string $text, string $format = 'html'): string {
    // Token values are user input: encode them for the context, in a single pass.
    $text = preg_replace_callback('/\[[a-zA-Z0-9_]+\.[0-9]+\.[^]]+]/', function ($match) use ($format) {
      $value = $this->getTokenStringValue($match[0]);
      return $format === 'url' ? rawurlencode($value) : htmlspecialchars($value);
    }, $text);

    // handle special case of JWT token token
    $text = str_replace('[token]', $this->_response['token'] ?? '', $text);

    return $text;
  }

  private function getTokenStringValue(string $token): string {
    $raw = $this->getTokenRawValue($token);
    if (is_array($raw)) {
      return implode(', ', array_map(fn ($i) => (string) $i, $raw));
    }
    return (string) $raw;
  }

  private function getTokenRawValue(string $token): mixed {
    $token = \trim($token, '[]');
    // split Individual1.0.first_name
    // remember: custom field field names can contain .
    if (\substr_count($token, '.') < 2) {
      // invalid token
      return '';
    }
    [$entityName, $index, $field] = explode('.', $token, 3);
    if ($field === 'id') {
      return $this->_entityIds[$entityName][$index]['id'];
    }
    if (isset($this->_submissionTokenValues[$entityName][$index][$field])) {
      return $this->_submissionTokenValues[$entityName][$index][$field];
    }
    if (isset($this->_entityValues[$entityName][$index]['fields'][$field])) {
      return $this->_entityValues[$entityName][$index]['fields'][$field];
    }
    if (\substr_count($field, '.') >= 2) {
      // we may have a join token
      [$joinEntity, $joinIndex, $joinField] = explode('.', $field, 3);
      if ($joinField === 'id') {
        return $this->_entityIds[$entityName][$index]['joins'][$joinEntity][$joinIndex]['id'];
      }
      if (isset($this->_entityValues[$entityName][$index]['joins'][$joinEntity][$joinIndex][$joinField])) {
        return $this->_entityValues[$entityName][$index]['joins'][$joinEntity][$joinIndex][$joinField];
      }
    }
    return '';
  }

  /**
   * PHP interpretation of the "af-if" directive to determine conditional status.
   * @return bool - Is this conditional true or not.
   */
  public function checkAfformConditional(array $conditional) : bool {
    if (array_all($conditional, fn ($clause) => \is_array($clause))) {
      // implicit AND => explicit AND
      return $this->checkAfformConditional(['AND', $conditional]);
    }
    if ($conditional[0] === 'AND') {
      return array_all($conditional[1], fn ($subcondition) => $this->checkAfformConditional($subcondition));
    }
    if ($conditional[0] === 'OR') {
      return array_any($conditional[1], fn ($subcondition) => $this->checkAfformConditional($subcondition));
    }
    if ($conditional[0] === 'NOT') {
      return array_all($conditional[1], fn ($subcondition) => !$this->checkAfformConditional($subcondition));
    }
    return $this->checkAfformConditionalClause($conditional[0], $conditional[1], $conditional[2] ?? '');
  }

  private function checkAfformConditionalClause(string $value1, string $operator, mixed $value2) {
    // NOTE: currently we only support the first value
    // being a single token
    $submittedValue = $this->getTokenRawValue($value1);
    // `==` is deprecated in favor of `=`
    if ($operator === '==') {
      $operator = '=';
    }
    if ($this->isRelativeDate($value2)) {
      $value2 = $this->resolveRelativeDate($value2);
      // Relative to an empty or invalid date: there is nothing to compare against, so the clause is unmet (as in afForm.component.js)
      if (\in_array(NULL, \is_array($value2) ? $value2 : [$value2], TRUE)) {
        return FALSE;
      }
      // The editor doesn't offer relative dates for IN/NOT IN, but a hand-edited form may have one; in_array() needs a list
      if (\in_array($operator, ['IN', 'NOT IN'], TRUE) && !\is_array($value2)) {
        $value2 = [$value2];
      }
      // Relative dates are whole days, so compare a date-time by its date (as in afForm.component.js)
      if (\is_string($submittedValue) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]/', $submittedValue)) {
        $submittedValue = substr($submittedValue, 0, 10);
      }
    }
    return BasicGetAction::compareValues($submittedValue, $operator, $value2);
  }

  private function isRelativeDate(mixed $value): bool {
    return array_any(\is_array($value) ? $value : [$value], fn ($item) => \is_string($item) && (preg_match(self::RELATIVE_DATE_NOW, $item) || preg_match(self::RELATIVE_DATE_FIELD, $item)));
  }

  /**
   * Resolve "@now"/"@now±N" (days from today) and "@field:[token]"/"@field:[token]±N"
   * (days from another date field on the form) to a Y-m-d date, or NULL if that field
   * has no valid date. Other values pass through.
   */
  private function resolveRelativeDate(mixed $value): mixed {
    if (\is_array($value)) {
      return array_map(fn ($item) => $this->resolveRelativeDate($item), $value);
    }
    if (!\is_string($value)) {
      return $value;
    }
    if (preg_match(self::RELATIVE_DATE_NOW, $value, $matches)) {
      // CRM_Utils_Time, so tests can fix "today"
      return \CRM_Utils_Time::date('Y-m-d', \CRM_Utils_Time::strtotime(sprintf('%+d days', (int) ($matches[1] ?? 0))));
    }
    if (preg_match(self::RELATIVE_DATE_FIELD, $value, $matches)) {
      $fieldValue = empty($matches[1]) ? NULL : $this->getTokenRawValue($matches[1]);
      // Same yyyy-mm-dd parsing as afForm.component.js, so both agree on what is a valid date
      if (!\is_string($fieldValue) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $fieldValue, $date)) {
        return NULL;
      }
      return date('Y-m-d', strtotime(sprintf('%+d days', (int) ($matches[2] ?? 0)), strtotime($date[0])));
    }
    return $value;
  }

}
