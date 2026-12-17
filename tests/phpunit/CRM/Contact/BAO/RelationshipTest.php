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

use Civi\Api4\Relationship;

/**
 * Test class for CRM_Contact_BAO_Relationship
 *
 * @package CiviCRM
 * @group headless
 */
class CRM_Contact_BAO_RelationshipTest extends CiviUnitTestCase {

  /**
   * Tears down the fixture, for example, closes a network connection.
   *
   * This method is called after a test is executed.
   *
   * @throws \CRM_Core_Exception
   */
  protected function tearDown(): void {
    $this->quickCleanup([
      'civicrm_relationship_type',
      'civicrm_relationship',
      'civicrm_contact',
    ]);

    parent::tearDown();
  }

  /**
   * Test that permissioned contacts are found through any of several relationship types.
   */
  public function testGetPermissionedContactsWithSeveralRelationshipTypes(): void {
    $firstTypeID = $this->relationshipTypeCreate(['name_a_b' => 'First type of', 'name_b_a' => 'First type for']);
    $secondTypeID = $this->relationshipTypeCreate(['name_a_b' => 'Second type of', 'name_b_a' => 'Second type for']);
    $individualID = $this->individualCreate();
    $organizationID = $this->organizationCreate();
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organizationID,
      'relationship_type_id' => $secondTypeID,
      'is_permission_a_b' => 1,
    ]);

    $contacts = CRM_Contact_BAO_Relationship::getPermissionedContacts($individualID, "$firstTypeID,$secondTypeID");
    $this->assertSame([$organizationID], array_keys($contacts));
  }

  /**
   * Test Relationship Type Options Will Return Specified Type
   *
   * @throws \CRM_Core_Exception
   */
  public function testRelationshipTypeOptionsWillReturnSpecifiedType(): void {
    $orgToOrgType = 'A_B_relationship';
    $orgToOrgReverseType = 'B_A_relationship';
    $this->callAPISuccess('RelationshipType', 'create', [
      'name_a_b' => $orgToOrgType,
      'name_b_a' => $orgToOrgReverseType,
      'contact_type_a' => 'Organization',
      'contact_type_b' => 'Organization',
    ]);

    $result = civicrm_api3('Relationship', 'getoptions', [
      'field' => 'relationship_type_id',
      'is_form' => TRUE,
      'contact_type' => 'Organization',
    ]);
    $this->assertContains($orgToOrgType, $result['values']);
    $this->assertContains($orgToOrgReverseType, $result['values']);

    $result = civicrm_api3('Relationship', 'getoptions', [
      'field' => 'relationship_type_id',
      'is_form' => TRUE,
      'contact_type' => 'Individual',
    ]);

    $this->assertNotContains($orgToOrgType, $result['values']);
    $this->assertNotContains($orgToOrgReverseType, $result['values']);
  }

  public function testContactIdAndRelationshipIdWillBeUsedInFilter(): void {
    $individual = civicrm_api3('Contact', 'create', [
      'display_name' => 'Individual A',
      'contact_type' => 'Individual',
    ]);
    $organization = civicrm_api3('Contact', 'create', [
      'organization_name' => 'Organization B',
      'contact_type' => 'Organization',
    ]);

    $personToOrgType = 'A_B_relationship';
    $orgToPersonType = 'B_A_relationship';

    $orgToPersonTypeId = civicrm_api3('RelationshipType', 'create', [
      'name_a_b' => $personToOrgType,
      'name_b_a' => $orgToPersonType,
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Organization',
    ])['id'];

    $personToPersonType = 'A_B_alt_relationship';
    $personToPersonReverseType = 'B_A_alt_relationship';

    civicrm_api3('RelationshipType', 'create', [
      'name_a_b' => $personToPersonType,
      'name_b_a' => $personToPersonReverseType,
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ]);

    // create a relationship individual => organization
    $relationship = civicrm_api3('Relationship', 'create', [
      'contact_id_a' => $individual['id'],
      'contact_id_b' => $organization['id'],
      'relationship_type_id' => $orgToPersonTypeId,
    ]);

    $options = civicrm_api3('Relationship', 'getoptions', [
      'field' => 'relationship_type_id',
      'is_form' => TRUE,
      'relationship_id' => (string) $relationship['id'],
      'contact_id' => $individual['id'],
    ]);

    // for this relationship only individual=>organization is possible
    $this->assertContains($personToOrgType, $options['values']);
    $this->assertNotContains($orgToPersonType, $options['values']);

    // by passing relationship ID we know that the "B" side is an organization
    $this->assertNotContains($personToPersonType, $options['values']);
    $this->assertNotContains($personToPersonReverseType, $options['values']);

    $options = civicrm_api3('Relationship', 'getoptions', [
      'field' => 'relationship_type_id',
      'is_form' => TRUE,
      'contact_id' => $individual['id'],
    ]);

    // for this result we only know that "A" must be an individual
    $this->assertContains($personToOrgType, $options['values']);
    $this->assertNotContains($orgToPersonType, $options['values']);

    // unlike when we pass relationship type ID there is no filter by "B" type
    $this->assertContains($personToPersonType, $options['values']);
    $this->assertContains($personToPersonReverseType, $options['values']);
  }

  /**
   * Test removeRelationshipTypeDuplicates method.
   *
   * @dataProvider getRelationshipTypeDuplicates
   */
  public function testRemoveRelationshipTypeDuplicates($relationshipTypeList, $suffix, $expected, $description) {
    $result = CRM_Contact_BAO_Relationship::removeRelationshipTypeDuplicates($relationshipTypeList, $suffix);
    $this->assertEquals($expected, $result, "Failure on set '$description'");
  }

  public static function getRelationshipTypeDuplicates() {
    $relationshipTypeList = [
      '1_a_b' => 'duplicate one',
      '1_b_a' => 'duplicate one',
      '2_a_b' => 'two a',
      '2_b_a' => 'two b',
    ];
    $data = [
      [
        $relationshipTypeList,
        'a_b',
        [
          '1_a_b' => 'duplicate one',
          '2_a_b' => 'two a',
          '2_b_a' => 'two b',
        ],
        'With suffix a_b',
      ],
      [
        $relationshipTypeList,
        'b_a',
        [
          '1_b_a' => 'duplicate one',
          '2_a_b' => 'two a',
          '2_b_a' => 'two b',
        ],
        'With suffix b_a',
      ],
      [
        $relationshipTypeList,
        NULL,
        [
          '1_a_b' => 'duplicate one',
          '2_a_b' => 'two a',
          '2_b_a' => 'two b',
        ],
        'With suffix NULL',
      ],
      [
        $relationshipTypeList,
        NULL,
        [
          '1_a_b' => 'duplicate one',
          '2_a_b' => 'two a',
          '2_b_a' => 'two b',
        ],
        'With suffix "" (empty string)',
      ],
    ];
    return $data;
  }

  /**
   * Test that two similar memberships are not created for two relationships
   *
   * @throws \CRM_Core_Exception
   */
  public function testSingleMembershipForTwoRelationships(): void {
    $individualID = $this->individualCreate(['display_name' => 'Individual A']);
    $organisationID = $this->organizationCreate(['organization_name' => 'Organization B']);
    $membershipOrganisationID = $this->organizationCreate(['organization_name' => 'Membership Organization']);
    $orgToPersonTypeId1 = $this->relationshipTypeCreate(['name_a_b' => 'Inherited_Relationship_1_A_B', 'name_b_a' => 'Inherited_Relationship_1_B_A']);
    $orgToPersonTypeId2 = $this->relationshipTypeCreate(['name_a_b' => 'Inherited_Relationship_2_A_B', 'name_b_a' => 'Inherited_Relationship_2_B_A']);

    $membershipType = $this->callAPISuccess('MembershipType', 'create', [
      'member_of_contact_id' => $membershipOrganisationID,
      'financial_type_id' => 'Member Dues',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'name' => 'Inherited Membership',
      'relationship_type_id' => [$orgToPersonTypeId1, $orgToPersonTypeId2],
      'relationship_direction' => ['b_a', 'b_a'],
    ]);
    $membershipType = $this->callAPISuccessGetSingle('MembershipType', ['id' => $membershipType['id']]);
    // Check the metadata worked....
    $this->assertEquals([$orgToPersonTypeId1, $orgToPersonTypeId2], $membershipType['relationship_type_id']);
    $this->assertEquals(['b_a', 'b_a'], $membershipType['relationship_direction']);

    $startDate = date('Y-m') . '-19';
    $joinDate = date('Y-m', strtotime('1 month ago')) . '-19';
    $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipType['id'],
      'contact_id' => $organisationID,
      'start_date' => $startDate,
      'join_date' => $joinDate,
    ]);

    $relationshipOne = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $orgToPersonTypeId1,
    ]);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);
    $relationshipTwo = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $orgToPersonTypeId2,
    ]);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);

    $inheritedMembership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $individualID]);
    $this->assertEquals($startDate, $inheritedMembership['start_date']);
    $this->assertEquals($joinDate, $inheritedMembership['join_date']);

    $this->callAPISuccessGetCount('Membership', ['contact_id' => $organisationID], 1);
    // Disable the relationship & check the membership is not removed because the other relationship is still valid.
    $relationshipOne['is_active'] = 0;
    $this->callAPISuccess('Relationship', 'create', array_merge($relationshipOne, ['is_active' => 0]));
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);

    $relationshipTwo['is_active'] = 0;
    $this->callAPISuccess('Relationship', 'create', $relationshipTwo);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 0);

    $relationshipOne['is_active'] = 1;
    $this->callAPISuccess('Relationship', 'create', $relationshipOne);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);

    $relationshipTwo['is_active'] = 1;
    $this->callAPISuccess('Relationship', 'create', $relationshipTwo);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);
    $this->callAPISuccess('Relationship', 'delete', ['id' => $relationshipTwo['id']]);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 1);
    $this->callAPISuccess('Relationship', 'delete', ['id' => $relationshipOne['id']]);
    $this->callAPISuccessGetCount('Membership', ['contact_id' => $individualID], 0);

  }

  /**
   * Test that an inherited membership is expired when its relationship type no longer matches.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipExpiresWhenRelationshipNoLongerMatches(): void {
    $individualID = $this->individualCreate();
    $organisationID = $this->organizationCreate();

    $inheritedRelationshipTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Inherited membership test A_B',
      'name_b_a' => 'Inherited membership test B_A',
    ]);
    $otherRelationshipTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Other relationship test A_B',
      'name_b_a' => 'Other relationship test B_A',
    ]);

    $membershipTypeID = $this->membershipTypeCreate([
      'name' => 'Inherited membership expiry test',
      'relationship_type_id' => [$inheritedRelationshipTypeID],
      'relationship_direction' => ['b_a'],
    ]);

    $today = date('Y-m-d');
    $ownerMembership = $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipTypeID,
      'contact_id' => $organisationID,
      'start_date' => $today,
      'join_date' => $today,
    ], 'owner');

    $relationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $inheritedRelationshipTypeID,
    ]);

    $inheritedMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ]);
    $this->assertSame(
      (int) $ownerMembership['id'],
      (int) $inheritedMembership['owner_membership_id'],
      'The membership should be inherited from the organization membership.'
    );
    $this->assertNotSame(
      $this->getMembershipStatusID('Expired'),
      (int) $inheritedMembership['status_id'],
      'The inherited membership should not start as Expired.'
    );

    // Update the relationship to a type that is not configured on the membership type.
    Relationship::save(FALSE)
      ->addRecord([
        'id' => $relationship['id'],
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $otherRelationshipTypeID,
      ])
      ->execute();

    $updatedMembership = $this->callAPISuccessGetSingle('Membership', [
      'id' => $inheritedMembership['id'],
    ]);
    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $updatedMembership['status_id'],
      'The inherited membership should be expired when the relationship no longer matches.'
    );
  }

  /**
   * Test that restoring a qualifying relationship reuses an expired inherited membership.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipRestoredWhenRelationshipMatchesAgain(): void {
    $individualID = $this->individualCreate();
    $organisationID = $this->organizationCreate();

    $inheritedRelationshipTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Restore inherited membership A_B',
      'name_b_a' => 'Restore inherited membership B_A',
    ]);
    $otherRelationshipTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Restore other relationship A_B',
      'name_b_a' => 'Restore other relationship B_A',
    ]);

    $membershipTypeID = $this->membershipTypeCreate([
      'name' => 'Inherited membership restore test',
      'relationship_type_id' => [$inheritedRelationshipTypeID],
      'relationship_direction' => ['b_a'],
    ]);

    $today = date('Y-m-d');
    $ownerMembership = $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipTypeID,
      'contact_id' => $organisationID,
      'start_date' => $today,
      'join_date' => $today,
    ], 'owner');

    $relationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $inheritedRelationshipTypeID,
    ]);

    $inheritedMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ]);
    $this->callAPISuccess('Membership', 'create', [
      'id' => $inheritedMembership['id'],
      'source' => 'Record-specific inherited membership source',
    ]);

    Relationship::save(FALSE)
      ->addRecord([
        'id' => $relationship['id'],
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $otherRelationshipTypeID,
      ])
      ->execute();
    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $inheritedMembership['id']])['status_id']
    );

    Relationship::save(FALSE)
      ->addRecord([
        'id' => $relationship['id'],
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $inheritedRelationshipTypeID,
      ])
      ->execute();

    $this->callAPISuccessGetCount('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ], 1);
    $restoredMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ]);
    $ownerStatusID = (int) $this->callAPISuccessGetSingle('Membership', ['id' => $ownerMembership['id']])['status_id'];
    $this->assertSame((int) $inheritedMembership['id'], (int) $restoredMembership['id']);
    $this->assertSame($ownerStatusID, (int) $restoredMembership['status_id']);
    $this->assertSame('Record-specific inherited membership source', $restoredMembership['source']);
  }

  /**
   * Test that a disabled alternative relationship does not prevent expiry.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipExpiresWhenAlternativeRelationshipIsDisabled(): void {
    $individualID = $this->individualCreate();
    $organisationID = $this->organizationCreate();

    $firstTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Disabled alternative first A_B',
      'name_b_a' => 'Disabled alternative first B_A',
    ]);
    $secondTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Disabled alternative second A_B',
      'name_b_a' => 'Disabled alternative second B_A',
    ]);
    $otherTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Disabled alternative other A_B',
      'name_b_a' => 'Disabled alternative other B_A',
    ]);
    $membershipTypeID = $this->membershipTypeCreate([
      'name' => 'Disabled alternative membership test',
      'relationship_type_id' => [$firstTypeID, $secondTypeID],
      'relationship_direction' => ['b_a', 'b_a'],
    ]);
    $today = date('Y-m-d');
    $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipTypeID,
      'contact_id' => $organisationID,
      'start_date' => $today,
      'join_date' => $today,
    ], 'owner');
    $firstRelationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $firstTypeID,
    ]);
    $secondRelationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $secondTypeID,
    ]);
    $this->callAPISuccess('Relationship', 'create', [
      'id' => $secondRelationship['id'],
      'is_active' => 0,
    ]);
    $inheritedMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ]);

    Relationship::save(FALSE)
      ->addRecord([
        'id' => $firstRelationship['id'],
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $otherTypeID,
      ])
      ->execute();

    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $inheritedMembership['id']])['status_id']
    );
  }

  /**
   * Test that a relationship in the opposite direction does not qualify.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipExpiresWhenOnlyOppositeDirectionMatches(): void {
    $individualID = $this->individualCreate();
    $organisationID = $this->organizationCreate();

    $inheritedTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Opposite direction inherited A_B',
      'name_b_a' => 'Opposite direction inherited B_A',
    ]);
    $oppositeTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Opposite direction other A_B',
      'name_b_a' => 'Opposite direction other B_A',
    ]);
    $membershipTypeID = $this->membershipTypeCreate([
      'name' => 'Opposite direction membership test',
      'relationship_type_id' => [$inheritedTypeID, $oppositeTypeID],
      'relationship_direction' => ['b_a', 'a_b'],
    ]);
    $today = date('Y-m-d');
    $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipTypeID,
      'contact_id' => $organisationID,
      'start_date' => $today,
      'join_date' => $today,
    ], 'owner');
    $relationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $inheritedTypeID,
    ]);
    $inheritedMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $individualID,
      'membership_type_id' => $membershipTypeID,
    ]);

    // An active alternative relationship whose direction is the opposite of
    // what the membership type requires must not prevent expiry either.
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organisationID,
      'relationship_type_id' => $oppositeTypeID,
    ]);
    $this->assertNotSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $inheritedMembership['id']])['status_id']
    );

    Relationship::save(FALSE)
      ->addRecord([
        'id' => $relationship['id'],
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $oppositeTypeID,
      ])
      ->execute();

    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $inheritedMembership['id']])['status_id']
    );
  }

  /**
   * Test that expiring an inherited membership expires its descendants.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipExpiryExpiresDescendants(): void {
    $ownerContactID = $this->organizationCreate();
    $middleContactID = $this->individualCreate();
    $childContactID = $this->individualCreate();

    $orgToIndividualTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Chain org to individual A_B',
      'name_b_a' => 'Chain org to individual B_A',
    ]);
    $individualToIndividualTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Chain individual to individual A_B',
      'name_b_a' => 'Chain individual to individual B_A',
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ]);
    $otherTypeID = $this->relationshipTypeCreate([
      'name_a_b' => 'Chain other type A_B',
      'name_b_a' => 'Chain other type B_A',
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Organization',
    ]);
    $membershipTypeID = $this->membershipTypeCreate([
      'name' => 'Inherited membership chain test',
      'relationship_type_id' => [$orgToIndividualTypeID, $individualToIndividualTypeID],
      'relationship_direction' => ['b_a', 'b_a'],
    ]);
    $today = date('Y-m-d');
    $this->createTestEntity('Membership', [
      'membership_type_id' => $membershipTypeID,
      'contact_id' => $ownerContactID,
      'start_date' => $today,
      'join_date' => $today,
    ], 'owner');

    $ownerRelationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $middleContactID,
      'contact_id_b' => $ownerContactID,
      'relationship_type_id' => $orgToIndividualTypeID,
    ]);
    $middleMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $middleContactID,
      'membership_type_id' => $membershipTypeID,
    ]);
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $childContactID,
      'contact_id_b' => $middleContactID,
      'relationship_type_id' => $individualToIndividualTypeID,
    ]);
    $childMembership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $childContactID,
      'membership_type_id' => $membershipTypeID,
    ]);
    $this->assertSame((int) $middleMembership['id'], (int) $childMembership['owner_membership_id']);

    Relationship::save(FALSE)
      ->addRecord([
        'id' => $ownerRelationship['id'],
        'contact_id_a' => $middleContactID,
        'contact_id_b' => $ownerContactID,
        'relationship_type_id' => $otherTypeID,
      ])
      ->execute();

    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $middleMembership['id']])['status_id']
    );
    $this->assertSame(
      $this->getMembershipStatusID('Expired'),
      (int) $this->callAPISuccessGetSingle('Membership', ['id' => $childMembership['id']])['status_id']
    );
  }

  /**
   * Test that expiry uses the Expired status name, not its editable label.
   *
   * @throws \CRM_Core_Exception
   */
  public function testInheritedMembershipExpiryUsesStatusName(): void {
    $expiredStatusID = $this->getMembershipStatusID('Expired');
    try {
      $this->callAPISuccess('MembershipStatus', 'get', [
        'name' => 'Expired',
        'api.MembershipStatus.create' => ['label' => 'Membership Expired'],
      ]);
      CRM_Member_PseudoConstant::flush();
      CRM_Core_PseudoConstant::flush();

      $individualID = $this->individualCreate();
      $organisationID = $this->organizationCreate();
      $inheritedTypeID = $this->relationshipTypeCreate([
        'name_a_b' => 'Renamed status inherited A_B',
        'name_b_a' => 'Renamed status inherited B_A',
      ]);
      $otherTypeID = $this->relationshipTypeCreate([
        'name_a_b' => 'Renamed status other A_B',
        'name_b_a' => 'Renamed status other B_A',
      ]);
      $membershipTypeID = $this->membershipTypeCreate([
        'name' => 'Renamed status membership test',
        'relationship_type_id' => [$inheritedTypeID],
        'relationship_direction' => ['b_a'],
      ]);
      $today = date('Y-m-d');
      $this->createTestEntity('Membership', [
        'membership_type_id' => $membershipTypeID,
        'contact_id' => $organisationID,
        'start_date' => $today,
        'join_date' => $today,
      ], 'owner');
      $relationship = $this->callAPISuccess('Relationship', 'create', [
        'contact_id_a' => $individualID,
        'contact_id_b' => $organisationID,
        'relationship_type_id' => $inheritedTypeID,
      ]);
      $inheritedMembership = $this->callAPISuccessGetSingle('Membership', [
        'contact_id' => $individualID,
        'membership_type_id' => $membershipTypeID,
      ]);

      Relationship::save(FALSE)
        ->addRecord([
          'id' => $relationship['id'],
          'contact_id_a' => $individualID,
          'contact_id_b' => $organisationID,
          'relationship_type_id' => $otherTypeID,
        ])
        ->execute();

      $this->assertSame(
        $expiredStatusID,
        (int) $this->callAPISuccessGetSingle('Membership', ['id' => $inheritedMembership['id']])['status_id']
      );
    }
    finally {
      $this->callAPISuccess('MembershipStatus', 'create', [
        'id' => $expiredStatusID,
        'label' => 'Expired',
      ]);
      CRM_Member_PseudoConstant::flush();
      CRM_Core_PseudoConstant::flush();
    }
  }

  /**
   * Test CRM_Contact_BAO_Relationship::add() function directly.
   *
   * In general it's preferred to use the Relationship-create api since it does
   * checks and such before calling add(). There are already some good tests
   * for the api, but since it does some more business logic after too the
   * tests might not be checking exactly the same thing.
   */
  public function testBAOAdd(): void {
    // add a new type
    $relationship_type_id_1 = $this->relationshipTypeCreate([
      'name_a_b' => 'Food poison tester is',
      'name_b_a' => 'Food poison tester for',
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ]);

    // add some people
    $contact_id_1 = $this->individualCreate();
    $contact_id_2 = $this->individualCreate([], 1);

    // create new relationship (using BAO)
    $params = [
      'relationship_type_id' => $relationship_type_id_1,
      'contact_id_a' => $contact_id_1,
      'contact_id_b' => $contact_id_2,
    ];
    $relationshipObj = CRM_Contact_BAO_Relationship::add($params);
    $this->assertEquals($relationshipObj->relationship_type_id, $relationship_type_id_1);
    $this->assertEquals($relationshipObj->contact_id_a, $contact_id_1);
    $this->assertEquals($relationshipObj->contact_id_b, $contact_id_2);
    $this->assertSame(1, $relationshipObj->is_active);

    // demonstrate PR 15103 - should fail before the patch and pass after
    $today = date('Ymd');
    $params = [
      'id' => $relationshipObj->id,
      'end_date' => $today,
    ];
    $relationshipObj = CRM_Contact_BAO_Relationship::add($params);
    $this->assertEquals($relationshipObj->relationship_type_id, $relationship_type_id_1);
    $this->assertEquals($relationshipObj->contact_id_a, $contact_id_1);
    $this->assertEquals($relationshipObj->contact_id_b, $contact_id_2);
    $this->assertSame('1', $relationshipObj->is_active);
    $this->assertEquals($relationshipObj->end_date, $today);
  }

  /**
   * This tests that you can disable an invalid relationship.
   * It is quite easy to end up with invalid relationships if you change contact subtypes.
   *
   * @return void
   * @throws \CRM_Core_Exception
   */
  public function testDisableInvalidRelationship(): void {
    $individualStaff = civicrm_api3('Contact', 'create', [
      'display_name' => 'Individual A',
      'contact_type' => 'Individual',
      'contact_sub_type' => 'Staff',
    ]);
    $individualStudent = civicrm_api3('Contact', 'create', [
      'display_name' => 'Individual B',
      'contact_type' => 'Individual',
      'contact_sub_type' => 'Student',
    ]);

    $personToOrgType = 'A_B_relationship';
    $orgToPersonType = 'B_A_relationship';

    $relationshipTypeID = civicrm_api3('RelationshipType', 'create', [
      'name_a_b' => $personToOrgType,
      'name_b_a' => $orgToPersonType,
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
      'contact_sub_type_a' => 'Staff',
      'contact_sub_type_b' => 'Student',
    ])['id'];

    // Create a relationship between the two individuals with sub types
    $relationship = Relationship::create(FALSE)
      ->addValue('contact_id_a', $individualStaff['id'])
      ->addValue('contact_id_b', $individualStudent['id'])
      ->addValue('relationship_type_id', $relationshipTypeID)
      ->execute()
      ->first();

    // This makes the relationship invalid because one contact sub type is no longer matching the required one
    civicrm_api3('Contact', 'create', [
      'id' => $individualStaff['id'],
      'contact_sub_type' => 'Parent',
    ]);

    // Check that we can disable the invalid relationship
    Relationship::update(FALSE)
      ->addValue('is_active', FALSE)
      ->addWhere('id', '=', $relationship['id'])
      ->execute();
  }

  /**
   * Test CRM_Contact_BAO_Relationship::createMultiple handling of valid, duplicate, and invalid relationships.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateMultiple(): void {
    $relTypeId = $this->relationshipTypeCreate([
      'name_a_b' => 'Individual_To_Individual_A_B',
      'name_b_a' => 'Individual_To_Individual_B_A',
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ]);

    $individualA = $this->individualCreate(['display_name' => 'Primary Individual A']);
    $individualBValid = $this->individualCreate(['display_name' => 'Secondary Individual Valid']);
    $individualBDuplicate = $this->individualCreate(['display_name' => 'Secondary Individual Duplicate']);
    $organizationBInvalid = $this->organizationCreate(['organization_name' => 'Secondary Org Invalid']);

    // Create existing relationship for duplicate check
    Relationship::create(FALSE)
      ->addValue('contact_id_a', $individualA)
      ->addValue('contact_id_b', $individualBDuplicate)
      ->addValue('relationship_type_id', $relTypeId)
      ->execute();

    // Call createMultiple with primaryContactLetter = 'a'
    $params = [
      'contact_id_a' => $individualA,
      'contact_id_b' => [$individualBValid, $individualBDuplicate, $organizationBInvalid],
      'relationship_type_id' => $relTypeId,
    ];

    $result = CRM_Contact_BAO_Relationship::createMultiple($params, 'a');

    $this->assertSame(1, $result['valid']);
    $this->assertSame(1, $result['duplicate']);
    $this->assertSame(1, $result['invalid']);
    $this->assertCount(1, $result['relationship_ids']);

    // Verify created relationship in DB
    $createdRel = Relationship::get(FALSE)
      ->addWhere('id', '=', $result['relationship_ids'][0])
      ->execute()
      ->first();
    $this->assertEquals($individualA, $createdRel['contact_id_a']);
    $this->assertEquals($individualBValid, $createdRel['contact_id_b']);

    // Call createMultiple with primaryContactLetter = 'b'
    $individualB = $this->individualCreate(['display_name' => 'Primary Individual B']);
    $individualAValid = $this->individualCreate(['display_name' => 'Secondary Individual A Valid']);
    $individualADuplicate = $this->individualCreate(['display_name' => 'Secondary Individual A Duplicate']);
    $organizationAInvalid = $this->organizationCreate(['organization_name' => 'Secondary Org A Invalid']);
    $organizationBInvalid = $this->organizationCreate(['organization_name' => 'Secondary Org B Invalid']);

    Relationship::create(FALSE)
      ->addValue('contact_id_a', $individualADuplicate)
      ->addValue('contact_id_b', $individualB)
      ->addValue('relationship_type_id', $relTypeId)
      ->execute();

    $paramsB = [
      'contact_id_a' => [$individualAValid, $individualADuplicate, $organizationAInvalid, $organizationBInvalid],
      'contact_id_b' => $individualB,
      'relationship_type_id' => $relTypeId,
    ];

    $resultB = CRM_Contact_BAO_Relationship::createMultiple($paramsB, 'b');

    $this->assertSame(1, $resultB['valid']);
    $this->assertSame(1, $resultB['duplicate']);
    $this->assertSame(2, $resultB['invalid']);
    $this->assertCount(1, $resultB['relationship_ids']);

    $createdRelB = Relationship::get(FALSE)
      ->addWhere('id', '=', $resultB['relationship_ids'][0])
      ->execute()
      ->first();
    $this->assertEquals($individualAValid, $createdRelB['contact_id_a']);
    $this->assertEquals($individualB, $createdRelB['contact_id_b']);
  }

}
