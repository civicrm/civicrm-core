<?php

use Civi\Api4\Afform;

/**
 * Admin screens: the route, the menu item and the API agree on who may use them.
 *
 * @group headless
 */
class CRM_Core_AdminPermissionTest extends CiviUnitTestCase {

  /**
   * Admin routes which still take their permission from a parent route.
   *
   * A route listed here changes permission whenever its parent does, e.g. when a
   * FormBuilder screen replaces the parent. Do not add to this list: give a new
   * route its own access_arguments.
   */
  private const ROUTES_WITHOUT_OWN_PERMISSION = [
    'civicrm/admin/configtask',
    'civicrm/admin/options',
    'civicrm/admin/weight',
  ];

  /**
   * Default menu items whose permission still differs from the route they open.
   *
   * Do not add to this list: give a new menu item the permission of its route.
   */
  private const MENU_ITEMS_UNLIKE_ROUTE = [
    'New Price Set',
    'Manage Price Sets',
    'Administration Console',
    'Configuration Checklist',
    'Custom Fields',
    'Dropdown Options',
    'Option Groups',
    'Participant Statuses',
  ];

  public function tearDown(): void {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    parent::tearDown();
  }

  public function testAdminRoutesDeclareOwnPermission(): void {
    $inheriting = [];
    foreach (CRM_Core_Menu::xmlItems(TRUE) as $path => $item) {
      if (str_starts_with($path, 'civicrm/admin') && !isset($item['access_arguments'])) {
        $inheriting[] = $path;
      }
    }
    $this->assertSame([], array_values(array_diff($inheriting, self::ROUTES_WITHOUT_OWN_PERMISSION)), 'Admin routes need their own access_arguments');
  }

  /**
   * Routes and the permission each one declares: [path, permissions, operator].
   */
  public static function getRoutePermissions(): array {
    $profileAdmin = ['administer CiviCRM data', 'manage event profiles'];
    return [
      ['civicrm/admin/uf/group', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/add', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/update', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/preview', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/field', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/field/add', $profileAdmin, 'or'],
      ['civicrm/admin/uf/group/field/update', $profileAdmin, 'or'],
      ['civicrm/admin/menu', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/menu/item', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/settings', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/amount', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/custom', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/thankyou', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/widget', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/premium', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/addProductToPage', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/add', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/pcp', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/manage', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/contribute/membership', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/scheduleReminders', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/component', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/debug', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/path', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/url', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/uf', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/mapping', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/misc', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/preferences/multisite', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/localization', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/date', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/sms/provider', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/sms/provider/edit', ['administer CiviCRM system'], 'and'],
      ['civicrm/admin/mail', ['access CiviMail', 'administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/preferences/mailing', ['access CiviMail', 'administer CiviCRM system'], 'and'],
      ['civicrm/admin/setting/preferences/display', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/search', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/address', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/date', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/date/edit', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/domain', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/options/subtype', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/options/subtype/edit', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/mapping', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/mapping/edit', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/labelFormats', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/labelFormats/edit', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/pdfFormats', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/pdfFormats/edit', ['administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/contribute', ['access CiviContribute', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/event', ['access CiviEvent', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/member', ['access CiviMember', 'administer CiviCRM data'], 'and'],
      ['civicrm/admin/setting/preferences/campaign', ['administer CiviCampaign'], 'and'],
      ['civicrm/admin/setting/case', ['administer CiviCase'], 'and'],
      ['civicrm/admin/report/template/list', ['administer Reports'], 'and'],
      ['civicrm/admin/report/options/report_template', ['administer Reports', 'administer CiviCRM data'], 'and'],
    ];
  }

  /**
   * @dataProvider getRoutePermissions
   */
  public function testRoutePermission(string $path, array $permissions, string $operator): void {
    $route = CRM_Core_Menu::get($path);
    $this->assertSame($path, $route['path']);
    $this->assertSame([$permissions, $operator], $this->getRoutePermission($route));

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $this->assertFalse(CRM_Core_Permission::checkMenuItem($route), "'access CiviCRM' is not enough for $path");

    // A permission of a disabled component is never granted.
    if (!array_diff($permissions, array_keys(CRM_Core_Permission::basicPermissions()))) {
      CRM_Core_Config::singleton()->userPermissionClass->permissions = $operator === 'or' ? [$permissions[0]] : $permissions;
      $this->assertTrue(CRM_Core_Permission::checkMenuItem($route));
    }
  }

  /**
   * API actions and who may run them: [entity, action, permissions held, allowed].
   */
  public static function getApiPermissions(): array {
    return [
      ['UFGroup', 'create', ['access CiviCRM'], FALSE],
      ['UFGroup', 'update', ['access CiviCRM', 'administer CiviCRM data'], TRUE],
      ['UFGroup', 'update', ['access CiviCRM', 'manage event profiles'], TRUE],
      ['UFGroup', 'delete', ['access CiviCRM', 'manage event profiles'], FALSE],
      ['UFGroup', 'delete', ['access CiviCRM', 'administer CiviCRM data'], TRUE],
      ['UFField', 'create', ['access CiviCRM'], FALSE],
      ['UFField', 'delete', ['access CiviCRM', 'manage event profiles'], TRUE],
      ['UFJoin', 'create', ['access CiviCRM'], FALSE],
      ['UFJoin', 'create', ['access CiviCRM', 'administer CiviCRM data'], TRUE],
      ['Navigation', 'get', ['access CiviCRM'], FALSE],
      ['Navigation', 'get', ['administer CiviCRM data'], TRUE],
      ['Navigation', 'create', ['access CiviCRM'], FALSE],
      ['Navigation', 'update', ['administer CiviCRM data'], TRUE],
      ['ContributionPage', 'get', ['access CiviCRM', 'access CiviContribute'], FALSE],
      ['ContributionPage', 'get', ['access CiviContribute', 'administer CiviCRM data'], TRUE],
      ['ContributionPage', 'update', ['access CiviContribute', 'administer CiviCRM data'], TRUE],
      ['ContributionPage', 'update', ['administer CiviCRM data'], FALSE],
      ['ActionSchedule', 'get', ['access CiviCRM'], FALSE],
      ['ActionSchedule', 'update', ['access CiviCRM'], FALSE],
      ['ActionSchedule', 'create', ['access CiviCRM', 'edit all events'], FALSE],
      ['ActionSchedule', 'create', ['administer CiviCRM data'], TRUE],
      ['SmsProvider', 'get', ['access CiviCRM', 'administer CiviCRM data'], FALSE],
      ['SmsProvider', 'get', ['administer CiviCRM system'], TRUE],
      ['SmsProvider', 'create', ['administer CiviCRM system'], TRUE],
      ['PreferencesDate', 'get', ['access CiviCRM'], FALSE],
      ['PreferencesDate', 'update', ['administer CiviCRM data'], TRUE],
      ['Domain', 'get', ['access CiviCRM'], FALSE],
      ['Domain', 'update', ['administer CiviCRM data'], TRUE],
      ['ContactType', 'get', ['access CiviCRM'], TRUE],
      ['ContactType', 'create', ['access CiviCRM'], FALSE],
      ['ContactType', 'create', ['administer CiviCRM data'], TRUE],
      ['SiteEmailAddress', 'get', ['access CiviCRM'], FALSE],
      ['SiteEmailAddress', 'get', ['administer CiviCRM system'], TRUE],
      ['SiteEmailAddress', 'create', ['administer CiviCRM system'], TRUE],
      ['Extension', 'get', ['access CiviCRM'], FALSE],
      ['Extension', 'get', ['administer CiviCRM system'], TRUE],
      ['SiteToken', 'get', ['access CiviCRM'], FALSE],
      ['SiteToken', 'get', ['edit system workflow message templates'], TRUE],
      ['SiteToken', 'create', ['edit system workflow message templates'], TRUE],
      ['WordReplacement', 'get', ['access CiviCRM'], FALSE],
      ['WordReplacement', 'get', ['administer CiviCRM data'], TRUE],
      ['WordReplacement', 'create', ['administer CiviCRM data'], TRUE],
    ];
  }

  /**
   * @dataProvider getApiPermissions
   */
  public function testApiPermission(string $entity, string $action, array $permissionsHeld, bool $isAllowed): void {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissionsHeld;
    $this->assertSame($isAllowed, \Civi::service('civi_api_kernel')->runAuthorize($entity, $action, ['version' => 4, 'checkPermissions' => TRUE]));
  }

  /**
   * Each item of the default menu is shown to the users who may open its route.
   */
  public function testDefaultMenuMatchesRoutes(): void {
    $unlike = [];
    foreach ($this->getDefaultMenuItems() as $item) {
      $path = explode('?', $item['url'])[0];
      $route = CRM_Core_Menu::get($path);
      if (($route['path'] ?? NULL) !== $path) {
        continue;
      }
      [$permissions, $operator] = $this->getRoutePermission($route);
      sort($permissions);
      $itemPermissions = explode(',', $item['permission']);
      sort($itemPermissions);
      $isSame = $permissions === $itemPermissions && (count($permissions) < 2 || $operator === strtolower($item['operator'] ?: 'and'));
      if (!$isSame) {
        $unlike[] = $item['name'];
      }
    }
    $this->assertSame([], array_values(array_diff(array_unique($unlike), self::MENU_ITEMS_UNLIKE_ROUTE)), 'Menu items need the permission of their route');
  }

  /**
   * @return array{0: array, 1: string}
   *   The permissions a route requires and their operator, with a FormBuilder
   *   screen's placeholder replaced by the screen's own permission.
   */
  private function getRoutePermission(array $route): array {
    [$permissions, $operator] = $route['access_arguments'];
    if (count($permissions) === 1 && str_starts_with($permissions[0], '@afform:')) {
      $afform = Afform::get(FALSE)
        ->addWhere('name', '=', substr($permissions[0], 8))
        ->addSelect('permission', 'permission_operator')
        ->execute()->single();
      return [(array) $afform['permission'], strtolower($afform['permission_operator'] ?: 'and')];
    }
    return [$permissions, $operator];
  }

  /**
   * @return array[]
   *   The admin items of xml/templates/civicrm_navigation.tpl, each with url, name, permission and operator.
   */
  private function getDefaultMenuItems(): array {
    $template = file_get_contents(Civi::paths()->getPath('[civicrm.root]/xml/templates/civicrm_navigation.tpl'));
    preg_match_all("/\( @domainID,\s*'(?<url>civicrm\/admin[^']*)',\s*'[^']*',\s*'(?<name>[^']*)',\s*'(?<permission>[^']*)',\s*(?:'(?<operator>[^']*)'|NULL)/", $template, $items, PREG_SET_ORDER);
    $this->assertNotEmpty($items);
    return array_map(fn($item) => $item + ['operator' => ''], $items);
  }

}
