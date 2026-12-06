<?php

namespace E2E\Core;

use Civi;
use Civi\Api4\Group;

/**
 * E2E Mink tests for Manage Groups screen.
 *
 * @group e2e
 * @see cv
 */
class ManageGroupsTest extends \Civi\Test\MinkBase {

  use Civi\Test\Api4TestTrait;

  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();
    Civi\Test::e2e()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform'])
      ->apply();
  }

  /**
   * @group ornery
   *
   * @return void
   * @throws \Behat\Mink\Exception\DriverException
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   * @throws \Behat\Mink\Exception\ElementTextException
   * @throws \Behat\Mink\Exception\ExpectationException
   * @throws \Behat\Mink\Exception\UnsupportedDriverActionException
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testManageGroups() {
    $session = $this->mink->getSession();
    $page = $session->getPage();

    $this->login($GLOBALS['_CV']['ADMIN_USER']);
    $gidBasic = $this->createTestRecord('Group')['id'];
    $gidMailing = $this->createTestRecord('Group', ['group_type:name' => ['Mailing List']])['id'];
    $gidInactive = $this->createTestRecord('Group', ['is_active' => FALSE])['id'];
    $this->visit(Civi::url('backend://civicrm/group'));
    $session->wait(5000, 'document.querySelectorAll("tr[data-entity-id]").length > 0');
    $this->createScreenshot('/tmp/manage-groups-1.png');
    $afformTable = $page->find('xpath', '//afsearch-manage-groups//table');
    $basicGroupRow = $this->assertSession()->elementExists('css', "tr[data-entity-id='$gidBasic']", $afformTable);
    $this->assertSession()->elementTextNotContains('css', "tr[data-entity-id='$gidBasic']", 'Mailing List');
    $this->assertSession()->elementExists('css', "tr[data-entity-id='$gidMailing']", $afformTable);
    $this->assertSession()->elementTextContains('css', "tr[data-entity-id='$gidMailing']", 'Mailing List');
    $this->assertSession()->elementNotExists('css', "tr[data-entity-id='$gidInactive']", $afformTable);
    $this->createScreenshot('/tmp/test-manage-groups.png');
    // Test some in-line editing.
    // Equivalent JS: document.querySelector('[data-field-name="description"]').querySelector('span').click();
    $descriptionCell = $basicGroupRow->find('css', '[data-field-name="description"]');
    $descriptionField = $descriptionCell->find('css', 'span.crm-editable-enabled');
    $descriptionField->click();
    $descriptionCell->find('css', 'textarea')->setValue('Updated group description');
    $descriptionCell->find('css', 'button.btn-success')->click();
    // Confirm the group description is updated. But wait until "Saved" appears because of race conditions.
    $session->wait(5000, 'document.querySelectorAll("div.crm-status-box-outer.status-success").length > 0');
    $basicGroupDescription = Group::get(FALSE)->addWhere('id', '=', $gidBasic)->execute()->single()['description'];
    $this->assertSame('Updated group description', $basicGroupDescription);
  }

  public function tearDown(): void {
    $this->deleteTestRecords();
    parent::tearDown();
  }

}
