<?php
namespace Civi\API;

/**
 */
class RequestTest extends \CiviUnitTestCase {

  /**
   * @return array
   */
  public static function validEntityActionPairs() {
    $cases = [];
    $cases[] = [
      ['MyEntity', 'MyAction', 3],
      ['MyEntity', 'myaction', 3],
    ];
    $cases[] = [
      ['my+entity', 'MyAction', 3],
      ['MyEntity', 'myaction', 3],
    ];
    $cases[] = [
      ['my entity with under_scores', 'My_Action', 3],
      ['MyEntityWithUnderScores', 'my_action', 3],
    ];
    $cases[] = [
      ['u_f_match', 'get Something', 3],
      ['UFMatch', 'get_something', 3],
    ];
    return $cases;
  }

  /**
   * @dataProvider validEntityActionPairs
   * @param $input
   * @param $expected
   * @throws \CRM_Core_Exception
   */
  public function testCreateRequest_EntityActionMunging($input, $expected) {
    [$inEntity, $inAction, $inVersion] = $input;
    $apiRequest = Request::create($inEntity, $inAction, ['version' => $inVersion]);
    $this->assertEquals($expected, [$apiRequest['entity'], $apiRequest['action'], $apiRequest['version']]);
  }

  /**
   * @return array
   */
  public static function invalidEntityActionPairs() {
    $cases = [];
    $cases[] = ['Not!Valid', 'create', 4];
    $cases[] = ['My+Entity', 'MyAction', 4];
    $cases[] = ['My Entity', 'MyAction', 4];
    $cases[] = ['2MyEntity', 'MyAction', 4];
    $cases[] = ['MyEntity', 'My+Action', 4];
    $cases[] = ['MyEntity', 'My Action', 4];
    $cases[] = ['MyEntity', '2Action', 4];
    // Namespace separators and path segments must not be used to resolve arbitrary classes.
    $cases[] = ['Utils\CoreUtil', 'getApiClass', 4];
    $cases[] = ['Civi\Api4\Utils\CoreUtil', 'getApiClass', 4];
    $cases[] = ['MyEntity', 'getFields\\..\\..\\Get', 4];
    $cases[] = ['MyEntity/Get', 'get', 4];
    return $cases;
  }

  /**
   * @dataProvider invalidEntityActionPairs
   * @param $inEntity
   * @param $inAction
   * @param $inVersion
   * @throws \Civi\API\Exception\NotImplementedException
   */
  public function testCreateRequest_InvalidEntityAction($inEntity, $inAction, $inVersion) {
    $this->expectException(\Civi\API\Exception\NotImplementedException::class);
    Request::create($inEntity, $inAction, ['version' => $inVersion], NULL);
  }

  public function testCreateRequest_ValidApi4EntityAction(): void {
    $apiRequest = Request::create('Contact', 'get', ['version' => 4]);
    $this->assertInstanceOf(\Civi\Api4\Generic\AbstractAction::class, $apiRequest);
  }

  public function testCreateRequest_NonActionStaticMethod(): void {
    $this->expectException(\Civi\API\Exception\NotImplementedException::class);
    Request::create('Contact', 'getInfo', ['version' => 4]);
  }

}
