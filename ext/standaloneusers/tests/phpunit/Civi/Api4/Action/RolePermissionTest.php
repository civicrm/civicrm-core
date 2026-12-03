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

}
