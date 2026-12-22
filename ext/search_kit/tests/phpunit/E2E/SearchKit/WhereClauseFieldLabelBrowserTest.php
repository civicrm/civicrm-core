<?php

namespace E2E\SearchKit;

use Civi;
use Civi\Api4\Contact;
use Civi\Api4\SavedSearch;

/**
 * Field selector of a saved where clause, in the SearchKit editor.
 *
 * @group e2e
 */
class WhereClauseFieldLabelBrowserTest extends Civi\Test\MinkBase {

  use Civi\Test\Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->install(['org.civicrm.search_kit'])
      ->apply();
  }

  /**
   * A clause stored without option suffix (`groups` with ids) shows its field label.
   */
  public function testFieldWithoutSuffixShowsItsLabel(): void {
    $group = $this->createTestRecord('Group', ['title' => 'Where Clause Label']);
    $savedSearchId = $this->createSearch([['groups', 'IN', [$group['id']]]]);

    $this->assertSame([$this->getFieldLabel('groups')], $this->getClauseFieldTexts($savedSearchId));
  }

  /**
   * A clause stored with option suffix (`groups:name`), as the editor writes it.
   */
  public function testFieldWithSuffixShowsItsLabel(): void {
    $group = $this->createTestRecord('Group', ['title' => 'Where Clause Label']);
    $savedSearchId = $this->createSearch([['groups:name', 'IN', [$group['name']]]]);

    $this->assertSame([$this->getFieldLabel('groups')], $this->getClauseFieldTexts($savedSearchId));
  }

  /**
   * A clause stored with a suffix the selector does not offer (`contact_type:label`).
   */
  public function testFieldWithAnotherSuffixShowsItsLabel(): void {
    $savedSearchId = $this->createSearch([['contact_type:label', '=', 'Individual']]);

    $this->assertSame([$this->getFieldLabel('contact_type')], $this->getClauseFieldTexts($savedSearchId));
  }

  /**
   * Picking another field in the selector of a resolved clause stores that field.
   */
  public function testChangingTheFieldStoresIt(): void {
    $group = $this->createTestRecord('Group', ['title' => 'Where Clause Label']);
    $savedSearchId = $this->createSearch([['groups', 'IN', [$group['id']]]]);
    $this->assertSame([$this->getFieldLabel('groups')], $this->getClauseFieldTexts($savedSearchId));

    $session = $this->mink->getSession();
    $page = $session->getPage();
    $page->find('css', 'crm-search-clause .api4-input-group > span > .select2-container a')->click();
    $this->assertTrue($session->wait(5000, '!!document.querySelector(".select2-drop-active .select2-result-selectable")'), 'Field options');
    $page->find('css', '.select2-drop-active input.select2-input')->setValue('Contact Type');
    $option = '[...document.querySelectorAll(".select2-drop-active .select2-result-label")].find(el => el.firstChild.textContent.trim() === "Contact Type")';
    $this->assertTrue($session->wait(5000, "!!$option"), 'Contact Type option');
    $session->executeScript("$option.dispatchEvent(new MouseEvent('mouseup', {bubbles: true}))");
    $page->find('xpath', '//div[contains(@class, "crm-search-admin-outer")]//button[normalize-space(.)="Save"]')->click();

    $this->assertTrue($session->wait(5000, '[...document.querySelectorAll("button")].some(b => b.textContent.trim() === "Saved")'), 'Saved');
    $stored = SavedSearch::get(FALSE)->addWhere('id', '=', $savedSearchId)->execute()->single();
    $this->assertSame('contact_type:name', $stored['api_params']['where'][0][0]);
  }

  private function createSearch(array $where): int {
    return $this->createTestRecord('SavedSearch', [
      'label' => 'Where Clause Label',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'display_name'],
        'where' => $where,
      ],
    ])['id'];
  }

  private function getFieldLabel(string $name): string {
    return Contact::getFields(FALSE)->addWhere('name', '=', $name)->execute()->single()['label'];
  }

  /**
   * Opens the Filter Conditions tab and returns the text of each where clause's field selector.
   */
  private function getClauseFieldTexts(int $savedSearchId): array {
    $session = $this->mink->getSession();
    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $this->visit(Civi::url('backend://civicrm/admin/search#/edit/' . $savedSearchId . '?tab=conditions'));
    $container = 'crm-search-clause .api4-input-group > span > .select2-container';
    $this->assertTrue($session->wait(10000, '!!document.querySelector(' . json_encode($container) . ')'), 'Where clause field selector');
    // crmUiSelect applies the selection in a $timeout; a selector left on its placeholder keeps .select2-default.
    $session->wait(5000, '!document.querySelector(' . json_encode("$container .select2-default") . ')');
    return $session->evaluateScript('return [...document.querySelectorAll(' . json_encode("$container .select2-chosen") . ')].map(el => el.firstChild?.textContent.trim())');
  }

  public function tearDown(): void {
    $this->deleteTestRecords();
    parent::tearDown();
  }

}
