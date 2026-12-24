<?php
namespace Civi\Afform;

use Civi\Expression\Expression;
use Civi\Test\HeadlessInterface;
use Civi\Test\Invasive;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class FormDataModelTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  /**
   * Civi\Test has many helpers, like install(), uninstall(), sql(), and sqlFile().
   *
   * See: https://github.com/civicrm/org.civicrm.testapalooza/blob/master/civi-test.md
   *
   * @throws \CRM_Extension_Exception_ParseException
   */
  public function setUpHeadless() {
    return \Civi\Test::headless()->installMe(__DIR__)->apply();
  }

  public static function getEntityExamples() {
    $cases = [];

    $cases[] = [
      'html' => 'Hello world',
      'entities' => [],
    ];

    $cases[] = [
      'html' => '<div/>',
      'entities' => [],
    ];

    $cases[] = [
      'html' => '<div>Hello world</div>',
      'entities' => [],
    ];

    $cases[] = [
      'html' => '<af-form><af-entity type="Foo" name="foobar"/><div af-fieldset="foobar" af-repeat><af-field name="propA" /><span><p><af-field name="propB" defn="{title: \'Whiz\'}" /></p></span></div></af-form>',
      'entities' => [
        'foobar' => [
          'type' => 'Foo',
          'name' => 'foobar',
          'fields' => [
            'propA' => ['name' => 'propA'],
            'propB' => ['name' => 'propB', 'defn' => ['title' => 'Whiz']],
          ],
          'joins' => [],
          'security' => 'RBAC',
          'actions' => ['create' => 1, 'update' => 1],
          'min' => 0,
          'max' => NULL,
          'af-repeat' => TRUE,
        ],
      ],
    ];

    $cases[] = [
      'html' => '<af-form><div><af-entity type="Foo" name="foobar"/><af-entity name="whiz_bang" type="Whiz" /></div></af-form>',
      'entities' => [
        'foobar' => [
          'type' => 'Foo',
          'name' => 'foobar',
          'fields' => [],
          'joins' => [],
          'security' => 'RBAC',
          'actions' => ['create' => 1, 'update' => 1],
          'min' => 1,
          'max' => 1,
          'af-repeat' => FALSE,
        ],
        'whiz_bang' => [
          'type' => 'Whiz',
          'name' => 'whiz_bang',
          'fields' => [],
          'joins' => [],
          'security' => 'RBAC',
          'actions' => ['create' => 1, 'update' => 1],
          'min' => 1,
          'max' => 1,
          'af-repeat' => FALSE,
        ],
      ],
    ];

    $cases[] = [
      'html' => '<af-form><div><af-entity type="Foo" name="foobar" security="FBAC" actions="{create: false, update: true}"/><div af-fieldset="foobar" af-repeat min="1" max="2"></div></div></af-form>',
      'entities' => [
        'foobar' => [
          'type' => 'Foo',
          'name' => 'foobar',
          'fields' => [],
          'joins' => [],
          'security' => 'FBAC',
          'actions' => ['create' => FALSE, 'update' => TRUE],
          'min' => 1,
          'max' => 2,
          'af-repeat' => TRUE,
        ],
      ],
    ];

    return $cases;
  }

  /**
   * @param $html
   * @param $expectEntities
   * @dataProvider getEntityExamples
   */
  public function testGetEntities($html, $expectEntities): void {
    $expectEntities['extra'] = [
      'type' => NULL,
      'fields' => [],
    ];
    $parser = new \CRM_Afform_ArrayHtml();
    $fdm = new FormDataModel($parser->convertHtmlToArray($html));
    $this->assertEquals($expectEntities, $fdm->getEntities());
  }

  public function testParseConditionalExpression(): void {
    $original = [
      ['[Individual1.0.first_name]', '=', 'John'],
      ['[Individual1.0.last_name]', '=', 'Coltrane'],
      ['[Individual1.0.external_identifier]', '=', '123'],
    ];

    $canonicalExpression = \htmlentities(\json_encode($original));
    $parsed = Invasive::get([Expression::parse($canonicalExpression), 'expression']);

    $this->assertSame($original, $parsed, 'Canonical expression parsing returns original');

    // try deriving this with php ;)
    $angularJsExpression = '([[&quot;Individual1[0][fields][first_name]&quot;,&quot;=&quot;,&quot;\&quot;John\&quot;&quot;],[&quot;Individual1[0][fields][last_name]&quot;,&quot;=&quot;,&quot;\&quot;Coltrane\&quot;&quot;],[&quot;Individual1[0][fields][external_identifier]&quot;,&quot;=&quot;,&quot;\&quot;123\&quot;&quot;]])';

    $parsed = Invasive::get([Expression::parse($angularJsExpression), 'expression']);
    $this->assertSame($original, $parsed, 'AngularJS expression parsing returns original');
  }

  public function testGetSearchDisplay(): void {
    $html = '<af-form>'
      . '<div af-fieldset="">'
      . '<af-field name="state_province_id" />'
      . '<crm-search-display-table search-name="My_Search" display-name=""></crm-search-display-table>'
      . '</div>'
      . '<div af-fieldset="">'
      . '<af-field name="country_id" />'
      . '<crm-search-display-table search-name="My_Search" display-name="Table_1"></crm-search-display-table>'
      . '</div>'
      . '</af-form>';
    $parser = new \CRM_Afform_ArrayHtml();
    $fdm = new FormDataModel($parser->convertHtmlToArray($html));

    $unnamed = $fdm->getSearchDisplay('My_Search');
    $this->assertSame('My_Search', $unnamed['searchName']);
    $this->assertArrayHasKey('state_province_id', $unnamed['fields']);

    $named = $fdm->getSearchDisplay('My_Search.Table_1');
    $this->assertSame('My_Search', $named['searchName']);
    $this->assertArrayHasKey('country_id', $named['fields']);
  }

  /**
   * afGuiEditor can pass layout arrays with parsed JSON attributes, unparsed JSON attributes
   * or unparsed old-format angularjsish attributes.
   * Handle all gracefully.
   */
  public function testParseAttributesAsNeeded(): void {
    $layout = [
      [
        '#tag' => 'af-form',
        'ctrl' => 'afform',
        '#children' => [
          [
            '#tag' => 'af-entity',
            'type' => 'Individual',
            'name' => 'Individual1',
          ],
          [
            '#tag' => 'fieldset',
            'af-fieldset' => 'Individual1',
            'class' => 'af-container',
            'af-title' => 'Individual 1',
            '#children' => [
              [
                '#tag' => 'af-field',
                'name' => 'first_name',
                'af-if' => '[["[Individual1.0.display_name]","=","abc"]]',
              ],
              [
                '#tag' => 'af-field',
                'name' => 'last_name',
                'af-if' => [['[Individual1.0.display_name]', '=', 'abc']],
              ],
              [
                '#tag' => 'af-field',
                'name' => 'middle_name',
                'af-if' => '([["Individual1[0][fields][display_name]", "=", "\"abc\""]])',
              ],
            ],
          ],
        ],
      ],
    ];

    $fdm = new FormDataModel($layout);
    $individual = $fdm->getEntity('Individual1');

    $expected = [['[Individual1.0.display_name]', '=', 'abc']];
    $this->assertSame(Invasive::get([$individual['fields']['first_name']['af-if'], 'expression']), $expected);
    $this->assertSame(Invasive::get([$individual['fields']['last_name']['af-if'], 'expression']), $expected);
    $this->assertSame(Invasive::get([$individual['fields']['middle_name']['af-if'], 'expression']), $expected);
  }

}
