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

namespace Civi\Api4\Generic\Traits;

use Civi\Api4\Generic\BasicGetFieldsAction;
use Civi\Api4\Utils\FormattingUtil;

/**
 * Trait for actions with a `$values` array
 */
trait GetSetValueTrait {

  /**
   * Add an item to the values array.
   *
   * @param string $fieldName
   * @param mixed $value
   * @return $this
   */
  public function addValue(string $fieldName, $value) {
    // Prevent accidentally using this function like `addWhere` which takes 3 args.
    if ($value === '=' && func_num_args() > 2) {
      throw new \CRM_Core_Exception('APIv4 function `addValue` incorrectly called with 3 arguments.');
    }
    $this->values[$fieldName] = $value;
    return $this;
  }

  /**
   * Overwrite all values
   *
   * @param array $values
   * @return $this
   * @throws \CRM_Core_Exception
   */
  public function setValues(array $values) {
    if (array_key_exists(0, $values)) {
      throw new \CRM_Core_Exception('APIv4 `values` must be keyed by field name.');
    }
    $this->values = $values;
    return $this;
  }

  /**
   * Retrieve a single value, transforming pseudoconstants as necessary
   *
   * @param string $fieldExpr
   * @return mixed|null
   */
  public function getValue(string $fieldExpr) {
    if (array_key_exists($fieldExpr, $this->values)) {
      return $this->values[$fieldExpr];
    }
    // Don't call getFields recursively inside getFields
    if ($this instanceof BasicGetFieldsAction) {
      return NULL;
    }
    // If exact match not found, try pseudoconstants
    [$fieldName, $suffix] = array_pad(explode(':', $fieldExpr), 2, NULL);
    // An option is identified by its id or its name. Other forms (e.g. `:label`) are not unique, so are not resolved.
    $nameKey = "$fieldName:name";
    if (!array_key_exists($fieldName, $this->values) && !array_key_exists($nameKey, $this->values)) {
      return NULL;
    }
    $field = civicrm_api4($this->getEntityName(), 'getFields', [
      'checkPermissions' => FALSE,
      'where' => [['name', '=', $fieldName]],
    ])->first();
    if (empty($field['options'])) {
      return NULL;
    }
    if (!array_key_exists($fieldName, $this->values)) {
      $options = FormattingUtil::getPseudoconstantList($field, $nameKey, $this->getValues());
      $this->values[$fieldName] = FormattingUtil::replacePseudoconstant($options, $this->values[$nameKey], TRUE);
    }
    if ($suffix && array_key_exists($fieldName, $this->values)) {
      $options = FormattingUtil::getPseudoconstantList($field, $fieldExpr, $this->getValues());
      $this->values[$fieldExpr] = FormattingUtil::replacePseudoconstant($options, $this->values[$fieldName]);
    }
    return $this->values[$fieldExpr] ?? NULL;
  }

  /**
   * @return array
   */
  public function getValues() {
    return $this->values;
  }

}
