<?php

namespace E2E\SearchKit;

use Civi;
use Civi\Api4\SavedSearch;

/**
 * A sort on a column alias with a suffix, when the column changes in the SearchKit editor.
 *
 * @group e2e
 */
class AliasSortSuffixBrowserTest extends Civi\Test\MinkBase {

  use Civi\Test\Api4TestTrait;

  private const SELECT = ['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'gender_id', 'gender_id:label'];

  private const ORDER_BY = ['n:label' => 'DESC', 'gender_id:label' => 'ASC', 'id' => 'ASC'];

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->install(['org.civicrm.search_kit'])
      ->apply();
  }

  public function testRenamingAnAliasCarriesItsSuffixedSort(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS total', 'gender_id', 'gender_id:label']);
    $this->assertSame(['total:label' => 'DESC', 'gender_id:label' => 'ASC', 'id' => 'ASC'], $orderBy);
  }

  public function testRemovingAColumnDropsItsSuffixedSort(): void {
    $orderBy = $this->saveWithSelect(['id', 'gender_id', 'gender_id:label']);
    $this->assertSame(['gender_id:label' => 'ASC', 'id' => 'ASC'], $orderBy);
  }

  public function testASuffixedColumnKeepsItsSortWhenItsFieldGoes(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'prefix_id', 'gender_id:label']);
    $this->assertSame(['n:label' => 'DESC', 'gender_id:label' => 'ASC', 'id' => 'ASC'], $orderBy);
  }

  public function testReplacingASuffixedColumnKeepsTheSortsOfItsSelectedField(): void {
    $sorts = ['gender_id' => 'ASC', 'gender_id:name' => 'DESC', 'id' => 'ASC'];
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'gender_id', 'prefix_id:label'], $sorts);
    $this->assertSame($sorts, $orderBy);
  }

  public function testReplacingAFieldBesideItsSuffixedColumnMovesOnlyItsOwnSort(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'prefix_id', 'gender_id:label'], ['gender_id' => 'ASC', 'gender_id:label' => 'DESC']);
    $this->assertSame(['prefix_id' => 'ASC', 'gender_id:label' => 'DESC'], $orderBy);
  }

  public function testReplacingAFieldDropsTheSortsOnItsOtherSuffixes(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'display_name', 'prefix_id'], ['gender_id:label' => 'ASC', 'gender_id:name' => 'DESC', 'id' => 'ASC']);
    $this->assertSame(['prefix_id' => 'ASC', 'id' => 'ASC'], $orderBy);
  }

  public function testAggregatingAFieldCarriesItsSuffixedSort(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS GROUP_CONCAT_gender_id', 'prefix_id'], ['gender_id:label' => 'ASC', 'id' => 'ASC'], ['id', 'gender_id', 'prefix_id']);
    $this->assertSame(['GROUP_CONCAT_gender_id:label' => 'ASC', 'id' => 'ASC'], $orderBy);
  }

  public function testAliasingAFieldBesideItsSuffixedColumnMovesOnlyItsOwnSort(): void {
    $orderBy = $this->saveWithSelect(['id', 'GROUP_CONCAT(DISTINCT gender_id) AS n', 'gender_id AS sex', 'gender_id:label'], ['gender_id' => 'ASC', 'gender_id:label' => 'DESC']);
    $this->assertSame(['sex' => 'ASC', 'gender_id:label' => 'DESC'], $orderBy);
  }

  /**
   * Changes the select of a saved search in the editor, saves, and returns the stored orderBy.
   */
  private function saveWithSelect(array $select, array $orderBy = self::ORDER_BY, array $initialSelect = self::SELECT): array {
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'label' => 'Alias Sort Suffix',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => $initialSelect,
        'groupBy' => ['id'],
        'orderBy' => $orderBy,
        'where' => [],
      ],
    ]);
    $session = $this->mink->getSession();
    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $this->visit(Civi::url('backend://civicrm/admin/search#/edit/' . $savedSearch['id']));
    $this->assertTrue($session->wait(10000, '!!document.querySelector("#crm-saved-search-label")'), 'Editor');

    // The same assignment the select controls make
    $session->executeScript('(function(select) {
      const el = angular.element(document.querySelector("#crm-saved-search-label"));
      el.scope().$apply(() => { el.controller("crmSearchAdmin").savedSearch.api_params.select = select; });
    })(' . json_encode($select) . ')');
    $session->getPage()->find('xpath', '//div[contains(@class, "crm-search-admin-outer")]//button[normalize-space(.)="Save"]')->click();
    $this->assertTrue($session->wait(5000, '[...document.querySelectorAll("button")].some(b => b.textContent.trim() === "Saved")'), 'Saved');

    $stored = SavedSearch::get(FALSE)->addWhere('id', '=', $savedSearch['id'])->execute()->single();
    $this->assertSame($select, $stored['api_params']['select']);
    return $stored['api_params']['orderBy'];
  }

  public function tearDown(): void {
    $this->deleteTestRecords();
    parent::tearDown();
  }

}
