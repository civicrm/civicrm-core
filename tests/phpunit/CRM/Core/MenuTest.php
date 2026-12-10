<?php

/**
 * Class CRM_Core_MenuTest
 * @group headless
 */
class CRM_Core_MenuTest extends CiviUnitTestCase {

  public function testReadXML(): void {
    $xmlString = '<?xml version="1.0" encoding="iso-8859-1" ?>
    <menu>
      <item>
         <path>civicrm/foo/bar</path>
         <title>Foo Bar</title>
         <desc>The foo is one with the bar.</desc>
         <page_callback>CRM_Foo_Page_Bar</page_callback>
         <adminGroup>Customize Data and Screens</adminGroup>
      </item>
    </menu>
    ';
    $xml = simplexml_load_string($xmlString);
    $menu = [];
    CRM_Core_Menu::readXML($xml, $menu);
    $this->assertTrue(isset($menu['civicrm/foo/bar']));
    $this->assertSame('Foo Bar', $menu['civicrm/foo/bar']['title']);
    $this->assertSame('The foo is one with the bar.', $menu['civicrm/foo/bar']['desc']);
    $this->assertSame('CRM_Foo_Page_Bar', $menu['civicrm/foo/bar']['page_callback']);
    $this->assertSame('Customize Data and Screens', $menu['civicrm/foo/bar']['adminGroup']);
    $this->assertTrue(!isset($menu['civicrm/foo/bar']['ids_arguments']));
  }

  public function testReadXML_IDS(): void {
    $xmlString = '<?xml version="1.0" encoding="iso-8859-1" ?>
    <menu>
      <item>
         <path>civicrm/foo/bar</path>
         <title>Foo Bar</title>
         <ids_arguments>
          <json>alpha</json>
          <json>beta</json>
          <exception>gamma</exception>
        </ids_arguments>
      </item>
    </menu>
    ';
    $xml = simplexml_load_string($xmlString);
    $menu = [];
    CRM_Core_Menu::readXML($xml, $menu);
    $this->assertTrue(isset($menu['civicrm/foo/bar']));
    $this->assertSame('Foo Bar', $menu['civicrm/foo/bar']['title']);
    $this->assertEquals(['alpha', 'beta'], $menu['civicrm/foo/bar']['ids_arguments']['json']);
    $this->assertEquals(['gamma'], $menu['civicrm/foo/bar']['ids_arguments']['exceptions']);
    $this->assertEquals([], $menu['civicrm/foo/bar']['ids_arguments']['html']);

    $idsConfig = CRM_Core_IDS::createRouteConfig($menu['civicrm/foo/bar']);
    // XML
    $this->assertTrue(in_array('alpha', $idsConfig['General']['json']));
    // XML
    $this->assertTrue(in_array('beta', $idsConfig['General']['json']));
    // XML
    $this->assertTrue(in_array('gamma', $idsConfig['General']['exceptions']));
    // Inherited
    $this->assertTrue(in_array('thankyou_text', $idsConfig['General']['exceptions']));
  }

  /**
   * Check that novel data elements in the menu are correctly
   * stored and loaded.
   */
  public function testModuleData(): void {
    \Civi::router()->clear();
    $item = \Civi::router()->get('civicrm/case');
    $this->assertFalse(isset($item['ids_arguments']['exceptions']));
    $this->assertFalse(isset($item['whimsy']));

    CRM_Utils_Hook::singleton()->setHook('civicrm_alterMenu', function(&$items) {
      $items['civicrm/case']['ids_arguments']['exceptions'][] = 'foobar';
      $items['civicrm/case']['whimsy'] = 'godliness';
    });

    \Civi::router()->clear();
    $item = \Civi::router()->get('civicrm/case');
    $this->assertTrue(in_array('foobar', $item['ids_arguments']['exceptions']));
    $this->assertSame('godliness', $item['whimsy']);
  }

  /**
   * A PHP error while building one menu item skips that item, not the whole route table.
   */
  public function testBuildSkipsItemWithError(): void {
    CRM_Utils_Hook::singleton()->setHook('civicrm_alterMenu', function(&$items) {
      // An array 'component' makes the component lookup throw a TypeError.
      $items['civicrm/menutest-broken'] = $items['civicrm/dashboard'];
      $items['civicrm/menutest-broken']['component'] = ['CiviContribute'];
    });

    \Civi::router()->clear();
    $item = \Civi::router()->get('civicrm/dashboard');
    $this->assertSame('civicrm/dashboard', $item['path']);
    $this->assertSame('CRM_Contact_Page_DashBoard', $item['page_callback']);
  }

  /**
   * Check that null database fields (such as 'title' for routes without explicit title)
   * are omitted from the route array rather than set to empty string.
   */
  public function testNullValuesOmittedFromRoute(): void {
    $item = CRM_Core_Menu::get('civicrm/search');
    $this->assertArrayNotHasKey('title', $item);
  }

  /**
   * @return array
   */
  public static function pathArguments() {
    // array(0 => string $input, 1 => array $expectedOutput)
    $cases = [];
    //$cases[] = array(NULL, array());
    //$cases[] = array('', array());
    //$cases[] = array('freestanding', array('freestanding' => NULL));
    $cases[] = ['addSequence=1', ['addSequence' => '1']];
    $cases[] = ['attachUpload=1', ['attachUpload' => '1']];
    $cases[] = ['mode=256', ['mode' => '256']];
    $cases[] = [
      'mode=256,addSequence=1,attachUpload=1',
      ['mode' => '256', 'addSequence' => '1', 'attachUpload' => 1],
    ];
    $cases[] = [
      'mode=256,urlToSession=a:b:c:d',
      [
        'mode' => '256',
        'urlToSession' => [
          ['urlVar' => 'a', 'sessionVar' => 'b', 'type' => 'c', 'default' => 'd'],
        ],
      ],
    ];
    $cases[] = [
      'mode=256,urlToSession=a:b:c:d;z:y:x:w',
      [
        'mode' => '256',
        'urlToSession' => [
          ['urlVar' => 'a', 'sessionVar' => 'b', 'type' => 'c', 'default' => 'd'],
          ['urlVar' => 'z', 'sessionVar' => 'y', 'type' => 'x', 'default' => 'w'],
        ],
      ],
    ];
    $cases[] = ['url=whiz!;.:#=%/|+bang?', ['url' => 'whiz!;.:#=%/|+bang?']];
    return $cases;
  }

  /**
   * @param $inputString
   * @param $expectedArray
   * @dataProvider pathArguments
   */
  public function testGetArrayForPathArgs($inputString, $expectedArray) {
    $actual = CRM_Core_Menu::getArrayForPathArgs($inputString);
    $this->assertEquals($expectedArray, $actual);
  }

  public function testIsPublicRoute(): void {
    $this->assertFalse(\CRM_Core_Menu::isPublicRoute('civicrm/contribute'));
    $this->assertTrue(\CRM_Core_Menu::isPublicRoute('civicrm/contribute/transact'));
  }

  /**
   * After the routing table is cleared, isPublicRoute() rebuilds it rather
   * than reporting every route as non-public.
   */
  public function testIsPublicRouteAfterClear(): void {
    \Civi::router()->clear();
    $this->assertTrue(\CRM_Core_Menu::isPublicRoute('civicrm/contribute/transact'));
    $this->assertFalse(\CRM_Core_Menu::isPublicRoute('civicrm/contribute'));
  }

  /**
   * An empty public route index is not cached, e.g. when another request
   * clears the table while isPublicRoute() is reading it.
   */
  public function testIsPublicRouteDoesNotCacheEmptyIndex(): void {
    \CRM_Core_DAO::executeQuery('DELETE FROM civicrm_menu WHERE is_public = 1');
    \Civi::cache('long')->delete('PublicRouteIndex');
    try {
      $this->assertFalse(\CRM_Core_Menu::isPublicRoute('civicrm/contribute/transact'));
      $this->assertNull(\Civi::cache('long')->get('PublicRouteIndex'));
    }
    finally {
      // Put the deleted rows back: the table isn't empty, so it wouldn't rebuild by itself.
      \Civi::router()->clear()->rebuild();
      \Civi::cache('long')->delete('PublicRouteIndex');
    }
  }

  /**
   * Regression guard for the fix: both civicrm_menu writers, store() (TRUNCATE +
   * repopulate) and clear() (TRUNCATE), run under the data.core.menu lock and
   * release it. That is what stops two concurrent rebuilds from colliding on
   * the (path, domain_id) unique key or leaving a partial table. dev/core#6621.
   *
   * This asserts the locking is wired up, not the race itself: reproducing the
   * collision needs two rebuilds interleaving on separate DB connections, and
   * GET_LOCK() is per-connection, so this single-connection test cannot both
   * hold and contend for the lock. The rebuild's lock hold is observed from the
   * civicrm_alterMenu hook, which fires after the TRUNCATE and before the table
   * is repopulated - the exact window the race corrupts - so the probe checks
   * both that the lock is held and that civicrm_menu is empty at that point
   * (isFree() reports a lock held by the current connection as in-use).
   */
  public function testRebuildRunsUnderLock(): void {
    $isFree = fn() => (int) Civi::lockManager()->create('data.core.menu')->isFree();

    $this->assertSame(1, $isFree(), 'the rebuild lock should be free before store()');

    $freeDuringRebuild = NULL;
    $menuRowsDuringRebuild = NULL;
    CRM_Utils_Hook::singleton()->setHook('civicrm_alterMenu', function (&$items) use ($isFree, &$freeDuringRebuild, &$menuRowsDuringRebuild) {
      $freeDuringRebuild = $isFree();
      $menuRowsDuringRebuild = (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_menu');
    });

    CRM_Core_Menu::clear();
    CRM_Core_Menu::rebuild();

    $this->assertSame(0, $freeDuringRebuild, 'rebuild() should hold the rebuild lock while repopulating civicrm_menu');
    $this->assertSame(0, $menuRowsDuringRebuild, 'the lock should be held while civicrm_menu is empty mid-rebuild (the window the race corrupts)');
    $this->assertSame(1, $isFree(), 'rebuild() should release the rebuild lock when finished');

    // clear() is the other writer; it takes the same lock and must release it too.
    CRM_Core_Menu::clear();
    $this->assertSame(1, $isFree(), 'clear() should release the rebuild lock');

    // Leave the route table populated for subsequent tests.
    CRM_Core_Menu::rebuild();
  }

  /**
   * A rebuild that fails part way leaves no routes behind, so the next request rebuilds the
   * table instead of routing on a partial one.
   */
  public function testFailedRebuildLeavesNoPartialTable(): void {
    $saved = 0;
    CRM_Utils_Hook::singleton()->setHook('civicrm_postSave_civicrm_menu', function ($dao) use (&$saved) {
      if (++$saved === 100) {
        throw new CRM_Core_Exception('Simulated failure while saving routes');
      }
    });

    CRM_Core_Menu::clear();
    try {
      CRM_Core_Menu::rebuild();
      $this->fail('rebuild() should pass on the failure');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('Simulated failure while saving routes', $e->getMessage());
    }
    $this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_menu'));
  }

  /**
   * A rebuild that fails inside a caller's transaction leaves the caller's work to the caller.
   */
  public function testFailedRebuildKeepsCallerTransaction(): void {
    CRM_Utils_Hook::singleton()->setHook('civicrm_postSave_civicrm_menu', function ($dao) {
      throw new CRM_Core_Exception('Simulated failure while saving routes');
    });

    CRM_Core_Menu::clear();
    $transaction = new CRM_Core_Transaction();
    $contactId = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Route'])['id'];
    try {
      CRM_Core_Menu::rebuild();
      $this->fail('rebuild() should pass on the failure');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('Simulated failure while saving routes', $e->getMessage());
    }
    $transaction->commit();

    $this->assertSame(1, (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_contact WHERE id = %1', [1 => [$contactId, 'Integer']]));
  }

  public function tearDown(): void {
    $this->resetHooks();
    try {
      CRM_Core_Menu::clear();
      CRM_Core_Menu::rebuild();
    }
    finally {
      parent::tearDown();
    }
  }

  /**
   * rebuild rebuilds an empty route table but leaves a populated one alone.
   */
  public function testRebuildOnlyIfEmpty(): void {
    $rebuilt = FALSE;
    // Flag if save() has run
    CRM_Utils_Hook::singleton()->setHook('civicrm_alterMenu', function (&$items) use (&$rebuilt) {
      $rebuilt = TRUE;
    });

    CRM_Core_Menu::clear();
    CRM_Core_Menu::rebuild();
    $this->assertTrue($rebuilt, 'rebuild() should rebuild an empty table');

    $rebuilt = FALSE;
    CRM_Core_Menu::rebuild();
    $this->assertFalse($rebuilt, 'rebuild() should skip a populated table');
  }

  /**
   * People seem very determined to blank out the admin console page.
   */
  public function testGetAdminLinksAfterSystemFlush(): void {
    CRM_Core_Menu::clear();
    CRM_Core_Menu::rebuild();
    Civi::rebuild(['system' => TRUE])->execute();
    $this->assertGreaterThan(0, (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_menu'));
    $links = CRM_Core_Menu::getAdminLinks();
    $this->assertNotEmpty($links['System Settings']['fields'] ?? NULL);
  }

  /**
   * Verify admin XML routes declare explicit access arguments and follow permission tier rules.
   */
  public function testAdminMenuAccessArguments(): void {
    $root = dirname(__DIR__, 4);
    $xmlFiles = array_merge(
      glob($root . '/CRM/*/xml/Menu/*.xml'),
      glob($root . '/ext/*/xml/Menu/*.xml')
    );
    $this->assertNotEmpty($xmlFiles);

    $allowedAdministerCiviCRM = [
      'civicrm/admin',
      'civicrm/admin/configtask',
      'civicrm/admin/access',
      'civicrm/admin/access/wp-permissions',
      'civicrm/admin/synchUser',
      'civicrm/admin/options/acl_role',
    ];

    foreach ($xmlFiles as $file) {
      $xml = simplexml_load_file($file);
      $this->assertNotFalse($xml, "Invalid XML in $file");
      foreach ($xml->item as $item) {
        $path = trim((string) $item->path);
        if (!str_starts_with($path, 'civicrm/admin')) {
          continue;
        }
        $accessCallback = trim((string) $item->access_callback);
        $accessArgs = trim((string) $item->access_arguments);
        $this->assertTrue(
          $accessCallback !== '' || $accessArgs !== '',
          "$path ($file) must explicitly declare access_arguments or access_callback"
        );
        if ($accessArgs === '') {
          continue;
        }
        $this->assertFalse(
          str_contains($accessArgs, 'administer CiviCRM system') && str_contains($accessArgs, 'administer CiviCRM data'),
          "$path ($file) must not AND administer CiviCRM system with administer CiviCRM data: $accessArgs"
        );
        if (str_contains($accessArgs, ',') && str_contains($accessArgs, 'administer ')) {
          $this->assertStringNotContainsString(
            'access CiviCRM',
            $accessArgs,
            "$path ($file) must not AND access CiviCRM with administer *: $accessArgs"
          );
        }
        if (preg_match('/\badminister CiviCRM\b(?![a-z ])/i', $accessArgs) || str_ends_with($accessArgs, 'administer CiviCRM')) {
          $this->assertContains(
            $path,
            $allowedAdministerCiviCRM,
            "$path ($file) should use a specific tier instead of administer CiviCRM: $accessArgs"
          );
        }
      }
    }
  }

}
