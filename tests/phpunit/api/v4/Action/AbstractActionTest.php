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
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

namespace api\v4\Action;

use api\v4\Api4TestBase;
use Civi\Api4\Event\Subscriber\ValidateFieldsSubscriber;
use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use Civi\Api4\Provider\ActionObjectProvider;
use Civi\Api4\Result\ReplaceResult;

/**
 * @group headless
 */
class AbstractActionTest extends Api4TestBase {

  protected function createExample(): AbstractAction {
    return new class('Example', 'gogo') extends AbstractAction {

      /**
       * @var bool
       */
      protected $simpleBool;

      /**
       * @var bool
       */
      protected $magicBool;

      /**
       * @var float
       */
      protected $simpleFloat;

      /**
       * @var float
       */
      protected $magicFloat;

      /**
       * @var int
       */
      protected $simpleInt;

      /**
       * @var int
       */
      protected $magicInt;

      /**
       * @var bool|array
       */
      protected $magicBoolOrArray;

      /**
       * @var bool|array|'*'
       */
      protected $magicBoolOrArrayOrWildcard;

      public function setSimpleBool(bool $simpleBool) {
        $this->simpleBool = $simpleBool;
        return $this;
      }

      public function setSimpleFloat(float $simpleFloat) {
        $this->simpleFloat = $simpleFloat;
        return $this;
      }

      public function setSimpleInt(int $simpleInt) {
        $this->simpleInt = $simpleInt;
        return $this;
      }

      public function _run(Result $result) {
      }

    };
  }

  public static function getCastingExamples(): array {
    $exs = [];

    $exs['bool'] = [
      ['simpleBool', 'magicBool'],
      [
        // Each item is an example: [$inputValue, $expectValue]
        [0, FALSE],
        ['0', FALSE],
        [1, TRUE],
        ['1', TRUE],
      ],
    ];

    $exs['boolOrArray'] = [
      ['magicBoolOrArray', 'magicBoolOrArrayOrWildcard'],
      [
        // Each item is an example: [$inputValue, $expectValue]
        [0, FALSE],
        ['0', FALSE],
        [1, TRUE],
        ['1', TRUE],
        [TRUE, TRUE],
        [['id', 'label'], ['id', 'label']],
        ['label', 'label'],
        ['*', '*'],
      ],
    ];

    $exs['float'] = [
      ['simpleFloat', 'magicFloat'],
      [
        // Each item is an example: [$inputValue, $expectValue]
        [0, 0.0],
        ['0', 0.0],
        [100, 100.0],
        ['200', 200.0],
        [300.5, 300.5],
        ['400.6', 400.6],
      ],
    ];

    $exs['int'] = [
      ['simpleInt', 'magicInt'],
      [
        // Each item is an example: [$inputValue, $expectValue]
        [0, 0],
        ['0', 0],
        [100, 100],
        ['200', 200],
      ],
    ];

    // Magic fields are nullable. Not saying that's good or bad. It just is.
    $exs['null'] = [
      ['magicBool', 'magicFloat', 'magicInt'],
      [[NULL, NULL]],
    ];

    return $exs;
  }

  /**
   * When you set a property on an APIv4 action, it should apply some type-casting rules -- even
   * if the property has magic methods.
   *
   * @param string[] $fields
   *   Name of a PHP properties to test. (See `createExample()` object.)
   * @param array $conversions
   *   List of inputs and their expected outputs.
   *   Ex: [[1, TRUE], ['1', TRUE]]
   * @dataProvider getCastingExamples
   * @see \Civi\Api4\Utils\ReflectionUtils::castTypeSoftly()
   */
  public function testCasting(array $fields, array $conversions): void {
    $this->assertTrue(!empty($fields) && !empty($conversions));
    foreach ($fields as $field) {
      foreach ($conversions as $conversion) {
        [$inputValue, $expectValue] = $conversion;
        $desc = sprintf("For field %s, casting should convert %s to %s", $field, json_encode($inputValue), json_encode($expectValue));
        $setter = 'set' . ucfirst($field);
        $getter = 'get' . ucfirst($field);

        $request = $this->createExample();
        call_user_func([$request, $setter], $inputValue);
        $actualValue = call_user_func([$request, $getter]);
        $this->assertEquals(gettype($actualValue), gettype($expectValue), "$desc");
        $this->assertTrue($actualValue === $expectValue, $desc);
      }
    }
  }

  /**
   * The type of a param is read from its `@var` annotation, with the native type as fallback.
   */
  public function testParamTypeIsReadFromNativeTypeOrDocblock(): void {
    $action = new class('Example', 'gogo') extends AbstractAction {

      /**
       * @var bool
       */
      protected $docblockType;

      /**
       * No annotation here.
       */
      protected ?bool $nativeType = NULL;

      /**
       * @var bool|null
       */
      protected ?bool $bothTypes = NULL;

      public function _run(Result $result) {
      }

    };

    $this->assertSame(['bool'], $action->getParamInfo('docblockType')['type']);
    $this->assertSame(['bool'], $action->getParamInfo('bothTypes')['type']);
    $this->assertSame(['bool'], $action->getParamInfo('nativeType')['type']);

    // The same goes for the rules that validate and cast the input.
    $rules = $action->getParamRules();
    $this->assertSame(['bool'], $rules['docblockType']['type']);
    $this->assertSame(['bool'], $rules['bothTypes']['type']);
    $this->assertSame(['bool'], $rules['nativeType']['type']);

    // `null` is not reported as a type, but it is a valid value of a nullable param.
    $this->assertNull($action->getNativeType());
    $this->assertTrue(ValidateFieldsSubscriber::checkType(NULL, $rules['nativeType']['type']));
    $this->assertTrue(ValidateFieldsSubscriber::checkType(TRUE, $rules['nativeType']['type']));
    $this->assertFalse(ValidateFieldsSubscriber::checkType('hello', $rules['nativeType']['type']));
  }

  public function testResultClassIsReadFromNativeReturnType(): void {
    $action = new class('Example', 'gogo') extends AbstractAction {

      public function execute(): ReplaceResult {
        return parent::execute();
      }

      public function _run(Result $result) {
      }

    };
    $this->assertInstanceOf(ReplaceResult::class, (new ActionObjectProvider())->invoke($action));
  }

  public static function typedArrayExamples(): array {
    return [
      // [$value, $types, $isValid]
      [[], ['string[]'], TRUE],
      [['x' => 'a', 'y' => 'b'], ['string[]'], TRUE],
      [['a', 1], ['string[]'], FALSE],
      [['a', NULL], ['string[]'], FALSE],
      [[new \stdClass()], ['string[]'], FALSE],
      ['a', ['string[]'], FALSE],
      ['a', ['string[]', 'string'], TRUE],
      [NULL, ['string[]'], TRUE],
      [[1, '2'], ['int[]'], TRUE],
      [[1, 'b'], ['int[]', 'array'], TRUE],
      [[1, 'b', NULL], ['mixed[]'], TRUE],
      [[['a'], ['b', 'c']], ['string[][]'], TRUE],
      [['a'], ['string[][]'], FALSE],
    ];
  }

  /**
   * @dataProvider typedArrayExamples
   */
  public function testTypedArray(mixed $value, array $types, bool $isValid): void {
    $this->assertSame($isValid, ValidateFieldsSubscriber::checkType($value, $types));
  }

}
