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

namespace Civi\Api4\Service\Spec\Provider;

use Civi\Api4\Service\Spec\RequestSpec;
use Civi\Api4\Service\Spec\SpecFormatter;
use Civi\Core\Attribute\CiviEventListener;
use Civi\Core\Event\PreEvent;

/**
 * @service
 * @internal
 */
class MultiValueAppendSpecProvider extends \Civi\Core\Service\AutoService implements Generic\SpecProviderInterface {

  /**
   * @inheritDoc
   */
  public function modifySpec(RequestSpec $spec) {
    foreach ($spec->getFields() as $field) {
      if ($field->getSerialize()) {
        $appendField = clone $field;
        $appendField->setName($field->getName() . '+');
        $appendField->setTitle(ts('Add %1', [1 => $field->getTitle()]));
        $appendField->setLabel(ts('Add %1', [1 => ($field->getLabel() ?: $field->getTitle())]));
        // pass the base field to the options callback
        $appendField->setOptionsCallback(function ($field, $values, $returnFormat, $checkPermissions) {
          $field['name'] = substr($field['name'], 0, -1);
          return SpecFormatter::getOptions($field, $values, $returnFormat, $checkPermissions);
        });
        $appendField->setRequired(FALSE);
        $spec->addFieldSpec($appendField);
      }
    }
  }

  /**
   * @inheritDoc
   */
  public function applies($entity, $action) {
    return in_array($action, ['create', 'update']);
  }

  #[CiviEventListener(event: 'hook_civicrm_pre')]
  public function preSaveAppend(PreEvent $e): void {
    $values = $e->getValues();

    $valuesToAppend = [];

    foreach ($values as $key => $value) {
      if (\str_ends_with($key, '+')) {
        $baseField = substr($key, 0, -1);
        $valuesToAppend[$baseField] = $value;
        $e->setValue($key, NULL);
      }
    }

    if (!$valuesToAppend) {
      return;
    }

    $existingValues = civicrm_api4($e->entity, 'get', [
      'checkPermissions' => FALSE,
      'select' => array_keys($valuesToAppend),
      'where' => [['id', '=', $e->getEntityId()]],
    ])->first();

    foreach ($valuesToAppend as $key => $append) {
      $e->setValue($key, array_merge($existingValues[$key] ?? [], $append));
    }
  }

}
