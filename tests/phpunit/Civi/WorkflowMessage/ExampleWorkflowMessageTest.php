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

namespace Civi\WorkflowMessage;

use Civi\Api4\MessageTemplate;
use Civi\Test\Invasive;

/**
 * Test the WorkflowMessage class
 *
 * @group headless
 * @group msgtpl
 */
class ExampleWorkflowMessageTest extends \CiviUnitTestCase {

  protected function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  /**
   * @return \Civi\WorkflowMessage\WorkflowMessageInterface
   */
  protected static function createExample() {
    return new class() extends GenericWorkflowMessage {

      const WORKFLOW = 'my_example_wf';

      /**
       * Use this to provide interop with old-style `groupName`.
       * @deprecated
       */
      const GROUP = 'msg_old_style_grp';

      /**
       * @var string
       * @scope tplParams as my_public_string
       */
      public $myPublicString;

      /**
       * @var int
       * @scope tplParams as my_int
       */
      protected $myProtectedInt;

      /**
       * @var string[]
       */
      protected $implicitStringArray;

      /**
       * @var string[]
       * @dataType Text
       * @serialize COMMA
       */
      protected $explicitStringArray;

      /**
       * @var int
       * @scope tplParams as some.deep.thing
       * @required
       */
      protected $deepValue;

      protected function exportExtraTplParams(array &$export): void {
        $export['some_extra_tpl_stuff'] = 100;
      }

    };
  }

  public function testValidateFail(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();
    $ex->import('modelProps', [
      'myPublicString' => 'ok',
      'implicitStringArray' => 'single',
      'myProtectedInt' => 'two',
      'deepValue' => NULL,
    ]);
    $errors = $ex->validate();
    $expected = [];
    $expected[] = ['severity' => 'error', 'fields' => ['contactId', 'contact'], 'name' => 'missingContact', 'message' => 'Message template requires one of these fields (contactId, contact)'];
    $expected[] = ['severity' => 'error', 'fields' => ['implicitStringArray'], 'name' => 'wrong_type', 'message' => 'Field should have type string[].'];
    $expected[] = ['severity' => 'error', 'fields' => ['myProtectedInt'], 'name' => 'wrong_type', 'message' => 'Field should have type int.'];
    $expected[] = ['severity' => 'error', 'fields' => ['deepValue'], 'name' => 'wrong_type', 'message' => 'Field should have type int.'];
    $expected[] = ['severity' => 'error', 'fields' => ['deepValue'], 'name' => 'required', 'message' => 'Missing required field deepValue.'];

    $cmp = function($a, $b) {
      if ($v = strnatcmp($a['message'], $b['message'])) {
        return $v;
      }
      return strnatcmp(implode(',', $a['fields']), implode(',', $b['fields']));
    };
    usort($errors, $cmp);
    usort($expected, $cmp);
    $this->assertEquals($expected, $errors);
  }

  public function testValidatePass(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();
    $ex->import('modelProps', [
      'contactID' => $this->individualCreate(),
      'myPublicString' => 'ok',
      'implicitStringArray' => ['single'],
      'myProtectedInt' => 2,
      'deepValue' => 34,
    ]);
    $errors = $ex->validate();
    $expected = [];
    $this->assertEquals($expected, $errors);
  }

  /**
   * Assert that "getFields()" provides metadata from properties/docblocks.
   */
  public function testGetFields(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();
    $fields = $ex->getFields();
    /** @var \Civi\WorkflowMessage\FieldSpec $field */

    $field = $fields['myPublicString'];
    $this->assertEquals(['string'], $field->getType());
    $this->assertSame('String', $field->getDataType());
    $this->assertNull($field->getSerialize());

    $field = $fields['implicitStringArray'];
    $this->assertEquals(['string[]'], $field->getType());
    $this->assertSame('Blob', $field->getDataType());
    $this->assertSame(\CRM_Core_DAO::SERIALIZE_JSON, $field->getSerialize());

    $field = $fields['explicitStringArray'];
    $this->assertEquals(['string[]'], $field->getType());
    $this->assertSame('Text', $field->getDataType());
    $this->assertSame(\CRM_Core_DAO::SERIALIZE_COMMA, $field->getSerialize());

    $field = $fields['myProtectedInt'];
    $this->assertEquals(['int'], $field->getType());
    $this->assertSame('Integer', $field->getDataType());
    $this->assertNull($field->getSerialize());
  }

  /**
   * Assert that "getFields()" supports native types, with or without a docblock.
   */
  public function testGetFieldsWithNativeTypes(): void {
    $ex = new class() extends GenericWorkflowMessage {

      const WORKFLOW = 'my_native_wf';

      protected ?string $optional = NULL;

      /**
       * @required
       */
      protected ?string $required = NULL;

      /**
       * @var int|null
       * @required
       */
      protected ?int $requiredWithVar = NULL;

      protected ?float $float = NULL;

      protected mixed $mixed = NULL;

      protected ?\DateTimeInterface $date = NULL;

    };
    $fields = $ex->getFields();

    $expected = [
      // $name => [$type, $dataType, $isRequired]
      'optional' => [['string'], 'String', FALSE],
      'required' => [['string'], 'String', TRUE],
      'requiredWithVar' => [['int'], 'Integer', TRUE],
      'float' => [['float'], 'Float', FALSE],
      'mixed' => [['mixed'], NULL, NULL],
      'date' => [['DateTimeInterface'], NULL, FALSE],
    ];
    foreach ($expected as $name => [$type, $dataType, $isRequired]) {
      $this->assertSame($type, $fields[$name]->getType(), $name);
      $this->assertSame($dataType, $fields[$name]->getDataType(), $name);
      $this->assertSame($isRequired, $fields[$name]->isRequired(), $name);
    }
  }

  /**
   * Assert that getters/setters work on class fields.
   */
  public function testGetSetClassFields(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();

    $ex->setmyProtectedInt(5);
    $this->assertSame(5, $ex->getmyProtectedInt());
    $this->assertSame(5, Invasive::get([$ex, 'myProtectedInt']));

    $ex->setMyPublicString('hello');
    $this->assertSame('hello', $ex->getMyPublicString());
    $this->assertSame('hello', $ex->myPublicString);
  }

  /**
   * Assert that import()/export() work on standard fields.
   */
  public function testImportExportStandardField(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();

    $ex->import('tplParams', [
      'my_public_string' => 'hello world',
      'my_int' => 10,
      'some' => ['deep' => ['thing' => 20]],
    ]);

    $this->assertSame('hello world', $ex->getMyPublicString());
    $this->assertSame(10, $ex->getMyProtectedInt());
    $this->assertSame(20, $ex->getDeepValue());

    $ex->myPublicString .= ' and stuff';
    $ex->setDeepValue(22);

    $tpl = $ex->export('tplParams');
    $this->assertSame('hello world and stuff', $tpl['my_public_string']);
    $this->assertSame(10, $tpl['my_int']);
    $this->assertSame(22, $tpl['some']['deep']['thing']);
    $this->assertSame(100, $tpl['some_extra_tpl_stuff']);

    $envelope = $ex->export('envelope');
    $this->assertSame('my_example_wf', $envelope['workflow']);
    $this->assertSame('msg_old_style_grp', $envelope['groupName']);
  }

  /**
   * Assert that unrecognized fields are preserved in the round-trip from import=>export.
   */
  public function testImportExportExtraField(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();

    $ex->import('tplParams', [
      'my.st!er_y' => ['is not mentioned anywhere'],
    ]);

    $tpl = $ex->export('tplParams');
    $this->assertEquals(['is not mentioned anywhere'], $tpl['my.st!er_y']);
  }

  /**
   * Assert that
   */
  public function testImportExportUnmappedField(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = static::createExample();

    $ex->import('tplParams', [
      'implicitStringArray' => ['is not mapped between class and tpl'],
    ]);

    $this->assertNull($ex->getimplicitStringArray());
    $ex->setimplicitStringArray(['this is the real class field']);

    $tpl = $ex->export('tplParams');
    $this->assertEquals(['is not mapped between class and tpl'], $tpl['implicitStringArray']);

    $classData = $ex->export('modelProps');
    $this->assertEquals(['this is the real class field'], $classData['implicitStringArray']);
  }

  /**
   * Create an impromptu instance of `WorkflowMessage` for a new/unknown workflow.
   */
  public function testImpromptuImportExport(): void {
    /** @var \Civi\WorkflowMessage\WorkflowMessageInterface $ex */
    $ex = WorkflowMessage::create('some_impromptu_wf', [
      'envelope' => ['from' => 'foo@example.com'],
      'tokenContext' => ['contactId' => 123],
      'tplParams' => [
        'myImpromputInt' => 456,
        'impromptu_smarty_data' => ['is not mentioned anywhere'],
      ],
    ]);
    $this->assertTrue($ex instanceof GenericWorkflowMessage);

    $tpl = $ex->export('tplParams');
    $this->assertSame(456, $tpl['myImpromputInt']);
    $this->assertEquals(['is not mentioned anywhere'], $tpl['impromptu_smarty_data']);
    $this->assertTrue(!isset($tpl['workflow']));

    $envelope = $ex->export('envelope');
    $this->assertSame('some_impromptu_wf', $envelope['workflow']);
    $this->assertSame('foo@example.com', $envelope['from']);
    $this->assertTrue(!isset($envelope['myProtectedInt']));

    $tokenCtx = $ex->export('tokenContext');
    $this->assertSame(123, $tokenCtx['contactId']);
    $this->assertTrue(!isset($envelope['myProtectedInt']));
  }

  public function testExampleRender(): void {
    $hookCount = 0;
    $rand = rand(0, 1000);
    $cid = $this->individualCreate(['first_name' => 'Foo', 'last_name' => 'Bar' . $rand, 'prefix_id' => NULL, 'suffix_id' => NULL]);
    /** @var \Civi\WorkflowMessage\GenericWorkflowMessage $ex */
    $ex = $this->createExample()->setContactID($cid);
    \Civi::dispatcher()->addListener('hook_civicrm_alterMailParams', function($e) use (&$hookCount) {
      $hookCount++;
      $this->assertSame('my_example_wf', $e->params['workflow'], 'ExampleWorkflow::WORKFLOW should propagate to params[workflow]');
    });
    $this->assertSame(0, $hookCount);
    $rendered = $ex->renderTemplate([
      'messageTemplate' => [
        'msg_subject' => 'Hello {contact.display_name}',
      ],
    ]);
    $this->assertSame(1, $hookCount);
    $this->assertEquals('Hello Foo Bar' . $rand, $rendered['subject']);
  }

  public function testImpromptuRender(): void {
    $hookCount = 0;
    $rand = rand(0, 1000);
    $cid = $this->individualCreate(['first_name' => 'Foo', 'last_name' => 'Bar' . $rand, 'prefix_id' => NULL, 'suffix_id' => NULL]);
    /** @var \Civi\WorkflowMessage\GenericWorkflowMessage $ex */
    $ex = WorkflowMessage::create('some_impromptu_wf', [
      'tokenContext' => ['contactId' => $cid],
    ]);
    \Civi::dispatcher()->addListener('hook_civicrm_alterMailParams', function($e) use (&$hookCount) {
      $hookCount++;
      $this->assertSame('some_impromptu_wf', $e->params['workflow'], 'Adhoc name should propagate to params[workflow]');
    });
    $this->assertSame(0, $hookCount);
    $rendered = $ex->renderTemplate([
      'messageTemplate' => [
        'msg_subject' => 'Hello {contact.display_name}',
      ],
    ]);
    $this->assertSame(1, $hookCount);
    $this->assertEquals('Hello Foo Bar' . $rand, $rendered['subject']);
  }

  /**
   * Test a stored template renders template values assigned via 'tplParams'.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderStoredTemplate(): void {
    $hookCount = 0;
    $cid = $this->individualCreate(['first_name' => 'Foo', 'last_name' => 'Bar', 'prefix_id' => NULL, 'suffix_id' => NULL]);
    MessageTemplate::create()->setValues([
      'workflow_name' => 'temporary',
      'msg_subject' => '{contact.first_name} {contact.last_name}',
      'msg_text' => 'Thank you for signing {$petitionTitle}',
      'msg_html' => 'Thank you for signing {$petitionTitle}',
      'is_default' => TRUE,
    ])->execute();
    /** @var \Civi\WorkflowMessage\GenericWorkflowMessage $example */
    $example = WorkflowMessage::create('temporary', [
      'tokenContext' => ['contactId' => $cid],
      'tplParams' => [
        'greeting' => 'Greetings yo',
        'petition' => ['title' => 'The Fake Petition'],
        'petitionTitle' => 'The Fake Petition',
        'survey_id' => NULL,
      ],
    ]);

    \Civi::dispatcher()->addListener('hook_civicrm_alterMailParams', function($e) use (&$hookCount) {
      $hookCount++;
      $this->assertSame('temporary', $e->params['workflow']);
    });
    $this->assertSame(0, $hookCount);
    $rendered = $example->renderTemplate();
    $this->assertSame(1, $hookCount);
    $this->assertStringContainsString('Foo Bar', $rendered['subject']);
    $this->assertStringContainsString('Thank you for signing The Fake Petition', $rendered['html']);
    $this->assertStringContainsString('Thank you for signing The Fake Petition', $rendered['text']);
  }

  //public function testImpromptuTokens(): void {
  //  /** @var \Civi\WorkflowMessage\GenericWorkflowMessage $ex */
  //  $ex = WorkflowMessage::create('some_impromptu_wf', [
  //    'envelope' => [
  //      'contactId' => 123,
  //    ],
  //  ]);
  //  $tokens = $ex->getTokens();
  //  $this->assertEquals('First ZZName', $tokens['contact.first_name']['label']);
  //}

}
