<?php

namespace Civi\Searches;

use Civi\Core\HookInterface;
use Civi\Test;
use Civi\Test\EntityTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use CRM_Contact_BAO_Contact_Permission;
use CRM_Core_Config;
use CRM_Core_DAO;
use CRM_Core_Session;
use PHPUnit\Framework\TestCase;

/**
 * Contact ACL in legacy custom searches.
 *
 * @group headless
 */
class ContribSybntAclTest extends TestCase implements HeadlessInterface, HookInterface, TransactionalInterface {

  use EntityTrait;

  /**
   * Contact IDs each user may view, keyed by the user's contact ID.
   *
   * @var int[][]
   */
  private array $viewable = [];

  public function setUpHeadless(): Test\CiviEnvBuilder {
    return Test::headless()->install(['legacycustomsearches'])->apply();
  }

  /**
   * @see \CRM_Utils_Hook::aclWhereClause()
   */
  public function hook_civicrm_aclWhereClause($type, &$tables, &$whereTables, &$contactID, &$where): void {
    if (!empty($this->viewable[$contactID])) {
      $where = 'contact_a.id IN (' . implode(',', $this->viewable[$contactID]) . ')';
    }
  }

  /**
   * Creates searcher, colleague and three target contacts; searcher may view only 'shared'.
   */
  private function setUpAcl(): array {
    $contacts = [];
    foreach (['searcher', 'colleague', 'shared', 'colleague_only', 'hidden'] as $name) {
      $contacts[$name] = $this->createTestEntity('Individual', ['first_name' => $name, 'last_name' => 'Variant'], $name)['id'];
    }
    $this->viewable = [
      $contacts['searcher'] => [$contacts['shared']],
      $contacts['colleague'] => [$contacts['shared'], $contacts['colleague_only']],
    ];
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviContribute'];
    CRM_Contact_BAO_Contact_Permission::cache($contacts['colleague']);
    CRM_Core_Session::singleton()->set('userID', $contacts['searcher']);
    // Control: the hook restricts the searcher.
    $this->assertTrue(CRM_Contact_BAO_Contact_Permission::allow($contacts['shared']));
    $this->assertFalse(CRM_Contact_BAO_Contact_Permission::allow($contacts['hidden']));
    $this->assertFalse(CRM_Contact_BAO_Contact_Permission::allow($contacts['colleague_only']));
    return $contacts;
  }

  /**
   * Runs the SQL a search returns; the legacy classes declare none of their properties.
   */
  private function runSearch(callable $buildSql, string $column = 'contact_id'): array {
    $errorReporting = error_reporting(E_ALL & ~E_DEPRECATED);
    try {
      $ids = array_column(CRM_Core_DAO::executeQuery($buildSql())->fetchAll(), $column);
    }
    finally {
      error_reporting($errorReporting);
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    return $ids;
  }

  /**
   * ContribSYBNT applies the ACL already on the first query of an instance.
   */
  public function testContribSybntAppliesContactAclOnFreshInstance(): void {
    $contacts = $this->setUpAcl();
    foreach (['shared', 'colleague_only', 'hidden'] as $name) {
      $this->createTestEntity('Contribution', [
        'contact_id' => $contacts[$name],
        'financial_type_id:name' => 'Donation',
        'total_amount' => 100,
        'receive_date' => '2020-06-01',
      ], 'contribution_' . $name);
    }
    $formValues = [];
    $search = NULL;
    $first = $this->runSearch(function () use (&$search, $formValues) {
      $search = new \CRM_Contact_Form_Search_Custom_ContribSYBNT($formValues);
      return $search->contactIDs();
    });
    // Control: once buildACLClause() has run, the second query is restricted.
    $this->assertEquals([$contacts['shared']], $this->runSearch(fn() => $search->contactIDs()), 'second call');
    $this->assertEquals([$contacts['shared']], $first, 'first call on a fresh instance');
  }

}
