<?php

use Civi\Api4\CustomField;

/**
 * Class CRM_Core_BAO_CustomFieldTest
 *
 * @group headless
 */
class CRM_Core_BAO_CustomFieldTest extends CiviUnitTestCase {

  use CRMTraits_Custom_CustomDataTrait;

  protected $customFieldID;

  /**
   * Clean up after test.
   */
  public function tearDown(): void {
    $this->quickCleanup(['civicrm_file', 'civicrm_entity_file'], TRUE);
    parent::tearDown();
  }

  /**
   * Test creating a custom field.
   */
  public function testCreateCustomField(): void {
    $customGroup = $this->createCustomField();
    $customFieldID = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id', 'custom_group_id',
      'Database check for created CustomField.'
    );
    $fields = [
      'id' => $customFieldID,
      'label' => 'editTestFld',
      'is_active' => 1,
      'data_type' => 'String',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];

    CRM_Core_BAO_CustomField::create($fields);
    $this->assertDBNotNull('CRM_Core_DAO_CustomField', 1, 'id', 'is_active', 'Database check for edited CustomField.');
    $this->assertDBNotNull('CRM_Core_DAO_CustomField', $fields['label'], 'id', 'label', 'Database check for edited CustomField.');

    $dbFieldName = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customFieldID, 'name', 'id', 'Database check for edited CustomField.');
    $dbColumnName = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customFieldID, 'column_name', 'id', 'Database check for edited CustomField.');
    $this->assertEquals(strtolower("{$dbFieldName}_{$customFieldID}"), $dbColumnName,
      "Column name ends in ID");

    // Test getShortNameFromLongName and getLongNameFromShortName functions.
    $this->assertSame('new_custom_group.testFld', CRM_Core_BAO_CustomField::getLongNameFromShortName("custom_{$customFieldID}_123"));
    $this->assertSame("custom_$customFieldID", CRM_Core_BAO_CustomField::getShortNameFromLongName('new_custom_group.testFld'));
    $this->assertNull(CRM_Core_BAO_CustomField::getShortNameFromLongName('new_custom_group.nothing'));
    $this->assertNull(CRM_Core_BAO_CustomField::getShortNameFromLongName('nothing.here'));
    $this->assertNull(CRM_Core_BAO_CustomField::getLongNameFromShortName("abc_$customFieldID"));
    $this->assertNull(CRM_Core_BAO_CustomField::getLongNameFromShortName('custom_1234567890'));

    $this->assertSame('testFld', CRM_Core_BAO_CustomField::getField($customFieldID)['name']);
    $this->assertEquals($customFieldID, CRM_Core_BAO_CustomField::getFieldByName('new_custom_group.testFld')['id']);
  }

  /**
   * Test changing a data type from multiple-choice to Text.
   */
  public function testChangeDataType(): void {
    $customGroup = $this->createCustomField();
    $fields = [
      'label' => 'Radio to Text',
      'is_active' => 1,
      'data_type' => 'String',
      'html_type' => 'Radio',
      'custom_group_id' => $customGroup['id'],
      'option_type' => 1,
      'option_label' => ["One", "Two"],
      'option_value' => [1, 2],
      'option_weight' => [1, 2],
      'option_status' => [1, 1],
    ];
    $customField = CRM_Core_BAO_CustomField::create($fields);
    $this->assertNotNull($customField->option_group_id);
    $fieldsNew = [
      'id' => $customField->id,
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];
    $customFieldModified = CRM_Core_BAO_CustomField::create($fieldsNew);
    $this->assertFalse($customFieldModified->option_group_id ?? FALSE);
  }

  public function testHasOptionGroup(): void {
    $cases = [
      ['Select', 'String', TRUE],
      ['Radio', 'Int', TRUE],
      ['CheckBox', 'String', TRUE],
      ['Autocomplete-Select', 'String', TRUE],
      ['Select', NULL, TRUE],
      ['Radio', 'Money', TRUE],
      ['Text', 'String', FALSE],
      ['Text', NULL, FALSE],
      ['Radio', 'Boolean', FALSE],
      ['Select', 'Country', FALSE],
      ['Select', 'StateProvince', FALSE],
      ['Autocomplete-Select', 'ContactReference', FALSE],
      ['Select Date', 'Date', FALSE],
      ['File', 'File', FALSE],
      ['Toggle', 'Boolean', FALSE],
    ];
    foreach ($cases as [$htmlType, $dataType, $expected]) {
      $this->assertSame($expected, CRM_Core_BAO_CustomField::hasOptionGroup($htmlType, $dataType), "Testing hasOptionGroup({$htmlType}, " . ($dataType ?? 'NULL') . ")");
    }
  }

  /**
   * Test custom field create accepts passed column name.
   */
  public function testCreateCustomFieldColumnName(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $fields = [
      'label' => 'testFld 2',
      'column_name' => 'special_colname',
      'data_type' => 'String',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];
    CRM_Core_BAO_CustomField::create($fields);
    $customFieldID = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id', 'custom_group_id',
      'Database check for created CustomField.'
    );
    $dbColumnName = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customFieldID, 'column_name', 'id', 'Database check for edited CustomField.');
    $this->assertEquals($fields['column_name'], $dbColumnName,
      "Column name set as specified");
  }

  /**
   * Test that name is used for the column.
   */
  public function testCreateCustomFieldName(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $fields = [
      'label' => 'testFld 2',
      'name' => 'special_fldlname',
      'data_type' => 'String',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];
    CRM_Core_BAO_CustomField::create($fields);
    $customFieldID = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id', 'custom_group_id',
      'Database check for created CustomField.'
    );
    $dbFieldName = $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customFieldID, 'name', 'id', 'Database check for edited CustomField.');
    $this->assertEquals($fields['name'], $dbFieldName,
      "Column name set as specified");
  }

  /**
   * Test get fields function.
   */
  public function testGetFields(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $fields = [
      'label' => 'testFld1',
      'data_type' => 'String',
      'html_type' => 'Text',
      'is_active' => 1,
      'custom_group_id' => $customGroup['id'],
    ];
    CRM_Core_BAO_CustomField::create($fields);
    $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id', 'custom_group_id',
      'Database check for created CustomField.'
    );
    $fields = [
      'label' => 'testFld2',
      'data_type' => 'String',
      'html_type' => 'Text',
      'is_active' => 1,
      'custom_group_id' => $customGroup['id'],
    ];
    CRM_Core_BAO_CustomField::create($fields);
    $this->assertDBNotNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id', 'custom_group_id',
      'Database check for created CustomField.'
    );
  }

  /**
   * @throws \Exception
   */
  public function testGetDisplayedValues(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $fieldsToCreate = [
      [
        'data_type' => 'Country',
        'html_type' => 'Select',
        'tests' => [
          'United States' => 1228,
          '' => NULL,
        ],
      ],
      [
        'data_type' => 'StateProvince',
        'html_type' => 'Select',
        'serialize' => 1,
        'tests' => [
          '' => 0,
          'Alabama' => 1000,
          'Alabama, Alaska' => [1000, 1001],
        ],
      ],
      [
        'data_type' => 'String',
        'html_type' => 'Radio',
        'option_values' => [
          'key' => 'KeyLabel',
        ],
        'tests' => [
          'KeyLabel' => 'key',
        ],
      ],
      [
        'data_type' => 'String',
        'html_type' => 'CheckBox',
        'option_values' => [
          'key1' => 'Label1',
          'key2' => 'Label2',
          'key3' => 'Label3',
          'key4' => 'Label4',
        ],
        'tests' => [
          'Label1' => ['key1'],
          'Label2' => 'key2',
          'Label2, Label3' => ['key2', 'key3'],
          'Label3, Label4' => CRM_Utils_Array::implodePadded(['key3', 'key4']),
          'Label1, Label4' => ['key1' => 1, 'key4' => 1],
        ],
      ],
      [
        'data_type' => 'Date',
        'html_type' => 'Select Date',
        'date_format' => 'd M yy',
        'time_format' => 1,
        'tests' => [
          '1 Jun 1999 1:30PM' => '1999-06-01 13:30',
          '' => '',
        ],
      ],
      [
        'data_type' => 'Money',
        'html_type' => 'Radio',
        'option_values' => [
          '10' => '10 USD',
          '10.1' => '10.1 USD',
          '10.99' => '10.99 USD',
        ],
        'tests' => [
          '10 USD' => '10.00',
          '10.1 USD' => '10.10',
          '10.99 USD' => '10.99',
        ],
      ],
      [
        'data_type' => 'String',
        'html_type' => 'Autocomplete-Select',
        'serialize' => 1,
        'option_values' => [
          '1' => 'Hello',
          '2' => 'hey',
          '3' => 'Testing',
        ],
        'tests' => [
          'Hello' => '1',
          'Hello, hey' => '1,2',
        ],
      ],
    ];
    foreach ($fieldsToCreate as $num => $field) {
      $params = $field + ['label' => 'test field ' . $num, 'custom_group_id' => $customGroup['id']];
      unset($params['tests']);
      $createdField = $this->callAPISuccess('customField', 'create', $params);
      foreach ($field['tests'] as $expected => $input) {
        $this->assertSame($expected, CRM_Core_BAO_CustomField::displayValue($input, $createdField['id']));
      }
    }
  }

  /**
   * Test CRM_Core_BAO_CustomField::displayValue.
   *
   * @throws \CRM_Core_Exception
   * @throws \Exception
   */
  public function testGetDisplayedValuesContactRef(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $params = [
      'data_type' => 'ContactReference',
      'html_type' => 'Autocomplete-Select',
      'label' => 'test ref',
      'custom_group_id' => $customGroup['id'],
    ];
    $createdField = $this->callAPISuccess('customField', 'create', $params);
    $contact1 = $this->individualCreate();
    $contact2 = $this->individualCreate(['custom_' . $createdField['id'] => $contact1]);
    $contact1Details = $this->callAPISuccess('Contact', 'getsingle', ['id' => $contact1]);
    $this->assertEquals($contact1Details['display_name'], CRM_Core_BAO_CustomField::displayValue($contact2, $createdField['id']));
    $this->assertSame("Bob", CRM_Core_BAO_CustomField::displayValue("Bob", $createdField['id']));

    $this->contactDelete($contact2);
    $this->contactDelete($contact1);
  }

  public function testDeleteCustomField(): void {
    $customGroup = $this->customGroupCreate(['extends' => 'Individual']);
    $fields = [
      'custom_group_id' => $customGroup['id'],
      'label' => 'Throwaway Field',
      'dataType' => 'Memo',
      'htmlType' => 'TextArea',
    ];

    $customField = $this->customFieldCreate($fields);
    $fieldObject = new CRM_Core_BAO_CustomField();
    $fieldObject->id = $customField['id'];
    $fieldObject->find(TRUE);
    CRM_Core_BAO_CustomField::deleteField($fieldObject);
    $this->assertDBNull('CRM_Core_DAO_CustomField', $customGroup['id'], 'id',
      'custom_group_id', 'Database check for deleted Custom Field.'
    );
  }

  /**
   * Move a custom field from $groupA to $groupB.
   *
   * Make sure that data records are correctly matched and created.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMoveField(): void {
    $countriesByName = array_flip(CRM_Core_PseudoConstant::country(FALSE, FALSE));
    $this->assertTrue($countriesByName['Andorra'] > 0);
    $groups = [
      'A' => $this->customGroupCreate([
        'title' => 'Test_Group A',
        'name' => 'test_group_a',
        'extends' => ['Individual'],
        'style' => 'Inline',
        'is_multiple' => 0,
        'is_active' => 1,
        'version' => 3,
      ]),
      'B' => $this->customGroupCreate([
        'title' => 'Test_Group B',
        'name' => 'test_group_b',
        'extends' => ['Individual'],
        'style' => 'Inline',
        'is_multiple' => 0,
        'is_active' => 1,
        'version' => 3,
      ]),
    ];
    $groupA = $groups['A']['values'][$groups['A']['id']];
    $groupB = $groups['B']['values'][$groups['B']['id']];
    $countryA = $this->customFieldCreate([
      'custom_group_id' => $groups['A']['id'],
      'label' => 'Country A',
      'dataType' => 'Country',
      'htmlType' => 'Select',
      'default_value' => NULL,
    ]);
    $countryB = $this->customFieldCreate([
      'custom_group_id' => $groups['A']['id'],
      'label' => 'Country B',
      'dataType' => 'Country',
      'htmlType' => 'Select',
      'default_value' => NULL,
    ]);
    $countryC = $this->customFieldCreate([
      'custom_group_id' => $groups['B']['id'],
      'label' => 'Country C',
      'dataType' => 'Country',
      'htmlType' => 'Select',
      'default_value' => NULL,
    ]);

    $fields = [
      'countryA' => $countryA['values'][$countryA['id']],
      'countryB' => $countryB['values'][$countryB['id']],
      'countryC' => $countryC['values'][$countryC['id']],
    ];
    $contacts = [
      'alice' => $this->individualCreate([
        'first_name' => 'Alice',
        'last_name' => 'Albertson',
        'custom_' . $fields['countryA']['id'] => $countriesByName['Andorra'],
        'custom_' . $fields['countryB']['id'] => $countriesByName['Barbados'],
      ]),
      'bob' => $this->individualCreate([
        'first_name' => 'Bob',
        'last_name' => 'Roberts',
        'custom_' . $fields['countryA']['id'] => $countriesByName['Austria'],
        'custom_' . $fields['countryB']['id'] => $countriesByName['Bermuda'],
        'custom_' . $fields['countryC']['id'] => $countriesByName['Chad'],
      ]),
      'carol' => $this->individualCreate([
        'first_name' => 'Carol',
        'last_name' => 'Carolson',
        'custom_' . $fields['countryC']['id'] => $countriesByName['Cambodia'],
      ]),
    ];

    // Move!
    CRM_Core_BAO_CustomField::moveField($fields['countryB']['id'], $groupB['id']);

    // Group[A] no longer has fields[countryB]
    try {
      $this->assertDBQuery(1, "SELECT {$fields['countryB']['column_name']} FROM " . $groupA['table_name']);
      $this->fail('Expected exception when querying column on wrong table');
    }
    catch (PEAR_Exception$e) {
    }
    $errorScope = NULL;

    // Alice: Group[B] has fields[countryB], but fields[countryC] did not exist before
    $this->assertDBQuery(1,
      "SELECT count(*) FROM {$groupB['table_name']}
            WHERE entity_id = %1
            AND {$fields['countryB']['column_name']} = %3
            AND {$fields['countryC']['column_name']} is null",
      [
        1 => [$contacts['alice'], 'Integer'],
        3 => [$countriesByName['Barbados'], 'Integer'],
      ]
    );

    // Bob: Group[B] has merged fields[countryB] and fields[countryC] on the same record
    $this->assertDBQuery(1,
      "SELECT count(*) FROM {$groupB['table_name']}
            WHERE entity_id = %1
            AND {$fields['countryB']['column_name']} = %3
            AND {$fields['countryC']['column_name']} = %4",
      [
        1 => [$contacts['bob'], 'Integer'],
        3 => [$countriesByName['Bermuda'], 'Integer'],
        4 => [$countriesByName['Chad'], 'Integer'],
      ]
    );

    // Carol: Group[B] still has fields[countryC] but did not get fields[countryB]
    $this->assertDBQuery(1,
      "SELECT count(*) FROM {$groupB['table_name']}
            WHERE entity_id = %1
            AND {$fields['countryB']['column_name']} is null
            AND {$fields['countryC']['column_name']} = %4",
      [
        1 => [$contacts['carol'], 'Integer'],
        4 => [$countriesByName['Cambodia'], 'Integer'],
      ]
    );
  }

  /**
   * Test get custom field id function.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetCustomFieldID(): void {
    $this->createCustomField();
    $fieldID = CRM_Core_BAO_CustomField::getCustomFieldID('testFld');
    $this->assertEquals($this->customFieldID, $fieldID);

    $fieldID = CRM_Core_BAO_CustomField::getCustomFieldID('testFld', 'new custom group');
    $this->assertEquals($this->customFieldID, $fieldID);

    $fieldID = CRM_Core_BAO_CustomField::getCustomFieldID('testFld', 'new custom group', TRUE);
    $this->assertEquals('custom_' . $this->customFieldID, $fieldID);

    // create field with same name in a different group
    $this->createCustomField('other custom group');
    $otherFieldID = CRM_Core_BAO_CustomField::getCustomFieldID('testFld', 'other custom group');
    // make sure it does not return the field ID of the first field
    $this->assertNotEquals($fieldID, $otherFieldID);
  }

  public function testGetTableColumnGroup(): void {
    $group1 = $this->createCustomField('cg1');
    $field1ID = $this->customFieldID;

    $group2 = $this->createCustomField('cg2');
    $field2ID = $this->customFieldID;

    [$tableName, $columnName, $groupID] = CRM_Core_BAO_CustomField::getTableColumnGroup($field1ID);
    $this->assertEquals($group1['table_name'], $tableName);
    $this->assertEquals($group1['id'], $groupID);
    $this->assertSame("testfld_{$field1ID}", $columnName);

    $this->customGroupDelete($group1['id']);

    [$tableName, $columnName, $groupID] = CRM_Core_BAO_CustomField::getTableColumnGroup($field2ID);
    $this->assertEquals($group2['table_name'], $tableName);
    $this->assertEquals($group2['id'], $groupID);
    $this->assertSame("testfld_{$field2ID}", $columnName);

    // Field1 has been deleted.
    $this->expectException(CRM_Core_Exception::class);
    CRM_Core_BAO_CustomField::getTableColumnGroup($field1ID);
  }

  /**
   * Create a custom field
   *
   * @param string $groupTitle
   *
   * @return array
   */
  protected function createCustomField($groupTitle = 'new custom group') {
    $customGroup = $this->customGroupCreate([
      'extends' => 'Individual',
      'title' => $groupTitle,
    ]);
    $fields = [
      'label' => 'testFld',
      'data_type' => 'String',
      'html_type' => 'Text',
      'custom_group_id' => $customGroup['id'],
    ];
    $field = CRM_Core_BAO_CustomField::create($fields);
    $this->customFieldID = $field->id;
    return $customGroup['values'][$customGroup['id']];
  }

  /**
   * Test the getFieldsForImport function.
   *
   * @throws \Exception
   */
  public function testGetFieldsForImport(): void {
    $this->createCustomGroupWithFieldsOfAllTypes();
    $customGroupID = $this->ids['CustomGroup']['Custom Group'];
    $expected = [
      $this->getCustomFieldName('country') => [
        'name' => $this->getCustomFieldName('country'),
        'type' => 1,
        'title' => 'Country',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('country'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'Country',
        'html_type' => 'Select',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('country'),
        'label' => 'Country',
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('country'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('country'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
        'pseudoconstant' => [
          'table' => 'civicrm_country',
          'keyColumn' => 'id',
          'labelColumn' => 'name',
          'nameColumn' => 'iso_code',
        ],
      ],
      $this->getCustomFieldName('multi_country') => [
        'name' => $this->getCustomFieldName('multi_country'),
        'type' => 1,
        'title' => 'Country-multi',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('multi_country'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'Country',
        'html_type' => 'Select',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('multi_country'),
        'label' => 'Country-multi',
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('multi_country'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('multi_country'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 1,
        'pseudoconstant' => [
          'table' => 'civicrm_country',
          'keyColumn' => 'id',
          'labelColumn' => 'name',
          'nameColumn' => 'iso_code',
        ],
      ],
      $this->getCustomFieldName('file') => [
        'name' => $this->getCustomFieldName('file'),
        'type' => 2,
        'title' => 'My file',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('file'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'File',
        'html_type' => 'File',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('file'),
        'label' => 'My file',
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => 'my_file_' . $this->getCustomFieldID('file'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.my_file_' . $this->getCustomFieldID('file'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
      ],
      $this->getCustomFieldName('text') => [
        'name' => $this->getCustomFieldName('text'),
        'type' => 2,
        'title' => 'Enter text here',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('text'),
        'options_per_line' => NULL,
        'text_length' => 300,
        'data_type' => 'String',
        'html_type' => 'Text',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('text'),
        'label' => 'Enter text here',
        'groupTitle' => 'Custom Group',
        'default_value' => 'xyz',
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => 'enter_text_here_' . $this->getCustomFieldID('text'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.enter_text_here_' . $this->getCustomFieldID('text'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'maxlength' => 300,
        'serialize' => 0,
      ],
      $this->getCustomFieldName('select_string') => [
        'name' => $this->getCustomFieldName('select_string'),
        'type' => 2,
        'title' => 'Pick Color',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('select_string'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'String',
        'html_type' => 'Select',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('select_string'),
        'label' => 'Pick Color',
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => $this->getCustomFieldOptionGroupID('select_string'),
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => 'pick_color_' . $this->getCustomFieldID('select_string'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.pick_color_' . $this->getCustomFieldID('select_string'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
        'pseudoconstant' => [
          'optionGroupName' => $this->callAPISuccessGetValue('CustomField', ['id' => $this->getCustomFieldID('select_string'), 'return' => 'option_group_id.name']),
          'optionEditPath' => 'civicrm/admin/options/' . $this->callAPISuccessGetValue('CustomField', ['id' => $this->getCustomFieldID('select_string'), 'return' => 'option_group_id.name']),
        ],
      ],
      $this->getCustomFieldName('select_date') => [
        'name' => $this->getCustomFieldName('select_date'),
        'type' => 4,
        'title' => 'Test Date',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('select_date'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'Date',
        'html_type' => 'Select Date',
        'is_search_range' => '1',
        'date_format' => 'mm/dd/yy',
        'time_format' => '1',
        'id' => $this->getCustomFieldID('select_date'),
        'label' => 'Test Date',
        'groupTitle' => 'Custom Group',
        'default_value' => '20090711',
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'is_required' => '0',
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => 'test_date_' . $this->getCustomFieldID('select_date'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.test_date_' . $this->getCustomFieldID('select_date'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
      ],
      $this->getCustomFieldName('link') => [
        'name' => $this->getCustomFieldName('link'),
        'type' => 2,
        'title' => 'test_link',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('link'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'Link',
        'html_type' => 'Link',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('link'),
        'label' => 'test_link',
        'groupTitle' => 'Custom Group',
        'default_value' => 'https://civicrm.org',
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => 'test_link_' . $this->getCustomFieldID('link'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.test_link_' . $this->getCustomFieldID('link'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
      ],
      $this->getCustomFieldName('int') => [
        'name' => $this->getCustomFieldName('int'),
        'type' => CRM_Utils_Type::T_INT,
        'title' => 'Enter integer here',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('int'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'Int',
        'html_type' => 'Text',
        'is_search_range' => '1',
        'id' => $this->getCustomFieldID('int'),
        'label' => 'Enter integer here',
        'groupTitle' => 'Custom Group',
        'default_value' => '4',
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('int'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('int'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
      ],
      $this->getCustomFieldName('contact_reference') => [
        'name' => $this->getCustomFieldName('contact_reference'),
        'type' => CRM_Utils_Type::T_INT,
        'title' => 'Contact reference field',
        'headerPattern' => '//',
        'import' => 1,
        'custom_field_id' => $this->getCustomFieldID('contact_reference'),
        'options_per_line' => NULL,
        'text_length' => NULL,
        'data_type' => 'ContactReference',
        'html_type' => 'Autocomplete-Select',
        'is_search_range' => '0',
        'id' => $this->getCustomFieldID('contact_reference'),
        'label' => 'Contact reference field',
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('contact_reference'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('contact_reference'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
      ],
      $this->getCustomFieldName('state') => [
        'name' => $this->getCustomFieldName('state'),
        'id' => $this->getCustomFieldID('state'),
        'label' => 'State',
        'headerPattern' => '//',
        'title' => 'State',
        'custom_field_id' => $this->getCustomFieldID('state'),
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('state'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('state'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 0,
        'pseudoconstant' => [
          'table' => 'civicrm_state_province',
          'keyColumn' => 'id',
          'labelColumn' => 'name',
        ],
        'import' => 1,
        'data_type' => 'StateProvince',
        'type' => 1,
        'html_type' => 'Select',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => '0',
      ],
      $this->getCustomFieldName('multi_state') => [
        'id' => $this->getCustomFieldID('multi_state'),
        'label' => 'State-multi',
        'headerPattern' => '//',
        'title' => 'State-multi',
        'custom_field_id' => $this->getCustomFieldID('multi_state'),
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('multi_state'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('multi_state'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'serialize' => 1,
        'pseudoconstant' => [
          'table' => 'civicrm_state_province',
          'keyColumn' => 'id',
          'labelColumn' => 'name',
        ],
        'import' => 1,
        'data_type' => 'StateProvince',
        'name' => $this->getCustomFieldName('multi_state'),
        'type' => 1,
        'html_type' => 'Select',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => '0',
      ],
      $this->getCustomFieldName('boolean') => [
        'id' => $this->getCustomFieldID('boolean'),
        'label' => 'Yes No',
        'headerPattern' => '//',
        'title' => 'Yes No',
        'custom_field_id' => $this->getCustomFieldID('boolean'),
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'option_group_id' => NULL,
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('boolean'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('boolean'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'import' => 1,
        'data_type' => 'Boolean',
        'name' => $this->getCustomFieldName('boolean'),
        'type' => 16,
        'html_type' => 'Radio',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => '0',
        'serialize' => 0,
        'pseudoconstant' => [
          'callback' => 'CRM_Core_SelectValues::boolean',
        ],
      ],
      $this->getCustomFieldName('checkbox') => [
        'name' => $this->getCustomFieldName('checkbox'),
        'custom_field_id' => $this->getCustomFieldID('checkbox'),
        'id' => $this->getCustomFieldID('checkbox'),
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'option_group_id' => $this->getCustomFieldOptionGroupID('checkbox'),
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => NULL,
        'is_view' => '0',
        'is_multiple' => '0',
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('checkbox'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('checkbox'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'import' => 1,
        'label' => 'Pick Shade',
        'headerPattern' => '//',
        'title' => 'Pick Shade',
        'data_type' => 'String',
        'type' => 2,
        'html_type' => 'CheckBox',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => '0',
        'serialize' => '1',
        'pseudoconstant' => [
          'optionGroupName' => $this->getOptionGroupName('checkbox'),
          'optionEditPath' => 'civicrm/admin/options/' . $this->getOptionGroupName('checkbox'),

        ],
      ],
      $this->getCustomFieldName('radio') => [
        'name' => $this->getCustomFieldName('radio'),
        'custom_field_id' => $this->getCustomFieldID('radio'),
        'id' => $this->getCustomFieldID('radio'),
        'groupTitle' => 'Custom Group',
        'default_value' => '4',
        'option_group_id' => $this->getCustomFieldOptionGroupID('radio'),
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => '',
        'is_view' => '0',
        'is_multiple' => '0',
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('radio'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('radio'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'import' => 1,
        'label' => 'Integer radio',
        'headerPattern' => '//',
        'title' => 'Integer radio',
        'data_type' => 'Int',
        'type' => 1,
        'html_type' => 'Radio',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => '1',
        'serialize' => '0',
        'pseudoconstant' => [
          'optionGroupName' => $this->getOptionGroupName('radio'),
          'optionEditPath' => 'civicrm/admin/options/' . $this->getOptionGroupName('radio'),

        ],
      ],
      $this->getCustomFieldName('float') => [
        'name' => $this->getCustomFieldName('float'),
        'custom_field_id' => $this->getCustomFieldID('float'),
        'id' => $this->getCustomFieldID('float'),
        'groupTitle' => 'Custom Group',
        'default_value' => NULL,
        'option_group_id' => $this->getCustomFieldOptionGroupID('float'),
        'custom_group_id' => $customGroupID,
        'extends' => 'Contact',
        'extends_entity_column_value' => NULL,
        'extends_entity_column_id' => '',
        'is_view' => '0',
        'is_multiple' => '0',
        'date_format' => NULL,
        'time_format' => NULL,
        'is_required' => 0,
        'table_name' => 'civicrm_value_custom_group_' . $customGroupID,
        'column_name' => $this->getCustomFieldColumnName('float'),
        'where' => 'civicrm_value_custom_group_' . $customGroupID . '.' . $this->getCustomFieldColumnName('float'),
        'extends_table' => 'civicrm_contact',
        'search_table' => 'contact_a',
        'import' => 1,
        'label' => 'Number select',
        'headerPattern' => '//',
        'title' => 'Number select',
        'data_type' => 'Float',
        'type' => 512,
        'html_type' => 'Select',
        'text_length' => NULL,
        'options_per_line' => NULL,
        'is_search_range' => 0,
        'serialize' => '0',
        'pseudoconstant' => [
          'optionGroupName' => $this->getOptionGroupName('float'),
          'optionEditPath' => 'civicrm/admin/options/' . $this->getOptionGroupName('float'),

        ],
      ],
    ];
    $this->assertEquals($expected, CRM_Core_BAO_CustomField::getFieldsForImport());
  }

  /**
   * Test the bulk create function works.
   */
  public function testBulkCreate(): void {
    $customGroup = $this->customGroupCreate([
      'extends' => 'Individual',
      'title' => 'my bulk group',
    ]);
    $customFields = CustomField::save(FALSE)->setRecords([
      [
        'label' => 'Test',
        'data_type' => 'String',
        'html_type' => 'Text',
        'column_name' => 'my_text',
      ],
      [
        'label' => 'test_link',
        'data_type' => 'Link',
        'html_type' => 'Link',
        'is_search_range' => '0',
      ],
    ])->setDefaults(
    [
      'custom_group_id' => $customGroup['id'],
      'is_active' => 1,
      'is_searchable' => 1,
    ])->execute()->indexBy('label');
    $this->assertCount(2, $customFields);

    $testLink = $customFields['test_link']['column_name'];
    $this->assertEquals('test_link_' . $customFields['test_link']['id'], $testLink);

    $dao = CRM_Core_DAO::executeQuery(('SHOW CREATE TABLE ' . $customGroup['values'][$customGroup['id']]['table_name']));
    $dao->fetch();
    $collation = \CRM_Core_BAO_SchemaHandler::getInUseCollation();
    $this->assertStringContainsString("`$testLink` varchar(2047) ", $dao->Create_Table);
    // MariaDB leaves a column's collation out of SHOW CREATE TABLE when it matches the table's.
    $columnCollation = CRM_Core_DAO::singleValueQuery(
      'SELECT COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %1 AND COLUMN_NAME = %2',
      [1 => [$customGroup['values'][$customGroup['id']]['table_name'], 'String'], 2 => [$testLink, 'String']]
    );
    $this->assertEquals($collation, $columnCollation);
    $this->assertStringContainsString('KEY `index_my_text` (`my_text`)', $dao->Create_Table);
    $this->assertStringContainsString("KEY `index_$testLink` (`$testLink`(512))", $dao->Create_Table);
    $characterSet = stripos($collation, 'utf8mb4') !== FALSE ? 'utf8mb4' : 'utf8';
    $this->assertStringContainsString("ENGINE=InnoDB DEFAULT CHARSET={$characterSet} COLLATE={$collation}", $dao->Create_Table);
  }

  /**
   * Check that outputting the display value for a file field with No description doesn't generate error
   */
  public function testFileDisplayValueNoDescription(): void {
    $this->useFrozenTime();
    $customGroup = $this->customGroupCreate([
      'extends' => 'Individual',
      'title' => 'Test Contact File Custom Group',
    ]);
    $fileField = $this->customFieldCreate([
      'custom_group_id' => $customGroup['id'],
      'data_type' => 'File',
      'html_type' => 'File',
      'default_value' => '',
    ]);
    $file = $this->callAPISuccess('File', 'create', [
      'uri' => 'test_file.txt',
    ]);
    $this->individualCreate(['custom_' . $fileField['id'] => $file['id']]);
    $expectedDisplayValue = CRM_Core_BAO_File::paperIconAttachment('*', $file['id'])[$file['id']];
    $this->assertEquals($expectedDisplayValue, CRM_Core_BAO_CustomField::displayValue($file['id'], $fileField['id']));
  }

  /**
   * Test for hook_civicrm_alterCustomFieldDisplayValue().
   */
  public function testAlterCustomFieldDisplayValueHook(): void {
    CRM_Utils_Hook_UnitTests::singleton()->setHook('civicrm_alterCustomFieldDisplayValue', [$this, 'alterCustomFieldDisplayValue']);
    $customGroupId = $this->customGroupCreate([
      'extends' => 'Individual',
      'title' => 'Test Contactcustom Group',
    ])['id'];
    $fieldId = $this->customFieldCreate([
      'custom_group_id' => $customGroupId,
      'name' => 'alter_cf_field',
      'label' => 'Alter CF Field',
    ])['id'];
    $contactId = $this->individualCreate(['custom_' . $fieldId => 'Test']);

    $this->assertSame('Test', $this->callAPISuccessGetValue('Contact',
      ['id' => $contactId, 'return' => "custom_{$fieldId}"]
    ));

    $values = [];
    $fields = [
      'custom_' . $fieldId => $this->callAPISuccess('Contact', 'getfield', [
        'name' => 'custom_' . $fieldId,
        'action' => 'get',
      ])['values'],
    ];

    // CRM_Core_BAO_UFGroup::getValues() invokes CRM_Core_BAO_CustomField::displayValue() function.
    CRM_Core_BAO_UFGroup::getValues($contactId, $fields, $values);
    $this->assertSame('New value', $values['Alter CF Field']);
  }

  /**
   * @param string $displayValue
   * @param mixed $value
   * @param int $entityId
   * @param array $fieldInfo
   *
   */
  public function alterCustomFieldDisplayValue(&$displayValue, $value, $entityId, $fieldInfo) {
    if ($fieldInfo['name'] == 'alter_cf_field') {
      $displayValue = 'New value';
    }
  }

  /**
   * Test for single select Autocomplete custom field.
   *
   */
  public function testSingleSelectAutoComplete(): void {
    $customGroupId = $this->customGroupCreate([
      'extends' => 'Individual',
    ])['id'];
    $colors = ['Y' => 'Yellow', 'G' => 'Green'];
    $fieldId = $this->createAutoCompleteCustomField([
      'custom_group_id' => $customGroupId,
      'option_values' => $colors,
    ])['id'];
    $contactId = $this->individualCreate(['custom_' . $fieldId => 'Y']);
    $value = $this->callAPISuccessGetValue('Contact', [
      'id' => $contactId,
      'return' => 'custom_' . $fieldId,
    ]);
    $this->assertSame('Y', $value);
  }

  /**
   * Test for multi select Autocomplete custom field.
   *
   */
  public function testMultiSelectAutoComplete(): void {
    $customGroupId = $this->customGroupCreate([
      'extends' => 'Individual',
    ])['id'];
    $colors = ['Y' => 'Yellow', 'G' => 'Green'];
    $fieldId = $this->createAutoCompleteCustomField([
      'custom_group_id' => $customGroupId,
      'serialize' => '1',
      'option_values' => $colors,
    ])['id'];
    $contactId = $this->individualCreate(['custom_' . $fieldId => ['Y', 'G']]);
    $value = $this->callAPISuccessGetValue('Contact', [
      'id' => $contactId,
      'return' => 'custom_' . $fieldId,
    ]);
    $this->assertEquals(array_keys($colors), $value);
  }

  /**
   * @dataProvider attributesStringDataProvider
   */
  public function testAttributesFromStringRoundTrip(string $attrString, array $expected): void {
    $parsed = CRM_Core_BAO_CustomField::attributesFromString($attrString);
    $this->assertEquals($expected, $parsed);
    // Re-encoding then re-parsing should be lossless, even for values containing spaces/quotes.
    $reparsed = CRM_Core_BAO_CustomField::attributesFromString(CRM_Core_BAO_CustomField::attributesToString($parsed));
    $this->assertEquals($parsed, $reparsed);
  }

  public static function attributesStringDataProvider(): array {
    return [
      'unquoted, single word' => ['rows=3 cols=40', ['rows' => '3', 'cols' => '40']],
      'unquoted, no spaces needed' => ['placeholder=Select', ['placeholder' => 'Select']],
      'double-quoted value with a space' => ['placeholder="Find sites"', ['placeholder' => 'Find sites']],
      'single-quoted value with a space' => ["placeholder='Find sites'", ['placeholder' => 'Find sites']],
      'mixed quoted and unquoted' => ['a=1 b="two words" c=3', ['a' => '1', 'b' => 'two words', 'c' => '3']],
      'empty string' => ['', []],
    ];
  }

  /**
   * A placeholder set via `attributes` (e.g. `placeholder="Find sites"`) should reach the
   * rendered form element for an EntityReference field exactly as entered, overriding the
   * auto-generated "- select X -" default.
   */
  public function testEntityReferencePlaceholderFromAttributes(): void {
    $customGroupId = $this->customGroupCreate(['extends' => 'Individual'])['id'];
    $field = CustomField::create(FALSE)
      ->addValue('custom_group_id', $customGroupId)
      ->addValue('label', 'entity_ref_placeholder')
      ->addValue('data_type', 'EntityReference')
      ->addValue('html_type', 'Autocomplete-Select')
      ->addValue('fk_entity', 'Activity')
      ->addValue('attributes', 'placeholder="Find sites"')
      ->execute()->single();

    $form = new CRM_Core_Form();
    $element = CRM_Core_BAO_CustomField::addQuickFormElement($form, 'custom_' . $field['id'], $field['id']);
    $this->assertSame('Find sites', $element->getAttribute('placeholder'));
  }

  /**
   * A long-text field is a plain text box in a search form, whether it is
   * edited as a TextArea or with the rich-text editor, so an empty editor
   * cannot submit markup as a search value.
   *
   * @dataProvider longTextHtmlTypes
   */
  public function testLongTextFieldIsPlainTextInSearchForm(string $htmlType): void {
    $customGroupId = $this->customGroupCreate(['extends' => 'Event'])['id'];
    $field = CustomField::create(FALSE)
      ->addValue('custom_group_id', $customGroupId)
      ->addValue('label', 'Sponsors')
      ->addValue('data_type', 'Memo')
      ->addValue('html_type', $htmlType)
      ->execute()->single();

    $searchForm = new CRM_Core_Form();
    $element = CRM_Core_BAO_CustomField::addQuickFormElement($searchForm, 'custom_' . $field['id'], $field['id'], FALSE, TRUE);
    $this->assertSame('text', $element->getType());
    $this->assertStringNotContainsString('crm-form-wysiwyg', (string) $element->getAttribute('class'));

    $editForm = new CRM_Core_Form();
    $element = CRM_Core_BAO_CustomField::addQuickFormElement($editForm, 'custom_' . $field['id'], $field['id']);
    $this->assertSame('textarea', $element->getType());
    $this->assertSame($htmlType === 'RichTextEditor', str_contains((string) $element->getAttribute('class'), 'crm-form-wysiwyg'));
  }

  public static function longTextHtmlTypes(): array {
    return [
      'TextArea' => ['TextArea'],
      'RichTextEditor' => ['RichTextEditor'],
    ];
  }

  /**
   * A serialized EntityReference field should store and retrieve multiple FK ids,
   * the same way a serialized Select/Autocomplete-Select field already does.
   */
  public function testMultiValueEntityReferenceStorage(): void {
    $customGroupId = $this->customGroupCreate(['extends' => 'Individual'])['id'];
    $fieldId = CRM_Core_BAO_CustomField::create([
      'custom_group_id' => $customGroupId,
      'label' => 'multi_entity_ref',
      'data_type' => 'EntityReference',
      'html_type' => 'Autocomplete-Select',
      'fk_entity' => 'Activity',
      'serialize' => 1,
    ])->id;

    $activity1 = $this->activityCreate(['subject' => 'One']);
    $activity2 = $this->activityCreate(['subject' => 'Two']);

    $contactId = $this->individualCreate(['custom_' . $fieldId => [$activity1['id'], $activity2['id']]]);
    $value = $this->callAPISuccessGetValue('Contact', [
      'id' => $contactId,
      'return' => 'custom_' . $fieldId,
    ]);
    $this->assertEquals([$activity1['id'], $activity2['id']], $value);

    $this->customGroupDelete($customGroupId);
  }

  /**
   * The rendered widget for a serialized EntityReference field must actually allow
   * multiple selections - it's not enough for the value to be storable.
   */
  public function testMultiValueEntityReferenceWidgetIsMultiple(): void {
    $customGroupId = $this->customGroupCreate(['extends' => 'Individual'])['id'];
    $fieldId = CRM_Core_BAO_CustomField::create([
      'custom_group_id' => $customGroupId,
      'label' => 'multi_entity_ref_widget',
      'data_type' => 'EntityReference',
      'html_type' => 'Autocomplete-Select',
      'fk_entity' => 'Activity',
      'serialize' => 1,
    ])->id;

    $form = new CRM_Core_Form();
    $element = CRM_Core_BAO_CustomField::addQuickFormElement($form, 'custom_' . $fieldId, $fieldId);
    $this->assertEquals(['multiple' => TRUE], json_decode($element->getAttribute('data-select-params'), TRUE));

    $this->customGroupDelete($customGroupId);
  }

  /**
   * CRM_Core_BAO_CustomField::displayValue() for an EntityReference field must resolve
   * every id when given multiple values, not just the first, and must not error out.
   */
  public function testGetDisplayedValuesEntityRef(): void {
    $customGroupId = $this->customGroupCreate(['extends' => 'Individual'])['id'];
    $fieldId = CRM_Core_BAO_CustomField::create([
      'custom_group_id' => $customGroupId,
      'label' => 'entity_ref_display',
      'data_type' => 'EntityReference',
      'html_type' => 'Autocomplete-Select',
      'fk_entity' => 'Activity',
      'serialize' => 1,
    ])->id;

    $activity1 = $this->activityCreate(['subject' => 'First test activity']);
    $activity2 = $this->activityCreate(['subject' => 'Second test activity']);

    // Fetch the expected labels independently, via the same autocomplete API the display code uses,
    // rather than hard-coding an assumed label format.
    $labels = [];
    foreach (civicrm_api4('Activity', 'autocomplete', ['checkPermissions' => FALSE, 'ids' => [$activity1['id'], $activity2['id']]]) as $row) {
      $labels[$row['id']] = $row['label'];
    }

    $this->assertEquals($labels[$activity1['id']], CRM_Core_BAO_CustomField::displayValue($activity1['id'], $fieldId));
    $this->assertEquals(
      $labels[$activity1['id']] . ', ' . $labels[$activity2['id']],
      CRM_Core_BAO_CustomField::displayValue([$activity1['id'], $activity2['id']], $fieldId)
    );
    // An id that can no longer be resolved (e.g. deleted) is dropped rather than erroring.
    $this->assertEquals($labels[$activity1['id']], CRM_Core_BAO_CustomField::displayValue([$activity1['id'], 999999], $fieldId));
    // A serialized field with no value yet (e.g. viewing a brand new record) unserializes to an
    // empty array - this must render as an empty string, not the array itself, or the entity's
    // custom data view template errors trying to cast the array to a string.
    $this->assertSame('', CRM_Core_BAO_CustomField::displayValue([], $fieldId));

    civicrm_api4('Activity', 'delete', ['checkPermissions' => FALSE, 'where' => [['id', 'IN', [$activity1['id'], $activity2['id']]]]]);
    $this->customGroupDelete($customGroupId);
  }

}
