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
use Civi\Api4\Activity;
use Civi\Api4\CaseActivity;
use Civi\Api4\CiviCase;
use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\Relationship;
use Civi\Api4\RelationshipType;
use Civi\Test\ACLPermissionTrait;
use Civi\Test\HookInterface;

/**
 * @group headless
 */
class CaseTest extends Api4TestBase implements HookInterface {

  use ACLPermissionTrait;

  protected ?array $enableComponents = ['CiviCase'];

  public function tearDown(): void {
    \CRM_Utils_Hook::singleton()->reset();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    parent::tearDown();
  }

  public function testGetFields(): void {
    $fields = CiviCase::getFields(FALSE)
      ->setAction('create')
      ->setLoadOptions(['id', 'name', 'label'])
      ->execute()->indexBy('name');

    $encounterMediums = array_column($fields['medium_id']['options'], NULL, 'name');
    $this->assertArrayHasKey('in_person', $encounterMediums);
    $this->assertEquals(['name', 'label', 'description'], $fields['medium_id']['suffixes']);

    $this->assertSame('Number', $fields['duration']['input_type']);
    $this->assertSame('Text', $fields['location']['input_type']);
    $this->assertSame('EntityRef', $fields['creator_id']['input_type']);
    $this->assertSame('user_contact_id', $fields['creator_id']['default_value']);
  }

  public function testCreateUsingLoggedInUser(): void {
    $uid = $this->createLoggedInUser();

    $contactID = $this->createTestRecord('Contact')['id'];

    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    $relationships = Relationship::get(FALSE)
      ->addWhere('case_id', '=', $case['id'])
      ->execute();

    $this->assertCount(1, $relationships);
    $this->assertEquals($uid, $relationships[0]['contact_id_b']);
    $this->assertEquals($contactID, $relationships[0]['contact_id_a']);
  }

  public function testCaseManagerId(): void {
    $uid = $this->createLoggedInUser();
    $contactID = $this->createTestRecord('Contact')['id'];

    // housing_support's "Homeless Services Coordinator" role has both
    // creator=1 and manager=1, so opening the case as the logged-in user
    // makes them both the creator and the case manager.
    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id')
      ->execute()
      ->single();

    $this->assertEquals($uid, $result['case_manager_id']);
  }

  public function testCaseManagerImplicitJoinContact(): void {
    $uid = $this->createLoggedInUser();
    $userContact = \Civi\Api4\Contact::get(FALSE)->addWhere('id', '=', $uid)->execute()->single();
    $contactID = $this->createTestRecord('Contact')['id'];

    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();

    $this->assertEquals($uid, $result['case_manager_id']);
    $this->assertArrayHasKey('case_manager_id.display_name', $result);
    $this->assertEquals($userContact['display_name'], $result['case_manager_id.display_name']);
  }

  public function testCaseManagerIdNullWhenCaseTypeHasNoManagerRole(): void {
    $uid = $this->createLoggedInUser();
    $contactID = $this->createTestRecord('Contact')['id'];

    // Same shape as the default test CaseType definition, except the
    // "Parent of" role is only flagged as creator, not manager - so no
    // relationship type/direction is configured as the case manager role
    // for this case type at all.
    $caseType = $this->createTestRecord('CaseType', [
      'title' => 'Test Case Type No Manager',
      'name' => 'test_case_type_no_manager',
      'definition' => [
        'activityTypes' => [
          ['name' => 'Open Case', 'max_instances' => 1],
          ['name' => 'Follow up'],
        ],
        'activitySets' => [
          [
            'name' => 'standard_timeline',
            'label' => 'Standard Timeline',
            'timeline' => 1,
            'activityTypes' => [
              ['name' => 'Open Case', 'status' => 'Completed'],
            ],
          ],
        ],
        'caseRoles' => [
          ['name' => 'Parent of', 'creator' => 1],
        ],
      ],
    ]);

    $case = $this->createTestRecord('Case', [
      'case_type_id' => $caseType['id'],
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    // The creator relationship still exists (Parent of, creator=1)...
    $relationships = Relationship::get(FALSE)
      ->addWhere('case_id', '=', $case['id'])
      ->execute();
    $this->assertCount(1, $relationships);
    $this->assertEquals($uid, $relationships[0]['contact_id_b']);

    // ...but since no role on this case type is flagged as manager,
    // case_manager_id has nothing to resolve to.
    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id')
      ->execute()
      ->single();

    $this->assertNull($result['case_manager_id']);
  }

  public function testCaseManagerIdUpdatesWhenCaseTypeManagerRoleChanges(): void {
    $uid = $this->createLoggedInUser();
    $client = $this->createTestRecord('Contact');
    $otherManager = $this->createTestRecord('Contact', [
      'contact_type' => 'Organization',
      'organization_name' => 'Org Manager',
    ]);

    $definition = [
      'activityTypes' => [
        ['name' => 'Open Case', 'max_instances' => 1],
        ['name' => 'Follow up'],
      ],
      'activitySets' => [
        [
          'name' => 'standard_timeline',
          'label' => 'Standard Timeline',
          'timeline' => 1,
          'activityTypes' => [
            ['name' => 'Open Case', 'status' => 'Completed'],
          ],
        ],
      ],
      'caseRoles' => [
        ['name' => 'Parent of', 'creator' => 1, 'manager' => 1],
        ['name' => 'Employer of'],
      ],
    ];

    $caseType = $this->createTestRecord('CaseType', [
      'title' => 'Test Case Type Role Change',
      'name' => 'test_case_type_role_change',
      'definition' => $definition,
    ]);

    $case = $this->createTestRecord('Case', [
      'case_type_id' => $caseType['id'],
      'creator_id' => 'user_contact_id',
      'contact_id' => $client['id'],
    ]);

    $employeeRelType = RelationshipType::get(FALSE)
      ->addWhere('name_a_b', '=', 'Employee of')
      ->execute()
      ->single();

    $this->createTestRecord('Relationship', [
      'contact_id_a' => $client['id'],
      'contact_id_b' => $otherManager['id'],
      'relationship_type_id' => $employeeRelType['id'],
      'case_id' => $case['id'],
    ]);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id')
      ->execute()
      ->single();
    $this->assertSame($uid, $result['case_manager_id']);

    // Switch the manager role on the case type; metadata cache should be invalidated.
    $definition['caseRoles'] = [
      ['name' => 'Parent of', 'creator' => 1],
      ['name' => 'Employer of', 'manager' => 1],
    ];
    \Civi\Api4\CaseType::update(FALSE)
      ->addWhere('id', '=', $caseType['id'])
      ->addValue('definition', $definition)
      ->execute();

    $updatedResult = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id')
      ->execute()
      ->single();
    $this->assertSame($otherManager['id'], $updatedResult['case_manager_id']);
  }

  public function testCaseManagerPermissionsAndAcl(): void {
    $this->createLoggedInUser();
    $client = $this->createTestRecord('Contact', [
      'contact_type' => 'Individual',
      'first_name' => 'Case',
      'last_name' => 'Client',
    ]);
    $manager = $this->createTestRecord('Contact', [
      'contact_type' => 'Individual',
      'first_name' => 'Case',
      'last_name' => 'Manager',
    ]);

    $case = $this->createTestRecord('Case', [
      'creator_id' => $manager['id'],
      'contact_id' => $client['id'],
    ]);

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access all cases and activities',
      'view all contacts',
    ];

    $result = CiviCase::get()
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertSame($manager['id'], $result['case_manager_id']);
    $this->assertSame($manager['display_name'], $result['case_manager_id.display_name']);

    // Trashed manager should be NULL unless user has 'access deleted contacts'.
    Contact::delete(FALSE)
      ->addWhere('id', '=', $manager['id'])
      ->setUseTrash(TRUE)
      ->execute();

    $trashedResult = CiviCase::get()
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertNull($trashedResult['case_manager_id']);
    $this->assertNull($trashedResult['case_manager_id.display_name']);

    \CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'access deleted contacts';
    $withDeletedPermResult = CiviCase::get()
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertSame($manager['id'], $withDeletedPermResult['case_manager_id']);
    $this->assertSame($manager['display_name'], $withDeletedPermResult['case_manager_id.display_name']);

    // Restore manager and test contact ACL hiding the manager contact.
    Contact::update(FALSE)
      ->addWhere('id', '=', $manager['id'])
      ->addValue('is_deleted', FALSE)
      ->execute();

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'access all cases and activities',
    ];
    \CRM_ACL_BAO_Cache::resetCache();
    $this->allowedContacts = [$client['id']];
    \CRM_Utils_Hook::singleton()->setHook('civicrm_aclWhereClause', [$this, 'aclWhereMultipleContacts']);

    $aclHiddenResult = CiviCase::get()
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertNull($aclHiddenResult['case_manager_id']);
    $this->assertNull($aclHiddenResult['case_manager_id.display_name']);

    \CRM_ACL_BAO_Cache::resetCache();
    unset(\Civi::$statics['CRM_Contact_BAO_Contact_Permission']);
    $this->allowedContacts = [$client['id'], $manager['id']];
    $aclAllowedResult = CiviCase::get()
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertSame($manager['id'], $aclAllowedResult['case_manager_id']);
    $this->assertSame($manager['display_name'], $aclAllowedResult['case_manager_id.display_name']);
  }

  public function testCaseManagerSubqueryIgnoresUnparseableCaseTypeXml(): void {
    $uid = $this->createLoggedInUser();
    $client = $this->createTestRecord('Contact');
    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $client['id'],
    ]);

    $badCaseType = $this->createTestRecord('CaseType', [
      'title' => 'Broken XML Case Type',
      'name' => 'broken_xml_case_type',
    ]);
    // Write malformed XML directly so it bypasses CaseType BAO serialization.
    \CRM_Core_DAO::executeQuery(
      'UPDATE civicrm_case_type SET definition = %1 WHERE id = %2',
      [1 => ['<CaseType><broken', 'String'], 2 => [$badCaseType['id'], 'Integer']]
    );
    \CRM_Case_XMLRepository::singleton()->flush();
    \Civi::cache('metadata')->clear();

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('case_manager_id', 'case_manager_id.display_name')
      ->execute()
      ->single();
    $this->assertSame($uid, $result['case_manager_id']);
  }

  public function testCaseRoleFieldsForCaseManager(): void {
    $uid = $this->createLoggedInUser();
    $contactID = $this->createTestRecord('Contact')['id'];

    // housing_support's "Homeless Services Coordinator" role has both
    // creator=1 and manager=1, so opening the case as the logged-in user
    // makes them both the creator and the case manager.
    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    $expectedRole = $this->getExpectedCaseRole($case['id'], $uid);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('my_case_role', 'is_my_case', 'is_my_managed_case')
      ->execute()
      ->single();

    $this->assertEquals($expectedRole, $result['my_case_role']);
    $this->assertTrue($result['is_my_case']);
    $this->assertTrue($result['is_my_managed_case']);
  }

  public function testCaseRoleFieldsForUninvolvedUser(): void {
    $this->createLoggedInUser();
    $contactID = $this->createTestRecord('Contact')['id'];
    $otherContactID = $this->createTestRecord('Contact')['id'];

    // The case is opened by a different contact, so the logged-in user has
    // no relationship to it at all.
    $case = $this->createTestRecord('Case', [
      'creator_id' => $otherContactID,
      'contact_id' => $contactID,
    ]);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('my_case_role', 'is_my_case', 'is_my_managed_case')
      ->execute()
      ->single();

    $this->assertNull($result['my_case_role']);
    $this->assertFalse($result['is_my_case']);
    $this->assertFalse($result['is_my_managed_case']);
  }

  public function testCaseRoleFieldsForInvolvedNonManager(): void {
    $this->createLoggedInUser();
    $contactID = $this->createTestRecord('Contact')['id'];

    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $contactID,
    ]);

    // Switch the logged-in user to a second contact who holds housing_support's
    // "Health Services Coordinator" role on the same case - a role that's
    // neither creator nor manager, so they're involved without managing it.
    $coordinatorID = $this->createLoggedInUser();
    $relationshipTypeID = RelationshipType::get(FALSE)
      ->addWhere('label_b_a', '=', 'Health Services Coordinator')
      ->addSelect('id')
      ->execute()->single()['id'];
    $relationship = $this->createTestRecord('Relationship', [
      'relationship_type_id' => $relationshipTypeID,
      'contact_id_a' => $contactID,
      'contact_id_b' => $coordinatorID,
      'case_id' => $case['id'],
      'is_active' => TRUE,
    ]);

    $expectedRole = $this->getExpectedCaseRole($case['id'], $coordinatorID, $relationship['id']);

    $result = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->addSelect('my_case_role', 'is_my_case', 'is_my_managed_case')
      ->execute()
      ->single();

    $this->assertEquals($expectedRole, $result['my_case_role']);
    $this->assertTrue($result['is_my_case']);
    $this->assertFalse($result['is_my_managed_case']);
  }

  /**
   * Mirrors CaseRoleSpecProvider::renderMyCaseRoleSql()'s direction logic:
   * the role label is read from whichever side of the relationship type
   * the given user occupies, rather than assuming a fixed label column.
   */
  private function getExpectedCaseRole(int $caseID, int $userID, ?int $relationshipID = NULL): ?string {
    $query = Relationship::get(FALSE)
      ->addWhere('case_id', '=', $caseID)
      ->addSelect('contact_id_b', 'relationship_type_id.label_a_b', 'relationship_type_id.label_b_a');
    if ($relationshipID) {
      $query->addWhere('id', '=', $relationshipID);
    }
    $relationship = $query->execute()->single();

    return $relationship['contact_id_b'] == $userID
      ? $relationship['relationship_type_id.label_a_b']
      : $relationship['relationship_type_id.label_b_a'];
  }

  public function testCaseActivity(): void {
    $case1 = $this->createTestRecord('Case');
    $case2 = $this->createTestRecord('Case');

    $activity1 = $this->createTestRecord('Activity', [
      'case_id' => $case1['id'],
    ]);

    $activity2 = $this->createTestRecord('Activity', [
      'case_id' => $case2['id'],
    ]);

    $get1 = Activity::get(FALSE)
      ->addWhere('case_id', '=', $case1['id'])
      ->execute()
      ->column('id');

    $this->assertContains($activity1['id'], $get1);
    $this->assertNotContains($activity2['id'], $get1);

    Activity::update(FALSE)
      ->addWhere('id', '=', $activity1['id'])
      ->addValue('case_id', $case2['id'])
      ->execute();

    // Both activities now belong to case 2
    $get2 = CaseActivity::get(FALSE)
      ->addWhere('case_id', '=', $case2['id'])
      ->execute()
      ->column('activity_id');
    $this->assertContains($activity1['id'], $get2);
    $this->assertContains($activity2['id'], $get2);

    // Ensure it's been moved out of case 1
    $get1 = CaseActivity::get(FALSE)
      ->addWhere('case_id', '=', $case1['id'])
      ->execute()
      ->column('activity_id');
    $this->assertNotContains($activity1['id'], $get1);

    Activity::update(FALSE)
      ->addWhere('id', '=', $activity1['id'])
      ->addValue('case_id', NULL)
      ->execute();

    // Activity 1 has been removed
    $get2 = CaseActivity::get(FALSE)
      ->addWhere('case_id', '=', $case2['id'])
      ->execute()
      ->column('activity_id');
    $this->assertNotContains($activity1['id'], $get2);
    $this->assertContains($activity2['id'], $get2);
  }

  public function testMultipleCaseActivity(): void {
    $case1 = $this->createTestRecord('Case');
    $case2 = $this->createTestRecord('Case');

    $activity = $this->createTestRecord('Activity', [
      'case_id' => [$case1['id'], $case2['id']],
    ]);

    $get1 = CaseActivity::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute()
      ->column('case_id');
    $this->assertCount(2, $get1);
    $this->assertContains($case1['id'], $get1);
    $this->assertContains($case2['id'], $get1);

    // Ensure updating the activity doesn't change the case assoc
    Activity::update(FALSE)
      ->addValue('id', $activity['id'])
      ->execute();

    $get1 = CaseActivity::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute()
      ->column('case_id');
    $this->assertCount(2, $get1);
    $this->assertContains($case1['id'], $get1);
    $this->assertContains($case2['id'], $get1);

    // Delete the case assoc
    Activity::update(FALSE)
      ->addValue('id', $activity['id'])
      ->addValue('case_id', [])
      ->execute();

    $get1 = CaseActivity::get(FALSE)
      ->addWhere('activity_id', '=', $activity['id'])
      ->execute();
    $this->assertCount(0, $get1);
  }

  public function testCaseActivityPermission(): void {
    $case1 = $this->createTestRecord('Case')['id'];
    $userId = $this->createLoggedInUser();
    $case2 = $this->createTestRecord('Case', [
      'creator_id' => $userId,
    ])['id'];

    $act1 = $this->createTestRecord('Activity', [
      'case_id' => $case1,
    ])['id'];
    $act2 = $this->createTestRecord('Activity', [
      'case_id' => $case2,
    ])['id'];
    $act3 = $this->createTestRecord('Activity')['id'];

    // No CiviCase permission
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
    ];

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2, $act3])
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($act3, $result[0]);
    try {
      CiviCase::get()->execute();
      $this->fail('Expected UnauthorizedException');
    }
    catch (UnauthorizedException $e) {
    }

    // Without any CiviCase permission, ensure `case_id` in the where clause doesn't cause errors
    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2, $act3])
      ->addWhere('case_id', 'IS EMPTY')
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($act3, $result[0]);

    // CiviCase permission limited to "my cases"
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'access my cases and activities',
    ];

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2])
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($act2, $result[0]);
    $result = CiviCase::get()
      ->addWhere('id', 'IN', [$case1, $case2])
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($case2, $result[0]);

    // CiviCase permission for all non-deleted cases
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'access all cases and activities',
    ];

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2])
      ->execute()->column('id');
    $this->assertCount(2, $result);
    $result = CiviCase::get()
      ->addWhere('id', 'IN', [$case1, $case2])
      ->execute()->column('id');
    $this->assertCount(2, $result);

    CiviCase::update(FALSE)
      ->addWhere('id', '=', $case2)
      ->addValue('is_deleted', TRUE)
      ->execute();

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2])
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($act1, $result[0]);
    $result = CiviCase::get()
      ->addWhere('id', 'IN', [$case1, $case2])
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($case1, $result[0]);

    // CiviCase permission for all contacts and cases
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'access deleted contacts',
      'access all cases and activities',
      'administer CiviCase',
    ];

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2])
      ->execute()->column('id');
    $this->assertCount(2, $result);
    $result = CiviCase::get()
      ->addWhere('id', 'IN', [$case1, $case2])
      ->execute()->column('id');
    $this->assertCount(2, $result);

    $result = Activity::get()
      ->addWhere('id', 'IN', [$act1, $act2, $act3])
      ->addWhere('case_id', 'IS EMPTY')
      ->execute()->column('id');
    $this->assertCount(1, $result);
    $this->assertEquals($act3, $result[0]);
  }

  public function testCaseActivityJoin(): void {
    $case1 = $this->createTestRecord('Case')['id'];
    $case2 = $this->createTestRecord('Case')['id'];
    $acts = $this->saveTestRecords('Activity', [
      'records' => [
        ['subject' => 'A'],
        ['subject' => 'B'],
        ['subject' => 'C'],
        ['subject' => 'D'],
        ['subject' => 'F', 'case_id' => $case2],
      ],
      'defaults' => ['case_id' => $case1],
    ])->column('id');

    $result = Activity::get(FALSE)
      ->addWhere('id', 'IN', $acts)
      ->addJoin('Case AS Activity_CaseActivity_Case_01', 'LEFT', 'CaseActivity', ['Activity_CaseActivity_Case_01.activity_id', '=', 'id'])
      ->addGroupBy('id')
      ->addGroupBy('Activity_CaseActivity_Case_01.id')
      ->addSelect('subject', 'Activity_CaseActivity_Case_01.id')
      ->execute()->column('Activity_CaseActivity_Case_01.id', 'subject');

    $this->assertEquals(['A' => $case1, 'B' => $case1, 'C' => $case1, 'D' => $case1, 'F' => $case2], $result);

    $result = Activity::get(FALSE)
      ->addWhere('id', 'IN', $acts)
      ->addWhere('Activity_CaseActivity_Case_01.id', '=', $case1)
      ->addJoin('Case AS Activity_CaseActivity_Case_01', 'LEFT', 'CaseActivity', ['Activity_CaseActivity_Case_01.activity_id', '=', 'id'])
      ->addGroupBy('id')
      ->addGroupBy('Activity_CaseActivity_Case_01.id')
      ->addSelect('subject', 'Activity_CaseActivity_Case_01.id')
      ->execute()->column('Activity_CaseActivity_Case_01.id', 'subject');

    $this->assertEquals(['A' => $case1, 'B' => $case1, 'C' => $case1, 'D' => $case1], $result);
  }

  public function testFileActivityOnInaccessibleCase(): void {
    $otherCase = $this->createTestRecord('Case')['id'];
    $userId = $this->createLoggedInUser();
    $myCases = $this->saveTestRecords('Case', [
      'records' => [[], []],
      'defaults' => ['creator_id' => $userId],
    ])->column('id');
    $activity = $this->createTestRecord('Activity', [
      'source_contact_id' => $userId,
      'case_id' => $myCases[0],
    ])['id'];
    $otherActivity = $this->createTestRecord('Activity', [
      'source_contact_id' => $userId,
      'case_id' => [$otherCase, $myCases[0]],
    ])['id'];

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'view all contacts',
      'edit all contacts',
      'view all activities',
      'access my cases and activities',
    ];

    Activity::update()
      ->addWhere('id', '=', $activity)
      ->addValue('case_id', $myCases[1])
      ->execute();
    $this->assertSame([$myCases[1]], $this->getCaseIds($activity));

    $writes = [
      'update by id' => Activity::update()->addWhere('id', '=', $activity)->addValue('case_id', $otherCase),
      'batch update' => Activity::update()->addWhere('id', 'IN', [$activity])->addValue('case_id', $otherCase),
      'multiple cases' => Activity::update()->addWhere('id', '=', $activity)->addValue('case_id', [$myCases[0], $otherCase]),
      'save' => Activity::save()->addRecord(['id' => $activity, 'case_id' => $otherCase]),
      'create' => Activity::create()->setValues([
        'activity_type_id:name' => 'Meeting',
        'source_contact_id' => $userId,
        'case_id' => $otherCase,
      ]),
    ];
    foreach ($writes as $description => $write) {
      try {
        $write->execute();
        $this->fail("Expected UnauthorizedException: $description");
      }
      catch (UnauthorizedException $e) {
        $this->assertSame([$myCases[1]], $this->getCaseIds($activity), $description);
      }
    }

    // Saving other values with the existing cases is not blocked
    Activity::update()
      ->addWhere('id', '=', $otherActivity)
      ->addValue('case_id', [$otherCase, $myCases[0]])
      ->addValue('subject', 'Changed')
      ->execute();
    $this->assertCount(2, $this->getCaseIds($otherActivity));

    \CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'access all cases and activities';
    Activity::update()
      ->addWhere('id', '=', $activity)
      ->addValue('case_id', $otherCase)
      ->execute();
    $this->assertSame([$otherCase], $this->getCaseIds($activity));
  }

  private function getCaseIds(int $activityId): array {
    return CaseActivity::get(FALSE)
      ->addWhere('activity_id', '=', $activityId)
      ->execute()->column('case_id');
  }

  public function testCaseSoftDelete(): void {
    // Create a case with a relationship and activity
    $case = $this->createTestRecord('Case');

    $activity = $this->createTestRecord('Activity', [
      'case_id' => $case['id'],
      'subject' => 'Test Activity',
    ]);

    // Get the relationship created with the case
    $relationships = Relationship::get(FALSE)
      ->addWhere('case_id', '=', $case['id'])
      ->execute();
    $relationshipId = $relationships[0]['id'];

    // Delete the case with useTrash = TRUE
    CiviCase::delete(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->setUseTrash(TRUE)
      ->execute();

    // Assert the case still exists but is_deleted = TRUE
    $deletedCase = CiviCase::get(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->execute()->single();
    $this->assertTrue($deletedCase['is_deleted']);

    // Assert the activity still exists but is_deleted = TRUE
    $deletedActivity = Activity::get(FALSE)
      ->addWhere('id', '=', $activity['id'])
      ->execute()->single();
    $this->assertTrue($deletedActivity['is_deleted']);

    // Assert the relationship still exists but is_active = FALSE
    $deletedRelationship = Relationship::get(FALSE)
      ->addWhere('id', '=', $relationshipId)
      ->execute()->single();
    $this->assertFalse($deletedRelationship['is_active']);
  }

  public function testCaseDeleteDeletesEntityTags(): void {
    $case = $this->createTestRecord('Case');
    $tag = $this->createTestRecord('Tag', [
      'used_for' => ['civicrm_case'],
    ]);
    $entityTag = $this->createTestRecord('EntityTag', [
      'entity_table' => 'civicrm_case',
      'entity_id' => $case['id'],
      'tag_id' => $tag['id'],
    ]);

    // Move to trash
    CiviCase::delete(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->setUseTrash(TRUE)
      ->execute();

    $remaining = EntityTag::get(FALSE)
      ->addWhere('id', '=', $entityTag['id'])
      ->execute();
    $this->assertCount(1, $remaining);

    // Hard delete
    CiviCase::delete(FALSE)
      ->addWhere('id', '=', $case['id'])
      ->setUseTrash(FALSE)
      ->execute();

    $remaining = EntityTag::get(FALSE)
      ->addWhere('id', '=', $entityTag['id'])
      ->execute();
    $this->assertCount(0, $remaining);
  }

}
