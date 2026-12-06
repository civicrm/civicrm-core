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
use Civi\Api4\Contact;
use Civi\Api4\ContactType;
use Civi\Api4\Email;
use Civi\Api4\Individual;
use Civi\Api4\Relationship;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class ContactGetTest extends Api4TestBase implements TransactionalInterface {

  /**
   * A group filter whose value list resolves to nothing must return an empty
   * result, not a database error.
   *
   * An unknown group name resolves to no id at all, which used to leave an
   * empty `IN ()` in the group-nesting lookup.
   */
  public function testGetByEmptyGroupFilter(): void {
    $lastName = uniqid('groupFilterTest');
    $contact = $this->createTestRecord('Contact', ['last_name' => $lastName]);
    $group = $this->createTestRecord('Group', ['name' => uniqid('grp'), 'title' => 'Group Filter Test']);
    $this->createTestRecord('GroupContact', [
      'group_id' => $group['id'],
      'contact_id' => $contact['id'],
      'status' => 'Added',
    ]);

    // Sanity check: the contact is found through the group it belongs to.
    $inGroup = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('groups', 'IN', [$group['id']])
      ->execute();
    $this->assertCount(1, $inGroup);

    // Nothing is a member of an empty group list.
    $emptyList = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('groups', 'IN', [])
      ->execute();
    $this->assertCount(0, $emptyList);

    // Everyone is outside an empty group list.
    $notInEmptyList = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('groups', 'NOT IN', [])
      ->execute();
    $this->assertCount(1, $notInEmptyList);

    // An unknown group name resolves to an empty list and behaves the same.
    $unknownName = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('groups:name', 'IN', ['this_group_does_not_exist'])
      ->execute();
    $this->assertCount(0, $unknownName);

    $notUnknownName = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('groups:name', 'NOT IN', ['this_group_does_not_exist'])
      ->execute();
    $this->assertCount(1, $notUnknownName);

    // Nested in a NOT clause the empty list used to produce `NOT ()`.
    $nested = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addClause('NOT', ['groups:name', 'IN', ['this_group_does_not_exist']])
      ->execute();
    $this->assertCount(1, $nested);
  }

  /**
   * `IN` an empty list matches nothing and `NOT IN` an empty list matches
   * everything, for regular fields as well as for `sql_filters` fields.
   *
   * An empty list used to be rewritten to `IN ("")`, whose negation
   * `NOT IN ("")` is NULL for a NULL column and so dropped the row.
   */
  public function testGetByEmptyValueList(): void {
    $lastName = uniqid('emptyListTest');
    $contact = $this->createTestRecord('Contact', ['first_name' => NULL, 'last_name' => $lastName]);

    $this->assertCount(0, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('id', 'IN', [])
      ->execute());
    $this->assertCount(1, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('id', 'NOT IN', [])
      ->execute());

    // A NULL first_name is neither in nor excluded by an empty list.
    $this->assertCount(0, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('first_name', 'IN', [])
      ->execute());
    $this->assertCount(1, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('first_name', 'NOT IN', [])
      ->execute());
    $this->assertCount(0, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('tags', 'IN', [])
      ->execute());
    $this->assertCount(1, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addWhere('tags', 'NOT IN', [])
      ->execute());
    $this->assertCount(1, Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addClause('NOT', ['tags', 'IN', []])
      ->execute());

    // A NULL value list behaves like an empty one.
    foreach (['id', 'tags', 'groups'] as $fieldName) {
      $this->assertCount(0, Contact::get(FALSE)
        ->addWhere('last_name', '=', $lastName)
        ->addWhere($fieldName, 'IN', NULL)
        ->execute(), "$fieldName IN NULL");
      $this->assertCount(1, Contact::get(FALSE)
        ->addWhere('last_name', '=', $lastName)
        ->addWhere($fieldName, 'NOT IN', NULL)
        ->execute(), "$fieldName NOT IN NULL");
    }

    // HAVING clauses go through the same code path.
    $this->assertCount(0, Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('last_name', '=', $lastName)
      ->addHaving('id', 'IN', [])
      ->execute());
    $this->assertCount(1, Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('last_name', '=', $lastName)
      ->addHaving('id', 'NOT IN', [])
      ->execute());
  }

  /**
   * An empty clause group adds no condition, also when nested in another group.
   */
  public function testGetWithNestedEmptyClauseGroup(): void {
    $lastName = uniqid('emptyGroupTest');
    $this->createTestRecord('Contact', ['last_name' => $lastName]);

    $groups = [
      'NOT around an empty AND' => ['NOT', [['AND', []]]],
      'empty OR beside a condition' => ['AND', [['is_deceased', '=', FALSE], ['OR', []]]],
      'only empty groups' => ['OR', [['AND', []], ['NOT', []]]],
    ];
    foreach ($groups as $label => $group) {
      $this->assertCount(1, Contact::get(FALSE)
        ->setWhere([['last_name', '=', $lastName], $group])
        ->execute(), "WHERE: $label");
      $this->assertCount(1, Contact::get(FALSE)
        ->addSelect('id', 'is_deceased')
        ->addWhere('last_name', '=', $lastName)
        ->setHaving([$group])
        ->execute(), "HAVING: $label");
    }
  }

  /**
   * Without permission checks, smart group members are found whatever the user may access.
   */
  public function testGetByGroupFilterWithoutPermissions(): void {
    $lastName = uniqid('groupFilterPerms');
    $smartMember = $this->createTestRecord('Contact', ['first_name' => 'Smart', 'last_name' => $lastName]);
    $staticMember = $this->createTestRecord('Contact', ['first_name' => 'Static', 'last_name' => $lastName]);
    $this->createTestRecord('Contact', ['first_name' => 'Outsider', 'last_name' => $lastName]);
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id'],
        'where' => [['id', '=', $smartMember['id']]],
      ],
    ]);
    $smartGroup = $this->createTestRecord('Group', ['saved_search_id' => $savedSearch['id']]);
    $staticGroup = $this->createTestRecord('Group');
    $this->createTestRecord('GroupContact', [
      'group_id' => $staticGroup['id'],
      'contact_id' => $staticMember['id'],
      'status' => 'Added',
    ]);

    foreach ([[], ['access CiviCRM']] as $permissions) {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
      \CRM_Contact_BAO_GroupContactCache::invalidateGroupContactCache($smartGroup['id']);
      $result = Contact::get(FALSE)
        ->addWhere('last_name', '=', $lastName)
        ->addWhere('groups', 'IN', [$smartGroup['id'], $staticGroup['id']])
        ->execute()->column('id');
      sort($result);
      $this->assertEquals([$smartMember['id'], $staticMember['id']], $result, implode(',', $permissions));
    }
  }

  public function testGetDeletedContacts(): void {
    $last_name = uniqid('deleteContactTest');

    $bob = Contact::create()
      ->setValues(['first_name' => 'Bob', 'last_name' => $last_name])
      ->execute()->first();

    $jan = Contact::create()
      ->setValues(['first_name' => 'Jan', 'last_name' => $last_name])
      ->execute()->first();

    $del = Contact::create()
      ->setValues(['first_name' => 'Del', 'last_name' => $last_name, 'is_deleted' => 1])
      ->execute()->first();

    // Deleted contacts are not fetched by default
    $this->assertCount(2, Contact::get()->addWhere('last_name', '=', $last_name)->selectRowCount()->execute());

    // You can search for them specifically
    $contacts = Contact::get()->addWhere('last_name', '=', $last_name)->addWhere('is_deleted', '=', 1)->addSelect('id')->execute();
    $this->assertEquals($del['id'], $contacts->first()['id']);

    // Or by id
    $this->assertCount(3, Contact::get()->addWhere('id', 'IN', [$bob['id'], $jan['id'], $del['id']])->selectRowCount()->execute());

    // Putting is_deleted anywhere in the where clause will disable the default
    $contacts = Contact::get()->addClause('OR', ['last_name', '=', $last_name], ['is_deleted', '=', 0])->addSelect('id')->execute();
    $this->assertContains($del['id'], $contacts->column('id'));
  }

  /**
   * Test ordering of contact by contact_sub_type when field
   * contains more than one type and contact_type label and name
   * are different enough to get sorted in different order.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetWithOrderBy(): void {
    $contactSubTypes = [
      ['name' => 'Membre', 'label' => '1.Actif'],
      ['name' => 'Proche', 'label' => '2.Proche'],
      ['name' => 'Soutien', 'label' => '3.Soutien'],
      ['name' => 'Employ_', 'label' => '5.Employé'],
      ['name' => 'DCD', 'label' => '0.Décédé'],
    ];

    foreach ($contactSubTypes as $contactSubType) {
      ContactType::create(FALSE)
        ->setValues($contactSubType)
        ->addValue('parent_id.name', 'Individual')
        ->execute();
    }

    $contactSubTypesSortedByLabel = [
      ['name' => 'DCD', 'label' => '0.Décédé'],
      ['name' => 'Membre', 'label' => '1.Actif'],
      ['name' => 'Proche', 'label' => '2.Proche'],
      ['name' => 'Soutien', 'label' => '3.Soutien'],
      ['name' => 'Employ_', 'label' => '5.Employé'],
    ];

    // Query Contact sub type, order by label
    $retrievedContactTypes = ContactType::get(TRUE)
      ->addSelect('name', 'label', 'parent_id.name')
      ->addWhere('parent_id.name', '=', 'Individual')
      ->addOrderBy('label', 'ASC')
      ->setLimit(5)
      ->execute();

    $this->assertCount(5, $retrievedContactTypes);

    // Assert sorted query results equals sorted dataset #1.
    foreach ($retrievedContactTypes as $index => $contactType) {
      $this->assertEquals($contactType['name'], $contactSubTypesSortedByLabel[$index]['name']);
      $this->assertEquals($contactType['label'], $contactSubTypesSortedByLabel[$index]['label']);
    }

    // Test dataset #2 : Contact first_name, contact_sub_type:label
    $contactData = [
      ['first_name' => 'Bob', 'contact_sub_type:label' => ['1.Actif']],
      ['first_name' => 'Jan', 'contact_sub_type:label' => ['2.Proche']],
      ['first_name' => 'Dan', 'contact_sub_type:label' => ['3.Soutien']],
      ['first_name' => 'Joe', 'contact_sub_type:label' => ['5.Employé', '1.Actif']],
      ['first_name' => 'Eli', 'contact_sub_type:label' => ['0.Décédé', '1.Actif']],
      ['first_name' => 'Yan', 'contact_sub_type:label' => []],
    ];

    // Creating contact using dataset #2.
    foreach ($contactData as $contact) {
      $this->createTestRecord('Contact',
        $contact + ['last_name' => 'Series2']);
    }

    // Query contact, order by contact_sub_type:label
    $result = Contact::get(TRUE)
      ->addSelect('id', 'contact_type', 'contact_sub_type', 'contact_sub_type:label', 'first_name', 'last_name')
      ->addWhere('contact_type', '=', 'Individual')
      ->addWhere('last_name', '=', 'Series2')
      ->addOrderBy('contact_sub_type:label', 'ASC')
      ->setLimit(10)
      ->execute();

    $this->assertCount(6, $result);

    $contactsSortedBySubtypeLabel = [
      ['first_name' => 'Yan', 'contact_sub_type:label' => []],
      ['first_name' => 'Eli', 'contact_sub_type:label' => ['0.Décédé', '1.Actif']],
      ['first_name' => 'Bob', 'contact_sub_type:label' => ['1.Actif']],
      ['first_name' => 'Jan', 'contact_sub_type:label' => ['2.Proche']],
      ['first_name' => 'Dan', 'contact_sub_type:label' => ['3.Soutien']],
      ['first_name' => 'Joe', 'contact_sub_type:label' => ['5.Employé', '1.Actif']],
    ];

    // Assert contact query results equals sorted dataset #2.
    foreach ($result as $index => $contact) {
      $this->assertEquals($contact['first_name'], $contactsSortedBySubtypeLabel[$index]['first_name']);
    }
  }

  public function testGetWithLimit(): void {
    $last_name = uniqid('getWithLimitTest');

    $bob = Contact::create()
      ->setValues(['first_name' => 'Bob', 'last_name' => $last_name])
      ->execute()->first();

    $jan = Contact::create()
      ->setValues(['first_name' => 'Jan', 'last_name' => $last_name])
      ->execute()->first();

    $dan = Contact::create()
      ->setValues(['first_name' => 'Dan', 'last_name' => $last_name])
      ->execute()->first();

    $num = Contact::get(FALSE)->selectRowCount()->execute()->count();

    // The object's count() method will account for all results, ignoring limit & offset, while the array results are limited
    $offset1 = Contact::get(FALSE)->setOffset(1)->execute();
    $this->assertCount($num, $offset1);
    $this->assertCount($num - 1, (array) $offset1);
    $offset2 = Contact::get(FALSE)->setOffset(2)->execute();
    $this->assertCount($num - 2, (array) $offset2);
    $this->assertCount($num, $offset2);
    // With limit, it doesn't fetch total count by default
    $limit2 = Contact::get(FALSE)->setLimit(2)->execute();
    $this->assertCount(2, (array) $limit2);
    $this->assertCount(2, $limit2);
    // With limit, you have to trigger the full row count manually
    $limit2 = Contact::get(FALSE)->setLimit(2)->addSelect('sort_name', 'row_count')->execute();
    $this->assertCount(2, (array) $limit2);
    $this->assertCount($num, $limit2);
    $msg = '';
    try {
      $limit2->single();
    }
    catch (\CRM_Core_Exception $e) {
      $msg = $e->getMessage();
    }
    $this->assertMatchesRegularExpression(';Expected to find one Contact record;', $msg);
    $limit1 = Contact::get(FALSE)->addWhere('last_name', '=', $last_name)->setLimit(1)->execute();
    $this->assertCount(1, (array) $limit1);
    $this->assertCount(1, $limit1);
    $this->assertTrue(!empty($limit1->single()['sort_name']));
  }

  public function testGetByIdWithContainsOperator(): void {
    $cid = $this->createTestRecord('Contact')['id'];

    $result = Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('id', 'CONTAINS', (string) $cid)
      ->execute();
    $this->assertContains($cid, $result->column('id'));

    // String or not string – shouldn't matter.
    $result = Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('id', 'CONTAINS', $cid)
      ->execute();
    $this->assertContains($cid, $result->column('id'));

    $result = Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('id', 'NOT CONTAINS', (string) $cid)
      ->setDebug(TRUE)
      ->execute();
    $this->assertNotContains($cid, $result->column('id'));
    // Verify the sql uses LIKE '%{$cid}%'
    $this->assertStringContainsString("%$cid%", $result->debug['sql'][0]);
    // The sql should not include an IS NULL clause
    $this->assertStringNotContainsStringIgnoringCase('IS NULL', $result->debug['sql'][0]);

    // This is a really strange request; it could never possibly return any results.
    // But let's at least ensure it composes valid SQL.
    $result = Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('id', 'CONTAINS', 'Robert "Bob" O\'Connor')
      ->setDebug(TRUE)
      ->execute();
    $this->assertCount(0, $result);
    // Verify the sql uses LIKE
    $this->assertStringContainsString('LIKE "%Robert \\"Bob\\" O\\\'Connor%"', $result->debug['sql'][0]);
    // The sql should not include an IS NULL clause
    $this->assertStringNotContainsStringIgnoringCase('IS NULL', $result->debug['sql'][0]);
  }

  public function testEmptyAndNullOperators(): void {
    $last_name = uniqid(__FUNCTION__);

    $bob = Contact::create()
      ->setValues(['first_name' => 'Bob', 'last_name' => $last_name, 'prefix_id' => 0])
      ->execute()->first();
    // Initial value is NULL, but to test the empty operator, change it to an empty string
    \CRM_Core_DAO::executeQuery("UPDATE civicrm_contact SET middle_name = '' WHERE id = " . $bob['id']);

    $jan = Contact::create()
      ->setValues(['first_name' => 'Jan', 'middle_name' => 'J', 'last_name' => $last_name, 'prefix_id' => 1])
      ->execute()->first();

    $dan = Contact::create()
      ->setValues(['first_name' => 'Dan', 'last_name' => $last_name, 'prefix_id' => NULL])
      ->execute()->first();

    // Test EMPTY and NULL operators on string fields
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'IS EMPTY')
      ->execute()->indexBy('id');
    $this->assertCount(2, $result);
    $this->assertArrayNotHasKey($jan['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'IS NOT NULL')
      ->execute()->indexBy('id');
    $this->assertCount(2, $result);
    $this->assertArrayNotHasKey($dan['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'IS NOT EMPTY')
      ->execute()->indexBy('id');
    $this->assertCount(1, $result);
    $this->assertArrayHasKey($jan['id'], (array) $result);

    // Test EMPTY and NULL operators on Integer fields
    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('prefix_id', 'IS EMPTY')
      ->execute()->indexBy('id');
    $this->assertCount(2, $result);
    $this->assertArrayNotHasKey($jan['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('prefix_id', 'IS NOT NULL')
      ->execute()->indexBy('id');
    $this->assertCount(2, $result);
    $this->assertArrayNotHasKey($dan['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('prefix_id', 'IS NOT EMPTY')
      ->execute()->indexBy('id');
    $this->assertCount(1, $result);
    $this->assertArrayHasKey($jan['id'], (array) $result);
  }

  public function testRegexpOperators(): void {
    $last_name = uniqid(__FUNCTION__);

    $alice = Contact::create()
      ->setValues(['first_name' => 'Alice', 'middle_name' => 'Angela', 'last_name' => $last_name])
      ->execute()->first();

    $alex = Contact::create()
      ->setValues(['first_name' => 'Alex', 'middle_name' => 'Zed', 'last_name' => $last_name])
      ->execute()->first();

    $jane = Contact::create()
      ->setValues(['first_name' => 'Jane', 'middle_name' => 'Z', 'last_name' => $last_name])
      ->execute()->first();

    $holly = Contact::create()
      ->setValues(['first_name' => 'holly', 'last_name' => $last_name])
      ->execute()->first();

    $meg = Contact::create()
      ->setValues(['first_name' => 'meg', 'last_name' => $last_name])
      ->execute()->first();

    $jess = Contact::create()
      ->setValues(['first_name' => 'jess', 'last_name' => $last_name])
      ->execute()->first();

    $amy = Contact::create()
      ->setValues(['first_name' => 'amy', 'last_name' => $last_name])
      ->execute()->first();

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'REGEXP', '^A')
      ->execute()->indexBy('id');
    $this->assertCount(3, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);
    $this->assertArrayHasKey($alex['id'], (array) $result);
    $this->assertArrayHasKey($amy['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'NOT REGEXP', '^A')
      ->execute()->indexBy('id');
    $this->assertCount(4, $result);
    $this->assertArrayHasKey($jane['id'], (array) $result);
    $this->assertArrayHasKey($holly['id'], (array) $result);
    $this->assertArrayHasKey($meg['id'], (array) $result);
    $this->assertArrayHasKey($jess['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'REGEXP BINARY', '^[A-Z]')
      ->execute()->indexBy('id');
    $this->assertCount(3, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);
    $this->assertArrayHasKey($alex['id'], (array) $result);
    $this->assertArrayHasKey($jane['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'REGEXP BINARY', '^[a-z]')
      ->execute()->indexBy('id');
    $this->assertCount(4, $result);
    $this->assertArrayHasKey($holly['id'], (array) $result);
    $this->assertArrayHasKey($meg['id'], (array) $result);
    $this->assertArrayHasKey($jess['id'], (array) $result);
    $this->assertArrayHasKey($amy['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'NOT REGEXP BINARY', '^[A-Z]')
      ->execute()->indexBy('id');
    $this->assertCount(4, $result);
    $this->assertArrayHasKey($holly['id'], (array) $result);
    $this->assertArrayHasKey($meg['id'], (array) $result);
    $this->assertArrayHasKey($jess['id'], (array) $result);
    $this->assertArrayHasKey($amy['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('first_name', 'NOT REGEXP BINARY', '^[a-z]')
      ->execute()->indexBy('id');
    $this->assertCount(3, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);
    $this->assertArrayHasKey($alex['id'], (array) $result);
    $this->assertArrayHasKey($jane['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'CONTAINS', 'A')
      ->execute()->indexBy('id');
    $this->assertCount(1, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'NOT CONTAINS', 'Z')
      ->execute()->indexBy('id');
    $this->assertCount(5, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);
    $this->assertArrayHasKey($holly['id'], (array) $result);
    $this->assertArrayHasKey($meg['id'], (array) $result);
    $this->assertArrayHasKey($jess['id'], (array) $result);
    $this->assertArrayHasKey($amy['id'], (array) $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('middle_name', 'NOT CONTAINS', 'Zed')
      ->execute()->indexBy('id');
    $this->assertCount(6, $result);
    $this->assertArrayHasKey($alice['id'], (array) $result);
    $this->assertArrayHasKey($jane['id'], (array) $result);
    $this->assertArrayHasKey($holly['id'], (array) $result);
    $this->assertArrayHasKey($meg['id'], (array) $result);
    $this->assertArrayHasKey($jess['id'], (array) $result);
    $this->assertArrayHasKey($amy['id'], (array) $result);

    // Check that punctuation in REGEXP isn't munged away.
    $findByIDs = '^(' . $jane['id'] . '|' . $meg['id'] . '|' . $jess['id'] . '|' . $amy['id'] . ')$';
    $result = Contact::get(FALSE)
      ->addWhere('id', 'REGEXP', $findByIDs)
      ->execute();
  }

  public function testPreferredCommunicationMethodNotContainsOneOfWithNull(): void {
    $last_name = uniqid('pref_comm_test');

    $c1 = $this->createTestRecord('Contact', [
      'first_name' => 'HasPhone',
      'last_name' => $last_name,
      'preferred_communication_method' => ['Phone'],
    ]);

    $c2 = $this->createTestRecord('Contact', [
      'first_name' => 'HasEmailMail',
      'last_name' => $last_name,
      'preferred_communication_method' => ['Email', 'Mail'],
    ]);

    $c3 = $this->createTestRecord('Contact', [
      'first_name' => 'HasNull',
      'last_name' => $last_name,
      'preferred_communication_method' => NULL,
    ]);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('preferred_communication_method', 'NOT CONTAINS ONE OF', ['Email', 'Mail'])
      ->execute()
      ->indexBy('id');

    $this->assertArrayHasKey($c1['id'], $result);
    $this->assertArrayHasKey($c3['id'], $result);
    $this->assertCount(2, $result);
  }

  public function testGetRelatedWithSubType(): void {
    $org = Contact::create(FALSE)
      ->addValue('contact_type', 'Organization')
      ->addValue('organization_name', 'Run Amok')
      ->execute()->single()['id'];

    $ind = Contact::create(FALSE)
      ->addValue('first_name', 'Guy')
      ->addValue('last_name', 'Amok')
      ->addValue('contact_sub_type', ['Student'])
      ->addChain('relationship', Relationship::create()
        ->addValue('contact_id_a', '$id')
        ->addValue('contact_id_b', $org)
        ->addValue("relationship_type_id:name", "Employee of")
      )
      ->execute()->single()['id'];

    // We can retrieve contact sub-type directly
    $result = Contact::get()
      ->addSelect('contact_sub_type:label')
      ->addWhere('id', '=', $ind)
      ->execute()->single();
    $this->assertEquals(['Student'], $result['contact_sub_type:label']);

    // Ensure we can also retrieve it indirectly via join
    $params = [
      'select' => [
        'id',
        'display_name',
        'contact_type',
        'Contact_RelationshipCache_Contact_01.id',
        'Contact_RelationshipCache_Contact_01.far_relation:label',
        'Contact_RelationshipCache_Contact_01.display_name',
        'Contact_RelationshipCache_Contact_01.contact_sub_type:label',
        'Contact_RelationshipCache_Contact_01.contact_type',
      ],
      'where' => [
        ['contact_type:name', '=', 'Organization'],
        ['Contact_RelationshipCache_Contact_01.contact_sub_type:name', 'CONTAINS', 'Student'],
        ['id', '=', $org],
      ],
      'join' => [
        [
          'Contact AS Contact_RelationshipCache_Contact_01',
          'INNER',
          'RelationshipCache',
          ['id', '=', 'Contact_RelationshipCache_Contact_01.far_contact_id'],
          ['Contact_RelationshipCache_Contact_01.near_relation:name', 'IN', ['Employee of']],
        ],
      ],
      'checkPermissions' => TRUE,
      'limit' => 50,
      'offset' => 0,
      'debug' => TRUE,
    ];

    $results = civicrm_api4('Contact', 'get', $params);
    $result = $results->single();
    $this->assertSame('Run Amok', $result['display_name']);
    $this->assertSame('Guy Amok', $result['Contact_RelationshipCache_Contact_01.display_name']);
    $this->assertSame('Employer of', $result['Contact_RelationshipCache_Contact_01.far_relation:label']);
    $this->assertEquals(['Student'], $result['Contact_RelationshipCache_Contact_01.contact_sub_type:label']);
  }

  public function testGetWithWhereExpression(): void {
    $last_name = uniqid(__FUNCTION__);

    $alice = Contact::create()
      ->setValues(['first_name' => 'Alice', 'last_name' => $last_name])
      ->execute()->first();

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('LOWER(first_name)', '=', "BINARY('ALICE')", TRUE)
      ->execute()->indexBy('id');
    $this->assertCount(0, $result);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $last_name)
      ->addWhere('LOWER(first_name)', '=', "BINARY('alice')", TRUE)
      ->execute()->indexBy('id');
    $this->assertArrayHasKey($alice['id'], (array) $result);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testOrClause(): void {
    Contact::get()
      ->addClause('OR', ['first_name', '=', '🚂'], ['last_name', '=', '🚂'])
      ->setCheckPermissions(FALSE)
      ->execute();
  }

  public function testCompareWithHaving(): void {
    $same = $this->createTestRecord('Individual', [
      'first_name' => 'Hi 😁',
      'last_name' => 'Hi 😁',
    ]);
    $diff = $this->createTestRecord('Individual', [
      'first_name' => 'Hi 😁',
      'last_name' => 'Hi ☹️',
    ]);
    $result = Individual::get(FALSE)
      ->addWhere('first_name', '=', 'Hi 😁')
      ->addHaving('first_name', '=', 'last_name', TRUE)
      ->execute()->column('first_name', 'id');
    $this->assertSame('Hi 😁', $result[$same['id']]);
    $this->assertArrayNotHasKey($diff['id'], $result);
  }

  public function testAge(): void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'abc', 'last_name' => $lastName, 'birth_date' => 'now - 2 year + 3 day'],
      ['first_name' => 'def', 'last_name' => $lastName, 'birth_date' => 'now - 21 year - 6 month'],
      ['first_name' => 'ghi', 'last_name' => $lastName, 'birth_date' => 'now'],
    ];
    $this->saveTestRecords('Contact', ['records' => $sampleData]);

    $result = Contact::get(FALSE)
      ->addWhere('last_name', '=', $lastName)
      ->addSelect('first_name', 'age_years', 'next_birthday', 'DAYSTOANNIV(birth_date)')
      ->execute()->indexBy('first_name');

    $adjustForLeapYear = 0;
    if ((date('m') === '02') && (date('d') === '26' || date('d') === '27' || date('d') === '28' || date('d') === '29')) {
      if ((new \IntlGregorianCalendar())->isLeapYear(date('Y'))) {
        $adjustForLeapYear = 1;
      }
      elseif ((new \IntlGregorianCalendar())->isLeapYear((int) date('Y') - 2)) {
        $adjustForLeapYear = -1;
      }
    }
    $this->assertSame(1, $result['abc']['age_years']);
    $this->assertEquals(3 + $adjustForLeapYear, $result['abc']['next_birthday']);
    $this->assertEquals(3 + $adjustForLeapYear, $result['abc']['DAYSTOANNIV:birth_date']);
    $this->assertSame(21, $result['def']['age_years']);
    $this->assertSame(0, $result['ghi']['age_years']);
    $this->assertSame(0, $result['ghi']['next_birthday']);
    $this->assertSame(0, $result['ghi']['DAYSTOANNIV:birth_date']);

    Contact::get(FALSE)
      ->addWhere('age_years', '=', 21)
      ->addWhere('last_name', '=', $lastName)
      ->execute()->single();
  }

  /**
   *
   */
  public function testGetWithCount(): void {
    $myName = uniqid('count');
    for ($i = 1; $i <= 20; ++$i) {
      $this->createTestRecord('Contact', [
        'first_name' => "Contact $i",
        'last_name' => $myName,
      ]);
    }

    $get1 = Contact::get(FALSE)
      ->addWhere('last_name', '=', $myName)
      ->selectRowCount()
      ->addSelect('first_name')
      ->setLimit(10)
      ->execute();

    $this->assertSame(20, $get1->count());
    $this->assertCount(10, (array) $get1);

  }

  public function testGetWithPrimaryEmailPhoneIMAddress(): void {
    $lastName = uniqid(__FUNCTION__);
    $email = uniqid() . '@example.com';
    $phone = uniqid('phone');
    $im = uniqid('im');
    $c1 = $this->createTestRecord('Contact', ['last_name' => $lastName]);
    $c2 = $this->createTestRecord('Contact', ['last_name' => $lastName]);
    $c3 = $this->createTestRecord('Contact', ['last_name' => $lastName]);

    $this->createTestRecord('Email', ['email' => $email, 'contact_id' => $c1['id']]);
    $this->createTestRecord('Email', ['email' => 'not@primary.com', 'contact_id' => $c1['id']]);
    $this->createTestRecord('Phone', ['phone' => $phone, 'contact_id' => $c1['id']]);
    $this->createTestRecord('IM', ['name' => $im, 'contact_id' => $c2['id']]);
    $this->createTestRecord('Address', ['city' => 'Somewhere', 'street_address' => '123 Street', 'contact_id' => $c2['id']]);

    $results = Contact::get(FALSE)
      ->addSelect('id', 'email_primary.email', 'phone_primary.phone', 'im_primary.name', 'address_primary.*')
      ->addWhere('last_name', '=', $lastName)
      ->addOrderBy('id')
      ->execute();

    $this->assertEquals($email, $results[0]['email_primary.email']);
    $this->assertEquals($phone, $results[0]['phone_primary.phone']);
    $this->assertEquals($im, $results[1]['im_primary.name']);
    $this->assertSame('Somewhere', $results[1]['address_primary.city']);
    $this->assertSame('123 Street', $results[1]['address_primary.street_address']);
    $this->assertNull($results[0]['im_primary.name']);
    $this->assertNull($results[2]['email_primary.email']);
    $this->assertNull($results[2]['phone_primary.phone']);
    $this->assertNull($results[2]['im_primary.name']);
    $this->assertNull($results[2]['address_primary.city']);
  }

  public function testInvalidPseudoConstantWithIN(): void {
    $this->createTestRecord('Contact', [
      'first_name' => uniqid(),
      'last_name' => uniqid(),
      'prefix_id:name' => 'Ms.',
    ]);
    $resultCount = Contact::get(FALSE)
      ->addSelect('id')
      ->addWhere('prefix_id:name', 'IN', ['Msssss.'])
      ->execute();
    $this->assertCount(0, $resultCount);
  }

  public function testContactPseudoEntityGet(): void {
    $allCids = [];
    $cids = [];
    // Create a different number of contacts of each type
    $contactTypes = [
      'Individual' => 1,
      'Organization' => 2,
      'Household' => 3,
    ];
    foreach ($contactTypes as $contactType => $count) {
      $saved = $this->saveTestRecords($contactType, ['records' => $count])->column('id');
      $allCids = array_merge($allCids, $saved);
      $cids[$contactType] = $saved;
    }
    $getAll = Contact::get(FALSE)
      ->addWhere('id', 'IN', $allCids)
      ->execute();
    $this->assertCount(6, $getAll);
    // Each pseudo-entity will only return contacts of that type
    foreach ($contactTypes as $contactType => $count) {
      $get[$contactType] = civicrm_api4($contactType, 'get', [
        'where' => [['id', 'IN', $allCids]],
        'debug' => TRUE,
      ]);
      $this->assertStringContainsString("`contact_type` = \"$contactType\"", $get[$contactType]->debug['sql'][0]);
      $this->assertCount($count, $get[$contactType]);
    }
    // Ensure fields are returned appropriate to contact type: Individual
    $this->assertArrayHasKey('first_name', $get['Individual'][0]);
    $this->assertArrayNotHasKey('organization_name', $get['Individual'][0]);
    $this->assertArrayNotHasKey('household_name', $get['Individual'][0]);
    // Ensure fields are returned appropriate to contact type: Organization
    $this->assertArrayNotHasKey('first_name', $get['Organization'][0]);
    $this->assertArrayHasKey('organization_name', $get['Organization'][0]);
    $this->assertArrayNotHasKey('household_name', $get['Organization'][0]);
    // Ensure fields are returned appropriate to contact type: Household
    $this->assertArrayNotHasKey('first_name', $get['Household'][0]);
    $this->assertArrayNotHasKey('organization_name', $get['Household'][0]);
    $this->assertArrayHasKey('household_name', $get['Household'][0]);

    // Ensure contact type condition is added to the ON clause
    foreach ($allCids as $cid) {
      $emails[] = $this->createTestRecord('Email', ['contact_id' => $cid])['id'];
    }
    $getAll = Email::get(FALSE)
      ->addWhere('id', 'IN', $emails)
      ->addJoin('Contact AS contact', 'INNER', ['contact_id', '=', 'contact.id'])
      ->execute();
    $this->assertCount(6, $getAll);
    foreach ($contactTypes as $contactType => $count) {
      $get = Email::get(FALSE)
        ->addWhere('id', 'IN', $emails)
        ->addJoin("$contactType AS contact", 'INNER', ['contact_id', '=', 'contact.id'])
        ->setDebug(TRUE)
        ->execute();
      $this->assertStringContainsString("`contact`.`contact_type` = \"$contactType\"", $get->debug['sql'][0]);
      $this->assertCount($count, $get);
    }
  }

  public function testContactImageURLNotEncoded(): void {
    $cid = $this->createTestRecord('Contact', ['last_name' => uniqid(__FUNCTION__), 'image_URL' => 'http://joomla-empty/index.php?option=com_civicrm&amp;task=civicrm/contact/imagefile&amp;photo=image000001_22d61d381164e043bbed2dd014f0ab2c.jpg']);
    $get = Contact::get(FALSE)->addWhere('id', '=', $cid['id'])->execute()->first();
    $this->assertSame('http://joomla-empty/index.php?option=com_civicrm&task=civicrm/contact/imagefile&photo=image000001_22d61d381164e043bbed2dd014f0ab2c.jpg', $get['image_URL']);
  }

  /**
   * Values of the group filter are ids, anything else is rejected.
   */
  public function testGroupFilterRejectsNonIntegerValue(): void {
    $contact = $this->createTestRecord('Contact');
    $group = $this->createTestRecord('Group');
    $this->createTestRecord('GroupContact', ['group_id' => $group['id'], 'contact_id' => $contact['id']]);

    $inGroup = Contact::get(FALSE)->addWhere('groups', 'IN', [$group['id']])->execute();
    $this->assertEquals([$contact['id']], $inGroup->column('id'));

    $this->expectException(\CRM_Core_Exception::class);
    Contact::get(FALSE)->addWhere('groups', 'IN', ['0) OR 1=1 -- '])->execute();
  }

}
