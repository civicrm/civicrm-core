<?php

namespace Civi\Schema;

/**
 * @group headless
 */
class OptionsLoaderTest extends \CiviUnitTestCase {

  private string $subjectToRelabel;

  /**
   * Relabel "Meeting" for the activity with the given subject only.
   */
  private function relabelMeetingForSubject(string $subject): void {
    $this->subjectToRelabel = $subject;
    $this->hookClass->setHook('civicrm_fieldOptions', [$this, 'alterActivityTypeOptions']);
  }

  /**
   * @implements \CRM_Utils_Hook::fieldOptions
   */
  public function alterActivityTypeOptions($entity, $field, &$options, $params): void {
    if ($entity === 'Activity' && $field === 'activity_type_id' && ($params['values']['subject'] ?? NULL) === $this->subjectToRelabel) {
      foreach ($options as &$option) {
        if ($option['name'] === 'Meeting') {
          $option['label'] = 'Relabelled';
        }
      }
    }
  }

  /**
   * Lists which depend on other values, on settings, on a callback or on nothing at all.
   */
  public function getFieldsAndValues(): array {
    $unitedStates = 1228;
    $canada = 1039;
    return [
      'option group' => ['Activity', 'activity_type_id', [[], ['id' => 1], ['id' => 2]]],
      'sorted by the entity' => ['Address', 'country_id', [[], ['country_id' => $canada]]],
      'control field' => ['Address', 'state_province_id', [['country_id' => $unitedStates], ['country_id' => $canada], ['country_id' => $unitedStates], []]],
      'chained control fields' => ['Address', 'county_id', [['state_province_id' => 1004, 'country_id' => $unitedStates], ['state_province_id' => 1031, 'country_id' => $unitedStates]]],
      'declared dependency' => ['Participant', 'status_id', [[], ['is_counted' => 1], ['is_counted' => 0], ['is_counted' => 1]]],
      'callback' => ['Contact', 'preferred_language', [[], ['id' => 1]]],
      'no options' => ['Activity', 'subject', [[]]],
    ];
  }

  /**
   * @dataProvider getFieldsAndValues
   */
  public function testGivesTheSameOptionsAsTheEntity(string $entityName, string $fieldName, array $records): void {
    foreach ([TRUE, FALSE] as $includeDisabled) {
      $loader = \Civi::entity($entityName)->getOptionsLoader($fieldName, $includeDisabled);
      foreach ($records as $index => $values) {
        $expected = \Civi::entity($entityName)->getOptions($fieldName, $values, $includeDisabled);
        $this->assertSame($expected, $loader->getOptions($values), "Record $index, includeDisabled " . (int) $includeDisabled);
      }
    }
  }

  /**
   * The list is reused from one record to the next, but the hook is not skipped for any of them.
   */
  public function testHookSeesEveryRecord(): void {
    $this->relabelMeetingForSubject('Second');
    $loader = \Civi::entity('Activity')->getOptionsLoader('activity_type_id', TRUE);
    $getMeetingLabel = fn(string $subject) => array_column($loader->getOptions(['subject' => $subject]), 'label', 'name')['Meeting'];

    $this->assertSame('Meeting', $getMeetingLabel('First'));
    $this->assertSame('Relabelled', $getMeetingLabel('Second'));
    $this->assertSame('Meeting', $getMeetingLabel('Third'));
  }

  /**
   * As above, through the api.
   */
  public function testHookSeesEveryRowOfApiOutput(): void {
    $this->relabelMeetingForSubject('Second');
    $contactId = $this->individualCreate();
    $subjects = ['First', 'Second', 'Third'];
    foreach ($subjects as $subject) {
      $this->createTestEntity('Activity', ['subject' => $subject, 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $contactId], $subject);
    }
    $labels = \Civi\Api4\Activity::get(FALSE)
      ->addSelect('subject', 'activity_type_id:label')
      ->addWhere('id', 'IN', array_map(fn($subject) => $this->getTestEntityID('Activity', $subject), $subjects))
      ->execute()->column('activity_type_id:label', 'subject');

    $this->assertSame(['First' => 'Meeting', 'Second' => 'Relabelled', 'Third' => 'Meeting'], $labels);
  }

}
