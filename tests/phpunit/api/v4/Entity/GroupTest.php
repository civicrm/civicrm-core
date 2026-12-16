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


namespace api\v4\Entity;

use api\v4\Api4TestBase;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Contact;
use Civi\Api4\Group;
use Civi\Api4\GroupContact;
use Civi\Core\HookInterface;
use Civi\Test\ACLPermissionTrait;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class GroupTest extends Api4TestBase implements TransactionalInterface, HookInterface {

  use ACLPermissionTrait;

  protected ?array $enableComponents = ['*'];

  public function testGetFields(): void {
    $fields = Group::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertFalse($fields['title']['required']);
    $this->assertSame('empty($values.frontend_title) && empty($values.name)', $fields['title']['required_if']);
    $this->assertFalse($fields['frontend_title']['required']);
    $this->assertSame('empty($values.title)', $fields['frontend_title']['required_if']);
  }

  public function testSmartGroupCache(): void {
    \Civi::settings()->set('smartGroupCacheTimeout', 5);
    $contact = $this->createTestRecord('Contact', ['first_name' => 'Smarty']);
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id'],
        'where' => [['first_name', '=', 'Smarty']],
      ],
    ]);
    $smartGroup = $this->createTestRecord('Group', [
      'saved_search_id' => $savedSearch['id'],
    ]);
    $parentGroup = $this->createTestRecord('Group');
    $childGroup = $this->createTestRecord('Group', [
      'parents' => [$parentGroup['id']],
    ]);
    $groupIds = [$smartGroup['id'], $parentGroup['id'], $childGroup['id']];

    $get = Group::get(FALSE)->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'cache_date', 'cache_expired')
      ->execute()->indexBy('id');
    // Static (non-parent) groups should always have a null cache_date and expired should always be false.
    $this->assertNull($get[$childGroup['id']]['cache_date']);
    $this->assertFalse($get[$childGroup['id']]['cache_expired']);
    // The others will start off with no cache date
    $this->assertNull($get[$parentGroup['id']]['cache_date']);
    $this->assertTrue($get[$parentGroup['id']]['cache_expired']);
    $this->assertNull($get[$smartGroup['id']]['cache_date']);
    $this->assertTrue($get[$smartGroup['id']]['cache_expired']);

    $refresh = Group::refresh(FALSE)
      ->addWhere('id', 'IN', $groupIds)
      ->execute();
    $this->assertCount(2, $refresh);
    $refreshedIds = array_column((array) $refresh, 'id');
    $this->assertEqualsCanonicalizing([$smartGroup['id'], $parentGroup['id']], $refreshedIds);

    $get = Group::get(FALSE)->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'cache_date', 'cache_expired', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertNull($get[$childGroup['id']]['cache_date']);
    $this->assertFalse($get[$childGroup['id']]['cache_expired']);
    $this->assertNotNull($get[$smartGroup['id']]['cache_date']);
    $this->assertFalse($get[$smartGroup['id']]['cache_expired']);
    $this->assertNotNull($get[$parentGroup['id']]['cache_date']);
    $this->assertFalse($get[$parentGroup['id']]['cache_expired']);
    $this->assertSame(1, $get[$smartGroup['id']]['contact_count']);

    // Pretend the group was refreshed 6 minutes ago
    $lastRefresh = date('YmdHis', strtotime("-6 minutes"));
    \CRM_Core_DAO::executeQuery("UPDATE civicrm_group SET cache_date = $lastRefresh WHERE id = %1", [
      1 => [$smartGroup['id'], 'Integer'],
    ]);

    $get = Group::get(FALSE)->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'cache_date', 'cache_expired')
      ->execute()->indexBy('id');
    $this->assertNull($get[$childGroup['id']]['cache_date']);
    $this->assertFalse($get[$childGroup['id']]['cache_expired']);
    $this->assertNotNull($get[$smartGroup['id']]['cache_date']);
    $this->assertTrue($get[$smartGroup['id']]['cache_expired']);

    // Adding another contact and re-refreshing should update cache and contact_count
    $newSmarty = $this->createTestRecord('Contact', ['first_name' => 'Smarty']);

    // Also add contact to child group
    GroupContact::create(FALSE)
      ->addValue('group_id', $childGroup['id'])
      ->addValue('contact_id', $newSmarty['id'])
      ->execute();

    Group::refresh(FALSE)
      ->addWhere('id', '=', $smartGroup['id'])
      ->execute();

    $updatedGroups = Group::get(FALSE)
      ->addWhere('id', 'IN', [$smartGroup['id'], $parentGroup['id']])
      ->addSelect('id', 'cache_expired', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertFalse($updatedGroups[$smartGroup['id']]['cache_expired']);
    $this->assertSame(2, $updatedGroups[$smartGroup['id']]['contact_count']);

    // Contact was added to child group but cache wasn't refreshed for that group
    $this->assertSame(0, $updatedGroups[$parentGroup['id']]['contact_count']);

    // Now refresh it
    Group::refresh(FALSE)
      ->addWhere('id', '=', $parentGroup['id'])
      ->execute();

    $updatedGroups = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parentGroup['id']])
      ->addSelect('id', 'cache_expired', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertSame(1, $updatedGroups[$parentGroup['id']]['contact_count']);
  }

  public function testCreate(): void {
    \Civi::settings()->set('civimail_workflow', TRUE);
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'edit groups',
    ];

    $types = array_flip(\CRM_Contact_BAO_Group::buildOptions('group_type'));

    Group::create(TRUE)
      ->addValue('title', uniqid())
      ->addValue('group_type:name', 'Access Control')
      ->execute();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'create mailings',
    ];

    // Cannot create any group other than ['Mailing List'] without 'edit groups'
    try {
      Group::create(TRUE)
        ->addValue('title', uniqid())
        ->addValue('group_type:name', 'Access Control')
        ->execute();
      $this->fail();
    }
    catch (UnauthorizedException $e) {
    }
    try {
      Group::create(TRUE)
        ->addValue('title', uniqid())
        ->execute();
      $this->fail();
    }
    catch (UnauthorizedException $e) {
    }

    // Can create a mailing group without 'edit groups'
    Group::create(TRUE)
      ->addValue('title', uniqid())
      ->addValue('group_type', [$types['Mailing List']])
      ->execute();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access CiviMail',
    ];

    // Also works with pseudoconstant notation
    Group::create(TRUE)
      ->addValue('title', uniqid())
      ->addValue('group_type:name', 'Mailing List')
      ->execute();
  }

  public function testParentsInWhereClause(): void {
    // Create 10 groups - at least 1 id will be 2-digit and contain the number 1
    $groups = $this->saveTestRecords('Group', [
      'records' => array_fill(0, 10, []),
    ]);

    $child1 = $this->createTestRecord('Group', [
      'parents' => [$groups[1]['id'], $groups[2]['id']],
    ]);
    $child2 = $this->createTestRecord('Group', [
      'parents' => [$groups[8]['id']],
    ]);
    $child3 = $this->createTestRecord('Group', [
      'parents' => [$groups[8]['id'], $groups[9]['id']],
    ]);

    // Check that a digit of e.g. "1" doesn't match a value of e.g. "10"
    $firstDigit = substr($groups[9]['id'], 0, 1);
    $found = Group::get(FALSE)
      ->addWhere('parents', 'CONTAINS', $firstDigit)
      ->selectRowCount()
      ->execute();
    $this->assertCount(0, $found);

    $found = Group::get(FALSE)
      ->addWhere('parents', 'CONTAINS', $groups[8]['id'])
      ->selectRowCount()
      ->execute();
    $this->assertCount(2, $found);

    $found = Group::get(FALSE)
      ->addWhere('parents', 'CONTAINS', $groups[9]['id'])
      ->execute();
    $this->assertCount(1, $found);
    $this->assertEquals($child3['id'], $found[0]['id']);
  }

  public function testGetParents(): void {
    $parent1 = Group::create(FALSE)
      ->addValue('title', uniqid('e'))
      ->execute()->single();
    $parent2 = Group::create(FALSE)
      ->addValue('title', uniqid('b'))
      ->execute()->single();
    $child1 = Group::create(FALSE)
      ->addValue('title', uniqid('d'))
      ->addValue('parents', [$parent1['id'], $parent2['id']])
      ->execute()->single();
    $child2 = Group::create(FALSE)
      ->addValue('title', uniqid('c'))
      ->addValue('parents', [$parent2['id']])
      ->execute()->single();

    $get = Group::get(FALSE)
      ->addWhere('id', '=', $child1['id'])
      ->addSelect('parents')
      ->execute()->single();
    $this->assertEquals([$parent1['id'], $parent2['id']], $get['parents']);

    $get = Group::get(FALSE)
      ->addWhere('id', '=', $child1['id'])
      ->addSelect('parents:label')
      ->execute()->single();
    $this->assertEquals([$parent1['title'], $parent2['title']], $get['parents:label']);

    $get = Group::get(FALSE)
      ->addWhere('id', '=', $parent1['id'])
      ->addSelect('children')
      ->execute()->single();
    $this->assertEquals([$child1['id']], $get['children']);

    $get = Group::get(FALSE)
      ->addWhere('id', '=', $parent2['id'])
      ->addSelect('children:label')
      ->execute()->single();
    $this->assertEquals([$child1['title'], $child2['title']], $get['children:label']);

    $joined = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id']])
      ->addSelect('id', 'child_group.id', 'child_group.title')
      ->addJoin('Group AS child_group', 'INNER', 'GroupNesting', ['id', '=', 'child_group.parent_group_id'])
      ->addOrderBy('id')
      ->addOrderBy('child_group.id')
      ->execute();

    $this->assertCount(3, $joined);
    $this->assertEquals($parent1['id'], $joined[0]['id']);
    $this->assertEquals($child1['title'], $joined[0]['child_group.title']);
    $this->assertEquals($parent2['id'], $joined[1]['id']);
    $this->assertEquals($child1['title'], $joined[1]['child_group.title']);
    $this->assertEquals($parent2['id'], $joined[2]['id']);
    $this->assertEquals($child2['title'], $joined[2]['child_group.title']);

    // Add a sub-child to increase the depth
    $subChild = Group::create(FALSE)
      ->addValue('title', uniqid('a'))
      ->addValue('parents', [$child2['id']])
      ->execute()->single();

    // Using hierarchical entity trait, get the _descendents and _depth of each group
    $herarchical = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('id', '_depth', '_descendents')
      ->addOrderBy('title')
      ->execute();

    $this->assertCount(6, $herarchical);
    $this->assertEquals($parent2['id'], $herarchical[0]['id']);
    $this->assertSame(0, $herarchical[0]['_depth']);
    // Parent 2 has 3 descendents; child2, subChild, and child1
    $this->assertSame(3, $herarchical[0]['_descendents']);
    $this->assertEquals($child2['id'], $herarchical[1]['id']);
    $this->assertSame(1, $herarchical[1]['_depth']);
    $this->assertSame(1, $herarchical[1]['_descendents']);
    $this->assertEquals($subChild['id'], $herarchical[2]['id']);
    $this->assertSame(2, $herarchical[2]['_depth']);
    $this->assertSame(0, $herarchical[2]['_descendents']);
    $this->assertEquals($child1['id'], $herarchical[3]['id']);
    $this->assertSame(1, $herarchical[3]['_depth']);
    $this->assertSame(0, $herarchical[3]['_descendents']);
    // Parent1 comes after parent2, alphabetically
    $this->assertEquals($parent1['id'], $herarchical[4]['id']);
    $this->assertSame(0, $herarchical[4]['_depth']);
    $this->assertSame(1, $herarchical[4]['_descendents']);
    // Parent 1 has 1 descendent; child1
    $this->assertEquals($child1['id'], $herarchical[5]['id']);
    $this->assertSame(1, $herarchical[5]['_depth']);
    $this->assertSame(0, $herarchical[5]['_descendents']);

    // Test paginated hierarchical queries with deferred hydration of extra fields
    $page1 = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('id', 'title', '_depth', '_descendents')
      ->addOrderBy('title')
      ->setLimit(2)
      ->setOffset(0)
      ->execute();

    $this->assertCount(2, $page1);
    $this->assertSame($parent2['id'], $page1[0]['id']);
    $this->assertSame($parent2['title'], $page1[0]['title']);
    $this->assertSame(0, $page1[0]['_depth']);
    $this->assertSame(3, $page1[0]['_descendents']);
    $this->assertSame($child2['id'], $page1[1]['id']);
    $this->assertSame($child2['title'], $page1[1]['title']);
    $this->assertSame(1, $page1[1]['_depth']);

    $page2 = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('id', 'title', '_depth', '_descendents')
      ->addOrderBy('title')
      ->setLimit(2)
      ->setOffset(2)
      ->execute();

    $this->assertCount(2, $page2);
    $this->assertSame($subChild['id'], $page2[0]['id']);
    $this->assertSame($subChild['title'], $page2[0]['title']);
    $this->assertSame(2, $page2[0]['_depth']);
    $this->assertSame($child1['id'], $page2[1]['id']);
    $this->assertSame($child1['title'], $page2[1]['title']);
    $this->assertSame(1, $page2[1]['_depth']);

    $page3 = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('id', 'title', '_depth', '_descendents')
      ->addOrderBy('title')
      ->setLimit(2)
      ->setOffset(4)
      ->execute();

    $this->assertCount(2, $page3);
    $this->assertSame($parent1['id'], $page3[0]['id']);
    $this->assertSame($parent1['title'], $page3[0]['title']);
    $this->assertSame(0, $page3[0]['_depth']);
    $this->assertSame($child1['id'], $page3[1]['id']);
    $this->assertSame($child1['title'], $page3[1]['title']);
    $this->assertSame(1, $page3[1]['_depth']);

    // Test row_count with _depth and no limit counts flattened rows without materializing them
    $countOnly = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('row_count', '_depth')
      ->execute();
    $this->assertSame(6, $countOnly->count());
    $this->assertSame(0, $countOnly->countFetched());

    // Same as above but with _depth selected first, as SearchKit does
    $countOnly = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('_depth', 'row_count')
      ->execute();
    $this->assertSame(6, $countOnly->count());
    $this->assertSame(0, $countOnly->countFetched());

    // Test ordering by an expression alias in a paginated query with deferred hydration
    $pageWithAlias = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('id', 'title', '_depth', '_descendents', 'UPPER(title) AS upper_title')
      ->addOrderBy('upper_title', 'ASC')
      ->setLimit(2)
      ->setOffset(0)
      ->execute();

    $this->assertCount(2, $pageWithAlias);
    $this->assertSame($parent2['id'], $pageWithAlias[0]['id']);
    $this->assertSame(strtoupper($parent2['title']), $pageWithAlias[0]['upper_title']);

    // Ensure language parameter does not leak locale when hydration occurs
    $localeBefore = \CRM_Core_I18n::getLocale();
    Group::get(FALSE)
      ->setLanguage('fr_FR')
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id']])
      ->addSelect('id', 'title', '_depth')
      ->setLimit(1)
      ->execute();
    $this->assertSame($localeBefore, \CRM_Core_I18n::getLocale());

    // Test row_count with two-phase hydration and limit, plus re-executing the same Get object
    $query = Group::get(FALSE)
      ->addWhere('id', 'IN', [$parent1['id'], $parent2['id'], $child1['id'], $child2['id'], $subChild['id']])
      ->addSelect('title', 'contact_count', 'row_count', '_depth')
      ->addOrderBy('title')
      ->setLimit(2);
    $withRowCount = $query->execute();
    $this->assertCount(2, $withRowCount);
    $this->assertSame(5, $withRowCount->countMatched());
    $this->assertArrayHasKey('title', $withRowCount[0]);
    $this->assertArrayHasKey('contact_count', $withRowCount[0]);

    $reexecuted = $query->execute();
    $this->assertCount(2, $reexecuted);
    $this->assertSame(5, $reexecuted->countMatched());
    $this->assertArrayHasKey('title', $reexecuted[0]);
    $this->assertArrayHasKey('contact_count', $reexecuted[0]);
  }

  public function testAddRemoveParents(): void {
    $group1 = Group::create(FALSE)
      ->addValue('title', uniqid())
      ->execute()->single();
    $parent1 = Group::create(FALSE)
      ->addValue('title', uniqid())
      ->execute()->single();
    $parent2 = Group::create(FALSE)
      ->addValue('title', uniqid())
      ->execute()->single();

    // ensure self is not added as parent
    Group::update(FALSE)
      ->addValue('parents', [$group1['id']])
      ->addWhere('id', '=', $group1['id'])
      ->execute();
    $get = Group::get(FALSE)
      ->addWhere('id', '=', $group1['id'])
      ->addSelect('parents')
      ->execute()->single();
    $this->assertEmpty($get['parents']);

    Group::update(FALSE)
      ->addValue('parents', [$parent1['id'], $parent2['id'], $group1['id']])
      ->addWhere('id', '=', $group1['id'])
      ->execute();
    $get = Group::get(FALSE)
      ->addWhere('id', '=', $group1['id'])
      ->addSelect('parents')
      ->execute()->single();
    $this->assertEquals([$parent1['id'], $parent2['id']], $get['parents']);

    // ensure adding something else doesn't impact parents
    Group::update(FALSE)
      ->addValue('title', uniqid())
      ->addWhere('id', '=', $group1['id'])
      ->execute();
    $get = Group::get(FALSE)
      ->addWhere('id', '=', $group1['id'])
      ->addSelect('parents')
      ->execute()->single();
    $this->assertEquals([$parent1['id'], $parent2['id']], $get['parents']);

    // ensure removing parent is working
    Group::update(FALSE)
      ->addValue('parents', [$parent2['id']])
      ->addWhere('id', '=', $group1['id'])
      ->execute();
    $get = Group::get(FALSE)
      ->addWhere('id', '=', $group1['id'])
      ->addSelect('parents')
      ->execute()->single();
    $this->assertEquals([$parent2['id']], $get['parents']);
  }

  public function testReservedGroupPermissions(): void {
    $this->createLoggedInUser();

    $reservedGroup = Group::create(FALSE)
      ->addValue('title', 'Reserved Group ' . uniqid())
      ->addValue('is_reserved', TRUE)
      ->execute()->single();

    $unreservedGroup = Group::create(FALSE)
      ->addValue('title', 'Regular Group ' . uniqid())
      ->addValue('is_reserved', FALSE)
      ->execute()->single();

    // User has permission to edit normal groups, but NOT reserved groups
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'edit groups',
      'view all contacts',
    ];

    // Allowed to modify regular group
    Group::update(TRUE)
      ->addWhere('id', '=', $unreservedGroup['id'])
      ->addValue('title', 'Regular Group Updated')
      ->execute();

    // User cannot modify reserved group
    try {
      Group::update(TRUE)
        ->addWhere('id', '=', $reservedGroup['id'])
        ->addValue('title', 'Hacked Title')
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to update a reserved group.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // User cannot un-reserve a reserved group
    try {
      Group::update(TRUE)
        ->addWhere('id', '=', $reservedGroup['id'])
        ->addValue('is_reserved', FALSE)
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to un-reserve a reserved group.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // User cannot delete reserved group
    try {
      Group::delete(TRUE)
        ->addWhere('id', '=', $reservedGroup['id'])
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to delete a reserved group.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // User cannot make a normal group reserved
    try {
      Group::update(TRUE)
        ->addWhere('id', '=', $unreservedGroup['id'])
        ->addValue('is_reserved', TRUE)
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to make a group reserved.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // User cannot create a reserved group
    try {
      Group::create(TRUE)
        ->addValue('title', 'New Reserved Group ' . uniqid())
        ->addValue('is_reserved', TRUE)
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to create a reserved group.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // User CAN update an unreserved group explicitly passing is_reserved = FALSE
    Group::update(TRUE)
      ->addWhere('id', '=', $unreservedGroup['id'])
      ->addValue('is_reserved', FALSE)
      ->execute();

    // User cannot save/update a reserved group via Group::save
    try {
      Group::save(TRUE)
        ->addRecord(['id' => $reservedGroup['id'], 'title' => 'Hacked via Save'])
        ->execute();
      $this->fail('User without "administer reserved groups" should not be able to save a reserved group.');
    }
    catch (UnauthorizedException $e) {
      $this->addToAssertionCount(1);
    }

    // Verify checkAccess API reflects permissions
    $this->assertFalse(Group::checkAccess()->setAction('update')->setValues(['id' => $reservedGroup['id']])->execute()->single()['access']);
    $this->assertFalse(Group::checkAccess()->setAction('delete')->setValues(['id' => $reservedGroup['id']])->execute()->single()['access']);
    $this->assertTrue(Group::checkAccess()->setAction('update')->setValues(['id' => $unreservedGroup['id']])->execute()->single()['access']);

    // Now grant "administer reserved groups" permission
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'edit groups',
      'view all contacts',
      'administer reserved groups',
    ];

    // User CAN update reserved group
    $updated = Group::update(TRUE)
      ->addWhere('id', '=', $reservedGroup['id'])
      ->addValue('title', 'Legit Admin Update')
      ->execute()->single();
    $this->assertSame('Legit Admin Update', $updated['title']);

    // User CAN un-reserve a group
    $unreserved = Group::update(TRUE)
      ->addWhere('id', '=', $reservedGroup['id'])
      ->addValue('is_reserved', FALSE)
      ->execute()->single();
    $this->assertFalse($unreserved['is_reserved']);

    // User CAN create a reserved group
    $newReserved = Group::create(TRUE)
      ->addValue('title', 'Admin Reserved Group ' . uniqid())
      ->addValue('is_reserved', TRUE)
      ->execute()->single();
    $this->assertTrue($newReserved['is_reserved']);

    // User CAN delete reserved group
    $deleted = Group::delete(TRUE)
      ->addWhere('id', '=', $newReserved['id'])
      ->execute();
    $this->assertCount(1, $deleted);
  }

  public function testContactCountPermissionsAndDeleted(): void {
    $uniqueName = 'CountMe_' . uniqid();
    $allowedContact = $this->createTestRecord('Contact', ['first_name' => $uniqueName]);
    $disallowedContact = $this->createTestRecord('Contact', ['first_name' => $uniqueName]);
    $deletedContact = $this->createTestRecord('Contact', ['first_name' => $uniqueName]);

    $staticGroup = $this->createTestRecord('Group');
    foreach ([$allowedContact['id'], $disallowedContact['id'], $deletedContact['id']] as $cid) {
      GroupContact::create(FALSE)
        ->addValue('group_id', $staticGroup['id'])
        ->addValue('contact_id', $cid)
        ->execute();
    }

    $savedSearch = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id'],
        'where' => [['first_name', '=', $uniqueName]],
      ],
    ]);
    $smartGroup = $this->createTestRecord('Group', [
      'saved_search_id' => $savedSearch['id'],
    ]);
    Group::refresh(FALSE)->addWhere('id', '=', $smartGroup['id'])->execute();

    // Trash the third contact after refreshing smart group cache so both cache and static tables contain it
    Contact::delete(FALSE)->addWhere('id', '=', $deletedContact['id'])->execute();

    $groupIds = [$staticGroup['id'], $smartGroup['id']];

    // Without permission checks, deleted contacts are excluded
    $groups = Group::get(FALSE)
      ->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertSame(2, $groups[$staticGroup['id']]['contact_count']);
    $this->assertSame(2, $groups[$smartGroup['id']]['contact_count']);

    // With permission checks and contact ACLs, only permitted non-deleted contacts are counted
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM'];
    $this->allowedContactId = $allowedContact['id'];
    \CRM_Utils_Hook::singleton()->setHook('civicrm_aclWhereClause', [$this, 'aclWhereOnlyOne']);
    \CRM_Utils_Hook::singleton()->setHook('civicrm_aclGroup', function ($type, $contactID, $tableName, &$allGroups, &$currentGroups) use ($groupIds) {
      if ($tableName === 'civicrm_group') {
        $currentGroups = $groupIds;
      }
    });
    \CRM_ACL_BAO_Cache::resetCache();

    $groups = Group::get(TRUE)
      ->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertSame(1, $groups[$staticGroup['id']]['contact_count']);
    $this->assertSame(1, $groups[$smartGroup['id']]['contact_count']);

    // With 'view all contacts', all non-deleted contacts are counted
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    $groups = Group::get(TRUE)
      ->addWhere('id', 'IN', $groupIds)
      ->addSelect('id', 'contact_count')
      ->execute()->indexBy('id');
    $this->assertSame(2, $groups[$staticGroup['id']]['contact_count']);
    $this->assertSame(2, $groups[$smartGroup['id']]['contact_count']);
  }

}
