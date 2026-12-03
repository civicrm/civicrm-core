<?php

/**
 *   This file is part of CiviCRM
 *
 *   CiviCRM is free software; you can redistribute it and/or
 *   modify it under the terms of the GNU Affero General Public License
 *   as published by the Free Software Foundation; either version 3 of
 *   the License, or (at your option) any later version.
 *
 *   CiviCRM is distributed in the hope that it will be useful,
 *   but WITHOUT ANY WARRANTY; without even the implied warranty of
 *   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *   GNU Affero General Public License for more details.
 *
 *   You should have received a copy of the GNU Affero General Public
 *   License along with this program.  If not, see
 *   <http://www.gnu.org/licenses/>.
 */

use Civi\Api4\ActivityContact;
use Civi\Api4\UserJob;
use Civi\Import\ActivityParser;

/**
 *  Test Activity Import Parser functions
 *
 * @package   CiviCRM
 * @group headless
 * @group import
 */
class CRM_Activity_Import_Parser_ActivityTest extends CiviUnitTestCase {
  use CRMTraits_Custom_CustomDataTrait;
  use CRMTraits_Import_ParserTrait;

  /**
   * Prepare for tests.
   */
  public function setUp():void {
    parent::setUp();
    $this->createLoggedInUser();
    \Civi\Api4\Extension::enable(FALSE)->addWhere('key', '=', 'civiimport')->execute();
  }

  /**
   * Clean up after test.
   */
  public function tearDown():void {
    $this->quickCleanup(['civicrm_contact', 'civicrm_email', 'civicrm_activity', 'civicrm_activity_contact', 'civicrm_user_job', 'civicrm_queue', 'civicrm_queue_item'], TRUE);
    parent::tearDown();
  }

  /**
   *  Test Import.
   *
   * So far this is just testing the class constructor & preparing for more
   * tests.
   */
  public function testImport(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Activity'], 'checkbox');
    $values = [
      'Activity.details' => 'fascinating',
      'Activity.activity_type_id' => 1,
      'Activity.activity_date_time' => '2010-01-06',
      'TargetContact.id' => $this->individualCreate(),
      'Activity.subject' => 'riveting stuff',
      'Activity.' . $this->getCustomFieldName('checkbox', 4) => 'L',
    ];
    $this->importValues($values);
    $this->callAPISuccessGetSingle('Activity', [$this->getCustomFieldName('checkbox') => 'L']);
  }

  /**
   * Test the contact id fields are offered whichever contact type is selected.
   *
   * The mapping UI looks the selected contact type up as a key of the field's
   * contact_type.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6984
   */
  public function testContactIDFieldsSupportAllContactTypes(): void {
    $fields = $this->createImportObject([])->getImportableFieldsMetadata();
    $expected = ['Individual' => 'Individual', 'Organization' => 'Organization', 'Household' => 'Household'];
    foreach (['SourceContact', 'TargetContact', 'AssigneeContact'] as $activityContactType) {
      $this->assertSame($expected, $fields[$activityContactType . '.id']['contact_type']);
    }
  }

  /**
   * Create an import object.
   *
   * @param array $fields
   *
   * @return \Civi\Import\ActivityParser
   */
  protected function createImportObject(array $fields): ActivityParser {
    $mapper = [];
    foreach ($fields as $field) {
      $mapper[] = [$field];
    }
    $importer = new ActivityParser();
    $this->userJobID = $this->getUserJobID(['mapper' => $mapper]);
    $importer->setUserJobID($this->userJobID);
    $importer->init();
    return $importer;
  }

  /**
   * Run the importer.
   *
   * @param array $values
   * @param int $expectedOutcome
   *
   * @return string The error message
   */
  protected function importValues(array $values, int $expectedOutcome = 1): string {
    $importer = $this->createImportObject(array_keys($values));
    try {
      $importer->validateValues(array_values($values));
    }
    catch (CRM_Core_Exception $e) {
      if ($expectedOutcome === 4) {
        return $e->getMessage();
      }
      throw $e;
    }
    // Stand in for rowNumber.
    $values[] = 1;
    $params = array_values($values);
    $importer->import($params);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);

    $row = $dataSource->getRow();
    if ($expectedOutcome === 1) {
      $this->assertSame('IMPORTED', $row['_status']);
      return CRM_Import_Parser::VALID;
    }
    if ($expectedOutcome === 4) {
      $this->assertSame('ERROR', $row['_status'], $row['_status_message']);
      return $row['_status_message'];
    }
  }

  /**
   *  Test source contact is added when not provided.
   */
  public function testImportMissingSourceContact(): void {
    $values = [
      'Activity.activity_type_id' => 1,
      'Activity.activity_date_time' => '2010-01-06',
      'Activity.subject' => 'very unique test subject',
    ];
    $this->importValues($values);
    $activity = \Civi\Api4\Activity::get(FALSE)
      ->addSelect('source_contact_id')
      ->addWhere('subject', '=', 'very unique test subject')
      ->execute()->first();
    $this->assertEquals(\CRM_Core_Session::getLoggedInContactID(), $activity['source_contact_id']);
  }

  /**
   * Test validation of various fields.
   *
   * @dataProvider activityImportValidationProvider
   *
   * @param array $input
   * @param string $expectedError
   *
   * @throws \CRM_Core_Exception
   */
  public function testActivityImportValidation(array $input, string $expectedError): void {
    // Supplement some values that can't be done in a data provider because of timing.
    if (isset($input['replace_me_custom_field'])) {
      $this->createCustomGroupWithFieldOfType(['extends' => 'Activity'], 'radio');
      $input['Activity.' . $this->getCustomFieldName('radio', 4)] = $input['replace_me_custom_field'];
      unset($input['replace_me_custom_field']);
    }

    // There's both an outcome int, like VALID or ERROR, which importValues
    // checks, and then an error string which we check. If we're not expecting
    // an error string, then tell importValues the expected outcome is VALID.
    $actualError = $this->importValues($input,
      empty($expectedError) ? CRM_Import_Parser::VALID : CRM_Import_Parser::ERROR);
    $this->assertStringContainsString($expectedError, $actualError);
  }

  /**
   * Dataprovider for some import tests.
   * @return array
   */
  public static function activityImportValidationProvider(): array {
    /**
     * Because this is a dataprovider that runs before setup, we
     * can't specify values that don't exist yet, but we're mostly
     * testing validation of just the specified ones anyway. The test itself
     * will need to fill in the rest.
     */

    // This needs to be a constant for the reasons above, but this
    // might make it easier to update in future if needed.
    $some_date = '2021-02-06';

    return [
      // explicit index number so easier to find when it fails
      0 => [
        'input' => [
          'Activity.activity_type_id' => 1,
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => '',
      ],

      1 => [
        'input' => [
          'Activity.activity_type_id' => 1,
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
          'replace_me_custom_field' => '3',
        ],
        'expected_error' => '',
      ],

      2 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => '',
      ],

      3 => [
        'input' => [
          'Activity.activity_type_id' => 1,
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => '',
      ],

      5 => [
        'input' => [
          'Activity.activity_type_id' => 1,
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => '',
      ],

      6 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => '',
      ],

      7 => [
        'input' => [
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => 'Missing required fields',
      ],

      8 => [
        'input' => [
          'Activity.activity_type_id' => '',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => 'Missing required fields',
      ],

      9 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => 'Missing required fields',
      ],

      10 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => '',
          'Activity.subject' => 'asubj',
        ],
        'expected_error' => 'Missing required fields',
      ],

      // @todo: This is inconsistent. Subject is required in the map UI but not
      // on import. Should subject be required? Personally I think the import
      // is correct and it shouldn't be required in UI.
      11 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
        ],
        'expected_error' => '',
      ],

      // @todo: This is inconsistent. Subject is required in the map UI but not
      // on import. Should subject be required? Personally I think the import
      // is correct and it shouldn't be required in UI.
      12 => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => '',
        ],
        'expected_error' => '',
      ],

      'invalid_custom_field' => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
          'replace_me_custom_field' => 'InvalidValue',
        ],
        'expected_error' => 'Invalid value for field(s) : Group with field radio: Integer radio',
      ],

      'present_but_empty_custom_field' => [
        'input' => [
          'Activity.activity_type_id' => 'Meeting',
          'Activity.activity_date_time' => $some_date,
          'Activity.subject' => 'asubj',
          'replace_me_custom_field' => '',
        ],
        'expected_error' => '',
      ],
    ];
  }

  /**
   * @param array $mappings
   *
   * @return array
   */
  protected function getMapperFromFieldMappings(array $mappings): array {
    $mapper = [];
    foreach ($mappings as $mapping) {
      $mapper[] = [$mapping['name']];
    }
    return $mapper;
  }

  /**
   * Test the full form-flow import.
   */
  public function testImportCSV() :void {
    $this->individualCreate(['email' => 'mum@example.com']);
    $this->importCSV('activity.csv', [
      ['name' => 'Activity.activity_date_time'],
      ['name' => 'Activity.status_id'],
      ['name' => 'TargetContact.email_primary.email'],
      ['name' => 'Activity.activity_type_id'],
      ['name' => 'Activity.details'],
      ['name' => 'Activity.duration'],
      ['name' => 'Activity.priority_id'],
      ['name' => 'Activity.location'],
      ['name' => 'Activity.subject'],
      ['name' => 'do_not_import'],
    ], [], 'create', ['TargetContact' => ['dedupe_rule' => ['unique_email_match'], 'contact_type' => NULL]]);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $row = $dataSource->getRow();
    $this->assertSame('IMPORTED', $row['_status'], $row['_status_message']);
    $this->callAPISuccessGetSingle('Activity', ['priority_id' => 'Urgent']);
  }

  /**
   * Test the full form-flow import and make sure we can map source/target external identifier correctly.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportCSVExternalIdentifier() :void {
    $contactID1 = $this->individualCreate(['email' => 'mum@example.com', 'external_identifier' => 'individual1']);
    $contactID2 = $this->individualCreate(['email' => 'mum@example.com', 'external_identifier' => 'individual2'], 'individual_2');
    $this->importCSV('activityexternalidentifier.csv', [
      ['name' => 'Activity.activity_date_time'],
      ['name' => 'Activity.status_id'],
      ['name' => 'TargetContact.email_primary.email'],
      ['name' => 'Activity.activity_type_id'],
      ['name' => 'Activity.details'],
      ['name' => 'Activity.duration'],
      ['name' => 'Activity.priority_id'],
      ['name' => 'Activity.location'],
      ['name' => 'Activity.subject'],
      ['name' => 'do_not_import'],
      ['name' => 'SourceContact.external_identifier'],
      ['name' => 'TargetContact.external_identifier'],
    ]);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $row = $dataSource->getRow();
    $this->assertSame('IMPORTED', $row['_status']);
    $activity = $this->callAPISuccessGetSingle('Activity', ['priority_id' => 'Urgent']);
    $activityContacts = ActivityContact::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->addSelect('record_type_id:name')
      ->addSelect('contact_id')
      ->execute()->indexBy('record_type_id:name');
    $this->assertCount(2, $activityContacts);
    $this->assertEquals($contactID1, $activityContacts['Activity Source']['contact_id']);
    $this->assertEquals($contactID2, $activityContacts['Activity Targets']['contact_id']);
  }

  /**
   * @param array $submittedValues
   *
   * @return int
   * @noinspection PhpDocMissingThrowsInspection
   */
  protected function getUserJobID(array $submittedValues = []): int {
    $queryFields = ['first_name'];
    foreach (array_keys($submittedValues['mapper']) as $key) {
      if ($key > 0) {
        $queryFields[] = '"value_' . $key . '" AS field_' . $key;
      }
    }
    $userJobID = UserJob::create()->setValues([
      'metadata' => [
        'submitted_values' => array_merge([
          'contactType' => 'Individual',
          'contactSubType' => '',
          'dataSource' => 'CRM_Import_DataSource_SQL',
          'sqlQuery' => 'SELECT ' . implode(', ', $queryFields) . ' FROM civicrm_contact',
        ], $submittedValues),
      ],
      'status_id:name' => 'draft',
      'job_type' => 'activity_import',
    ])->execute()->first()['id'];
    if ($submittedValues['dataSource'] ?? NULL === 'CRM_Import_DataSource') {
      $dataSource = new CRM_Import_DataSource_CSV($userJobID);
    }
    else {
      $dataSource = new CRM_Import_DataSource_SQL($userJobID);
    }
    $dataSource->initialize();
    return $userJobID;
  }

  /**
   * Get the import's datasource form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getDataSourceForm(array $submittedValues): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_Activity_Import_Form_DataSource', $submittedValues);
  }

  /**
   * Get the import's mapField form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getMapFieldForm(array $submittedValues): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_Activity_Import_Form_MapField', $submittedValues, ['id' => $this->userJobID]);
  }

  /**
   * Get the import's preview form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getPreviewForm(array $submittedValues): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_Activity_Import_Form_Preview', $submittedValues, ['id' => $this->userJobID]);
  }

}
