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
 * Tests for the Find Participants results selector.
 *
 * @group headless
 */
class CRM_Event_Selector_SearchTest extends CiviUnitTestCase {

  /**
   * @var int
   */
  protected $customFieldID;

  /**
   * @var int
   */
  protected $eventID;

  public function setUp(): void {
    parent::setUp();
    $group = $this->customGroupCreate(['extends' => 'Participant', 'title' => 'Registration details']);
    $field = $this->customFieldCreate([
      'custom_group_id' => $group['id'],
      'label' => 'Recruited by',
      'default_value' => '',
    ]);
    $this->customFieldID = (int) $field['id'];
    $event = $this->eventCreateUnpaid();
    $this->eventID = (int) $event['id'];
    $this->participantCreate([
      'event_id' => $this->eventID,
      'custom_' . $this->customFieldID => 'Test Organiser',
    ]);
    $this->createLoggedInUser();
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access CiviEvent',
      'view event participants',
      'access all custom data',
    ];
  }

  public function tearDown(): void {
    Civi::settings()->revert('participant_search_extra_columns');
    $this->quickCleanup(['civicrm_participant', 'civicrm_event'], TRUE);
    parent::tearDown();
  }

  /**
   * By default no extra columns are shown.
   */
  public function testNoExtraColumnsByDefault(): void {
    $selector = $this->getSelector();
    $headers = $selector->getColumnHeaders();
    $this->assertNotContains('Recruited by', array_column($headers, 'name'));
    $rows = $selector->getRows(CRM_Core_Action::VIEW, 0, 25, NULL);
    $this->assertCount(1, $rows);
    $this->assertArrayNotHasKey('extra_columns', $rows[0]);
  }

  /**
   * Configured participant custom fields are added after Role, before Actions.
   */
  public function testExtraColumnsFromSetting(): void {
    $this->assertArrayHasKey($this->customFieldID, CRM_Event_Selector_Search::getExtraColumnOptions());
    Civi::settings()->set('participant_search_extra_columns', [$this->customFieldID]);

    $selector = $this->getSelector();
    $headers = $selector->getColumnHeaders();
    $count = count($headers);
    $this->assertEquals('Role', $headers[$count - 3]['name']);
    $this->assertEquals('Recruited by', $headers[$count - 2]['name']);
    $this->assertEquals('Actions', $headers[$count - 1]['desc']);

    $rows = $selector->getRows(CRM_Core_Action::VIEW, 0, 25, NULL);
    $this->assertCount(1, $rows);
    $this->assertEquals(['custom_' . $this->customFieldID => 'Test Organiser'], $rows[0]['extra_columns']);
  }

  /**
   * Fields the user may not view are not shown.
   */
  public function testExtraColumnsRespectCustomDataPermission(): void {
    Civi::settings()->set('participant_search_extra_columns', [$this->customFieldID]);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access CiviEvent',
      'view event participants',
    ];
    $selector = $this->getSelector();
    $this->assertNotContains('Recruited by', array_column($selector->getColumnHeaders(), 'name'));
  }

  /**
   * @return \CRM_Event_Selector_Search
   */
  protected function getSelector(): CRM_Event_Selector_Search {
    $queryParams = [['event_id', '=', $this->eventID, 0, 0]];
    return new CRM_Event_Selector_Search($queryParams, CRM_Core_Action::VIEW, NULL, FALSE, NULL, 'search');
  }

}
