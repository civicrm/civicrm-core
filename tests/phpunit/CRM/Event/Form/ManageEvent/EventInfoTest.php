<?php

use Civi\Api4\EntityTag;
use Civi\Api4\Event;
use Civi\Api4\UFJoin;
use Civi\Api4\Tag;

class CRM_Event_Form_ManageEvent_EventInfoTest extends CiviUnitTestCase {

  use CRMTraits_Custom_CustomDataTrait;

  /**
   * Set up a correct array of form values.
   *
   * @return array
   */
  private function getCorrectFormFields(): array {
    return [
      'title' => 'A test event',
      'event_type_id' => 1,
      'default_role_id' => 1,
      'start_date' => date('Y-m-d'),
      'end_date' => date('Y-m-d', time() + 86400),
      'is_template' => '0',
    ];
  }

  /**
   * Test correct form submission.
   * @dataProvider isTemplateProvider
   * @param string $is_template
   */
  public function testValidFormSubmission(string $is_template): void {
    $values = array_merge($this->getCorrectFormFields(), ['is_template' => $is_template]);
    $validationResult = \CRM_Event_Form_ManageEvent_EventInfo::formRule($values);
    $this->assertEmpty($validationResult);
  }

  /**
   * Test end date not allowed with only 'time' part.
   */
  public function testEndDateWithoutDateNotAllowed(): void {
    $values = $this->getCorrectFormFields();
    $values['end_date'] = '00:01';
    $validationResult = \CRM_Event_Form_ManageEvent_EventInfo::formRule($values);
    $this->assertArrayHasKey('end_date', $validationResult);
  }

  /**
   * Test end date must be after start date.
   */
  public function testEndDateBeforeStartDateNotAllowed(): void {
    $values = $this->getCorrectFormFields();
    $values['end_date'] = '1900-01-01 00:00';
    $validationResult = \CRM_Event_Form_ManageEvent_EventInfo::formRule($values);
    $this->assertArrayHasKey('end_date', $validationResult);
  }

  /**
   * Submitted tags replace the event's existing tags.
   */
  public function testTagsSavedOnEdit(): void {
    $tagA = $this->createEventTag('A');
    $tagB = $this->createEventTag('B');
    $eventID = $this->eventCreateUnpaid()['id'];

    $this->addEventTag($eventID, $tagA);

    $this->submitEventInfo(
    ['tag' => (string) $tagB],
    ['id' => $eventID, 'action' => 'update']
    );
    $this->assertSame([$tagB], $this->getEventTagIDs($eventID));

    $this->submitEventInfo(
    ['tag' => ''],
    ['id' => $eventID, 'action' => 'update']
    );
    $this->assertSame([], $this->getEventTagIDs($eventID));
  }

  /**
   * Event templates can have tags.
   */
  public function testTagsSavedOnEventTemplate(): void {
    $tag = $this->createEventTag('A');
    $templateID = $this->createTestEntity('Event', [
      'is_template' => TRUE,
      'template_title' => 'A template',
      'event_type_id' => 1,
    ], 'template')['id'];

    $this->submitEventInfo([
      'is_template' => '1',
      'template_title' => 'A template',
      'tag' => (string) $tag,
    ], ['id' => $templateID, 'action' => 'update']);

    $this->assertSame([$tag], $this->getEventTagIDs($templateID));
  }

  /**
   * Submitted tags replace the tags inherited from a template.
   */
  public function testTagsInheritedFromTemplateAreReplaced(): void {
    $tagA = $this->createEventTag('A');
    $tagB = $this->createEventTag('B');
    $tagSet = $this->createEventTag('Set', ['is_tagset' => 1]);
    $child1 = $this->createEventTag('Child 1', ['parent_id' => $tagSet]);
    $child2 = $this->createEventTag('Child 2', ['parent_id' => $tagSet]);

    $templateID = $this->createTestEntity('Event', [
      'is_template' => TRUE,
      'template_title' => 'A template',
      'event_type_id' => 1,
    ], 'template')['id'];

    $this->addEventTag($templateID, $tagA);
    $this->addEventTag($templateID, $child1);

    $this->submitEventInfo([
      'template_id' => $templateID,
      'tag' => (string) $tagB,
      'event_taglist' => [$tagSet => "$child1,$child2"],
    ], ['action' => 'add', 'template_id' => $templateID]);

    $eventID = (int) CRM_Core_DAO::singleValueQuery(
    'SELECT MAX(id) FROM civicrm_event'
    );

    $expectedTags = [$tagB, $child1, $child2];
    sort($expectedTags);

    $this->assertSame($expectedTags, $this->getEventTagIDs($eventID));

    // The template's tags should not change.
    $templateTags = [$tagA, $child1];
    sort($templateTags);

    $this->assertSame($templateTags, $this->getEventTagIDs($templateID));
  }

  /**
   * An empty tagset clears inherited tags.
   */
  public function testEmptyTagsetClearsInheritedTags(): void {
    $tagSet = $this->createEventTag('Set', ['is_tagset' => 1]);
    $child = $this->createEventTag('Child', ['parent_id' => $tagSet]);

    $templateID = $this->createTestEntity('Event', [
      'is_template' => TRUE,
      'template_title' => 'A template',
      'event_type_id' => 1,
    ], 'template')['id'];

    $this->addEventTag($templateID, $child);

    $this->submitEventInfo([
      'template_id' => $templateID,
      'event_taglist' => [$tagSet => ''],
    ], ['action' => 'add', 'template_id' => $templateID]);

    $eventID = (int) CRM_Core_DAO::singleValueQuery(
    'SELECT MAX(id) FROM civicrm_event'
    );

    $this->assertSame([], $this->getEventTagIDs($eventID));
  }

  /**
   * The tag element is available to Smarty even when no event tags exist.
   */
  public function testTagElementDeclaredWhenNoEventTagsExist(): void {
    // Delete child tags before their tagset parents.
    Tag::delete(FALSE)
      ->addWhere('used_for', 'CONTAINS', 'civicrm_event')
      ->addWhere('parent_id', 'IS NOT NULL')
      ->execute();

    Tag::delete(FALSE)
      ->addWhere('used_for', 'CONTAINS', 'civicrm_event')
      ->execute();

    $eventID = $this->eventCreateUnpaid()['id'];
    $form = $this->getFormObject(
    'CRM_Event_Form_ManageEvent_EventInfo',
    [],
    ['id' => $eventID, 'action' => 'update']
    );

    $form->preProcess();
    $form->buildForm();

    $this->assertFalse($form->elementExists('tag'));
    $this->assertArrayHasKey('tag', $form->toSmarty());
  }

  /**
   * Copy opens the new event form filled in from the original event, and only creates the copy,
   * with the original's other settings, on submit.
   */
  public function testCopy(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Event']);
    $fileFieldID = (int) $this->createFileCustomField(['custom_group_id' => $this->ids['CustomGroup']['Custom Group'], 'label' => 'Attachment'])['id'];
    $file = $this->createTestEntity('File', ['file_name' => 'agenda.txt', 'mime_type' => 'text/plain', 'content' => 'Agenda']);
    $original = $this->eventCreateUnpaid([
      'title' => 'Annual meeting',
      $this->getCustomFieldName() => 'Original text',
      'custom_' . $fileFieldID => $file['id'],
    ]);
    $this->createTestEntity('ActionSchedule', [
      'title' => 'Copy test reminder',
      'mapping_id' => CRM_Event_ActionMapping::EVENT_NAME_MAPPING_ID,
      'entity_value' => [$original['id']],
      'start_action_date' => 'event_start_date',
      'start_action_offset' => 1,
      'start_action_unit' => 'day',
      'start_action_condition' => 'before',
    ]);
    $profile = $this->createTestEntity('UFGroup', ['title' => 'Copy test profile', 'name' => 'copy_test_profile']);
    $this->createTestEntity('UFJoin', [
      'module' => 'CiviEvent',
      'entity_table' => 'civicrm_event',
      'entity_id' => $original['id'],
      'uf_group_id' => $profile['id'],
      'weight' => 1,
    ]);
    $eventCount = Event::get(FALSE)->selectRowCount()->execute()->count();
    $urlParameters = ['action' => 'copy', 'original' => $original['id']];

    $form = $this->getTestForm('CRM_Event_Form_ManageEvent_EventInfo', [], $urlParameters)
      ->processForm(\Civi\Test\FormWrapper::BUILT);
    $defaults = $form->getDefaultValues();
    $this->assertSame('Copy of Annual meeting', $defaults['title']);
    $this->assertSame(Event::get(FALSE)->addWhere('id', '=', $original['id'])->execute()->single()['start_date'], $defaults['start_date']);
    $this->assertSame($eventCount, Event::get(FALSE)->selectRowCount()->execute()->count());

    // A template_id in the submission is ignored: the event in the url is copied
    $other = $this->eventCreateUnpaid(['title' => 'Other event'], 'other');
    $this->submitEventInfo(['title' => 'Annual meeting 2027', 'template_id' => $other['id'], $this->getCustomFieldName() => 'Copy text'], $urlParameters);
    $copy = Event::get(FALSE)
      ->addSelect('*', 'custom.*')
      ->addWhere('title', '=', 'Annual meeting 2027')
      ->execute()->single();
    // Submitted custom values are saved, others (here a file, which the form can't resubmit) are copied
    $this->assertSame('Copy text', $copy[$this->getCustomFieldName('text', 4)]);
    $copyFileID = $copy[CRM_Core_BAO_CustomField::getLongNameFromShortName('custom_' . $fileFieldID)];
    $this->assertNotEmpty($copyFileID);
    // The copy gets its own copy of the file
    $this->assertNotSame($file['id'], $copyFileID);
    $copyFile = \Civi\Api4\File::get(FALSE)->addWhere('id', '=', $copyFileID)->execute()->single();
    $this->assertStringEqualsFile(CRM_Core_Config::singleton()->customFileUploadDir . $copyFile['uri'], 'Agenda');
    $this->assertSame(1, \Civi\Api4\ActionSchedule::get(FALSE)
      ->addWhere('mapping_id', '=', CRM_Event_ActionMapping::EVENT_NAME_MAPPING_ID)
      ->addWhere('entity_value', 'CONTAINS', $copy['id'])
      ->execute()->count());
    $this->assertNotSame($original['id'], $copy['id']);
    $this->assertFalse($copy['is_template']);
    $this->assertSame('Annual meeting', Event::get(FALSE)->addWhere('id', '=', $original['id'])->execute()->single()['title']);
    $this->assertSame(1, UFJoin::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_event')
      ->addWhere('entity_id', '=', $copy['id'])
      ->addWhere('uf_group_id', '=', $profile['id'])
      ->execute()->count());
  }

  /**
   * A template the user can't see can't be used, in the url or on the form.
   */
  public function testTemplateNeedsAccess(): void {
    $template = $this->eventCreateUnpaid(['is_template' => TRUE, 'template_title' => 'Private template'], 'template');
    $this->createLoggedInUser();
    $this->setPermissions(['access CiviCRM', 'access CiviEvent', 'view event info']);

    $this->assertPermissionBounce(fn() => $this->getTestForm('CRM_Event_Form_ManageEvent_EventInfo', [], ['action' => 'add', 'template_id' => $template['id']])
      ->processForm(\Civi\Test\FormWrapper::BUILT));
    $this->assertPermissionBounce(fn() => $this->submitEventInfo(['template_id' => $template['id']], ['action' => 'add']));
  }

  /**
   * Only a template can be chosen as one.
   */
  public function testTemplateMustBeATemplate(): void {
    $event = $this->eventCreateUnpaid(['title' => 'Not a template']);
    $this->assertPermissionBounce(fn() => $this->submitEventInfo(['template_id' => $event['id']], ['action' => 'add']));
  }

  /**
   * A template is only used to create an event: it isn't applied to an existing one.
   */
  public function testTemplateIgnoredOnUpdate(): void {
    $template = $this->eventCreateUnpaid(['is_template' => TRUE, 'template_title' => 'Online template', 'is_online_registration' => TRUE], 'template');
    $event = $this->eventCreateUnpaid(['title' => 'Existing event', 'is_online_registration' => FALSE]);
    $eventCount = $this->getEventCount();
    $this->submitEventInfo(['title' => 'Existing event', 'template_id' => $template['id']], ['action' => 'update', 'id' => $event['id']]);
    $this->assertSame($eventCount, $this->getEventCount());
    $this->assertFalse(Event::get(FALSE)->addWhere('id', '=', $event['id'])->execute()->single()['is_online_registration']);
  }

  /**
   * A user who can edit an event can copy it, even without the permission to view it; a user who can do neither can't.
   */
  public function testCopyWithEditPermission(): void {
    $original = $this->eventCreateUnpaid(['title' => 'Editable event']);
    $this->createLoggedInUser();
    $this->setPermissions(['access CiviCRM', 'access CiviEvent', 'view event info', 'edit all events']);
    $form = $this->getTestForm('CRM_Event_Form_ManageEvent_EventInfo', [], ['action' => 'copy', 'original' => $original['id']])
      ->processForm(\Civi\Test\FormWrapper::BUILT);
    $this->assertSame('Copy of Editable event', $form->getDefaultValues()['title']);

    $this->setPermissions(['access CiviCRM', 'access CiviEvent', 'view event info']);
    \Civi::$statics['CRM_Event_BAO_Event'] = [];
    $this->assertPermissionBounce(fn() => $this->getTestForm('CRM_Event_Form_ManageEvent_EventInfo', [], ['action' => 'copy', 'original' => $original['id']])
      ->processForm(\Civi\Test\FormWrapper::BUILT));
  }

  /**
   * Assert the form is refused, and creates no event.
   */
  private function assertPermissionBounce(callable $openForm): void {
    $eventCount = $this->getEventCount();
    try {
      // The form wrapper keeps the exception of a redirect in postProcess
      $exception = $openForm()->getException();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $exception = $e;
    }
    $this->assertNotNull($exception, 'The form should have been refused');
    $this->assertStringContainsString('You do not have permission to access this page.', $exception->getMessage());
    $this->assertSame($eventCount, $this->getEventCount());
  }

  /**
   * Count events, templates included.
   */
  private function getEventCount(): int {
    return (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_event');
  }

  /**
   * Submit the event info form.
   */
  private function submitEventInfo(array $values, array $urlParameters): \Civi\Test\FormWrapper {
    return $this->getTestForm(
    'CRM_Event_Form_ManageEvent_EventInfo',
    array_merge($this->getCorrectFormFields(), ['end_date' => ''], $values),
    $urlParameters
    )->processForm();
  }

  /**
   * Create a tag for an event.
   */
  private function createEventTag(string $label, array $values = []): int {
    return (int) $this->createTestEntity('Tag', $values + [
      'name' => uniqid('event_tag_'),
      'label' => $label,
      'used_for' => ['civicrm_event'],
    ], $label)['id'];
  }

  /**
   * Add a tag to an event.
   */
  private function addEventTag(int $eventID, int $tagID): void {
    EntityTag::create(FALSE)->setValues([
      'entity_table' => 'civicrm_event',
      'entity_id' => $eventID,
      'tag_id' => $tagID,
    ])->execute();
  }

  /**
   * Return the tag IDs for an event.
   */
  private function getEventTagIDs(int $eventID): array {
    $ids = (array) EntityTag::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_event')
      ->addWhere('entity_id', '=', $eventID)
      ->execute()
      ->column('tag_id');

    sort($ids);
    return $ids;
  }

  /**
   * Data Provider to test both regular events and event templates.
   *
   * @return array
   */
  public static function isTemplateProvider(): array {
    return [['0'], ['1']];
  }

}
