<?php

namespace Civi\Api4;

use Civi\Test\Api4TestTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * @group headless
 */
class MoveToCaseTaskTest extends TestCase implements HeadlessInterface, TransactionalInterface {

  use Api4TestTrait;

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'civi_case'])
      ->apply();
  }

  public function tearDown(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    parent::tearDown();
  }

  public function testMoveToCaseLink(): void {
    $userId = $this->createTestRecord('Individual')['id'];
    \CRM_Core_Session::singleton()->set('userID', $userId);
    $caseId = $this->createTestRecord('Case')['id'];
    $onCase = $this->createTestRecord('Activity', ['case_id' => $caseId])['id'];
    $notOnCase = $this->createTestRecord('Activity')['id'];
    $openCase = Activity::get(FALSE)
      ->addWhere('case_id', '=', $caseId)
      ->addWhere('activity_type_id:name', '=', 'Open Case')
      ->execute()->single()['id'];

    $this->setPermissions(['access all cases and activities']);
    $links = $this->getLinks([$onCase, $notOnCase, $openCase]);
    $this->assertSame('activity.moveToCase', $links[$onCase][0]['task']);
    $this->assertSame('activity.moveToCase', $links[$notOnCase][0]['task']);
    $this->assertSame([], $links[$openCase]);

    // Without access to CiviCase
    $this->setPermissions([]);
    $this->assertSame([$notOnCase => []], $this->getLinks([$notOnCase]));
  }

  public function testMoveToCaseTask(): void {
    $task = SearchDisplay::getSearchTasks(FALSE)
      ->setSavedSearch($this->getSavedSearch([]))
      ->setDisplay($this->getDisplay())
      ->execute()->indexBy('name')['activity.moveToCase'];
    $field = $task['apiBatch']['fields'][0];
    $this->assertSame('case_id', $field['name']);
    $this->assertSame('EntityRef', $field['input_type']);
    $this->assertSame('Case', $field['fk_entity']);
    $this->assertTrue($field['required']);
  }

  private function setPermissions(array $permissions): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = array_merge([
      'access CiviCRM',
      'administer search_kit',
      'view all contacts',
      'edit all contacts',
      'view all activities',
    ], $permissions);
  }

  private function getLinks(array $activityIds): array {
    $result = SearchDisplay::run()
      ->setSavedSearch($this->getSavedSearch($activityIds))
      ->setDisplay($this->getDisplay())
      ->execute();
    $links = [];
    foreach ($result as $row) {
      $links[$row['key']] = array_values($row['columns'][0]['links'] ?? []);
    }
    return $links;
  }

  private function getSavedSearch(array $activityIds): array {
    return [
      'api_entity' => 'Activity',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'case_id'],
        'where' => [['id', 'IN', $activityIds]],
      ],
    ];
  }

  private function getDisplay(): array {
    return [
      'type' => 'table',
      'settings' => [
        'columns' => [
          [
            'type' => 'menu',
            'links' => [
              ['entity' => 'Activity', 'task' => 'activity.moveToCase', 'text' => 'Move to Case'],
            ],
          ],
        ],
      ],
    ];
  }

}
