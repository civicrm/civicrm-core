<?php

/**
 * Class CRM_Utils_HookTest
 * @group headless
 */
class CRM_Utils_HookTest extends CiviUnitTestCase {

  /**
   * @var object|null
   */
  public static $activeTest = NULL;

  /**
   * @var array
   */
  public $fakeModules;

  /**
   * @var array
   */
  public $log;

  /**
   * @var CRM_Utils_Hook_UnitTests
   */
  public $hook;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
    $this->fakeModules = [
      'hooktesta',
      'hooktestb',
      'hooktestc',
      'hooktestd',
      'hookteste',
    ];
    // our goal is to test a helper in CRM_Utils_Hook, but we need a concrete class
    $this->hook = new CRM_Utils_Hook_UnitTests();
    $this->log = [];
    self::$activeTest = $this;
  }

  public function tearDown(): void {
    self::$activeTest = $this;
    parent::tearDown();
  }

  /**
   * Verify that runHooks() is reentrant by invoking one hook which calls another hooks
   */
  public function testRunHooks_reentrancy(): void {
    $arg1 = 'whatever';
    $null = NULL;
    $this->hook->runHooks($this->fakeModules, 'civicrm_testRunHooks_outer', 1, $arg1, $null, $null, $null, $null, $null);
    $this->assertEquals(
      [
        'a-outer',
        'b-outer-1',
        'a-inner',
        'b-inner',
        'b-outer-2',
        'c-outer',
      ],
      $this->log
    );
  }

  /**
   * Verify that the results of runHooks() are correctly merged
   */
  public function testRunHooks_merge(): void {
    $null = NULL;
    $result = $this->hook->runHooks($this->fakeModules, 'civicrm_testRunHooks_merge', 0, $null, $null, $null, $null, $null, $null);
    $this->assertEquals(
      [
        'from-module-a1',
        'from-module-a2',
        'from-module-e',
      ],
      $result
    );
  }

  /**
   * Verify CRM_Utils_Hook_DrupalBase includes CiviCRM modules whether or not
   * Drupal's module list includes 'civicrm', and rebuilds cleanly after CMS boot.
   */
  public function testDrupalBaseBuildModuleList(): void {
    $makeHook = function (?array $drupalModules, array $civiModules) {
      return new class($drupalModules, $civiModules) extends CRM_Utils_Hook_DrupalBase {

        public ?array $drupalModuleList;

        public array $civiModuleList;

        public ?array $invokedModules = NULL;

        public function __construct(?array $drupalModules, array $civiModules) {
          parent::__construct();
          $this->drupalModuleList = $drupalModules;
          $this->civiModuleList = $civiModules;
        }

        protected function getDrupalModules() {
          return $this->drupalModuleList;
        }

        public function requireCiviModules(&$moduleList) {
          foreach ($this->civiModuleList as $module) {
            $moduleList[$module] = $module;
          }
        }

        public function runHooks(
          $civiModules, $fnSuffix, $numParams,
          &$arg1, &$arg2, &$arg3, &$arg4, &$arg5, &$arg6
        ) {
          $this->invokedModules = $civiModules;
          return TRUE;
        }

      };
    };

    $null = NULL;

    // Drupal booted with 'civicrm' enabled: CiviCRM modules inserted after 'civicrm'.
    $hook = $makeHook(['system', 'civicrm', 'user'], ['flexmailer', 'search_kit']);
    $hook->invokeViaUF(0, $null, $null, $null, $null, $null, $null, 'civicrm_scanClasses');
    $this->assertSame([
      'system' => 'system',
      'civicrm' => 'civicrm',
      'flexmailer' => 'flexmailer',
      'search_kit' => 'search_kit',
      'user' => 'user',
    ], $hook->invokedModules);

    // Drupal booted before 'civicrm' module is enabled (e.g. during installation):
    // CiviCRM modules must still be included.
    $hook = $makeHook(['system', 'user'], ['flexmailer', 'search_kit']);
    $hook->invokeViaUF(0, $null, $null, $null, $null, $null, $null, 'civicrm_scanClasses');
    $this->assertSame([
      'system' => 'system',
      'user' => 'user',
      'flexmailer' => 'flexmailer',
      'search_kit' => 'search_kit',
    ], $hook->invokedModules);

    // Pre-CMS boot (drupalModules === NULL) followed by post-CMS boot:
    // rebuilds in CRM-12370 order once Drupal modules become available.
    $hook = $makeHook(NULL, ['flexmailer', 'search_kit']);
    $hook->invokeViaUF(0, $null, $null, $null, $null, $null, $null, 'civicrm_scanClasses');
    $this->assertSame([
      'flexmailer' => 'flexmailer',
      'search_kit' => 'search_kit',
    ], $hook->invokedModules);

    $hook->drupalModuleList = ['system', 'civicrm', 'user'];
    $hook->invokeViaUF(0, $null, $null, $null, $null, $null, $null, 'civicrm_scanClasses');
    $this->assertSame([
      'system' => 'system',
      'civicrm' => 'civicrm',
      'flexmailer' => 'flexmailer',
      'search_kit' => 'search_kit',
      'user' => 'user',
    ], $hook->invokedModules);
  }

}

/* --- Library of test hook implementations --- */

/**
 * Implements hook_civicrm_testRunHooks_outer().
 */
function hooktesta_civicrm_testRunHooks_outer() {
  $test = CRM_Utils_HookTest::$activeTest;
  $test->log[] = 'a-outer';
}

function hooktestb_civicrm_testRunHooks_outer() {
  $test = CRM_Utils_HookTest::$activeTest;
  $test->log[] = 'b-outer-1';
  $null = NULL;
  $test->hook->runHooks($test->fakeModules, 'civicrm_testRunHooks_inner', 0, $null, $null, $null, $null, $null, $null);
  $test->log[] = 'b-outer-2';
}

function hooktestc_civicrm_testRunHooks_outer() {
  $test = CRM_Utils_HookTest::$activeTest;
  $test->log[] = 'c-outer';
}

function hooktesta_civicrm_testRunHooks_inner() {
  $test = CRM_Utils_HookTest::$activeTest;
  $test->log[] = 'a-inner';
}

function hooktestb_civicrm_testRunHooks_inner() {
  $test = CRM_Utils_HookTest::$activeTest;
  $test->log[] = 'b-inner';
}

/**
 * @return array
 */
function hooktesta_civicrm_testRunHooks_merge() {
  return ['from-module-a1', 'from-module-a2'];
}

// OMIT: function hooktestb_civicrm_testRunHooks_merge

/**
 * Implements hook_civicrm_testRunHooks_merge().
 */
function hooktestc_civicrm_testRunHooks_merge() {
  return [];
}

/**
 * @return null
 */
function hooktestd_civicrm_testRunHooks_merge() {
  return NULL;
}

/**
 * @return array
 */
function hookteste_civicrm_testRunHooks_merge() {
  return ['from-module-e'];
}
