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

use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\GroupContact;
use Civi\Test\FormTrait;

/**
 * Contact search tasks that write to contacts need edit permission on every
 * selected contact.
 *
 * @group headless
 */
class CRM_Contact_Form_Task_EditPermissionTest extends CiviUnitTestCase {

  use FormTrait;

  protected function tearDown(): void {
    $this->quickCleanup(['civicrm_contact', 'civicrm_group', 'civicrm_group_contact', 'civicrm_entity_tag', 'civicrm_tag', 'civicrm_uf_group', 'civicrm_uf_field', 'civicrm_uf_join']);
    parent::tearDown();
  }

  /**
   * @dataProvider getWriteTasks
   */
  public function testTaskLeavesViewOnlyContactUnchanged(string $task): void {
    $viewOnlyID = $this->runTask($task, FALSE);
    $this->assertSame($this->getUntouchedState($task), $this->getState($task, $viewOnlyID), "$task changed a contact the user may only view.");
  }

  /**
   * Control: with edit permission on both contacts the task writes to both.
   *
   * @dataProvider getWriteTasks
   */
  public function testTaskChangesEditableContact(string $task): void {
    $otherID = $this->runTask($task, TRUE);
    $this->assertNotSame($this->getUntouchedState($task), $this->getState($task, $otherID));
  }

  public static function getWriteTasks(): array {
    return [
      'AddToGroup' => ['AddToGroup'],
      'RemoveFromGroup' => ['RemoveFromGroup'],
      'AddToTag' => ['AddToTag'],
      'RemoveFromTag' => ['RemoveFromTag'],
      'AlterPreferences' => ['AlterPreferences'],
      'Batch' => ['Batch'],
    ];
  }

  /**
   * Run the task on two contacts; return the one whose edit permission varies.
   */
  private function runTask(string $task, bool $canEditBoth): int {
    $editableID = $this->individualCreate(['first_name' => 'Original'], 'editable');
    $otherID = $this->individualCreate(['first_name' => 'Original'], 'other');
    $this->createTestEntity('Group', ['name' => 'task_group', 'title' => 'Task group'], 'task_group');
    $this->createTestEntity('Tag', ['name' => 'task_tag', 'label' => 'Task tag', 'used_for' => 'civicrm_contact'], 'task_tag');
    foreach ([$editableID, $otherID] as $contactID) {
      if ($task === 'RemoveFromGroup') {
        $this->createTestEntity('GroupContact', ['contact_id' => $contactID, 'group_id' => $this->ids['Group']['task_group'], 'status' => 'Added'], 'gc' . $contactID);
      }
      if ($task === 'RemoveFromTag') {
        $this->createTestEntity('EntityTag', ['entity_table' => 'civicrm_contact', 'entity_id' => $contactID, 'tag_id' => $this->ids['Tag']['task_tag']], 'et' . $contactID);
      }
    }
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'profile listings and forms'];
    $this->hookClass->setHook('civicrm_aclWhereClause', function ($type, &$tables, &$whereTables, &$contactID, &$where) use ($editableID, $otherID, $canEditBoth) {
      $ids = ($type == CRM_Core_Permission::EDIT && !$canEditBoth) ? [$editableID] : [$editableID, $otherID];
      $where = 'contact_a.id IN (' . implode(',', $ids) . ')';
    });
    $groupID = $this->ids['Group']['task_group'];
    $this->hookClass->setHook('civicrm_aclGroup', function ($type, $contactID, $tableName, &$allGroups, &$currentGroups) use ($groupID) {
      if ($tableName === 'civicrm_group') {
        $currentGroups[] = $groupID;
      }
    });

    $form = $this->getTestForm('CRM_Contact_Form_Search_Basic', ['radio_ts' => 'ts_all']);
    if ($task === 'Batch') {
      $profile = $this->createTestEntity('UFGroup', ['title' => 'Batch profile', 'group_type' => 'Individual'], 'batch');
      $this->createTestEntity('UFField', ['uf_group_id' => $profile['id'], 'field_name' => 'first_name', 'field_type' => 'Individual', 'label' => 'First'], 'batch_first');
      $form->addSubsequentForm('CRM_Contact_Form_Task_PickProfile', ['uf_group_id' => $profile['id']])
        ->addSubsequentForm('CRM_Contact_Form_Task_Batch', [
          'field' => [$editableID => ['first_name' => 'Changed'], $otherID => ['first_name' => 'Changed']],
        ]);
    }
    else {
      $form->addSubsequentForm('CRM_Contact_Form_Task_' . $task, match ($task) {
        'AddToGroup' => ['group_option' => 0, 'group_id' => $this->ids['Group']['task_group']],
        'RemoveFromGroup' => ['group_id' => $this->ids['Group']['task_group']],
        'AddToTag', 'RemoveFromTag' => ['tag' => (string) $this->ids['Tag']['task_tag']],
        'AlterPreferences' => ['actionTypeOption' => 0, 'pref' => ['do_not_email' => 1]],
      });
    }
    try {
      $form->processForm();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // A refusal bounces; the assertions on the contact cover both outcomes.
    }
    return $otherID;
  }

  private function getUntouchedState(string $task): string {
    return match ($task) {
      'AddToGroup', 'AddToTag', 'AlterPreferences' => '0',
      'RemoveFromGroup', 'RemoveFromTag' => '1',
      'Batch' => 'Original',
    };
  }

  private function getState(string $task, int $contactID): string {
    return match ($task) {
      'AddToGroup', 'RemoveFromGroup' => (string) GroupContact::get(FALSE)->addWhere('contact_id', '=', $contactID)
        ->addWhere('group_id', '=', $this->ids['Group']['task_group'])->addWhere('status', '=', 'Added')->execute()->count(),
      'AddToTag', 'RemoveFromTag' => (string) EntityTag::get(FALSE)->addWhere('entity_table', '=', 'civicrm_contact')
        ->addWhere('entity_id', '=', $contactID)->addWhere('tag_id', '=', $this->ids['Tag']['task_tag'])->execute()->count(),
      'AlterPreferences' => (string) (int) Contact::get(FALSE)->addWhere('id', '=', $contactID)->addSelect('do_not_email')->execute()->single()['do_not_email'],
      'Batch' => Contact::get(FALSE)->addWhere('id', '=', $contactID)->addSelect('first_name')->execute()->single()['first_name'],
    };
  }

}
