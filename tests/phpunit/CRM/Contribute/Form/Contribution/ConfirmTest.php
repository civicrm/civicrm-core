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

use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\ContributionProduct;
use Civi\Api4\LineItem;
use Civi\Api4\Membership;
use Civi\Api4\MembershipBlock;
use Civi\Api4\MembershipType;
use Civi\Api4\Pledge;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;
use Civi\Api4\PriceSetEntity;
use Civi\Api4\Product;
use Civi\Api4\SiteEmailAddress;
use Civi\Api4\UFGroup;
use Civi\Test\ContributionPageTestTrait;
use Civi\Test\FormTrait;

/**
 * Test Contribution forms.
 *
 * @subpackage Contribution
 * @group headless
 */
class CRM_Contribute_Form_Contribution_ConfirmTest extends CiviUnitTestCase {

  use CRMTraits_Financial_PriceSetTrait;
  use FormTrait;
  use ContributionPageTestTrait;

  public $_apiversion = 4;

  /**
   * Clean up DB.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_relationship']);
    if (!empty($this->ids['UFJoin'])) {
      \Civi\Api4\UFJoin::delete(FALSE)->addWhere('id', 'IN', $this->ids['UFJoin'])->execute();
    }
    parent::tearDown();
  }

  /**
   * CRM-21200: Test that making online payment for pending contribution
   * doesn't overwrite the contribution details
   *
   * @throws \CRM_Core_Exception
   */
  public function testPayNowPayment(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $individualID = $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 2, 'payment_status' => 'pending']);

    // create a contribution page which is later used to make pay-later contribution
    $contributionPageID1 = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    // create pending contribution
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $individualID,
      'financial_type_id:name' => 'Campaign Contribution',
      'currency' => 'USD',
      'total_amount' => 100.00,
      'contribution_status_id:name' => 'Pending',
      'contribution_page_id' => $contributionPageID1,
      'source' => 'backoffice pending contribution',
    ]);

    // create a contribution page which is later used to make online payment for pending contribution
    $contributionPageID2 = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID2) => 100,
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
      'year' => 2021,
      'month' => 2,
      'frequency_interval' => 1,
      'frequency_unit' => 'month',
    ], $contributionPageID2, ['ccid' => $contribution['id']]);

    $contribution = Contribution::get()->addWhere('id', '=', $contribution['id'])
      ->addSelect('financial_type_id:label')
      ->execute()->single();
    // Make sure that financial type is unchanged.
    $this->assertSame('Campaign Contribution', $contribution['financial_type_id:label']);

    // Based on the processed contribution, complete transaction which update the contribution status based on payment result.
    $this->callAPISuccess('contribution', 'completetransaction', [
      'id' => $contribution['id'],
      'trxn_date' => date('Y-m-d'),
      'payment_processor_id' => $paymentProcessorID,
      'version' => 3,
    ]);

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'id' => $contribution['id'],
      'return' => [
        'contribution_page_id',
        'contribution_status_id:name',
        'source',
      ],
    ]);

    // check that contribution page ID isn't changed
    $this->assertEquals($contributionPageID1, $contribution['contribution_page_id']);
    // check that paid later information is present in contribution's source
    $this->assertMatchesRegularExpression("/Paid later via page ID: $contributionPageID2/", $contribution['source']);
    // check that contribution status is changed to 'Completed' from 'Pending'
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
  }

  /**
   * The processor gets the page title as description, the contribution keeps the full source.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentDescriptionIsPageTitle(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $contributionPageID = $this->createContributionPage(['payment_processor' => $paymentProcessorID, 'frontend_title' => 'Annual appeal']);
    $descriptions = [];
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', function ($paymentObj, &$rawParams) use (&$descriptions) {
      $descriptions[] = $rawParams['description'];
    });

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID) => 100,
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
    ], $contributionPageID);

    $this->assertEquals(['Annual appeal'], $descriptions);
    $this->assertSame('Online Contribution: Annual appeal', Contribution::get(FALSE)
      ->addWhere('contribution_page_id', '=', $contributionPageID)
      ->addSelect('source')
      ->execute()->single()['source']);
  }

  /**
   * Test that paying an existing contribution online does not overwrite its
   * receive_date with today's date.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPayNowPaymentDoesNotOverwriteReceiveDate(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $originalReceiveDate = '2020-03-04 05:06:07';

    $individualID = $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $this->setDummyProcessorResult([
      'payment_status_id' => 1,
      'payment_status' => 'Completed',
      'receive_date' => date('Y-m-d H:i:s'),
      'trxn_id' => 'pay-now-preserves-date',
    ]);

    // The page the original (pending) contribution was created against.
    $contributionPageID1 = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $individualID,
      'financial_type_id:name' => 'Campaign Contribution',
      'currency' => 'USD',
      'total_amount' => 100.00,
      'receive_date' => $originalReceiveDate,
      'contribution_status_id:name' => 'Pending',
      'contribution_page_id' => $contributionPageID1,
      'source' => 'backoffice pending contribution',
    ]);

    // Sanity check - the date we asked for is the date that got stored.
    $this->assertEquals($originalReceiveDate, Contribution::get(FALSE)
      ->addWhere('id', '=', $contribution['id'])
      ->addSelect('receive_date')
      ->execute()->single()['receive_date']);

    // A different page, used to take the payment.
    $contributionPageID2 = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID2) => 100,
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
    ], $contributionPageID2, ['ccid' => $contribution['id']]);

    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $contribution['id'])
      ->addSelect('receive_date', 'contribution_page_id', 'contribution_status_id:name', 'total_amount')
      ->execute()->single();

    // The whole point of this test - the historic date survives the payment.
    $this->assertEquals($originalReceiveDate, $contribution['receive_date']);
    // And the rest of the CRM-21200 protections still hold.
    $this->assertEquals($contributionPageID1, $contribution['contribution_page_id']);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertSame(100.00, $contribution['total_amount']);

    // The payment itself is recorded against today, not against the original
    // receive_date - the money did arrive today.
    $payment = $this->callAPISuccess('Payment', 'get', [
      'contribution_id' => $contribution['id'],
      'sequential' => 1,
      'version' => 3,
    ])['values'][0];
    $this->assertEquals(date('Y-m-d'), substr($payment['trxn_date'], 0, 10));
  }

  /**
   * The form must record the payment under the lock a payment processor webhook
   * takes to record the same charge, so the two can't both record it.
   */
  public function testPaymentIsRecordedUnderPaymentCreateLock(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $contributionPageID = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    $lockFreeWhenRecorded = NULL;
    \CRM_Utils_Hook::singleton()->setHook('civicrm_post', function ($op, $objectName, $objectId, &$objectRef) use (&$lockFreeWhenRecorded) {
      if ($objectName === 'FinancialTrxn' && $op === 'create' && !empty($objectRef->is_payment) && $lockFreeWhenRecorded === NULL) {
        $contributionID = Contribution::get(FALSE)->addSelect('id')->addOrderBy('id', 'DESC')->execute()->first()['id'];
        $lockFreeWhenRecorded = (int) \Civi::lockManager()->create('data.contribute.paymentCreate.' . $contributionID)->isFree();
      }
    });

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID) => 60,
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
    ], $contributionPageID);

    $this->assertSame(0, $lockFreeWhenRecorded, 'The payment should be recorded while holding the payment-create lock');
    $contribution = Contribution::get(FALSE)
      ->addWhere('contribution_page_id', '=', $contributionPageID)
      ->addSelect('contribution_status_id:name')
      ->execute()->single();
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
  }

  /**
   * Test that paying an existing contribution online passes its invoice_id to the processor.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6957
   *
   * @throws \CRM_Core_Exception
   */
  public function testPayNowPaymentPassesExistingInvoiceID(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $individualID = $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $contributionPageID = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);
    $contribution = $this->createTestEntity('Contribution', [
      'contact_id' => $individualID,
      'financial_type_id:name' => 'Campaign Contribution',
      'currency' => 'USD',
      'total_amount' => 100.00,
      'contribution_status_id:name' => 'Pending',
      'invoice_id' => 'existing-invoice-6957',
    ]);
    $invoiceIDs = [];
    $this->hookClass->setHook('civicrm_alterPaymentProcessorParams', function ($paymentObj, &$rawParams) use (&$invoiceIDs) {
      $invoiceIDs[] = $rawParams['invoiceID'] ?? NULL;
    });

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID) => 100,
      // The browser submits the outstanding balance from the read-only total_amount field.
      'total_amount' => '100.00',
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
    ], $contributionPageID, ['ccid' => $contribution['id']]);

    $this->assertSame(['existing-invoice-6957'], $invoiceIDs);
  }

  /**
   * Test that a brand new contribution created through a contribution page
   * still gets receive_date = now.
   *
   * @throws \CRM_Core_Exception
   */
  public function testNewOnlineContributionReceiveDateIsToday(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->createLoggedInUser();
    $paymentProcessorID = $this->paymentProcessorCreate(['payment_processor_type_id:name' => 'Dummy', 'is_test' => FALSE], 'dummy');
    $contributionPageID = $this->createContributionPage(['payment_processor' => $paymentProcessorID]);

    $this->submitOnlineContributionForm([
      'credit_card_number' => '4111111111111111',
      'cvv2' => '234',
      'credit_card_exp_date' => [
        'M' => 2,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
      $this->getPriceFieldLabelForContributionPage($contributionPageID) => 60,
      'credit_card_type' => 'Visa',
      "email-$billingLocationTypeID" => 'test@test.com',
      'payment_processor_id' => $paymentProcessorID,
    ], $contributionPageID);

    $contribution = Contribution::get(FALSE)
      ->addWhere('contribution_page_id', '=', $contributionPageID)
      ->addSelect('receive_date', 'total_amount')
      ->execute()->single();

    $this->assertEquals(date('Y-m-d'), substr($contribution['receive_date'], 0, 10));
    $this->assertSame(60.0, $contribution['total_amount']);
  }

  public function testOnBehalf(): void {
    $individualID = $this->individualCreate();
    // create a contribution page which is later used to make pay-later contribution
    $this->contributionPageQuickConfigCreate();

    // create pending contribution
    $this->callAPISuccess('Contribution', 'create', [
      'contact_id' => $individualID,
      'financial_type_id' => 'Campaign Contribution',
      'currency' => 'USD',
      'total_amount' => 100.00,
      'contribution_status_id' => 'Pending',
      'contribution_page_id' => $this->ids['ContributionPage']['QuickConfig'],
      'source' => 'backoffice pending contribution',
    ]);
    $organizationID = $this->organizationCreate(['email_primary.email' => 'big_tech@example.org']);
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organizationID,
      'relationship_type_id:name' => 'Employee of',
      'is_current_employer' => 1,
    ]);

    $submittedValues = $this->getBillingSubmitValues() + [
      'is_recur' => 1,
      'frequency_unit' => 'month',
      'price_' . $this->ids['PriceField']['other_amount'] => 100,
      'price_' . $this->ids['PriceField']['contribution_amount'] => '',
      'price_' . $this->ids['PriceField']['membership_amount'] => '',
      'frequency_interval' => 1,
      'onbehalf_contact_id' => $individualID,
      'contact_id' => $organizationID,
    ];

    $this->submitOnlineContributionForm($submittedValues, $this->ids['ContributionPage']['QuickConfig']);
    //check if contribution is created on org.
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $organizationID,
    ]);

    $activity = $this->callAPISuccessGetSingle('Activity', [
      'source_record_id' => $contribution['id'],
      'contact_id' => $individualID,
      'activity_type_id' => 'Contribution',
      'return' => 'target_contact_id',
      'version' => 3,
    ]);
    $this->assertEquals([$submittedValues['contact_id']], $activity['target_contact_id']);
    $this->assertEquals($individualID, $activity['source_contact_id']);
    $repeatContribution = $this->callAPISuccess('Contribution', 'repeattransaction', [
      'original_contribution_id' => $contribution['id'],
      'contribution_status_id' => 'Pending',
      'version' => 3,
      'api.Payment.create' => [
        'total_amount' => 100,
        'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      ],
    ]);
    $activity = $this->callAPISuccessGetSingle('Activity', [
      'source_record_id' => $repeatContribution['id'],
      'activity_type_id' => 'Contribution',
      'return' => ['target_contact_id', 'source_contact_id'],
    ]);
    $this->assertEquals([$organizationID], $activity['target_contact_id']);
    $this->assertEquals($individualID, $activity['source_contact_id']);
  }

  public function testOnBehalfInstantPayment(): void {
    $individualID = $this->individualCreate();
    // create a contribution page which is later used to make pay-later contribution
    $this->contributionPageQuickConfigCreate();
    $organizationID = $this->organizationCreate(['organization_name' => 'Big Tech', 'email_primary.email' => 'big_tech@example.org']);
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $organizationID,
      'relationship_type_id:name' => 'Employee of',
      'is_current_employer' => 1,
    ]);
    $submittedValues = $this->getBillingSubmitValues() + [
      'price_' . $this->ids['PriceField']['other_amount'] => 100,
      'price_' . $this->ids['PriceField']['contribution_amount'] => '',
      'price_' . $this->ids['PriceField']['membership_amount'] => '',
      'frequency_interval' => 1,
      'onbehalf_contact_id' => $organizationID,
      'contact_id' => $individualID,
    ];

    $this->submitOnlineContributionForm($submittedValues, $this->ids['ContributionPage']['QuickConfig']);
  }

  /**
   * The 'existing organization' dropdown is always submitted by the browser,
   * even when the contact chooses the 'Enter a new organization' radio
   * instead - so it will hold whichever related organization is listed
   * first. The membership being signed up for must still be attached to the
   * newly-created organization, not hijacked onto that stale dropdown value.
   */
  public function testOnBehalfNewOrganizationMembershipIsNotStolenByExistingOrg(): void {
    $mainLocationTypeID = $this->getLocationTypeID('Main');
    $individualID = $this->createLoggedInUser();
    $existingOrgID = $this->organizationCreate([
      'organization_name' => 'Existing Org',
      'email_primary.email' => 'existing-org@example.org',
    ]);
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $individualID,
      'contact_id_b' => $existingOrgID,
      'relationship_type_id:name' => 'Employee of',
      'is_current_employer' => 1,
      'is_permission_a_b:name' => 'View and update',
    ]);

    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, FALSE, FALSE);
    $membershipTypeID = reset($this->ids['MembershipType']);

    $existingMembership = $this->createTestEntity('Membership', [
      'contact_id' => $existingOrgID,
      'membership_type_id' => $membershipTypeID,
    ], 'existingOrgMembership');

    $this->createTestEntity('UFJoin', [
      'module' => 'on_behalf',
      'uf_group_id.name' => 'on_behalf_organization',
      'entity_id' => $this->getContributionPageID('QuickConfig'),
      'entity_table' => 'civicrm_contribution_page',
      'weight' => 1,
      'is_active' => 1,
      // Note: this must be a plain array, not a pre-encoded JSON string - API4
      // json-encodes 'serialize'-type fields itself, and will double-encode
      // (wrapping in an array first) a value that isn't already an array.
      'module_data' => ['on_behalf' => ['is_for_organization' => 2, 'default' => ['for_organization' => 'Organization']]],
    ], 'on_behalf');

    $this->submitOnlineContributionForm($this->getBillingSubmitValues() + [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      // The select always submits a value, regardless of which org_option radio is chosen.
      'onbehalfof_id' => $existingOrgID,
      'org_option' => 1,
      'onbehalf' => [
        'organization_name' => 'Brand New Org',
        "phone-$mainLocationTypeID-1" => '11122233',
        "email-$mainLocationTypeID" => 'brand-new-org@example.org',
        "street_address-$mainLocationTypeID" => '456 New Org Street',
        "city-$mainLocationTypeID" => 'Newville',
        "postal_code-$mainLocationTypeID" => '99999',
        "country-$mainLocationTypeID" => 1228,
        "state_province-$mainLocationTypeID" => 1021,
      ],
    ], $this->getContributionPageID('QuickConfig'));

    $newOrgID = (int) Contact::get(FALSE)
      ->addWhere('contact_type', '=', 'Organization')
      ->addWhere('organization_name', '=', 'Brand New Org')
      ->execute()->single()['id'];

    $this->assertCount(1, Membership::get(FALSE)
      ->addWhere('contact_id', '=', $newOrgID)
      ->addWhere('membership_type_id', '=', $membershipTypeID)
      ->execute(), 'The membership should be created against the newly-created organization.');

    // The pre-existing organization's membership must not have been renewed
    // as a side effect of someone else signing up a different organization.
    $refreshedExistingMembership = Membership::get(FALSE)
      ->addWhere('id', '=', $existingMembership['id'])
      ->execute()->single();
    $this->assertEquals($existingMembership['end_date'], str_replace('-', '', $refreshedExistingMembership['end_date']));
  }

  /**
   * An anonymous submitter, with no permissioned relationship to the
   * organization, renews the organization's membership.
   *
   * The organization is matched by dedupe on the details entered, and its
   * existing membership must be renewed (or upgraded to another type of the
   * same member-of organization) rather than a second membership created.
   *
   * @dataProvider getRenewalMembershipTypes
   */
  public function testOnBehalfAnonymousRenewsExistingOrganizationMembership(string $renewalMembershipType): void {
    $mainLocationTypeID = $this->getLocationTypeID('Main');
    $this->restoreMembershipTypes();
    foreach (\CRM_Member_BAO_MembershipType::getAllMembershipTypes() as $membershipType) {
      $this->ids['MembershipType'][strtolower($membershipType['name'])] = $membershipType['id'];
    }
    $organizationID = $this->organizationCreate([
      'organization_name' => 'Renewing Org',
      'email_primary.email' => 'renewing-org@example.org',
    ]);
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, FALSE, FALSE);
    $year = (int) (CRM_Utils_Time::date('Y')) - 1;
    $existingMembership = $this->createTestEntity('Membership', [
      'contact_id' => $organizationID,
      'membership_type_id:name' => 'Student',
      'join_date' => $year . '-01-01',
      'start_date' => $year . '-01-01',
      'end_date' => $year . '-12-31',
    ], 'organization_membership');

    $this->createTestEntity('UFJoin', [
      'module' => 'on_behalf',
      'uf_group_id.name' => 'on_behalf_organization',
      'entity_id' => $this->getContributionPageID('QuickConfig'),
      'entity_table' => 'civicrm_contribution_page',
      'weight' => 1,
      'is_active' => 1,
      'module_data' => ['on_behalf' => ['is_for_organization' => 2, 'default' => ['for_organization' => 'Organization']]],
    ], 'on_behalf');

    $this->submitOnlineContributionForm($this->getBillingSubmitValues() + [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_' . strtolower($renewalMembershipType)],
      'onbehalf' => [
        'organization_name' => 'Renewing Org',
        "email-$mainLocationTypeID" => 'renewing-org@example.org',
      ],
    ], $this->getContributionPageID('QuickConfig'));

    $membership = Membership::get(FALSE)
      ->addSelect('id', 'end_date', 'membership_type_id:name')
      ->addWhere('contact_id', '=', $organizationID)
      ->execute()->single();
    $this->assertSame($existingMembership['id'], $membership['id']);
    $this->assertSame($renewalMembershipType, $membership['membership_type_id:name']);
    $this->assertGreaterThan($year . '-12-31', $membership['end_date']);

    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id.contact_id', '=', $organizationID)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->execute()->single();
    $this->assertSame($existingMembership['id'], $lineItem['entity_id']);
  }

  public static function getRenewalMembershipTypes(): array {
    return [
      'same type' => ['Student'],
      'upgrade' => ['General'],
    ];
  }

  /**
   * Test that submitting other amount works with non-english currency formatting.
   *
   * @dataProvider getThousandSeparators
   *
   * @param string $thousandSeparator
   *
   * @throws \CRM_Core_Exception
   */
  public function testOtherAmountConfirm(string $thousandSeparator) : void {
    $this->setCurrencySeparators($thousandSeparator);
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 1, 'fee_amount' => .72]);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['other_amount'] => $this->formatMoneyInput(555.00),
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contribution_page_id' => $this->getContributionPageID(), 'version' => 4]);
    $this->assertSame(655.0, $contribution['total_amount']);
  }

  /**
   * Test the amount is assigned to the template as a number.
   *
   * Confirm.tpl and ThankYou.tpl format it with `|crmMoney`, which cannot
   * parse an amount that has already been formatted for display.
   *
   * @dataProvider getThousandSeparators
   *
   * @param string $thousandSeparator
   *
   * @throws \CRM_Core_Exception
   */
  public function testAmountIsAssignedUnformatted(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $form = $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['other_amount'] => $this->formatMoneyInput(1234.56),
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());
    // 1234.56 other amount + 100 membership fee.
    $form->checkTemplateVariable('amount', 1334.56);
  }

  /**
   * Test the tax calculation when using a quick config price set with a membership selection & a contribution (radio) selection.
   *
   * Expected amount is $100 non-tax deductible + $25 with an additional $2.50 tax.
   */
  public function testSeparatePaymentWithTax(): void {
    $this->enableTaxAndInvoicing();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Donation'));
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => $this->ids['PriceFieldValue']['contribution_amount_25'],
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contribution_page_id' => $this->getContributionPageID(), 'version' => 4]);
    $this->assertSame(2.5, $contribution['tax_amount']);
    $this->assertSame(127.5, $contribution['total_amount']);
  }

  /**
   * Test the tax calculation when using a quick config price set with a membership selection & a contribution (radio) selection.
   *
   * Expected total amount is $200 - ie
   * - $100 non-tax deductible
   * + $100 entered in 'other_amount' which we treat as inclusive..
   *
   * $100 inclusive reverse-engineers to $90.91 + 10% tax of $9.09 = 100
   */
  public function testSeparatePaymentWithTaxOtherAmount(): void {
    $this->enableTaxAndInvoicing();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Donation'));
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['other_amount'] => 100,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contribution_page_id' => $this->getContributionPageID(), 'version' => 4]);
    $this->assertSame(9.09, $contribution['tax_amount']);
    $this->assertSame(200.0, $contribution['total_amount']);
  }

  /**
   * Test the confirm form with a separate membership payment configured.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSeparatePaymentConfirm(): void {
    $this->contributionPageQuickConfigCreate([], [], TRUE, TRUE, TRUE, TRUE);
    $form = $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['other_amount'] => 100,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());
    $contributions = $this->callAPISuccess('Contribution', 'get', ['contribution_page_id' => $this->getContributionPageID(), 'sequential' => TRUE])['values'];
    $financialTrxnId = $this->callAPISuccess('EntityFinancialTrxn', 'get', ['entity_id' => $contributions[0]['id'], 'entity_table' => 'civicrm_contribution', 'sequential' => 1])['values'][0]['financial_trxn_id'];
    $financialTrxn = $this->callAPISuccess('FinancialTrxn', 'get', [
      'id' => $financialTrxnId,
    ])['values'][$financialTrxnId];
    $this->assertSame('1111', $financialTrxn['pan_truncation']);
    $this->assertSame(1, $financialTrxn['card_type_id']);

    $form->checkTemplateVariable('is_separate_payment', TRUE);
    // Two emails were sent - check both. The first is a contribution
    // online receipt & the second is the membership online receipt.
    $this->assertMailSentContainingStrings(
      [
        'Contribution Information',
        '<td style="padding: 4px; border-bottom: 1px solid #999; background-color: #f7f7f7;">
           Amount        </td>
          <td style="padding: 4px; border-bottom: 1px solid #999;">
           $100.00         </td>
         </tr>',
        '************1111',
      ],
    );
    $this->assertMailSentContainingStrings([
      'Membership Information',
      'Membership Type       </td>
       <td style="padding: 4px; border-bottom: 1px solid #999;">
         General       </td>',
      '$100.00',
      'Membership Start Date',
      '************1111',
    ], 1);
    $this->assertMailSentContainingHeaderString('Test Frontend title', 0);
    $this->assertMailSentContainingHeaderString('Test Frontend title', 1);
  }

  /**
   * Create a basic contribution page.
   *
   * @param array $params
   * @param bool $isDefaultContributionPriceSet
   *
   * @return int
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  protected function createContributionPage(array $params, bool $isDefaultContributionPriceSet = TRUE): int {
    $contributionPageID = (int) $this->callAPISuccess('ContributionPage', 'create', array_merge([
      'title' => 'Test Contribution Page',
      'financial_type_id' => 'Campaign Contribution',
      'currency' => 'USD',
      'financial_account_id' => 1,
      'is_active' => 1,
      'is_allow_other_amount' => 1,
      'min_amount' => 20,
      'max_amount' => 2000,
      'is_email_receipt' => TRUE,
    ], $params))['id'];
    if ($isDefaultContributionPriceSet) {
      PriceSetEntity::create(FALSE)->setValues([
        'entity_table' => 'civicrm_contribution_page',
        'entity_id' => $contributionPageID,
        'price_set_id:name' => 'default_contribution_amount',
      ])->execute();
    }
    return $contributionPageID;
  }

  /**
   * Test Tax Amount is calculated properly when using PriceSet with Field Type = Text/Numeric Quantity
   *
   * This test creates a pending (pay later) contribution with 3 line items
   *
   * |qty  | unit_price| line_total| tax |total including tax|
   * | 1   | 10        | 10        | 0     |     10 |
   * | 180   | 16.95   | 3051      |305.1  |  3356.1|
   * | 110   | 2.95    | 324.5     | 32.45 |   356.95|
   *
   * Contribution total = 3723.05
   *  made up of  tax 337.55
   *          non tax 3385.5
   *
   * @param string $thousandSeparator
   *   punctuation used to refer to thousands.
   *
   * @throws \CRM_Core_Exception
   *
   * @dataProvider getThousandSeparators
   */
  public function testSubmitContributionComplexPriceSetPayLater(string $thousandSeparator): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->setCurrencySeparators($thousandSeparator);
    $this->enableTaxAndInvoicing();
    $this->contributionPageWithPriceSetCreate([], ['is_quick_config' => FALSE]);
    // This function sets the Tax Rate at 10% - it currently has no way to pass Tax Rate into it - so let's work with 10%
    $this->addTaxAccountToFinancialType($this->ids['FinancialType']['second']);
    $submitParams = [
      'id' => $this->getContributionPageID(),
      'first_name' => 'J',
      'last_name' => 'T',
      "email-$billingLocationTypeID" => 'JT@ohcanada.ca',
      'receive_date' => date('Y-m-d H:i:s'),
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('ContributionPage'),
    ];

    // Add Existing PriceField
    // qty = 1; unit_price = $10.00. No sales tax.
    $submitParams['price_' . $this->ids['PriceField']['radio_field']] = $this->ids['PriceFieldValue']['10_dollars'];

    // Set quantity for our 16.95 text field to 180 - ie 180 * 16.95 is the code and 180 * 16.95 * 0.10 is the tax.
    $submitParams['price_' . $this->ids['PriceField']['text_field_16.95']] = 180;

    // Set quantity for our 2.95 text field to 110 - ie 180 * 2.95 is the code and 110 * 2.95 * 0.10 is the tax.
    $submitParams['price_' . $this->ids['PriceField']['text_field_2.95']] = 110;

    // This is the correct Tax Amount - use it later to compare to what the CiviCRM Core came up with at the LineItem level
    $taxAmount = ((180 * 16.95 * 0.10) + (110 * 2.95 * 0.10));
    $totalAmount = 10 + (180 * 16.95) + (110 * 2.95);

    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID());
    $this->validateAllContributions();

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contribution_page_id' => $this->getContributionPageID(),
    ]);

    $lineItems = LineItem::get()->addWhere('contribution_id', '=', $contribution['id'])->execute();
    $this->assertEquals($lineItems[0]['line_total'] + $lineItems[1]['line_total'] + $lineItems[2]['line_total'], round($totalAmount, 2), 'Line Item Total is incorrect.');
    $this->assertEquals(round($lineItems[0]['tax_amount'] + $lineItems[1]['tax_amount'] + $lineItems[2]['tax_amount'], 2), round($taxAmount, 2), 'Wrong Sales Tax Amount is calculated and stored.');
    $mailUtil = new CiviMailUtils($this);
    $this->callAPISuccess('Payment', 'create', [
      'contribution_id' => $contribution['id'],
      'total_amount' => round($totalAmount + $taxAmount, 2),
      'payment_instrument_id' => 'Check',
      'version' => 3,
    ]);
    $mailUtil->checkMailLog([\Civi::format()->money(337.55), 'Tax Rate', 'Subtotal']);
  }

  /**
   * Test form submission with basic price set.
   */
  public function testSubmit(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->contributionPageWithPriceSetCreate();
    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'first_name' => 'J',
      'last_name' => 'T',
      "email-$billingLocationTypeID" => 'JT@ohcanada.ca',
      'receive_date' => date('Y-m-d H:i:s'),
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('ContributionPage'),
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
    ]);
    $contribution = $this->getCreatedContribution();
    $this->assertSame(5.00, $contribution['non_deductible_amount']);
  }

  /**
   * Test that the non-deductible amount configured on a quantity-enabled
   * price field value scales with the quantity entered, rather than being
   * applied as a flat per-unit amount regardless of quantity.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/6808
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitQuantityScalesNonDeductibleAmount(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->contributionPageWithPriceSetCreate();
    PriceFieldValue::update(FALSE)
      ->addWhere('id', '=', $this->ids['PriceFieldValue']['text_field_2.95'])
      ->setValues(['non_deductible_amount' => 1])
      ->execute();

    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'first_name' => 'J',
      'last_name' => 'T',
      "email-$billingLocationTypeID" => 'JT@ohcanada.ca',
      'receive_date' => date('Y-m-d H:i:s'),
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('ContributionPage'),
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['free'],
      'price_' . $this->ids['PriceField']['text_field_2.95'] => 3,
    ]);
    $contribution = $this->getCreatedContribution();
    $this->assertSame(3.00, $contribution['non_deductible_amount']);
  }

  /**
   * Test form submission with multiple option price set.
   *
   * @param string $thousandSeparator
   *   punctuation used to refer to thousands.
   *
   * @dataProvider getThousandSeparators
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitContributionPageWithPriceSetTaxEnabled(string $thousandSeparator): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->setCurrencySeparators($thousandSeparator);
    $this->enableTaxAndInvoicing();
    $this->contributionPageWithPriceSetCreate([], ['is_quick_config' => FALSE]);
    // This function sets the Tax Rate at 10% - it currently has no way to pass Tax Rate into it - so let's work with 10%
    $this->addTaxAccountToFinancialType($this->ids['FinancialType']['second']);
    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'first_name' => 'Billy',
      'last_name' => 'Gruff',
      "email-$billingLocationTypeID" => 'billy@goat.gruff',
      'receive_date' => date('Y-m-d H:i:s'),
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('ContributionPage'),
      // qty = 1 * unit_price = $10.00 = 10. No sales tax.
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      // qty = 2 * unit_price = $16.95 = 33.90. Tax = $3.39.
      'price_' . $this->ids['PriceField']['text_field_16.95'] => 2,
    ] + $this->getBillingSubmitValues(),
      $this->getContributionPageID()
    );

    $contribution = Contribution::get()->addWhere('contribution_page_id', '=', $this->getContributionPageID())->execute()->first();
    $this->assertSame(47.29, $contribution['total_amount']);
    $lineItems = $this->callAPISuccess('LineItem', 'get', [
      'contribution_id' => $contribution['id'],
    ]);
    $this->assertSame(2, $lineItems['count']);
    $totalLineAmount = 0;
    foreach ($lineItems['values'] as $lineItem) {
      $totalLineAmount += $lineItem['line_total'];
    }
    $this->assertSame(43.90, $totalLineAmount);
    $this->assertMailSentContainingStrings([
      \Civi::format()->money(3.39),
      'Tax Rate',
      'Subtotal',
    ]);
  }

  /**
   * Test submit with a membership block in place.
   *
   * This test uses a quick config price set - which means line items
   * do not show on the receipts. Separate payments are only supported
   * with quick config.
   *
   * We are expecting a separate payment for the membership vs the contribution.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipBlockIsSeparatePaymentPaymentProcessorNow(): void {
    $this->contributionPageQuickConfigCreate([], [], TRUE, TRUE, TRUE, TRUE);
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 1, 'fee_amount' => .72]);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => $this->ids['PriceFieldValue']['contribution_amount_15'],
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID());

    $contributions = $this->callAPISuccess('Contribution', 'get', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ])['values'];
    $this->assertCount(2, $contributions);
    $membershipPayment = $this->callAPISuccess('MembershipPayment', 'getsingle', ['return' => ['contribution_id', 'membership_id'], 'version' => 3]);
    $this->assertArrayHasKey($membershipPayment['contribution_id'], $contributions);
    $membership = $this->callAPISuccessGetSingle('Membership', ['id' => $membershipPayment['membership_id']]);
    $this->assertEquals($membership['contact_id'], $contributions[$membershipPayment['contribution_id']]['contact_id']);
    $lineItem = $this->callAPISuccessGetSingle('LineItem', ['entity_table' => 'civicrm_membership']);
    $this->assertEquals($membership['id'], $lineItem['entity_id']);
    $this->assertEquals($membershipPayment['contribution_id'], $lineItem['contribution_id']);
    $this->assertSame(1.0, $lineItem['qty']);
    $this->assertSame(100.0, $lineItem['unit_price']);
    $this->assertSame(100.0, $lineItem['line_total']);
    foreach ($contributions as $contribution) {
      $this->assertSame(.72, $contribution['fee_amount']);
      $this->assertEquals($contribution['total_amount'] - .72, $contribution['net_amount']);
    }
    $this->assertMailSentContainingStrings(['$15.00', 'Contribution Information'], 0);
    $this->assertMailSentContainingStrings([
      'Membership Information',
      'Membership Type',
      'General',
      'Membership Start Date',
      'Membership Fee',
      '$100',
    ], 1);
  }

  /**
   * Test submit opting for the membership and not the contribution.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitMembershipBlockNotSeparatePaymentMembershipOnly(): void {
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => -1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID());

    $contribution = $this->callAPISuccess('Contribution', 'getsingle', ['contribution_page_id' => $this->getContributionPageID()]);
    $membershipPayment = $this->callAPISuccess('MembershipPayment', 'getsingle', ['contribution_id' => $contribution['id'], 'version' => 3]);
    $this->callAPISuccessGetSingle('LineItem', ['contribution_id' => $contribution['id'], 'entity_id' => $membershipPayment['membership_id']]);
    $this->assertMailSentContainingStrings([
      'Dear Dave,',
      'Membership Information',
      'Membership Type General',
      'Membership Start Date',
      'Membership Expiration',
      'Membership Fee',
      'Amount $100.00',
    ]);
    $this->assertMailSentContainingHeaderString('Test Frontend title');
  }

  /**
   * Test that a profile set to notify on submission sends the notification.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6970
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitSendsProfileNotification(): void {
    // Profile notifications bounce if the site From address is still the placeholder.
    SiteEmailAddress::update(FALSE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->addWhere('is_default', '=', TRUE)
      ->addValue('email', 'site@example.org')
      ->execute();
    $this->contributionPageWithPriceSetCreate();
    UFGroup::update(FALSE)
      ->addWhere('id', '=', $this->ids['UFGroup']['ContributionPage_post'])
      ->addValue('notify', 'profile-notify@example.org')
      ->execute();
    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'first_name' => 'Dave',
      'last_name' => 'Notified',
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
    ] + $this->getBillingSubmitValues());

    $this->assertMailSentCount(2);
    $this->assertMailSentContainingHeaderString('profile-notify@example.org');
    $this->assertMailSentContainingString('Notified');
  }

  public function testSubmitWithPremium(): void {
    $this->contributionPageWithPriceSetCreate();
    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'selectProduct' => $this->ids['Product']['ContributionPage'],
      'options_' . $this->ids['Product']['ContributionPage'] => 'clumsy smurf',
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
    ] + $this->getBillingSubmitValues());

    $this->assertMailSentCount(1);
    $this->assertMailSentContainingStrings([
      'clumsy smurf',
      'Blue Creature',
      'sku-be-do',
      '.97',
    ]);
  }

  /**
   * A premium with a fixed period starts on the configured day of the current year.
   */
  public function testSubmitWithFixedPeriodPremium(): void {
    $this->contributionPageWithPriceSetCreate();
    Product::update(FALSE)->addWhere('id', '=', $this->ids['Product']['ContributionPage'])
      ->setValues([
        'period_type' => 'fixed',
        'fixed_period_start_day' => 101,
        'duration_unit' => 'year',
        'duration_interval' => 1,
      ])
      ->execute();
    $this->submitOnlineContributionForm([
      'id' => $this->getContributionPageID(),
      'selectProduct' => $this->ids['Product']['ContributionPage'],
      'options_' . $this->ids['Product']['ContributionPage'] => 'clumsy smurf',
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
    ] + $this->getBillingSubmitValues());

    $premium = ContributionProduct::get(FALSE)
      ->addWhere('contribution_id.contribution_page_id', '=', $this->getContributionPageID())
      ->execute()->single();
    $year = (int) date('Y');
    $this->assertEquals($year . '-01-01', substr($premium['start_date'], 0, 10));
    $this->assertEquals(($year + 1) . '-01-01', substr($premium['end_date'], 0, 10));
  }

  /**
   * CRM-21711 Test that custom fields on relevant memberships get updated when
   * updating multiple memberships
   *
   * @throws \CRM_Core_Exception
   */
  public function testCustomFieldsOnMembershipGetUpdated(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $contactID = $this->individualCreate();
    $contactID1 = $this->organizationCreate();
    $contactID2 = $this->organizationCreate();

    // create membership types
    $membershipTypeOne = civicrm_api3('MembershipType', 'create', [
      'domain_id' => 1,
      'name' => 'One',
      'member_of_contact_id' => $contactID1,
      'duration_unit' => 'year',
      'minimum_fee' => 50,
      'duration_interval' => 1,
      'period_type' => 'fixed',
      'fixed_period_start_day' => '101',
      'fixed_period_rollover_day' => '1231',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'weight' => 50,
      'is_active' => 1,
      'visibility' => 'Public',
    ]);

    $membershipTypeTwo = civicrm_api3('MembershipType', 'create', [
      'domain_id' => 1,
      'name' => 'Two',
      'member_of_contact_id' => $contactID2,
      'duration_unit' => 'year',
      'minimum_fee' => 50,
      'duration_interval' => 1,
      'period_type' => 'fixed',
      'fixed_period_start_day' => '101',
      'fixed_period_rollover_day' => '1231',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'weight' => 51,
      'is_active' => 1,
      'visibility' => 'Public',
    ]);

    //create custom Fields
    $membershipCustomFieldsGroup = civicrm_api3('CustomGroup', 'create', [
      'title' => 'Custom Fields on Membership',
      'extends' => 'Membership',
    ]);

    $membershipCustomField = civicrm_api3('CustomField', 'create', [
      'custom_group_id' => $membershipCustomFieldsGroup['id'],
      'name' => 'my_membership_custom_field',
      'label' => 'Membership Custom Field',
      'data_type' => 'String',
      'html_type' => 'Text',
      'is_active' => TRUE,
      'text_length' => 255,
    ]);

    // Create profile.
    $membershipCustomFieldsProfile = $this->createTestEntity('UFGroup', [
      'is_active' => 1,
      'group_type' => 'Membership,Individual',
      'title' => 'Membership Custom Fields',
      'add_captcha' => 0,
      'is_map' => '0',
      'is_edit_link' => '0',
      'is_uf_link' => '0',
      'is_update_dupe' => '0',
    ]);

    // add custom fields to profile
    civicrm_api3('UFField', 'create', [
      'uf_group_id' => $membershipCustomFieldsProfile['id'],
      'field_name' => 'custom_' . $membershipCustomField['id'],
      'is_active' => '1',
      'visibility' => 'User and User Admin Only',
      'in_selector' => '0',
      'is_searchable' => '0',
      'label' => 'custom text field on membership',
      'field_type' => 'Membership',
    ]);

    $contribPage = civicrm_api3('ContributionPage', 'create', [
      'title' => 'Membership',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'financial_account_id' => 1,
      'is_credit_card_only' => '0',
      'is_monetary' => '0',
      'is_recur' => '0',
      'is_confirm_enabled' => '1',
      'is_recur_interval' => '0',
      'is_recur_installments' => '0',
      'adjust_recur_start_date' => '0',
      'is_pay_later' => '1',
      'pay_later_text' => 'I will send payment by check',
      'is_partial_payment' => '0',
      'is_email_receipt' => '0',
      'is_active' => '1',
      'amount_block_is_active' => '0',
      'currency' => 'USD',
      'is_share' => '0',
      'is_billing_required' => '0',
      'contribution_type_id' => '2',
      'is_allow_other_amount' => 1,
      'min_amount' => 10,
      'max_amount' => 1000,
    ]);
    $contribPage1 = $contribPage['id'];

    //create price set with two options for the two different memberships
    $priceSet = civicrm_api3('PriceSet', 'create', [
      'title' => 'Two Membership Type Checkbox',
      'extends' => 'CiviMember',
      'is_active' => 1,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
    ]);
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_price_set_entity (entity_table, entity_id, price_set_id) VALUES('civicrm_contribution_page', $contribPage1, {$priceSet['id']})");

    $priceField = civicrm_api3('PriceField', 'create', [
      'price_set_id' => $priceSet['id'],
      'name' => 'mt',
      'label' => 'Membership Types',
      'html_type' => 'CheckBox',
      'is_enter_qty' => '0',
      'weight' => '1',
      'is_display_amounts' => '1',
      'options_per_line' => '1',
      'is_active' => '1',
      'is_required' => '0',
      'visibility_id' => '1',
    ]);

    $priceFieldOption1 = civicrm_api3('PriceFieldValue', 'create', [
      'price_field_id' => $priceField['id'],
      'name' => 'membership_type_one',
      'label' => 'Membership Type One',
      'amount' => '50',
      'weight' => '1',
      'membership_type_id' => $membershipTypeOne['id'],
      'membership_num_terms' => '1',
      'is_default' => '0',
      'is_active' => '1',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'non_deductible_amount' => '0.00',
      'contribution_type_id' => '2',
    ]);

    $priceFieldOption2 = civicrm_api3('PriceFieldValue', 'create', [
      'price_field_id' => $priceField['id'],
      'name' => 'membership_type_two',
      'label' => 'Membership Type Two',
      'amount' => '50',
      'weight' => '1',
      'membership_type_id' => $membershipTypeTwo['id'],
      'membership_num_terms' => '1',
      'is_default' => '0',
      'is_active' => '1',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'non_deductible_amount' => '0.00',
      'contribution_type_id' => '2',
    ]);

    // assign profile with custom fields to contribution page
    civicrm_api3('UFJoin', 'create', [
      'module' => 'CiviContribute',
      'weight' => '1',
      'uf_group_id' => $membershipCustomFieldsProfile['id'],
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $contribPage1,
    ]);
    MembershipBlock::create(FALSE)->setValues([
      'entity_id' => $contribPage1,
      'entity_table' => 'civicrm_contribution_page',
      'is_separate_payment' => FALSE,
    ])->execute();

    $this->submitOnlineContributionForm([
      'id' => $contribPage1,
      "custom_{$membershipCustomField['id']}" => 'Hello',
      'price_' . $priceField['id'] => [$priceFieldOption1['id'] => 1, $priceFieldOption2['id'] => 1],
      'invoiceID' => '9a6f7b49358dc31c3604e463b225c5be',
      'email' => 'admin@example.com',
      'description' => 'Membership Contribution',
      'contact_id' => $contactID,
      "email-$billingLocationTypeID" => 'test@test.com',
      'amount' => 100,
    ], $contribPage1);
    $membership1 = civicrm_api3('Membership', 'getsingle', [
      'contact_id' => $contactID,
      'membership_type_id' => $membershipTypeOne['id'],
    ]);
    $this->assertSame('Hello', $membership1["custom_{$membershipCustomField['id']}"]);

    $membership2 = civicrm_api3('Membership', 'getsingle', [
      'contact_id' => $contactID,
      'membership_type_id' => $membershipTypeTwo['id'],
    ]);
    $this->assertSame('Hello', $membership2["custom_{$membershipCustomField['id']}"]);
  }

  /**
   * Test non-membership donation on a contribution page
   * using membership PriceSet.
   */
  public function testDonationOnMembershipPagePriceSet(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $contactID = $this->individualCreate();
    $this->createPriceSetWithPage();
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['default'] => $this->ids['PriceFieldValue']['donation'],
      'email' => 'admin@example.com',
      'contact_id' => $contactID,
      'select_contact_id' => $contactID,
      "email-$billingLocationTypeID" => 'test@test.com',
      'is_pay_later' => 1,
    ], $this->ids['ContributionPage']['default']);

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $contactID,
    ]);
    //Check no membership is created.
    $this->callAPIFailure('Membership', 'getsingle', [
      'contact_id' => $contactID,
    ]);
    $this->contributionDelete($contribution['id']);
    // Membership price set.
    $this->submitOnlineContributionForm([
      "price_{$this->ids['PriceField']['default']}" => $this->ids['PriceFieldValue']['one_term_membership'],
      'email' => 'admin@example.com',
      'currencyID' => 'USD',
      'description' => 'Membership Contribution',
      'contact_id' => $contactID,
      'select_contact_id' => $contactID,
      "email-$billingLocationTypeID" => 'test@test.com',
      'is_pay_later' => 1,
    ], $this->ids['ContributionPage']['default']);

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $contactID,
    ]);
    //Check membership is created for the contact.
    $membership = $this->callAPISuccessGetSingle('Membership', [
      'contact_id' => $contactID,
    ]);
    $membershipPayment = $this->callAPISuccessGetSingle('MembershipPayment', [
      'contribution_id' => $contribution['id'],
      'version' => 3,
    ]);
    $this->assertEquals($membershipPayment['membership_id'], $membership['id']);
  }

  /**
   * Test a zero dollar membership (quick config, not separate payment).
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitMembershipBlockNotSeparatePaymentZeroDollarsWithEmail(): void {
    $this->membershipTypeCreateFree();
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE);
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => -1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_free'],
      'id' => $this->getContributionPageID(),
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contribution_page_id' => $this->getContributionPageID()]);
    $this->callAPISuccessGetSingle('MembershipPayment', ['version' => 3, 'contribution_id' => $contribution['id']]);
    //Assert only one mail is being sent.
    $this->assertMailSentCount(1);
    $this->assertMailSentContainingStrings([
      'Free',
    ]);
    $this->assertMailSentNotContainingString('Amount');
  }

  /**
   * Get the just-created contribution.
   *
   * @return array
   */
  protected function getCreatedContribution(): array {
    return $this->callAPISuccessGetSingle('Contribution', [
      'contribution_page_id' => $this->getContributionPageID(),
      'version' => 4,
    ]);
  }

  /**
   * Test submit recurring pledge.
   *
   * - we process 1 pledge with a future start date. A recur contribution and the pledge should be created with first payment date in the future.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitPledgePaymentPaymentProcessorRecurFuturePayment(): void {
    $this->contributionPageWithPriceSetCreate([
      'adjust_recur_start_date' => TRUE,
      'is_pay_later' => FALSE,
    ]);
    $this->setUpPledgeBlock();
    $this->setDummyProcessorResult(['payment_status_id' => 1, 'trxn_id' => 'create_first_success']);

    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'pledge_frequency_interval' => 1,
      'pledge_frequency_unit' => 'week',
      'pledge_installments' => 3,
      'is_pledge' => TRUE,
      'pledge_block_id' => $this->ids['PledgeBlock']['default'],
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    // Check if contribution created.
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contribution_page_id' => $this->getContributionPageID(),
      // Will be pending when actual payment processor is used (dummy processor does not support future payments).
      'contribution_status_id' => 'Completed',
    ]);

    $this->assertSame('create_first_success', $contribution['trxn_id']);

    // Check if pledge created.
    $pledge = Pledge::get()->execute()->single();
    $this->assertEquals(date('Ymd', strtotime($pledge['start_date'])), date('Ymd', strtotime('+1 month')));
    $this->assertSame(30.00, $pledge['amount']);

    // Check if pledge payments created.
    $pledgePayment = $this->callAPISuccess('pledge_payment', 'get', ['pledge_id' => $pledge['id'], 'sequential' => 1]);
    $this->assertSame(3, $pledgePayment['count']);
    $this->assertEquals(date('Ymd', strtotime($pledgePayment['values'][0]['scheduled_date'])), date('Ymd', strtotime('+1 month')));
    $this->assertSame(10.00, $pledgePayment['values'][0]['scheduled_amount']);
    // Will be pending when actual payment processor is used (dummy processor does not support future payments).
    $this->assertSame(1, $pledgePayment['values'][0]['status_id']);

    // Check contribution recur record.
    $recur = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $contribution['contribution_recur_id']]);
    $this->assertEquals(date('Ymd', strtotime($recur['start_date'])), date('Ymd', strtotime('+1 month')));
    $this->assertSame(10.00, $recur['amount']);
    // In progress status.
    $this->assertSame(5, $recur['contribution_status_id']);
  }

  /**
   * Test submit pledge payment.
   *
   * - test submitting a pledge payment using contribution form.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitPledgePayment(): void {
    $this->testSubmitPledgePaymentPaymentProcessorRecurFuturePayment();
    $pledge = Pledge::get()->execute()->single();
    $secondPledgePayment = $this->callAPISuccess('pledge_payment', 'get', [
      'pledge_id' => $pledge['id'],
      'sequential' => 1,
    ])['values'][1];
    $this->assertSame(2, $secondPledgePayment['status_id']);

    $this->submitOnlineContributionForm([
      'pledge_amount' => [$secondPledgePayment['id'] => 1],
      'pledge_frequency_unit' => 'month',
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'cid' => $pledge['contact_id'],
      'contact_id' => $pledge['contact_id'],
      'is_pledge' => TRUE,
      'pledge_block_id' => $this->ids['PledgeBlock']['default'],
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID(), [
      'pledgeId' => $pledge['id'],
      'cid' => $pledge['contact_id'],
      'cs' => CRM_Contact_BAO_Contact_Utils::generateChecksum($pledge['contact_id']),
    ]);

    // Check if contribution created.
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contribution_page_id' => $pledge['contribution_page_id'],
      'contribution_status_id' => 'Completed',
      'contact_id' => $pledge['contact_id'],
      'contribution_recur_id' => ['IS NULL' => 1],
    ]);

    $this->assertSame(10.00, $contribution['total_amount']);
    $pledgePayment = $this->callAPISuccess('PledgePayment', 'get', ['pledge_id' => $pledge['id']])['values'];
    $this->assertSame(1, $pledgePayment[$secondPledgePayment['id']]['status_id'], 'This pledge payment should have been completed');
    $this->assertEquals($contribution['id'], $pledgePayment[$secondPledgePayment['id']]['contribution_id']);
  }

  /**
   * Test submit recurring (yearly) membership with immediate confirmation (IATS style).
   *
   * - we process 2 membership transactions against with a recurring contribution against a contribution page with an immediate
   * processor (IATS style - denoted by returning trxn_id)
   * - the first creates a new membership, completed contribution, in progress recurring. Check these
   * - create another - end date should be extended
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipPriceSetPaymentPaymentProcessorRecurInstantPaymentYear(): void {
    $this->doSubmitMembershipPriceSetPaymentPaymentProcessorRecurInstantPayment(['duration_unit' => 'year', 'recur_frequency_unit' => 'year']);
  }

  /**
   * Test submit recurring (monthly) membership with immediate confirmation (IATS style).
   *
   * - we process 2 membership transactions against with a recurring contribution against a contribution page with an immediate
   * processor (IATS style - denoted by returning trxn_id)
   * - the first creates a new membership, completed contribution, in progress recurring. Check these
   * - create another - end date should be extended
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipPriceSetPaymentPaymentProcessorRecurInstantPaymentMonth(): void {
    $this->doSubmitMembershipPriceSetPaymentPaymentProcessorRecurInstantPayment(['duration_unit' => 'month', 'recur_frequency_unit' => 'month']);
  }

  /**
   * Helper function for testSubmitMembershipPriceSetPaymentProcessorRecurInstantPayment*
   *
   * @param array $params
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function doSubmitMembershipPriceSetPaymentPaymentProcessorRecurInstantPayment(array $params = []): void {
    $membershipTypeParams['duration_unit'] = $params['duration_unit'];
    if ($params['recur_frequency_unit'] === $params['duration_unit']) {
      $durationUnit = $params['duration_unit'];
    }
    else {
      $durationUnit = NULL;
    }
    if (empty($this->ids['MembershipType'])) {
      $membershipTypeParams = array_merge([
        'minimum_fee' => 2,
      ], $membershipTypeParams);
      $this->ids['MembershipType'] = [$this->membershipTypeCreate($membershipTypeParams)];
    }
    $contributionPageParameters = [
      'is_recur' => TRUE,
      'recur_frequency_unit' => 'month',
    ];
    $this->contributionPageQuickConfigCreate($contributionPageParameters, [], FALSE, TRUE, TRUE, TRUE);
    $dummyPP = Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $dummyPP->setDoDirectPaymentResult(['payment_status_id' => 1, 'trxn_id' => 'create_first_success']);
    $processor = $dummyPP->getPaymentProcessor();

    if ($params['recur_frequency_unit'] === $params['duration_unit']) {
      // Membership will be in "New" state because it will get confirmed as payment matches
      $expectedMembershipStatus = $this->getMembershipStatusID('New');
    }
    else {
      // Membership will still be in "Pending" state as it won't get confirmed as payment doesn't match
      $expectedMembershipStatus = $this->getMembershipStatusID('Pending');
    }

    $submitParams = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'is_recur' => 1,
      'billing_first_name' => 'Billy',
      'billing_middle_name' => 'Goat',
      'billing_last_name' => 'Gruff',
      'email-Primary' => 'billy-goat@the-bridge.net',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'frequency_interval' => 1,
      'frequency_unit' => $params['recur_frequency_unit'],
    ] + $this->getBillingSubmitValues();
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID());
    $contribution = $this->callAPISuccess('contribution', 'getsingle', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ]);
    $this->assertEquals($processor['payment_instrument_id'], $contribution['payment_instrument_id']);

    $this->assertSame('create_first_success', $contribution['trxn_id']);
    $membershipPayment = $this->callAPISuccess('membership_payment', 'getsingle', ['version' => 3]);
    $this->assertEquals($membershipPayment['contribution_id'], $contribution['id']);
    $membership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    $this->assertEquals($membership['contact_id'], $contribution['contact_id']);
    $this->assertEquals($expectedMembershipStatus, $membership['status_id']);
    $this->callAPISuccess('ContributionRecur', 'getsingle', ['id' => $contribution['contribution_recur_id']]);
    $this->assertEquals($contribution['contribution_recur_id'], $membership['contribution_recur_id']);

    $this->callAPISuccess('line_item', 'getsingle', ['contribution_id' => $contribution['id'], 'entity_id' => $membership['id']]);
    //renew it with processor setting completed - should extend membership
    $submitParams['contact_id'] = $contribution['contact_id'];
    $dummyPP->setDoDirectPaymentResult(['payment_status_id' => 1, 'trxn_id' => 'create_second_success']);
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID());
    $this->callAPISuccess('contribution', 'getsingle', [
      'id' => ['NOT IN' => [$contribution['id']]],
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ]);
    $renewedMembership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    if ($durationUnit) {
      // We only have an end_date if frequency units match, otherwise membership won't be auto-renewed and dates won't be calculated.
      $renewedMembershipEndDate = $this->membershipRenewalDate($durationUnit, $membership['end_date']);
      $this->assertEquals($renewedMembershipEndDate, $renewedMembership['end_date']);
    }
    $recurringContribution = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $contribution['contribution_recur_id']]);
    $this->assertEquals($processor['payment_instrument_id'], $recurringContribution['payment_instrument_id']);
    $this->assertSame(5, $recurringContribution['contribution_status_id']);
  }

  /**
   * Helper function to set up contribution page which can be used to purchase a
   * membership type for different intervals.
   */
  public function setUpMultiIntervalMembershipContributionPage(): void {
    // These all have auto_renew set to 2 - ie require auto-renew.
    $this->membershipTypeCreate([
      'title' => 'monthly',
      'auto_renew' => 2,
      'duration_unit' => 'month',
      'minimum_fee' => 10,
    ], 'monthly');

    $this->membershipTypeCreate([
      'title' => 'bi_monthly',
      'auto_renew' => 2,
      'duration_unit' => 'month',
      'duration_interval' => 2,
      'minimum_fee' => 79,
    ], 'bi_monthly');

    $this->membershipTypeCreate([
      'auto_renew' => 2,
      'title' => 'yearly',
      'duration_unit' => 'year',
      'minimum_fee' => 100,
    ], 'yearly');
    $this->contributionPageQuickConfigCreate([], [], FALSE);
  }

  /**
   * Test submit with a membership block in place.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @param bool $isQuickConfig
   */
  public function testSubmitMultiIntervalMembershipContributionPage(bool $isQuickConfig): void {
    $this->setUpMultiIntervalMembershipContributionPage();
    PriceSet::update()->setValues(['is_quick_config' => $isQuickConfig])->addWhere('id', '=', $this->ids['PriceSet']['QuickConfig'])->execute();
    if (!$isQuickConfig) {
      $this->createTestEntity('PriceFieldValue', [
        'name' => 'CRM-21177_12_Months',
        'label' => 'CRM-21177 - 12 Months',
        'amount' => 200,
        'membership_num_terms' => 12,
        'membership_type_id' => $this->ids['MembershipType']['monthly'],
        'price_field_id' => $this->ids['PriceField']['membership_amount'],
        'financial_type_id:name' => 'Member Dues',
      ], 'membership_12_months');
    }
    $submitParams = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_monthly'],
      'first_name' => 'Billy',
      'last_name' => 'Gruff',
      'email' => 'billy@goat.gruff',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'credit_card_number' => '4111111111111111',
      'credit_card_type' => 'Visa',
      'credit_card_exp_date' => ['M' => 9, 'Y' => 2040],
      'cvv2' => '123',
    ];
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID());
    $membership = $this->callAPISuccessGetSingle('Membership', []);
    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['id' => $membership['contribution_recur_id']]);
    $this->assertSame('month', $contributionRecur['frequency_unit']);
    $this->assertSame(1, $contributionRecur['frequency_interval']);

    $submitParams['price_' . $this->ids['PriceField']['membership_amount']] = $this->ids['PriceFieldValue']['membership_yearly'];
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID());
    $membership = $this->callAPISuccessGetSingle('Membership', ['membership_type_id' => $this->ids['MembershipType']['yearly']]);
    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['id' => $membership['contribution_recur_id']]);
    $this->assertSame('year', $contributionRecur['frequency_unit']);
    $this->assertSame(1, $contributionRecur['frequency_interval']);

    if (!$isQuickConfig) {
      $submitParams['price_' . $this->ids['PriceField']['membership_amount']] = $this->ids['PriceFieldValue']['membership_12_months'];
      $this->submitOnlineContributionForm($submitParams,
        $this->getContributionPageID());
      $contribution = $this->callAPISuccess('Contribution', 'get', [
        'contribution_page_id' => $this->getContributionPageID(),
        'sequential' => 1,
        'api.ContributionRecur.getsingle' => [],
        'version' => 3,
      ]);
      $this->assertSame('1', $contribution['values'][0]['api.ContributionRecur.getsingle']['frequency_interval']);
      $this->assertSame('1', $contribution['values'][1]['api.ContributionRecur.getsingle']['frequency_interval']);
      $this->assertSame('12', $contribution['values'][2]['api.ContributionRecur.getsingle']['frequency_interval']);

      $this->assertSame('month', $contribution['values'][0]['api.ContributionRecur.getsingle']['frequency_unit']);
      $this->assertSame('year', $contribution['values'][1]['api.ContributionRecur.getsingle']['frequency_unit']);
      $this->assertSame('month', $contribution['values'][2]['api.ContributionRecur.getsingle']['frequency_unit']);
    }

    $submitParams['price_' . $this->ids['PriceField']['membership_amount']] = $this->ids['PriceFieldValue']['membership_bi_monthly'];
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID());
    $membership = $this->callAPISuccessGetSingle('Membership', ['membership_type_id' => $this->ids['MembershipType']['bi_monthly']]);
    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['id' => $membership['contribution_recur_id']]);
    $this->assertSame('month', $contributionRecur['frequency_unit']);
    $this->assertSame(2, $contributionRecur['frequency_interval']);
  }

  /**
   * Test process with instant payment when more than one configured for the page.
   *
   * @see https://issues.civicrm.org/jira/browse/CRM-16923
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitRecurMultiProcessorInstantPayment(): void {
    $paymentProcessor1ID = $this->paymentProcessorCreate([
      'payment_processor_type_id:name' => 'Dummy',
      'name' => 'dummy',
      'class_name' => 'Payment_Dummy',
      'billing_mode' => 1,
      'payment_instrument_id:name' => 'Credit Card',
    ]);
    $paymentProcessor2ID = $this->paymentProcessorCreate([
      'payment_processor_type_id:name' => 'Dummy',
      'name' => 'processor 2',
      'class_name' => 'Payment_Dummy',
      'billing_mode' => 1,
    ]);
    $dummyPP = Civi\Payment\System::singleton()->getById($paymentProcessor2ID);
    $dummyPP->setDoDirectPaymentResult([
      'payment_status_id' => 1,
      'trxn_id' => 'create_first_success',
      'fee_amount' => .85,
    ]);
    $this->contributionPageWithPriceSetCreate([
      'payment_processor' => [$paymentProcessor2ID, $paymentProcessor1ID],
    ]);

    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'is_recur' => 1,
      'frequency_interval' => 1,
      'frequency_unit' => 'month',
      'payment_processor_id' => $paymentProcessor2ID,
    ], $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
      'return' => ['trxn_id', 'total_amount', 'fee_amount', 'net_amount'],
    ]);
    $this->assertSame('create_first_success', $contribution['trxn_id']);
    $this->assertSame(10.0, $contribution['total_amount']);
    $this->assertSame(.85, $contribution['fee_amount']);
    $this->assertSame(9.15, $contribution['net_amount']);

    $trxn = \Civi\Api4\EntityFinancialTrxn::get(FALSE)
      ->addWhere('entity_id', '=', $contribution['id'])
      ->addWhere('entity_table', '=', 'civicrm_contribution')
      ->addSelect('financial_trxn_id', 'financial_trxn_id.*', 'financial_trxn_id.status_id:name', 'financial_trxn_id.payment_instrument_id:name', 'financial_trxn_id.to_financial_account_id:name')
      ->execute()->first();
    $this->assertEquals($contribution['total_amount'], $trxn['financial_trxn_id.total_amount']);
    $this->assertSame('Completed', $trxn['financial_trxn_id.status_id:name']);
    $this->assertSame('Debit Card', $trxn['financial_trxn_id.payment_instrument_id:name']);
    $this->assertSame('Payment Processor Account', $trxn['financial_trxn_id.to_financial_account_id:name']);

    $entityTrxn = \Civi\Api4\EntityFinancialTrxn::get(FALSE)
      ->addWhere('financial_trxn_id', '=', $trxn['financial_trxn_id'])
      ->addWhere('entity_table', '=', 'civicrm_financial_item')
      ->execute()->single();
    $financialItem = \Civi\Api4\FinancialItem::get(FALSE)
      ->addWhere('id', '=', $entityTrxn['entity_id'])
      ->addSelect('*', 'status_id:name', 'financial_account_id:name')
      ->execute()->single();
    $this->assertEquals($entityTrxn['amount'], $financialItem['amount']);
    $this->assertSame('Paid', $financialItem['status_id:name']);
    $this->assertSame('Financial Type 1', $financialItem['financial_account_id:name']);
    // This checks that empty Sales tax rows are not being created. If for any reason it needs to be removed the
    // line should be copied into all the functions that call this function & evaluated there
    // Be really careful not to remove or bypass this without ensuring stray rows do not re-appear
    // when calling completeTransaction or repeatTransaction.
    $this->callAPISuccessGetCount('FinancialItem', ['description' => 'Sales Tax', 'amount' => 0], 0);
  }

  public function testSubmitInHonorOfContributionPage(): void {
    $tributeProfile = $this->callAPISuccess('UFGroup', 'create', [
      'group_type' => [
        'Individual',
        'Contact',
      ],
      'title' => 'Tribute',
      'frontend_title' => 'Tribute',
    ]);
    $fields = [
      'First Name' => 'first_name',
      'Last Name' => 'last_name',
      'Street Address (Home)' => 'street_address',
      'City (Home)' => 'city',
      'Postal Code (Home)' => 'postal_code',
      'Country (Home)' => 'country',
      'State (Home)' => 'state_province',
    ];
    foreach ($fields as $label => $fieldName) {
      $field_type = 'Individual';
      if ($fieldName !== 'first_name' && $fieldName !== 'last_name') {
        $field_type = 'Contact';
      }
      $params = [
        'uf_group_id' => $tributeProfile['id'],
        'field_name' => $fieldName,
        'label' => $label,
        'field_type' => $field_type,
      ];
      if ($field_type === 'Contact') {
        $params['location_type_id'] = $this->getLocationTypeID('Home');
      }
      $this->callAPISuccess('UFField', 'create', $params);
    }
    $this->contributionPageWithPriceSetCreate();
    $this->createTestEntity('UFJoin', [
      'is_active' => 1,
      'module' => 'soft_credit',
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $this->getContributionPageID(),
      'uf_group_id' => $tributeProfile['id'],
      'module_data' => [
        'soft_credit' => [
          'soft_credit_types' => [
            0 => '1',
            1 => '2',
          ],
          'default' => [
            'honor_block_title' => 'SL Test',
            'honor_block_text' => '',
          ],
        ],
      ],
    ], 'tribute');
    // To replicate https://lab.civicrm.org/dev/core/-/work_items/6403 alter the natural sort order
    // by forcing the pre profile join id higher than the soft_credit / honoree profile ID.
    $newID = $this->ids['UFJoin']['tribute'] + 1;
    CRM_Core_DAO::executeQuery('UPDATE civicrm_uf_join SET id = ' . $newID . ' WHERE weight = 1 AND module = "CiviContribute"');
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['payment_status_id' => 1, 'fee_amount' => .72]);
    $homeLocationTypeID = $this->getLocationTypeID('Home');
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'id' => $this->getContributionPageID(),
      'soft_credit_type_id' => 2,
      'honor' => [
        'first_name' => 'James',
        'last_name' => 'Bond',
        "street_address-$homeLocationTypeID" => 'Vaxhaul Cross',
        "city-$homeLocationTypeID" => 'London',
        "postal_code-$homeLocationTypeID" => 'M4K1J1',
        "country-$homeLocationTypeID" => 1039,
        "state_province-$homeLocationTypeID" => 1068,
      ],
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contribution_page_id' => $this->getContributionPageID(), 'version' => 4]);
    $this->assertSame(10.0, $contribution['total_amount']);
    // Ensure that Honoree details have been pritned
    $this->assertMailSentContainingStrings(
      [
        'In Memory of',
        'Name    James Bond',
        'Vaxhaul Cross',
        'Public Page Pre Profile',
        'email	dave@example.com',
      ],
    );
  }

  /**
   * Basic setup for membership tests.
   * @return array
   */
  public function setupMembershipContributionPage($isLoggedIn = TRUE): array {
    if ($isLoggedIn) {
      $this->createLoggedInUser();
    }
    $this->individualCreate([], 'member_other');
    $this->individualCreate(['first_name' => 'Dave', 'last_name' => 'Wong', 'email_primary.email' => 'dave@example.com'], 'member');
    $this->restoreMembershipTypes();
    $membershipTypes = \CRM_Member_BAO_MembershipType::getAllMembershipTypes();
    // Make sure the MembershipType ids are set as restoreMembershipTypes just uses Api4 to create the types.
    if (!empty($membershipTypes)) {
      foreach ($membershipTypes as $membershipType) {
        $name = strtolower($membershipType['name']);
        if (empty($this->ids['MembershipType'][$name])) {
          $this->ids['MembershipType'][$name] = $membershipType['id'];
        }
      }
    }
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE, 'existingMemberPage');
    $year = (int) (CRM_Utils_Time::date('Y')) - 1;
    // Create a membership against another contact to check it is not 'stolen'.
    $this->createTestEntity('Membership', [
      'membership_type_id:name' => 'Student',
      'contact_id' => $this->ids['Contact']['member_other'],
      'start_date' => $year . '-01-02',
      'join_date' => $year . '-01-02',
      'end_date' => $year . '-12-31',
    ], 'other_member');
    $original_membership = Membership::create(FALSE)
      ->addValue('membership_type_id:name', 'Student')
      ->addValue('contact_id', $this->ids['Contact']['member'])
      ->addValue('start_date', $year . '-01-01')
      ->addValue('join_date', $year . '-01-01')
      ->addValue('end_date', $year . '-12-31')
      ->execute()
      ->first();
    return ['original_membership' => $original_membership];
  }

  /**
   * Test to make sure that a membership renewal doesn't happen when a payment
   * fails.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipRenewalFailedPayment() : void {
    $items = $this->setupMembershipContributionPage();
    $original_membership = $items['original_membership'];
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['is_error' => 1]);
    $submitParams = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_student'],
      'contact_id' => $this->ids['Contact']['member'],
      'first_name' => 'Billy',
      'last_name' => 'Gruff',
      'email' => 'billy@goat.gruff',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Credit Card'),
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'credit_card_number' => '4111111111111111',
      'credit_card_type' => 'Visa',
      'credit_card_exp_date' => ['M' => 9, 'Y' => 2040],
      'cvv2' => '123',
    ];
    $this->submitOnlineContributionForm($submitParams,
        $this->getContributionPageID('existingMemberPage'), ['cid' => $this->ids['Contact']['member']]);
    // Make sure we have a filed payment/contribution.
    $this->callAPISuccessGetCount('Contribution', [
      'contact_id' => $this->ids['Contact']['member'],
      'contribution_status_id' => 2,
    ], 1);
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    $expectedDate = date('Y-m-d', strtotime($original_membership['end_date']));
    // Make sure that the end data hasn't changed since payment failed.
    $this->assertEquals($expectedDate, $membership['end_date']);
  }

  /**
   * Test to make sure that a membership renewal finds the membership on the contact to renew.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitMembershipRenewalSuccessMatchCorrectContact() : void {
    $items = $this->setupMembershipContributionPage(FALSE);
    $original_membership = $items['original_membership'];
    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => -1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_student'],
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID('existingMemberPage'));
    // Make sure the other membership was not renewed.
    $otherMembership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member_other'])
      ->execute()
      ->first();
    $this->assertEquals(strtotime($original_membership['end_date']), strtotime($otherMembership['end_date']));
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    // Make sure that the right membership was renewed.
    $this->assertGreaterThan(strtotime($original_membership['end_date']), strtotime($membership['end_date']));
  }

  /**
   * Test to make sure that a membership renewal happens when a payment is successful.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipRenewalSuccessPayment() : void {
    $items = $this->setupMembershipContributionPage();
    $original_membership = $items['original_membership'];
    $this->submitOnlineContributionForm([
      'contact_id' => $this->ids['Contact']['member'],
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => -1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_student'],
      'id' => $this->getContributionPageID('existingMemberPage'),
      'credit_card_exp_date' => [
        'M' => 9,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID('existingMemberPage'), ['cid' => $this->ids['Contact']['member']]);
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    // Make sure that the end data has changed since payment succeeded.
    $this->assertGreaterThan($original_membership['end_date'], $membership['end_date']);
  }

  /**
   * Test to make sure that a membership type doesn't change when a payment
   * fails.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipTypeChangedFailedPayment() : void {
    $items = $this->setupMembershipContributionPage();
    $original_membership = $items['original_membership'];
    $processor = \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult(['is_error' => 1]);
    $submitParams = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'contact_id' => $this->ids['Contact']['member'],
      'first_name' => 'Billy',
      'last_name' => 'Gruff',
      'email' => 'billy@goat.gruff',
      'payment_instrument_id' => $this->getPaymentInstrumentID('Credit Card'),
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'credit_card_number' => '4111111111111111',
      'credit_card_type' => 'Visa',
      'credit_card_exp_date' => ['M' => 9, 'Y' => 2040],
      'cvv2' => '123',
    ];
    $this->submitOnlineContributionForm($submitParams,
      $this->getContributionPageID('existingMemberPage'), ['cid' => $this->ids['Contact']['member']]);
    // Make sure we have a filed payment/contribution.
    $this->callAPISuccessGetCount('Contribution', [
      'contact_id' => $this->ids['Contact']['member'],
      'contribution_status_id' => 2,
    ], 1);
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    // Make sure that the end data hasn't changed since payment failed.
    $expectedDate = date('Y-m-d', strtotime($original_membership['end_date']));
    $this->assertEquals($expectedDate, $membership['end_date']);
    // Make sure that the membership type doesnt change due to failed payment.
    $this->assertEquals($original_membership['membership_type_id'], $membership['membership_type_id']);
  }

  /**
   * Test to make sure that a membership type changes when a payment is successful.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitMembershipTypeChangeSuccessPayment() : void {
    $items = $this->setupMembershipContributionPage();
    $original_membership = $items['original_membership'];
    $this->submitOnlineContributionForm([
      'contact_id' => $this->ids['Contact']['member'],
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'id' => $this->getContributionPageID('existingMemberPage'),
      'credit_card_exp_date' => [
        'M' => 9,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID('existingMemberPage'), ['cid' => $this->ids['Contact']['member']]);
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    // Make sure that the end data has changed since payment succeeded.
    $this->assertGreaterThan($original_membership['end_date'], $membership['end_date']);
    // Make sure the membership type is changed.
    $this->assertEquals($this->ids['MembershipType']['general'], $membership['membership_type_id']);
  }

  /**
   * Test renewing an existing membership when using the "Someone else"
   * option on the ContributionPage.
   */
  public function testSubmitSomeoneElseMembershipRenewal(): void {
    // Create and log in a contact "logged_in"
    $this->createLoggedInUser();
    // Create a another contact called "member"
    $this->individualCreate([], 'member');
    $this->restoreMembershipTypes();
    $membershipTypes = \CRM_Member_BAO_MembershipType::getAllMembershipTypes();
    // Make sure the MembershipType ids are set as restoreMembershipTypes just uses Api4 to create the types.
    if (!empty($membershipTypes)) {
      foreach ($membershipTypes as $membershipType) {
        $name = strtolower($membershipType['name']);
        if (empty($this->ids['MembershipType'][$name])) {
          $this->ids['MembershipType'][$name] = $membershipType['id'];
        }
      }
    }
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, TRUE, TRUE, 'existingMemberPage');
    $year = (int) (CRM_Utils_Time::date('Y')) - 1;
    // Create original membership for member contact.
    $original_membership = Membership::create(FALSE)
      ->addValue('membership_type_id:name', 'Student')
      ->addValue('contact_id', $this->ids['Contact']['member'])
      ->addValue('start_date', $year . '-01-01')
      ->addValue('join_date', $year . '-01-01')
      ->addValue('end_date', $year . '-12-31')
      ->execute()
      ->first();
    $this->createPriceSetWithPage();
    // Submit the form as the logged_in contact, but renewal should be for member contact.
    $this->submitOnlineContributionForm([
      'contact_id' => $this->ids['Contact']['logged_in'],
      'select_contact_id' => $this->ids['Contact']['member'],
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => -1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_student'],
      'id' => $this->getContributionPageID('existingMemberPage'),
      'credit_card_exp_date' => [
        'M' => 9,
        'Y' => (int) (CRM_Utils_Time::date('Y')) + 1,
      ],
    ] + $this->getBillingSubmitValues(),
    $this->getContributionPageID('existingMemberPage'), ['cid' => $this->ids['Contact']['logged_in']]);

    $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['member'],
    ]);
    $membership = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['member'])
      ->execute()
      ->first();
    // Make sure that the end data has changed since payment succeeded.
    $this->assertGreaterThan($original_membership['end_date'], $membership['end_date']);
  }

  /**
   * An employee who inherits the employer's membership pays for that
   * membership type for themselves. They get a membership of their own and
   * the employer's membership is left alone.
   */
  public function testSubmitWithInheritedMembershipCreatesOwnMembership(): void {
    $this->createEmployeeWithInheritedMembership();
    $employerMembership = $this->getMembership($this->ids['Membership']['employer']);

    $this->submitMembershipForSelf();

    $this->assertSame($employerMembership['end_date'], $this->getMembership($this->ids['Membership']['employer'])['end_date']);
    $ownMemberships = $this->getOwnMemberships($this->ids['Contact']['logged_in']);
    $this->assertCount(1, $ownMemberships);
    $contributionID = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['logged_in'])
      ->execute()->single()['id'];
    $this->assertSame($ownMemberships[0]['id'], LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->execute()->single()['entity_id']);
  }

  /**
   * An employee who has their own membership as well as an inherited one
   * renews their own, even when the inherited one started more recently.
   */
  public function testSubmitWithInheritedMembershipRenewsOwnMembership(): void {
    $this->createEmployeeWithInheritedMembership([
      'join_date' => date('Y-m-d', strtotime('-6 months')),
      'start_date' => date('Y-m-d', strtotime('-6 months')),
      'end_date' => date('Y-m-d', strtotime('+6 months -1 day')),
    ]);
    $employerMembership = $this->getMembership($this->ids['Membership']['employer']);
    $ownMembership = $this->getMembership($this->ids['Membership']['own']);

    $this->submitMembershipForSelf();

    $this->assertSame($employerMembership['end_date'], $this->getMembership($this->ids['Membership']['employer'])['end_date']);
    $this->assertCount(1, $this->getOwnMemberships($this->ids['Contact']['logged_in']));
    $this->assertGreaterThan($ownMembership['end_date'], $this->getMembership($this->ids['Membership']['own'])['end_date']);
  }

  /**
   * The renewal link for an inherited membership, which the contact dashboard
   * offers once it has expired, renews the membership it is inherited from.
   */
  public function testSubmitRenewalLinkForInheritedMembershipRenewsOwner(): void {
    $this->createEmployeeWithInheritedMembership();
    $employerMembership = $this->getMembership($this->ids['Membership']['employer']);
    $inheritedMembershipID = Membership::get(FALSE)
      ->addWhere('owner_membership_id', '=', $employerMembership['id'])
      ->addWhere('contact_id', '=', $this->ids['Contact']['logged_in'])
      ->execute()->single()['id'];

    $this->submitMembershipForSelf(['mid' => $inheritedMembershipID]);

    $this->assertGreaterThan($employerMembership['end_date'], $this->getMembership($this->ids['Membership']['employer'])['end_date']);
    $this->assertCount(0, $this->getOwnMemberships($this->ids['Contact']['logged_in']));
  }

  /**
   * Create a logged-in employee who inherits the membership of their employer.
   *
   * The membership type on the quick config page is inherited by employees.
   *
   * @param array $ownMembership
   *   Values for a membership of the employee's own, created before the
   *   employer's, if they should have one.
   */
  private function createEmployeeWithInheritedMembership(array $ownMembership = []): void {
    $employeeID = $this->createLoggedInUser();
    $employerID = $this->organizationCreate(['organization_name' => 'Employer'], 'employer');
    $this->contributionPageQuickConfigCreate([], [], FALSE, TRUE, FALSE, FALSE);
    $membershipTypeID = reset($this->ids['MembershipType']);
    MembershipType::update(FALSE)
      ->addWhere('id', '=', $membershipTypeID)
      ->addValue('relationship_type_id', [$this->getRelationshipTypeID('Employee of')])
      ->addValue('relationship_direction', ['b_a'])
      ->execute();
    if ($ownMembership) {
      $this->createTestEntity('Membership', $ownMembership + [
        'contact_id' => $employeeID,
        'membership_type_id' => $membershipTypeID,
      ], 'own');
    }
    $this->createTestEntity('Membership', [
      'contact_id' => $employerID,
      'membership_type_id' => $membershipTypeID,
    ], 'employer');
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $employeeID,
      'contact_id_b' => $employerID,
      'relationship_type_id:name' => 'Employee of',
    ]);
  }

  /**
   * Submit the quick config page for its membership type, as the logged-in contact.
   *
   * @param array $urlParameters
   */
  private function submitMembershipForSelf(array $urlParameters = []): void {
    $this->submitOnlineContributionForm($this->getBillingSubmitValues() + [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
    ], $this->getContributionPageID('QuickConfig'), $urlParameters);
  }

  /**
   * @param int $membershipID
   *
   * @return array
   */
  private function getMembership(int $membershipID): array {
    return Membership::get(FALSE)->addWhere('id', '=', $membershipID)->execute()->single();
  }

  /**
   * Get the memberships the contact holds that are not inherited.
   *
   * @param int $contactID
   *
   * @return array
   */
  private function getOwnMemberships(int $contactID): array {
    return (array) Membership::get(FALSE)
      ->addWhere('contact_id', '=', $contactID)
      ->addWhere('owner_membership_id', 'IS NULL')
      ->execute();
  }

  /**
   * Test form submission zero dollars with basic price set.
   */
  public function testSubmitZeroDollar(): void {
    $this->contributionPageWithPriceSetCreate();
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['free'],
      'payment_processor_id' => '',
      'amount' => 0,
    ], $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contribution_page_id' => $this->getContributionPageID(),
      'return' => ['non_deductible_amount', 'total_amount'],
    ]);

    $this->assertEquals($this->formatMoneyInput(0), $contribution['non_deductible_amount']);
    $this->assertEquals($this->formatMoneyInput(0), $contribution['total_amount']);
  }

  /**
   * Test submit recurring membership with immediate confirmation (IATS style).
   *
   * - we process 2 membership transactions against with a recurring contribution against a contribution page with an immediate
   * processor (IATS style - denoted by returning trxn_id)
   * - the first creates a new membership, completed contribution, in progress recurring. Check these
   * - create another - end date should be extended
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitMembershipComplexPriceSetPaymentPaymentProcessorRecurInstantPayment(): void {
    // Add a membership so membership & contribution are not both 1.
    $preExistingMembershipID = $this->contactMembershipCreate(['contact_id' => $this->individualCreate()]);
    $this->createPriceSetWithPage();
    $this->addSecondOrganizationMembershipToPriceSet();
    $this->paymentProcessorCreate([
      'payment_processor_type_id:name' => 'Dummy',
      'class_name' => 'Payment_Dummy',
      'billing_mode' => 1,
    ], 'dummy');

    $this->setDummyProcessorResult(['payment_status_id' => 1, 'trxn_id' => 'create_first_success']);

    $submitParams = [
      'price_' . $this->ids['PriceField']['default'] => $this->ids['PriceFieldValue']['donation'],
      'price_' . $this->ids['PriceField']['org1'] => $this->ids['PriceFieldValue']['org1'],
      'price_' . $this->ids['PriceField']['org2'] => $this->ids['PriceFieldValue']['org2'],
      'price_' . $this->ids['PriceField']['addon'] => [$this->ids['PriceFieldValue']['straw'] => 1, $this->ids['PriceFieldValue']['feed'] => 1],
      'id' => $this->getContributionPageID(),
      'frequency_interval' => 1,
      'frequency_unit' => 'year',
    ] + $this->getBillingSubmitValues();

    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID());
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id:name' => 'Completed',
      'version' => 4,
    ]);
    $this->assertSame(2, $contribution['payment_instrument_id']);

    $this->assertSame('create_first_success', $contribution['trxn_id']);
    $membershipPayments = $this->callAPISuccess('membership_payment', 'get', [
      'sequential' => 1,
      'contribution_id' => $contribution['id'],
      'version' => 3,
    ]);
    $this->assertSame(2, $membershipPayments['count']);
    $lines = $this->validateTripleLines($contribution['id'], $preExistingMembershipID);
    $this->assertEquals($preExistingMembershipID + 2, $lines[2]['entity_id']);

    $this->callAPISuccessGetSingle('MembershipPayment', ['contribution_id' => $contribution['id'], 'membership_id' => $preExistingMembershipID + 1, 'version' => 3]);
    $membership = $this->callAPISuccessGetSingle('membership', ['id' => $preExistingMembershipID + 1]);

    \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy'])->setDoDirectPaymentResult(['payment_status_id' => 1, 'trxn_id' => 'create_second_success']);
    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID(), ['cid' => $membership['contact_id']]);
    $renewContribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'id' => ['NOT IN' => [$contribution['id']]],
      'version' => 4,
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ]);

    $this->validateTripleLines($renewContribution['id'], $preExistingMembershipID);

    $renewedMembership = $this->callAPISuccessGetSingle('membership', ['id' => $preExistingMembershipID + 1]);
    $expectEndDate = $this->membershipRenewalDate('year', $membership['end_date']);
    $this->assertEquals($expectEndDate, $renewedMembership['end_date']);
  }

  /**
   * Validate contribution with 3 line items.
   *
   * @param int $id
   * @param int $preExistingMembershipID
   *
   * @return array|int
   */
  private function validateTripleLines(int $id, int $preExistingMembershipID) {
    $lines = $this->callAPISuccess('line_item', 'get', [
      'sequential' => 1,
      'contribution_id' => $id,
    ])['values'];
    $this->assertCount(5, $lines);
    $this->assertSame('civicrm_contribution', $lines[0]['entity_table']);
    $this->assertEquals($id, $lines[0]['entity_id']);
    $this->assertSame('civicrm_membership', $lines[1]['entity_table']);
    $this->assertEquals($preExistingMembershipID + 1, $lines[1]['entity_id']);
    $this->assertSame('civicrm_membership', $lines[2]['entity_table']);
    $this->assertSame('civicrm_contribution', $lines[3]['entity_table']);
    $this->assertSame('civicrm_contribution', $lines[4]['entity_table']);
    return $lines;
  }

  /**
   * Extend the price set with a second organisation's membership.
   */
  public function addSecondOrganizationMembershipToPriceSet(): void {
    $organization2ID = $this->organizationCreate();
    $membershipTypes = $this->callAPISuccess('MembershipType', 'get');
    $this->ids['MembershipType'] = array_keys($membershipTypes['values']);
    $this->ids['MembershipType']['org2'] = $this->membershipTypeCreate(['contact_id' => $organization2ID, 'name' => 'Org 2']);
    $priceField = $this->createTestEntity('PriceField', [
      'price_set_id' => $this->ids['PriceSet']['default'],
      'html_type' => 'Radio',
      'name' => 'Org1 Price',
      'label' => 'Org1Price',
    ], 'org1');

    $this->createTestEntity('PriceFieldValue', [
      'name' => 'org1 amount',
      'label' => 'org 1 Amount',
      'amount' => 2,
      'financial_type_id:name' => 'Member Dues',
      'membership_type_id' => reset($this->ids['MembershipType']),
      'price_field_id' => $priceField['id'],
    ], 'org1');

    $priceField = $this->createTestEntity('PriceField', [
      'price_set_id' => $this->ids['PriceSet']['default'],
      'html_type' => 'Radio',
      'name' => 'Org2 Price',
      'label' => 'Org2Price',
    ], 'org2');

    $this->createTestEntity('PriceFieldValue', [
      'name' => 'org2 amount',
      'label' => 'org 2 Amount',
      'amount' => 200,
      'financial_type_id:name' => 'Member Dues',
      'membership_type_id' => $this->ids['MembershipType']['org2'],
      'price_field_id' => $priceField['id'],
    ], 'org2');
  }

  /**
   * Test form submission with billing first & last name where the contact does NOT
   * otherwise have one.
   */
  public function testSubmitNewBillingNameData(): void {
    $this->contributionPageWithPriceSetCreate();
    $contact = $this->callAPISuccess('Contact', 'create', ['contact_type' => 'Individual', 'email' => 'wonderwoman@amazon.com']);
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'id' => $this->getContributionPageID(),
      'first_name' => 'Wonder',
      'last_name' => 'Woman',
      'email' => 'wonderwoman@amazon.com',
    ], $this->getContributionPageID(), ['cid' => $contact['id']]);

    $contact = $this->callAPISuccess('Contact', 'getsingle', [
      'id' => $contact['id'],
      'return' => [
        'first_name',
        'last_name',
        'sort_name',
        'display_name',
      ],
    ]);
    $this->assertEquals([
      'first_name' => 'Wonder',
      'last_name' => 'Woman',
      'display_name' => 'Wonder Woman',
      'sort_name' => 'Woman, Wonder',
      'id' => $contact['id'],
    ], $contact);
  }

  /**
   * Test form submission with billing first & last name where the contact does
   * otherwise have one and should not be overwritten.
   */
  public function testSubmitNewBillingNameDoNotOverwrite(): void {
    $this->contributionPageWithPriceSetCreate();
    $contact = $this->callAPISuccess('Contact', 'create', [
      'contact_type' => 'Individual',
      'email' => 'wonderwoman@amazon.com',
      'first_name' => 'Super',
      'last_name' => 'Boy',
    ]);
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'id' => $this->getContributionPageID(),
      'amount' => 10,
      'billing_first_name' => 'Wonder',
      'billing_last_name' => 'Woman',
      'contactID' => $contact['id'],
      'email' => 'wonderwoman@amazon.com',
    ], $this->getContributionPageID());

    $contact = $this->callAPISuccess('Contact', 'getsingle', [
      'id' => $contact['id'],
      'return' => [
        'first_name',
        'last_name',
        'sort_name',
        'display_name',
      ],
    ]);

    $this->assertEquals([
      'first_name' => 'Super',
      'last_name' => 'Boy',
      'display_name' => 'Super Boy',
      'sort_name' => 'Boy, Super',
      'id' => $contact['id'],
    ], $contact);
  }

  /**
   * Test submit with a membership block in place works with renewal.
   */
  public function testSubmitMembershipBlockNotSeparatePaymentProcessorInstantRenew(): void {
    $this->membershipTypeCreate(['minimum_fee' => 2]);
    $this->contributionPageQuickConfigCreate();
    $this->setDummyProcessorResult(['payment_status_id' => 1]);
    $submittedValues = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'price_' . $this->ids['PriceField']['other_amount'] => 88,
      'email-Primary' => 'billy-goat@the-bridge.net',
    ] + $this->getBillingSubmitValues();
    $this->submitOnlineContributionForm($submittedValues, $this->getContributionPageID());
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', ['contribution_page_id' => $this->getContributionPageID()]);
    $membershipPayment = $this->callAPISuccess('MembershipPayment', 'getsingle', ['contribution_id' => $contribution['id'], 'return' => 'membership_id', 'version' => 3]);
    $this->callAPISuccessGetCount('LineItem', [
      'entity_table' => 'civicrm_membership',
      'entity_id' => $membershipPayment['membership_id'],
    ], 1);

    $this->submitOnlineContributionForm($submittedValues + ['contact_id' => $contribution['contact_id']], $this->getContributionPageID());

    $this->callAPISuccessGetCount('LineItem', [
      'entity_table' => 'civicrm_membership',
      'entity_id' => $membershipPayment['membership_id'],
    ], 2);
    $membership = $this->callAPISuccessGetSingle('Membership', [
      'id' => $membershipPayment['membership_id'],
      'return' => ['end_date', 'join_date', 'start_date'],
    ]);
    $this->assertEquals(date('Y-m-d'), $membership['start_date']);
    $this->assertEquals(date('Y-m-d'), $membership['join_date']);
    $this->assertEquals(date('Y-m-d', strtotime('+ 2 year - 1 day')), $membership['end_date']);
  }

  /**
   * Test that when a transaction fails the pending contribution remains.
   *
   * An activity should also be created. CRM-16417.
   */
  public function testSubmitPaymentProcessorFailure(): void {
    $this->contributionPageWithPriceSetCreate();
    $this->createLoggedInUser();
    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['radio_field'] => $this->ids['PriceFieldValue']['10_dollars'],
      'credit_card_exp_date' => ['M' => 9, 'Y' => 2008],
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    $contribution = $this->callAPISuccessGetSingle('contribution', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 'Failed',
    ]);

    $this->callAPISuccessGetSingle('activity', [
      'source_record_id' => $contribution['id'],
      'activity_type_id' => 'Failed Payment',
    ]);
  }

  /**
   * Test submit recurring membership with delayed confirmation (Authorize.net
   * style)
   * - we process 2 membership transactions against with a recurring
   * contribution against a contribution page with a delayed processor
   * (Authorize.net style - denoted by NOT returning trxn_id)
   * - the first creates a pending membership, pending contribution, pending
   * recurring. Check these
   * - complete the transaction
   * - create another - end date should NOT be extended
   */
  public function testSubmitMembershipPriceSetPaymentPaymentProcessorRecurDelayed(): void {
    $this->membershipTypeCreate(['minimum_fee' => 2]);
    $this->contributionPageQuickConfigCreate();
    $this->setDummyProcessorResult(['payment_status_id' => 2]);
    $this->membershipTypeCreate(['title' => 'Student']);

    // Add a contribution & a couple of memberships so the id will not be 1 & will differ from membership id.
    // This saves us from 'accidental success'.
    $this->contributionCreate(['contact_id' => $this->individualCreate()]);
    $this->contactMembershipCreate(['contact_id' => $this->ids['Contact']['individual_0']]);
    $this->contactMembershipCreate(['contact_id' => $this->ids['Contact']['individual_0'], 'membership_type_id' => 'Student']);

    $submitParams = [
      'is_recur' => 1,
      'frequency_interval' => 1,
      'frequency_unit' => 'year',
      'email-Primary' => 'billy-goat@the-bridge.net',
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
    ] + $this->getBillingSubmitValues();

    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID());
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 2,
    ]);

    $membershipPayment = $this->callAPISuccess('membership_payment', 'getsingle', ['version' => 3]);
    $this->assertEquals($membershipPayment['contribution_id'], $contribution['id']);
    $membership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    $this->assertEquals($membership['contact_id'], $contribution['contact_id']);
    $this->assertEquals($this->getMembershipStatusID('Pending'), $membership['status_id']);

    $line = $this->callAPISuccess('line_item', 'getsingle', ['contribution_id' => $contribution['id']]);
    $this->assertSame('civicrm_membership', $line['entity_table']);
    $this->assertEquals($membership['id'], $line['entity_id']);

    $this->callAPISuccess('contribution', 'completetransaction', [
      'id' => $contribution['id'],
      'trxn_id' => 'ipn_called',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'version' => 3,
    ]);
    $line = $this->callAPISuccess('line_item', 'getsingle', ['contribution_id' => $contribution['id']]);
    $this->assertSame('civicrm_membership', $line['entity_table']);
    $this->assertEquals($membership['id'], $line['entity_id']);

    $membership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    //renew it with processor setting completed - should extend membership
    $submitParams = array_merge($submitParams, [
      'contact_id' => $contribution['contact_id'],
      'is_recur' => 1,
      'frequency_interval' => 1,
      'frequency_unit' => 'year',
    ]);

    $this->setDummyProcessorResult(['payment_status_id' => 2]);
    $this->submitOnlineContributionForm($submitParams);
    $newContribution = $this->callAPISuccess('contribution', 'getsingle', [
      'id' => [
        'NOT IN' => [$contribution['id']],
      ],
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 2,
    ]);
    $line = $this->callAPISuccess('line_item', 'getsingle', ['contribution_id' => $newContribution['id']]);
    $this->assertSame('civicrm_membership', $line['entity_table']);
    $this->assertEquals($membership['id'], $line['entity_id']);

    $renewedMembership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    //no renewal as the date hasn't changed
    $this->assertEquals($membership['end_date'], $renewedMembership['end_date']);
    $recurringContribution = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $newContribution['contribution_recur_id']]);
    $this->assertSame(2, $recurringContribution['contribution_status_id']);
  }

  /**
   * A delayed recurring payment for a separately paid membership leaves the membership pending.
   */
  public function testSubmitMembershipBlockIsSeparatePaymentRecurDelayed(): void {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
      'minimum_fee' => 100,
      'auto_renew' => 1,
    ]);
    $this->contributionPageQuickConfigCreate(['is_recur' => TRUE, 'recur_frequency_unit' => 'year'], [], TRUE);
    $this->setDummyProcessorResult(['payment_status_id' => 2]);

    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['contribution_amount'] => $this->ids['PriceFieldValue']['contribution_amount_15'],
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'auto_renew' => 1,
      'is_recur' => 1,
      'frequency_interval' => 1,
      'frequency_unit' => 'year',
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    $membership = Membership::get(FALSE)->addSelect('status_id:name', 'contribution_recur_id')->execute()->single();
    $this->assertNotNull($membership['contribution_recur_id']);
    $this->assertSame('Pending', $membership['status_id:name']);
  }

  /**
   * Test submit recurring membership with immediate confirmation (IATS style).
   *
   * - we process 2 membership transactions against with a recurring contribution against a contribution page with an immediate
   * processor (IATS style - denoted by returning trxn_id)
   * - the first creates a new membership, completed contribution, in progress recurring. Check these
   * - create another - end date should be extended
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitMembershipComplexQuickConfigPaymentPaymentProcessorRecurInstantPayment(): void {
    // Add a membership so membership & contribution are not both 1.
    $preExistingMembershipID = $this->contactMembershipCreate(['contact_id' => $this->individualCreate()]);
    $this->membershipTypeCreate(['minimum_fee' => 2]);
    $this->contributionPageQuickConfigCreate();

    $dummyPP = $this->setDummyProcessorResult(['payment_status_id' => 1, 'trxn_id' => 'create_first_success']);
    $processor = $dummyPP->getPaymentProcessor();

    $submitParams = [
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'email-Primary' => 'billy-goat@the-bridge.net',
      'price_' . $this->ids['PriceField']['other_amount'] => 88,
      'is_recur' => 1,
      'frequency_interval' => 1,
      'frequency_unit' => 'year',
    ] + $this->getBillingSubmitValues();

    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID());
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ]);
    $this->assertEquals($processor['payment_instrument_id'], $contribution['payment_instrument_id']);
    $membership = $this->validateContributionWithContributionAndMembershipLineItems((int) $contribution['id'], $preExistingMembershipID);

    $this->assertSame('create_first_success', $contribution['trxn_id']);
    $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $contribution['contribution_recur_id']]);

    $this->validateContributionWithContributionAndMembershipLineItems((int) $contribution['id'], $preExistingMembershipID);

    //renew it with processor setting completed - should extend membership
    \Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy'])->setDoDirectPaymentResult(['payment_status_id' => 1, 'trxn_id' => 'create_second_success']);
    $this->submitOnlineContributionForm($submitParams, $this->getContributionPageID(), ['cid' => $contribution['contact_id']]);
    $renewContribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'id' => ['NOT IN' => [$contribution['id']]],
      'version' => 4,
      'contribution_page_id' => $this->getContributionPageID(),
      'contribution_status_id' => 1,
    ]);
    $renewedMembership = $this->validateContributionWithContributionAndMembershipLineItems((int) $renewContribution['id'], $preExistingMembershipID);
    $expectedEndDate = $this->membershipRenewalDate('year', $membership['end_date']);
    $this->assertEquals($expectedEndDate, $renewedMembership['end_date']);
    $recurringContribution = $this->callAPISuccess('contribution_recur', 'getsingle', ['id' => $contribution['contribution_recur_id']]);
    $this->assertEquals($processor['payment_instrument_id'], $recurringContribution['payment_instrument_id']);
    $this->assertSame(5, $recurringContribution['contribution_status_id']);
  }

  /**
   * Validates that one contribution has been created with 2 line items.
   *
   * Line items should be valid for one contribution and one membership.
   *
   * @param int $id
   * @param int $preExistingMembershipID
   *
   * @return array
   *   Membership
   *
   * @throws \CRM_Core_Exception
   */
  private function validateContributionWithContributionAndMembershipLineItems(int $id, int $preExistingMembershipID): array {
    $lines = $this->callAPISuccess('LineItem', 'get', [
      'sequential' => 1,
      'contribution_id' => $id,
    ])['values'];
    $this->assertCount(2, $lines);
    $this->assertSame('civicrm_contribution', $lines[1]['entity_table']);
    $this->assertEquals($id, $lines[1]['entity_id']);
    $this->assertSame('civicrm_membership', $lines[0]['entity_table']);
    $this->assertEquals($preExistingMembershipID + 1, $lines[0]['entity_id']);
    $this->callAPISuccessGetSingle('MembershipPayment', ['contribution_id' => $id, 'membership_id' => $preExistingMembershipID + 1, 'version' => 3]);
    $membershipPayment = $this->callAPISuccess('MembershipPayment', 'getsingle', ['contribution_id' => $id, 'version' => 3]);
    $this->assertEquals($membershipPayment['contribution_id'], $id);
    $membership = $this->callAPISuccessGetSingle('membership', ['id' => $membershipPayment['membership_id']]);
    $this->assertEquals($membership['contact_id'], Contribution::get()
      ->addSelect('contact_id')
      ->addWhere('id', '=', $id)
      ->execute()->first()['contact_id']
    );
    $this->assertEquals($this->getMembershipStatusID('New'), $membership['status_id']);
    return $membership;
  }

  /**
   * Test submit with a pay later and check line item in mails.
   */
  public function testSubmitMembershipBlockIsSeparatePaymentPayLaterWithEmail(): void {
    $this->membershipTypeCreate(['minimum_fee' => 2]);
    $this->contributionPageQuickConfigCreate([], [], TRUE);

    $this->submitOnlineContributionForm([
      'price_' . $this->ids['PriceField']['other_amount'] => 1,
      'price_' . $this->ids['PriceField']['membership_amount'] => $this->ids['PriceFieldValue']['membership_general'],
      'billing_first_name' => 'Billy',
      'billing_middle_name' => 'Goat',
      'billing_last_name' => 'Gruff',
      'payment_processor_id' => 0,
      'email-Primary' => 'billy-goat@the-bridge.net',
    ], $this->getContributionPageID());
    $contributions = $this->callAPISuccess('Contribution', 'get', ['contribution_page_id' => $this->getContributionPageID()])['values'];
    $this->assertCount(2, $contributions);
    $this->callAPISuccess('membership_payment', 'getsingle', ['version' => 3, 'contribution_id' => ['IN' => array_keys($contributions)]]);
    $this->assertMailSentContainingStrings([
      'Membership Fee',
      '$2.00',
    ], 1);
  }

  /**
   * Test that emailed receipt for quick-config contribution page does not contain ASCII 0x01 (SOH) characters.
   */
  public function testQuickConfigEmailedReceiptNoASCII0x01(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->contributionPageQuickConfigCreate(
      ['is_email_receipt' => 1],
      [],
      FALSE,
      FALSE,
      TRUE,
      FALSE
    );

    $this->submitOnlineContributionForm([
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'price_' . $this->ids['PriceField']['contribution_amount'] => $this->ids['PriceFieldValue']['contribution_amount_15'],
      'id' => $this->getContributionPageID(),
      "email-$billingLocationTypeID" => 'donor@example.com',
    ] + $this->getBillingSubmitValues(), $this->getContributionPageID());

    $this->assertMailSentCount(1);
    $this->assertMailSentNotContainingString(CRM_Core_DAO::VALUE_SEPARATOR);
  }

}
