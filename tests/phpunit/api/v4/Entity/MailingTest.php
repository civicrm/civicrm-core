<?php
/*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
 */

namespace api\v4\Entity;

use api\v4\Api4TestBase;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Individual;
use Civi\Api4\Mailing;
use Civi\Api4\MailingJob;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class MailingTest extends Api4TestBase implements TransactionalInterface {

  protected ?array $enableComponents = ['CiviMail'];

  /**
   * @var int[]
   *   Contact IDs by first name.
   */
  private array $contactIDs = [];

  public function tearDown(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    \CRM_Core_Session::singleton()->reset();
    \Civi::settings()->set('civimail_workflow', FALSE);
    parent::tearDown();
  }

  /**
   * A save carrying an older modified_date than the stored one is refused, as APIv3 does (CRM-20892).
   */
  public function testSaveFromStaleCopyIsRefused(): void {
    $mailing = Mailing::create(FALSE)
      ->setValues(['name' => 'Stale test', 'subject' => 'First', 'body_html' => '<p>First</p>'])
      ->execute()->single();
    $loaded = Mailing::get(FALSE)->addSelect('modified_date')->addWhere('id', '=', $mailing['id'])
      ->execute()->single()['modified_date'];
    // Another tab or user saves later.
    \CRM_Core_DAO::executeQuery('UPDATE civicrm_mailing SET subject = %1, modified_date = %2 WHERE id = %3', [
      1 => ['Second', 'String'],
      2 => [date('Y-m-d H:i:s', strtotime($loaded) + 60), 'String'],
      3 => [$mailing['id'], 'Integer'],
    ]);

    foreach (['save', 'update'] as $action) {
      try {
        $call = $action === 'save'
          ? Mailing::save(FALSE)->addRecord(['id' => $mailing['id'], 'modified_date' => $loaded, 'subject' => 'Stale'])
          : Mailing::update(FALSE)->addWhere('id', '=', $mailing['id'])
            ->setValues(['modified_date' => $loaded, 'subject' => 'Stale']);
        $call->execute();
        $this->fail("Mailing.$action from a stale copy was not refused");
      }
      catch (\CRM_Core_Exception $e) {
        $this->assertStringContainsString('Content maybe out of date', $e->getMessage());
      }
    }
    $this->assertSame('Second', $this->storedSubject($mailing['id']));

    $current = Mailing::get(FALSE)->addSelect('modified_date')->addWhere('id', '=', $mailing['id'])
      ->execute()->single()['modified_date'];
    Mailing::save(FALSE)->addRecord(['id' => $mailing['id'], 'modified_date' => $current, 'subject' => 'Current'])
      ->execute();
    $this->assertSame('Current', $this->storedSubject($mailing['id']));

    // A write that does not carry modified_date is not checked.
    Mailing::update(FALSE)->addWhere('id', '=', $mailing['id'])->addValue('subject', 'Unpinned')->execute();
    $this->assertSame('Unpinned', $this->storedSubject($mailing['id']));
  }

  /**
   * A new mailing's response carries the modified_date left by its hash write, so the editor's next save lands.
   */
  public function testCreateReturnsModifiedDateAfterHash(): void {
    // Move this connection's clock between the insert and the hash write, as a second boundary would.
    $shiftClock = function ($e): void {
      if ($e->entity === 'Mailing' && $e->action === 'create') {
        \CRM_Core_DAO::executeQuery('SET @@session.timestamp = UNIX_TIMESTAMP() + 60');
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_post', $shiftClock);
    try {
      $mailing = Mailing::save(FALSE)
        ->addRecord(['name' => 'Hash test', 'subject' => 'First', 'body_html' => '<p>First</p>'])
        ->execute()->single();
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_post', $shiftClock);
      \CRM_Core_DAO::executeQuery('SET @@session.timestamp = DEFAULT');
    }
    $stored = \CRM_Core_DAO::singleValueQuery('SELECT modified_date FROM civicrm_mailing WHERE id = %1',
      [1 => [$mailing['id'], 'Integer']]);
    $this->assertSame(strtotime($stored), strtotime($mailing['modified_date']));

    Mailing::save(FALSE)
      ->addRecord(['id' => $mailing['id'], 'modified_date' => $mailing['modified_date'], 'subject' => 'Second'])
      ->execute();
    $this->assertSame('Second', $this->storedSubject($mailing['id']));
  }

  public function testSubmitWithoutWorkflow(): void {
    $userID = $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'access CiviMail'];
    $groupID = $this->createGroupWithMembers(['Ann', 'Bob']);
    $mailingID = $this->createDraftMailing($groupID);

    $mailing = Mailing::submit()->setId($mailingID)->setScheduledDate('2030-01-02 03:04:05')->execute()->single();

    $this->assertSame('Scheduled', $mailing['status']);
    $this->assertSame('2030-01-02 03:04:05', $mailing['scheduled_date']);
    $this->assertSame($userID, $mailing['scheduled_id']);
    $this->assertSame($this->getApprovedStatusID(), $mailing['approval_status_id']);
    $this->assertSame($userID, $mailing['approver_id']);
    $this->assertScheduledJob($mailingID, '2030-01-02 03:04:05');
    $this->assertSame($this->getContactIDs(['Ann', 'Bob']), $this->getRecipientContactIDs($mailingID));

    try {
      Mailing::submit()->setId($mailingID)->execute();
      $this->fail('A scheduled mailing was submitted again');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('not-draft', $e->getErrorCode());
    }
  }

  public function testSubmitWithWorkflowApprovesWhenUserMayApprove(): void {
    \Civi::settings()->set('civimail_workflow', TRUE);
    $userID = $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'schedule mailings', 'approve mailings'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));

    $mailing = Mailing::submit()->setId($mailingID)->setApprovalNote('Looks good')->execute()->single();

    $this->assertSame('Scheduled', $mailing['status']);
    $this->assertSame($this->getApprovedStatusID(), $mailing['approval_status_id']);
    $this->assertSame($userID, $mailing['approver_id']);
    $this->assertSame('Looks good', $mailing['approval_note']);
    $this->assertScheduledJob($mailingID);
  }

  public function testSubmitWithWorkflowWaitsForApprovalWhenUserMayNotApprove(): void {
    \Civi::settings()->set('civimail_workflow', TRUE);
    $userID = $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'schedule mailings'];
    // Approved before it went back to draft and was changed.
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']), [
      'approval_status_id' => $this->getApprovedStatusID(),
      'approver_id' => $userID,
      'approval_date' => '2020-01-01 00:00:00',
      'approval_note' => 'Old approval',
    ]);

    $mailing = Mailing::submit()->setId($mailingID)->setApprovalNote('Ignored')->execute()->single();

    $this->assertSame('Scheduled', $mailing['status']);
    $this->assertSame($userID, $mailing['scheduled_id']);
    $this->assertNull($mailing['approval_status_id']);
    $this->assertNull($mailing['approver_id']);
    $this->assertNull($mailing['approval_date']);
    $this->assertNull($mailing['approval_note']);
    $this->assertScheduledJob($mailingID);
  }

  public function testSubmitRefusedWithoutPermission(): void {
    // 'create mailings' only counts when the workflow is on.
    \Civi::settings()->set('civimail_workflow', TRUE);
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'create mailings'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));

    try {
      Mailing::submit()->setId($mailingID)->execute();
      $this->fail('A user who may not schedule mailings submitted one');
    }
    catch (UnauthorizedException $e) {
      $this->assertNotScheduled($mailingID);
    }
  }

  public function testSubmitRefusedWithNoRecipients(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers([]));

    try {
      Mailing::submit(FALSE)->setId($mailingID)->execute();
      $this->fail('A mailing with no recipients was submitted');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('no-recipients', $e->getErrorCode());
    }
    $this->assertNotScheduled($mailingID);
  }

  public function testSubmitRefusedWhenNotSendable(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']), ['body_html' => '<p>No unsubscribe link</p>']);

    try {
      Mailing::submit(FALSE)->setId($mailingID)->execute();
      $this->fail('A mailing without the required tokens was submitted');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('cannot-send', $e->getErrorCode());
      $this->assertStringContainsString('body_html', $e->getMessage());
    }
    $this->assertNotScheduled($mailingID);
  }

  /**
   * From cron or the command line there is no user and no permission, so
   * recipients must not be limited to the contacts the user can see.
   */
  public function testSubmitWithoutUserCalculatesRecipients(): void {
    $plainGroupID = $this->createGroupWithMembers(['Ann']);
    $this->createContacts(['Smart', 'Neither']);
    $savedSearchID = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => ['version' => 4, 'select' => ['id'], 'where' => [['first_name', '=', 'Smart']]],
    ])['id'];
    $smartGroupID = $this->createTestRecord('Group', ['title' => 'Smart group', 'saved_search_id' => $savedSearchID])['id'];
    $mailingID = $this->createDraftMailing($plainGroupID);
    $this->createTestRecord('MailingGroup', [
      'mailing_id' => $mailingID,
      'entity_table' => 'civicrm_group',
      'entity_id' => $smartGroupID,
      'group_type' => 'Include',
    ]);
    \CRM_Core_Session::singleton()->reset();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [];

    $mailing = Mailing::submit(FALSE)->setId($mailingID)->execute()->single();

    $domainContactID = (int) \CRM_Core_BAO_Domain::getDomain()->contact_id;
    $this->assertSame('Scheduled', $mailing['status']);
    $this->assertSame($domainContactID, $mailing['scheduled_id']);
    $this->assertSame($this->getApprovedStatusID(), $mailing['approval_status_id']);
    $this->assertSame($domainContactID, $mailing['approver_id']);
    $this->assertScheduledJob($mailingID);
    $this->assertSame($this->getContactIDs(['Ann', 'Smart']), $this->getRecipientContactIDs($mailingID));
  }

  public function testSubmitWithoutUserUsesCreator(): void {
    $creatorID = $this->createContacts(['Creator'])['Creator'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']), ['created_id' => $creatorID]);

    $mailing = Mailing::submit(FALSE)->setId($mailingID)->execute()->single();

    $this->assertSame($creatorID, $mailing['scheduled_id']);
    $this->assertSame($creatorID, $mailing['approver_id']);
  }

  /**
   * Code that turns permission checks off decides for itself, so it is not
   * held for approval.
   */
  public function testSubmitWithoutPermissionChecksApprovesWithWorkflow(): void {
    \Civi::settings()->set('civimail_workflow', TRUE);
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));

    $mailing = Mailing::submit(FALSE)->setId($mailingID)->execute()->single();

    $this->assertSame($this->getApprovedStatusID(), $mailing['approval_status_id']);
    $this->assertScheduledJob($mailingID);
  }

  public function testSubmitRefusedForABTestMailing(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']), ['mailing_type' => 'experiment']);

    try {
      Mailing::submit(FALSE)->setId($mailingID)->execute();
      $this->fail('An A/B test mailing was submitted');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('ab-test', $e->getErrorCode());
    }
    $this->assertNotScheduled($mailingID);
  }

  /**
   * A canceled mailing from before 5.76 can still say Draft but has a job.
   */
  public function testSubmitRefusedWhenMailingHasJob(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));
    $this->createTestRecord('MailingJob', ['mailing_id' => $mailingID, 'status' => 'Canceled', 'is_test' => FALSE]);

    try {
      Mailing::submit(FALSE)->setId($mailingID)->execute();
      $this->fail('A mailing that already has a job was submitted');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('not-draft', $e->getErrorCode());
    }
  }

  public function testCalculateRecipientsDoesNotSchedule(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts', 'access CiviMail'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann', 'Bob']));

    $result = Mailing::calculateRecipients()->setId($mailingID)->execute()->single();

    $this->assertSame(['id' => $mailingID, 'recipient_count' => 2], $result);
    $this->assertSame($this->getContactIDs(['Ann', 'Bob']), $this->getRecipientContactIDs($mailingID));
    $this->assertNotScheduled($mailingID);
  }

  /**
   * With permission checks on, recipients are the contacts the user may see.
   * Off, they are everyone in the mailing's groups.
   */
  public function testCalculateRecipientsFollowsCheckPermissions(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'access CiviMail'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));

    $this->assertSame(0, Mailing::calculateRecipients()->setId($mailingID)->execute()->single()['recipient_count']);
    $this->assertSame(1, Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute()->single()['recipient_count']);
    $this->assertSame($this->getContactIDs(['Ann']), $this->getRecipientContactIDs($mailingID));
  }

  /**
   * Skipping the ACL must not let trashed contacts in through an earlier
   * mailing's recipients, which are not filtered like group members are.
   */
  public function testCalculateRecipientsLeavesOutTrashedContacts(): void {
    $earlierMailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann', 'Trashed']));
    Mailing::calculateRecipients(FALSE)->setId($earlierMailingID)->execute();
    Individual::update(FALSE)->addWhere('id', '=', $this->contactIDs['Trashed'])->addValue('is_deleted', TRUE)->execute();
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers([]));
    $this->createTestRecord('MailingGroup', [
      'mailing_id' => $mailingID,
      'entity_table' => 'civicrm_mailing',
      'entity_id' => $earlierMailingID,
      'group_type' => 'Include',
    ]);

    Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute();

    $this->assertSame($this->getContactIDs(['Ann']), $this->getRecipientContactIDs($mailingID));
  }

  /**
   * A smart group's cache is reused unless refreshGroups is set, but submit
   * always rebuilds it.
   */
  public function testCalculateRecipientsRefreshesSmartGroupsOnlyWhenAsked(): void {
    $this->createContacts(['Smart1']);
    $savedSearchID = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => ['version' => 4, 'select' => ['id'], 'where' => [['first_name', 'LIKE', 'Smart%']]],
    ])['id'];
    $smartGroupID = $this->createTestRecord('Group', ['title' => 'Smart group', 'saved_search_id' => $savedSearchID])['id'];
    $mailingID = $this->createDraftMailing($smartGroupID);

    // The cache is empty, so it is built either way.
    $this->assertSame(1, Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute()->single()['recipient_count']);
    $this->createContacts(['Smart2']);
    $this->assertSame(1, Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute()->single()['recipient_count']);
    $this->assertSame(2, Mailing::calculateRecipients(FALSE)->setId($mailingID)->setRefreshGroups(TRUE)->execute()->single()['recipient_count']);

    $this->createContacts(['Smart3']);
    Mailing::submit(FALSE)->setId($mailingID)->execute();
    $this->assertSame($this->getContactIDs(['Smart1', 'Smart2', 'Smart3']), $this->getRecipientContactIDs($mailingID));
  }

  /**
   * The A/B test screen counts the recipients of its draft mailings.
   */
  public function testCalculateRecipientsForABTestMailing(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']), ['mailing_type' => 'experiment']);

    $this->assertSame(1, Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute()->single()['recipient_count']);
  }

  /**
   * While an A/B test runs, its final mailing is a draft holding the
   * recipients set aside for it. Recalculating would replace them.
   */
  public function testCalculateRecipientsRefusedForABTestFinalMailing(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann', 'Bob']), ['mailing_type' => 'winner']);
    \CRM_Core_DAO::executeQuery('INSERT INTO civicrm_mailing_recipients (mailing_id, contact_id) VALUES (%1, %2)', [
      1 => [$mailingID, 'Integer'],
      2 => [$this->contactIDs['Ann'], 'Integer'],
    ]);

    try {
      Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute();
      $this->fail('The recipients of an A/B test final mailing were recalculated');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('ab-test', $e->getErrorCode());
    }
    $this->assertSame($this->getContactIDs(['Ann']), $this->getRecipientContactIDs($mailingID));
  }

  public function testCalculateRecipientsRefusedWithoutPermission(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));

    $this->expectException(UnauthorizedException::class);
    Mailing::calculateRecipients()->setId($mailingID)->execute();
  }

  public function testCalculateRecipientsRefusedWhenNotDraft(): void {
    $mailingID = $this->createDraftMailing($this->createGroupWithMembers(['Ann']));
    Mailing::submit(FALSE)->setId($mailingID)->execute();

    try {
      Mailing::calculateRecipients(FALSE)->setId($mailingID)->execute();
      $this->fail('Recipients were recalculated for a scheduled mailing');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('not-draft', $e->getErrorCode());
    }
  }

  private function createDraftMailing(int $groupID, array $values = []): int {
    $mailingID = $this->createTestRecord('Mailing', $values + [
      'name' => 'Submit test',
      'subject' => 'Submit test',
      'from_name' => 'Sender',
      'from_email' => 'sender@example.org',
      'body_html' => '<p>Hello {contact.first_name}</p><p><a href="{action.unsubscribeUrl}">Unsubscribe</a> {domain.address}</p>',
      'header_id' => NULL,
      'footer_id' => NULL,
    ])['id'];
    $this->createTestRecord('MailingGroup', [
      'mailing_id' => $mailingID,
      'entity_table' => 'civicrm_group',
      'entity_id' => $groupID,
      'group_type' => 'Include',
    ]);
    return $mailingID;
  }

  /**
   * @param string[] $firstNames
   */
  private function createGroupWithMembers(array $firstNames): int {
    $groupID = $this->createTestRecord('Group', ['title' => 'Plain group ' . implode(' ', $firstNames)])['id'];
    $contactIDs = $this->createContacts($firstNames);
    if ($contactIDs) {
      $this->saveTestRecords('GroupContact', [
        'records' => array_map(fn($contactID) => ['contact_id' => $contactID], array_values($contactIDs)),
        'defaults' => ['group_id' => $groupID],
      ]);
    }
    return $groupID;
  }

  /**
   * @param string[] $firstNames
   * @return int[]
   */
  private function createContacts(array $firstNames): array {
    if (!$firstNames) {
      return [];
    }
    $contacts = $this->saveTestRecords('Individual', [
      'records' => array_map(fn($firstName) => [
        'first_name' => $firstName,
        'email_primary.email' => strtolower($firstName) . '@example.org',
      ], $firstNames),
      'defaults' => ['last_name' => 'Recipient'],
    ]);
    $contactIDs = array_combine($firstNames, $contacts->column('id'));
    $this->contactIDs += $contactIDs;
    return $contactIDs;
  }

  /**
   * @param string[] $firstNames
   * @return int[]
   */
  private function getContactIDs(array $firstNames): array {
    $contactIDs = array_map(fn($firstName) => $this->contactIDs[$firstName], $firstNames);
    sort($contactIDs);
    return $contactIDs;
  }

  /**
   * @return int[]
   */
  private function getRecipientContactIDs(int $mailingID): array {
    $dao = \CRM_Core_DAO::executeQuery('SELECT contact_id FROM civicrm_mailing_recipients WHERE mailing_id = %1 ORDER BY contact_id',
      [1 => [$mailingID, 'Integer']]);
    return array_map('intval', array_column($dao->fetchAll(), 'contact_id'));
  }

  private function getApprovedStatusID(): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Mailing_BAO_Mailing', 'approval_status_id', 'Approved');
  }

  private function assertScheduledJob(int $mailingID, ?string $scheduledDate = NULL): void {
    $job = MailingJob::get(FALSE)
      ->addWhere('mailing_id', '=', $mailingID)
      ->addWhere('is_test', '=', FALSE)
      ->execute()->single();
    $this->assertSame('Scheduled', $job['status']);
    if ($scheduledDate) {
      $this->assertSame($scheduledDate, $job['scheduled_date']);
    }
  }

  private function assertNotScheduled(int $mailingID): void {
    $mailing = Mailing::get(FALSE)->addWhere('id', '=', $mailingID)->execute()->single();
    $this->assertSame('Draft', $mailing['status']);
    $this->assertNull($mailing['scheduled_date']);
    $this->assertSame(0, MailingJob::get(FALSE)->addWhere('mailing_id', '=', $mailingID)->execute()->count());
  }

  private function storedSubject(int $id): string {
    return (string) \CRM_Core_DAO::singleValueQuery('SELECT subject FROM civicrm_mailing WHERE id = %1',
      [1 => [$id, 'Integer']]);
  }

}
