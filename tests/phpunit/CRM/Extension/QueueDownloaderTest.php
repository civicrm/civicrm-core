<?php

use Civi\Test\Invasive;

/**
 * @group headless
 */
class CRM_Extension_QueueDownloaderTest extends CiviUnitTestCase {

  private ?string $stagingPath = NULL;

  public function tearDown(): void {
    if ($this->stagingPath) {
      CRM_Extension_QueueTasks::cleanup(new CRM_Queue_TaskContext(), $this->stagingPath);
    }
    parent::tearDown();
  }

  public static function getDownloadPlans(): array {
    return [
      'install a new extension' => [FALSE, TRUE, ['fetch', 'preverify', 'swap', 'rebuild', 'enable']],
      'upgrade an installed extension' => [TRUE, TRUE, ['fetch', 'preverify', 'swap', 'rebuild', 'upgradeDb']],
      'only download a new extension' => [FALSE, FALSE, ['fetch', 'preverify', 'swap']],
      'only download an installed extension' => [TRUE, FALSE, ['fetch', 'preverify', 'swap', 'clearCaches']],
    ];
  }

  /**
   * The tasks that follow "swap" depend on whether the new code is applied, and whether the extension is live.
   *
   * @dataProvider getDownloadPlans
   */
  public function testDownloadPlan(bool $isInstalled, bool $autoApply, array $expectedTasks): void {
    $key = 'test.extension.notdownloaded';
    if ($isInstalled) {
      $installed = array_keys(CRM_Extension_System::singleton()->getManager()->getStatuses(), CRM_Extension_Manager::STATUS_INSTALLED, TRUE);
      $this->assertNotEmpty($installed);
      $key = $installed[0];
    }

    $queue = Civi::queue('test-ext-download', ['type' => 'Memory', 'reset' => TRUE]);
    $downloader = new CRM_Extension_QueueDownloader(FALSE, $queue);
    $this->stagingPath = Invasive::call([$downloader, 'getStagingPath']);
    $downloader->addDownloads([$key => 'https://example.org/' . $key . '.zip'], $autoApply)->fillQueue();

    $tasks = [];
    while ($item = $queue->claimItem()) {
      $tasks[] = $item->data->callback[1];
      $queue->deleteItem($item);
    }
    $this->assertSame($expectedTasks, $tasks);
  }

}
