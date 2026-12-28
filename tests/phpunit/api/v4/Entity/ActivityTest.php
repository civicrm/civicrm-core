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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

namespace api\v4\Entity;

use api\v4\Api4TestBase;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Core\HookInterface;
use Civi\Test\ACLPermissionTrait;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class ActivityTest extends Api4TestBase implements TransactionalInterface, HookInterface {

  use ACLPermissionTrait;

  public static function restrictedWriteTypes(): array {
    return [
      'Meeting' => ['Meeting', [], TRUE, TRUE],
      'Email' => ['Email', [], TRUE, TRUE],
      'Bulk Email' => ['Bulk Email', [], TRUE, FALSE],
      'Mass SMS' => ['Mass SMS', [], TRUE, FALSE],
      'Inbound Email' => ['Inbound Email', [], FALSE, FALSE],
      'Inbound Email with permission' => ['Inbound Email', ['edit inbound email basic information'], TRUE, TRUE],
    ];
  }

  /**
   * @dataProvider restrictedWriteTypes
   */
  public function testWritePermissionByActivityType(string $activityType, array $extraPermissions, bool $canUpdate, bool $canDelete): void {
    $this->createLoggedInUser();
    $activityID = $this->createTestRecord('Activity', ['activity_type_id:name' => $activityType])['id'];
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'edit all contacts',
      'view all activities',
      'delete activities',
      ...$extraPermissions,
    ];
    $getCount = fn() => Activity::get(FALSE)->addWhere('id', '=', $activityID)->execute()->count();

    foreach (['update' => $canUpdate, 'delete' => $canDelete] as $action => $isAllowed) {
      $access = Activity::checkAccess()->setAction($action)->addValue('id', $activityID)->execute()->single();
      $this->assertSame($isAllowed, $access['access']);
    }

    $this->assertSame($canUpdate, $this->tryUpdate($activityID, ['subject' => 'Updated']));

    try {
      Activity::delete()->addWhere('id', '=', $activityID)->execute();
      $this->assertTrue($canDelete);
    }
    catch (UnauthorizedException $e) {
      $this->assertFalse($canDelete);
      $this->assertSame(1, $getCount());
      Activity::delete(FALSE)->addWhere('id', '=', $activityID)->execute();
    }
    $this->assertSame(0, $getCount());
  }

  /**
   * Changing the content of an inbound email requires an extra permission.
   */
  public function testInboundEmailContentPermission(): void {
    $this->createLoggedInUser();
    $activityID = $this->createTestRecord('Activity', [
      'activity_type_id:name' => 'Inbound Email',
      'details' => 'Original',
    ])['id'];
    $permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities'];

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [...$permissions, 'edit inbound email basic information'];
    $this->assertFalse($this->tryUpdate($activityID, ['details' => 'Changed']));
    $this->assertFalse($this->tryUpdate($activityID, ['details' => NULL]));
    // Passing the existing content is not a change.
    $this->assertTrue($this->tryUpdate($activityID, ['subject' => 'Updated', 'details' => 'Original']));

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [...$permissions, 'edit inbound email basic information and content'];
    $this->assertTrue($this->tryUpdate($activityID, ['details' => 'Changed']));
  }

  /**
   * Update with permission checks, verifying that nothing changes if it is refused.
   */
  private function tryUpdate(int $activityID, array $values): bool {
    $getValues = fn() => Activity::get(FALSE)
      ->setSelect(array_keys($values))
      ->addWhere('id', '=', $activityID)
      ->execute()->single();
    $original = $getValues();
    try {
      Activity::update()->addWhere('id', '=', $activityID)->setValues($values)->execute();
    }
    catch (UnauthorizedException $e) {
      $this->assertSame($original, $getValues());
      return FALSE;
    }
    $this->assertEquals($values + $original, $getValues());
    return TRUE;
  }

  public function testActivityContactVirtualFields(): void {
    $c = $this->saveTestRecords('Contact', ['records' => 4])->column('id');
    $uid = $this->createLoggedInUser();

    $sourceContactId = $c[2];
    $targetContactIds = [$c[0], $c[1]];
    // Ensure the 'user_contact_id' placeholder works for both read & write
    $assigneeContactIds = [$c[3], 'user_contact_id'];
    $expectedAssigneeContactIds = [$c[3], $uid];
    $expectedAllContactIds = array_merge($c, [$uid]);

    // Test that we can write to and read from the virtual fields.
    $activityID = $this->createTestRecord('Activity', [
      'target_contact_id' => $targetContactIds,
      'source_contact_id' => $sourceContactId,
      'subject' => '1234',
    ])['id'];

    $activity = Activity::get(FALSE)
      ->addSelect('source_contact_id', 'target_contact_id', 'assignee_contact_id')
      ->addSelect('target_contact_count', 'assignee_contact_count')
      ->addWhere('target_contact_id', 'CONTAINS', $targetContactIds)
      ->execute()->single();
    $this->assertEquals($sourceContactId, $activity['source_contact_id']);
    $this->assertEquals($targetContactIds, $activity['target_contact_id']);
    $this->assertSame(2, $activity['target_contact_count']);
    // This field was not set
    $this->assertNull($activity['assignee_contact_id']);
    $this->assertSame(0, $activity['assignee_contact_count']);

    // Update to set assignee_contact_id
    $activity = Activity::update(FALSE)
      ->addWhere('source_contact_id', '=', $sourceContactId)
      ->addWhere('all_contact_id', 'CONTAINS ONE OF', $targetContactIds)
      ->addWhere('assignee_contact_id', 'IS EMPTY')
      ->addValue('assignee_contact_id', $assigneeContactIds)
      ->execute()->single();
    $this->assertSame($activityID, $activity['id']);

    // Affirm that assignee_contact_id was set and other fields remain unchanged
    $activity = Activity::get(FALSE)
      ->addSelect('id', 'source_contact_id', 'target_contact_id', 'assignee_contact_id', 'all_contact_id')
      ->addWhere('all_contact_id', 'CONTAINS ONE OF', ['user_contact_id'])
      ->addWhere('assignee_contact_id', 'IS NOT EMPTY')
      ->execute()->single();
    $this->assertSame($activityID, $activity['id']);
    $this->assertEquals($sourceContactId, $activity['source_contact_id']);
    $this->assertEquals($targetContactIds, $activity['target_contact_id']);
    $this->assertSame($expectedAssigneeContactIds, $activity['assignee_contact_id']);
    sort($activity['all_contact_id']);
    $this->assertSame($expectedAllContactIds, $activity['all_contact_id']);

    // Sanity check for https://lab.civicrm.org/dev/core/-/issues/1428
    // Updating nothing should change nothing.
    Activity::update(FALSE)
      ->addWhere('id', '=', $activityID)
      ->addValue('subject', '1234')
      ->execute();

    // Try fetching virtual fields via a join when Activity is not the primary entity
    $contactGet = Contact::get(FALSE)
      ->addSelect('activity.subject', 'activity.source_contact_id', 'activity.target_contact_id', 'activity.assignee_contact_id', 'activity.assignee_contact_count')
      ->addWhere('id', '=', $sourceContactId)
      ->addJoin('Activity AS activity', 'INNER', 'ActivityContact',
        ['id', '=', 'activity.contact_id'],
        ['activity.record_type_id:name', '=', '"Activity Source"']
      )
      ->execute()->single();
    $this->assertSame('1234', $contactGet['activity.subject']);
    $this->assertEquals($sourceContactId, $contactGet['activity.source_contact_id']);
    $this->assertEquals($targetContactIds, $contactGet['activity.target_contact_id']);
    $this->assertEquals($expectedAssigneeContactIds, $contactGet['activity.assignee_contact_id']);
    $this->assertSame(2, $contactGet['activity.assignee_contact_count']);

    // Test the negative operators
    $result = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('all_contact_id', 'NOT CONTAINS ONE OF', $targetContactIds)
      ->execute()->column('id');
    $this->assertNotContains($activityID, $result);

    $result = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('all_contact_id', 'NOT CONTAINS', $assigneeContactIds)
      ->execute()->column('id');
    $this->assertNotContains($activityID, $result);

    $result = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('source_contact_id', '!=', $sourceContactId)
      ->execute()->column('id');
    $this->assertNotContains($activityID, $result);
  }

  public function testAllowedActivityTypes(): void {
    // No access to CiviCase, etc will result in a limited number of activity types
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'view debug output'];
    $result = Activity::get()
      ->setDebug(TRUE)
      ->execute();
    // SQL includes a constraint listing some activity type ids
    $this->assertMatchesRegularExpression('/activity_type_id[` ]*IN[ ]*\([ \d,]{9}/', $result->debug['sql'][0]);
    $result = Activity::get()
      ->addWhere('activity_type_id:name', '=', 'Meeting')
      ->setDebug(TRUE)
      ->execute();
    // Constraint is redundant with WHERE clause so should not have been included
    $this->assertDoesNotMatchRegularExpression('/activity_type_id[` ]*IN[ ]*\([ \d,]{9}/', $result->debug['sql'][0]);
  }

  public function testActivityContactVirtualFieldsPermissionsAndDeleted(): void {
    $c = $this->saveTestRecords('Contact', ['records' => 7])->column('id');
    $sourceContactId = $c[0];
    $allowedTargetId = $c[1];
    $disallowedTargetId = $c[2];
    $deletedTargetId = $c[3];
    $allowedAssigneeId = $c[4];
    $disallowedAssigneeId = $c[5];
    $deletedAssigneeId = $c[6];

    $activityID = $this->createTestRecord('Activity', [
      'source_contact_id' => $sourceContactId,
      'target_contact_id' => [$allowedTargetId, $disallowedTargetId, $deletedTargetId],
      'assignee_contact_id' => [$allowedAssigneeId, $disallowedAssigneeId, $deletedAssigneeId],
      'subject' => 'Count test',
    ])['id'];

    // Second activity whose only assignee is disallowed/deleted
    $hiddenAssigneeActivityID = $this->createTestRecord('Activity', [
      'source_contact_id' => $sourceContactId,
      'target_contact_id' => [$allowedTargetId],
      'assignee_contact_id' => [$disallowedAssigneeId, $deletedAssigneeId],
      'subject' => 'Hidden assignee test',
    ])['id'];

    Contact::delete(FALSE)
      ->addWhere('id', 'IN', [$deletedTargetId, $deletedAssigneeId])
      ->execute();

    // Without permission checks, deleted contacts are still excluded from counts, IDs, and filters
    $activity = Activity::get(FALSE)
      ->addSelect('source_contact_id', 'target_contact_id', 'assignee_contact_id', 'all_contact_id', 'target_contact_count', 'assignee_contact_count')
      ->addWhere('id', '=', $activityID)
      ->execute()->single();
    $this->assertSame(2, $activity['target_contact_count']);
    $this->assertSame(2, $activity['assignee_contact_count']);
    $this->assertEqualsCanonicalizing([$allowedTargetId, $disallowedTargetId], $activity['target_contact_id']);
    $this->assertEqualsCanonicalizing([$allowedAssigneeId, $disallowedAssigneeId], $activity['assignee_contact_id']);
    $this->assertEqualsCanonicalizing([$sourceContactId, $allowedTargetId, $disallowedTargetId, $allowedAssigneeId, $disallowedAssigneeId], $activity['all_contact_id']);

    // Deleted contact should not match CONTAINS filter
    $deletedMatch = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('target_contact_id', 'CONTAINS', $deletedTargetId)
      ->execute()->column('id');
    $this->assertSame([], $deletedMatch);

    // With permission checks and contact ACLs, only permitted non-deleted contacts are returned/counted/filtered
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $this->allowedContacts = [$allowedTargetId, $allowedAssigneeId];
    \CRM_Utils_Hook::singleton()->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);
    \CRM_ACL_BAO_Cache::resetCache();

    $activity = Activity::get(TRUE)
      ->addSelect('source_contact_id', 'target_contact_id', 'assignee_contact_id', 'all_contact_id', 'target_contact_count', 'assignee_contact_count')
      ->addWhere('id', '=', $activityID)
      ->execute()->single();
    $this->assertSame(1, $activity['target_contact_count']);
    $this->assertSame(1, $activity['assignee_contact_count']);
    $this->assertNull($activity['source_contact_id']);
    $this->assertSame([$allowedTargetId], $activity['target_contact_id']);
    $this->assertSame([$allowedAssigneeId], $activity['assignee_contact_id']);
    $this->assertEqualsCanonicalizing([$allowedTargetId, $allowedAssigneeId], $activity['all_contact_id']);

    // Disallowed contact should not match CONTAINS filter when checkPermissions=TRUE
    $disallowedMatch = Activity::get(TRUE)
      ->addSelect('id')
      ->addWhere('target_contact_id', 'CONTAINS', $disallowedTargetId)
      ->execute()->column('id');
    $this->assertSame([], $disallowedMatch);

    // Activity whose only assignees are disallowed/deleted should match assignee_contact_id IS EMPTY
    $emptyAssigneeIds = Activity::get(TRUE)
      ->addSelect('id')
      ->addWhere('id', 'IN', [$activityID, $hiddenAssigneeActivityID])
      ->addWhere('assignee_contact_id', 'IS EMPTY')
      ->execute()->column('id');
    $this->assertSame([$hiddenAssigneeActivityID], $emptyAssigneeIds);

    // With 'view all contacts', all non-deleted contacts are included
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    $activity = Activity::get(TRUE)
      ->addSelect('source_contact_id', 'target_contact_id', 'assignee_contact_id', 'target_contact_count', 'assignee_contact_count')
      ->addWhere('id', '=', $activityID)
      ->execute()->single();
    $this->assertSame(2, $activity['target_contact_count']);
    $this->assertSame(2, $activity['assignee_contact_count']);
    $this->assertSame($sourceContactId, $activity['source_contact_id']);
    $this->assertEqualsCanonicalizing([$allowedTargetId, $disallowedTargetId], $activity['target_contact_id']);
    $this->assertEqualsCanonicalizing([$allowedAssigneeId, $disallowedAssigneeId], $activity['assignee_contact_id']);
  }

  public function testSourceContactImplicitJoin(): void {
    [$adams, $baker] = $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'Ann', 'last_name' => 'Adams'],
        ['first_name' => 'Bob', 'last_name' => 'Baker'],
      ],
    ])->column('id');
    [$byBaker, $byAdams] = $this->saveTestRecords('Activity', [
      'records' => [
        ['source_contact_id' => $baker, 'target_contact_id' => [$adams]],
        ['source_contact_id' => $adams, 'target_contact_id' => [$adams, $baker]],
      ],
      'defaults' => ['activity_type_id:name' => 'Meeting'],
    ])->column('id');

    $names = Activity::get(FALSE)
      ->addSelect('source_contact_id.sort_name')
      ->addWhere('id', 'IN', [$byBaker, $byAdams])
      ->addOrderBy('source_contact_id.sort_name')
      ->execute()->column('source_contact_id.sort_name', 'id');
    $this->assertSame([$byAdams => 'Adams, Ann', $byBaker => 'Baker, Bob'], $names);

    $filtered = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('id', 'IN', [$byBaker, $byAdams])
      ->addWhere('source_contact_id.last_name', '=', 'Baker')
      ->execute()->column('id');
    $this->assertSame([$byBaker], $filtered);

    // Join from an explicitly-joined activity
    $joined = Contact::get(FALSE)
      ->addSelect('activity.source_contact_id.sort_name')
      ->addJoin('Activity AS activity', 'INNER', 'ActivityContact',
        ['id', '=', 'activity.contact_id'],
        ['activity.record_type_id:name', '=', '"Activity Targets"']
      )
      ->addWhere('id', '=', $baker)
      ->execute()->column('activity.source_contact_id.sort_name');
    $this->assertSame(['Adams, Ann'], $joined);

    // Name is hidden if the user cannot view the source contact
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $this->allowedContacts = [$adams];
    \CRM_Utils_Hook::singleton()->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);
    \CRM_ACL_BAO_Cache::resetCache();
    $permitted = Activity::get(TRUE)
      ->addSelect('source_contact_id', 'source_contact_id.sort_name')
      ->addWhere('id', 'IN', [$byBaker, $byAdams])
      ->execute()->indexBy('id');
    $this->assertSame($adams, $permitted[$byAdams]['source_contact_id']);
    $this->assertSame('Adams, Ann', $permitted[$byAdams]['source_contact_id.sort_name']);
    $this->assertNull($permitted[$byBaker]['source_contact_id']);
    $this->assertNull($permitted[$byBaker]['source_contact_id.sort_name']);

    // Like the id, the name of a deleted contact is omitted
    Contact::delete(FALSE)->addWhere('id', '=', $baker)->execute();
    $deleted = Activity::get(FALSE)
      ->addSelect('source_contact_id', 'source_contact_id.sort_name')
      ->addWhere('id', '=', $byBaker)
      ->execute()->single();
    $this->assertNull($deleted['source_contact_id']);
    $this->assertNull($deleted['source_contact_id.sort_name']);
  }

}
