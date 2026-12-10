<?php

use Civi\Test\ACLPermissionTrait;

/**
 * Class CRM_Core_Permission_BaseTest
 *
 * @group headless
 */
class CRM_Core_Permission_BaseTest extends CiviUnitTestCase {

  use ACLPermissionTrait;

  /**
   * @return array
   *   (0 => input to translatePermission, 1 => expected output from translatePermission)
   */
  public static function translateData(): array {
    $cases = [];

    $cases[] = ['administer CiviCRM', 'administer CiviCRM'];
    $cases[] = ['create contributions of type Event Fee: Canada', 'create contributions of type Event Fee: Canada'];
    $cases[] = ['cms:universal name', 'local name'];
    $cases[] = ['cms:universal name2', 'local name2'];
    $cases[] = ['cms:unknown universal name', CRM_Core_Permission::ALWAYS_DENY_PERMISSION];
    $cases[] = ['myruntime:foo', 'foo'];
    $cases[] = ['otherruntime:foo', CRM_Core_Permission::ALWAYS_DENY_PERMISSION];
    $cases[] = ['otherruntime:foo:bar', CRM_Core_Permission::ALWAYS_DENY_PERMISSION];
    $cases[] = [CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION, CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION];

    return $cases;
  }

  /**
   * @dataProvider translateData
   *
   * @param string $input
   *   The name of a permission which should be translated.
   * @param string $expected
   *   The name of an actual permission (based on translation matrix for "runtime").
   */
  public function testTranslate(string $input, string $expected): void {
    $perm = new CRM_Core_Permission_Base();
    $actual = $perm->translatePermission($input, 'myruntime', [
      'universal name' => 'local name',
      'universal name2' => 'local name2',
      'gunk' => 'gunky',
    ]);
    $this->assertEquals($expected, $actual);
  }

  /**
   * Test that the user has the implied permission of administer CiviCRM data by virtue of having administer CiviCRM.
   */
  public function testImpliedPermission(): void {
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'administer CiviCRM',
    ];
    $this->assertTrue(CRM_Core_Permission::check('administer CiviCRM'));
    // administer CiviCRM implies the following two:
    $this->assertTrue(CRM_Core_Permission::check('administer CiviCRM system'));
    $this->assertTrue(CRM_Core_Permission::check('administer CiviCRM data'));
    // cascading implications from the previous two
    $this->assertTrue(CRM_Core_Permission::check('access CiviCRM'));
    $this->assertTrue(CRM_Core_Permission::check('edit system workflow message templates'));
    $this->assertTrue(CRM_Core_Permission::check('edit message templates'));
    $this->assertTrue(CRM_Core_Permission::check('administer dedupe rules'));
    // administer CiviCRM does NOT imply edit all contacts or administer payment processors
    $this->assertFalse(CRM_Core_Permission::check('edit all contacts'));
    $this->assertFalse(CRM_Core_Permission::check('administer payment processors'));

    // administer payment processors implies access CiviCRM, not administer CiviCRM
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'administer payment processors',
    ];
    $this->assertTrue(CRM_Core_Permission::check('access CiviCRM'));
    $this->assertFalse(CRM_Core_Permission::check('administer CiviCRM'));

    // administer CiviCRM system implies access CiviCRM and its own sub-permissions
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'administer CiviCRM system',
    ];
    $this->assertTrue(CRM_Core_Permission::check('access CiviCRM'));
    $this->assertTrue(CRM_Core_Permission::check('edit system workflow message templates'));
    $this->assertFalse(CRM_Core_Permission::check('administer CiviCRM'));
    $this->assertFalse(CRM_Core_Permission::check('administer CiviCRM data'));

    // administer CiviCRM data implies access CiviCRM and its own sub-permissions
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'administer CiviCRM data',
    ];
    $this->assertTrue(CRM_Core_Permission::check('access CiviCRM'));
    $this->assertTrue(CRM_Core_Permission::check('edit message templates'));
    $this->assertTrue(CRM_Core_Permission::check('administer dedupe rules'));
    $this->assertFalse(CRM_Core_Permission::check('administer CiviCRM'));
    $this->assertFalse(CRM_Core_Permission::check('administer CiviCRM system'));
  }

  /**
   * Test that the super permission gives the implied permission of the whole shebang.
   */
  public function testImpliedPermissionSuperDuper(): void {
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'all CiviCRM permissions and ACLs',
    ];
    $this->assertTrue(CRM_Core_Permission::check('administer CiviCRM system'));
    $this->assertTrue(CRM_Core_Permission::check('view all contacts'));
  }

  /**
   * Test compound permissions with nested arrays representing AND/OR combinations.
   *
   * An outer array represents AND conditions. Inner arrays represent OR conditions.
   * If an inner OR condition matches, the check must still evaluate the remaining
   * AND conditions in the outer array.
   */
  public function testCheckCompoundPermissions(): void {
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'view all contacts',
    ];

    // User has 'view all contacts' but lacks 'administer CiviCRM'.
    // The inner array (view all contacts OR access CiviCRM) is satisfied,
    // but the outer AND condition requires 'administer CiviCRM'.
    $this->assertFalse(
      CRM_Core_Permission::check([
        ['view all contacts', 'access CiviCRM'],
        'administer CiviCRM',
      ]),
      'Permission check must evaluate subsequent AND conditions after an inner OR condition passes.'
    );

    // Two inner OR groups joined with AND: first OR is satisfied, second OR is not
    $this->assertFalse(
      CRM_Core_Permission::check([
        ['view all contacts', 'access CiviCRM'],
        ['administer CiviCRM', 'administer Reports'],
      ]),
      'Permission check must evaluate subsequent OR groups joined with AND.'
    );
  }

  /**
   * Verify API entity permission tiers for data, system, and component roles.
   */
  public function testAdminEntityApiPermissions(): void {
    $this->createLoggedInUser();
    $check = function (string $entity, string $action): bool {
      $entityClass = '\Civi\Api4\\' . $entity;
      $perms = $entityClass::permissions();
      $req = $perms[$action] ?? $perms['default'];
      return CRM_Core_Permission::check($req);
    };

    $dataEntities = [
      'RelationshipType',
      'ContactType',
      'UFGroup',
      'OptionGroup',
      'OptionValue',
      'WordReplacement',
      'LocationType',
      'PreferencesDate',
      'Navigation',
      'Domain',
      'ActionSchedule',
      'PCP',
    ];
    $systemEntities = [
      'SiteEmailAddress',
      'Extension',
      'Job',
      'SmsProvider',
    ];

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM data'];
    foreach ($dataEntities as $entity) {
      $this->assertTrue($check($entity, 'create'), "$entity create should be allowed for administer CiviCRM data");
      $this->assertTrue($check($entity, 'update'), "$entity update should be allowed for administer CiviCRM data");
    }
    foreach ($systemEntities as $entity) {
      $this->assertFalse($check($entity, 'create'), "$entity create should be denied for administer CiviCRM data");
    }

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM system'];
    foreach ($systemEntities as $entity) {
      $this->assertTrue($check($entity, 'get'), "$entity get should be allowed for administer CiviCRM system");
      $this->assertTrue($check($entity, 'update'), "$entity update should be allowed for administer CiviCRM system");
    }
    foreach ($dataEntities as $entity) {
      $this->assertFalse($check($entity, 'update'), "$entity update should be denied for administer CiviCRM system");
    }

    // Component-scoped data & system admin entities:
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviContribute', 'administer CiviCRM data'];
    foreach (['ContributionPage', 'Product', 'FinancialType', 'FinancialAccount', 'EntityFinancialAccount'] as $entity) {
      $this->assertTrue($check($entity, 'create'), "$entity create should be allowed for access CiviContribute + administer CiviCRM data");
    }
    $this->assertFalse($check('MembershipType', 'create'));

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviMember', 'administer CiviCRM data'];
    foreach (['MembershipType', 'MembershipStatus'] as $entity) {
      $this->assertTrue($check($entity, 'create'), "$entity create should be allowed for access CiviMember + administer CiviCRM data");
    }

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviEvent', 'administer CiviCRM data'];
    $this->assertTrue($check('PrintLabel', 'create'));
  }

}
