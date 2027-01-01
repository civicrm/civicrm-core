<?php

use Civi\Api4\Activity;
use Civi\Api4\OptionValue;
use Civi\Api4\RecentItem;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\Invasive;

/**
 *  Include dataProvider for tests
 * @group headless
 */
class CRM_Activity_Form_ActivityTest extends CiviUnitTestCase {

  /**
   * API version in use.
   *
   * @var int
   */
  protected $_apiversion = 4;

  use FormTrait;

  protected $assignee1;
  protected $assignee2;
  protected $target;
  protected $source;

  public function setUp():void {
    parent::setUp();
    $this->assignee1 = $this->individualCreate([
      'first_name' => 'test_assignee1',
      'last_name' => 'test_assignee1',
      'email' => 'test_assignee1@gmail.com',
    ]);
    $this->assignee2 = $this->individualCreate([
      'first_name' => 'test_assignee2',
      'last_name' => 'test_assignee2',
      'email' => 'testassignee2@gmail.com',
    ]);
    $this->target = $this->individualCreate();
    $this->source = $this->individualCreate();
  }

  public function tearDown(): void {
    if (!empty($this->ids['OptionValue'])) {
      OptionValue::delete(FALSE)->addWhere('id', 'IN', $this->ids['OptionValue'])->execute();
      unset($this->ids['OptionValue']);
    }
    parent::tearDown();
  }

  public function testActivityCreate(): void {
    Civi::settings()->set('activity_assignee_notification', TRUE);
    //Reset filter to none.
    Civi::settings()->set('do_not_notify_assignees_for', []);
    $mut = new CiviMailUtils($this, TRUE);
    $mut->clearMessages();

    $form = new CRM_Activity_Form_Activity();
    $activityTypeId = CRM_Core_PseudoConstant::getKey('CRM_Activity_DAO_Activity', 'activity_type_id', 'Meeting');
    $params = [
      'source_contact_id' => $this->source,
      'assignee_contact_id' => [$this->assignee1],
      'target_contact_id' => [$this->target],
      'followup_assignee_contact_id' => [],
      'activity_type_id' => $activityTypeId,
    ];

    Invasive::call([$form, 'processActivity'], [&$params]);

    $msg = $mut->getMostRecentEmail();
    $this->assertNotEmpty($msg);
    $mut->clearMessages();

    //Block Meeting notification.
    Civi::settings()->set('do_not_notify_assignees_for', [$activityTypeId]);
    $params['assignee_contact_id'] = [$this->assignee2];
    Invasive::call([$form, 'processActivity'], [&$params]);

    $msg = $mut->getMostRecentEmail();
    $this->assertEmpty($msg);
  }

  public function testActivityDelete(): void {
    // Set the parameters of the test.
    $numberOfSingleActivitiesToCreate = 3;
    $numberOfRepeatingActivitiesToCreate = 6;
    $singleActivityToDeleteOffset = 1;
    $mode1ActivityToDeleteOffset = 1;
    $mode2ActivityToDeleteOffset = 3;
    $mode3ActivityToDeleteOffset = 2;

    // Track the target contact's activities.
    $expectedActivityIds = array_keys(CRM_Activity_BAO_Activity::getActivities(['contact_id' => $this->target]));

    // Create non-repeating activities.
    $meetingActivityTypeId = CRM_Core_PseudoConstant::getKey('CRM_Activity_DAO_Activity', 'activity_type_id', 'Meeting');
    $singleActivityIds = [];
    for ($activityCount = 0; $activityCount < $numberOfSingleActivitiesToCreate; $activityCount++) {
      $activityParams = [
        'source_contact_id' => $this->source,
        'target_contact_id' => $this->target,
        'activity_type_id' => $meetingActivityTypeId,
        'activity_date_time' => date_create('+' . $activityCount . ' weeks')->format('YmdHis'),
      ];
      $singleActivityBao = CRM_Activity_BAO_Activity::create($activityParams);
      $singleActivityIds[] = $singleActivityBao->id;
    }
    $expectedActivityIds = array_merge($expectedActivityIds, $singleActivityIds);

    // Create an activity to be repeated.
    $activityParams = [
      'source_contact_id' => $this->source,
      'target_contact_id' => $this->target,
      'activity_type_id' => $meetingActivityTypeId,
      'activity_date_time' => date('YmdHis'),
    ];
    $repeatingActivityBao = CRM_Activity_BAO_Activity::create($activityParams);

    // Create the repeating activity's schedule.
    $actionScheduleParams = [
      'name' => 'repeat_civicrm_activity_' . $repeatingActivityBao->id,
      'used_for' => 'civicrm_activity',
      'entity_value' => $repeatingActivityBao->id,
      'start_action_date' => $repeatingActivityBao->activity_date_time,
      'repetition_frequency_unit' => 'week',
      'repetition_frequency_interval' => 1,
      'start_action_offset' => $numberOfRepeatingActivitiesToCreate - 1,
    ];
    $actionScheduleBao = CRM_Core_BAO_ActionSchedule::writeRecord($actionScheduleParams);

    // Create the activity's repeats.
    $recurringEntityBao = new CRM_Core_BAO_RecurringEntity();
    $recurringEntityBao->entity_table = 'civicrm_activity';
    $recurringEntityBao->entity_id = $repeatingActivityBao->id;
    $recurringEntityBao->dateColumns = ['activity_date_time'];
    $recurringEntityBao->linkedEntities = [
      [
        'table' => 'civicrm_activity_contact',
        'findCriteria' => ['activity_id' => $repeatingActivityBao->id],
        'linkedColumns' => ['activity_id'],
        'isRecurringEntityRecord' => FALSE,
      ],
    ];
    $recurringEntityBao->scheduleId = $actionScheduleBao->id;
    $newEntities = $recurringEntityBao->generate();
    $repeatingActivityIds = array_merge([$repeatingActivityBao->id], $newEntities['civicrm_activity']);
    $expectedActivityIds = array_merge($expectedActivityIds, $repeatingActivityIds);

    // Assert that the expected activities exist.
    $this->assertTargetActivityIds($expectedActivityIds);

    // Delete a non-repeating activity.
    $activityId = $singleActivityIds[$singleActivityToDeleteOffset];
    $this->deleteActivity($activityId);
    $expectedActivityIds = array_diff($expectedActivityIds, [$activityId]);
    $this->assertTargetActivityIds($expectedActivityIds);

    // Delete one activity from series (mode 1).
    $activityId = $repeatingActivityIds[$mode1ActivityToDeleteOffset];
    $this->deleteActivity($activityId, 1);
    $expectedActivityIds = array_diff($expectedActivityIds, [$activityId]);
    $this->assertTargetActivityIds($expectedActivityIds);

    // Delete from one activity until end of series (mode 2).
    $activityId = $repeatingActivityIds[$mode2ActivityToDeleteOffset];
    $this->deleteActivity($activityId, 2);
    $expectedActivityIds = array_diff($expectedActivityIds, array_slice($repeatingActivityIds, $mode2ActivityToDeleteOffset));
    $this->assertTargetActivityIds($expectedActivityIds);

    // Delete all activities in series (mode 3).
    $activityId = $repeatingActivityIds[$mode3ActivityToDeleteOffset];
    $this->deleteActivity($activityId, 3);
    $expectedActivityIds = array_diff($expectedActivityIds, $repeatingActivityIds);
    $this->assertTargetActivityIds($expectedActivityIds);
  }

  /**
   * Test deleting an activity that has an attachment.
   */
  public function testActivityDeleteWithAttachment(): void {
    $loggedInUser = $this->createLoggedInUser();
    // Create an activity
    $activity = $this->callAPISuccess('Activity', 'create', [
      'source_contact_id' => $loggedInUser,
      'activity_type_id' => 'Meeting',
      'subject' => 'test with attachment',
      'status_id' => 'Completed',
      'target_contact_id' => [$this->target],
    ]);
    $this->assertNotEmpty($activity['id']);

    // Add an attachment - this will also create it in the filesystem.
    $attachment = $this->callAPISuccess('Attachment', 'create', [
      'name' => 'abc.txt',
      'mime_type' => 'text/plain',
      'entity_id' => $activity['id'],
      'entity_table' => 'civicrm_activity',
      'content' => 'delete me',
      'version' => 3,
    ]);
    $this->assertNotEmpty($attachment['id']);

    // Check the file is actually there
    $file_path = $attachment['values'][$attachment['id']]['path'];
    $this->assertTrue(file_exists($file_path));

    // Call our local helper function to use the form to delete
    $this->deleteActivity($activity['id']);

    // File should be gone from the filesystem
    $this->assertFalse(file_exists($file_path), "File is still in filesystem $file_path");

    // Shouldn't be an entry in civicrm_entity_file
    $query_params = [1 => [$activity['id'], 'Integer']];
    $entity_file_id = CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_entity_file WHERE entity_table='civicrm_activity' AND entity_id = %1", $query_params);
    $this->assertEmpty($entity_file_id, 'Entry is still in civicrm_entity_file table.');

    // In this situation there also shouldn't be an entry in civicrm_file since
    // there's no other references to it.
    $query_params = [1 => [$attachment['id'], 'Integer']];
    $file_id = CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_file WHERE id = %1", $query_params);
    $this->assertEmpty($file_id, 'Entry is still in civicrm_file table.');
  }

  /**
   * Asserts that the target contact has the expected activity IDs
   *
   * @param array $expectedActivityIds
   *   An array of the activity IDs that are expected to exist for the target contact
   */
  private function assertTargetActivityIds($expectedActivityIds) {
    $actualActivityIds = array_keys(CRM_Activity_BAO_Activity::getActivities(['contact_id' => $this->target]));
    $this->assertEquals(array_fill_keys($expectedActivityIds, NULL), array_fill_keys($actualActivityIds, NULL));
  }

  /**
   * Tests the form's deletion of activities, with optional mode for repeating activities
   *
   * @param int $activityId
   *   The ID of the activity to delete
   * @param int $mode
   *   1 - delete the specified activity
   *   2 - delete the specified activity and all following activities in the series
   *   3 - delete all activities in the series
   */
  private function deleteActivity($activityId, $mode = NULL) {
    // For repeating activities, set the recurring entity mode.
    if (!is_null($mode)) {
      $recurringEntityBao = new CRM_Core_BAO_RecurringEntity();
      $recurringEntityBao->entity_table = 'civicrm_activity';
      $recurringEntityBao->entity_id = $activityId;
      $recurringEntityBao->mode($mode);
    }

    // Use a form to delete the activity.
    $form = new CRM_Activity_Form_Activity();
    $form->_action = CRM_Core_Action::DELETE;
    $form->_activityId = $activityId;
    $form->postProcess();
  }

  /**
   * Test that the correct variables are assigned for the activity type.
   *
   * Sadly for historial reasons this means 'activityTypeName' is actually the label.
   *
   * @throws \CRM_Core_Exception
   */
  public function testActivityTypeNameIsReallyLabel(): void {
    // Let's make a new activity type that has a different name from its label just to be sure.
    $this->createTestEntity('OptionValue', [
      'option_group_id:name' => 'activity_type',
      'name' => 'wp1234',
      'label' => 'Water Plants',
      'is_active' => 1,
      'value' => 800,
      'is_default' => 0,
    ]);

    $form = $this->getTestForm('CRM_Activity_Form_Activity', [], ['atype' => 800, 'cid' => $this->source, 'action' => 'add']);
    $form->processForm(FormWrapper::BUILT);
    $form->checkTemplateVariable('activityTypeName', 'Water Plants');
    $form->checkTemplateVariable('activityTypeNameAndLabel', ['machineName' => 'wp1234', 'displayLabel' => 'Water Plants', 'id' => 800]);
  }

  /**
   * Test that the machineName and displayLabel are assigned correctly to the
   * smarty template.
   *
   * See also testActivityTypeNameIsReallyLabel()
   */
  public function testActivityTypeAssignment(): void {
    $form = new CRM_Activity_Form_Activity();

    $form->_currentlyViewedContactId = $this->source;

    // Let's make a new activity type that has a different name from its label just to be sure.
    $actParams = [
      'option_group_id' => 'activity_type',
      'name' => '47395hc',
      'label' => 'Hide Cookies',
      'is_active' => 1,
      'is_default' => 0,
    ];
    $result = $this->callAPISuccess('option_value', 'create', $actParams);

    $form->_activityTypeId = $result['values'][$result['id']]['value'];

    // Do the thing we want to test
    $form->assignActivityType();

    // Check the smarty template has the correct values assigned.
    $keyValuePair = $form->getTemplate()->getTemplateVars('activityTypeNameAndLabel');
    $this->assertSame('47395hc', $keyValuePair['machineName']);
    $this->assertSame('Hide Cookies', $keyValuePair['displayLabel']);

    // cleanup
    $this->callAPISuccess('option_value', 'delete', ['id' => $result['id']]);
  }

  /**
   * Test that inbound email is still treated properly if you change the label.
   * I'm not crazy about the strategy used in this test, but I can't see another
   * way to do it.
   */
  public function testInboundEmailDisplaysWithLineBreaks(): void {
    // Change label
    $inbound_email = $this->callAPISuccess('OptionValue', 'getsingle', [
      'option_group_id' => 'activity_type',
      'name' => 'Inbound Email',
    ]);
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $inbound_email['id'],
      'label' => 'Probably Spam',
    ]);

    // Fake an inbound email and store it

    $messageBody = <<<ENDBODY
-ALTERNATIVE ITEM 0-
Hi,

Wassup!?!?

Let's check if the output when viewing the form has legible line breaks in the output.

Thanks!

-ALTERNATIVE ITEM 1-

<div dir="ltr">Hi,<br></div>
<div dir="ltr"><br></div>
<div dir="ltr">Wassup!?!?<br></div>
<div dir="ltr"><br></div>
<div dir="ltr">Let&#39;s check if the output when viewing the form has legible line breaks in the output.<br></div>
<div dir="ltr"><br></div>
<div dir="ltr">Thanks!<br></div>
-ALTERNATIVE END-
ENDBODY;

    $activity = $this->activityCreate([
      'subject' => 'Important message read immediately!',
      'duration' => NULL,
      'location' => NULL,
      'details' => $messageBody,
      'status_id' => 'Completed',
      'activity_type_id' => 'Inbound Email',
      'source_contact_id' => $this->source,
      'assignee_contact_id' => NULL,
    ]);
    $_REQUEST = [
      'context' => 'standalone',
      'cid' => $this->source,
      'action' => 'view',
      'id' => $activity['id'],
      'atype' => $activity['values'][$activity['id']]['activity_type_id'],
    ];

    // Simulate viewing it from the form.
    $output = $this->getRenderedFormContents('CRM_Activity_Form_Activity');

    // This kind of suffers from the same problem as the old webtests. It's
    // a bit brittle and tied to the UI.
    $this->assertStringContainsString("Hi,<br />\n<br />\nWassup!?!?<br />\n<br />\nLet's check if the output when viewing the form has legible line breaks in the output.<br />\n<br />\nThanks!", $output);

    // Put label back
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $inbound_email['id'],
      'label' => $inbound_email['label'],
    ]);
  }

  /**
   * Activities representing a message to many recipients cannot be edited or deleted.
   *
   * @return array
   */
  public static function mailingActivityTypes(): array {
    return [
      'Bulk Email' => ['Bulk Email'],
      'Mass SMS' => ['Mass SMS'],
    ];
  }

  /**
   * Bulk Email recipients are not loaded into the form, so saving it would remove them.
   *
   * @dataProvider mailingActivityTypes
   */
  public function testMailingActivityCannotBeEdited(string $activityType): void {
    $activityID = $this->createMailingActivity($activityType);
    // Submit the same recipients the form would load.
    $params = ['id' => $activityID];
    $loadedValues = [];
    CRM_Activity_BAO_Activity::retrieve($params, $loadedValues);
    $bounced = FALSE;
    try {
      $this->getTestForm('CRM_Activity_Form_Activity', [
        'subject' => 'Edited',
        'target_contact_id' => implode(',', $loadedValues['target_contact'] ?? []),
        'source_contact_id' => $this->source,
        'activity_date_time' => '2026-01-01 10:00:00',
        'status_id' => 2,
        'priority_id' => 2,
        'allowRepeatConfigToSubmit' => 0,
      ], ['id' => $activityID, 'action' => 'update', 'cid' => $this->target])->processForm();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $bounced = TRUE;
    }
    $this->assertMailingActivityUnchanged($activityID);
    $this->assertTrue($bounced);
  }

  /**
   * @dataProvider mailingActivityTypes
   */
  public function testMailingActivityCannotBeDeleted(string $activityType): void {
    $activityID = $this->createMailingActivity($activityType);
    $bounced = FALSE;
    try {
      $this->getTestForm('CRM_Activity_Form_Activity', [], [
        'id' => $activityID,
        'action' => 'delete',
        'cid' => $this->target,
      ])->processForm();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $bounced = TRUE;
    }
    $this->assertMailingActivityUnchanged($activityID);
    $this->assertTrue($bounced);
  }

  /**
   * Emails cannot be edited, but can be deleted.
   */
  public function testEmailActivityCanBeDeleted(): void {
    $activityID = $this->createMailingActivity('Email');
    $this->getTestForm('CRM_Activity_Form_Activity', [], [
      'id' => $activityID,
      'action' => 'delete',
      'cid' => $this->target,
    ])->processForm();
    $this->assertCount(0, Activity::get(FALSE)->addWhere('id', '=', $activityID)->execute());
  }

  /**
   * Deleting an inbound email requires the same permission as editing one.
   */
  public function testInboundEmailDeleteRequiresEditPermission(): void {
    $activityID = $this->createMailingActivity('Inbound Email');
    $activityTypeID = Activity::get(FALSE)
      ->addSelect('activity_type_id')
      ->addWhere('id', '=', $activityID)
      ->execute()->single()['activity_type_id'];
    $permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'];
    $delete = fn() => $this->getTestForm('CRM_Activity_Form_Activity', [], [
      'id' => $activityID,
      'action' => 'delete',
      'cid' => $this->target,
    ])->processForm();

    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
    $this->assertFalse(CRM_Case_BAO_Case::isActionAllowedForActivityType($activityTypeID, 'delete'));
    $bounced = FALSE;
    try {
      $delete();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $bounced = TRUE;
    }
    $this->assertMailingActivityUnchanged($activityID);
    $this->assertTrue($bounced);

    CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'edit inbound email basic information';
    $this->assertTrue(CRM_Case_BAO_Case::isActionAllowedForActivityType($activityTypeID, 'delete'));
    $delete();
    $this->assertCount(0, Activity::get(FALSE)->addWhere('id', '=', $activityID)->execute());
  }

  /**
   * The "Delete activities" search task leaves the activities which the user may not delete.
   */
  public function testDeleteTaskSkipsRestrictedActivities(): void {
    $meetingID = $this->createMailingActivity('Meeting');
    $bulkEmailID = $this->createMailingActivity('Bulk Email');
    $inboundEmailID = $this->createMailingActivity('Inbound Email');
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'];

    $form = $this->getTestForm('CRM_Activity_Form_Task_Delete', []);
    // The task reads the selected rows from the search form it follows.
    $controllerName = Invasive::get([$form, 'form'])->controller->_name;
    $_SESSION['_' . $controllerName . '_container']['values']['Search'] = [
      'radio_ts' => 'ts_sel',
      'task' => CRM_Core_Task::TASK_DELETE,
      CRM_Core_Form::CB_PREFIX . $meetingID => 1,
      CRM_Core_Form::CB_PREFIX . $bulkEmailID => 1,
      CRM_Core_Form::CB_PREFIX . $inboundEmailID => 1,
    ];
    $form->processForm();

    $remaining = Activity::get(FALSE)
      ->addWhere('id', 'IN', [$meetingID, $bulkEmailID, $inboundEmailID])
      ->execute()->column('id');
    $this->assertEqualsCanonicalizing([$bulkEmailID, $inboundEmailID], $remaining);
  }

  /**
   * @return array
   *   [activity type, extra permissions, has Edit button, has Delete button]
   */
  public static function viewButtonsByActivityType(): array {
    return [
      'Meeting' => ['Meeting', [], TRUE, TRUE],
      'Mass SMS' => ['Mass SMS', [], FALSE, FALSE],
      'Inbound Email' => ['Inbound Email', [], FALSE, FALSE],
      'Inbound Email with permission' => ['Inbound Email', ['edit inbound email basic information'], TRUE, TRUE],
    ];
  }

  /**
   * The view screen only offers the buttons which will work, including when it
   * is opened in the contact's activity tab, which has already granted "edit".
   *
   * @dataProvider viewButtonsByActivityType
   */
  public function testViewButtonsByActivityType(string $activityType, array $extraPermissions, bool $hasEdit, bool $hasDelete): void {
    $activityID = $this->createMailingActivity($activityType);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = array_merge(
      ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'],
      $extraPermissions
    );
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->pushScope(['permission' => 'edit']);
    try {
      $form = $this->getTestForm('CRM_Activity_Form_Activity', [], [
        'id' => $activityID,
        'action' => 'view',
        'cid' => $this->target,
      ])->processForm(FormWrapper::BUILT);
      $html = $smarty->fetchWith('CRM/Activity/Form/Activity.tpl', $form->getTemplateVariables() + ['form' => Invasive::get([$form, 'form'])->toSmarty()]);
    }
    finally {
      $smarty->popScope();
    }
    $this->assertSame($hasEdit, str_contains($html, 'class="edit button"'));
    $this->assertSame($hasDelete, str_contains($html, 'class="delete button"'));
  }

  /**
   * @return array
   *   [form class, activity type, permissions, has edit link, has delete link]
   */
  public static function recentItemLinksAfterView(): array {
    $all = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'];
    return [
      'Meeting' => ['CRM_Activity_Form_Activity', 'Meeting', $all, TRUE, TRUE],
      'Meeting without delete permission' => ['CRM_Activity_Form_Activity', 'Meeting', array_diff($all, ['delete activities']), TRUE, FALSE],
      'Meeting without edit permission' => ['CRM_Activity_Form_Activity', 'Meeting', array_diff($all, ['edit all contacts']), FALSE, TRUE],
      'Mass SMS' => ['CRM_Activity_Form_Activity', 'Mass SMS', $all, FALSE, FALSE],
      'Email' => ['CRM_Activity_Form_ActivityView', 'Email', $all, FALSE, TRUE],
    ];
  }

  /**
   * Viewing an activity replaces its recent item, which keeps the edit and delete links that will work.
   *
   * @dataProvider recentItemLinksAfterView
   */
  public function testRecentItemLinksAfterView(string $formClass, string $activityType, array $permissions, bool $hasEdit, bool $hasDelete): void {
    $activityID = $this->createMailingActivity($activityType);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
    $this->getTestForm($formClass, [], [
      'id' => $activityID,
      'action' => 'view',
      'cid' => $this->target,
    ])->processForm(FormWrapper::BUILT);
    $item = RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Activity')
      ->addWhere('entity_id', '=', $activityID)
      ->execute()->single();
    $this->assertSame($hasEdit ? CRM_Utils_System::url("civicrm/activity/add?reset=1&action=update&id=$activityID") : NULL, $item['edit_url']);
    $this->assertSame($hasDelete ? CRM_Utils_System::url("civicrm/activity?reset=1&action=delete&id=$activityID") : NULL, $item['delete_url']);
  }

  /**
   * A refusal which the right permission would lift says so.
   */
  public function testRefusalMessage(): void {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'];
    $getMessage = function (string $activityType): string {
      try {
        $this->getTestForm('CRM_Activity_Form_Activity', [], [
          'id' => $this->createMailingActivity($activityType),
          'action' => 'delete',
          'cid' => $this->target,
        ])->processForm();
      }
      catch (CRM_Core_Exception_PrematureExitException $e) {
        return $e->getMessage();
      }
      return '';
    };
    $this->assertStringContainsString('You do not have permission to access this page.', $getMessage('Inbound Email'));
    $this->assertStringContainsString('Activities of this type cannot be changed.', $getMessage('Bulk Email'));
  }

  /**
   * Restoring a case activity from the trash needs the same access as deleting
   * it, except that a type which can never be deleted can still be restored.
   */
  public function testCaseActivityRestorePermission(): void {
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    $meetingID = $this->createMailingActivity('Meeting');
    $bulkEmailID = $this->createMailingActivity('Bulk Email');
    $inboundEmailID = $this->createMailingActivity('Inbound Email');
    $permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'access all cases and activities'];

    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
    $this->assertFalse(CRM_Case_BAO_Case::isActivityRestoreAllowed($bulkEmailID));

    CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'delete activities';
    $this->assertTrue(CRM_Case_BAO_Case::isActivityRestoreAllowed($meetingID));
    $this->assertTrue(CRM_Case_BAO_Case::isActivityRestoreAllowed($bulkEmailID));
    $this->assertFalse(CRM_Case_BAO_Case::isActivityRestoreAllowed($inboundEmailID));

    CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'edit inbound email basic information';
    $this->assertTrue(CRM_Case_BAO_Case::isActivityRestoreAllowed($inboundEmailID));
  }

  /**
   * An activity with a form of its own is sent there, whichever link led to the standard form.
   */
  public function testRedirectToSpecializedForm(): void {
    $contributionID = $this->createTestEntity('Contribution', [
      'contact_id' => $this->target,
      'financial_type_id:name' => 'Donation',
      'total_amount' => 10,
    ])['id'];
    $contributionActivityID = $this->createTestEntity('Activity', [
      'activity_type_id:name' => 'Contribution',
      'source_contact_id' => $this->source,
      'source_record_id' => $contributionID,
    ], 'contribution')['id'];
    $emailID = $this->createMailingActivity('Email');
    $meetingID = $this->createMailingActivity('Meeting');

    $this->assertSame(
      "civicrm/contact/view/contribution?reset=1&action=view&id=$contributionID",
      $this->getRedirectUrl($contributionActivityID, 'view')
    );
    $this->assertSame("civicrm/activity/view?reset=1&action=view&id=$emailID", $this->getRedirectUrl($emailID, 'view'));
    $this->assertNull($this->getRedirectUrl($emailID, 'delete'));
    foreach (['view', 'update', 'delete'] as $action) {
      $this->assertNull($this->getRedirectUrl($meetingID, $action), $action);
    }
  }

  /**
   * A case activity is sent to the case forms, which have the fields and rules of the case.
   */
  public function testCaseActivityRedirectsToCaseForm(): void {
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    $caseID = $this->createTestEntity('Case', [
      'case_type_id:name' => 'housing_support',
      'contact_id' => $this->target,
      'creator_id' => $this->source,
    ])['id'];
    $activityID = $this->createTestEntity('Activity', [
      'activity_type_id:name' => 'Meeting',
      'source_contact_id' => $this->source,
      'case_id' => $caseID,
    ], 'case meeting')['id'];

    $this->assertSame("civicrm/case/activity/view?reset=1&caseid=$caseID&aid=$activityID", $this->getRedirectUrl($activityID, 'view'));
    $this->assertSame("civicrm/case/activity?reset=1&caseid=$caseID&id=$activityID&action=update", $this->getRedirectUrl($activityID, 'update'));
    $this->assertSame("civicrm/case/activity?reset=1&caseid=$caseID&id=$activityID&action=delete", $this->getRedirectUrl($activityID, 'delete'));
  }

  /**
   * Open the standard activity form.
   *
   * @return string|null
   *   The path and query it redirected to, or NULL if it showed the activity.
   */
  private function getRedirectUrl(int $activityID, string $action): ?string {
    try {
      $this->getTestForm('CRM_Activity_Form_Activity', [], [
        'id' => $activityID,
        'action' => $action,
        'cid' => $this->target,
      ])->processForm(FormWrapper::BUILT);
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // Clean urls or not, return it as path?query
      $url = urldecode($e->errorData['url'] ?? '');
      $url = substr($url, (int) strpos($url, 'civicrm/'));
      return str_contains($url, '?') ? $url : preg_replace('/&/', '?', $url, 1);
    }
    return NULL;
  }

  private function createMailingActivity(string $activityType): int {
    return $this->createTestEntity('Activity', [
      'activity_type_id:name' => $activityType,
      'subject' => 'Original',
      'source_contact_id' => $this->source,
      'target_contact_id' => [$this->target, $this->assignee1],
      'status_id:name' => 'Completed',
    ], $activityType)['id'];
  }

  private function assertMailingActivityUnchanged(int $activityID): void {
    $activity = Activity::get(FALSE)
      ->addSelect('subject', 'target_contact_id')
      ->addWhere('id', '=', $activityID)
      ->execute()->single();
    $this->assertEqualsCanonicalizing([$this->target, $this->assignee1], $activity['target_contact_id']);
    $this->assertSame('Original', $activity['subject']);
  }

}
