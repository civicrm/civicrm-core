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

/**
 * Gets the options of one field for many records, e.g. for every row of a query.
 *
 * Each call gives the same result as `Civi::entity($entity)->getOptions()` would.
 * The difference is that the list is only loaded once for records which share
 * the values it depends on (@see EntityMetadataBase::getOptionsDependencies).
 * `hook_civicrm_fieldOptions` still runs for every record, with that record's values.
 *
 * Nothing is kept beyond the life of this object, so hold one for the length of a
 * loop and then let it go: it does not notice options changing in the meantime.
 *
 * @internal
 */
class OptionsLoader {

  /**
   * Names of the values the list depends on; NULL if it has to be loaded for every record.
   *
   * @var array<string, bool>|null
   */
  private ?array $dependsOn = NULL;

  /**
   * Lists as loaded and as finished, keyed by the values they depend on.
   *
   * @var array[]
   */
  private array $lists = [];

  public function __construct(
    private EntityMetadataInterface $meta,
    private string $fieldName,
    private bool $includeDisabled = FALSE,
    private bool $checkPermissions = FALSE,
    private ?int $userId = NULL,
    private bool $isView = FALSE,
  ) {
    // A provider with its own getOptions() does not necessarily work in the steps used below
    if ($meta instanceof EntityMetadataBase && (new \ReflectionMethod($meta, 'getOptions'))->getDeclaringClass()->getName() === EntityMetadataBase::class) {
      $this->dependsOn = $meta->getOptionsDependencies($fieldName);
    }
  }

  /**
   * @param array $values
   *   The other values of the record.
   * @return array|null
   */
  public function getOptions(array $values): ?array {
    $dependsOn = $this->dependsOn;
    if ($dependsOn !== NULL) {
      foreach ($dependsOn as $name => $isLookedUpWhenMissing) {
        if ($isLookedUpWhenMissing && !array_key_exists($name, $values)) {
          $dependsOn = NULL;
        }
      }
    }
    if ($dependsOn === NULL) {
      return $this->meta->getOptions($this->fieldName, $values, $this->includeDisabled, $this->checkPermissions, $this->userId, $this->isView);
    }
    $flags = [$this->includeDisabled, $this->checkPermissions, $this->userId, $this->isView];
    $list = &$this->lists[$dependsOn ? json_encode(array_intersect_key($values, $dependsOn)) : ''];
    $list ??= ['loaded' => $this->meta->loadOptions($this->fieldName, $values, ...$flags)];
    $options = $this->meta->applyOptionsHook($this->fieldName, $list['loaded'], $values, ...$flags);
    if ($options !== $list['loaded']) {
      return $this->meta->finishOptions($this->fieldName, $options, TRUE);
    }
    if (!array_key_exists('finished', $list)) {
      $list['finished'] = $this->meta->finishOptions($this->fieldName, $options, FALSE);
    }
    return $list['finished'];
  }

}
