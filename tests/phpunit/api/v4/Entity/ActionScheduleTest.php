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

namespace api\v4\Entity;

use api\v4\Api4TestBase;
use Civi\Api4\ActionSchedule;

/**
 * Test ActionSchedule functionality
 *
 * @group headless
 */
class ActionScheduleTest extends Api4TestBase {

  public function testGetOptionsBasic(): void {
    $fields = ActionSchedule::getFields(FALSE)
      ->setLoadOptions(['id', 'name', 'label', 'icon'])
      ->execute()
      ->indexBy('name');

    $this->assertContainsEquals(['id' => '1', 'name' => 'activity_type', 'label' => 'Activity', 'icon' => 'fa-tasks'], $fields['mapping_id']['options']);
    $this->assertContainsEquals(['id' => 'contribpage', 'name' => 'contribpage', 'label' => 'Contribution Page', 'icon' => 'fa-credit-card'], $fields['mapping_id']['options']);

    $this->assertContainsEquals(['id' => 'day', 'name' => 'day', 'label' => 'days'], $fields['start_action_unit']['options']);
    $this->assertContainsEquals(['id' => 'week', 'name' => 'week', 'label' => 'weeks'], $fields['repetition_frequency_unit']['options']);
    $this->assertContainsEquals(['id' => 'month', 'name' => 'month', 'label' => 'months'], $fields['end_frequency_unit']['options']);

    $this->assertSame('manual', $fields['recipient']['options'][0]['name']);
    $this->assertSame('group', $fields['recipient']['options'][1]['name']);

    $this->assertSame(1, $fields['limit_to']['options'][0]['id']);
    $this->assertSame('limit', $fields['limit_to']['options'][0]['name']);
    $this->assertSame(2, $fields['limit_to']['options'][1]['id']);
    $this->assertSame('add', $fields['limit_to']['options'][1]['name']);

    $this->assertEquals(['name', 'label', 'icon'], $fields['mapping_id']['suffixes']);
  }

  public function testGetFieldsForActivity(): void {
    $fields = ActionSchedule::getFields(FALSE)
      ->setLoadOptions(TRUE)
      ->addValue('mapping_id:name', 'activity_type')
      ->execute()
      ->indexBy('name');

    $this->assertSame('Activity Type', $fields['entity_value']['label']);
    $this->assertContains('Meeting', $fields['entity_value']['options']);
    $this->assertSame('Activity Status', $fields['entity_status']['label']);
    $this->assertContains('Scheduled', $fields['entity_status']['options']);
    $this->assertArrayHasKey('activity_date_time', $fields['start_action_date']['options']);
    $this->assertArrayHasKey('1', $fields['limit_to']['options']);
    $this->assertArrayNotHasKey('2', $fields['limit_to']['options']);

    $this->assertSame(0, $fields['start_action_offset']['input_attrs']['min']);
  }

  /**
   * Without 'administer CiviCRM data', only the reminders of an editable event can be updated.
   */
  public function testEventManagerUpdatesEventRemindersOnly(): void {
    $event = $this->createTestRecord('Event');
    $eventReminder = $this->createTestRecord('ActionSchedule', [
      'mapping_id' => \CRM_Event_ActionMapping::EVENT_NAME_MAPPING_ID,
      'entity_value' => [$event['id']],
    ]);
    $activityReminder = $this->createTestRecord('ActionSchedule', [
      'mapping_id' => \CRM_Activity_ActionMapping::ACTIVITY_MAPPING_ID,
      'entity_value' => [1],
    ]);
    $this->createLoggedInUser();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviEvent', 'view event info', 'edit all events'];
    ActionSchedule::update()
      ->addWhere('id', '=', $eventReminder['id'])
      ->addValue('title', 'Changed by an event manager')
      ->execute();
    $this->assertSame('Changed by an event manager', ActionSchedule::get(FALSE)->addWhere('id', '=', $eventReminder['id'])->execute()->single()['title']);

    foreach ([
      'another kind of reminder' => [$activityReminder['id'], ['title' => 'Changed by an event manager']],
      'a reminder moved to another mapping' => [$eventReminder['id'], ['mapping_id' => \CRM_Activity_ActionMapping::ACTIVITY_MAPPING_ID]],
    ] as $case => [$id, $values]) {
      try {
        ActionSchedule::update()->addWhere('id', '=', $id)->setValues($values)->execute();
        $this->fail("An event manager should not update $case");
      }
      catch (\Civi\API\Exception\UnauthorizedException $e) {
      }
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'administer CiviCRM data'];
    ActionSchedule::update()
      ->addWhere('id', '=', $activityReminder['id'])
      ->addValue('title', 'Changed by an administrator')
      ->execute();
    $this->assertSame('Changed by an administrator', ActionSchedule::get(FALSE)->addWhere('id', '=', $activityReminder['id'])->execute()->single()['title']);
  }

}
