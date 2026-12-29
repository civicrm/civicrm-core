<?php

/**
 * Class CRM_Extension_DownloaderTest
 * @group headless
 */
class CRM_Extension_DownloaderTest extends CiviUnitTestCase {

  public function tearDown(): void {
    Civi::settings()->revert('ext_repo_download');
    CRM_Extension_System::singleton(TRUE);
    parent::tearDown();
  }

  public function testIsEnabledDefaultsToTrue(): void {
    $downloader = CRM_Extension_System::singleton(TRUE)->getDownloader();
    $this->assertTrue($downloader->isEnabled());
    $this->assertEmpty(array_filter($downloader->checkRequirements(), fn($e) => $e['title'] === 'Downloads Disabled'));
  }

  public function testDisablingDownloadsAddsRequirementError(): void {
    Civi::settings()->set('ext_repo_download', FALSE);
    $downloader = CRM_Extension_System::singleton(TRUE)->getDownloader();

    $this->assertFalse($downloader->isEnabled());
    $reqs = $downloader->checkRequirements();
    $this->assertEquals('Downloads Disabled', $reqs[0]['title']);
  }

  public function testDisablingDownloadsDoesNotAffectBrowserChecking(): void {
    Civi::settings()->set('ext_repo_download', FALSE);
    $system = CRM_Extension_System::singleton(TRUE);

    $this->assertTrue($system->getBrowser()->isEnabled());
  }

  public function testDisablingDownloadsBlocksUpgradeLink(): void {
    Civi::settings()->set('ext_repo_download', FALSE);
    $mapper = CRM_Extension_System::singleton(TRUE)->getMapper();

    $remoteInfo = new CRM_Extension_Info();
    $remoteInfo->key = 'foo.bar';
    $remoteInfo->version = '2.0';
    $localInfo = ['version' => '1.0', 'key' => 'foo.bar'];

    $link = $mapper->getUpgradeLink($remoteInfo, $localInfo, FALSE);
    $this->assertStringNotContainsString('<a ', $link);
    $this->assertStringContainsString('Version 2.0 available', $link);
  }

  public function testDisablingDownloadsBlocksApiDownloadEvenWithExplicitUrl(): void {
    Civi::settings()->set('ext_repo_download', FALSE);
    CRM_Extension_System::singleton(TRUE);

    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage('The system administrator has disabled extension downloads.');
    civicrm_api3('Extension', 'download', [
      'key' => 'foo.bar',
      'url' => 'http://example.com/foo.bar.zip',
    ]);
  }

  /**
   * `cv ext:download` (and any other caller of CRM_Extension_QueueDownloader) bypasses
   * the Extension.download API and the admin form entirely, running the queue task
   * CRM_Extension_QueueTasks::fetch() directly. That task must independently refuse
   * to fetch when downloads are disabled, rather than relying on an earlier checkpoint.
   */
  public function testDisablingDownloadsBlocksQueueTaskFetchWithoutNetworkAccess(): void {
    Civi::settings()->set('ext_repo_download', FALSE);
    CRM_Extension_System::singleton(TRUE);

    $this->expectException(CRM_Extension_Exception::class);
    $this->expectExceptionMessage('The system administrator has disabled extension downloads.');
    // The URL is unreachable; if the gate didn't fire first, this would fail on the
    // fetch itself with a different exception/message.
    CRM_Extension_QueueTasks::fetch(new CRM_Queue_TaskContext(), sys_get_temp_dir() . '/ext-download-test-staging', 'some.fake.key', 'http://example.invalid/fake.zip');
  }

}
