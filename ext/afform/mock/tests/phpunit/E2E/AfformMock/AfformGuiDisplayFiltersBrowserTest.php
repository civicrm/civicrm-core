<?php

namespace E2E\AfformMock;

use Civi;

/**
 * Display filters written by FormBuilder must read back as written.
 *
 * @group e2e
 */
class AfformGuiDisplayFiltersBrowserTest extends Civi\Test\MinkBase {

  private const EDITOR = 'angular.element(document.querySelector("af-gui-editor")).controller("afGuiEditor")';

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->install(['org.civicrm.afform', 'org.civicrm.afform_admin', 'org.civicrm.search_kit'])
      ->apply();
  }

  public static function getFilters(): array {
    return [
      'list before another filter' => [[['name' => 'tag_id', 'mode' => 'val', 'value' => [1, 2]], ['name' => 'a', 'mode' => 'val', 'value' => 1]]],
      'time' => [[['name' => 'receive_date', 'mode' => 'val', 'value' => '2024-01-01 10:00:00']]],
      'apostrophe after another filter' => [[['name' => 'a', 'mode' => 'val', 'value' => 1], ['name' => 'last_name', 'mode' => 'val', 'value' => "O'Brien"]]],
      'quoted comma and colon' => [[['name' => 'note', 'mode' => 'val', 'value' => 'say "a, b: c"']]],
      'backslash' => [[['name' => 'path', 'mode' => 'val', 'value' => 'c:\\temp'], ['name' => 'x', 'mode' => 'routeParams', 'value' => 'y\\z']]],
      'name with a leading digit' => [[['name' => '1abc', 'mode' => 'routeParams', 'value' => '2x']]],
      'plain' => [[['name' => 'contact_type', 'mode' => 'val', 'value' => 'Individual'], ['name' => 'id', 'mode' => 'routeParams', 'value' => 'cid']]],
    ];
  }

  /**
   * Written filters read back unchanged, and form the object AngularJS evaluates.
   *
   * @dataProvider getFilters
   */
  public function testFiltersReadBack(array $filters): void {
    $session = $this->mink->getSession();
    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $this->visit(Civi::url('backend://civicrm/admin/afform'));
    $this->assertTrue($session->wait(10000, '!!(window.angular && angular.element(document.querySelector(".ng-scope")).injector()?.has("afGui"))'));
    $result = $session->evaluateScript('(() => {
      const injector = angular.element(document.querySelector(".ng-scope")).injector();
      const afGui = injector.get("afGui");
      const filters = ' . json_encode($filters) . ';
      const text = afGui.stringifyDisplayFilters(filters);
      const locals = {routeParams: {}, options: {}};
      filters.forEach((f) => { if (f.mode !== "val") locals[f.mode][f.value] = "from-" + f.mode; });
      let evaluated;
      try { evaluated = injector.get("$parse")(text)(locals); } catch (e) { evaluated = String(e.message).split("\n")[0]; }
      return {readBack: afGui.parseDisplayFilters(text), evaluated};
    })()');
    $this->assertSame(json_encode($filters), json_encode($result['readBack']), 'Read back');
    $expected = [];
    foreach ($filters as $filter) {
      $expected[$filter['name']] = $filter['mode'] === 'val' ? $filter['value'] : 'from-' . $filter['mode'];
    }
    $this->assertSame(json_encode($expected), json_encode($result['evaluated']), 'Evaluated by AngularJS');
  }

  public static function getUnsupportedFilters(): array {
    return [
      'whole object from the placement' => ['options.filters'],
      'fallback value' => ['{id: routeParams.id || options.contact_id}'],
      'condition' => ['{id: routeParams.id ? 1 : 2}'],
      'reference inside a list' => ['{id: [options.contact_id, 1]}'],
      'nested property' => ['{id: options.contact.id}'],
      'all options as one value' => ['{id: options}'],
      'unknown variable' => ['{id: other}'],
      'unknown variable inside a list' => ['{job_type: [$parent.job_type, 1]}'],
      'name taken from a variable' => ['{id: options[placementKey]}'],
      'key taken from a reference' => ['{[options.key]: 1}'],
      'name AngularJS cannot read' => ['{1abc: routeParams.2x}'],
    ];
  }

  /**
   * Opening the search tab or changing the placement keeps an expression the editor cannot represent.
   *
   * @dataProvider getUnsupportedFilters
   */
  public function testUnsupportedFiltersAreKept(string $expression): void {
    $result = $this->openSearchTab($expression);
    $this->assertSame($expression, $result['filters']);
    $this->assertSame($expression, $result['input'], 'Expression can be edited as text');
  }

  public static function getSupportedFilters(): array {
    return [
      'operator inside quotes' => ["{id: routeParams.id, name: 'a || b'}", "{id: routeParams.id, name: 'a || b'}"],
      'reference inside quotes' => ["{name: 'x: options.id, y'}", "{name: 'x: options.id, y'}"],
      'value named like an object method' => ["{name: 'constructor'}", "{name: 'constructor'}"],
      'quoted reference name' => ['{id: routeParams["a-b"]}', "{id: routeParams['a-b']}"],
      'text like a placeholder' => ["{id: routeParams.id, name: '@filter-reference-0@'}", "{id: routeParams.id, name: '@filter-reference-0@'}"],
      'list for an autocomplete' => ['{id: [1, 2]}', '{id: [1,2]}'],
      'number with exponent' => ['{id: 1e+0}', '{id: 1}'],
      'repeated key' => ['{id: routeParams.a, id: routeParams.b}', '{id: routeParams.b}'],
    ];
  }

  /**
   * @dataProvider getSupportedFilters
   */
  public function testSupportedFiltersAreNotEditedAsText(string $expression, string $expected): void {
    $result = $this->openSearchTab($expression);
    $this->assertSame($expected, $result['filters']);
    $this->assertNull($result['input']);
  }

  /**
   * A list is shown completely in a multi-select.
   */
  public function testListIsEditedInMultiSelect(): void {
    $expression = "{job_type: ['contact_import','contribution_import'], id: 1}";
    $result = $this->openSearchTab($expression);
    $this->assertNull($result['input']);
    $selected = "CRM.$('af-gui-search input[af-gui-field-value]').first()";
    $session = $this->mink->getSession();
    $this->assertTrue($session->wait(10000, "!!$selected.data('select2')"));
    $this->assertSame(['contact_import', 'contribution_import'], $session->evaluateScript("$selected.select2('val')"));
    $session->executeScript("$selected.select2('val', ['contribution_import'], true)");
    $this->assertTrue($session->wait(5000, "!$selected.select2('val').includes('contact_import')"));
    $this->assertSame('{job_type: ["contribution_import"], id: 1}', $session->evaluateScript('Object.values(' . self::EDITOR . '.searchDisplays)[0].element.filters'));
  }

  public static function getFiltersWithoutWidget(): array {
    return [
      'list for a text field' => ['{name: [1,2]}'],
      'operator' => ['{id: {IN: [1,2]}}'],
    ];
  }

  /**
   * @dataProvider getFiltersWithoutWidget
   */
  public function testFiltersWithoutWidgetAreEditedAsText(string $expression): void {
    $result = $this->openSearchTab($expression);
    $this->assertNotNull($result['input']);
    $this->assertSame($result['filters'], $result['input']);
    $this->assertStringContainsString('[1,2]', $result['filters']);
  }

  /**
   * Fields of a filter expression cannot be added to the form a second time.
   */
  public function testExpressionFieldsAreInUse(): void {
    $this->openSearchTab('{id: options.id || 1}');
    $inUse = "angular.element(document.querySelector('af-gui-search')).controller('afGuiSearch').fieldInUse";
    $session = $this->mink->getSession();
    $this->assertTrue($session->evaluateScript("$inUse('id')"));
    $this->assertFalse($session->evaluateScript("$inUse('start_date')"));
  }

  public static function getPlacementChanges(): array {
    return [
      'filter missing' => ['{id: other}', ['contact_summary_tab'], TRUE],
      'filter present' => ['{created_id: options.contact_id, id: other}', ['contact_summary_tab'], FALSE],
      'filter can be bypassed' => ['{created_id: routeParams.id || options.contact_id}', ['contact_summary_tab'], TRUE],
      'filter only in a condition' => ["{job_type: options.contact_id ? 'contact_import' : 'event_import'}", ['contact_summary_tab'], TRUE],
      'filter only in one branch' => ['{created_id: other ? 1 : options.contact_id}', ['contact_summary_tab'], TRUE],
      'filter only in quotes' => ["{id: other, name: 'options.contact_id'}", ['contact_summary_tab'], TRUE],
      'filter obsolete' => ['{id: options.contact_id || 1}', [], TRUE],
      'no placement entity' => ['{id: other}', [], FALSE],
      'filter added automatically' => ['{id: 1}', ['contact_summary_tab'], FALSE],
    ];
  }

  /**
   * An expression that cannot be adapted to the new placement triggers a warning.
   *
   * @dataProvider getPlacementChanges
   */
  public function testWarnsAboutPlacementMismatch(string $expression, array $placement, bool $warns): void {
    $result = $this->openSearchTab($expression, $placement);
    $this->assertCount($warns ? 1 : 0, $result['warnings']);
    $this->assertStringNotContainsString('<b>', implode('', $result['warnings']));
  }

  /**
   * Put a filter expression on a search form, change its placement and open its search tab.
   */
  private function openSearchTab(string $expression, array $placement = []): array {
    $session = $this->mink->getSession();
    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $this->visit(Civi::url('backend://civicrm/admin/afform#/edit/afsearchAllImports'));
    $editor = self::EDITOR;
    $this->assertTrue($session->wait(20000, "!!(window.angular && document.querySelector('af-gui-editor') && Object.keys($editor?.searchDisplays || {}).length)"));
    $session->executeScript("(() => {
      const editor = $editor;
      const scope = angular.element(document.querySelector('af-gui-editor')).scope();
      scope.\$apply(() => {
        Object.values(editor.searchDisplays)[0].element.filters = " . json_encode($expression) . ";
        editor.afform.placement = " . json_encode($placement) . ";
        window.filterWarnings = [];
        Object.values(editor.searchDisplays)[0].settings.label = '<b>Label</b>';
        const alert = CRM.alert;
        CRM.alert = (...args) => { if (args[2] === 'warning') window.filterWarnings.push(args[0]); return alert(...args); };
        editor.onChangePlacement();
        editor.selectEntity(Object.keys(editor.searchDisplays)[0]);
      });
    })()");
    $this->assertTrue($session->wait(10000, '!!document.querySelector("af-gui-search fieldset")'));
    return $session->evaluateScript("(() => ({
      filters: Object.values($editor.searchDisplays)[0].element.filters,
      input: document.querySelector('af-gui-search input[ng-model=\"\$ctrl.display.element.filters\"]')?.value ?? null,
      warnings: window.filterWarnings,
    }))()");
  }

}
