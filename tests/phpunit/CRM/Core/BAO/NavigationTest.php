<?php

use Civi\Api4\Navigation;

/**
 * Class CRM_Core_BAO_NavigationTest.
 * @group headless
 */
class CRM_Core_BAO_NavigationTest extends CiviUnitTestCase {

  /**
   * Set up data for the test run.
   *
   * Here we ensure we are starting from a default report navigation.
   */
  public function setUp(): void {
    parent::setUp();
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());
  }

  /**
   * Test that a missing report menu link is added by rebuildReportsNavigation.
   */
  public function testCreateMissingReportMenuItemLink(): void {
    $reportCount = $this->getCountReportInstances();
    $reportInstanceID = $this->getFirstReportInstanceID();
    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_navigation WHERE url LIKE 'civicrm/report/instance/{$reportInstanceID}?reset=1%'");
    $this->assertEquals($reportCount - 1, $this->getCountReportInstances());
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());

    $this->assertEquals($reportCount, $this->getCountReportInstances());
    $url = 'civicrm/report/instance/' . $reportInstanceID;
    $url_params = 'reset=1';
    $new_nav = CRM_Core_BAO_Navigation::getNavItemByUrl($url, $url_params);
    $this->assertNotNull($new_nav->id);
  }

  /**
   * Test that a link with output=criteria at the end is not duplicated.
   */
  public function testNoDuplicateReportMenuItemLink(): void {
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());
    $reportCount = $this->getCountReportInstances();
    CRM_Core_DAO::executeQuery("
      UPDATE civicrm_navigation
      SET url = CONCAT(url, '&output=critieria')
      WHERE url LIKE 'civicrm/report/instance/%?reset=1'");
    $this->assertEquals($reportCount, $this->getCountReportInstances());
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());

    $this->assertEquals($reportCount, $this->getCountReportInstances());
  }

  /**
   * Test that All reports link is not stolen.
   *
   * There are 2 All reports links by default. What we DON'T want to see is them
   * both winding up under the Reports menu - since they already exist they should be unchanged
   * by rebuilding reports.
   */
  public function testNoDuplicateAllReportsLink(): void {
    $existing_links = $this->getAllReportsParentIDs();
    $this->assertCount(2, $existing_links);
    $this->assertNotSame($existing_links[0], $existing_links[1]);
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());
    $new_links = $this->getAllReportsParentIDs();
    $this->assertSame($existing_links[0], $new_links[0]);
    $this->assertSame($existing_links[1], $new_links[1]);
  }

  /**
   * Get the parent ids of the 'All Reports' navigation items, ordered by id.
   */
  private function getAllReportsParentIDs(): array {
    return Navigation::get(FALSE)
      ->addWhere('label', '=', 'All Reports')
      ->addOrderBy('id')
      ->execute()->column('parent_id');
  }

  /**
   * Test that an existing report link is rebuilt under it's parent.
   *
   * Function tests CRM_Core_BAO_Navigation::rebuildReportsNavigation.
   */
  public function testUpdateExistingReportMenuLink(): void {
    $url = 'civicrm/report/instance/' . $this->getFirstReportInstanceID();
    $url_params = 'reset=1';
    $existing_nav = CRM_Core_BAO_Navigation::getNavItemByUrl($url, $url_params);

    $this->assertNotEquals(FALSE, $existing_nav);
    // Move it under some other menu item.
    $otherParentID = (int) CRM_Core_DAO::singleValueQuery('SELECT MIN(id) FROM civicrm_navigation WHERE domain_id = %1', [1 => [CRM_Core_Config::domainID(), 'Positive']]);
    $existing_nav->parent_id = $otherParentID;
    $existing_nav->save();
    CRM_Core_BAO_Navigation::rebuildReportsNavigation(CRM_Core_Config::domainID());
    $parent_url = 'civicrm/report/list';
    $parent_url_params = 'compid=99&reset=1';
    $reportsMenu = CRM_Core_BAO_Navigation::createOrUpdateTopLevelReportsNavItem(CRM_Core_Config::domainID());
    $parent_nav = CRM_Core_BAO_Navigation::getNavItemByUrl($parent_url, $parent_url_params, $reportsMenu->id);
    $this->assertNotEquals($parent_nav->id, $otherParentID);
    $changed_existing_nav = new CRM_Core_BAO_Navigation();
    $changed_existing_nav->id = $existing_nav->id;
    $changed_existing_nav->find(TRUE);
    $this->assertEquals($changed_existing_nav->parent_id, $parent_nav->id);
  }

  /**
   * Test that a navigation item can be retrieved by it's url.
   */
  public function testGetNavItemByUrl(): void {
    $random_string = bin2hex(random_bytes(4));
    $name = "Test Menu Link {$random_string}";
    $url = "civicrm/test/{$random_string}";
    $url_params = "reset=1";
    $params = [
      'name' => $name,
      'label' => $name,
      'url' => "{$url}?{$url_params}",
      'parent_id' => NULL,
      'is_active' => TRUE,
      'permission' => [
        'access CiviCRM',
      ],
    ];
    CRM_Core_BAO_Navigation::add($params);
    $new_nav = CRM_Core_BAO_Navigation::getNavItemByUrl($url, $url_params);
    $this->assertNotNull($new_nav->id);
    $new_nav->delete();
  }

  /**
   * Test that a navigation item can be retrieved by it's url with a wildcard.
   *
   * We want to be able to get a report url with OR without the output=criteria since
   * that is part of the navigation but not the instance.
   */
  public function testGetNavItemByUrlWildcard(): void {
    $random_string = bin2hex(random_bytes(4));
    $name = "Test Menu Link {$random_string}";
    $url = "civicrm/test/{$random_string}";
    $url_params = "reset=1&output=criteria";
    $params = [
      'name' => $name,
      'label' => $name,
      'url' => "{$url}?{$url_params}",
      'parent_id' => NULL,
      'is_active' => TRUE,
      'permission' => [
        'access CiviCRM',
      ],
    ];
    CRM_Core_BAO_Navigation::add($params);
    $new_nav = CRM_Core_BAO_Navigation::getNavItemByUrl($url, 'reset=1%');
    $this->assertNotNull($new_nav->id);
    $new_nav->delete();
  }

  /**
   * Get a count of report instances.
   *
   * @return int
   */

  /**
   * Get the id of the first report instance of the current domain.
   *
   * @return int
   */
  private function getFirstReportInstanceID(): int {
    return (int) CRM_Core_DAO::singleValueQuery('SELECT MIN(id) FROM civicrm_report_instance WHERE domain_id = %1', [1 => [CRM_Core_Config::domainID(), 'Positive']]);
  }

  protected function getCountReportInstances() {
    return CRM_Core_DAO::singleValueQuery(
      "SELECT count(*) FROM civicrm_navigation WHERE url LIKE 'civicrm/report/instance/%'");
  }

  /**
   * Get a count of navigation items that match the url.
   * @param string $url
   *
   * @return int
   */
  protected function getCountURL($url) {
    return CRM_Core_DAO::singleValueQuery(
      "SELECT count(*) FROM civicrm_navigation WHERE url ='{$url}'");
  }

  /**
   * Run fixNavigationMenu() on a menu which already has navIDs
   * everywhere. They should be unchanged.
   */
  public function testFixNavigationMenu_preserveIDs(): void {
    $input[10] = [
      'attributes' => [
        'label' => 'Custom Menu Entry',
        'parentID' => NULL,
        'navID' => 10,
        'active' => 1,
      ],
      'child' => [
        '11' => [
          'attributes' => [
            'label' => 'Custom Child Menu',
            'parentID' => 10,
            'navID' => 11,
          ],
          'child' => NULL,
        ],
      ],
    ];

    $output = $input;
    CRM_Core_BAO_Navigation::fixNavigationMenu($output);

    $this->assertNull($output[10]['attributes']['parentID']);
    $this->assertSame(10, $output[10]['attributes']['navID']);
    $this->assertSame(10, $output[10]['child'][11]['attributes']['parentID']);
    $this->assertSame(11, $output[10]['child'][11]['attributes']['navID']);
  }

  /**
   * Run fixNavigationMenu() on a menu which is missing some navIDs. They
   * should be filled in, and others should be preserved.
   */
  public function testFixNavigationMenu_inferIDs(): void {
    $input[10] = [
      'attributes' => [
        'label' => 'Custom Menu Entry',
        'parentID' => NULL,
        'navID' => 10,
        'active' => 1,
      ],
      'child' => [
        '0' => [
          'attributes' => [
            'label' => 'Custom Child Menu',
          ],
          'child' => NULL,
        ],
        '100' => [
          'attributes' => [
            'label' => 'Custom Child Menu 2',
            'navID' => 100,
          ],
          'child' => NULL,
        ],
      ],
    ];

    $output = $input;
    CRM_Core_BAO_Navigation::fixNavigationMenu($output);

    $this->assertSame('Custom Menu Entry', $output[10]['attributes']['label']);
    $this->assertNull($output[10]['attributes']['parentID']);
    $this->assertSame(10, $output[10]['attributes']['navID']);

    $this->assertSame('Custom Child Menu', $output[10]['child'][101]['attributes']['label']);
    $this->assertSame(10, $output[10]['child'][101]['attributes']['parentID']);
    $this->assertSame(101, $output[10]['child'][101]['attributes']['navID']);

    $this->assertSame('Custom Child Menu 2', $output[10]['child'][100]['attributes']['label']);
    $this->assertSame(10, $output[10]['child'][100]['attributes']['parentID']);
    $this->assertSame(100, $output[10]['child'][100]['attributes']['navID']);
  }

  public function testFixNavigationMenu_inferIDs_deep(): void {
    $input[10] = [
      'attributes' => [
        'label' => 'Custom Menu Entry',
        'parentID' => NULL,
        'navID' => 10,
        'active' => 1,
      ],
      'child' => [
        '0' => [
          'attributes' => [
            'label' => 'Custom Child Menu',
          ],
          'child' => [
            '100' => [
              'attributes' => [
                'label' => 'Custom Child Menu 2',
                'navID' => 100,
              ],
              'child' => NULL,
            ],
          ],
        ],
      ],
    ];

    $output = $input;
    CRM_Core_BAO_Navigation::fixNavigationMenu($output);

    $this->assertSame('Custom Menu Entry', $output[10]['attributes']['label']);
    $this->assertNull($output[10]['attributes']['parentID']);
    $this->assertSame(10, $output[10]['attributes']['navID']);

    $this->assertSame('Custom Child Menu', $output[10]['child'][101]['attributes']['label']);
    $this->assertSame(10, $output[10]['child'][101]['attributes']['parentID']);
    $this->assertSame(101, $output[10]['child'][101]['attributes']['navID']);

    $this->assertSame('Custom Child Menu 2', $output[10]['child'][101]['child'][100]['attributes']['label']);
    $this->assertSame(101, $output[10]['child'][101]['child'][100]['attributes']['parentID']);
    $this->assertSame(100, $output[10]['child'][101]['child'][100]['attributes']['navID']);
  }

  /**
   * Tests that permissions and component status are checked with the correct operator.
   */
  public function testCheckPermissions(): void {
    $menuItem = [
      'permission' => 'access CiviCRM, access CiviContribute',
      'operator' => 'AND',
    ];
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviContribute');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviContribute'];
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($menuItem));

    CRM_Core_BAO_ConfigSetting::disableComponent('CiviContribute');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviContribute'];
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($menuItem));

    CRM_Core_BAO_ConfigSetting::enableComponent('CiviContribute');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviContribute'];
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($menuItem));

    $menuItem['operator'] = 'OR';
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($menuItem));

    CRM_Core_BAO_ConfigSetting::disableComponent('CiviContribute');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviContribute'];
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($menuItem));

    CRM_Core_BAO_ConfigSetting::enableComponent('CiviMail');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviMail', 'delete in CiviMail'];
    $menuItem = [
      'permission' => 'access CiviMail, delete in CiviMail',
      'operator' => 'AND',
    ];
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($menuItem));
    $menuItem['operator'] = 'OR';
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($menuItem));
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['delete in CiviMail'];
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($menuItem));
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($menuItem));
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviMail');
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviMail');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviMail', 'delete in CiviMail'];
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($menuItem));
  }

  /**
   * Test Payment Processors navigation menu permissions for standalone and admin roles.
   */
  public function testPaymentProcessorNavigationPermissions(): void {
    $findUrls = static function(array $tree) use (&$findUrls): array {
      $urls = [];
      foreach ($tree as $item) {
        if (!empty($item['attributes']['url'])) {
          $urls[] = $item['attributes']['url'];
        }
        if (!empty($item['child'])) {
          $urls = array_merge($urls, $findUrls($item['child']));
        }
      }
      return $urls;
    };

    $rawTree = CRM_Core_BAO_Navigation::buildNavigationTree(CRM_Core_Config::domainID());

    // Standalone 'administer payment processors' sees Payment Processors under Administer > System Settings.
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer payment processors'];
    $tree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($tree);
    $ppUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/paymentProcessor'));
    $this->assertCount(1, $ppUrls);

    // 'administer CiviCRM' without 'administer payment processors' does not see any Payment Processors links.
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM'];
    $tree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($tree);
    $ppUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/paymentProcessor'));
    $this->assertSame([], $ppUrls);
  }

  /**
   * Test 'administer CiviCRM data' navigation menu visibility for Relationship Types and Contact Types.
   */
  public function testAdminDataNavigationPermissions(): void {
    $findUrls = static function(array $tree) use (&$findUrls): array {
      $urls = [];
      foreach ($tree as $item) {
        if (!empty($item['attributes']['url'])) {
          $urls[] = $item['attributes']['url'];
        }
        if (!empty($item['child'])) {
          $urls = array_merge($urls, $findUrls($item['child']));
        }
      }
      return $urls;
    };

    $rawTree = CRM_Core_BAO_Navigation::buildNavigationTree(CRM_Core_Config::domainID());

    // 'administer CiviCRM data' sees Relationship Types and Contact Types under Administer > Customize Data and Screens.
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM data'];
    $tree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($tree);
    $relTypeUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/reltype'));
    $this->assertCount(1, $relTypeUrls);
    $subtypeUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/options/subtype'));
    $this->assertCount(1, $subtypeUrls);

    // 'administer CiviCRM system' does not see Relationship Types or Contact Types.
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM system'];
    $tree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($tree);
    $relTypeUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/reltype'));
    $this->assertSame([], $relTypeUrls);
    $subtypeUrls = array_filter($findUrls($tree), fn($u) => str_contains($u, 'civicrm/admin/options/subtype'));
    $this->assertSame([], $subtypeUrls);
  }

  /**
   * Verify data/system separation across admin navigation items.
   */
  public function testAdminDataAndSystemNavigationPermissions(): void {
    $findUrls = function (array $items) use (&$findUrls): array {
      $urls = [];
      foreach ($items as $item) {
        if (!empty($item['attributes']['url'])) {
          $urls[] = $item['attributes']['url'];
        }
        if (!empty($item['child'])) {
          $urls = array_merge($urls, $findUrls($item['child']));
        }
      }
      return $urls;
    };
    $hasUrlPrefix = fn(array $urls, string $prefix): bool => !empty(array_filter(
      $urls,
      fn($u) => str_starts_with(strtok($u, '?&'), $prefix) && strtok($u, '?&') === $prefix
    ));

    $rawTree = CRM_Core_BAO_Navigation::buildNavigationTree(CRM_Core_Config::domainID());

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM data'];
    $dataTree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($dataTree);
    $dataUrls = $findUrls($dataTree);
    foreach ([
      'civicrm/admin/custom/group',
      'civicrm/admin/uf/group',
      'civicrm/admin/options',
      'civicrm/admin/locationType',
      'civicrm/admin/menu',
      'civicrm/admin/domain',
      'civicrm/admin/scheduleReminders',
      'civicrm/admin/labelFormats',
      'civicrm/admin/pdfFormats',
      'civicrm/admin/mapping',
      'civicrm/admin/setting/preferences/address',
      'civicrm/admin/setting/preferences/display',
      'civicrm/admin/setting/preferences/date',
      'civicrm/admin/setting/search',
      'civicrm/admin/options/wordreplacements',
    ] as $url) {
      $this->assertTrue($hasUrlPrefix($dataUrls, $url), "Expected 'administer CiviCRM data' to see $url");
    }
    foreach ([
      'civicrm/admin/extensions',
      'civicrm/admin/job',
      'civicrm/admin/setting/smtp',
      'civicrm/admin/options/site_email_address',
      'civicrm/admin/access',
      'civicrm/admin/synchUser',
    ] as $url) {
      $this->assertFalse($hasUrlPrefix($dataUrls, $url), "Did not expect 'administer CiviCRM data' to see $url");
    }

    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['administer CiviCRM system'];
    $systemTree = $rawTree;
    CRM_Core_BAO_Navigation::filterByPermission($systemTree);
    $systemUrls = $findUrls($systemTree);
    foreach ([
      'civicrm/admin/extensions',
      'civicrm/admin/job',
      'civicrm/admin/setting/smtp',
      'civicrm/admin/setting/debug',
      'civicrm/admin/setting/path',
      'civicrm/admin/setting/url',
      'civicrm/admin/setting/uf',
      'civicrm/admin/setting/mapping',
      'civicrm/admin/setting/misc',
      'civicrm/admin/setting/preferences/multisite',
      'civicrm/admin/setting/localization',
      'civicrm/admin/setting/date',
      'civicrm/admin/options/safe_file_extension',
      'civicrm/admin/options/site_email_address',
      'civicrm/admin/sms/provider',
    ] as $url) {
      $this->assertTrue($hasUrlPrefix($systemUrls, $url), "Expected 'administer CiviCRM system' to see $url");
    }
    foreach ([
      'civicrm/admin/reltype',
      'civicrm/admin/uf/group',
      'civicrm/admin/locationType',
      'civicrm/admin/domain',
      'civicrm/admin/access',
      'civicrm/admin/synchUser',
    ] as $url) {
      $this->assertFalse($hasUrlPrefix($systemUrls, $url), "Did not expect 'administer CiviCRM system' to see $url");
    }
  }

}
