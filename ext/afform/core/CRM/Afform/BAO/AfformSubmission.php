<?php
use CRM_Afform_ExtensionUtil as E;

class CRM_Afform_BAO_AfformSubmission extends CRM_Afform_DAO_AfformSubmission {

  /**
   * Limits users without 'administer afform' to submissions of forms they created.
   *
   * @inheritDoc
   */
  public function addSelectWhereClause(?string $entityName = NULL, ?int $userId = NULL, array $conditions = []): array {
    $clauses = parent::addSelectWhereClause($entityName, $userId, $conditions);
    $ownForms = self::getOwnAfformNames($userId);
    if ($ownForms !== NULL) {
      $clauses['afform_name'][] = 'IN (' . CRM_Core_DAO::escapeStrings($ownForms ?: [chr(0)]) . ')';
    }
    return $clauses;
  }

  /**
   * Names of the forms whose submissions the user may access, NULL for all forms.
   *
   * @param int|null $userId
   * @return string[]|null
   */
  public static function getOwnAfformNames(?int $userId = NULL): ?array {
    $userId ??= CRM_Core_Session::getLoggedInContactID();
    if (CRM_Core_Permission::check('administer afform', $userId)) {
      return NULL;
    }
    $afforms = \Civi\Api4\Afform::get(FALSE)
      ->addSelect('name', 'created_id')
      ->execute();
    $names = [];
    foreach ($afforms as $afform) {
      if ($userId && (int) ($afform['created_id'] ?? 0) === $userId) {
        $names[] = $afform['name'];
      }
    }
    return $names;
  }

  /**
   * Pseudoconstant callback for `afform_name`
   * @return array
   */
  public static function getAllAfformsByName() {
    $suffixMap = [
      'id' => 'name',
      'name' => 'module_name',
      'abbr' => 'directive_name',
      'label' => 'title',
      'description' => 'description',
      'icon' => 'icon',
      'url' => 'server_route',
    ];
    $afforms = \Civi\Api4\Afform::get(FALSE)
      ->setSelect(array_values($suffixMap))
      ->addOrderBy('title')
      ->execute();
    $result = [];
    foreach ($afforms as $afform) {
      $formattedAfform = [];
      foreach ($suffixMap as $suffix => $field) {
        $formattedAfform[$suffix] = $afform[$field] ?? NULL;
      }
      $result[] = $formattedAfform;
    }
    return $result;
  }

}
