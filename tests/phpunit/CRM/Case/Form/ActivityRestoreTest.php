<?php

use Civi\Api4\Activity;

/**
 * Restoring a case activity from the trash.
 *
 * @group headless
 */
class CRM_Case_Form_ActivityRestoreTest extends CiviCaseTestCase {

  /**
   * @var int
   */
  private $clientID;

  /**
   * @var int
   */
  private $caseID;

  public function setUp(): void {
    parent::setUp();
    $this->clientID = $this->individualCreate();
    $this->caseID = (int) $this->createCase($this->clientID, $this->getLoggedInUser())->id;
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'edit all contacts',
      'view all activities',
      'access all cases and activities',
      'delete activities',
    ];
  }

  /**
   * A mailing record cannot be deleted, so one found in the trash can be restored.
   */
  public function testBulkEmailCanBeRestored(): void {
    $activity = $this->createTrashedActivity('Bulk Email');
    $this->assertTrue($this->hasRestoreLink($activity));
    $this->assertFalse($this->submitRestoreForm($activity['id']));
    $this->assertFalse($this->isInTrash($activity['id']));
  }

  /**
   * Restoring an inbound email requires the same permission as deleting one.
   */
  public function testInboundEmailRestoreRequiresPermission(): void {
    $activity = $this->createTrashedActivity('Inbound Email');
    $this->assertFalse($this->hasRestoreLink($activity));
    $this->assertTrue($this->submitRestoreForm($activity['id']));
    $this->assertTrue($this->isInTrash($activity['id']));

    CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'edit inbound email basic information';
    $this->assertTrue($this->hasRestoreLink($activity));
    $this->assertFalse($this->submitRestoreForm($activity['id']));
    $this->assertFalse($this->isInTrash($activity['id']));
  }

  private function createTrashedActivity(string $activityType): array {
    return $this->createTestEntity('Activity', [
      'case_id' => $this->caseID,
      'activity_type_id:name' => $activityType,
      'subject' => 'In the trash',
      'source_contact_id' => $this->getLoggedInUser(),
      'target_contact_id' => [$this->clientID],
      'status_id:name' => 'Completed',
      'is_deleted' => TRUE,
    ], $activityType);
  }

  private function hasRestoreLink(array $activity): bool {
    $links = CRM_Case_Selector_Search::permissionedActionLinks(
      $this->caseID,
      $this->clientID,
      $this->getLoggedInUser(),
      NULL,
      $activity['activity_type_id'],
      1,
      $activity['id']
    );
    return in_array('Restore', array_column($links ?? [], 'ref'), TRUE);
  }

  /**
   * @return bool
   *   Was the user turned away?
   */
  private function submitRestoreForm(int $activityID): bool {
    try {
      $this->getTestForm('CRM_Case_Form_Activity', ['_qf_Activity_next_' => 'Restore'], [
        'reset' => '1',
        'id' => $activityID,
        'cid' => $this->clientID,
        'caseid' => $this->caseID,
        'action' => 'renew',
      ])->processForm();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return TRUE;
    }
    return FALSE;
  }

  private function isInTrash(int $activityID): bool {
    return Activity::get(FALSE)
      ->addSelect('is_deleted')
      ->addWhere('id', '=', $activityID)
      ->execute()->single()['is_deleted'];
  }

}
