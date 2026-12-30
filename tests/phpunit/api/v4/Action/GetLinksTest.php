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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */


namespace api\v4\Action;

use api\v4\Api4TestBase;
use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Api4\ContactType;
use Civi\Api4\Individual;
use Civi\Api4\Membership;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;
use Civi\Api4\RelationshipCache;
use Civi\Core\Event\GenericHookEvent;
use Civi\Core\HookInterface;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class GetLinksTest extends Api4TestBase implements HookInterface, TransactionalInterface {

  protected ?array $enableComponents = ['*'];

  private bool $addTestRouteLink = FALSE;

  public function testContactLinks(): void {
    $links = Contact::getLinks(FALSE)
      ->addWhere('api_action', '=', 'create')
      ->setExpandMultiple(TRUE)
      ->execute()->indexBy('path');
    $this->assertSame('Add Individual', $links['civicrm/contact/add?reset=1&ct=Individual']['text']);
    $this->assertSame('fa-user', $links['civicrm/contact/add?reset=1&ct=Individual']['icon']);
    $this->assertSame('Add Organization', $links['civicrm/contact/add?reset=1&ct=Organization']['text']);
    $this->assertSame('Add Household', $links['civicrm/contact/add?reset=1&ct=Household']['text']);
    $this->assertEquals(['contact_type' => 'Household'], $links['civicrm/contact/add?reset=1&ct=Household']['api_values']);

    $links = Contact::getLinks(FALSE)
      ->addWhere('ui_action', 'IN', ['view', 'update', 'delete'])
      ->execute()->indexBy('ui_action');
    $this->assertSame('', $links['view']['target']);
    $this->assertSame('', $links['update']['target']);
    $this->assertSame('crm-popup', $links['delete']['target']);
  }

  public function testIndividualLinks(): void {
    // Add some individual contact types
    foreach (['Squirrel', 'Chipmunk', 'Rabbit'] as $type) {
      ContactType::create(FALSE)
        ->addValue('label', $type)
        ->addValue('name', substr($type, 0, 3))
        ->addValue('icon', strtolower("fa-$type"))
        ->addValue('parent_id:name', 'Individual')
        ->execute();
    }
    // Red herring belongs to Organization not Individual
    ContactType::create(FALSE)
      ->addValue('label', 'Herring')
      ->addValue('name', 'Her')
      ->addValue('icon', "fa-herring")
      ->addValue('parent_id:name', 'Organization')
      ->execute();
    $links = Individual::getLinks(FALSE)
      ->addWhere('api_action', '=', 'create')
      ->setExpandMultiple(TRUE)
      ->execute();
    $this->assertStringContainsString('ct=Individual', $links[0]['path']);
    $this->assertSame('Add Individual', $links[0]['text']);
    $this->assertSame(0, $links[0]['weight']);
    $this->assertNull($links[0]['api_values']);
    $links = $links->indexBy('text');
    $this->assertSame('fa-squirrel', $links['Add Squirrel']['icon']);
    $this->assertGreaterThan($links['Add Rabbit']['weight'], $links['Add Squirrel']['weight']);
    $this->assertGreaterThan($links['Add Chipmunk']['weight'], $links['Add Rabbit']['weight']);
    $this->assertStringContainsString('ct=Individual', $links['Add Squirrel']['path']);
    $this->assertStringContainsString('cst=Squ', $links['Add Squirrel']['path']);
    $this->assertArrayNotHasKey('Add Organization', (array) $links);
    $this->assertArrayNotHasKey('Add Household', (array) $links);
    $this->assertArrayNotHasKey('Add Herring', (array) $links);
  }

  public function testRelationshipCacheLinks(): void {
    $links = RelationshipCache::getLinks(FALSE)
      ->addValue('relationship_id', 1)
      ->addValue('near_contact_id', 2)
      ->addValue('orientation:name', 'a_b')
      ->execute()->indexBy('ui_action');
    $this->assertGreaterThan(1, $links->count());
    foreach ($links as $link) {
      $this->assertSame('Relationship', $link['entity']);
    }
    $this->assertStringContainsString('id=1', $links['view']['path']);
    $this->assertStringContainsString('id=1', $links['update']['path']);
    $this->assertStringContainsString('id=1', $links['delete']['path']);
    $this->assertStringContainsString('cid=2', $links['add']['path']);
    $this->assertStringContainsString('cid=2', $links['view']['path']);
    $this->assertStringContainsString('cid=2', $links['update']['path']);
    $this->assertStringContainsString('rtype=a_b', $links['update']['path']);
    $this->assertStringContainsString('cid=2', $links['delete']['path']);
  }

  public function testCaseActivityLinks() {
    $case1 = $this->createTestRecord('Case')['id'];
    $acts = $this->saveTestRecords('Activity', [
      'records' => [
        ['subject' => 'A', 'activity_type_id:name' => 'Meeting', 'case_id' => NULL],
        ['subject' => 'B', 'activity_type_id:name' => 'Open Case', 'case_id' => $case1],
        ['subject' => 'C', 'activity_type_id:name' => 'Follow up', 'case_id' => $case1],
      ],
    ])->column('id');

    $links = Activity::getLinks(FALSE)
      ->addValue('id', $acts[0])
      ->execute()->indexBy('ui_action');

    $this->assertStringContainsString("id={$acts[0]}", $links['view']['path']);
    $this->assertStringNotContainsString("caseid", $links['view']['path']);
    $this->assertStringContainsString("id={$acts[0]}", $links['update']['path']);
    $this->assertStringNotContainsString("caseid", $links['update']['path']);
    $this->assertStringContainsString("id={$acts[0]}", $links['delete']['path']);
    $this->assertStringNotContainsString("caseid", $links['delete']['path']);
    $this->assertStringNotContainsString("id={$acts[0]}", $links['add']['path']);
    $this->assertStringNotContainsString("caseid", $links['add']['path']);

    $links = Activity::getLinks(FALSE)
      ->addValue('id', $acts[1])
      ->execute()->indexBy('ui_action');

    // Cannot delete "Open Case" activity
    $this->assertArrayNotHasKey('delete', $links);
    $this->assertStringContainsString("id={$acts[1]}", $links['view']['path']);
    $this->assertStringContainsString("caseid=$case1", $links['view']['path']);
    $this->assertStringContainsString("id={$acts[1]}", $links['update']['path']);
    $this->assertStringContainsString("caseid=$case1", $links['update']['path']);
    $this->assertStringNotContainsString("id={$acts[1]}", $links['add']['path']);
    // FIXME add activity path needs work
    // $this->assertStringContainsString("caseid=$case1", $links['add']['path']);

    $links = Activity::getLinks(FALSE)
      ->addValue('id', $acts[2])
      ->execute()->indexBy('ui_action');

    $this->assertStringContainsString("id={$acts[2]}", $links['view']['path']);
    $this->assertStringContainsString("caseid=$case1", $links['view']['path']);
    $this->assertStringContainsString("id={$acts[2]}", $links['update']['path']);
    $this->assertStringContainsString("caseid=$case1", $links['update']['path']);
    $this->assertStringContainsString("id={$acts[2]}", $links['delete']['path']);
    $this->assertStringContainsString("caseid=$case1", $links['delete']['path']);
    $this->assertStringNotContainsString("id={$acts[2]}", $links['add']['path']);
  }

  /**
   * SearchKit passes a NULL case_id for an activity which is not on a case.
   */
  public function testActivityLinksWithEmptyCaseId(): void {
    $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => 'Meeting'])['id'];
    $link = Activity::getLinks(FALSE)
      ->setValues(['id' => $activityId, 'case_id' => NULL])
      ->addWhere('ui_action', '=', 'view')
      ->execute()->single();
    $this->assertSame("civicrm/activity?reset=1&action=view&id=$activityId", $link['path']);
  }

  public static function restrictedActivityTypes(): array {
    return [
      'Meeting' => ['Meeting', ['view', 'update', 'delete']],
      'Email' => ['Email', ['view', 'delete']],
      'Bulk Email' => ['Bulk Email', ['view']],
      'Mass SMS' => ['Mass SMS', ['view']],
    ];
  }

  /**
   * @dataProvider restrictedActivityTypes
   */
  public function testActivityLinksByType(string $activityType, array $expected): void {
    $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => $activityType])['id'];
    $caseId = $this->createTestRecord('Case')['id'];
    $caseActivityId = $this->createTestRecord('Activity', [
      'activity_type_id:name' => $activityType,
      'case_id' => $caseId,
    ])['id'];
    foreach ([$activityId, $caseActivityId] as $id) {
      $links = Activity::getLinks(FALSE)
        ->addValue('id', $id)
        ->addWhere('ui_action', 'IN', ['view', 'update', 'delete'])
        ->execute()->column('ui_action');
      $this->assertEqualsCanonicalizing($expected, $links);
    }
  }

  /**
   * Activities which log another record are viewed via that record, and are not edited or deleted directly.
   */
  public function testSourceRecordActivityLinks(): void {
    $contactId = $this->createTestRecord('Individual')['id'];
    $contributionId = $this->createTestRecord('Contribution', ['contact_id' => $contactId])['id'];
    $participantId = $this->createTestRecord('Participant', ['contact_id' => $contactId])['id'];
    $membershipId = $this->createTestRecord('Membership', ['contact_id' => $contactId])['id'];

    $expectedViewPaths = [
      'Contribution' => [$contributionId, "civicrm/contact/view/contribution?reset=1&action=view&id=$contributionId"],
      'Event Registration' => [$participantId, "civicrm/contact/view/participant?id=$participantId&cid=$contactId&action=view&reset=1"],
      'Change Registration' => [$participantId, "civicrm/contact/view/participant?id=$participantId&cid=$contactId&action=view&reset=1"],
      'Payment' => [$contributionId, "civicrm/contact/view/contribution?reset=1&action=view&id=$contributionId"],
      'Refund' => [$contributionId, "civicrm/contact/view/contribution?reset=1&action=view&id=$contributionId"],
      'Membership Signup' => [$membershipId, "civicrm/contact/view/membership?reset=1&action=view&id=$membershipId&cid=$contactId"],
      'Membership Renewal' => [$membershipId, "civicrm/contact/view/membership?reset=1&action=view&id=$membershipId&cid=$contactId"],
      'Change Membership Status' => [$membershipId, "civicrm/contact/view/membership?reset=1&action=view&id=$membershipId&cid=$contactId"],
      'Change Membership Type' => [$membershipId, "civicrm/contact/view/membership?reset=1&action=view&id=$membershipId&cid=$contactId"],
    ];
    foreach ($expectedViewPaths as $activityType => [$sourceRecordId, $expectedPath]) {
      $activityId = $this->createTestRecord('Activity', [
        'activity_type_id:name' => $activityType,
        'source_record_id' => $sourceRecordId,
      ])['id'];
      $links = Activity::getLinks(FALSE)
        ->addValue('id', $activityId)
        ->addWhere('ui_action', '!=', 'add')
        ->execute()->column('path', 'ui_action');
      $this->assertSame(['view' => $expectedPath], $links, $activityType);
      // SearchKit asks for one action at a time
      foreach (['update', 'delete'] as $uiAction) {
        $actions = Activity::getLinks(FALSE)
          ->addValue('id', $activityId)
          ->addWhere('ui_action', '=', $uiAction)
          ->execute()->column('ui_action');
        $this->assertSame([], $actions, "$activityType $uiAction");
      }
    }
  }

  /**
   * When the other record has gone, the activity is handled as an activity.
   */
  public function testOrphanedSourceRecordActivityLinks(): void {
    $contributionId = $this->createTestRecord('Contribution')['id'];
    $orphans = [
      'Contribution' => $contributionId + 1000,
      'Event Registration' => NULL,
      'Membership Signup' => $contributionId + 1000,
      'Payment' => $contributionId + 1000,
    ];
    foreach ($orphans as $activityType => $sourceRecordId) {
      $activityId = $this->createTestRecord('Activity', [
        'activity_type_id:name' => $activityType,
        'source_record_id' => $sourceRecordId,
      ])['id'];
      $links = Activity::getLinks(FALSE)
        ->addValue('id', $activityId)
        ->addWhere('ui_action', '!=', 'add')
        ->execute()->column('path', 'ui_action');
      $this->assertSame([
        'view' => "civicrm/activity?reset=1&action=view&id=$activityId",
        'delete' => "civicrm/activity?reset=1&action=delete&id=$activityId",
      ], $links, $activityType);
      $actions = Activity::getLinks(FALSE)
        ->addValue('id', $activityId)
        ->addWhere('ui_action', '=', 'delete')
        ->execute()->column('ui_action');
      $this->assertSame(['delete'], $actions, $activityType);
    }
  }

  public function testActivityViewPathByType(): void {
    $expected = [
      'Email' => 'civicrm/activity/view?reset=1&action=view&id=%d',
      'Bulk Email' => 'civicrm/activity/view?reset=1&action=view&id=%d',
      'Inbound Email' => 'civicrm/activity?reset=1&action=view&id=%d',
      'Mass SMS' => 'civicrm/activity?reset=1&action=view&id=%d',
      'Meeting' => 'civicrm/activity?reset=1&action=view&id=%d',
    ];
    foreach ($expected as $activityType => $expectedPath) {
      $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => $activityType])['id'];
      $viewLink = Activity::getLinks(FALSE)
        ->addValue('id', $activityId)
        ->addWhere('ui_action', '=', 'view')
        ->execute()->single();
      $this->assertSame(sprintf($expectedPath, $activityId), $viewLink['path'], $activityType);
    }
  }

  public function testPledgeActivitiesAreViewOnly(): void {
    foreach (['Pledge Reminder', 'Pledge Acknowledgment'] as $activityType) {
      $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => $activityType])['id'];
      $actions = Activity::getLinks(FALSE)
        ->addValue('id', $activityId)
        ->addWhere('ui_action', '!=', 'add')
        ->execute()->column('ui_action');
      $this->assertSame(['view'], $actions, $activityType);
    }
  }

  /**
   * A letter is edited with the letter form, which re-creates it for one contact.
   */
  public function testPdfLetterEditLink(): void {
    $contacts = $this->saveTestRecords('Individual', ['records' => 2])->column('id');
    $oneRecipient = $this->createTestRecord('Activity', [
      'activity_type_id:name' => 'Print PDF Letter',
      'target_contact_id' => [$contacts[0]],
    ])['id'];
    $twoRecipients = $this->createTestRecord('Activity', [
      'activity_type_id:name' => 'Print PDF Letter',
      'target_contact_id' => $contacts,
    ])['id'];
    $getEditPath = fn($activityId) => Activity::getLinks(FALSE)
      ->addValue('id', $activityId)
      ->addWhere('ui_action', '=', 'update')
      ->execute()->single()['path'];

    $this->assertSame("civicrm/activity/pdf/add?reset=1&action=update&id=$oneRecipient&cid=$contacts[0]", $getEditPath($oneRecipient));
    $this->assertSame("civicrm/activity/add?reset=1&action=update&id=$twoRecipients", $getEditPath($twoRecipients));
  }

  /**
   * Expanding the "add" link into one per activity type must not disturb the other links.
   */
  public function testRestrictedLinksRemovedWhenAddLinksExpanded(): void {
    $contactId = $this->createTestRecord('Individual')['id'];
    $activityId = $this->createTestRecord('Activity', [
      'activity_type_id:name' => 'Bulk Email',
      'target_contact_id' => [$contactId],
    ])['id'];
    $links = Activity::getLinks(FALSE)
      ->addValue('id', $activityId)
      ->addValue('target_contact_id', $contactId)
      ->setExpandMultiple(TRUE)
      ->execute();
    $this->assertGreaterThan(1, count($links->column('ui_action', 'path')));
    $actions = array_unique($links->column('ui_action'));
    $this->assertContains('view', $actions);
    $this->assertNotContains('update', $actions);
    $this->assertNotContains('delete', $actions);
  }

  public function testInboundEmailLinksDependOnPermission(): void {
    $activityId = $this->createTestRecord('Activity', ['activity_type_id:name' => 'Inbound Email'])['id'];
    $getActions = fn() => Activity::getLinks(FALSE)
      ->addValue('id', $activityId)
      ->addWhere('ui_action', 'IN', ['view', 'update', 'delete'])
      ->execute()->column('ui_action');

    $permissionClass = \CRM_Core_Config::singleton()->userPermissionClass;
    $permissionClass->permissions = ['access CiviCRM'];
    $this->assertSame(['view'], $getActions());

    $permissionClass->permissions[] = 'edit inbound email basic information';
    $this->assertEqualsCanonicalizing(['view', 'update', 'delete'], $getActions());
  }

  public function testActivityAddLinks(): void {
    $contact1 = $this->createTestRecord('Individual')['id'];
    $contact2 = $this->createTestRecord('Individual')['id'];

    // Expanding with target_contact_id
    $linksByTarget = Activity::getLinks(FALSE)
      ->addWhere('ui_action', '=', 'add')
      ->setExpandMultiple(TRUE)
      ->addValue('target_contact_id', $contact1)
      ->execute()->indexBy('text');
    $this->assertGreaterThan(1, count((array) $linksByTarget));
    $this->assertArrayHasKey('Meeting', (array) $linksByTarget);
    $this->assertStringContainsString("cid={$contact1}", $linksByTarget['Meeting']['path']);

    // Expanding with all_contact_id
    $linksByAll = Activity::getLinks(FALSE)
      ->addWhere('ui_action', '=', 'add')
      ->setExpandMultiple(TRUE)
      ->addValue('all_contact_id', $contact1)
      ->execute()->indexBy('text');
    $this->assertGreaterThan(1, count((array) $linksByAll));
    $this->assertArrayHasKey('Meeting', (array) $linksByAll);
    $this->assertStringContainsString("cid={$contact1}", $linksByAll['Meeting']['path']);

    // Multiple contact IDs in all_contact_id should not expand
    $linksMultiple = Activity::getLinks(FALSE)
      ->addWhere('ui_action', '=', 'add')
      ->setExpandMultiple(TRUE)
      ->addValue('all_contact_id', [$contact1, $contact2])
      ->execute();
    $this->assertCount(1, $linksMultiple);
    $this->assertSame('add', $linksMultiple[0]['ui_action']);
  }

  /**
   * Links which depend on the status of a membership are right when the request does not supply that status.
   */
  public function testMembershipLinksLookUpStatus(): void {
    $contactId = $this->createTestRecord('Contact')['id'];
    $memberships = $this->saveTestRecords('Membership', [
      'records' => [['status_id:name' => 'Current'], ['status_id:name' => 'Deceased']],
      'defaults' => ['contact_id' => $contactId],
    ])->column('id');

    $getActions = fn(int $id) => Membership::getLinks(FALSE)->setValues(['id' => $id, 'contact_id' => $contactId])->execute()->column('ui_action');

    $this->assertContains('renew', $getActions($memberships[0]));
    $this->assertNotContains('renew', $getActions($memberships[1]));
  }

  /**
   * An option is resolved from its name but not from its label, which need not be unique.
   */
  public function testGetValueResolvesNameButNotLabel(): void {
    $meeting = Activity::getFields(FALSE)->setLoadOptions(['id', 'name', 'label'])->addWhere('name', '=', 'activity_type_id')->execute()->single()['options'];
    $meeting = array_column($meeting, NULL, 'name')['Meeting'];

    $fromName = Activity::getLinks(FALSE)->setValues(['activity_type_id:name' => 'Meeting']);
    $this->assertSame($meeting['id'], $fromName->getValue('activity_type_id'));
    $this->assertSame($meeting['label'], $fromName->getValue('activity_type_id:label'));

    $fromLabel = Activity::getLinks(FALSE)->setValues(['activity_type_id:label' => $meeting['label']]);
    $this->assertNull($fromLabel->getValue('activity_type_id'));
    $this->assertNull($fromLabel->getValue('activity_type_id:name'));
  }

  /**
   * The edit link of an event badge layout is right when the request does not supply the option group.
   */
  public function testOptionValueLinksLookUpGroup(): void {
    $badge = OptionValue::get(FALSE)
      ->addSelect('id', 'value')
      ->addWhere('option_group_id:name', '=', 'event_badge')
      ->execute()->first();

    $editPath = OptionValue::getLinks(FALSE)
      ->setValues(['id' => $badge['id']])
      ->setExpandMultiple(TRUE)
      ->addWhere('ui_action', '=', 'update')
      ->execute()->single()['path'];

    $this->assertSame("civicrm/admin/badgelayout/add?action=update&id={$badge['value']}&reset=1", $editPath);
  }

  public function testOptionGroupValuesLinks(): void {
    $getPath = fn(array $values) => OptionGroup::getLinks(FALSE)
      ->setValues($values)
      ->addWhere('ui_action', '=', 'values')
      ->execute()->single()['path'];
    // A group without its own screen uses the generic values screen
    $this->assertSame('civicrm/admin/option/group/values#?gid=12', $getPath(['id' => 12, 'name' => 'contribution_status']));
    // A group with its own screen links there
    $this->assertSame('civicrm/admin/options/from_email_address?reset=1', $getPath(['id' => 13, 'name' => 'from_email_address']));
    // The name is looked up when only the id is given
    $groupId = \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_OptionGroup', 'contribution_status', 'id', 'name');
    $this->assertSame("civicrm/admin/option/group/values#?gid=$groupId", $getPath(['id' => $groupId]));
  }

  public function tearDown(): void {
    $this->addTestRouteLink = FALSE;
    \Civi::cache('metadata')->clear();
    parent::tearDown();
  }

  public function testRoutePermission(): void {
    $this->addTestRouteLink = TRUE;
    \Civi::cache('metadata')->clear();
    $this->createLoggedInUser();
    $permissionClass = \CRM_Core_Config::singleton()->userPermissionClass;
    $permissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    $contactId = $this->createTestRecord('Individual')['id'];

    $action = Contact::getLinks();
    $this->assertTrue($action->getCheckPermissions());
    $linksWithPermissionCheck = $action
      ->addSelect('entity', 'api_action', 'api_values', 'ui_action', 'path')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', 'IN', ['test_route_permission', 'test_external_link'])
      ->execute()->indexBy('ui_action');
    $this->assertArrayNotHasKey('test_route_permission', (array) $linksWithPermissionCheck);
    $this->assertArrayHasKey('test_external_link', (array) $linksWithPermissionCheck);

    $permissionClass->permissions[] = 'administer CiviCRM data';
    $linksWhenPermitted = Contact::getLinks()
      ->addSelect('entity', 'api_action', 'api_values', 'ui_action', 'path')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'test_route_permission')
      ->execute();
    $this->assertCount(1, $linksWhenPermitted);

    $permissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    $linksWithoutPermissionCheck = Contact::getLinks(FALSE)
      ->addSelect('entity', 'api_action', 'api_values', 'ui_action', 'path')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'test_route_permission')
      ->execute();
    $this->assertCount(1, $linksWithoutPermissionCheck);
  }

  public function testRoutePermissionOmittingPath(): void {
    $this->addTestRouteLink = TRUE;
    \Civi::cache('metadata')->clear();
    $this->createLoggedInUser();
    $permissionClass = \CRM_Core_Config::singleton()->userPermissionClass;
    $contactId = $this->createTestRecord('Individual')['id'];

    // User can get Contact via API ('view all contacts') but cannot access civicrm/contact/view ('access CiviCRM')
    $permissionClass->permissions = ['view all contacts'];

    $withPath = Contact::getLinks()
      ->addSelect('entity', 'api_action', 'api_values', 'ui_action', 'path')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(0, $withPath);
    $this->assertSame([], (array) $withPath);

    $withoutPath = Contact::getLinks()
      ->addSelect('entity', 'api_action', 'api_values', 'ui_action')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(0, $withoutPath);
    $this->assertSame([], (array) $withoutPath);

    $minimalSelect = Contact::getLinks()
      ->addSelect('ui_action', 'text')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(0, $minimalSelect);
    $this->assertSame([], (array) $minimalSelect);

    $rowCountDenied = Contact::getLinks()
      ->selectRowCount()
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(0, $rowCountDenied);
    $this->assertSame(0, $rowCountDenied->countMatched());

    // Granting 'access CiviCRM' allows the route while keeping only the requested projection
    $permissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    $minimalPermitted = Contact::getLinks()
      ->addSelect('ui_action', 'text')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(1, $minimalPermitted);
    $this->assertSame(['ui_action' => 'view', 'text' => 'View Contact'], $minimalPermitted->first());

    $rowCountPermitted = Contact::getLinks()
      ->selectRowCount()
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'view')
      ->execute();
    $this->assertCount(1, $rowCountPermitted);
    $this->assertSame(1, $rowCountPermitted->countMatched());

    // Custom hook route link vs external link when path is omitted
    $linksWithoutPath = Contact::getLinks()
      ->addSelect('ui_action', 'text')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', 'IN', ['test_route_permission', 'test_external_link'])
      ->execute()->indexBy('ui_action');
    $this->assertCount(1, $linksWithoutPath);
    $this->assertArrayNotHasKey('test_route_permission', (array) $linksWithoutPath);
    $this->assertSame(['ui_action' => 'test_external_link', 'text' => 'Test external link'], $linksWithoutPath['test_external_link']);

    $permissionClass->permissions[] = 'administer CiviCRM data';
    $hookLinkPermitted = Contact::getLinks()
      ->addSelect('ui_action', 'text')
      ->addValue('id', $contactId)
      ->addWhere('ui_action', '=', 'test_route_permission')
      ->execute();
    $this->assertCount(1, $hookLinkPermitted);
    $this->assertSame(['ui_action' => 'test_route_permission', 'text' => 'Test route permission'], $hookLinkPermitted->first());
  }

  public function on_civi_api4_getLinks(GenericHookEvent $event): void {
    if ($this->addTestRouteLink && $event->entity === 'Contact') {
      $event->links[] = [
        'ui_action' => 'test_route_permission',
        'api_action' => 'get',
        'path' => 'civicrm/admin/reltype/edit?reset=1&action=update&id=[id]',
        'text' => 'Test route permission',
      ];
      $event->links[] = [
        'ui_action' => 'test_external_link',
        'api_action' => 'get',
        'path' => 'https://example.com/civicrm/admin/reltype/edit?id=[id]',
        'text' => 'Test external link',
      ];
    }
  }

}
