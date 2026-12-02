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

namespace Civi\Core;

use Civi\Test\Invasive;

/**
 * Each runtime (CLI, each vhost) keeps its own class index; a flush in any runtime reaches all of them.
 *
 * A new cache object per step stands for a separate request.
 *
 * @group headless
 */
class ClassScannerTest extends \CiviUnitTestCase {

  private ?string $originalRuntimeId;

  public function setUp(): void {
    parent::setUp();
    $this->originalRuntimeId = \Civi::$statics[\CRM_Core_Config_Runtime::class]['id'] ?? NULL;
  }

  protected function tearDown(): void {
    $this->useRuntime('cli');
    $this->createIndexCache()->flush();
    \Civi::$statics[\CRM_Core_Config_Runtime::class]['id'] = $this->originalRuntimeId;
    parent::tearDown();
  }

  public function testFlushInOneRuntimeClearsTheIndexOfAnother(): void {
    $this->useRuntime('web');
    $this->createIndexCache()->set('knownInterfaces', ['Civi\Core\HookInterface']);

    $this->useRuntime('cli');
    $this->createIndexCache()->flush();

    $this->useRuntime('web');
    $this->assertNull($this->createIndexCache()->get('knownInterfaces'));
  }

  public function testFlushClearsTheIndexOfTheSameRuntime(): void {
    $this->useRuntime('web');
    $this->createIndexCache()->set('knownInterfaces', ['Civi\Core\HookInterface']);
    $this->createIndexCache()->flush();
    $this->assertNull($this->createIndexCache()->get('knownInterfaces'));
  }

  public function testRuntimesKeepSeparateIndexEntries(): void {
    $this->useRuntime('web');
    $webKey = Invasive::call([ClassScanner::class, 'indexKey'], ['knownInterfaces']);
    $this->useRuntime('cli');
    $cliKey = Invasive::call([ClassScanner::class, 'indexKey'], ['knownInterfaces']);
    $this->assertNotSame($webKey, $cliKey);
  }

  private function useRuntime(string $id): void {
    \Civi::$statics[\CRM_Core_Config_Runtime::class]['id'] = md5($id);
  }

  private function createIndexCache(): \CRM_Utils_Cache_Interface {
    return Invasive::call([ClassScanner::class, 'createIndexCache']);
  }

}
