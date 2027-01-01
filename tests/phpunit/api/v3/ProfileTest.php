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

use Civi\Api4\EntityBatch;
use Civi\Api4\FinancialTrxn;
use Civi\Api4\Membership;

/**
 *  Test APIv3 civicrm_profile_* functions
 *
 * @package   CiviCRM
 * @group headless
 */
class api_v3_ProfileTest extends CiviUnitTestCase {
  protected $_apiversion = 3;
  use CRMTraits_Custom_CustomDataTrait;

  protected $_profileID = 0;

  protected $_membershipTypeID;

  protected $_contactID;

  /**
   * Set up for test.
   */
  public function setUp(): void {
    parent::setUp();
    $countryLimit = Civi::settings()->get('countryLimit');
    $countryLimit[1] = 1013;
    Civi::settings()->set('countryLimit', $countryLimit);

    $this->createLoggedInUser();
    $this->_membershipTypeID = $this->membershipTypeCreate();
  }

  /**
   * Cleanup after test.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup([
      'civicrm_contact',
      'civicrm_phone',
      'civicrm_address',
      'civicrm_uf_match',
      'civicrm_im',
      'civicrm_website',
      'civicrm_email',
      'civicrm_batch',
      'civicrm_entity_batch',
    ], TRUE);
    CRM_Core_DAO::executeQuery(" DELETE FROM civicrm_uf_group WHERE id = $this->_profileID OR name = 'test_contact_activity_profile'");
    parent::tearDown();
  }

  /**
   * Check with success.
   */
  public function testProfileGet(): void {
    $profileFieldValues = $this->createIndividualContact();
    $expected = reset($profileFieldValues);
    $contactId = key($profileFieldValues);
    $params = [
      'profile_id' => $this->_profileID,
      'contact_id' => $contactId,
    ];
    $result = $this->callAPIV3Success('profile', 'get', $params)['values'];
    foreach ($expected as $profileField => $value) {
      $this->assertEquals($value, $result[$profileField]);
    }
  }

  /**
   * Test retrieving a profile with an address custom field in it.
   *
   * We are checking that there is no error.
   *
   */
  public function testProfileGetWithAddressCustomData(): void {
    $this->createIndividualContact();
    $this->createCustomGroupWithFieldOfType(['extends' => 'Address']);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $this->_profileID,
      'field_name' => $this->getCustomFieldName(),
      'visibility' => 'Public Pages and Listings',
      'label' => 'My custom field',
      'field_type' => 'Contact',
    ]);
    $this->callAPISuccess('Address', 'get', ['contact_id' => $this->_contactID, 'api.Address.create' => [$this->getCustomFieldName() => 'my field']]);
    $this->callAPIV3Success('profile', 'get', ['profile_id' => $this->_profileID, 'contact_id' => $this->_contactID])['values'];
  }

  /**
   * Test getting multiple profiles.
   */
  public function testProfileGetMultiple(): void {
    $nameAndAddressProfileID = $this->getProfileID('name_and_address');
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $profileFieldValues = $this->createIndividualContact();
    $expected = reset($profileFieldValues);
    $contactId = key($profileFieldValues);
    $params = [
      'profile_id' => [$this->_profileID, $nameAndAddressProfileID, 'Billing'],
      'contact_id' => $contactId,
    ];

    $result = $this->callAPIV3Success('profile', 'get', $params)['values'];
    foreach ($expected as $profileField => $value) {
      $this->assertEquals($value, $result[$this->_profileID][$profileField], ' error message: ' . "missing/mismatching value for $profileField");
    }
    $this->assertSame('abc1', $result[$nameAndAddressProfileID]['first_name'], ' error message: missing/mismatching value for first name');
    $this->assertArrayNotHasKey('email-Primary', $result[$nameAndAddressProfileID], 'profile 1 does not include email');
    $this->assertEquals([
      'billing_first_name' => 'abc1',
      'billing_middle_name' => 'J.',
      'billing_last_name' => 'xyz1',
      "billing_street_address-$billingLocationTypeID" => '5 Saint Helier St',
      "billing_city-$billingLocationTypeID" => 'Gotham City',
      "billing_state_province_id-$billingLocationTypeID" => '1021',
      "billing_country_id-$billingLocationTypeID" => '1228',
      "billing_postal_code-$billingLocationTypeID" => '90210',
      "billing-email-$billingLocationTypeID" => 'abc1.xyz1@yahoo.com',
      "email-$billingLocationTypeID" => 'abc1.xyz1@yahoo.com',
    ], $result['Billing']);
  }

  /**
   * Test getting billing profile filled using is_billing.
   */
  public function testProfileGetBillingUseIsBillingLocation(): void {
    $nameAndAddressProfileID = $this->getProfileID('name_and_address');
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $individual = $this->createIndividualContact();
    $contactId = key($individual);
    $this->callAPISuccess('address', 'create', [
      'is_billing' => 1,
      'street_address' => 'is billing st',
      'location_type_id' => $this->getLocationTypeID('Work'),
      'contact_id' => $contactId,
    ]);

    $params = [
      'profile_id' => [$this->_profileID, $nameAndAddressProfileID, 'Billing'],
      'contact_id' => $contactId,
    ];

    $result = $this->callAPIV3Success('profile', 'get', $params)['values'];
    $this->assertSame('abc1', $result[$nameAndAddressProfileID]['first_name']);
    $this->assertEquals([
      'billing_first_name' => 'abc1',
      'billing_middle_name' => 'J.',
      'billing_last_name' => 'xyz1',
      "billing_street_address-$billingLocationTypeID" => 'is billing st',
      "billing_city-$billingLocationTypeID" => '',
      "billing_state_province_id-$billingLocationTypeID" => '',
      "billing_country_id-$billingLocationTypeID" => '',
      "billing-email-$billingLocationTypeID" => 'abc1.xyz1@yahoo.com',
      "email-$billingLocationTypeID" => 'abc1.xyz1@yahoo.com',
      "billing_postal_code-$billingLocationTypeID" => '',
    ], $result['Billing']);
  }

  /**
   * Test getting multiple profiles, including billing.
   */
  public function testProfileGetMultipleHasBillingLocation(): void {
    $nameAndAddressProfileID = $this->getProfileID('name_and_address');
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $individual = $this->createIndividualContact();
    $contactId = key($individual);
    $this->callAPISuccess('address', 'create', [
      'contact_id' => $contactId,
      'street_address' => '25 Big Street',
      'city' => 'big city',
      'location_type_id' => $this->getLocationTypeID('Billing'),
    ]);
    $this->callAPISuccess('email', 'create', [
      'contact_id' => $contactId,
      'email' => 'big@once.com',
      'location_type_id' => $this->getLocationTypeID('Work'),
      'is_billing' => 1,
    ]);

    $params = [
      'profile_id' => [$this->_profileID, $nameAndAddressProfileID, 'Billing'],
      'contact_id' => $contactId,
    ];

    $result = $this->callAPIV3Success('profile', 'get', $params);
    $this->assertSame('abc1', $result['values'][$nameAndAddressProfileID]['first_name']);
    $this->assertEquals([
      'billing_first_name' => 'abc1',
      'billing_middle_name' => 'J.',
      'billing_last_name' => 'xyz1',
      "billing_street_address-$billingLocationTypeID" => '25 Big Street',
      "billing_city-$billingLocationTypeID" => 'big city',
      "billing_state_province_id-$billingLocationTypeID" => '',
      "billing_country_id-$billingLocationTypeID" => '',
      "billing-email-$billingLocationTypeID" => 'big@once.com',
      "email-$billingLocationTypeID" => 'big@once.com',
      "billing_postal_code-$billingLocationTypeID" => '',
    ], $result['values']['Billing']);
  }

  /**
   * Get Billing empty contact - this will return generic defaults.
   *
   */
  public function testProfileGetBillingEmptyContact(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->callAPISuccess('Setting', 'create', ['defaultContactCountry' => 1228]);
    $params = [
      'profile_id' => ['Billing'],
    ];

    $result = $this->callAPIV3Success('profile', 'get', $params)['values'];
    $this->assertEquals([
      'billing_first_name' => '',
      'billing_middle_name' => '',
      'billing_last_name' => '',
      "billing_street_address-$billingLocationTypeID" => '',
      "billing_city-$billingLocationTypeID" => '',
      "billing_state_province_id-$billingLocationTypeID" => '',
      "billing_country_id-$billingLocationTypeID" => '1228',
      "billing_email-$billingLocationTypeID" => '',
      "email-$billingLocationTypeID" => '',
      "billing_postal_code-$billingLocationTypeID" => '',
    ], $result['Billing']);
  }

  /**
   * Check contact activity profile without activity id.
   */
  public function testContactActivityGetWithoutActivityId(): void {
    [$params] = $this->createContactWithActivity();

    unset($params['activity_id']);
    $this->callAPIFailure('profile', 'get', $params, 'Mandatory key(s) missing from params array: activity_id');
  }

  /**
   * Check contact activity profile wrong activity id.
   */
  public function testContactActivityGetWrongActivityId(): void {
    [$params] = $this->createContactWithActivity();
    $params['activity_id'] = 100001;
    $this->callAPIFailure('profile', 'get', $params, 'Invalid Activity Id (aid).');
  }

  /**
   * Check contact activity profile with wrong activity type.
   *
   * @throws \Exception
   */
  public function testContactActivityGetWrongActivityType(): void {
    $activity = $this->callAPISuccess('activity', 'create', [
      'source_contact_id' => $this->householdCreate(),
      'activity_type_id' => '2',
      'subject' => 'Test activity',
      'activity_date_time' => '20110316',
      'duration' => '120',
      'location' => 'Pennsylvania',
      'details' => 'a test activity',
      'status_id' => '1',
      'priority_id' => '1',
    ])['values'];

    $activityValues = array_pop($activity);

    [$params] = $this->createContactWithActivity();

    $params['activity_id'] = $activityValues['id'];
    $this->callAPIFailure('profile', 'get', $params, 'This activity cannot be edited or viewed via this profile.');
  }

  /**
   * Check contact activity profile with success.
   */
  public function testContactActivityGetSuccess(): void {
    [$params, $expected] = $this->createContactWithActivity();

    $result = $this->callAPIV3Success('profile', 'get', $params);

    foreach ($expected as $profileField => $value) {
      $this->assertEquals($value, $result['values'][$profileField], ' error message: ' . "missing/mismatching value for $profileField"
      );
    }
  }

  /**
   * Check getfields works & gives us our fields
   */
  public function testGetFields(): void {
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $ufGroupParams = [
      'group_type' => 'Individual,Contact',
      'title' => 'Flat Coffee',
      'api.uf_field.create' => [
        [
          'field_name' => 'first_name',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Individual',
          'label' => 'First Name',
        ],
        [
          // No location type == Primary
          'field_name' => 'email',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'label' => 'Email',
        ],
        [
          // No location type == Primary
          'field_name' => 'phone',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'phone_type_id' => 1,
          'label' => 'Phone',
        ],
        [
          'field_name' => 'phone_and_ext',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'phone_type_id' => 2,
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'Phone',
        ],
        [
          // No location type == Primary
          'field_name' => 'country',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'label' => 'Country',
        ],
        [
          'field_name' => 'state_province',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'State Province',
        ],
        [
          'field_name' => 'postal_code',
          'is_required' => 0,
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'State Province',
        ],
        [
          'field_name' => 'im',
          'is_required' => 0,
          'visibility' => 'User and User Admin Only',
          'label' => 'Messenger',
          'field_type' => 'Contact',
        ],
        [
          'field_name' => 'url',
          'is_required' => 0,
          'visibility' => 'User and User Admin Only',
          'label' => 'Website',
          'website_type_id' => 1,
          'field_type' => 'Contact',
        ],
      ],
    ];
    $profile = $this->callAPISuccess('uf_group', 'create', $ufGroupParams);
    $customFieldID = $this->addCustomFieldToProfile($profile['id']);
    // Add some more fields

    $result = $this->callAPIV3Success('profile', 'getfields', [
      'action' => 'submit',
      'profile_id' => $profile['id'],
    ]);
    $this->assertArrayKeyExists('first_name', $result['values']);
    $this->assertSame(2, $result['values']['first_name']['type']);
    $this->assertSame('Email', $result['values']['email-primary']['title']);
    $this->assertSame('phone', $result['values']['phone-primary-1']['entity']);
    $this->assertSame('phone', $result['values']["phone_and_ext-$homeLocationTypeID-2"]['entity']);
    $this->assertSame('civicrm_state_province', $result['values']["state_province-$homeLocationTypeID"]['pseudoconstant']['table']);
    $this->assertSame('defaultValue', $result['values']['custom_' . $customFieldID]['default_value']);
    $this->assertArrayNotHasKey('participant_status', $result['values']);
    $this->assertSame('website', $result['values']['url-1']['entity']);
    $this->assertSame('im', $result['values']['im-primary']['entity']);
  }

  /**
   * Check getfields works & gives us our fields - participant profile.
   */
  public function testGetFieldsParticipantProfile(): void {
    $result = $this->callAPIV3Success('profile', 'getfields', [
      'action' => 'submit',
      'profile_id' => 'participant_status',
      'get_options' => 'all',
    ]);
    $this->assertArrayHasKey('participant_status_id', $result['values']);
    $this->assertSame('Attended', $result['values']['participant_status_id']['options'][$this->getParticipantStatusID('Attended')]);
    $this->assertEquals(['participant_status'], $result['values']['participant_status_id']['api.aliases']);
  }

  /**
   * Check getfields works & gives us our fields - membership_batch_entry
   * (getting to the end with no e-notices is pretty good evidence it's working).
   */
  public function testGetFieldsMembershipBatchProfile(): void {
    $result = $this->callAPIV3Success('profile', 'getfields', [
      'action' => 'submit',
      'profile_id' => 'membership_batch_entry',
      'get_options' => 'all',
    ]);
    $this->assertArrayHasKey('total_amount', $result['values']);
    $this->assertArrayHasKey('financial_type_id', $result['values']);
    $this->assertEquals([
      'contribution_type_id',
      'contribution_type',
      'financial_type',
    ], $result['values']['financial_type_id']['api.aliases']);
    $this->assertArrayNotHasKey('financial_type', $result['values']);
    $this->assertSame(12, $result['values']['receive_date']['type']);
  }

  /**
   * Check getfields works & gives us our fields - do them all
   * (getting to the end with no e-notices is pretty good evidence it's working)
   */
  public function testGetFieldsAllProfiles(): void {
    $result = $this->callAPISuccess('uf_group', 'get', ['return' => 'id'])['values'];
    $profileIDs = array_keys($result);
    foreach ($profileIDs as $profileID) {
      $this->callAPIV3Success('profile', 'getfields', [
        'action' => 'submit',
        'profile_id' => $profileID,
        'get_options' => 'all',
      ]);
    }
  }

  /**
   * Check with missing required field in profile.
   */
  public function testProfileSubmitCheckProfileRequired(): void {
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $profileFieldValues = $this->createIndividualContact();
    $contactId = key($profileFieldValues);
    $updateParams = [
      'first_name' => 'abc2',
      'last_name' => 'xyz2',
      "phone-$homeLocationTypeID-1" => '022 321 826',
      "country-$homeLocationTypeID" => '1013',
      "state_province-$homeLocationTypeID" => '1000',
    ];

    $params = array_merge([
      'profile_id' => $this->_profileID,
      'contact_id' => $contactId,
    ],
      $updateParams
    );

    $this->callAPIFailure('profile', 'submit', $params,
      'Mandatory key(s) missing from params array: email-primary'
    );
  }

  /**
   * Check with success.
   */
  public function testProfileSubmit(): void {
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $profileFieldValues = $this->createIndividualContact();
    $contactId = key($profileFieldValues);

    // Add a few more fields
    civicrm_api3('UfGroup', 'get', [
      'id' => $this->_profileID,
      'api.uf_field.create' => [
        [
          'field_name' => 'im',
          'is_required' => 0,
          'visibility' => 'User and User Admin Only',
          'label' => 'Messenger',
          'field_type' => 'Contact',
        ],
        [
          'field_name' => 'url',
          'is_required' => 0,
          'visibility' => 'User and User Admin Only',
          'label' => 'Website',
          'website_type_id' => 1,
          'field_type' => 'Contact',
        ],
        [
          'field_name' => 'city',
          'is_required' => FALSE,
          'visibility' => 'User and User Admin Only',
          'location_type_id' => NULL,
          'phone_type_id' => NULL,
          'website_type_id' => NULL,
          'field_type' => 'Contact',
        ],
      ],
    ]);

    $updateParams = [
      'first_name' => 'abc2',
      'last_name' => 'xyz2',
      'email-primary' => 'abc2.xyz2@gmail.com',
      "phone-$homeLocationTypeID-1" => '022 321 826',
      "country-$homeLocationTypeID" => '1013',
      "state_province-$homeLocationTypeID" => '1000',
      'city-primary' => 'Somewhere',
      'url-1' => 'http://example.com',
      'im-primary' => 'abc2xyz2',
    ];

    $params = array_merge([
      'profile_id' => $this->_profileID,
      'contact_id' => $contactId,
    ], $updateParams);

    $this->callAPIV3Deprecated('profile', 'submit', $params);

    $getParams = [
      'profile_id' => $this->_profileID,
      'contact_id' => $contactId,
    ];
    $profileDetails = $this->callAPIV3Success('profile', 'get', $getParams);

    foreach ($updateParams as $profileField => $value) {
      $this->assertEquals($value, $profileDetails['values'][$profileField], "missing/mismatching value for $profileField");
    }
    unset($params['email-primary']);
    $params['email-Primary'] = 'my@mail.com';
    $this->callAPIV3Deprecated('profile', 'submit', $params);
    $profileDetails = $this->callAPIV3Success('profile', 'get', $getParams);
    $this->assertSame('my@mail.com', $profileDetails['values']['email-Primary']);
  }

  /**
   * Ensure caches are being cleared so we don't get into a debugging trap
   * because of cached metadata First we delete & create to increment the
   * version & then check for caching problems.
   */
  public function testProfileSubmitCheckCaching(): void {
    $this->callAPISuccess('membership_type', 'delete', ['id' => $this->_membershipTypeID]);
    $this->_membershipTypeID = $this->membershipTypeCreate();

    $membershipTypes = $this->callAPISuccess('membership_type', 'get', []);
    $profileFields = $this->callAPIV3Success('profile', 'getfields', [
      'get_options' => 'all',
      'action' => 'submit',
      'profile_id' => 'membership_batch_entry',
    ]);
    $getoptions = $this->callAPISuccess('membership', 'getoptions', [
      'field' => 'membership_type',
      'context' => 'validate',
    ]);
    $this->assertEquals(array_keys($membershipTypes['values']), array_keys($getoptions['values']));
    $this->assertEquals(array_keys($membershipTypes['values']), array_keys($profileFields['values']['membership_type_id']['options']));

  }

  /**
   * Test that the fields are returned in the right order despite the faffing
   * around that goes on.
   */
  public function testMembershipGetFieldsOrder(): void {
    $result = $this->callAPIV3Success('profile', 'getfields', [
      'action' => 'submit',
      'profile_id' => 'membership_batch_entry',
    ])['values'];
    $weight = 1;
    foreach ($result as $fieldName => $field) {
      if ($fieldName === 'profile_id') {
        continue;
      }
      $this->assertEquals($field['weight'], $weight);
      $weight++;
    }
  }

  /**
   * Check we can submit membership batch profiles (create mode).
   *
   * This profile has both Membership & Contribution fields, so submit
   * should route through the apiv4 Order api to link them, rather than
   * creating two independent records.
   */
  public function testProfileSubmitMembershipBatch(): void {
    $this->_contactID = $this->individualCreate();
    $this->callAPIV3Deprecated('profile', 'submit', [
      'profile_id' => 'membership_batch_entry',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'membership_type' => $this->_membershipTypeID,
      'join_date' => 'now',
      'total_amount' => 10,
      'contribution_status_id' => 1,
      'receive_date' => 'now',
      'contact_id' => $this->_contactID,
    ]);

    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->_contactID]);
    $this->assertEquals($this->_membershipTypeID, $membership['membership_type_id']);

    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $this->_contactID]);
    $this->assertSame('10.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    // contribution_status_id => 1 (Completed) was requested; since Order::create()
    // always creates a Pending contribution, submit() should have recorded a
    // Payment to bring it to Completed.
    $this->assertSame('Completed', $contribution['contribution_status']);

    // The contribution & membership should be linked via a line item, not
    // just two independent records.
    $this->callAPISuccessGetSingle('line_item', [
      'contribution_id' => $contribution['id'],
      'entity_table' => 'civicrm_membership',
      'entity_id' => $membership['id'],
    ]);
  }

  /**
   * The membership fields of the batch entry profile reach the membership.
   */
  public function testProfileSubmitMembershipBatchKeepsMembershipFields(): void {
    $contactID = $this->individualCreate();
    $this->callAPIV3Success('profile', 'submit', [
      'profile_id' => 'membership_batch_entry',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'membership_type' => $this->_membershipTypeID,
      'membership_join_date' => '2020-01-15',
      'membership_start_date' => '2020-02-01',
      'membership_end_date' => '2021-01-31',
      'membership_source' => 'Paper form',
      'total_amount' => 10,
      'contribution_status_id' => 1,
      'receive_date' => '2020-03-01',
      'contact_id' => $contactID,
    ]);

    $membership = Membership::get(FALSE)
      ->addSelect('join_date', 'start_date', 'end_date', 'source')
      ->addWhere('contact_id', '=', $contactID)
      ->execute()->single();
    $this->assertSame('2020-01-15', $membership['join_date']);
    $this->assertSame('2020-02-01', $membership['start_date']);
    $this->assertSame('2021-01-31', $membership['end_date']);
    $this->assertSame('Paper form', $membership['source']);
  }

  /**
   * The payment of a membership batch entry goes into the given batch.
   */
  public function testProfileSubmitMembershipBatchAddsPaymentToBatch(): void {
    $contactID = $this->individualCreate();
    $batch = $this->createTestEntity('Batch', ['title' => 'Paper forms', 'status_id:name' => 'Open']);
    $this->callAPIV3Success('profile', 'submit', [
      'profile_id' => 'membership_batch_entry',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'membership_type' => $this->_membershipTypeID,
      'membership_join_date' => '2020-01-15',
      'total_amount' => 10,
      'contribution_status_id' => 1,
      'contact_id' => $contactID,
      'batch_id' => $batch['id'],
    ]);

    $payment = FinancialTrxn::get(FALSE)
      ->addJoin('EntityFinancialTrxn AS eft', 'INNER', ['eft.financial_trxn_id', '=', 'id'], ['eft.entity_table', '=', '"civicrm_contribution"'])
      ->addJoin('Contribution AS contribution', 'INNER', ['contribution.id', '=', 'eft.entity_id'])
      ->addWhere('contribution.contact_id', '=', $contactID)
      ->addWhere('is_payment', '=', TRUE)
      ->execute()->single();
    $this->assertSame($batch['id'], EntityBatch::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_financial_trxn')
      ->addWhere('entity_id', '=', $payment['id'])
      ->execute()->single()['batch_id']);
  }

  /**
   * Check we can submit a membership-only profile (no contribution field).
   *
   * This should create the membership directly via the apiv4 Membership api.
   */
  public function testProfileSubmitMembershipOnly(): void {
    $contactID = $this->individualCreate();
    $profile = $this->callAPISuccess('uf_group', 'create', [
      'group_type' => 'Membership',
      'name' => 'test_membership_only_profile',
      'title' => 'Membership Only',
      'api.uf_field.create' => [
        [
          'field_name' => 'membership_type',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Membership',
          'label' => 'Membership Type',
        ],
      ],
    ]);
    $this->_profileID = $profile['id'];

    $this->callAPIV3Deprecated('profile', 'submit', [
      'profile_id' => $this->_profileID,
      'contact_id' => $contactID,
      'membership_type' => $this->_membershipTypeID,
    ]);

    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $contactID]);
    $this->assertEquals($this->_membershipTypeID, $membership['membership_type_id']);
    $this->callAPISuccessGetCount('Contribution', ['contact_id' => $contactID], 0);
  }

  /**
   * Check contact activity profile with success.
   */
  public function testContactActivitySubmitSuccess(): void {
    [$params] = $this->createContactWithActivity();

    $updateParams = [
      'first_name' => 'abc2',
      'last_name' => 'xyz2',
      'email-Primary' => 'abc2.xyz2@yahoo.com',
      'activity_subject' => 'Test Meeting',
      'activity_details' => 'a test activity details',
      'activity_duration' => '100',
      'activity_date_time' => '2010-03-08 00:00:00',
      'activity_status_id' => '2',
    ];
    $profileParams = array_merge($params, $updateParams);
    $this->callAPIV3Deprecated('profile', 'submit', $profileParams);
    $result = $this->callAPIV3Success('profile', 'get', $params)['values'];

    foreach ($updateParams as $profileField => $value) {
      $this->assertEquals($value, $result[$profileField], ' error message: ' . "missing/mismatching value for $profileField"
      );
    }
  }

  /**
   * Check with success.
   */
  public function testProfileApply(): void {
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $profileFieldValues = $this->createIndividualContact();
    $contactId = key($profileFieldValues);

    $params = [
      'profile_id' => $this->_profileID,
      'contact_id' => $contactId,
      'first_name' => 'abc2',
      'last_name' => 'xyz2',
      'email-Primary' => 'abc2.xyz2@gmail.com',
      "phone-$homeLocationTypeID-1" => '022 321 826',
      "country-$homeLocationTypeID" => '1013',
      "state_province-$homeLocationTypeID" => '1000',
    ];

    $result = $this->callAPIV3Deprecated('profile', 'apply', $params);

    // Expected field values
    $expected['contact'] = [
      'contact_id' => $contactId,
      'contact_type' => 'Individual',
      'first_name' => 'abc2',
      'last_name' => 'xyz2',
    ];
    $expected['email'] = [
      'location_type_id' => $this->getLocationTypeID('Home'),
      'is_primary' => 1,
      'email' => 'abc2.xyz2@gmail.com',
    ];

    $expected['phone'] = [
      'location_type_id' => $this->getLocationTypeID('Home'),
      'is_primary' => 1,
      'phone_type_id' => 1,
      'phone' => '022 321 826',
    ];
    $expected['address'] = [
      'location_type_id' => $this->getLocationTypeID('Home'),
      'is_primary' => 1,
      'country_id' => 1013,
      'state_province_id' => 1000,
    ];

    foreach ($expected['contact'] as $field => $value) {
      $this->assertEquals($value, $result['values'][$field], "missing/mismatching value for $field"
      );
    }

    foreach (['email', 'phone', 'address'] as $fieldType) {
      $typeValues = array_pop($result['values'][$fieldType]);
      foreach ($expected[$fieldType] as $field => $value) {
        $this->assertEquals($value, $typeValues[$field], "missing/mismatching value for $field ($fieldType)"
        );
      }
    }
  }

  /**
   * Check success with tags.
   */
  public function testSubmitWithTags(): void {
    $profileFieldValues = $this->createIndividualContact();
    $params = reset($profileFieldValues);
    $contactId = key($profileFieldValues);
    $params['profile_id'] = $this->_profileID;
    $params['contact_id'] = $contactId;

    $this->callAPISuccess('ufField', 'create', [
      'uf_group_id' => $this->_profileID,
      'field_name' => 'tag',
      'visibility' => 'Public Pages and Listings',
      'field_type' => 'Contact',
      'label' => 'Tags',
    ]);

    $tag_1 = $this->callAPISuccess('tag', 'create', ['name' => 'abc'])['id'];
    $tag_2 = $this->callAPISuccess('tag', 'create', ['name' => 'def'])['id'];

    $params['tag'] = "$tag_1,$tag_2";
    $this->callAPIV3Deprecated('profile', 'submit', $params);

    $tags = $this->callAPISuccess('entityTag', 'get', ['entity_id' => $contactId]);
    $this->assertSame(2, $tags['count']);

    $params['tag'] = [$tag_1];
    $this->callAPIV3Deprecated('profile', 'submit', $params);

    $tags = $this->callAPISuccess('entityTag', 'get', ['entity_id' => $contactId]);
    $this->assertSame(1, $tags['count']);

    $params['tag'] = '';
    $this->callAPIV3Deprecated('profile', 'submit', $params);

    $tags = $this->callAPISuccess('entityTag', 'get', ['entity_id' => $contactId]);
    $this->assertSame(0, $tags['count']);

  }

  /**
   * Check success with a note.
   *
   * @throws \Exception
   */
  public function testSubmitWithNote(): void {
    $profileFieldValues = $this->createIndividualContact();
    $params = reset($profileFieldValues);
    $contactId = key($profileFieldValues);
    $params['profile_id'] = $this->_profileID;
    $params['contact_id'] = $contactId;

    $this->callAPISuccess('ufField', 'create', [
      'uf_group_id' => $this->_profileID,
      'field_name' => 'note',
      'visibility' => 'Public Pages and Listings',
      'field_type' => 'Contact',
      'label' => 'Note',
    ]);

    $params['note'] = 'Hello 123';
    $this->callAPIV3Deprecated('profile', 'submit', $params);

    $note = $this->callAPISuccessGetSingle('note', ['entity_id' => $contactId]);
    $this->assertSame('Hello 123', $note['note']);
  }

  /**
   * Check handling a custom greeting.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitGreetingFields(): void {
    $profileFieldValues = $this->createIndividualContact();
    $params = reset($profileFieldValues);
    $contactId = key($profileFieldValues);
    $params['profile_id'] = $this->_profileID;
    $params['contact_id'] = $contactId;

    $this->callAPISuccess('ufField', 'create', [
      'uf_group_id' => $this->_profileID,
      'field_name' => 'email_greeting',
      'visibility' => 'Public Pages and Listings',
      'field_type' => 'Contact',
      'label' => 'Email Greeting',
    ]);

    $emailGreetings = array_column(civicrm_api3('OptionValue', 'get', ['option_group_id' => 'email_greeting'])['values'], NULL, 'name');

    $params['email_greeting'] = $emailGreetings['Customized']['value'];
    // Custom greeting should be required
    $this->callAPIFailure('profile', 'submit', $params);

    $params['email_greeting_custom'] = 'Hello fool!';
    $this->callAPIV3Deprecated('profile', 'submit', $params);

    // Api3 will not return custom greeting field so resorting to this
    $greeting = CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_Contact', $contactId, 'email_greeting_custom');

    $this->assertSame('Hello fool!', $greeting);
  }

  /**
   * Helper function to create an Individual with address/email/phone info.
   * Import UF Group and UF Fields
   *
   * @param array $params
   *
   * @return array
   */
  public function createIndividualContact(array $params = []): array {
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $contactParams = array_merge([
      'first_name' => 'abc1',
      'last_name' => 'xyz1',
      'email' => 'abc1.xyz1@yahoo.com',
      'api.address.create' => [
        'location_type_id' => $this->getLocationTypeID('Home'),
        'is_primary' => 1,
        'street_address' => '5 Saint Helier St',
        'county' => 'Marin',
        'country' => 'UNITED STATES',
        'state_province' => 'Michigan',
        'supplemental_address_1' => 'Hallmark Ct',
        'supplemental_address_2' => 'Jersey Village',
        'supplemental_address_3' => 'My Town',
        'postal_code' => '90210',
        'city' => 'Gotham City',
        'is_billing' => 0,
      ],
      'api.phone.create' => [
        'location_type_id' => $this->getLocationTypeID('Home'),
        'phone' => '021 512 755',
        'phone_type_id' => '1',
        'is_primary' => '1',
      ],
    ], $params);

    $this->_contactID = $this->individualCreate($contactParams);
    $this->createIndividualProfile();
    // expected result of above created profile with contact Id $contactId
    $profileData[$this->_contactID] = [
      'first_name' => 'abc1',
      'last_name' => 'xyz1',
      'email-primary' => 'abc1.xyz1@yahoo.com',
      "phone-$homeLocationTypeID-1" => '021 512 755',
      "country-$homeLocationTypeID" => '1228',
      "state_province-$homeLocationTypeID" => '1021',
    ];

    return $profileData;
  }

  /**
   * @return array
   */
  public function createContactWithActivity(): array {
    $ufGroupID = $this->callAPISuccess('UFGroup', 'create', [
      'group_type' => 'Individual,Contact,Activity',
      'title' => 'Test Contact-Activity Profile',
      'name' => 'test_contact_activity_profile',
    ])['id'];
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'first_name',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'First Name',
      'field_type' => 'Individual',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'last_name',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Last Name',
      'field_type' => 'Individual',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'email',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Email',
      'field_type' => 'Contact',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'activity_subject',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Activity Subject',
      'is_searchable' => TRUE,
      'field_type' => 'Activity',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'activity_details',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Activity Details',
      'is_searchable' => TRUE,
      'field_type' => 'Activity',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'activity_duration',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Activity Duration',
      'is_searchable' => TRUE,
      'field_type' => 'Activity',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'activity_date_time',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Activity Date',
      'is_searchable' => TRUE,
      'field_type' => 'Activity',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'activity_status_id',
      'is_required' => TRUE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Activity Status',
      'is_searchable' => TRUE,
      'field_type' => 'Activity',
    ]);

    // hack: xml data set did not accept  (CRM_Core_DAO::VALUE_SEPARATOR) - should be possible
    // to un-hack now we use the api.
    CRM_Core_DAO::setFieldValue('CRM_Core_DAO_UFGroup', $ufGroupID, 'group_type', 'Individual,Contact,Activity' . CRM_Core_DAO::VALUE_SEPARATOR . 'ActivityType:1');

    $sourceContactId = $this->individualCreate();
    $contactParams = [
      'first_name' => 'abc1',
      'last_name' => 'xyz1',
      'contact_type' => 'Individual',
      'email' => 'abc1.xyz1@yahoo.com',
      'api.address.create' => [
        'location_type_id' => $this->getLocationTypeID('Home'),
        'is_primary' => 1,
        'name' => 'Saint Helier St',
        'county' => 'Marin',
        'country' => 'UNITED STATES',
        'state_province' => 'Michigan',
        'supplemental_address_1' => 'Hallmark Ct',
        'supplemental_address_2' => 'Jersey Village',
        'supplemental_address_3' => 'My Town',
      ],
    ];

    $contact = $this->callAPISuccess('contact', 'create', $contactParams);

    $keys = array_keys($contact['values']);
    $contactId = array_pop($keys);

    $this->assertSame(0, $contact['values'][$contactId]['api.address.create']['is_error'], ' error message: ' . ($contact['values'][$contactId]['api.address.create']['error_message'] ?? '')
    );

    $activityParams = [
      'source_contact_id' => $sourceContactId,
      'assignee_contact_id' => $contactId,
      'activity_type_id' => '1',
      'subject' => 'Make-it-Happen Meeting',
      'activity_date_time' => '2011-03-16 00:00:00',
      'duration' => '120',
      'location' => 'Pennsylvania',
      'details' => 'a test activity',
      'status_id' => '1',
      'priority_id' => '1',
    ];
    $activity = $this->callAPISuccess('activity', 'create', $activityParams);

    $activityValues = array_pop($activity['values']);

    // valid parameters for above profile
    $profileParams = [
      'profile_id' => $ufGroupID,
      'contact_id' => $contactId,
      'activity_id' => $activityValues['id'],
    ];

    // expected result of above created profile
    $expected = [
      'first_name' => 'abc1',
      'last_name' => 'xyz1',
      'email-Primary' => 'abc1.xyz1@yahoo.com',
      'activity_subject' => 'Make-it-Happen Meeting',
      'activity_details' => 'a test activity',
      'activity_duration' => '120',
      'activity_date_time' => '2011-03-16 00:00:00',
      'activity_status_id' => '1',
    ];

    return [$profileParams, $expected];
  }

  /**
   * Create a profile.
   */
  public function createIndividualProfile(): void {
    $ufGroupParams = [
      'group_type' => 'Individual,Contact',
      // really we should remove this & test the ufField create sets it
      'name' => 'test_individual_contact_profile',
      'title' => 'Flat Coffee',
      'api.uf_field.create' => [
        [
          'field_name' => 'first_name',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Individual',
          'label' => 'First Name',
        ],
        [
          'field_name' => 'last_name',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Individual',
          'label' => 'Last Name',
        ],
        [
          'field_name' => 'email',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'label' => 'Email',
        ],
        [
          'field_name' => 'phone',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'phone_type_id' => 1,
          'label' => 'Phone',
        ],
        [
          'field_name' => 'country',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'Country',
        ],
        [
          'field_name' => 'state_province',
          'is_required' => 1,
          'visibility' => 'Public Pages and Listings',
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'State Province',
        ],
        [
          'field_name' => 'postal_code',
          'is_required' => 0,
          'field_type' => 'Contact',
          'location_type_id' => $this->getLocationTypeID('Home'),
          'label' => 'State Province',
        ],
      ],
    ];
    $profile = $this->callAPISuccess('uf_group', 'create', $ufGroupParams);
    $this->_profileID = $profile['id'];
  }

  /**
   * @return int
   *   Custom field ID.
   */
  public function addCustomFieldToProfile(int $profileID): int {
    $ids = $this->entityCustomGroupWithSingleFieldCreate(__FUNCTION__, '');
    $this->uFFieldCreate([
      'uf_group_id' => $profileID,
      'field_name' => 'custom_' . $ids['custom_field_id'],
      'contact_type' => 'Contact',
    ]);
    return $ids['custom_field_id'];
  }

}
