<?php
namespace Civi\Afform;

use Civi\Api4\Afform;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\AfformSubmission;
use Civi\Api4\AfformSubmissionData;
use Civi\Test\Api4TestTrait;
use Civi\Test\HeadlessInterface;

/**
 * @group headless
 */
class AfformSubmissionDataTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {
  use Api4TestTrait;

  protected $formName;

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform'])
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    \CRM_Core_Config::singleton()->userPermissionTemp = new \CRM_Core_Permission_Temp();
    \CRM_Core_Config::singleton()->userPermissionTemp->grant('administer CiviCRM');
    $this->formName = 'mock_data_form_' . rand(0, 100000);
  }

  public function tearDown(): void {
    Afform::revert(FALSE)
      ->addWhere('name', 'IN', [$this->formName, $this->formName . '_own'])
      ->execute();
    $this->deleteTestRecords();
    parent::tearDown();
  }

  protected function createTestForm() {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'Hello'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1" af-repeat="Add">
    <af-field name="first_name" />
    <af-field name="last_name" defn="{label: 'Your Surname'}"/>
    <af-field name="gender_id" />
    <af-field name="preferred_communication_method" />
    <af-field name="contact_sub_type:name" />
    <div af-join="Email" data="{location_type_id: 1}" af-repeat="Add">
      <af-field name="email" />
    </div>
  </fieldset>
  <af-field defn="{name: 'extra_field_1', input_type: 'Text', label: 'My Field :)'}" />
  <button class="af-button btn btn-primary" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'title' => 'Test Data Form',
        'name' => $this->formName,
        'layout' => $layout,
        'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
        'create_submission' => TRUE,
      ])
      ->execute();
  }

  public function testGetFields(): void {
    $this->createTestForm();

    $actions = AfformSubmissionData::getActions(FALSE)
      ->addSelect('name', 'ui_params')
      ->execute()
      ->indexBy('name');

    $this->assertContains($this->formName, array_column($actions['get']['ui_params'][0]['options'], 'id'));
    $this->assertContains($this->formName, array_column($actions['getFields']['ui_params'][0]['options'], 'id'));

    $fields = AfformSubmissionData::getFields(FALSE)
      ->setAfformName($this->formName)
      ->setLoadOptions(TRUE)
      ->execute()
      ->indexBy('name');

    // Base fields
    $this->assertArrayHasKey('id', $fields);
    $this->assertArrayHasKey('contact_id', $fields);
    $this->assertArrayHasKey('submission_date', $fields);
    $this->assertArrayHasKey('status_id', $fields);
    $this->assertArrayNotHasKey('afform_name', $fields);

    // Dynamic fields with index 0
    $this->assertSame('Individual1: First Name', $fields['Individual1.0.first_name']['label']);
    $this->assertSame('Individual1: Last Name', $fields['Individual1.0.last_name']['title']);
    $this->assertSame('Individual1: Your Surname', $fields['Individual1.0.last_name']['label']);
    $this->assertArrayHasKey('Individual1.0.gender_id', $fields);
    $this->assertArrayHasKey('Individual1.0.preferred_communication_method', $fields);
    $this->assertArrayHasKey('Individual1.0.contact_sub_type', $fields);
    $this->assertArrayHasKey('Individual1.0.id', $fields);
    $this->assertSame('Individual', $fields['Individual1.0.id']['fk_entity']);
    $this->assertArrayHasKey('Individual1.0.Email.0.email', $fields);
    $this->assertArrayHasKey('Individual1.0.Email.0.id', $fields);

    // Metadata assertions
    $this->assertSame(1, $fields['Individual1.0.preferred_communication_method']['serialize']);
    $this->assertSame(1, $fields['Individual1.0.contact_sub_type']['serialize']);
    $this->assertSame('Integer', $fields['Individual1.0.gender_id']['data_type']);

    // Extra fields (unindexed)
    $this->assertArrayHasKey('extra.extra_field_1', $fields);
    $this->assertSame('My Field :)', $fields['extra.extra_field_1']['label']);

    // Test internal action entityFields()
    $action = \Civi\Api4\AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName);

    $fields = $action->entityFields();
    $this->assertArrayHasKey('Individual1.0.first_name', $fields);
    $this->assertArrayHasKey('extra.extra_field_1', $fields);

    // Verify caching: without afformName, Individual1.0.first_name shouldn't be there
    $action2 = \Civi\Api4\AfformSubmissionData::get(FALSE);
    $fields2 = $action2->entityFields();
    $this->assertArrayNotHasKey('Individual1.0.first_name', $fields2);
    $this->assertArrayHasKey('status_id', $fields2);
  }

  public function testGetSubmissionData(): void {
    $this->createLoggedInUser([
      'first_name' => 'Current',
      'last_name' => 'User',
    ]);
    $this->createTestForm();

    // 1. Submit some data
    $values = [
      'Individual1' => [
        [
          'fields' => [
            'first_name' => 'John',
            'last_name' => 'Doe',
            // Male
            'gender_id' => '2',
            // Phone, Email
            'preferred_communication_method' => ['1', '2'],
            'contact_sub_type:name' => ['Student', 'Staff'],
          ],
          'joins' => [
            'Email' => [
              [
                'email' => 'john.doe1@example.com',
              ],
              [
                'email' => 'john.doe2@example.com',
              ],
            ],
          ],
        ],
        [
          'fields' => [
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            // Female
            'gender_id' => '1',
            // Phone
            'preferred_communication_method' => ['1'],
            'contact_sub_type:name' => ['Student'],
          ],
          'joins' => [
            'Email' => [
              [
                'email' => 'jane.smith@example.com',
              ],
            ],
          ],
        ],
        [
          'fields' => [
            'first_name' => 'Jack',
            'last_name' => 'Jones',
          ],
          'joins' => [
            'Email' => [
              [
                'email' => 'jack.jones@example.com',
              ],
            ],
          ],
        ],
      ],
      'extra' => [
        'fields' => [
          'extra_field_1' => 'Hello World',
        ],
      ],
    ];

    Afform::submit()
      ->setName($this->formName)
      ->setValues($values)
      ->execute();

    // 2. Fetch submission data
    $records = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->execute();

    $this->assertCount(1, $records);
    $record = $records[0];

    // By default, dynamic fields at index 0 should be populated
    $this->assertSame('John', $record['Individual1.0.first_name']);
    $this->assertSame('Doe', $record['Individual1.0.last_name']);
    $this->assertSame('2', $record['Individual1.0.gender_id']);
    $this->assertEquals(['1', '2'], $record['Individual1.0.preferred_communication_method']);
    $this->assertEquals(['Student', 'Staff'], $record['Individual1.0.contact_sub_type:name']);
    $this->assertSame('john.doe1@example.com', $record['Individual1.0.Email.0.email']);
    $this->assertSame('Hello World', $record['extra.extra_field_1']);
    $this->assertIsNumeric($record['Individual1.0.id']);
    $this->assertIsNumeric($record['Individual1.0.Email.0.id']);

    // Indices other than 0 should not be returned by default
    $this->assertArrayNotHasKey('Individual1.1.first_name', $record);
    $this->assertArrayNotHasKey('Individual1.2.first_name', $record);
    $this->assertArrayNotHasKey('Individual1.0.Email.1.email', $record);

    // 3. Query with explicit SELECT for other indices (0, 1 & 2) and pseudoconstant suffixes
    $recordsWithIndices = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addSelect(
        '*',
        'Individual1.0.first_name',
        'Individual1.1.first_name',
        'Individual1.0.Email.1.email',
        'Individual1.1.Email.0.email',
        'Individual1.2.first_name',
        'Individual1.2.Email.0.email',
        'contact_id.sort_name',
        'status_id:label',
        'Individual1.0.gender_id:label',
        'Individual1.0.preferred_communication_method:label',
        'Individual1.0.contact_sub_type:label',
        // omitting suffix entirely
        'Individual1.0.contact_sub_type',
      )
      ->execute();

    $this->assertCount(1, $recordsWithIndices);
    $recordWithIndices = $recordsWithIndices[0];

    $this->assertSame('User, Current', $recordWithIndices['contact_id.sort_name']);
    $this->assertSame('john.doe2@example.com', $recordWithIndices['Individual1.0.Email.1.email']);
    $this->assertSame('John', $recordWithIndices['Individual1.0.first_name']);
    $this->assertSame('Jane', $recordWithIndices['Individual1.1.first_name']);
    $this->assertSame('jane.smith@example.com', $recordWithIndices['Individual1.1.Email.0.email']);
    $this->assertSame('Jack', $recordWithIndices['Individual1.2.first_name']);
    $this->assertSame('jack.jones@example.com', $recordWithIndices['Individual1.2.Email.0.email']);
    $this->assertSame('Processed', $recordWithIndices['status_id:label']);
    $this->assertSame('Male', $recordWithIndices['Individual1.0.gender_id:label']);
    $this->assertSame(['Phone', 'Email'], $recordWithIndices['Individual1.0.preferred_communication_method:label']);
    $this->assertSame(['Student', 'Staff'], $recordWithIndices['Individual1.0.contact_sub_type:label']);
    $this->assertSame(['Student', 'Staff'], $recordWithIndices['Individual1.0.contact_sub_type']);
  }

  public function testWhereFiltering(): void {
    $this->createLoggedInUser([
      'first_name' => 'Current',
      'last_name' => 'User',
    ]);
    $this->createTestForm();

    // Submit submission 1 (Alice)
    Afform::submit()
      ->setName($this->formName)
      ->setValues([
        'Individual1' => [
          [
            'fields' => [
              'first_name' => 'Alice',
              'last_name' => 'Jones',
            ],
          ],
        ],
      ])
      ->execute();

    // Submit submission 2 (Bob)
    Afform::submit()
      ->setName($this->formName)
      ->setValues([
        'Individual1' => [
          [
            'fields' => [
              'first_name' => 'Bob',
              'last_name' => 'Smith',
            ],
          ],
        ],
      ])
      ->execute();

    // Retrieve all to get IDs
    $all = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->execute();
    $this->assertCount(2, $all);

    $aliceRecord = $all[0]['Individual1.0.first_name'] === 'Alice' ? $all[0] : $all[1];
    $bobRecord = $all[0]['Individual1.0.first_name'] === 'Bob' ? $all[0] : $all[1];

    $aliceSubmissionId = $aliceRecord['id'];

    // 1. Stage 1 filtering: filter on base AfformSubmission field (id)
    $results = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addWhere('id', '=', $aliceSubmissionId)
      ->execute();
    $this->assertCount(1, $results);
    $this->assertSame('Alice', $results[0]['Individual1.0.first_name']);

    // 2. Stage 2 filtering: filter on dynamic form field (first_name)
    $results = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addWhere('Individual1.0.first_name', '=', 'Bob')
      ->execute();
    $this->assertCount(1, $results);
    $this->assertSame('Bob', $results[0]['Individual1.0.first_name']);

    // 3. Combined filtering (both stages)
    $results = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addWhere('id', '=', $aliceSubmissionId)
      ->addWhere('Individual1.0.first_name', '=', 'Alice')
      ->execute();
    $this->assertCount(1, $results);
    $this->assertSame('Alice', $results[0]['Individual1.0.first_name']);

    // Combined filtering that should return empty
    $results = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addWhere('id', '=', $aliceSubmissionId)
      ->addWhere('Individual1.0.first_name', '=', 'Bob')
      ->execute();
    $this->assertCount(0, $results);
  }

  public function testCustomFields(): void {
    $this->createFormWithCustomFields();
    $this->createTestRecord('AfformSubmission', [
      'afform_name' => $this->formName,
      'data' => [
        'Individual1' => [
          [
            'fields' => [
              'SubmissionPerson.nickname' => 'Bobby',
              'SubmissionPerson.colors' => ['r', 'b'],
            ],
            'joins' => [
              'Address' => [
                ['SubmissionAddress.landmark' => 'Clock tower'],
              ],
            ],
          ],
        ],
      ],
    ]);

    $record = AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addSelect('*', 'Individual1.0.SubmissionPerson.colors:label')
      ->execute()
      ->single();

    $this->assertSame('Bobby', $record['Individual1.0.SubmissionPerson.nickname']);
    $this->assertSame(['r', 'b'], $record['Individual1.0.SubmissionPerson.colors']);
    $this->assertSame(['Red', 'Blue'], $record['Individual1.0.SubmissionPerson.colors:label']);
    $this->assertSame('Clock tower', $record['Individual1.0.Address.0.SubmissionAddress.landmark']);
  }

  public function testSortByMultiValueFields(): void {
    $this->createFormWithCustomFields();
    $submissions = [
      'Red and Blue' => ['SubmissionPerson.colors' => ['r', 'b'], 'preferred_communication_method' => ['2']],
      'Green' => ['SubmissionPerson.colors' => ['g'], 'preferred_communication_method' => ['1', '2']],
      'None' => [],
      'Blue' => ['SubmissionPerson.colors' => ['b'], 'preferred_communication_method' => ['1']],
    ];
    foreach ($submissions as $firstName => $fields) {
      $this->createTestRecord('AfformSubmission', [
        'afform_name' => $this->formName,
        'data' => ['Individual1' => [['fields' => ['first_name' => $firstName] + $fields]]],
      ]);
    }

    $this->assertSame(['None', 'Blue', 'Green', 'Red and Blue'], $this->getSortedFirstNames('Individual1.0.SubmissionPerson.colors:label', 'ASC'));
    $this->assertSame(['Red and Blue', 'Green', 'Blue', 'None'], $this->getSortedFirstNames('Individual1.0.SubmissionPerson.colors:label', 'DESC'));
    $this->assertSame(['None', 'Blue', 'Green', 'Red and Blue'], $this->getSortedFirstNames('Individual1.0.preferred_communication_method', 'ASC'));
  }

  private function getSortedFirstNames(string $sortField, string $direction): array {
    return AfformSubmissionData::get(FALSE)
      ->setAfformName($this->formName)
      ->addSelect('Individual1.0.first_name', $sortField)
      ->addOrderBy($sortField, $direction)
      ->execute()
      ->column('Individual1.0.first_name');
  }

  private function createFormWithCustomFields(): void {
    $this->createTestRecord('CustomGroup', [
      'name' => 'SubmissionPerson',
      'title' => 'Submission Person',
      'extends' => 'Individual',
    ]);
    $this->createTestRecord('CustomGroup', [
      'name' => 'SubmissionAddress',
      'title' => 'Submission Address',
      'extends' => 'Address',
    ]);
    $this->saveTestRecords('CustomField', [
      'records' => [
        [
          'custom_group_id.name' => 'SubmissionPerson',
          'name' => 'nickname',
          'label' => 'Nickname',
          'html_type' => 'Text',
          'data_type' => 'String',
        ],
        [
          'custom_group_id.name' => 'SubmissionPerson',
          'name' => 'colors',
          'label' => 'Colors',
          'html_type' => 'CheckBox',
          'data_type' => 'String',
          'serialize' => \CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
          'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
        ],
        [
          'custom_group_id.name' => 'SubmissionAddress',
          'name' => 'landmark',
          'label' => 'Landmark',
          'html_type' => 'Text',
          'data_type' => 'String',
        ],
      ],
    ]);

    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="preferred_communication_method" />
    <af-field name="SubmissionPerson.nickname" />
    <af-field name="SubmissionPerson.colors" />
    <div af-join="Address">
      <af-field name="SubmissionAddress.landmark" />
    </div>
  </fieldset>
</af-form>
EOHTML;

    Afform::create(FALSE)
      ->setLayoutFormat('html')
      ->setValues([
        'title' => 'Test Custom Field Form',
        'name' => $this->formName,
        'layout' => $layout,
        'create_submission' => TRUE,
      ])
      ->execute();
  }

  /**
   * A user who manages only their own forms reads only the submissions of those forms
   */
  public function testManageOwnAfformReadsOnlyOwnFormSubmissions(): void {
    $ownerId = $this->createTestRecord('Individual', ['first_name' => 'Form', 'last_name' => 'Owner'])['id'];
    \CRM_Core_Session::singleton()->set('userID', $ownerId);
    $this->createTestForm();
    $this->createLoggedInUser();
    Afform::create(FALSE)
      ->setValues(['name' => $this->formName . '_own', 'title' => 'Own form', 'layout' => '<af-form ctrl="afform"></af-form>'])
      ->execute();
    $foreignSubmissionId = $this->createTestRecord('AfformSubmission', [
      'afform_name' => $this->formName,
      'data' => ['Individual1' => [['fields' => ['first_name' => 'Foreign']]]],
    ])['id'];
    $ownSubmissionId = $this->createTestRecord('AfformSubmission', [
      'afform_name' => $this->formName . '_own',
      'data' => [],
    ])['id'];
    \CRM_Core_Config::singleton()->userPermissionTemp = new \CRM_Core_Permission_Temp();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'manage own afform'];

    // Control: the ownership model applies to this user, who cannot edit the other user's form
    try {
      Afform::update()->addWhere('name', '=', $this->formName)->addValue('title', 'Changed')->execute();
      $this->fail('Expected the update of a foreign form to be refused');
    }
    catch (UnauthorizedException $e) {
      $this->assertNotEmpty($e->getMessage());
    }
    $this->assertEquals([$ownSubmissionId], AfformSubmission::get()->addWhere('afform_name', '=', $this->formName . '_own')->execute()->column('id'));

    $foreign = AfformSubmission::get()->addWhere('id', '=', $foreignSubmissionId)->execute();
    $this->assertCount(0, $foreign, 'AfformSubmission.get returned a submission of a form owned by another user');
    $foreignData = AfformSubmissionData::get()->setAfformName($this->formName)->execute();
    $this->assertCount(0, $foreignData, 'AfformSubmissionData.get returned a submission of a form owned by another user');
  }

}
