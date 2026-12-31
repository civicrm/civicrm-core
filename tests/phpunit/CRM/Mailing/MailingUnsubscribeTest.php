<?php
/**
 * Test that email unsubscribing works as expected.
 *
 * @package CiviCRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

use Civi\Api4\MailSettings;

/**
 * Class CRM_Mailing_MailingUnsubscribeTest
 * @group headless
 */
class CRM_Mailing_MailingUnsubscribeTest extends CiviUnitTestCase {

  public $indivId;
  public $groupIds;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
    // Need to set this to prevent error when calling Job process_mailing
    MailSettings::update(FALSE)->addValue('domain', 'chaos.org')->addWhere('id', '>', 0)->execute();
    $this->indivId = $this->individualCreate(['last_name' => 'Testy']);
  }

  /*
   * Tests
   */

  /**
   * Sent to 2 groups, contact in 1 group
   */
  public function testUnsubscribeSimple() : void {
    $this->setUpGroups('group1', 'group2');
    $this->addIndivToGroups('group1');
    $this->sendAndUnsubscribe('group1', 'group2');
    $this->checkGroupContactStatus(['group1' => 'Removed', 'group2' => NULL]);
  }

  /**
   * Sent to Parent of Child groups, contact in some Child groups
   * Should remove from all child groups if a member
   */
  public function testUnsubscribeParent() : void {
    $this->setUpGroups('parent', 'child1', 'child2', 'child3');
    $this->addParent('parent', ['child1', 'child2', 'child3']);
    $this->addIndivToGroups('child1', 'child2');
    $this->sendAndUnsubscribe('parent');
    $this->checkGroupContactStatus(['parent' => NULL, 'child1' => 'Removed', 'child2' => 'Removed', 'child3' => NULL]);
  }

  /**
   * Sent to a child group, contact in some Child groups
   * Should remove from child group but not siblings
   */
  public function testUnsubscribeChild() : void {
    $this->setUpGroups('parent', 'child1', 'child2', 'child3');
    $this->addParent('parent', ['child1', 'child2', 'child3']);
    $this->addIndivToGroups('child1', 'child2');
    $this->sendAndUnsubscribe('child1');
    $this->checkGroupContactStatus(['parent' => NULL, 'child1' => 'Removed', 'child2' => 'Added', 'child3' => NULL]);
  }

  /**
   * Sent to Parent, contact directly in parent & child
   * Should remove from parent and child groups if a member
   */
  public function testUnsubscribeParentDirect() : void {
    $this->setUpGroups('parent', 'child1', 'child2', 'child3');
    $this->addParent('parent', ['child1', 'child2']);
    $this->addIndivToGroups('parent', 'child1', 'child2');
    $this->sendAndUnsubscribe('parent');
    $this->checkGroupContactStatus(['parent' => 'Removed', 'child1' => 'Removed', 'child2' => 'Removed', 'child3' => NULL]);
  }

  /**
   * Sent to Parent & Child, contact in child group
   * Should remove from child if a member
   */
  public function testUnsubscribeParentChild() : void {
    $this->setUpGroups('parent', 'child1', 'child2');
    $this->addParent('parent', ['child1', 'child2']);
    $this->addIndivToGroups('child1');
    $this->sendAndUnsubscribe('parent', 'child1');
    $this->checkGroupContactStatus(['parent' => NULL, 'child1' => 'Removed', 'child2' => NULL]);
  }

  /**
   * Sent to Grandparent, contact in child group
   * Should remove from sibling groups and groups of other parent
   */
  public function testUnsubscribeGrandparent() : void {
    $this->setUpGroups('grandparent', 'parent1', 'parent2', 'child1a', 'child1b', 'child2a', 'child2b');
    $this->addParent('grandparent', ['parent1', 'parent2']);
    $this->addParent('parent1', ['child1a', 'child1b']);
    $this->addParent('parent2', ['child2a', 'child2b']);
    $this->addIndivToGroups('child1a', 'child2a');
    $this->sendAndUnsubscribe('grandparent');
    $this->checkGroupContactStatus([
      'grandparent' => NULL,
      'parent1' => NULL,
      'child1a' => 'Removed',
      'child1b' => NULL,
      'parent2' => NULL,
      'child2a' => 'Removed',
      'child2b' => NULL,
    ]);
  }

  /**
   * Grandparent structue, Sent to parent, contact in child group
   * Should remove from sibling groups but not groups of other parent
   */
  public function testUnsubscribeGrandparent2() : void {
    $this->setUpGroups('grandparent', 'parent1', 'parent2', 'child1a', 'child1b', 'child2a', 'child2b');
    $this->addParent('grandparent', ['parent1', 'parent2']);
    $this->addParent('parent1', ['child1a', 'child1b']);
    $this->addParent('parent2', ['child2a', 'child2b']);
    $this->addIndivToGroups('child1a', 'child2a');
    $this->sendAndUnsubscribe('parent1');
    $this->checkGroupContactStatus([
      'grandparent' => NULL,
      'parent1' => NULL,
      'child1a' => 'Removed',
      'child1b' => NULL,
      'parent2' => NULL,
      'child2a' => 'Added',
      'child2b' => NULL,
    ]);
  }

  /**
   * Sent to a smart group, contact in smart group
   * Should remove from smart group
   */
  public function testUnsubscribeFromSmartGroup() : void {
    $this->setUpSmartGroup('smart');
    $this->sendAndUnsubscribe('smart');
    $this->checkNotInSmartGroup('smart');
  }

  /**
   * Sent to a parent of smart group, contact in smart group.
   * Should remove from smart group
   */
  public function testUnsubscribeFromSmartGroupAsChild() : void {
    $this->setUpSmartGroup('smart');
    $this->setUpGroups('parent');
    $this->addParent('parent', ['smart']);
    $this->sendAndUnsubscribe('parent');
    $this->checkNotInSmartGroup('smart');
  }

  /**
   * Sent to a static group and a smart group, contact in both.
   * Should remove from both groups
   */
  public function testUnsubscribeFromStaticAndSmartGroup() : void {
    $this->setUpGroups('static');
    $this->addIndivToGroups('static');
    $this->setUpSmartGroup('smart');
    $this->sendAndUnsubscribe('static', 'smart');
    $this->checkGroupContactStatus(['static' => 'Removed']);
    $this->checkNotInSmartGroup('smart');
  }

  /**
   * Sent to a static group and a smart group, contact in both.
   * The unsubscribe form should offer both groups
   */
  public function testUnsubscribeFormOffersStaticAndSmartGroup() : void {
    $this->setUpGroups('static');
    $this->addIndivToGroups('static');
    $this->setUpSmartGroup('smart');
    $queue_info = $this->sendMailing('static', 'smart');
    $offered = CRM_Mailing_Event_BAO_MailingEventUnsubscribe::unsub_from_mailing(NULL, $queue_info['id'], $queue_info['hash'], TRUE);
    $this->assertEqualsCanonicalizing([$this->groupIds['static'], $this->groupIds['smart']], array_keys($offered));
  }

  /**
   * Resubscribing must only remove the group unsubscribe, never an opt-out
   * recorded for the same queue entry.
   */
  public function testResubscribeKeepsOrgUnsubscribe() : void {
    $this->setUpGroups('group1');
    $this->addIndivToGroups('group1');
    $queue = $this->sendMailing('group1');
    CRM_Mailing_Event_BAO_MailingEventUnsubscribe::writeRecord([
      'event_queue_id' => $queue['id'],
      'org_unsubscribe' => 1,
      'time_stamp' => date('YmdHis'),
    ]);
    CRM_Mailing_Event_BAO_MailingEventUnsubscribe::unsub_from_mailing(NULL, $queue['id'], $queue['hash']);

    CRM_Mailing_Event_BAO_MailingEventResubscribe::resub_to_mailing(NULL, $queue['id'], $queue['hash']);

    $remaining = CRM_Core_DAO::executeQuery(
      'SELECT org_unsubscribe FROM civicrm_mailing_event_unsubscribe WHERE event_queue_id = %1',
      [1 => [$queue['id'], 'Positive']]
    )->fetchMap('org_unsubscribe', 'org_unsubscribe');
    $this->assertEquals([1 => 1], $remaining);
  }

  /**
   * The resubscribe link in the unsubscribe confirmation email should work.
   */
  public function testResubscribeLinkInUnsubscribeEmail() : void {
    $mailUtil = new CiviMailUtils($this);
    $this->setUpGroups('group1');
    $this->addIndivToGroups('group1');
    $queue = $this->sendMailing('group1');
    $groups = CRM_Mailing_Event_BAO_MailingEventUnsubscribe::unsub_from_mailing(NULL, $queue['id'], $queue['hash']);
    $this->checkGroupContactStatus(['group1' => 'Removed']);
    CRM_Mailing_Event_BAO_MailingEventUnsubscribe::send_unsub_response($queue['id'], $groups, FALSE);

    $params = $this->getMailingLinkParams('resubscribe', $mailUtil->getMostRecentEmail());
    $page = $this->getTestPage('CRM_Mailing_Page_Resubscribe', $params);
    $page->run();
    $confirmParams = $this->getMailingLinkParams('resubscribe', $page->getTemplateVariable('confirmURL'));
    // getTestPage() adds to $_REQUEST, which would hide a parameter missing from the confirm link.
    $_REQUEST = [];
    $this->getTestPage('CRM_Mailing_Page_Resubscribe', $confirmParams)->run();
    $this->checkGroupContactStatus(['group1' => 'Added']);
  }

  /**
   * The unsubscribe link in the resubscribe confirmation email should work.
   */
  public function testUnsubscribeLinkInResubscribeEmail() : void {
    $mailUtil = new CiviMailUtils($this);
    $this->setUpGroups('group1');
    $this->addIndivToGroups('group1');
    $queue = $this->sendMailing('group1');
    CRM_Mailing_Event_BAO_MailingEventResubscribe::send_resub_response($queue['id'], [$this->groupIds['group1'] => 'group1'], NULL);

    $params = $this->getMailingLinkParams('unsubscribe', $mailUtil->getMostRecentEmail());

    $this->getTestForm('CRM_Mailing_Form_Unsubscribe', [], $params)->processForm();
    $this->checkGroupContactStatus(['group1' => 'Removed']);
  }

  /**
   * An opt-out link without a job ID should work, but only with the right hash.
   */
  public function testOptOutLinkWithoutJobId() : void {
    $this->setUpGroups('group1');
    $this->addIndivToGroups('group1');
    $queue = $this->sendMailing('group1');

    try {
      $this->getTestForm('CRM_Mailing_Form_Optout', [], ['qid' => $queue['id'], 'h' => 'wrong'])->processForm();
      $this->fail('A wrong hash should be refused');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $this->assertStringContainsString('bad parameters', (string) $e->errorData['response']->getBody());
      $this->assertFalse($this->isOptedOut());
    }

    $this->getTestForm('CRM_Mailing_Form_Optout', [], ['qid' => $queue['id'], 'h' => $queue['hash']])->processForm();
    $this->assertTrue($this->isOptedOut());
  }

  /**
   *
   * Helper functions
   *
   */
  private function setUpGroups(...$keys) {
    foreach ($keys as $key) {
      $this->groupIds[$key] = $this->groupCreate(['name' => $key, 'title' => $key]);
    }
  }

  private function setUpSmartGroup($key) : void {
    // Create smart group
    $this->groupIds[$key] = $this->smartGroupCreate(['form_values' => ['last_name' => 'Testy']], ['name' => $key, 'title' => $key, 'is_active' => 1], 'Individual');

    // Check contact is in smart group
    $isContactInGroup = (bool) \Civi\Api4\Contact::get(FALSE)
      ->addWhere('id', '=', $this->indivId)
      ->addWhere('groups', 'IN', [$this->groupIds[$key]])
      ->execute()
      ->count();
    $this->assertTrue($isContactInGroup, "Contact should be in smart group before unsubscribe");
  }

  private function addParent($parent, $kids) : void {
    foreach ($kids as $kid) {
      \Civi\Api4\Group::update(FALSE)
        ->addWhere('id', '=', $this->groupIds[$kid])
        ->addValue('parents', [$this->groupIds[$parent]])
        ->execute();
    }
  }

  private function addIndivToGroups(...$groups) {
    foreach ($groups as $group) {
      $this->createTestEntity('GroupContact', ['contact_id' => $this->indivId, 'group_id' => $this->groupIds[$group]], $group);
    }
  }

  private function sendAndUnsubscribe(...$sentTo) : void {
    $queue_info = $this->sendMailing(...$sentTo);
    CRM_Mailing_Event_BAO_MailingEventUnsubscribe::unsub_from_mailing(NULL, $queue_info['id'], $queue_info['hash']);
  }

  /**
   * Send a mailing to the given groups and return the contact's queue id and hash.
   */
  private function sendMailing(...$sentTo) : array {
    foreach ($sentTo as $group) {
      $sentToIds[] = $this->groupIds[$group];
    }
    // Create the mailing
    $mailingId = $this->callAPISuccess('Mailing', 'create', [
      'name' => 'mailing name',
      'created_id' => CRM_Core_BAO_Domain::getDomain()->contact_id,
      'groups' => ['include' => $sentToIds],
      'scheduled_date' => 'now',
      'subject' => 'My really interesting subject',
      'body_text' => 'Hello world',
    ])['id'];

    // .. and send it
    $ret = $this->callApiV3Success('Job', 'process_mailing', ['runInNonProductionEnvironment' => TRUE]);

    // Check the mailing has the right groupIds
    $mailinggroupIds = \Civi\Api4\MailingGroup::get(FALSE)
      ->addWhere('mailing_id', '=', $mailingId)
      ->execute()
      ->column('entity_id');
    $this->assertArrayValuesEqual($sentToIds, $mailinggroupIds);

    // Find the queue_id and hash for our mailing
    $queue_info = \Civi\Api4\MailingEventQueue::get(TRUE)
      ->addSelect('id', 'hash')
      ->addWhere('mailing_id', '=', $mailingId)
      ->addWhere('contact_id', '=', $this->indivId)
      ->execute()
      ->single();
    return $queue_info;
  }

  /**
   * Get the url parameters of the civicrm/mailing/$action link in a text.
   */
  private function getMailingLinkParams(string $action, string $text) : array {
    $this->assertSame(1, preg_match(";civicrm/mailing/{$action}[&?]([^\"'\\s<>]+);", html_entity_decode($text), $matches), "No $action link in: $text");
    parse_str($matches[1], $params);
    return $params;
  }

  private function isOptedOut() : bool {
    return \Civi\Api4\Contact::get(FALSE)
      ->addSelect('is_opt_out')
      ->addWhere('id', '=', $this->indivId)
      ->execute()
      ->single()['is_opt_out'];
  }

  private function checkNotInSmartGroup($key) : void {
    // Check contact is no longer in smart group
    $isContactInGroup = (bool) \Civi\Api4\Contact::get(FALSE)
      ->addWhere('id', '=', $this->indivId)
      ->addWhere('groups', 'IN', [$this->groupIds[$key]])
      ->execute()
      ->count();
    $this->assertFalse($isContactInGroup, "Contact should not be in smart group after unsubscribe");

    $this->checkGroupContactStatus([$key => 'Removed']);
  }

  private function checkGroupContactStatus($statuses) {
    $myGroups = Civi\Api4\GroupContact::get(FALSE)->addWhere('contact_id', '=', $this->indivId)->execute()->indexBy('group_id');
    foreach ($statuses as $group => $status) {
      if ($status == 'Added' || $status == 'Removed') {
        if (!isset($myGroups[$this->groupIds[$group]])) {
          throw new Exception("No mygroups for $group");
        }
        $this->assertEquals($status, $myGroups[$this->groupIds[$group]]['status'], "Contact should be $status in group $group");
      }
      else {
        $this->assertTrue(!isset($myGroups[$this->groupIds[$group]]), "Contact should not be in $group");
      }
    }
  }

}
