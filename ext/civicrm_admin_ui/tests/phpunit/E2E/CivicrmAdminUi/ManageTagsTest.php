<?php

use Civi\Api4\Tag;

/**
 * E2E Mink tests for Manage Tags screen.
 *
 * @group e2e
 * @see cv
 */
class E2E_CivicrmAdminUi_ManageTagsTest extends \Civi\Test\MinkBase {

  use Civi\Test\Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()->installMe(__DIR__)->apply();
  }

  /**
   * @group ornery
   */
  public function testManageTags(): void {
    $session = $this->mink->getSession();
    $page = $session->getPage();

    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $tagId = $this->createTestRecord('Tag')['id'];
    $tagSet = $this->createTestRecord('Tag', ['is_tagset' => TRUE]);
    $tagSetTagId = $this->createTestRecord('Tag', ['parent_id' => $tagSet['id']])['id'];

    $this->visit(Civi::url('backend://civicrm/tag'));
    $session->wait(5000, 'document.querySelectorAll("tr[data-entity-id]").length > 0');
    $afform = $page->find('css', 'afsearch-manage-tags');

    // The overview lists ordinary tags but not tag sets or their tags.
    $tagRow = $this->assertSession()->elementExists('css', "tr[data-entity-id='$tagId']", $afform);
    $this->assertSession()->elementNotExists('css', "tr[data-entity-id='{$tagSet['id']}']", $afform);
    $this->assertSession()->elementNotExists('css', "tr[data-entity-id='$tagSetTagId']", $afform);

    // Inline-edit a description.
    $descriptionCell = $tagRow->find('css', '[data-field-name="description"]');
    $descriptionCell->find('css', 'span.crm-editable-enabled')->click();
    $descriptionCell->find('css', 'input[type="text"]')->setValue('Updated tag description');
    $descriptionCell->find('css', 'button.btn-success')->click();
    $session->wait(5000, 'document.querySelectorAll("div.crm-status-box-outer.status-success").length > 0');
    $this->assertSame('Updated tag description', Tag::get(FALSE)->addWhere('id', '=', $tagId)->execute()->single()['description']);

    // The tag set's tab lists only that set's tags, with its own toolbar.
    $afform->find('css', '.nav-tabs')->clickLink($tagSet['label']);
    $session->wait(5000, "document.querySelectorAll(\"tr[data-entity-id='$tagSetTagId']\").length > 0");
    $this->assertSession()->elementExists('css', "tr[data-entity-id='$tagSetTagId']", $afform);
    $this->assertSession()->elementNotExists('css', "tr[data-entity-id='$tagId']", $afform);
    $this->assertSession()->elementExists('css', "a[href*='action=update'][href*='id={$tagSet['id']}']", $afform);
    $this->assertSession()->elementTextContains('css', 'h1', $tagSet['label']);

    // Back on the overview, the title no longer names the tag set.
    $afform->find('css', '.nav-tabs')->clickLink('Tags');
    $session->wait(5000, "document.querySelectorAll(\"tr[data-entity-id='$tagId']\").length > 0");
    $this->assertSession()->elementTextNotContains('css', 'h1', $tagSet['label']);
  }

  public function tearDown(): void {
    $this->deleteTestRecords();
    parent::tearDown();
  }

}
