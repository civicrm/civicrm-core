<?php
namespace Civi\ext\search_kit\tests\phpunit\api\v4\SearchDisplay;

// Not sure why this is needed but without it Jenkins crashed
require_once __DIR__ . '/../../../../../../../tests/phpunit/api/v4/Api4TestBase.php';

use api\v4\Api4TestBase;
use Civi\Api4\Activity;
use Civi\Api4\Address;
use Civi\Api4\Email;
use Civi\Api4\SearchDisplay;
use Civi\Test\CiviEnvBuilder;

/**
 * @group headless
 */
class EditableSearchTest extends Api4TestBase {
  use \Civi\Test\ACLPermissionTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    // See: https://docs.civicrm.org/dev/en/latest/testing/phpunit/#civitest
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  /**
   * @var callable|null
   */
  private $authorizeListener;

  public function tearDown(): void {
    if ($this->authorizeListener) {
      \Civi::dispatcher()->removeListener('civi.api4.authorizeRecord::Email', $this->authorizeListener);
      $this->authorizeListener = NULL;
    }
    \CRM_Core_DAO::reenableFullGroupByMode();
    parent::tearDown();
  }

  /**
   * Test in-place editable for update and create.
   */
  public function testInPlaceEditAndCreate() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName],
      ['last_name' => $lastName, 'gender_id' => 1],
    ];
    $cids = $this->saveTestRecords('Contact', [
      'records' => $sampleData,
    ])->column('id');
    $emailId = $this->createTestRecord('Email', [
      'contact_id' => $cids[0],
      'email' => 'testmail@unit.test',
    ])['id'];
    $phoneId = $this->createTestRecord('Phone', [
      'contact_id' => $cids[1],
      'phone' => '123456',
    ])['id'];
    $this->createTestRecord('Address', [
      'contact_id' => $cids[0],
      'street_address' => 'My Street',
    ])['id'];

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'seed' => 123,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'Contact_Email_contact_id_01.email', 'Contact_Phone_contact_id_01.phone'],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            [
              "Email AS Contact_Email_contact_id_01",
              "LEFT",
              ["id", "=", "Contact_Email_contact_id_01.contact_id"],
              ["Contact_Email_contact_id_01.is_primary", "=", TRUE],
            ],
            [
              "Phone AS Contact_Phone_contact_id_01",
              "LEFT",
              ["id", "=", "Contact_Phone_contact_id_01.contact_id"],
            ],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => FALSE,
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'Name',
              'type' => 'field',
              'editable' => TRUE,
              'icons' => [['field' => 'activity_type_id:icon', 'side' => 'left']],
            ],
            [
              'key' => 'Contact_Email_contact_id_01.email',
              'label' => 'Email',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'Contact_Phone_contact_id_01.phone',
              'label' => 'Phone',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'gender_id:label',
              'label' => 'Gender',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'address_primary.street_address',
              'label' => 'Street',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'address_primary.city',
              'label' => 'City',
              'type' => 'field',
              'editable' => TRUE,
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
          'editableRow' => [
            'create' => TRUE,
            'full' => TRUE,
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);

    $this->assertEquals($cids[0], $result[0]['key']);

    $this->assertEquals($cids[0], $result[0]['key']);
    // Contact 1 first name can be updated
    $this->assertSame('One', $result[0]['columns'][0]['val']);
    $this->assertTrue($result[0]['columns'][0]['edit']);
    // Contact 1 email can be updated
    $this->assertSame('testmail@unit.test', $result[0]['columns'][1]['val']);
    $this->assertTrue($result[0]['columns'][1]['edit']);
    // Contact 1 - new phone can be created
    $this->assertSame('', $result[0]['columns'][2]['val']);
    $this->assertTrue($result[0]['columns'][2]['edit']);
    // Contact 1 address can be updated
    $this->assertSame('My Street', $result[0]['columns'][4]['val']);
    $this->assertSame('', $result[0]['columns'][5]['val']);
    $this->assertTrue($result[0]['columns'][4]['edit']);

    $this->assertEquals($cids[1], $result[1]['key']);
    // Contact 2 first name can be added
    $this->assertSame('', $result[1]['columns'][0]['val']);
    $this->assertTrue($result[1]['columns'][0]['edit']);
    // Contact 2 - new email can be created
    $this->assertSame('', $result[1]['columns'][1]['val']);
    $this->assertTrue($result[1]['columns'][1]['edit']);
    // Contact 2 phone can be updated
    $this->assertSame('123456', $result[1]['columns'][2]['val']);
    $this->assertTrue($result[1]['columns'][2]['edit']);
    // Contact 2 address can be created
    $this->assertSame('', $result[1]['columns'][4]['val']);
    $this->assertSame('', $result[1]['columns'][5]['val']);
    $this->assertTrue($result[1]['columns'][4]['edit']);

    $this->assertNotEmpty($result->editable['gender_id:label']['options']);
    $this->assertSame('Select', $result->editable['gender_id:label']['input_type']);

    // Try doing some inline-edits
    $params['rowKey'] = $cids[0];
    $params['values'] = ['first_name' => 'One Up', 'gender_id:label' => 2];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($cids[0], $result[0]['key']);
    $this->assertSame('One Up', $result[0]['columns'][0]['val']);
    $this->assertSame('Male', $result[0]['columns'][3]['val']);

    $params['rowKey'] = $cids[0];
    $params['values'] = ['Contact_Email_contact_id_01.email' => 'testmail@unit.tested'];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($cids[0], $result[0]['key']);
    $this->assertSame('testmail@unit.tested', $result[0]['columns'][1]['val']);
    // Email should have been updated not created
    $this->assertSame('testmail@unit.tested', Email::get(FALSE)->addWhere('id', '=', $emailId)->execute()->single()['email']);

    // Update contact 1 street_address & city
    $params['rowKey'] = $cids[0];
    $params['values'] = ['address_primary.street_address' => 'New Street', 'address_primary.city' => 'New City'];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($cids[0], $result[0]['key']);
    $this->assertSame('New Street', $result[0]['columns'][4]['val']);
    $this->assertSame('New City', $result[0]['columns'][5]['val']);
    // Address should have been updated not created
    $this->assertSame('New Street', Address::get(FALSE)->addWhere('contact_id', '=', $cids[0])->execute()->single()['street_address']);

    // Create new phone for contact 0
    $params['rowKey'] = $cids[0];
    $params['values'] = ['Contact_Phone_contact_id_01.phone' => '654321'];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($cids[0], $result[0]['key']);
    $this->assertSame('654321', $result[0]['columns'][2]['val']);

    // Create new email for contact 1
    $params['rowKey'] = $cids[1];
    $params['values'] = [
      'Contact_Email_contact_id_01.email' => 'testmail2@unit.tested',
      'first_name' => 'Hello Hi',
    ];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($cids[1], $result[0]['key']);
    $this->assertSame('testmail2@unit.tested', $result[0]['columns'][1]['val']);
    $this->assertSame('Hello Hi', $result[0]['columns'][0]['val']);

    // Create a whole new row
    $params['rowKey'] = NULL;
    $params['values'] = [
      'first_name' => 'Newbie',
      'gender_id:label' => 2,
      'Contact_Email_contact_id_01.email' => 'newbie@unit.tested',
      'Contact_Phone_contact_id_01.phone' => '555-1234',
    ];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertSame('Newbie', $result[0]['columns'][0]['val']);
    $this->assertSame('newbie@unit.tested', $result[0]['columns'][1]['val']);
    $this->assertSame('555-1234', $result[0]['columns'][2]['val']);
    $this->assertSame('Male', $result[0]['columns'][3]['val']);
  }

  public function testEditableContactFields() {
    $source = uniqid(__FUNCTION__);
    $sampleData = [
      ['contact_type' => 'Individual', 'first_name' => 'One'],
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Organization'],
      ['contact_type' => 'Household'],
    ];
    $contact = $this->saveTestRecords('Contact', [
      'defaults' => ['source' => $source],
      'records' => $sampleData,
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'organization_name', 'household_name'],
          'where' => [['source', '=', $source]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'organization_name',
              'label' => 'First',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'household_name',
              'label' => 'First',
              'type' => 'field',
              'editable' => TRUE,
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);

    // Ensure first_name is editable but not organization_name or household_name
    $this->assertTrue($result[0]['columns'][0]['edit']);
    $this->assertTrue(!isset($result[0]['columns'][1]['edit']));
    $this->assertTrue(!isset($result[0]['columns'][2]['edit']));

    // Second Individual
    $this->assertEquals($contact[1]['id'], $result[1]['key']);
    $this->assertTrue($result[1]['columns'][0]['edit']);
    $this->assertTrue(!isset($result[1]['columns'][1]['edit']));
    $this->assertTrue(!isset($result[1]['columns'][2]['edit']));

    // Third contact: Organization
    $this->assertTrue(!isset($result[2]['columns'][0]['edit']));
    $this->assertTrue($result[2]['columns'][1]['edit']);
    $this->assertTrue(!isset($result[2]['columns'][2]['edit']));

    // Third contact: Household
    $this->assertTrue(!isset($result[3]['columns'][0]['edit']));
    $this->assertTrue(!isset($result[3]['columns'][1]['edit']));
    $this->assertTrue($result[3]['columns'][2]['edit']);
  }

  public function testEditableCustomFields() {
    $subject = uniqid(__FUNCTION__);

    $contact = $this->createTestRecord('Contact');

    // CustomGroup based on Activity Type
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Activity',
      'extends_entity_column_value:name' => ['Meeting', 'Phone Call'],
      'title' => 'meeting_phone',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'meeting_phone',
      'label' => 'sub_field',
      'html_type' => 'Text',
    ]);

    $sampleData = [
      ['activity_type_id:name' => 'Meeting', 'meeting_phone.sub_field' => 'Abc'],
      ['activity_type_id:name' => 'Phone Call'],
      ['activity_type_id:name' => 'Email'],
    ];
    $aid = $this->saveTestRecords('Activity', [
      'defaults' => ['subject' => $subject, 'source_contact_id' => $contact['id']],
      'records' => $sampleData,
    ])->column('id');

    $activityTypes = array_column(
      Activity::getFields(FALSE)->setLoadOptions(['id', 'name'])->addWhere('name', '=', 'activity_type_id')->execute()->single()['options'],
      'id',
      'name'
    );

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Activity',
        'api_params' => [
          'version' => 4,
          'select' => ['subject', 'meeting_phone.sub_field'],
          'where' => [['subject', '=', $subject]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => '',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'subject',
              'label' => 'First',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'meeting_phone.sub_field',
              'label' => 'First',
              'type' => 'field',
              'editable' => TRUE,
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);

    // First Activity
    $this->assertTrue($result[0]['columns'][0]['edit']);
    $this->assertTrue($result[0]['columns'][1]['edit']);
    $this->assertEquals($activityTypes['Meeting'], $result[0]['data']['activity_type_id']);

    // Second Activity
    $this->assertTrue($result[1]['columns'][0]['edit']);
    $this->assertTrue($result[1]['columns'][1]['edit']);
    $this->assertEquals($activityTypes['Phone Call'], $result[1]['data']['activity_type_id']);

    // Third Activity
    $this->assertTrue($result[2]['columns'][0]['edit']);
    $this->assertTrue(!isset($result[2]['columns'][1]['edit']));
    $this->assertEquals($activityTypes['Email'], $result[2]['data']['activity_type_id']);

    // Edit custom data for second activity
    $params['rowKey'] = $aid[1];
    $params['values'] = ['meeting_phone.sub_field' => 'tested!'];
    $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($aid[1], $result[0]['key']);
    $this->assertSame('tested!', $result[0]['columns'][1]['val']);

    // Edit custom data for second activity
    $params['rowKey'] = $aid[2];
    $params['values'] = ['meeting_phone.sub_field' => 'blocked!'];
    try {
      $result = civicrm_api4('SearchDisplay', 'inlineEdit', $params);
      $this->fail();
    }
    catch (\CRM_Core_Exception $e) {
    }
    $this->assertStringContainsString('Inline edit failed', $e->getMessage());
  }

  public function testEditableRelationshipCustomFields() {
    $this->createTestRecord('CustomGroup', [
      'title' => 'TestChildFields',
      'extends' => 'Relationship',
      'extends_entity_column_value:name' => ['Child of'],
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id:name' => 'TestChildFields',
      'label' => 'Child',
      'html_type' => 'Text',
    ]);

    $this->createTestRecord('CustomGroup', [
      'title' => 'TestSpouseFields',
      'extends' => 'Relationship',
      'extends_entity_column_value:name' => ['Spouse of'],
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id:name' => 'TestSpouseFields',
      'label' => 'Spouse',
      'html_type' => 'Text',
    ]);

    $contacts = $this->saveTestRecords('Contact', [
      'records' => array_fill(0, 3, []),
    ]);
    // Reverse the contacts array so we don't get an accidental match of
    // sequential contact ids and relationship ids. This test needs to ensure
    // that the correct id is always being used.
    $contacts = array_column(array_reverse((array) $contacts), 'id');

    $spouse = $this->createTestRecord('Contact', ['first_name' => 's'])['id'];
    $child = $this->createTestRecord('Contact', ['first_name' => 'c'])['id'];

    $childRel = $this->createTestRecord('Relationship', [
      'contact_id_b' => $contacts[0],
      'contact_id_a' => $child,
      'relationship_type_id:name' => 'Child of',
      'TestChildFields.Child' => 'abc',
    ])['id'];
    $spouseRel = $this->createTestRecord('Relationship', [
      'contact_id_a' => $contacts[1],
      'contact_id_b' => $spouse,
      'relationship_type_id:name' => 'Spouse of',
      'description' => 'Married',
    ])['id'];

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'first_name',
            'Relative.first_name',
            'Relative.description',
            'Relative.TestChildFields.Child',
            'Relative.TestSpouseFields.Spouse',
          ],
          'where' => [['id', 'IN', $contacts]],
          'join' => [
            [
              'Contact AS Relative',
              'LEFT',
              'RelationshipCache',
              ['id', '=', 'Relative.far_contact_id'],
            ],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => '',
        'settings' => [
          'limit' => 20,
          'pager' => FALSE,
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'Name',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'Relative.first_name',
              'label' => 'Child Name',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'Relative.description',
              'label' => 'Relationship Description',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'Relative.TestChildFields.Child',
              'label' => 'Child Custom',
              'type' => 'field',
              'editable' => TRUE,
            ],
            [
              'key' => 'Relative.TestSpouseFields.Spouse',
              'label' => 'Spouse Custom',
              'type' => 'field',
              'editable' => TRUE,
            ],
          ],
          'sort' => [
            // To match the reversed array of contacts
            ['id', 'DESC'],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);
    // Editing first name - edit id should always match primary contact id
    $this->assertEquals($contacts[0], $result[0]['key']);
    $this->assertEquals($contacts[1], $result[1]['key']);
    $this->assertEquals($contacts[2], $result[2]['key']);

    // First contact has a child relation but not a spouse
    $this->assertSame('c', $result[0]['columns'][1]['val']);
    $this->assertTrue($result[0]['columns'][1]['edit']);
    $this->assertSame('', $result[0]['columns'][2]['val']);
    $this->assertTrue($result[0]['columns'][2]['edit']);
    $this->assertSame('abc', $result[0]['columns'][3]['val']);
    $this->assertTrue($result[0]['columns'][3]['edit']);
    $this->assertSame('', $result[0]['columns'][4]['val']);
    $this->assertArrayNotHasKey('edit', $result[0]['columns'][4]);

    // Second contact has a spouse relation but not a child
    $this->assertSame('s', $result[1]['columns'][1]['val']);
    $this->assertTrue($result[1]['columns'][1]['edit']);
    $this->assertSame('Married', $result[1]['columns'][2]['val']);
    $this->assertTrue($result[1]['columns'][2]['edit']);
    $this->assertSame('', $result[1]['columns'][3]['val']);
    $this->assertArrayNotHasKey('edit', $result[1]['columns'][3]);
    $this->assertSame('', $result[1]['columns'][4]['val']);
    $this->assertTrue($result[1]['columns'][4]['edit']);

    // Third contact is all alone in this world...
    $this->assertSame('', $result[2]['columns'][1]['val']);
    $this->assertArrayNotHasKey('edit', $result[2]['columns'][1]);
    $this->assertSame('', $result[2]['columns'][2]['val']);
    $this->assertArrayNotHasKey('edit', $result[2]['columns'][2]);
    $this->assertSame('', $result[2]['columns'][3]['val']);
    $this->assertArrayNotHasKey('edit', $result[2]['columns'][3]);
    $this->assertSame('', $result[2]['columns'][4]['val']);
    $this->assertArrayNotHasKey('edit', $result[2]['columns'][4]);
  }

  public function testDraggableSearchDisplay() {
    $name = __FUNCTION__;
    $this->createTestRecord('OptionGroup', [
      'title' => $name,
    ]);
    $optionIds = $this->saveTestRecords('OptionValue', [
      'defaults' => ['option_group_id.name' => $name],
      'records' => [
        ['value' => 'A'],
        ['value' => 'B'],
        ['value' => 'C'],
        ['value' => 'D'],
        ['value' => 'E'],
      ],
    ])->column('id');
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'OptionValue',
        'api_params' => [
          'version' => 4,
          'select' => ['value', 'weight'],
          'where' => [['option_group_id.name', '=', $name]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'draggable' => 'weight',
          'columns' => [
            [
              'key' => 'value',
              'label' => 'Value',
              'type' => 'field',
            ],
            [
              'key' => 'weight',
              'label' => 'Weight',
              'type' => 'field',
            ],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame($optionIds, $result->column('key'));
    $weights = array_column($result->column('data'), 'weight');
    $this->assertSame([1, 2, 3, 4, 5], $weights);

    // Put the last item first
    $editResult = SearchDisplay::inlineEdit()
      ->setSavedSearch($params['savedSearch'])
      ->setDisplay($params['display'])
      ->setReturn('draggableWeight')
      ->setRowKey($optionIds[4])
      ->setValues(['weight' => 1])
      ->execute();
    // Updated weights should be returned
    $this->assertEquals([$optionIds[4] => 1, $optionIds[0] => 2, $optionIds[1] => 3, $optionIds[2] => 4, $optionIds[3] => 5], (array) $editResult);

    // Run the search again - weights will have been updated
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    // Last id will be first
    $lastId = array_pop($optionIds);
    array_unshift($optionIds, $lastId);
    $this->assertSame($optionIds, $result->column('key'));
    $values = array_column($result->column('data'), 'value');
    $this->assertSame(['E', 'A', 'B', 'C', 'D'], $values);
    $weights = array_column($result->column('data'), 'weight');
    $this->assertSame([1, 2, 3, 4, 5], $weights);
  }

  /**
   * Drag-sorting a non-SortableEntity must fail loudly, not silently tie weights.
   */
  public function testDraggableSearchDisplayRequiresSortableEntity(): void {
    $product = $this->createTestRecord('PremiumsProduct', ['weight' => 1]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'PremiumsProduct',
        'api_params' => [
          'version' => 4,
          'select' => ['weight'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'draggable' => 'weight',
          'columns' => [
            [
              'key' => 'weight',
              'label' => 'Weight',
              'type' => 'field',
            ],
          ],
        ],
      ],
    ];

    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('PremiumsProduct');
    SearchDisplay::inlineEdit()
      ->setSavedSearch($params['savedSearch'])
      ->setDisplay($params['display'])
      ->setReturn('draggableWeight')
      ->setRowKey($product['id'])
      ->setValues(['weight' => 1])
      ->execute();
  }

  /**
   * Dragging among tied (including below-1) weights must break the tie, hold up over
   * repeated drags, and survive a reload.
   */
  public function testDraggableSearchDisplayResolvesTiedWeights(): void {
    $name = __FUNCTION__;
    $this->createTestRecord('OptionGroup', [
      'title' => $name,
    ]);
    $optionIds = $this->saveTestRecords('OptionValue', [
      'defaults' => ['option_group_id.name' => $name],
      'records' => [
        ['value' => 'A'],
        ['value' => 'B'],
        ['value' => 'C'],
        ['value' => 'D'],
      ],
    ])->column('id');
    // Force a tie at 0, bypassing the API (as a retrofitted weight column default would).
    \CRM_Core_DAO::executeQuery('UPDATE civicrm_option_value SET weight = 0 WHERE id IN (' . implode(',', $optionIds) . ')');
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'OptionValue',
        'api_params' => [
          'version' => 4,
          'select' => ['value', 'weight'],
          'where' => [['option_group_id.name', '=', $name]],
          'orderBy' => ['weight' => 'ASC', 'id' => 'ASC'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'draggable' => 'weight',
          'columns' => [
            [
              'key' => 'value',
              'label' => 'Value',
              'type' => 'field',
            ],
            [
              'key' => 'weight',
              'label' => 'Weight',
              'type' => 'field',
            ],
          ],
        ],
      ],
    ];

    // All 4 rows start tied on the same weight (0)
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $weights = array_column($result->column('data'), 'weight');
    $this->assertSame([0, 0, 0, 0], $weights);

    // Drag D (last) onto A (first) - client sends the displaced row's tied weight, 0.
    SearchDisplay::inlineEdit()
      ->setSavedSearch($params['savedSearch'])
      ->setDisplay($params['display'])
      ->setReturn('draggableWeight')
      ->setRowKey($optionIds[3])
      ->setValues(['weight' => 0])
      ->execute();

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $weights = array_column($result->column('data'), 'weight');
    $this->assertSame([0, 1, 1, 1], $weights);
    $this->assertSame([$optionIds[3], $optionIds[0], $optionIds[1], $optionIds[2]], $result->column('key'));

    // Drag C to second position - must not recreate a tie.
    $secondWeight = $result->column('data')[1]['weight'];
    SearchDisplay::inlineEdit()
      ->setSavedSearch($params['savedSearch'])
      ->setDisplay($params['display'])
      ->setReturn('draggableWeight')
      ->setRowKey($optionIds[2])
      ->setValues(['weight' => $secondWeight])
      ->execute();

    // Fresh query, not the inlineEdit return value, to confirm it persisted.
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $weights = array_column($result->column('data'), 'weight');
    $this->assertSame([0, 1, 2, 2], $weights);
    $this->assertSame([$optionIds[3], $optionIds[2], $optionIds[0], $optionIds[1]], $result->column('key'));
  }

  public function testEditWithGroupBy(): void {
    $lastName = uniqid();
    $cid = $this->saveTestRecords('Contact', [
      'records' => 5,
      'defaults' => ['last_name' => $lastName],
    ])->column('id');

    $acts = $this->saveTestRecords('Activity', [
      'records' => [
        ['target_contact_id' => [$cid[0], $cid[1]]],
        ['target_contact_id' => [$cid[1], $cid[2]]],
        ['target_contact_id' => [$cid[3]]],
      ],
      'defaults' => ['subject' => 'Original Subject', 'status_id' => 1],
    ])->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'COUNT(id) AS COUNT_id',
            'GROUP_CONCAT(DISTINCT sort_name) AS GROUP_CONCAT_sort_name',
            'Contact_ActivityContact_Activity_01.subject',
            'Contact_ActivityContact_Activity_01.status_id:label',
          ],
          'orderBy' => [],
          'where' => [
            ['Contact_ActivityContact_Activity_01.id', 'IN', $acts],
          ],
          'groupBy' => [
            'Contact_ActivityContact_Activity_01.id',
          ],
          'join' => [
            [
              'Activity AS Contact_ActivityContact_Activity_01',
              'INNER',
              'ActivityContact',
              [
                'id',
                '=',
                'Contact_ActivityContact_Activity_01.contact_id',
              ],
              [
                'Contact_ActivityContact_Activity_01.record_type_id:name',
                '=',
                '"Activity Targets"',
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'sort' => [
            [
              'id',
              'ASC',
            ],
          ],
          'limit' => 50,
          'pager' => [],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'COUNT_id',
              'label' => '(Count) Contact ID',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'GROUP_CONCAT_sort_name',
              'label' => '(List) Sort Name',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'Contact_ActivityContact_Activity_01.subject',
              'label' => 'Contact Activities: Subject',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'Contact_ActivityContact_Activity_01.status_id:label',
              'label' => 'Contact Activities: Activity Status',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
          ],
          'actions' => TRUE,
          'classes' => [
            'table',
            'table-striped',
          ],
          'actions_display_mode' => 'menu',
        ],
        'acl_bypass' => FALSE,
      ],
    ];

    $edit = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => $acts[0],
      'values' => ['Contact_ActivityContact_Activity_01.subject' => 'Edited Subject 1'],
    ]);
    $edit = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => $acts[1],
      'values' => ['Contact_ActivityContact_Activity_01.subject' => 'Edited Subject 2', 'Contact_ActivityContact_Activity_01.status_id:label' => 2],
    ]);

    $result = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1']);
    $this->assertCount(3, $result);
    $this->assertSame($acts, $result->column('key'));
    $this->assertSame('Edited Subject 1', $result[0]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame('Edited Subject 2', $result[1]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame('Original Subject', $result[2]['data']['Contact_ActivityContact_Activity_01.subject']);
    $this->assertSame(1, $result[0]['data']['Contact_ActivityContact_Activity_01.status_id']);
    $this->assertSame(2, $result[1]['data']['Contact_ActivityContact_Activity_01.status_id']);
    $this->assertSame(1, $result[2]['data']['Contact_ActivityContact_Activity_01.status_id']);

  }

  public function testInlineEditOneToManyJoin(): void {
    $lastName = uniqid(__FUNCTION__);
    $cids = $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'One'],
        ['first_name' => 'Two'],
      ],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');
    $emailIds = $this->saveTestRecords('Email', [
      'records' => [
        ['contact_id' => $cids[0], 'email' => 'first@example.com'],
        ['contact_id' => $cids[0], 'email' => 'second@example.com'],
      ],
    ])->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'Contact_Email_contact_id_01.email'],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            ['Email AS Contact_Email_contact_id_01', 'LEFT', ['id', '=', 'Contact_Email_contact_id_01.contact_id']],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'actions_entities' => ['', 'Contact_Email_contact_id_01'],
          'pager' => FALSE,
          'columns' => [
            ['key' => 'first_name', 'label' => 'Name', 'type' => 'field', 'editable' => TRUE],
            ['key' => 'Contact_Email_contact_id_01.email', 'label' => 'Email', 'type' => 'field', 'editable' => TRUE],
          ],
          'sort' => [['id', 'ASC'], ['Contact_Email_contact_id_01.id', 'ASC']],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1']);
    $this->assertSame([
      "{$cids[0]},{$emailIds[0]}",
      "{$cids[0]},{$emailIds[1]}",
      "{$cids[1]},",
    ], $result->column('key'));

    // Edit the second email of contact 0 using its composite rowKey
    $edited = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => "{$cids[0]},{$emailIds[1]}",
      'values' => ['Contact_Email_contact_id_01.email' => 'updated-second@example.com'],
    ]);
    $this->assertCount(1, $edited);
    $this->assertSame("{$cids[0]},{$emailIds[1]}", $edited[0]['key']);
    $this->assertSame('updated-second@example.com', $edited[0]['columns'][1]['val']);
    $this->assertSame('first@example.com', Email::get(FALSE)->addWhere('id', '=', $emailIds[0])->execute()->single()['email']);

    // Create an email for contact 1 whose joined email key part is empty
    $created = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => "{$cids[1]},",
      'values' => ['Contact_Email_contact_id_01.email' => 'created@example.com'],
    ]);
    $this->assertCount(1, $created);
    $this->assertSame('created@example.com', $created[0]['columns'][1]['val']);
    $newEmailId = $created[0]['data']['Contact_Email_contact_id_01.id'];
    $this->assertSame("{$cids[1]},{$newEmailId}", $created[0]['key']);
  }

  /**
   * The row returned by an inline edit reflects edit access as it stands after the save.
   *
   * Here, editing the contact locks their email, whose own values are unchanged.
   */
  public function testInlineEditRefreshesEditAccess(): void {
    $cid = $this->createTestRecord('Contact', ['first_name' => 'Unlocked', 'last_name' => uniqid(__FUNCTION__)])['id'];
    $emailId = $this->createTestRecord('Email', ['contact_id' => $cid, 'email' => 'locked-with-contact@example.com'])['id'];

    $this->authorizeListener = function ($event) use ($cid) {
      if ($event->getActionName() === 'update') {
        $firstName = \Civi\Api4\Contact::get(FALSE)->addSelect('first_name')->addWhere('id', '=', $cid)->execute()->single()['first_name'];
        $event->setAuthorized($firstName === 'Unlocked');
      }
    };
    \Civi::dispatcher()->addListener('civi.api4.authorizeRecord::Email', $this->authorizeListener, -100);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'Contact_Email_contact_id_01.email'],
          'where' => [['id', '=', $cid]],
          'join' => [
            ['Email AS Contact_Email_contact_id_01', 'LEFT', ['id', '=', 'Contact_Email_contact_id_01.contact_id']],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'actions_entities' => ['', 'Contact_Email_contact_id_01'],
          'pager' => FALSE,
          'columns' => [
            ['key' => 'first_name', 'label' => 'Name', 'type' => 'field', 'editable' => TRUE],
            ['key' => 'Contact_Email_contact_id_01.email', 'label' => 'Email', 'type' => 'field', 'editable' => TRUE],
          ],
        ],
      ],
    ];

    $before = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1'])->single();
    $this->assertNotEmpty($before['columns'][1]['edit']);

    $after = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => "$cid,$emailId",
      'values' => ['first_name' => 'Locked'],
    ])->single();
    $this->assertSame('Locked', $after['columns'][0]['val']);
    $this->assertArrayNotHasKey('edit', $after['columns'][1]);
  }

  /**
   * Inline edit changes the record of the edited row when several rows share the row key.
   *
   * A contact with two addresses and two emails has four rows, all keyed by the contact ID.
   */
  public function testInlineEditJoinedRowsSharingRowKey(): void {
    $lastName = uniqid(__FUNCTION__);
    $this->createTestRecord('CustomGroup', ['extends' => 'Address', 'title' => 'address_extra']);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'address_extra',
      'label' => 'floor',
      'html_type' => 'Text',
    ]);
    $cids = $this->saveTestRecords('Contact', [
      'records' => [['first_name' => 'One'], ['first_name' => 'Two']],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');
    $addressIds = $this->saveTestRecords('Address', [
      'records' => [
        ['street_address' => 'First Street', 'address_extra.floor' => '1', 'location_type_id:name' => 'Home'],
        ['street_address' => 'Second Street', 'address_extra.floor' => '2', 'location_type_id:name' => 'Work'],
      ],
      'defaults' => ['contact_id' => $cids[0]],
    ])->column('id');
    $emailIds = $this->saveTestRecords('Email', [
      'records' => [['email' => 'one@example.org'], ['email' => 'two@example.org']],
      'defaults' => ['contact_id' => $cids[0]],
    ])->column('id');

    $address = 'Contact_Address_contact_id_01';
    $email = 'Contact_Email_contact_id_01';
    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', "$address.street_address", "$address.address_extra.floor", "$email.email"],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            ["Address AS $address", 'LEFT', ['id', '=', "$address.contact_id"]],
            ["Email AS $email", 'LEFT', ['id', '=', "$email.contact_id"]],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'pager' => FALSE,
          'columns' => [
            ['key' => 'first_name', 'label' => 'Name', 'type' => 'field', 'editable' => TRUE],
            ['key' => "$address.street_address", 'label' => 'Street', 'type' => 'field', 'editable' => TRUE],
            ['key' => "$address.address_extra.floor", 'label' => 'Floor', 'type' => 'field', 'editable' => TRUE],
            ['key' => "$email.email", 'label' => 'Email', 'type' => 'field', 'editable' => TRUE],
          ],
          'sort' => [['id', 'ASC'], ["$address.id", 'ASC'], ["$email.id", 'ASC']],
        ],
      ],
    ];

    $rows = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1']);
    // The row key, which actions use, is still the contact ID.
    $this->assertSame([$cids[0], $cids[0], $cids[0], $cids[0], $cids[1]], $rows->column('key'));
    $this->assertSame(["$address.id" => $addressIds[1], "$email.id" => $emailIds[1]], $rows[3]['editIds']);
    $this->assertSame(["$address.id" => NULL, "$email.id" => NULL], $rows[4]['editIds']);

    $editRow = fn(array $row, array $values) => civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => $row['key'],
      'rowIds' => $row['editIds'],
      'values' => $values,
    ]);

    // The second address, on the row with the first email
    $edited = $editRow($rows[2], ["$address.street_address" => 'Second Avenue']);
    $this->assertCount(1, $edited);
    $this->assertSame($rows[2]['editIds'], $edited[0]['editIds']);
    $this->assertSame('Second Avenue', $edited[0]['data']["$address.street_address"]);
    $this->assertSame(['First Street', 'Second Avenue'], Address::get(FALSE)
      ->addWhere('contact_id', '=', $cids[0])->addOrderBy('id')->execute()->column('street_address'));

    // A custom field of the first address, on the row with the second email
    $edited = $editRow($rows[1], ["$address.address_extra.floor" => '10']);
    $this->assertCount(1, $edited);
    $this->assertSame('10', $edited[0]['data']["$address.address_extra.floor"]);
    $this->assertSame(['10', '2'], Address::get(FALSE)->addSelect('address_extra.floor')
      ->addWhere('contact_id', '=', $cids[0])->addOrderBy('id')->execute()->column('address_extra.floor'));

    // The second email, on the row with the second address
    $edited = $editRow($rows[3], ["$email.email" => 'second@example.org']);
    $this->assertCount(1, $edited);
    $this->assertSame(['one@example.org', 'second@example.org'], Email::get(FALSE)
      ->addWhere('contact_id', '=', $cids[0])->addOrderBy('id')->execute()->column('email'));

    // A field of the contact itself
    $edited = $editRow($rows[0], ['first_name' => 'Uno']);
    $this->assertCount(1, $edited);
    $this->assertSame('Uno', $edited[0]['data']['first_name']);

    // An address for the contact who has none
    $edited = $editRow($rows[4], ["$address.street_address" => 'New Street']);
    $this->assertCount(1, $edited);
    $newAddress = Address::get(FALSE)->addWhere('contact_id', '=', $cids[1])->execute()->single();
    $this->assertSame('New Street', $newAddress['street_address']);
    $this->assertSame(["$address.id" => $newAddress['id'], "$email.id" => NULL], $edited[0]['editIds']);

    // Row IDs only narrow the lookup to fields of the search.
    try {
      $editRow(['key' => $cids[0], 'editIds' => ["$address.id" => [$addressIds[0]]]], ['first_name' => 'Ein']);
      $this->fail('Expected an exception for a row ID that is not a single value.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Invalid inline edit row ID.', $e->getMessage());
    }
  }

  /**
   * Inline edit changes the edited row of a grouped search whose rows share the row key.
   */
  public function testInlineEditGroupedRowsSharingRowKey(): void {
    $lastName = uniqid(__FUNCTION__);
    $cids = $this->saveTestRecords('Contact', [
      'records' => [['first_name' => 'One'], ['first_name' => 'Two']],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');
    $this->saveTestRecords('Address', [
      'records' => [
        ['contact_id' => $cids[0], 'location_type_id:name' => 'Home', 'city' => 'Home Town'],
        ['contact_id' => $cids[0], 'location_type_id:name' => 'Work', 'city' => 'Work Town'],
        ['contact_id' => $cids[1], 'location_type_id:name' => 'Home', 'city' => 'Other Town'],
      ],
    ]);
    $address = 'Contact_Address_contact_id_01';
    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', "$address.location_type_id:label", "GROUP_CONCAT($address.city) AS cities"],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            ["Address AS $address", 'LEFT', ['id', '=', "$address.contact_id"]],
          ],
          'groupBy' => ['id', "$address.location_type_id"],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'pager' => FALSE,
          'columns' => [
            ['key' => 'first_name', 'label' => 'Name', 'type' => 'field', 'editable' => TRUE],
            ['key' => "$address.location_type_id:label", 'label' => 'Location', 'type' => 'field'],
            ['key' => 'cities', 'label' => 'Cities', 'type' => 'field'],
          ],
          'sort' => [['id', 'ASC'], ["$address.location_type_id", 'ASC']],
        ],
      ],
    ];

    $rows = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1']);
    $this->assertSame([$cids[0], $cids[0], $cids[1]], $rows->column('key'));
    $workRow = $rows[1];
    $this->assertSame('Work', $workRow['data']["$address.location_type_id:label"]);

    $edited = civicrm_api4('SearchDisplay', 'inlineEdit', $params + [
      'rowKey' => $workRow['key'],
      'rowIds' => $workRow['editIds'],
      'values' => ['first_name' => 'Changed'],
    ]);
    $this->assertCount(1, $edited);
    $this->assertSame('Work', $edited[0]['data']["$address.location_type_id:label"]);
    $this->assertSame('Changed', $edited[0]['data']['first_name']);
  }

  /**
   * Row IDs leave out joins that can't tell rows apart: aggregated ones and EXCLUDE joins.
   */
  public function testInlineEditIdsSkipAggregatedAndExcludedJoins(): void {
    $lastName = uniqid(__FUNCTION__);
    $cids = $this->saveTestRecords('Contact', [
      'records' => [['first_name' => 'One'], ['first_name' => 'Two']],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');
    $this->createTestRecord('Email', ['contact_id' => $cids[0], 'email' => 'one@example.org']);
    $email = 'Contact_Email_contact_id_01';
    $run = fn(array $apiParams, string $editableColumn) => civicrm_api4('SearchDisplay', 'run', [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => ['version' => 4, 'where' => [['last_name', '=', $lastName]]] + $apiParams,
      ],
      'display' => [
        'type' => 'table',
        'label' => 'Inline edit IDs',
        'settings' => [
          'pager' => FALSE,
          'columns' => [['key' => $editableColumn, 'label' => 'Editable', 'type' => 'field', 'editable' => TRUE]],
        ],
      ],
    ]);

    // An aggregate without groupBy, which runs where ONLY_FULL_GROUP_BY is off (the MariaDB default).
    // The join's ID is aggregated: selecting it would pick an arbitrary email, or fail with ONLY_FULL_GROUP_BY on.
    \CRM_Core_DAO::disableFullGroupByMode();
    $rows = $run([
      'select' => ['first_name', "COUNT($email.id) AS email_count"],
      'join' => [["Email AS $email", 'LEFT', ['id', '=', "$email.contact_id"]]],
    ], 'first_name');
    $this->assertCount(1, $rows);
    $this->assertSame(1, $rows[0]['data']['email_count']);
    $this->assertArrayNotHasKey('editIds', $rows[0]);
    \CRM_Core_DAO::reenableFullGroupByMode();

    // An EXCLUDE join has no record on any row.
    $rows = $run([
      'select' => ['first_name'],
      'join' => [["Email AS $email", 'EXCLUDE', ['id', '=', "$email.contact_id"]]],
    ], 'first_name');
    $this->assertSame([$cids[1]], $rows->column('key'));
    $this->assertArrayNotHasKey('editIds', $rows[0]);
  }

  public function testDraggableWithCompositeRowKey(): void {
    $name = __FUNCTION__;
    $optionGroup = $this->createTestRecord('OptionGroup', [
      'title' => $name,
    ]);
    $optionIds = $this->saveTestRecords('OptionValue', [
      'defaults' => ['option_group_id' => $optionGroup['id']],
      'records' => [
        ['value' => 'A', 'weight' => 1],
        ['value' => 'B', 'weight' => 2],
        ['value' => 'C', 'weight' => 3],
      ],
    ])->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'OptionValue',
        'api_params' => [
          'version' => 4,
          'select' => ['value', 'weight', 'option_group_id'],
          'where' => [['option_group_id', '=', $optionGroup['id']]],
          'orderBy' => ['weight' => 'ASC'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => $name,
        'settings' => [
          'draggable' => 'weight',
          'actions' => TRUE,
          'actions_entities' => ['', 'option_group_id'],
          'columns' => [
            ['key' => 'value', 'label' => 'Value', 'type' => 'field'],
            ['key' => 'weight', 'label' => 'Weight', 'type' => 'field'],
          ],
        ],
      ],
    ];

    $page = civicrm_api4('SearchDisplay', 'run', $params + ['return' => 'page:1']);
    $this->assertSame([
      "{$optionIds[0]},{$optionGroup['id']}",
      "{$optionIds[1]},{$optionGroup['id']}",
      "{$optionIds[2]},{$optionGroup['id']}",
    ], $page->column('key'));

    // Drag C (composite key) to weight 1
    $weights = SearchDisplay::inlineEdit(FALSE)
      ->setSavedSearch($params['savedSearch'])
      ->setDisplay($params['display'])
      ->setReturn('draggableWeight')
      ->setRowKey("{$optionIds[2]},{$optionGroup['id']}")
      ->setValues(['weight' => 1])
      ->execute();
    $this->assertSame(1, $weights[$optionIds[2]]);
    $this->assertSame(2, $weights[$optionIds[0]]);
    $this->assertSame(3, $weights[$optionIds[1]]);
  }

}
