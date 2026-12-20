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
use Civi\Api4\ContributionSoft;
use Civi\Api4\LineItem;
use Civi\Api4\Membership;

/**
 *  Test CRM_Member_Form_Membership functions.
 *
 * @package   CiviCRM
 * @group headless
 */
class CRM_Member_Form_MembershipRenewalTest extends CiviUnitTestCase {
  use CRMTraits_Custom_CustomDataTrait;

  /**
   * @var int
   */
  private $financialTypeID;

  /**
   * Test setup for every test.
   *
   * Connect to the database, truncate the tables that will be used
   * and redirect stdin to a temporary file.
   */
  public function setUp(): void {
    parent::setUp();

    // NOTE: This will mock time for PHP. However, some values populated by MySQL ("modified_date") may leak through.
    CRM_Utils_Time::setTime('2020-08-01 01:00:00');

    $this->individualCreate([], 'individual');
    $this->processorCreate();
    $this->financialTypeID = $this->getFinancialTypeID('Member Dues');
    $this->organizationCreate([], 'organization');
    $this->createTestEntity('MembershipType', [
      'domain_id' => 1,
      'name' => 'AnnualFixed',
      'member_of_contact_id' => $this->ids['Contact']['organization'],
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'fixed',
      'fixed_period_start_day' => '101',
      'fixed_period_rollover_day' => '1231',
      'minimum_fee' => 100,
      'financial_type_id' => $this->financialTypeID,
      'relationship_type_id' => [$this->getRelationshipTypeID('Employee of')],
      'relationship_direction' => ['b_a'],
      'max_related' => 10,
    ], 'annual_fixed');
    $this->createTestEntity('MembershipType', [
      'domain_id' => 1,
      'name' => 'Rolling',
      'member_of_contact_id' => $this->ids['Contact']['organization'],
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'minimum_fee' => 100,
      'financial_type_id' => $this->financialTypeID,
      'relationship_type_id' => [$this->getRelationshipTypeID('Employee of')],
      'relationship_direction' => ['b_a'],
      'max_related' => 10,
    ], 'rolling');

    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id:name' => 'AnnualFixed',
      'join_date' => '2020-04-13',
      'source' => 'original_source',
    ]);
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => $this->ids['MembershipType']['rolling'],
      'join_date' => '2020-04-13',
      'source' => 'original_source',
    ], 'rolling');
  }

  /**
   * Clean up after each test.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(
      [
        'civicrm_relationship',
        'civicrm_uf_match',
        'civicrm_address',
      ], TRUE
    );
    CRM_Utils_Time::resetTime();
    $this->revertTemplateToReservedTemplate('membership_offline_receipt');
    parent::tearDown();
  }

  /**
   * The generated contribution source keeps the logged-in user's name as entered.
   */
  public function testSubmitSourceWithSpecialCharactersInUserName(): void {
    $loggedInUserID = $this->createLoggedInUser();
    Contact::update(FALSE)
      ->addWhere('id', '=', $loggedInUserID)
      ->setValues(['first_name' => 'Jürgen', 'last_name' => "O'Brien & Söhne <b>X</b>", 'prefix_id' => NULL, 'suffix_id' => NULL])
      ->execute();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['total_amount' => 50]),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $contribution = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual'])
      ->addWhere('is_test', '=', TRUE)
      ->addSelect('source')
      ->execute()->single();
    $this->assertSame("AnnualFixed Membership: Offline membership renewal (by Jürgen O'Brien & Söhne <b>X</b>)", $contribution['source']);
  }

  /**
   * Test the submit function of the membership form.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmit(): void {
    $loggedInUserID = $this->createLoggedInUser();
    $loggedInUserDisplayName = Contact::get()->addWhere('id', '=', $loggedInUserID)->addSelect('display_name')->execute()->first()['display_name'];
    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['total_amount' => 50]),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->callAPISuccessGetCount('ContributionRecur', ['contact_id' => $this->ids['Contact']['individual']], 0);
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'is_test' => TRUE,
    ]);
    $expectedContributionSource = 'AnnualFixed Membership: Offline membership renewal (by ' . $loggedInUserDisplayName . ')';
    $this->assertEquals($expectedContributionSource, $contribution['contribution_source']);

    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
    $this->_checkFinancialRecords([
      'id' => $contribution['id'],
      'total_amount' => 50,
      'financial_account_id' => $this->getFinancialAccountID('Member Dues'),
      'payment_instrument_id' => $this->callAPISuccessGetValue('PaymentProcessor', [
        'id' => $this->ids['PaymentProcessor']['dummy'],
        'return' => 'payment_instrument_id',
      ]),
    ], 'online');
    $this->assertEquals([
      [
        'text' => 'AnnualFixed membership for Mr. Anthony Anderson II has been renewed.',
        'title' => 'Complete',
        'type' => 'success',
        'options' => NULL,
      ],
    ], CRM_Core_Session::singleton()->getStatus());
  }

  /**
   * Test submitting with tax enabled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitWithTax(): void {
    $this->enableTaxAndInvoicing();
    $this->addTaxAccountToFinancialType($this->financialTypeID);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['total_amount' => '50.00']),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $this->ids['Contact']['individual'], 'is_test' => TRUE, 'return' => ['total_amount', 'tax_amount']]);
    $this->assertSame('50.00', $contribution['total_amount']);
    $this->assertSame('4.55', $contribution['tax_amount']);
  }

  /**
   * Test submitting with tax enabled but a rate of zero.
   *
   * https://lab.civicrm.org/dev/core/-/issues/2024
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testSubmitWithTaxOfZero(): void {
    $this->enableTaxAndInvoicing();
    $this->addTaxAccountToFinancialType($this->financialTypeID, ['tax_rate' => 0]);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['total_amount' => '50.00']),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $this->ids['Contact']['individual'], 'is_test' => TRUE, 'return' => ['total_amount', 'tax_amount']]);
    $this->assertSame('50.00', $contribution['total_amount']);
    $this->assertSame('0.00', $contribution['tax_amount']);
    $lines = LineItem::get()->addWhere('contribution_id', '=', $contribution['id'])->execute();
    $this->assertCount(1, $lines);
  }

  /**
   * Test the submit function of the membership form.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitChangeType(): void {
    $this->createLoggedInUser();
    $membershipBefore = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $newMembershipTypeID = $this->createTestEntity('MembershipType', [
      'name' => 'Monthly',
      'member_of_contact_id' => $this->ids['Contact']['organization'],
      'financial_type_id' => $this->financialTypeID,
      'duration_unit' => 'month',
      'duration_interval' => 2,
      'period_type' => 'rolling',
    ], 'monthly')['id'];

    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['membership_type_id' => [$this->ids['Contact']['organization'], $newMembershipTypeID]]),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => ['IN' => [$this->ids['MembershipType']['annual_fixed'], $newMembershipTypeID]]]);
    $this->assertEquals($newMembershipTypeID, $membership['membership_type_id']);
    // The date (31 Dec this year) should be progressed by 2 months to 28 Dec next year.
    $this->assertEquals(CRM_Utils_Time::date('Y', strtotime($membershipBefore['end_date'])) + 1 . '-02-28', $membership['end_date']);
  }

  /**
   * Test the submit function of the membership form.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitRecur(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->callAPISuccess('MembershipType', 'create', [
      'id' => $this->ids['MembershipType']['annual_fixed'],
      'duration_unit' => 'month',
      'duration_interval' => 1,
      'auto_renew' => 1,
    ]);
    $this->createLoggedInUser();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'price_set_id' => 0,
      'join_date' => CRM_Utils_Time::date('m/d/Y'),
      'start_date' => '',
      'end_date' => '',
      'campaign_id' => '',
      // This format reflects the 23 being the organisation & the 25 being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'auto_renew' => '1',
      'is_recur' => 1,
      'num_terms' => '1',
      'source' => '',
      'total_amount' => '77.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'credit_card_number' => '4111111111111111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => '9',
        'Y' => (int) CRM_Utils_Time::date('Y') + 1,
      ],
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'Test',
      'billing_last_name' => 'Last',
      "billing_street_address-$billingLocationTypeID" => '10 Test St',
      "billing_city-$billingLocationTypeID" => 'Test',
      "billing_state_province_id-$billingLocationTypeID" => '1003',
      "billing_postal_code-$billingLocationTypeID" => '90210',
      "billing_country_id-$billingLocationTypeID" => '1228',
      'send_receipt' => 1,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['contact_id' => $this->ids['Contact']['individual']]);
    $this->assertSame('1', $contributionRecur['is_email_receipt']);
    $this->assertEquals(date('Y-m-d'), date('Y-m-d', strtotime($contributionRecur['modified_date'])));
    $this->assertNotEmpty($contributionRecur['invoice_id']);
    $this->assertEquals(CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id',
      'Pending'), $contributionRecur['contribution_status_id']);
    $this->assertEquals($this->callAPISuccessGetValue('PaymentProcessor', [
      'id' => $this->ids['PaymentProcessor']['dummy'],
      'return' => 'payment_instrument_id',
    ]), $contributionRecur['payment_instrument_id']);

    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contact_id' => $this->ids['Contact']['individual'],
      'is_test' => TRUE,
    ]);

    $this->assertEquals($this->callAPISuccessGetValue('PaymentProcessor', [
      'id' => $this->ids['PaymentProcessor']['dummy'],
      'return' => 'payment_instrument_id',
    ]), $contribution['payment_instrument_id']);
    $this->assertEquals($contributionRecur['id'], $contribution['contribution_recur_id']);

    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);

    $this->callAPISuccessGetSingle('address', [
      'contact_id' => $this->ids['Contact']['individual'],
      'street_address' => '10 Test St',
      'postal_code' => '90210',
    ]);
    $this->assertMailSentContainingString('Thank you text');
  }

  /**
   * Test the submit function of the membership form.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitRecurCompleteInstant(): void {
    /** @var \CRM_Core_Payment_Dummy $processor */
    $processor = Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['dummy']);
    $processor->setDoDirectPaymentResult([
      'payment_status_id' => 1,
      'trxn_id' => 'kettles boil water',
      'fee_amount' => .29,
    ]);

    $this->callAPISuccess('MembershipType', 'create', [
      'id' => $this->ids['MembershipType']['annual_fixed'],
      'duration_unit' => 'month',
      'duration_interval' => 1,
      'auto_renew' => 1,
      'minimum_fee' => 10,
    ]);
    $this->createLoggedInUser();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal',
      array_merge($this->getBaseSubmitParams(), ['is_recur' => 1, 'auto_renew' => '1']),
      ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'test'])
      ->processForm();

    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->assertSame('2020-04-13', $membership['join_date']);
    $this->assertEquals(CRM_Utils_Time::date('Y-01-01'), $membership['start_date']);
    $nextYear = (int) CRM_Utils_Time::date('Y') + 1;
    $this->assertEquals(CRM_Utils_Time::date($nextYear . '-01-31'), $membership['end_date']);
    $expectedStatus = (strtotime(CRM_Utils_Time::date('Y-07-14')) > CRM_Utils_Time::time()) ? 'New' : 'Current';
    $this->assertEquals($this->getMembershipStatusID($expectedStatus), $membership['status_id']);
    $this->assertNotEmpty($membership['contribution_recur_id']);
    $this->assertNotEmpty('original_source', $membership['source']);

    $log = $this->callAPISuccessGetSingle('MembershipLog', ['membership_id' => $membership['id'], 'options' => ['limit' => 1, 'sort' => 'id DESC']]);
    $this->assertEquals(CRM_Utils_Time::date('Y-01-01'), $log['start_date']);
    $this->assertEquals(CRM_Utils_Time::date($nextYear . '-01-31'), $log['end_date']);
    $this->assertEqualsWithDelta(CRM_Utils_Time::time(), strtotime($log['modified_date']), 20);

    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['contact_id' => $this->ids['Contact']['individual']]);
    $this->assertEquals($contributionRecur['id'], $membership['contribution_recur_id']);
    $this->assertSame('0', $contributionRecur['is_email_receipt']);
    $this->assertEquals(date('Y-m-d'), CRM_Utils_Time::date('Y-m-d', strtotime($contributionRecur['modified_date'])));
    $this->assertNotEmpty($contributionRecur['invoice_id']);
    // @todo fix this part!
    /*
    $this->assertEquals(CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id',
    'In Progress'), $contributionRecur['contribution_status_id']);
    $this->assertNotEmpty($contributionRecur['next_sched_contribution_date']);
     */
    $paymentInstrumentID = $this->callAPISuccessGetValue('PaymentProcessor', [
      'id' => $this->ids['PaymentProcessor']['dummy'],
      'return' => 'payment_instrument_id',
    ]);
    $this->assertEquals($paymentInstrumentID, $contributionRecur['payment_instrument_id']);

    $contribution = $this->callAPISuccess('Contribution', 'getsingle', [
      'contact_id' => $this->ids['Contact']['individual'],
      'is_test' => TRUE,
    ]);
    $this->assertEquals($paymentInstrumentID, $contribution['payment_instrument_id']);

    $this->assertSame('kettles boil water', $contribution['trxn_id']);
    $this->assertSame('0.29', $contribution['fee_amount']);
    $this->assertSame('7800.90', $contribution['total_amount']);
    $this->assertSame('7800.61', $contribution['net_amount']);

    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
  }

  /**
   * Test the submit function of the membership form.
   *
   * @param string $thousandSeparator
   *
   * @dataProvider getThousandSeparators
   */
  public function testSubmitRecurCompleteInstantWithMail(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $this->submitInstantCardRenewal();
    $contributionRecur = $this->callAPISuccessGetSingle('ContributionRecur', ['contact_id' => $this->ids['Contact']['individual']]);
    $this->assertSame('1', $contributionRecur['is_email_receipt']);
    $this->assertMailSentContainingStrings([
      '$' . $this->formatMoneyInput(7800.90),
      'Country-multi',
      'Angola, Anguilla',
    ]);
    $this->setCurrencySeparators(',');
  }

  /**
   * Test message template output.
   */
  public function testMailOutput(): void {
    $this->swapMessageTemplateForTestTemplate('membership_offline_receipt');
    $this->swapMessageTemplateForTestTemplate('membership_offline_receipt', 'text');
    $this->submitInstantCardRenewal();
    $this->assertMailSentContainingStrings([
      'thanks heaps',
      'smarty:contributionID|' . $this->ids['Contribution']['live'],
      'smarty:membershipID|' . $this->ids['Membership']['live'],
      'smarty:contactID|' . $this->ids['Contact']['individual'],
      'token:contact_id|' . $this->ids['Contact']['individual'],
      'token:contribution_id|' . $this->ids['Contribution']['live'],
      'token:membership_id|' . $this->ids['Membership']['live'],
    ]);
  }

  /**
   * Test the submit function of the membership form.
   * Expected behaviour: Membership dates do not change because Contribution is "Pending"
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitPayLater(): void {
    $this->createLoggedInUser();
    $originalMembership = $this->callAPISuccessGetSingle('membership', ['membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'join_date' => CRM_Utils_Time::date('m/d/Y'),
      'start_date' => '',
      'end_date' => '',
      // This format reflects the 23 being the organisation & the 25 being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'auto_renew' => '0',
      'num_terms' => '2',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text_signup' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'record_contribution' => TRUE,
      'trxn_id' => '777',
      'contribution_status_id' => 2,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->assertEquals(strtotime($originalMembership['end_date']), strtotime($membership['end_date']));
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'contribution_status_id' => 2,
      'return' => ['tax_amount', 'trxn_id'],
    ]);
    $this->assertSame('777', $contribution['trxn_id']);
    $this->assertSame('0.00', $contribution['tax_amount']);

    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
  }

  /**
   * Test the submit function of the membership form.
   * Expected behaviour: Membership dates do not change because Contribution is "Pending"
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitPayLaterWithBilling(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->createLoggedInUser();
    $originalMembership = $this->callAPISuccessGetSingle('membership', ['membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'start_date' => '',
      'end_date' => '',
      // This format reflects the first value being the organisation & the second being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'auto_renew' => '0',
      'num_terms' => '2',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text_signup' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'record_contribution' => TRUE,
      'trxn_id' => '777',
      'contribution_status_id' => 2,
      'billing_first_name' => 'Test',
      'billing_middle_name' => 'Last',
      "billing_street_address-$billingLocationTypeID" => '10 Test St',
      "billing_city-$billingLocationTypeID" => 'Test',
      "billing_state_province_id-$billingLocationTypeID" => '1003',
      "billing_postal_code-$billingLocationTypeID" => '90210',
      "billing_country_id-$billingLocationTypeID" => '1228',
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->assertEquals(strtotime($originalMembership['end_date']), strtotime($membership['end_date']));
    $this->assertSame('10', $membership['max_related']);

    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'contribution_status_id' => 2,
    ]);
    $this->assertSame('777', $contribution['trxn_id']);

    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
    $this->callAPISuccessGetSingle('address', [
      'contact_id' => $this->ids['Contact']['individual'],
      'street_address' => '10 Test St',
      'postal_code' => '90210',
    ]);
  }

  /**
   * Test the submit function of the membership form.
   * Expected behaviour: Membership is renewed by 2 terms.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitComplete(): void {
    $this->createLoggedInUser();
    $originalMembership = $this->callAPISuccessGetSingle('membership', ['membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'join_date' => CRM_Utils_Time::date('m/d/Y', strtotime('-4 years')),
      'start_date' => '',
      'end_date' => '',
      // This format reflects the 23 being the organisation & the 25 being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'auto_renew' => '0',
      'num_terms' => '2',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text_signup' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'record_contribution' => TRUE,
      'trxn_id' => '777',
      'contribution_status_id' => 1,
      'fee_amount' => .5,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['contact_id' => $this->ids['Contact']['individual'], 'membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->assertEquals(strtotime($membership['end_date']), strtotime('+ 2 years',
      strtotime($originalMembership['end_date'])));
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'contribution_status_id' => 1,
    ]);

    $this->assertSame('777', $contribution['trxn_id']);
    $this->assertSame('0.50', $contribution['fee_amount']);
    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
  }

  /**
   * Test renewing a membership that has no line item recorded against a contribution.
   *
   * Only the renewal contribution's line item should be created.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCompleteNoExistingLineItem(): void {
    $this->createLoggedInUser();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'num_terms' => '1',
      'total_amount' => '50.00',
      'financial_type_id' => $this->financialTypeID,
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'record_contribution' => TRUE,
      'contribution_status_id' => 1,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $contribution = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual'])
      ->execute()->single();
    $lineItems = LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->addWhere('entity_id', '=', $this->ids['Membership']['default'])
      ->execute();
    $this->assertCount(1, $lineItems);
    $this->assertEquals($contribution['id'], $lineItems->first()['contribution_id']);
  }

  /**
   * Test renewing without recording a payment does not create a line item.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitNoContribution(): void {
    $this->createLoggedInUser();
    $originalMembership = Membership::get(FALSE)
      ->addWhere('id', '=', $this->ids['Membership']['default'])
      ->execute()->single();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'num_terms' => '1',
      'total_amount' => '50.00',
      'contribution_status_id' => 1,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = Membership::get(FALSE)
      ->addWhere('id', '=', $this->ids['Membership']['default'])
      ->execute()->single();
    $this->assertEquals(strtotime('+1 year', strtotime($originalMembership['end_date'])), strtotime($membership['end_date']));
    $this->assertCount(0, LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->addWhere('entity_id', '=', $this->ids['Membership']['default'])
      ->execute());
  }

  /**
   * Test renewing for more than one term with payment from a different contact.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCompleteDifferentContributor(): void {
    $this->createLoggedInUser();
    $payerID = $this->individualCreate([], 'payer');
    $originalMembership = Membership::get(FALSE)
      ->addWhere('id', '=', $this->ids['Membership']['default'])
      ->execute()->single();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'num_terms' => '2',
      'total_amount' => '50.00',
      'financial_type_id' => $this->financialTypeID,
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'record_contribution' => TRUE,
      'contribution_status_id' => 1,
      'is_different_contribution_contact' => 1,
      'soft_credit_contact_id' => $payerID,
      'soft_credit_type_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_ContributionSoft', 'soft_credit_type_id', 'gift'),
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = Membership::get(FALSE)
      ->addWhere('id', '=', $this->ids['Membership']['default'])
      ->execute()->single();
    $this->assertEquals(strtotime('+2 years', strtotime($originalMembership['end_date'])), strtotime($membership['end_date']));
    $contribution = Contribution::get(FALSE)
      ->addSelect('contact_id', 'contribution_status_id:name')
      ->addWhere('contact_id', '=', $payerID)
      ->execute()->single();
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertEquals($this->ids['Contact']['individual'], ContributionSoft::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single()['contact_id']);
  }

  /**
   * Test that the renewal contribution gets the membership start date as its revenue recognition date.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitWithDeferredRecognition(): void {
    Civi::settings()->set('deferred_revenue_enabled', TRUE);
    $this->createLoggedInUser();
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'num_terms' => '1',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'record_contribution' => TRUE,
      'contribution_status_id' => 1,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default']])
      ->processForm();
    $membership = Membership::get(FALSE)
      ->addSelect('start_date')
      ->addWhere('id', '=', $this->ids['Membership']['default'])
      ->execute()->single();
    $contribution = Contribution::get(FALSE)
      ->addSelect('revenue_recognition_date')
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual'])
      ->execute()->single();
    $this->assertEquals($membership['start_date'], substr($contribution['revenue_recognition_date'], 0, 10));
  }

  /**
   * Test the submit function of the membership form.
   * Expected behaviour: Membership is renewed with 2 terms, ignoring renewal_date
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCompleteWithRenewalDate(): void {
    $this->createLoggedInUser();
    $originalMembership = $this->callAPISuccessGetSingle('membership', ['membership_type_id' => $this->ids['MembershipType']['rolling']]);
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      //'join_date' => CRM_Utils_Time::date('m/d/Y', strtotime('-4 years')),
      //'start_date' => '',
      //'end_date' => '',
      'renewal_date' => CRM_Utils_Time::date('Y-m-d', strtotime('today')),
      // This format reflects the 23 being the organisation & the 25 being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['rolling']],
      'auto_renew' => '0',
      'num_terms' => '2',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text_signup' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'record_contribution' => TRUE,
      'trxn_id' => '777',
      'contribution_status_id' => 1,
      'fee_amount' => .5,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $originalMembership['id']])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['id' => $originalMembership['id']]);
    $actualDate = strtotime($membership['end_date']);
    $expectedDate = strtotime('+ 2 years', strtotime($originalMembership['end_date']));
    $this->assertEquals($expectedDate, $actualDate);
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'contribution_status_id' => 1,
    ]);

    $this->assertSame('777', $contribution['trxn_id']);
    $this->assertSame('0.50', $contribution['fee_amount']);
    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
  }

  /**
   * Test the submit function of the membership form if the Membership is Expired
   *   and renewal date is specified.
   * In this case the expected behaviour is that the membership is renewed for X periods from the "renewal_date".
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCompleteWithRenewalDateMembershipExpired(): void {
    $this->createLoggedInUser();
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => $this->ids['MembershipType']['rolling'],
      'join_date' => CRM_Utils_Time::date('Y-m-d', CRM_Utils_Time::strtotime('-4 years')),
      'start_date' => CRM_Utils_Time::date('Y-m-d', CRM_Utils_Time::strtotime('-4 years')),
      'end_date' => CRM_Utils_Time::date('Y-m-d', CRM_Utils_Time::strtotime('-3 years -1 day')),
      'source' => 'original_source',
      'is_override' => TRUE,
      'status_id:name' => 'Expired',
    ], 'expired');

    $renewalTimestamp = CRM_Utils_Time::strtotime('now');
    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      //'join_date' => CRM_Utils_Time::date('m/d/Y', strtotime('-4 years')),
      //'start_date' => '',
      //'end_date' => '',
      'renewal_date' => CRM_Utils_Time::date('Y-m-d', $renewalTimestamp),
      // This format reflects the 23 being the organisation & the 25 being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['rolling']],
      'auto_renew' => '0',
      'num_terms' => '1',
      'total_amount' => '50.00',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'payment_instrument_id' => 4,
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text_signup' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'record_contribution' => TRUE,
      'trxn_id' => '777',
      'contribution_status_id' => 1,
      'fee_amount' => .5,
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['expired']])
      ->processForm();
    $membership = $this->callAPISuccessGetSingle('Membership', ['id' => $this->ids['Membership']['expired']]);
    $actualDate = CRM_Utils_Time::date('Y-m-d', strtotime($membership['end_date']));
    $expectedDate = CRM_Utils_Time::date('Y-m-d', strtotime('+ 1 years - 1 day', $renewalTimestamp));
    $this->assertEquals($expectedDate, $actualDate);
    $contribution = $this->callAPISuccessGetSingle('Contribution', [
      'contact_id' => $this->ids['Contact']['individual'],
      'contribution_status_id' => 1,
    ]);

    $this->assertSame('777', $contribution['trxn_id']);
    $this->assertSame('0.50', $contribution['fee_amount']);
    $this->callAPISuccessGetCount('LineItem', [
      'entity_id' => $membership['id'],
      'entity_table' => 'civicrm_membership',
      'contribution_id' => $contribution['id'],
    ], 1);
  }

  /**
   * Get some re-usable parameters for the submit function.
   *
   * @return array
   */
  protected function getBaseSubmitParams(): array {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    return [
      'cid' => $this->ids['Contact']['individual'],
      'contact_id' => $this->ids['Contact']['individual'],
      // This format reflects the key being the organisation & the value being the type.
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'num_terms' => '1',
      'total_amount' => $this->formatMoneyInput('7800.90'),
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'receipt_text' => 'Thank you text',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'credit_card_number' => '4111111111111111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => '9',
        'Y' => (int) CRM_Utils_Time::date('Y') + 1,
      ],
      'credit_card_type' => 'Visa',
      'billing_first_name' => 'Test',
      'billing_last_name' => 'Last',
      "billing_street_address-$billingLocationTypeID" => '10 Test St',
      "billing_city-$billingLocationTypeID" => 'Test',
      "billing_state_province_id-$billingLocationTypeID" => '1003',
      "billing_postal_code-$billingLocationTypeID" => '90210',
      "billing_country_id-$billingLocationTypeID" => '1228',
    ];
  }

  /**
   * Test renewing an expired membership.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitRenewExpired(): void {
    $this->createLoggedInUser();
    $originalMembership = $this->callAPISuccessGetSingle('membership', ['membership_type_id' => $this->ids['MembershipType']['annual_fixed']]);
    $this->callAPISuccess('Membership', 'create', [
      'status_id' => 'Expired',
      'id' => $originalMembership['id'],
      'start_date' => '2019-03-01',
      'join_date' => '2019-03-01',
      'end_date' => '2020-03-24',
      'source' => 'sauce',
    ]);

    $this->getTestForm('CRM_Member_Form_MembershipRenewal', [
      'contact_id' => $this->ids['Contact']['individual'],
      'membership_type_id' => [$this->ids['Contact']['organization'], $this->ids['MembershipType']['annual_fixed']],
      'renewal_date' => '2020-06-10',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'num_terms' => '1',
      'from_email_address' => '"Demonstrators Anonymous" <info@example.org>',
      'record_contribution' => '1',
      'total_amount' => '100.00',
      'receive_date' => '2020-06-05 06:05:00',
      'payment_instrument_id' => '4',
      'contribution_status_id' => '1',
      'send_receipt' => '1',
    ], ['cid' => $this->ids['Contact']['individual'], 'id' => $originalMembership['id']])
      ->processForm();
    $renewedMembership = $this->callAPISuccessGetSingle('Membership', ['id' => $originalMembership['id']]);
    $this->assertSame('sauce', $renewedMembership['source']);
    $this->assertEquals(CRM_Utils_Time::date('Y-01-01'), $renewedMembership['start_date']);
    $this->assertEquals(CRM_Utils_Time::date('2019-03-01'), $renewedMembership['join_date']);
    $this->assertEquals(CRM_Utils_Time::date('Y-12-31'), $renewedMembership['end_date']);
    $log = $this->callAPISuccessGetSingle('MembershipLog', ['membership_id' => $renewedMembership['id'], 'options' => ['limit' => 1, 'sort' => 'id DESC']]);
    $this->assertEquals(CRM_Utils_Time::date('Y-01-01'), $log['start_date']);
    $this->assertEquals(CRM_Utils_Time::date('Y-12-31'), $log['end_date']);
    $this->assertEqualsWithDelta(CRM_Utils_Time::time(), strtotime($log['modified_date']), 20);
    $this->assertEquals($this->getMembershipStatusID('Current'), $log['status_id']);
  }

  /**
   * Submit instant card renewal
   */
  protected function submitInstantCardRenewal(): void {
    try {
      // Visibility is 'Public Pages and Listings' in order to try to get to a specific line
      // of code to ensure it's tested - it might not be a 'real' use case.
      $this->createCustomGroupWithFieldOfType(['extends' => 'Membership'], 'multi_country', NULL, ['visibility' => 'Public Pages and Listings']);
      $liveProcessorID = $this->processorCreate(['is_test' => FALSE]);
      /** @var \CRM_Core_Payment_Dummy $processor */
      $processor = Civi\Payment\System::singleton()
        ->getById($liveProcessorID);
      $processor->setDoDirectPaymentResult([
        'payment_status_id' => 1,
        'trxn_id' => 'kettles boil water',
        'fee_amount' => .29,
      ]);

      $this->callAPISuccess('MembershipType', 'create', [
        'id' => $this->ids['MembershipType']['annual_fixed'],
        'duration_unit' => 'month',
        'duration_interval' => 1,
        'auto_renew' => 1,
      ]);
      $this->createLoggedInUser();
      $this->getTestForm('CRM_Member_Form_MembershipRenewal',
        array_merge($this->getBaseSubmitParams(), [
          'is_recur' => 1,
          'send_receipt' => 1,
          'auto_renew' => 1,
          'receipt_text' => 'thanks heaps',
          'payment_processor_id' => $liveProcessorID,
          $this->getCustomFieldName('multi_country') => [1006, 1007],
        ]),
        ['cid' => $this->ids['Contact']['individual'], 'id' => $this->ids['Membership']['default'], 'mode' => 'live'])
        ->processForm();

      $this->ids['Contribution']['live'] = Contribution::get()
        ->addWhere('trxn_id', '=', 'kettles boil water')
        ->addSelect('id')->execute()->first()['id'];
      $this->ids['Membership']['live'] = Membership::get()
        ->addWhere('membership_type_id', '=', $this->ids['MembershipType']['annual_fixed'])
        ->addSelect('id')->execute()->first()['id'];
    }
    catch (CRM_Core_Exception | CRM_Core_Exception | CRM_Core_Exception $e) {
      $this->fail($e->getMessage() . "\n" . $e->getTraceAsString());
    }
  }

}
