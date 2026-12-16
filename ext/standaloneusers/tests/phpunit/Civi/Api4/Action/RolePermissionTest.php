<?php
namespace Civi\Api4\Action;

use Civi\Api4\Role;
use Civi\Api4\RolePermission;
use Civi\Api4\Utils\CoreUtil;
use Civi\Test\HeadlessInterface;

/**
 * @group headless
 */
class RolePermissionTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function testMetadata(): void {
    $this->assertSame('parent', CoreUtil::getInfoItem('RolePermission', 'parent_field'));
  }

  /**
   * Test batch-updating role permissions
   */
  public function testRolePermissionUpdate() {
    $role1 = uniqid(1);
    $role2 = uniqid(2);
    Role::create(FALSE)
      ->addValue('name', $role1)
      ->addValue('label', $role1)
      ->addValue('permissions', [
        'access AJAX API',
        'access CiviCRM',
        'access Contact Dashboard',
        'access uploaded files',
        'add contacts',
        'view all contacts',
        'edit all contacts',
      ])
      ->execute();
    Role::create(FALSE)
      ->addValue('name', $role2)
      ->addValue('label', $role2)
      ->addValue('permissions', [
        'administer CiviCRM',
      ])
      ->execute();
    $rolePermissions = RolePermission::get(FALSE)
      ->execute()
      ->indexBy('name');

    $this->assertTrue($rolePermissions['view all contacts']["granted_$role1"]);
    $this->assertFalse($rolePermissions['view my contact']["granted_$role1"]);
    $this->assertTrue($rolePermissions['view my contact']["implied_$role1"]);
    $this->assertFalse($rolePermissions['administer CiviCRM']["granted_$role1"]);
    $this->assertFalse($rolePermissions['view all contacts']["granted_$role2"]);
    $this->assertFalse($rolePermissions['access CiviCRM']["granted_$role2"]);
    $this->assertTrue($rolePermissions['access CiviCRM']["implied_$role2"]);
    $this->assertTrue($rolePermissions['edit message templates']["implied_$role2"]);

    RolePermission::save(FALSE)
      ->addRecord(['name' => 'view all contacts', "granted_$role1" => FALSE, "granted_$role2" => TRUE])
      ->addRecord(['name' => 'administer CiviCRM', "granted_$role1" => FALSE])
      ->execute();

    $rolePermissions = RolePermission::get(FALSE)
      ->execute()
      ->indexBy('name');

    $this->assertFalse($rolePermissions['view all contacts']["granted_$role1"]);
    $this->assertFalse($rolePermissions['view my contact']["granted_$role1"]);
    $this->assertTrue($rolePermissions['view my contact']["implied_$role1"]);
    $this->assertFalse($rolePermissions['administer CiviCRM']["granted_$role1"]);
    $this->assertTrue($rolePermissions['view all contacts']["granted_$role2"]);
    $this->assertFalse($rolePermissions['view my contact']["granted_$role2"]);
    $this->assertTrue($rolePermissions['view my contact']["implied_$role2"]);
    $this->assertFalse($rolePermissions['access CiviCRM']["granted_$role2"]);
    $this->assertTrue($rolePermissions['access CiviCRM']["implied_$role2"]);
  }

  /**
   * Permission-only role updates must not invalidate role-option metadata.
   *
   * Role permissions are not part of the cached user-role options. Avoiding
   * this invalidation is especially important while cleaning stale permissions
   * after an extension has been removed.
   */
  public function testPermissionUpdateDoesNotClearRoleOptionCache(): void {
    $name = uniqid('role_permission_cache_');
    $role = Role::create(FALSE)
      ->setValues([
        'name' => $name,
        'label' => $name,
        'permissions' => ['access CiviCRM'],
      ])
      ->execute()
      ->single();

    $cache = \Civi::cache('metadata');
    $cacheKey = 'role_permission_cache_test_' . $role['id'];
    $cache->set($cacheKey, TRUE);

    Role::update(FALSE)
      ->addWhere('id', '=', $role['id'])
      ->addValue('permissions', ['access AJAX API'])
      ->execute();

    $this->assertTrue($cache->has($cacheKey));

    Role::update(FALSE)
      ->addWhere('id', '=', $role['id'])
      ->addValue('label', $name)
      ->execute();

    $this->assertTrue($cache->has($cacheKey));

    Role::update(FALSE)
      ->addWhere('id', '=', $role['id'])
      ->addValue('label', $name . ' changed')
      ->execute();

    $this->assertFalse($cache->has($cacheKey));
  }

  /**
   * Test hierarchical RolePermission queries with multiple parents.
   */
  public function testHierarchicalMultipleParents(): void {
    $roleName = uniqid('multi_parent_');
    Role::create(FALSE)
      ->setValues([
        'name' => $roleName,
        'label' => $roleName,
        'permissions' => ['administer payment processors'],
      ])
      ->execute();

    $subset = [
      'administer CiviCRM',
      'administer CiviCRM system',
      'administer CiviCRM data',
      'administer payment processors',
      'access CiviCRM',
    ];

    // Without _depth/_descendents, each permission is returned once
    $flat = RolePermission::get(FALSE)
      ->addWhere('name', 'IN', $subset)
      ->execute();
    $this->assertCount(5, $flat);

    // With _depth/_descendents, multi-parent child rows are duplicated under each parent
    $hierarchical = RolePermission::get(FALSE)
      ->addSelect('name', 'parent', '_depth', '_descendents', "granted_$roleName", "implied_$roleName")
      ->addWhere('name', 'IN', $subset)
      ->addOrderBy('name', 'ASC')
      ->execute()
      ->getArrayCopy();

    $expected = [
      ['name' => 'administer CiviCRM', '_depth' => 0, '_descendents' => 4],
      ['name' => 'administer CiviCRM data', 'parent' => 'administer CiviCRM', '_depth' => 1, '_descendents' => 1],
      ['name' => 'access CiviCRM', 'parent' => 'administer CiviCRM data', '_depth' => 2, '_descendents' => 0],
      ['name' => 'administer CiviCRM system', 'parent' => 'administer CiviCRM', '_depth' => 1, '_descendents' => 1],
      ['name' => 'access CiviCRM', 'parent' => 'administer CiviCRM system', '_depth' => 2, '_descendents' => 0],
      ['name' => 'administer payment processors', '_depth' => 0, '_descendents' => 1],
      ['name' => 'access CiviCRM', 'parent' => 'administer payment processors', '_depth' => 1, '_descendents' => 0],
    ];
    $this->assertCount(count($expected), $hierarchical);
    foreach ($expected as $i => $exp) {
      $this->assertSame($exp['name'], $hierarchical[$i]['name']);
      $this->assertSame($exp['_depth'], $hierarchical[$i]['_depth']);
      $this->assertSame($exp['_descendents'], $hierarchical[$i]['_descendents']);
      if (isset($exp['parent'])) {
        $this->assertSame($exp['parent'], $hierarchical[$i]['parent']);
      }
      if ($exp['name'] === 'access CiviCRM') {
        $this->assertFalse($hierarchical[$i]["granted_$roleName"]);
        $this->assertTrue($hierarchical[$i]["implied_$roleName"]);
      }
    }

    // row_count with _depth counts expanded rows without materializing them
    $countOnly = RolePermission::get(FALSE)
      ->addSelect('row_count', '_depth')
      ->addWhere('name', 'IN', $subset)
      ->execute();
    $this->assertSame(7, $countOnly->count());
    $this->assertSame(0, $countOnly->countFetched());

    // Filtering to one parent + multi-parent child should not duplicate the child at top level
    $partialParents = RolePermission::get(FALSE)
      ->addSelect('name', 'parent', '_depth', '_descendents')
      ->addWhere('name', 'IN', ['administer payment processors', 'access CiviCRM'])
      ->addOrderBy('name', 'ASC')
      ->execute()
      ->getArrayCopy();
    $this->assertCount(2, $partialParents);
    $this->assertSame('administer payment processors', $partialParents[0]['name']);
    $this->assertSame(0, $partialParents[0]['_depth']);
    $this->assertSame(1, $partialParents[0]['_descendents']);
    $this->assertSame('access CiviCRM', $partialParents[1]['name']);
    $this->assertSame('administer payment processors', $partialParents[1]['parent']);
    $this->assertSame(1, $partialParents[1]['_depth']);
    $this->assertSame(0, $partialParents[1]['_descendents']);

    // Filtering to only the child permission collapses it to a single top-level row
    $childOnly = RolePermission::get(FALSE)
      ->addSelect('name', '_depth', '_descendents')
      ->addWhere('name', '=', 'access CiviCRM')
      ->execute()
      ->getArrayCopy();
    $this->assertCount(1, $childOnly);
    $this->assertSame('access CiviCRM', $childOnly[0]['name']);
    $this->assertSame(0, $childOnly[0]['_depth']);
    $this->assertSame(0, $childOnly[0]['_descendents']);

    // Full unfiltered query row_count matches materialized count
    $full = RolePermission::get(FALSE)->addSelect('name', '_depth')->execute();
    $fullCount = RolePermission::get(FALSE)->addSelect('row_count', '_depth')->execute();
    $this->assertSame($full->count(), $fullCount->count());
    $this->assertSame(0, $fullCount->countFetched());
  }

}
