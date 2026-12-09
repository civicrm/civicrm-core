<?php

namespace E2E\SearchKit;

use Civi;
use Civi\Api4\SavedSearch;

/**
 * The contact column a new smart group starts with, in the SearchKit editor.
 *
 * @group e2e
 */
class SmartGroupDefaultColumnBrowserTest extends Civi\Test\MinkBase {

  use Civi\Test\Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->install(['org.civicrm.search_kit'])
      ->apply();
  }

  /**
   * A contact reference whose label sorts before "Contact ID" must not become the group's members.
   */
  public function testNewSmartGroupOnAContactSearchUsesTheContactId(): void {
    $this->assertSame('id', $this->addSmartGroupInEditor('Contact', 'display_name'));
  }

  /**
   * On another entity the group takes the record's own contact, not a contact reference sorted before it.
   */
  public function testNewSmartGroupOnAContributionSearchUsesItsContact(): void {
    $this->assertSame('contact_id', $this->addSmartGroupInEditor('Contribution', 'total_amount'));
  }

  /**
   * Adds a smart group to a new search on $entity, whose custom contact reference "Account: Manager"
   * sorts first by label, saves it and returns the column the group takes its members from.
   */
  private function addSmartGroupInEditor(string $entity, string $column): string {
    $customGroup = $this->createTestRecord('CustomGroup', [
      'title' => 'Account',
      'extends' => $entity,
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id' => $customGroup['id'],
      'label' => 'Manager',
      'data_type' => 'ContactReference',
      'html_type' => 'Autocomplete-Select',
    ]);
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'label' => 'Smart Group Default Column',
      'api_entity' => $entity,
      'api_params' => [
        'version' => 4,
        'select' => [$column],
        'where' => [],
      ],
    ]);

    $session = $this->mink->getSession();
    $page = $session->getPage();
    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $this->visit(Civi::url('backend://civicrm/admin/search#/edit/' . $savedSearch['id']));
    $this->assertTrue($session->wait(10000, '!!document.querySelector("a[ng-click=\'$ctrl.addGroup()\']")'), 'Smart Group link');
    $session->executeScript('document.querySelector("a[ng-click=\'$ctrl.addGroup()\']").click()');
    $this->assertTrue($session->wait(5000, '!!document.querySelector("#crm-search-admin-group-title")'), 'Smart group panel');
    $page->find('css', '#crm-search-admin-group-title')->setValue('Smart Group Default Column');
    $page->find('xpath', '//div[contains(@class, "crm-search-admin-outer")]//button[normalize-space(.)="Save"]')->click();

    $this->assertTrue($session->wait(5000, '[...document.querySelectorAll("button")].some(b => b.textContent.trim() === "Saved")'), 'Saved');
    $stored = SavedSearch::get(FALSE)->addWhere('id', '=', $savedSearch['id'])->execute()->single();
    return $stored['api_params']['select'][0];
  }

  public function tearDown(): void {
    \Civi\Api4\Group::delete(FALSE)->addWhere('title', '=', 'Smart Group Default Column')->execute();
    $this->deleteTestRecords();
    parent::tearDown();
  }

}
