<?php

use Civi\Api4\DedupeRuleGroup;

/**
 * Deleting a dedupe rule group through civicrm/contact/deduperules.
 *
 * @group headless
 */
class CRM_Contact_Page_DedupeRulesTest extends CiviUnitTestCase {

  private int $ruleGroupId;

  public function setUp(): void {
    parent::setUp();
    $this->ruleGroupId = $this->createTestEntity('DedupeRuleGroup', [
      'contact_type' => 'Individual',
      'threshold' => 10,
      'used' => 'General',
      'name' => 'rule_group_244',
      'title' => 'Rule group 244',
      'is_reserved' => FALSE,
    ])['id'];
    $this->createTestEntity('DedupeRule', ['dedupe_rule_group_id' => $this->ruleGroupId, 'rule_table' => 'civicrm_email', 'rule_field' => 'email', 'rule_weight' => 10]);
    $this->createLoggedInUser();
  }

  public function tearDown(): void {
    $_GET = $_REQUEST = [];
    parent::tearDown();
  }

  public function testMergeOnlyUserCannotDeleteRuleGroup(): void {
    $this->setPermissions(['access CiviCRM', 'merge duplicate contacts']);
    $this->runDeleteRequest();
    $this->assertTrue($this->ruleGroupExists(), 'A user without "administer dedupe rules" deleted a rule group');
  }

  /**
   * Control: an administrator deletes the rule group through the same request.
   */
  public function testAdministratorCanDeleteRuleGroup(): void {
    $this->setPermissions(['access CiviCRM', 'administer dedupe rules']);
    $this->runDeleteRequest();
    $this->assertFalse($this->ruleGroupExists(), 'The administrator could not delete the rule group');
  }

  private function runDeleteRequest(): void {
    $_GET = $_REQUEST = ['reset' => 1, 'action' => 'delete', 'id' => $this->ruleGroupId];
    ob_start();
    try {
      (new CRM_Contact_Page_DedupeRules())->run();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // Redirect after deleting.
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('You do not have permission to access this page.', $e->getMessage());
    }
    finally {
      ob_end_clean();
    }
  }

  private function ruleGroupExists(): bool {
    return DedupeRuleGroup::get(FALSE)->addWhere('id', '=', $this->ruleGroupId)->execute()->count() === 1;
  }

}
