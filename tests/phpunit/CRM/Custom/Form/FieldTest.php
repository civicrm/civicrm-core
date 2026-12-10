<?php

use Civi\Test\FormWrapper;

/**
 * Class CRM_Custom_Form_FieldTest
 * @group headless
 */
class CRM_Custom_Form_FieldTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
  }

  public function tearDown(): void {
    $this->quickCleanup(['civicrm_custom_field', 'civicrm_custom_group'], TRUE);
    parent::tearDown();
  }

  /**
   * An input type the data type does not support is a validation error, not an exception on save.
   *
   * @dataProvider htmlTypeCompatibilityProvider
   */
  public function testFormRuleHtmlTypeCompatibility(string $dataType, string $htmlType, bool $isValid): void {
    $customGroup = $this->createTestEntity('CustomGroup', ['title' => 'Form test', 'extends' => 'Contact']);
    $form = $this->getTestForm('CRM_Custom_Form_Field', $this->getSubmittedValues('Test field', $dataType, $htmlType), ['gid' => $customGroup['id'], 'action' => 'add'])->processForm(FormWrapper::VALIDATED);
    $errors = $form->getValidationOutput();
    if ($isValid) {
      $this->assertArrayNotHasKey('html_type', $errors);
    }
    else {
      $this->assertSame('This input type is not available for the selected data type.', $errors['html_type'] ?? NULL);
    }
  }

  public static function htmlTypeCompatibilityProvider(): array {
    return [
      'toggle on string' => ['String', 'Toggle', FALSE],
      'textarea on string' => ['String', 'TextArea', FALSE],
      'text on boolean' => ['Boolean', 'Text', FALSE],
      'toggle on boolean' => ['Boolean', 'Toggle', TRUE],
      'radio on boolean' => ['Boolean', 'Radio', TRUE],
      'text on string' => ['String', 'Text', TRUE],
      'checkbox on string' => ['String', 'CheckBox', TRUE],
      'select date on date' => ['Date', 'Select Date', TRUE],
    ];
  }

  /**
   * Editing an existing field with its stored data type passes the compatibility check.
   */
  public function testFormRuleAcceptsExistingFieldOnEdit(): void {
    $customGroup = $this->createTestEntity('CustomGroup', ['title' => 'Form test', 'extends' => 'Contact']);
    $customField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $customGroup['id'],
      'label' => 'Toggle field',
      'data_type' => 'Boolean',
      'html_type' => 'Toggle',
    ]);
    $form = $this->getTestForm('CRM_Custom_Form_Field', $this->getSubmittedValues('Toggle field', 'Boolean', 'Toggle'), ['gid' => $customGroup['id'], 'id' => $customField['id'], 'action' => 'update'])->processForm(FormWrapper::VALIDATED);
    $this->assertArrayNotHasKey('html_type', $form->getValidationOutput());
  }

  /**
   * Values the browser submits, including the empty option rows the form always renders.
   */
  private function getSubmittedValues(string $label, string $dataType, string $htmlType): array {
    $emptyRows = array_fill(1, CRM_Custom_Form_Field::NUM_OPTION, '');
    return [
      'label' => $label,
      'data_type' => $dataType,
      'html_type' => $htmlType,
      'weight' => 1,
      'is_active' => 1,
      'option_type' => 1,
      'option_label' => $emptyRows,
      'option_value' => $emptyRows,
      'option_weight' => $emptyRows,
      'date_format' => $dataType === 'Date' ? 'mm/dd/yy' : '',
    ];
  }

  /**
   * Test the serialize type is determined properly based on form input.
   *
   * @dataProvider serializeDataProvider
   *
   * @param array $input
   * @param int|string $expected
   */
  public function testDetermineSerializeType(array $input, $expected) {
    $form = new CRM_Custom_Form_Field();
    $this->assertSame($expected, $form->determineSerializeType($input));
  }

  /**
   * DataProvider for testDetermineSerializeType
   * @return array
   */
  public static function serializeDataProvider():array {
    return [
      0 => [
        [
          'data_type' => 'String',
          'html_type' => 'Text',
        ],
        0,
      ],
      1 => [
        [
          'data_type' => 'String',
          'html_type' => 'Select',
        ],
        0,
      ],
      2 => [
        [
          'data_type' => 'String',
          'html_type' => 'Radio',
        ],
        0,
      ],
      3 => [
        [
          'data_type' => 'String',
          'html_type' => 'CheckBox',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      4 => [
        [
          'data_type' => 'String',
          'html_type' => 'Autocomplete-Select',
        ],
        0,
      ],
      5 => [
        [
          'data_type' => 'String',
          'html_type' => 'Text',
          'serialize' => '1',
        ],
        0,
      ],
      6 => [
        [
          'data_type' => 'String',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      7 => [
        [
          'data_type' => 'String',
          'html_type' => 'Radio',
          'serialize' => '1',
        ],
        0,
      ],
      8 => [
        [
          'data_type' => 'String',
          'html_type' => 'CheckBox',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      9 => [
        [
          'data_type' => 'String',
          'html_type' => 'Autocomplete-Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      10 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Text',
        ],
        0,
      ],
      11 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Select',
        ],
        0,
      ],
      12 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Radio',
        ],
        0,
      ],
      13 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Text',
          'serialize' => '1',
        ],
        0,
      ],
      14 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      15 => [
        [
          'data_type' => 'Int',
          'html_type' => 'Radio',
          'serialize' => '1',
        ],
        0,
      ],
      16 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Text',
        ],
        0,
      ],
      17 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Select',
        ],
        0,
      ],
      18 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Radio',
        ],
        0,
      ],
      19 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Text',
          'serialize' => '1',
        ],
        0,
      ],
      20 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      21 => [
        [
          'data_type' => 'Float',
          'html_type' => 'Radio',
          'serialize' => '1',
        ],
        0,
      ],
      22 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Text',
        ],
        0,
      ],
      23 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Select',
        ],
        0,
      ],
      24 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Radio',
        ],
        0,
      ],
      25 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Text',
          'serialize' => '1',
        ],
        0,
      ],
      26 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      27 => [
        [
          'data_type' => 'Money',
          'html_type' => 'Radio',
          'serialize' => '1',
        ],
        0,
      ],
      28 => [
        [
          'data_type' => 'Memo',
          'html_type' => 'TextArea',
        ],
        0,
      ],
      29 => [
        [
          'data_type' => 'Memo',
          'html_type' => 'RichTextEditor',
        ],
        0,
      ],
      30 => [
        [
          'data_type' => 'Memo',
          'html_type' => 'TextArea',
          'serialize' => '1',
        ],
        0,
      ],
      31 => [
        [
          'data_type' => 'Memo',
          'html_type' => 'RichTextEditor',
          'serialize' => '1',
        ],
        0,
      ],
      32 => [
        [
          'data_type' => 'Date',
          'html_type' => 'Select Date',
        ],
        0,
      ],
      33 => [
        [
          'data_type' => 'Date',
          'html_type' => 'Select Date',
          'serialize' => '1',
        ],
        0,
      ],
      34 => [
        [
          'data_type' => 'Boolean',
          'html_type' => 'Radio',
        ],
        0,
      ],
      35 => [
        [
          'data_type' => 'Boolean',
          'html_type' => 'Radio',
          'serialize' => '1',
        ],
        0,
      ],
      36 => [
        [
          'data_type' => 'StateProvince',
          'html_type' => 'Select',
        ],
        0,
      ],
      37 => [
        [
          'data_type' => 'StateProvince',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      38 => [
        [
          'data_type' => 'Country',
          'html_type' => 'Select',
        ],
        0,
      ],
      39 => [
        [
          'data_type' => 'Country',
          'html_type' => 'Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
      40 => [
        [
          'data_type' => 'File',
          'html_type' => 'File',
        ],
        0,
      ],
      41 => [
        [
          'data_type' => 'File',
          'html_type' => 'File',
          'serialize' => '1',
        ],
        0,
      ],
      42 => [
        [
          'data_type' => 'Link',
          'html_type' => 'Link',
        ],
        0,
      ],
      43 => [
        [
          'data_type' => 'Link',
          'html_type' => 'Link',
          'serialize' => '1',
        ],
        0,
      ],
      44 => [
        [
          'data_type' => 'ContactReference',
          'html_type' => 'Autocomplete-Select',
        ],
        0,
      ],
      45 => [
        [
          'data_type' => 'ContactReference',
          'html_type' => 'Autocomplete-Select',
          'serialize' => '1',
        ],
        CRM_Core_DAO::SERIALIZE_SEPARATOR_BOOKEND,
      ],
    ];
  }

}
