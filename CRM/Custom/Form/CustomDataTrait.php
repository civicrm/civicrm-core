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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

/**
 * This trait supports adding custom data to forms.
 *
 * @internal
 */
trait CRM_Custom_Form_CustomDataTrait {

  /**
   * Add custom data fields to the form.
   *
   * This function takes responsibility for registering the appropriate fields with QuickForm.
   *
   * It does not assign variables to the smarty layer to assist with rendering or setDefaults.
   * Those additional steps are not required on the 'main form' when the CustomDataForm is
   * being rendered by ajax as that process takes care of the presentation.
   *
   * However, the fields need to be registered with QuickForm to ensure that on submit
   * they are 'accepted' by quick form. Quick form validates the contents of $_POST
   * and only fields that have been registered make it through to the values
   * available in `$form->getSubmittedValues()`.
   *
   * @internal this is not supported for use outside of core and there is no guarantee the
   * function signature or behaviour won't change. It you use if from outside core
   * be sure to use unit tests in your non-core use.
   *
   * @param string $entity
   * @param array $filters
   *   Filters is only needed for entities where CustomDataGroups may be filtered.
   *   e.g Activity custom data groups might be available for only some entity types.
   *   In that case the filters would hold the id (if any) of the entity and the
   *   activity_type_id if known.
   *
   * @throws \CRM_Core_Exception
   */
  protected function addCustomDataFieldsToForm(string $entity, array $filters = []): void {
    // Reuse the same spec-gatherer from Api4.getFields
    $spec = new \Civi\Api4\Service\Spec\RequestSpec($entity, 'create', $filters);
    $fieldFilters = Civi::service('spec_gatherer')->getCustomGroupFilters($spec);
    // dev/issue#5943 : ignore rebuilding custom fields when the form is submitted for deletion
    if ($fieldFilters === NULL || ($this->_action & CRM_Core_Action::DELETE)) {
      return;
    }
    // Api4 normally filters out multivalued groups but forms include them
    // TODO: For now only support multivalued groups for Contact forms.
    // FIXME: This condition should be removed after verifying it does work for other entity forms (`unset` should be called unconditionally).
    if ($entity === 'Contact') {
      unset($fieldFilters['is_multiple']);
    }
    // Only inline groups belong on the form: dev/core#5613
    $fieldFilters['style'] = 'Inline';

    $customGroups = CRM_Core_BAO_CustomGroup::getAll($fieldFilters, CRM_Core_Permission::EDIT);
    $fields = [];
    foreach ($customGroups as $customGroup) {
      foreach ($customGroup['fields'] as $groupField) {
        $groupField['custom_group_id.is_multiple'] = $customGroup['is_multiple'];
        $groupField['table_name'] = $customGroup['table_name'];
        $groupField['custom_field_id'] = $groupField['id'];
        // dev/core#6124 QuickForms set 'required' based on other criteria
        $groupField['required'] = FALSE;
        $groupField['input_type'] = $groupField['html_type'];
        $fields[$groupField['id']] = $groupField;
      }
    }

    $formValues = [];
    foreach ($fields as $field) {
      // Here we add the custom fields to the form
      // based on whether they have been 'POSTed'
      foreach ($this->getInstancesOfField($field['custom_field_id']) as $elementName) {
        $formValues[$elementName] = $this->addCustomField($elementName, $field);
      }
    }
    $qf = $this->get('qfKey');
    $this->assign('qfKey', $qf);
    // We cached the POSTed values so that they can be reloaded
    // if the form fails to submit. Note that we may be combining the
    // values with those stored by other custom field entities on the
    // form.
    $defaultValues = (array) Civi::cache('customData')->get($qf);
    Civi::cache('customData')->set($qf, $formValues + $defaultValues);
  }

  /**
   * Get the instances of the given field in $_POST to determine how many to add to the form.
   *
   * @param int $id
   *
   * @return array
   */
  private function getInstancesOfField($id): array {
    $instances = [];
    $found = [];
    foreach (array_merge($_POST, ($_FILES ?? [])) as $key => $value) {
      if (CRM_Core_BAO_CustomField::getKeyID((string) $key) === (int) $id) {
        $instances[] = $key;
        $found[$id] = $key;
      }
    }
    if (!isset($found[$id])) {
      // I think the _POST check was mostly about multiple fields
      // see https://github.com/civicrm/civicrm-core/pull/29708
      // However per https://lab.civicrm.org/dev/core/-/issues/5322
      // it turns out that radio fields do not show up in the form.
      // We can handle those here - although is that enough to handle blanking on
      // multiple field radios?
      $field = CRM_Core_BAO_CustomField::getField($id);
      if ($field['html_type'] === 'Radio' || $field['html_type'] === 'Select') {
        $group = CRM_Core_BAO_CustomGroup::getGroup(['id' => $field['custom_group_id']]);
        if (!$group['is_multiple']) {
          $instances[] = 'custom_' . $id;
        }
      }
    }
    return $instances;
  }

  /**
   * Add the given field to the form.
   *
   * @param string $elementName
   * @param array $field
   *
   * @return mixed
   *
   * @throws \CRM_Core_Exception
   *
   * @internal this is not supported for use outside of core and there is no guarantee the
   *  function signature or behaviour won't change. It you use if from outside core
   *  be sure to use unit tests in your non-core use.
   */
  protected function addCustomField(string $elementName, array $field) {
    // Note that passing required = TRUE here does not seem to actually do anything. As long
    // as the form opens in pop up mode jquery validation from the ajax form ensures required fields are
    // submitted. In non-popup mode however the required is not enforced. This appears to be
    // a bug that has been around for a while.
    CRM_Core_BAO_CustomField::addQuickFormElement($this, $elementName, $field['custom_field_id'], $field['required']);
    if ($field['input_type'] === 'File') {
      $this->registerFileField([$elementName]);
    }
    // Get any values from the POST & cache them so that they can be retrieved from the
    // CustomDataByType form in it's setDefaultValues() function - otherwise it cannot reload the
    // values that were just entered if validation fails.
    $value = $this->getSubmitValue($elementName);
    if (is_string($value)) {
      $value = CRM_Utils_String::purifyHTML($value);
    }
    return $this->getUnLocalizedSubmittedValue($elementName, $value);
  }

  /**
   * Get the submitted custom fields.
   *
   * A submitted 'custom_<id>' value only exists at all because
   * addCustomDataFieldsToForm() already decided that field was eligible and
   * registered it with QuickForm, so there's no need to re-derive eligibility
   * here.
   *
   * @param int $version
   *   3 for 'custom_<id>' keys, 4 for 'GroupName.FieldName' keys.
   * @param string|null $entity
   *   If given (eg 'Participant'), only fields whose custom group extends
   *   this entity are returned - otherwise all submitted custom fields are
   *   returned, regardless of which entity they belong to. Only useful for a
   *   form that carries custom fields for more than one entity.
   * @param array|null $values
   *   Submitted values to scan, defaulting to $this->getSubmittedValues().
   *   Pass this explicitly on a form where the relevant custom fields were
   *   not submitted on the form's own page - e.g. one of several
   *   participants on an event registration wizard.
   *
   * @return array
   */
  protected function getSubmittedCustomFields(int $version = 4, ?string $entity = NULL, ?array $values = NULL): array {
    $fields = [];
    foreach ($values ?? $this->getSubmittedValues() as $label => $field) {
      $fieldID = CRM_Core_BAO_CustomField::getKeyID($label);
      if (!$fieldID) {
        continue;
      }
      if ($entity !== NULL && CRM_Core_BAO_CustomField::getField($fieldID)['custom_group']['extends'] !== $entity) {
        continue;
      }
      if ($version === 3) {
        $fields[$label] = $field;
      }
      elseif ($new = CRM_Core_BAO_CustomField::getLongNameFromShortName($label)) {
        $fields[$new] = $this->formatCheckboxValueForApi4($fieldID, $field);
      }
    }
    return $fields;
  }

  /**
   * Convert a QuickForm checkbox group value to the list of values Api4 expects.
   *
   * QuickForm submits a checkbox group as [optionValue => 0|1]. Api4 treats
   * an array as the list of selected values, so passing the QuickForm array
   * through would save the 0/1 flags rather than the option values.
   *
   * @param int $fieldID
   * @param mixed $value
   *
   * @return mixed
   */
  private function formatCheckboxValueForApi4(int $fieldID, $value) {
    if (!is_array($value) || CRM_Core_BAO_CustomField::getField($fieldID)['html_type'] !== 'CheckBox') {
      return $value;
    }
    return array_keys(array_filter($value));
  }

  /**
   * Get the submitted custom fields in Api4 format.
   *
   * @deprecated since 6.20 will be removed around 6.36. Use
   *   getSubmittedCustomFields() instead - it defaults to Api4 format.
   *
   * @param string|null $entity
   *
   * @return array
   */
  protected function getSubmittedCustomFieldsForApi4(?string $entity = NULL): array {
    CRM_Core_Error::deprecatedFunctionWarning('getSubmittedCustomFields');
    return $this->getSubmittedCustomFields(4, $entity);
  }

  /**
   * Clean any Money/Float/Int custom field values in a submitted-values array.
   *
   * For values not sourced from $this->getSubmittedValue() - that already
   * cleans money fields via the rules registered on the current form. A
   * values array read from a different page (eg. another page's own export)
   * carries no such rules on the current form, so custom fields there need
   * their data type looked up directly instead.
   *
   * @param array $values
   *
   * @return array
   */
  protected function cleanSubmittedCustomFieldValues(array $values): array {
    foreach ($values as $key => $value) {
      $customFieldID = CRM_Core_BAO_CustomField::getKeyID($key);
      $dataType = $customFieldID ? CRM_Core_BAO_CustomField::getField($customFieldID)['data_type'] ?? NULL : NULL;
      // Multi-value fields (eg. checkboxes) hold option values, not localized numbers.
      if (in_array($dataType, ['Money', 'Float', 'Int'], TRUE) && !is_array($value)) {
        $values[$key] = CRM_Utils_Rule::cleanMoney($value);
      }
    }
    return $values;
  }

}
