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
use Civi\Api4\RecentItem;
use Civi\Api4\Contact;
use Civi\Test\TransactionalInterface;

/**
 * Test Address functionality
 *
 * @group headless
 */
class RecentItemTest extends Api4TestBase implements TransactionalInterface {

  protected ?array $enableComponents = ['*'];

  /**
   *
   */
  public function testRecentContact(): void {
    $cid = Contact::create(FALSE)
      ->addValue('first_name', 'Hello')
      ->execute()->single()['id'];

    $this->createLoggedInUser();

    RecentItem::create(FALSE)
      ->addValue('entity_type', 'Contact')
      ->addValue('entity_id', $cid)
      ->execute();

    $item = RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute()->single();

    $this->assertSame('Hello', $item['title']);
    $this->assertSame('fa-user', $item['icon']);
    $this->assertEquals(\CRM_Utils_System::url('civicrm/contact/view?reset=1&cid=' . $cid), $item['view_url']);

    RecentItem::delete(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute();

    $this->assertCount(0, RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute());

    RecentItem::create(FALSE)
      ->addValue('entity_type', 'Contact')
      ->addValue('entity_id', $cid)
      ->execute();

    $this->assertCount(1, RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute());

    // Move contact to trash
    Contact::delete(FALSE)->addWhere('id', '=', $cid)->execute();
    $item = RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute()->single();
    $this->assertSame('Hello', $item['title']);
    $this->assertTrue($item['is_deleted']);

    // Delete contact
    Contact::delete(FALSE)->setUseTrash(FALSE)->addWhere('id', '=', $cid)->execute();

    $this->assertCount(0, RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Contact')
      ->addWhere('entity_id', '=', $cid)
      ->execute());
  }

  /**
   * A recent activity links to the form for its type, and only offers the actions the type allows.
   */
  public function testRecentActivityLinksByType(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities', 'access CiviContribute'];
    $contributionId = $this->createTestRecord('Contribution')['id'];
    $activities = [
      'Meeting' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Meeting'])['id'],
      'Bulk Email' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Bulk Email'])['id'],
      'Contribution' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Contribution', 'source_record_id' => $contributionId])['id'],
    ];
    $items = [];
    foreach ($activities as $activityType => $activityId) {
      RecentItem::create(FALSE)
        ->addValue('entity_type', 'Activity')
        ->addValue('entity_id', $activityId)
        ->execute();
      $items[$activityType] = RecentItem::get(FALSE)
        ->addWhere('entity_type', '=', 'Activity')
        ->addWhere('entity_id', '=', $activityId)
        ->execute()->single();
    }

    $this->assertSame(\CRM_Utils_System::url("civicrm/activity?reset=1&action=view&id={$activities['Meeting']}"), $items['Meeting']['view_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/activity/add?reset=1&action=update&id={$activities['Meeting']}"), $items['Meeting']['edit_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/activity?reset=1&action=delete&id={$activities['Meeting']}"), $items['Meeting']['delete_url']);

    $this->assertSame(\CRM_Utils_System::url("civicrm/activity/view?reset=1&action=view&id={$activities['Bulk Email']}"), $items['Bulk Email']['view_url']);
    $this->assertNull($items['Bulk Email']['edit_url']);
    $this->assertNull($items['Bulk Email']['delete_url']);

    $this->assertSame(\CRM_Utils_System::url("civicrm/contact/view/contribution?reset=1&action=view&id=$contributionId"), $items['Contribution']['view_url']);
    $this->assertNull($items['Contribution']['edit_url']);
    $this->assertNull($items['Contribution']['delete_url']);
  }

  /**
   * Saving an activity adds it to the recent items with the links for its type.
   */
  public function testActivityAddedOnSaveLinksByType(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities', 'access all cases and activities'];
    $caseId = $this->createTestRecord('Case')['id'];
    $activities = [
      'Meeting' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Meeting'])['id'],
      'Email' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Email'])['id'],
      'Case' => $this->createTestRecord('Activity', ['activity_type_id:name' => 'Meeting', 'case_id' => $caseId])['id'],
    ];
    $items = RecentItem::get(FALSE)
      ->addWhere('entity_type', '=', 'Activity')
      ->addWhere('entity_id', 'IN', $activities)
      ->execute()->indexBy('entity_id');
    $meeting = $items[$activities['Meeting']];
    $email = $items[$activities['Email']];
    $caseActivity = $items[$activities['Case']];

    $this->assertSame(\CRM_Utils_System::url("civicrm/activity?reset=1&action=view&id={$activities['Meeting']}"), $meeting['view_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/activity/add?reset=1&action=update&id={$activities['Meeting']}"), $meeting['edit_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/activity?reset=1&action=delete&id={$activities['Meeting']}"), $meeting['delete_url']);

    $this->assertSame(\CRM_Utils_System::url("civicrm/activity/view?reset=1&action=view&id={$activities['Email']}"), $email['view_url']);
    $this->assertNull($email['edit_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/activity?reset=1&action=delete&id={$activities['Email']}"), $email['delete_url']);

    $this->assertSame(\CRM_Utils_System::url("civicrm/case/activity/view?reset=1&caseid=$caseId&aid={$activities['Case']}"), $caseActivity['view_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/case/activity?reset=1&caseid=$caseId&id={$activities['Case']}&action=update"), $caseActivity['edit_url']);
    $this->assertSame(\CRM_Utils_System::url("civicrm/case/activity?reset=1&caseid=$caseId&id={$activities['Case']}&action=delete"), $caseActivity['delete_url']);
  }

  /**
   * Saving an activity only adds the edit and delete links the user has permission to use.
   */
  public function testActivityAddedOnSaveLinksByPermission(): void {
    $this->createLoggedInUser();
    $targetId = $this->createTestRecord('Contact')['id'];
    $permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities', 'delete activities'];
    $getSavedItem = function (array $permissions) use ($targetId): array {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
      $activityId = $this->createTestRecord('Activity', [
        'activity_type_id:name' => 'Meeting',
        'target_contact_id' => [$targetId],
      ])['id'];
      return RecentItem::get(FALSE)
        ->addWhere('entity_type', '=', 'Activity')
        ->addWhere('entity_id', '=', $activityId)
        ->execute()->single();
    };

    $withoutEdit = $getSavedItem(array_diff($permissions, ['edit all contacts']));
    $this->assertNotNull($withoutEdit['view_url']);
    $this->assertNull($withoutEdit['edit_url']);
    $this->assertNotNull($withoutEdit['delete_url']);

    $withoutDelete = $getSavedItem(array_diff($permissions, ['delete activities']));
    $this->assertNotNull($withoutDelete['view_url']);
    $this->assertNotNull($withoutDelete['edit_url']);
    $this->assertNull($withoutDelete['delete_url']);
  }

  /**
   * Links follow the user's current permissions, not those they had when an earlier activity was saved.
   */
  public function testCaseActivityLinksAfterPermissionChange(): void {
    $this->createLoggedInUser();
    $permissions = ['access CiviCRM', 'view all contacts', 'edit all contacts', 'view all activities'];
    $caseId = $this->createTestRecord('Case')['id'];
    $getEditUrl = function (array $permissions) use ($caseId): ?string {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
      $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => 'Meeting', 'case_id' => $caseId])['id'];
      return RecentItem::get(FALSE)
        ->addWhere('entity_type', '=', 'Activity')
        ->addWhere('entity_id', '=', $activityId)
        ->execute()->single()['edit_url'];
    };

    $this->assertNull($getEditUrl($permissions));
    $this->assertNotNull($getEditUrl([...$permissions, 'access all cases and activities']));
    $this->assertNull($getEditUrl($permissions));
  }

}
