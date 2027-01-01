<?php

/**
 * Class CRM_Utils_Check_Component_EnvTest
 * @package CiviCRM
 * @subpackage CRM_Utils_Type
 * @group headless
 */
class CRM_Utils_Check_Component_EnvTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  /**
   * File check test should fail if reached maximum timeout.
   * @throws \GuzzleHttp\Exception\GuzzleException
   */
  public function testResourceUrlCheck(): void {
    $check = new CRM_Utils_Check_Component_Env();
    $failRequest = $check->fileExists('https://civicrm.org', 0.001);
    $successRequest = $check->fileExists('https://civicrm.org', 0);

    $this->assertFalse($failRequest, 'Request should fail for minimum timeout.');
    $this->assertTrue($successRequest, 'Request should not fail for infinite timeout.');

  }

  /**
   * @return array
   */
  public static function databaseVersions(): array {
    return [
      'MySQL below recommended' => ['5.7.44-log', TRUE],
      'MySQL recommended' => ['8.0.36', FALSE],
      'MariaDB below recommended' => ['10.3.39-MariaDB-0+deb10u2', TRUE],
      'MariaDB recommended' => ['10.11.6-MariaDB-0+deb12u1', FALSE],
    ];
  }

  /**
   * MySQL and MariaDB are each compared with their own recommended version.
   *
   * @dataProvider databaseVersions
   */
  public function testCheckMysqlVersion(string $version, bool $expectWarning): void {
    $original = CRM_Utils_SQL::getDatabaseVersion();
    Civi::$statics['CRM_Utils_SQL::getDatabaseVersion'] = $version;
    try {
      $messages = (new CRM_Utils_Check_Component_Env())->checkMysqlVersion();
    }
    finally {
      Civi::$statics['CRM_Utils_SQL::getDatabaseVersion'] = $original;
    }
    $this->assertCount($expectWarning ? 1 : 0, $messages);
  }

  /**
   * The warning names the database type and version and the upcoming requirement.
   */
  public function testCheckMysqlVersionMessage(): void {
    $original = CRM_Utils_SQL::getDatabaseVersion();
    Civi::$statics['CRM_Utils_SQL::getDatabaseVersion'] = '10.3.39-MariaDB-0+deb10u2';
    try {
      $messages = (new CRM_Utils_Check_Component_Env())->checkMysqlVersion();
    }
    finally {
      Civi::$statics['CRM_Utils_SQL::getDatabaseVersion'] = $original;
    }
    $this->assertSame(sprintf('This system uses MariaDB v10.3.39. CiviCRM v%s+ will require MySQL v%s+ or MariaDB v%s+.',
      CRM_Upgrade_Incremental_General::CIVI_VER_REQUIRING_RECOMMENDED_DB,
      CRM_Upgrade_Incremental_General::MIN_RECOMMENDED_MYSQL_VER,
      CRM_Upgrade_Incremental_General::MIN_RECOMMENDED_MARIADB_VER
    ), $messages[0]->getMessage());
  }

  /**
   * Test legacy extension type status check warning message.
   */
  public function testCheckExtensionTypes(): void {
    $originalSystem = CRM_Extension_System::singleton();

    $mapperMock = $this->createMock('CRM_Extension_Mapper');
    $managerMock = $this->createMock('CRM_Extension_Manager');

    $managerMock->method('getStatuses')->willReturn([
      'my_module_ext' => CRM_Extension_Manager::STATUS_INSTALLED,
      'my_legacy_ext' => CRM_Extension_Manager::STATUS_INSTALLED,
      'my_disabled_legacy_ext' => CRM_Extension_Manager::STATUS_DISABLED,
    ]);

    $mapperMock->method('keyToInfo')->willReturnCallback(function($key) {
      if ($key === 'my_module_ext') {
        return new CRM_Extension_Info('my_module_ext', 'module');
      }
      if ($key === 'my_legacy_ext') {
        return new CRM_Extension_Info('my_legacy_ext', 'payment');
      }
      if ($key === 'my_disabled_legacy_ext') {
        return new CRM_Extension_Info('my_disabled_legacy_ext', 'report');
      }
      throw new CRM_Extension_Exception("Unknown extension");
    });

    $systemMock = $this->getMockBuilder('CRM_Extension_System')
      ->disableOriginalConstructor()
      ->getMock();
    $systemMock->method('getMapper')->willReturn($mapperMock);
    $systemMock->method('getManager')->willReturn($managerMock);

    CRM_Extension_System::setSingleton($systemMock);

    try {
      $check = new CRM_Utils_Check_Component_Env();
      $messages = $check->checkExtensionTypes();

      $this->assertCount(1, $messages);
      $message = $messages[0];
      $this->assertSame('checkExtensionTypes_my_legacy_ext', $message->getName());
      $this->assertStringContainsString('extension "my_legacy_ext" uses legacy type "payment"', $message->getMessage());
      $this->assertSame('warning', $message->getSeverity());
    }
    finally {
      CRM_Extension_System::setSingleton($originalSystem);
    }
  }

  /**
   * If the check stops before looking at updates, it doesn't need temporary storage.
   */
  public function testCheckExtensionsReturnsEarlyWithoutTemporaryStorage(): void {
    $system = $this->createExtensionSystemWithUpdate(FALSE);
    $this->makeTemporaryStorageUnavailable($system);

    $messages = $this->runCheckExtensions($system, TRUE);

    $this->assertSame(['Extensions check disabled'], $this->getMessageTitles($messages));
  }

  /**
   * If downloads are disabled, updates are reported without needing temporary storage.
   */
  public function testCheckExtensionsDownloadsDisabledWithoutTemporaryStorage(): void {
    $system = $this->createExtensionSystemWithUpdate(TRUE);
    $this->makeTemporaryStorageUnavailable($system);
    $system->getMapper()->expects($this->once())
      ->method('getUpgradeLink')
      ->with($this->anything(), $this->anything(), $this->identicalTo(FALSE))
      ->willReturn('Version 2.0 available');

    $messages = $this->runCheckExtensions($system, FALSE);

    $this->assertSame(['Extension Update Available'], $this->getMessageTitles($messages));
    $this->assertStringContainsString('Version 2.0 available', $messages[0]->getMessage());
  }

  /**
   * If downloads are enabled, the downloader decides whether to offer an upgrade link.
   */
  public function testCheckExtensionsDownloadsEnabledUsesDownloaderForUpdates(): void {
    $system = $this->createExtensionSystemWithUpdate(TRUE);
    $downloader = $this->createMock('CRM_Extension_Downloader');
    $downloader->method('extensionDirectoryWritable')->willReturn(TRUE);
    $system->expects($this->once())->method('getDownloader')->willReturn($downloader);
    $system->getMapper()->expects($this->once())
      ->method('getUpgradeLink')
      ->with($this->anything(), $this->anything(), $this->identicalTo(TRUE))
      ->willReturn('Upgrade to version 2.0');

    $messages = $this->runCheckExtensions($system, TRUE);

    $this->assertSame(['Extension Update Available'], $this->getMessageTitles($messages));
    $this->assertStringContainsString('Upgrade to version 2.0', $messages[0]->getMessage());
  }

  /**
   * Mock an extension system with one installed extension, for which the remote repository has an update.
   *
   * @return CRM_Extension_System&\PHPUnit\Framework\MockObject\MockObject
   */
  private function createExtensionSystemWithUpdate(bool $isBrowserEnabled): CRM_Extension_System {
    $installed = new CRM_Extension_Info('my_ext', 'module', 'My Extension', 'my_ext');
    $installed->version = '1.0';
    $remote = new CRM_Extension_Info('my_ext', 'module', 'My Extension', 'my_ext');
    $remote->version = '2.0';

    $mapper = $this->createMock('CRM_Extension_Mapper');
    $mapper->method('keyToInfo')->willReturn($installed);
    $mapper->method('getKeysByTag')->willReturn([]);

    $manager = $this->createMock('CRM_Extension_Manager');
    $manager->method('getStatuses')->willReturn(['my_ext' => CRM_Extension_Manager::STATUS_INSTALLED]);
    $manager->method('getStatus')->willReturn(CRM_Extension_Manager::STATUS_INSTALLED);

    $browser = $this->createMock('CRM_Extension_Browser');
    $browser->method('isEnabled')->willReturn($isBrowserEnabled);
    $browser->method('getExtensions')->willReturn(['my_ext' => $remote]);

    $system = $this->createMock('CRM_Extension_System');
    $system->method('getMapper')->willReturn($mapper);
    $system->method('getManager')->willReturn($manager);
    $system->method('getBrowser')->willReturn($browser);
    $system->method('getDefaultContainer')->willReturn(
      new CRM_Extension_Container_Basic($this->createTempDir(), 'http://example.com/ext')
    );
    return $system;
  }

  /**
   * Creating the downloader creates a temporary directory, so it fails if there is nowhere to put one.
   *
   * @param CRM_Extension_System $system
   *   Mock from createExtensionSystemWithUpdate().
   */
  private function makeTemporaryStorageUnavailable(CRM_Extension_System $system): void {
    $system->method('getDownloader')
      ->willThrowException(new \Symfony\Component\Filesystem\Exception\IOException('Failed to create temporary directory'));
  }

  /**
   * @return CRM_Utils_Check_Message[]
   */
  private function runCheckExtensions(CRM_Extension_System $system, bool $isDownloadEnabled): array {
    $originalSystem = CRM_Extension_System::singleton();
    $originalDownloadSetting = Civi::settings()->get('ext_repo_download');
    CRM_Extension_System::setSingleton($system);
    Civi::settings()->updateConstant('ext_repo_download', $isDownloadEnabled);
    try {
      return (new CRM_Utils_Check_Component_Env())->checkExtensions();
    }
    finally {
      Civi::settings()->updateConstant('ext_repo_download', $originalDownloadSetting);
      CRM_Extension_System::setSingleton($originalSystem);
    }
  }

  /**
   * @param CRM_Utils_Check_Message[] $messages
   *
   * @return string[]
   */
  private function getMessageTitles(array $messages): array {
    return array_map(fn($message) => $message->getTitle(), $messages);
  }

}
