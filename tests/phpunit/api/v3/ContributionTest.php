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

use Civi\Api4\Activity;
use Civi\Api4\ActivityContact;
use Civi\Api4\Campaign;
use Civi\Api4\Address;
use Civi\Api4\Contribution;
use Civi\Api4\ContributionPage;
use Civi\Api4\ContributionRecur;
use Civi\Api4\Domain;
use Civi\Api4\EntityFinancialAccount;
use Civi\Api4\EntityFinancialTrxn;
use Civi\Api4\FinancialAccount;
use Civi\Api4\FinancialItem;
use Civi\Api4\FinancialTrxn;
use Civi\Api4\LineItem;
use Civi\Api4\Membership;
use Civi\Api4\MembershipLog;
use Civi\Api4\Note;
use Civi\Api4\OptionValue;
use Civi\Api4\Order;
use Civi\Api4\Participant;
use Civi\Api4\Payment;
use Civi\Api4\PaymentProcessor;
use Civi\Api4\Pledge;
use Civi\Api4\PledgePayment;
use Civi\Api4\PriceField;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\SiteEmailAddress;
use Civi\Test\FormTrait;

/**
 *  Test APIv3 civicrm_contribute_* functions
 *
 * @package CiviCRM_APIv3
 * @subpackage API_Contribution
 * @group headless
 */
class api_v3_ContributionTest extends CiviUnitTestCase {
  protected $_apiversion = 3;

  use CRMTraits_Profile_ProfileTrait;
  use CRMTraits_Custom_CustomDataTrait;
  use CRMTraits_Financial_OrderTrait;
  use CRMTraits_Financial_TaxTrait;
  use CRMTraits_Financial_PriceSetTrait;
  use FormTrait;
  use CRM_Core_Payment_AuthorizeNetTrait;

  protected string $entity = 'Contribution';
  protected $_params;
  protected array $pageParams = [];

  /**
   * @var CiviMailUtils
   */
  protected CiviMailUtils $mut;

  /**
   * Setup function.
   */
  public function setUp(): void {
    parent::setUp();
    $this->_apiversion = 3;
    $this->individualCreate();
    $this->_params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'non_deductible_amount' => 10.00,
      'fee_amount' => 5.00,
      'net_amount' => 95.00,
      'source' => 'SSF',
      'contribution_status_id' => 'Completed',
    ];

    $this->pageParams = [
      'payment_processor' => [$this->processorCreate()],
    ];
  }

  /**
   * Clean up after each test.
   *
   * @throws \CRM_Core_Exception
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->restoreMembershipTypes();
    $this->quickCleanup(['civicrm_uf_match', 'civicrm_mailing_spool', 'civicrm_note'], TRUE);
    if (!empty($this->ids['Campaign'])) {
      Campaign::delete(FALSE)->addWhere('id', 'IN', $this->ids['Campaign'])->execute();
    }
    $financialAccountIDs = FinancialAccount::get(FALSE)
      ->addWhere('name', 'IN', ['Test Tax financial account ', 'Test taxable financial Type', 'Chargeback Account', 'Refund Account'])
      ->execute()->column('id');
    if ($financialAccountIDs) {
      EntityFinancialAccount::delete(FALSE)->addWhere('financial_account_id', 'IN', $financialAccountIDs)->execute();
      FinancialAccount::delete(FALSE)->addWhere('id', 'IN', $financialAccountIDs)->execute();
    }
    if (!empty($this->ids['OptionValue']['test_card'])) {
      EntityFinancialAccount::delete(FALSE)->addWhere('id', '=', $this->ids['EntityFinancialAccount']['test_card'])->execute();
      OptionValue::delete(FALSE)->addWhere('id', '=', $this->ids['OptionValue']['test_card'])->execute();
    }
    if (!empty($this->ids['SiteEmailAddress']['default'])) {
      SiteEmailAddress::update(FALSE)
        ->addWhere('id', '=', $this->ids['SiteEmailAddress']['default'])
        ->addValue('is_default', TRUE)
        ->execute();
    }
    $this->revertTemplateToReservedTemplate();
    parent::tearDown();
  }

  /**
   * Test Get.
   */
  public function testGetContribution(): void {
    $this->enableTaxAndInvoicing();
    $p = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2010-01-20',
      'total_amount' => 100.00,
      'financial_type_id' => 'Donation',
      'non_deductible_amount' => 10.00,
      'fee_amount' => 5.00,
      'net_amount' => 95.00,
      'trxn_id' => '23456',
      'invoice_id' => '78910',
      'source' => 'SSF',
      'contribution_status_id' => 'Completed',
    ];
    $contributionID = $this->callApiV3Success('Contribution', 'create', $p)['id'];

    $params = [
      'contribution_id' => $contributionID,
      'return' => array_merge(['invoice_number', 'contribution_source'], array_keys($p)),
    ];

    $contributions = $this->callApiV3Success('Contribution', 'get', $params);

    $this->assertSame(1, $contributions['count']);
    $contribution = $contributions['values'][$contributions['id']];
    $this->assertEquals($this->ids['Contact']['individual_0'], $contribution['contact_id']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertSame('10.00', $contribution['non_deductible_amount']);
    $this->assertSame('5.00', $contribution['fee_amount']);
    $this->assertSame('95.00', $contribution['net_amount']);
    $this->assertSame('23456', $contribution['trxn_id']);
    $this->assertSame('78910', $contribution['invoice_id']);
    $this->assertMatchesRegularExpression('/INV_\d+/', $contribution['invoice_number']);
    $this->assertSame('SSF', $contribution['contribution_source']);
    $this->assertSame('Completed', $contribution['contribution_status']);
    // Create a second contribution - we are testing that 'id' gets the right contribution id (not the contact id).
    $p['trxn_id'] = '3847';
    $p['invoice_id'] = '3847';

    $contribution2 = $this->callApiV3Success('Contribution', 'create', $p);

    // Now we have 2 - test getcount.
    $contribution = $this->callApiV3Success('Contribution', 'getcount');
    $this->assertSame(2, $contribution);
    // Test id only format.
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'id' => $contributionID,
      'format.only_id' => 1,
    ]);
    $this->assertEquals($contributionID, $contribution, print_r($contribution, TRUE));
    // Test id only format.
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'id' => $contribution2['id'],
      'format.only_id' => 1,
    ]);
    $this->assertEquals($contribution2['id'], $contribution);
    // Test id as field.
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'id' => $contributionID,
    ]);
    $this->assertSame(1, $contribution['count']);

    // Test get by contact id works.
    $contribution = $this->callApiV3Success('Contribution', 'get', ['contact_id' => $this->ids['Contact']['individual_0']]);
    $this->assertSame(2, $contribution['count']);
  }

  /**
   * Test that test contributions can be retrieved.
   */
  public function testGetTestContribution(): void {
    $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['is_test' => 1]));
    $this->callApiV3Success('Contribution', 'getsingle', ['is_test' => 1]);
  }

  /**
   * Test Creating a check contribution with original check_number field
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateCheckContribution(): void {
    $params = $this->_params;
    $params['contribution_check_number'] = 'bouncer';
    $params['payment_instrument_id'] = 'Check';
    $params['cancel_date'] = 'yesterday';
    $params['receipt_date'] = 'yesterday';
    $params['thankyou_date'] = 'yesterday';
    $params['revenue_recognition_date'] = 'yesterday';
    $params['amount_level'] = 'Unreasonable';
    $params['cancel_reason'] = 'You lose sucker';
    $params['creditnote_id'] = 'sudo rm -rf';
    $params['address_id'] = $this->createTestEntity('Address', [
      'street_address' => 'Knockturn Alley',
      'contact_id' => $this->ids['Contact']['individual_0'],
      'location_type_id:name' => 'Home',
    ])['id'];
    $params['contribution_page_id'] = $this->contributionPageCreate()['id'];
    $params['campaign_id'] = $this->campaignCreate();
    $contributionID = $this->callApiV3Success('Contribution', 'create', $params)['id'];
    $getResult = $this->callApiV3Success('Contribution', 'get', [
      'id' => $contributionID,
      'return' => 'check_number',
    ])['values'][$contributionID];
    $this->assertSame('bouncer', $getResult['check_number']);
    $this->assertFinancialTrxnCheckNumbers($contributionID, 'bouncer');
  }

  /**
   * Assert every financial transaction for the contribution has the check number.
   *
   * @param int $contributionID
   * @param string $checkNumber
   *
   * @throws \CRM_Core_Exception
   */
  private function assertFinancialTrxnCheckNumbers(int $contributionID, string $checkNumber): void {
    $checkNumbers = EntityFinancialTrxn::get(FALSE)
      ->addWhere('entity_id', '=', $contributionID)
      ->addWhere('entity_table', '=', 'civicrm_contribution')
      ->addSelect('financial_trxn_id.check_number')
      ->execute()->column('financial_trxn_id.check_number');
    $this->assertNotEmpty($checkNumbers);
    foreach ($checkNumbers as $trxnCheckNumber) {
      $this->assertSame($checkNumber, $trxnCheckNumber);
    }
  }

  /**
   * Test the 'return' param works for all fields.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetContributionReturnFunctionality(): void {
    $params = $this->_params;
    $params['contribution_check_number'] = 'bouncer';
    $params['payment_instrument_id'] = 'Check';
    $params['cancel_date'] = 'yesterday';
    $params['receipt_date'] = 'yesterday';
    $params['thankyou_date'] = 'yesterday';
    $params['revenue_recognition_date'] = 'yesterday';
    $params['amount_level'] = 'Unreasonable';
    $params['cancel_reason'] = 'You lose sucker';
    $params['creditnote_id'] = 'sudo rm -rf';
    $params['financial_type_id'] = 'Member Dues';
    $params['address_id'] = $this->createTestEntity('Address', [
      'street_address' => 'Knockturn Alley',
      'contact_id' => $this->ids['Contact']['individual_0'],
      'location_type_id:name' => 'Home',
    ])['id'];
    $params['contribution_page_id'] = $this->contributionPageCreate()['id'];
    $params['contribution_recur_id'] = $this->createTestEntity('ContributionRecur', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'frequency_interval' => 1,
      'amount' => 5,
    ])['id'];

    $params['campaign_id'] = $this->campaignCreate();

    $contributionID = $this->callApiV3Success('Contribution', 'create', $params)['id'];

    // update contribution with invoice number
    $params = array_merge($params, [
      'id' => $contributionID,
      'invoice_number' => Civi::settings()->get('invoice_prefix') . $contributionID,
      'trxn_id' => '12345',
      'invoice_id' => '6789',
    ]);
    $this->callApiV3Success('Contribution', 'create', $params);

    $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['id' => $contributionID]);
    $this->assertSame('bouncer', $contribution['check_number']);
    $this->assertSame('bouncer', $contribution['contribution_check_number']);

    $fields = CRM_Contribute_BAO_Contribution::fields();
    // Do not check for tax_amount as this test has not enabled invoicing
    // & hence it is not reliable.
    unset($fields['tax_amount']);
    // Re-add these 2 to the fields to check. They were locked in but the metadata changed so we
    // need to specify them.
    $fields['address_id'] = $fields['contribution_address_id'];
    $fields['check_number'] = $fields['contribution_check_number'];

    $fieldsLockedIn = [
      'contribution_id', 'contribution_contact_id', 'financial_type_id', 'contribution_page_id',
      'payment_instrument_id', 'receive_date', 'non_deductible_amount', 'total_amount',
      'fee_amount', 'net_amount', 'trxn_id', 'invoice_id', 'currency', 'contribution_cancel_date', 'cancel_reason',
      'receipt_date', 'thankyou_date', 'contribution_source', 'amount_level', 'contribution_recur_id',
      'is_test', 'is_pay_later', 'contribution_status_id', 'address_id', 'check_number', 'contribution_campaign_id',
      'creditnote_id', 'revenue_recognition_date', 'decoy',
    ];
    $missingFields = array_diff($fieldsLockedIn, array_keys($fields));
    // If any of the locked in fields disappear from the $fields array we need to make sure it is still
    // covered as the test contract now guarantees them in the return array.
    $this->assertEquals([28 => 'decoy'], $missingFields, 'A field which was covered by the test contract has changed.');
    foreach ($fields as $fieldName => $fieldSpec) {
      $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['id' => $contributionID, 'return' => $fieldName]);
      $returnField = $fieldName;
      if ($returnField === 'contribution_contact_id') {
        $returnField = 'contact_id';
      }
      $this->assertTrue((!empty($contribution[$returnField]) || $contribution[$returnField] === '0'), $returnField);
    }
    $this->assertFinancialTrxnCheckNumbers($contributionID, 'bouncer');
  }

  /**
   * Test cancel reason works as a filter.
   */
  public function testFilterCancelReason(): void {
    $params = $this->_params;
    $params['cancel_date'] = 'yesterday';
    $params['cancel_reason'] = 'You lose sucker';
    $this->callApiV3Success('Contribution', 'create', $params);
    $params = $this->_params;
    $params['cancel_date'] = 'yesterday';
    $params['cancel_reason'] = 'You are a winner';
    $this->callApiV3Success('Contribution', 'create', $params);
    $this->callApiV3Success('Contribution', 'getcount', ['cancel_reason' => 'You are a winner'], 1);
  }

  /**
   * The legacy contribution_type_id alias still works for financial_type_id.
   */
  public function testGetContributionLegacyBehaviour(): void {
    $contributionID = $this->callApiV3Success('Contribution', 'create', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'total_amount' => 100.00,
      'contribution_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_status_id' => 1,
    ])['id'];

    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'contribution_id' => $contributionID,
      'return' => ['financial_type_id', 'contribution_type_id'],
    ]);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['contribution_type_id']);
  }

  /**
   * Create with contribution_id=FALSE and financial_type_id=Donation.
   */
  public function testCreateEmptyContributionIDUseDonation(): void {
    $params = [
      'contribution_id' => FALSE,
      'contact_id' => $this->ids['Contact']['individual_0'],
      'total_amount' => 1,
      'check_permissions' => FALSE,
      'financial_type_id' => 'Donation',
    ];
    $this->callApiV3Success('Contribution', 'create', $params);
  }

  /**
   * Check getfields includes contribution custom fields but not those of other entities.
   */
  public function testCreateGetFieldsWithCustom(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Contribution'], 'text', 'contribution_');
    $this->createCustomGroupWithFieldOfType(['extends' => 'Contact'], 'text', 'contact_');
    $result = $this->callApiV3Success('Contribution', 'getfields');
    $this->assertArrayHasKey('custom_' . $this->getCustomFieldID('contribution_text'), $result['values']);
    $this->assertArrayNotHasKey('custom_' . $this->getCustomFieldID('contact_text'), $result['values']);
  }

  /**
   * A new contribution must not pick up the custom value row of another
   * contribution whose ID happens to equal the contact ID.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateWithCustomFieldWhenContactIDMatchesOtherContributionID(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Contribution']);
    $customKey = $this->getCustomFieldName();
    $first = $this->callApiV3Success('Contribution', 'create', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'total_amount' => 10,
      'financial_type_id' => 'Donation',
      $customKey => 'first',
    ]);
    // Make sure a contact exists whose ID equals the first contribution's ID.
    if (!CRM_Core_DAO::singleValueQuery('SELECT id FROM civicrm_contact WHERE id = %1', [1 => [$first['id'], 'Integer']])) {
      CRM_Core_DAO::executeQuery("INSERT INTO civicrm_contact (id, contact_type, sort_name, display_name) VALUES (%1, 'Individual', 'Collision', 'Collision')", [1 => [$first['id'], 'Integer']]);
    }
    $second = $this->callApiV3Success('Contribution', 'create', [
      'contact_id' => $first['id'],
      'total_amount' => 20,
      'financial_type_id' => 'Donation',
      $customKey => 'second',
    ]);
    $this->assertSame('second', $this->callApiV3Success('Contribution', 'getsingle', ['id' => $second['id'], 'return' => $customKey])[$customKey]);
    $this->assertSame('first', $this->callApiV3Success('Contribution', 'getsingle', ['id' => $first['id'], 'return' => $customKey])[$customKey]);
  }

  /**
   * Test creating a contribution without skipLineItems.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionNoLineItems(): void {
    // Turn off this validation as this test results in invalid
    // financial entities.
    $this->isValidateFinancialsOnPostAssert = FALSE;
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'non_deductible_amount' => 10.00,
      'fee_amount' => 50.00,
      'net_amount' => 90.00,
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 1,
      'skipLineItem' => 1,
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $financialItems = FinancialItem::get(FALSE)->addSelect('transaction_date')->execute();
    foreach ($financialItems as $financialItem) {
      $this->assertEquals(date('Y-m-d H:i:s', strtotime($contribution['values'][$contribution['id']]['receive_date'])), date('Y-m-d H:i:s', strtotime($financialItem['transaction_date'])));
    }
    $this->assertCount(0, LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute());
  }

  /**
   * Test creating a completed contribution without a payment processor.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionOffline(): void {
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 1,
      'sequential' => 1,
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params)['values'][0];
    $this->assertEquals($this->ids['Contact']['individual_0'], $contribution['contact_id']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('1', $contribution['contribution_status_id']);
    $this->assertSingleContributionLineItem((int) $contribution['id']);
    $this->_checkFinancialRecords($contribution, 'offline');

    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contribution['id'],
      'return' => ['contact_id', 'receive_date', 'total_amount', 'financial_type_id', 'trxn_id', 'invoice_id', 'contribution_source', 'contribution_status_id'],
    ]);
    $this->assertSame((string) $this->ids['Contact']['individual_0'], $contribution['contact_id']);
    $this->assertSame('2012-05-11 00:00:00', $contribution['receive_date']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertSame((string) $this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['contribution_source']);
    $this->assertSame('1', $contribution['contribution_status_id']);
  }

  /**
   * Test create, update and filtering by payment instrument.
   */
  public function testGetContributionByPaymentInstrument(): void {
    $params = $this->_params + ['payment_instrument' => 'EFT'];
    $params2 = $this->_params + ['payment_instrument' => 'Cash'];
    $this->callApiV3Success('Contribution', 'create', $params);
    $this->callApiV3Success('Contribution', 'create', $params2);
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'sequential' => 1,
      'contribution_payment_instrument' => 'Cash',
      'return' => 'payment_instrument',
    ]);
    $this->assertArrayHasKey('payment_instrument', $contribution['values'][0]);
    $this->assertSame('Cash', $contribution['values'][0]['payment_instrument']);
    $this->assertSame(1, $contribution['count']);
    $contribution = $this->callApiV3Success('Contribution', 'get', ['sequential' => 1, 'payment_instrument' => 'Cash', 'return' => 'payment_instrument']);
    $this->assertArrayHasKey('payment_instrument', $contribution['values'][0]);
    $this->assertSame('Cash', $contribution['values'][0]['payment_instrument']);
    $this->assertSame(1, $contribution['count']);
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'sequential' => 1,
      'payment_instrument_id' => 5,
      'return' => 'payment_instrument',
    ]);
    $this->assertArrayHasKey('payment_instrument', $contribution['values'][0]);
    $this->assertSame('EFT', $contribution['values'][0]['payment_instrument']);
    $this->assertSame(1, $contribution['count']);
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'sequential' => 1,
      'payment_instrument' => 'EFT',
      'return' => 'payment_instrument',
    ]);
    $this->assertArrayHasKey('payment_instrument', $contribution['values'][0]);
    $this->assertSame('EFT', $contribution['values'][0]['payment_instrument']);
    $this->assertSame(1, $contribution['count']);
    $contribution = $this->callApiV3Success('Contribution', 'create', [
      'id' => $contribution['id'],
      'payment_instrument' => 'Credit Card',
      'return' => 'payment_instrument',
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'get', [
      'sequential' => 1,
      'id' => $contribution['id'],
      'return' => 'payment_instrument',
    ]);
    $this->assertArrayHasKey('payment_instrument', $contribution['values'][0]);
    $this->assertSame('Credit Card', $contribution['values'][0]['payment_instrument']);
    $this->assertSame(1, $contribution['count']);
  }

  /**
   * CRM-16227 introduces invoice_id as a parameter.
   */
  public function testGetContributionByInvoice(): void {
    $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['invoice_id' => 'curly']));
    $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['invoice_id' => 'churlish']));
    $this->callApiV3Success('Contribution', 'getcount', [], 2);
    $this->callApiV3Success('Contribution', 'getcount', ['invoice_id' => 'curly'], 1);
  }

  /**
   * Check the credit note retrieval is case-insensitive.
   */
  public function testGetCreditNoteCaseInsensitive(): void {
    $this->createTestEntity('Contribution', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'financial_type_id:name' => 'Donation',
      'total_amount' => 100,
    ], 'no_credit_note');
    $this->createTestEntity('Contribution', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'financial_type_id:name' => 'Donation',
      'total_amount' => 100,
      'creditnote_id' => 'cN1234',
    ], 'credit_note');
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['creditnote_id' => 'CN1234', 'return' => 'creditnote_id']);
    $this->assertSame('cN1234', $contribution['creditnote_id']);
  }

  /**
   * Test retrieval by total_amount works.
   */
  public function testGetContributionByTotalAmount(): void {
    $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['total_amount' => '5']));
    $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['total_amount' => '10']));
    $this->callApiV3Success('Contribution', 'getcount', ['total_amount' => 10], 1);
    $this->callApiV3Success('Contribution', 'getcount', ['total_amount' => ['>' => 6]], 1);
    $this->callApiV3Success('Contribution', 'getcount', ['total_amount' => ['>' => 0]], 2);
    $this->callApiV3Success('Contribution', 'getcount', ['total_amount' => ['>' => -5]], 2);
    $this->callApiV3Success('Contribution', 'getcount', ['total_amount' => ['<' => 0]], 0);
    $this->callApiV3Success('Contribution', 'getcount', [], 2);
  }

  /**
   * @dataProvider createLocalizedContributionDataProvider
   * @group locale
   *
   * @param float|int|string $totalAmount
   * @param string $decimalPoint
   * @param string $thousandSeparator
   * @param string $currency
   * @param bool $expectedResult
   */
  public function testCreateLocalizedContribution(float|int|string $totalAmount, string $decimalPoint, string $thousandSeparator, string $currency, bool $expectedResult): void {
    $this->setDefaultCurrency($currency);
    $this->setMonetaryDecimalPoint($decimalPoint);
    $this->setMonetaryThousandSeparator($thousandSeparator);

    $_params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => $totalAmount,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_status_id' => 1,
    ];

    if ($expectedResult) {
      $this->callApiV3Success('Contribution', 'create', $_params);
    }
    else {
      $this->callAPIFailure('Contribution', 'create', $_params);
    }
  }

  /**
   * @return array
   */
  public static function createLocalizedContributionDataProvider(): array {
    return [
      [10, '.', ',', 'USD', TRUE],
      ['145.0E+3', '.', ',', 'USD', FALSE],
      ['10', '.', ',', 'USD', TRUE],
      [-10, '.', ',', 'USD', TRUE],
      ['-10', '.', ',', 'USD', TRUE],
      ['-10foo', '.', ',', 'USD', FALSE],
      ['-10.0345619', '.', ',', 'USD', TRUE],
      ['-10.010,4345619', '.', ',', 'USD', TRUE],
      ['10.0104345619', '.', ',', 'USD', TRUE],
      ['-0', '.', ',', 'USD', TRUE],
      ['-.1', '.', ',', 'USD', TRUE],
      ['.1', '.', ',', 'USD', TRUE],
      // Test currency symbols too, default locale uses $, so if we wanted to test others we'd need to reconfigure locale
      ['$1,234,567.89', '.', ',', 'USD', TRUE],
      ['-$1,234,567.89', '.', ',', 'USD', TRUE],
      ['$-1,234,567.89', '.', ',', 'USD', TRUE],
      // This is the float format. Encapsulated in strings
      ['1234567.89', '.', ',', 'USD', TRUE],
      // This is the float format.
      [1234567.89, '.', ',', 'USD', TRUE],
      // Test EURO currency
      ['€1,234,567.89', '.', ',', 'EUR', TRUE],
      ['-€1,234,567.89', '.', ',', 'EUR', TRUE],
      ['€-1,234,567.89', '.', ',', 'EUR', TRUE],
      // This is the float format. Encapsulated in strings
      ['1234567.89', '.', ',', 'EUR', TRUE],
      // This is the float format.
      [1234567.89, '.', ',', 'EUR', TRUE],
      // Test Norwegian KR currency
      ['kr1,234,567.89', '.', ',', 'NOK', TRUE],
      ['kr 1,234,567.89', '.', ',', 'NOK', TRUE],
      ['-kr1,234,567.89', '.', ',', 'NOK', TRUE],
      ['-kr 1,234,567.89', '.', ',', 'NOK', TRUE],
      ['kr-1,234,567.89', '.', ',', 'NOK', TRUE],
      ['kr -1,234,567.89', '.', ',', 'NOK', TRUE],
      // This is the float format. Encapsulated in strings
      ['1234567.89', '.', ',', 'NOK', TRUE],
      // This is the float format.
      [1234567.89, '.', ',', 'NOK', TRUE],
      // Test different localization options: , as decimal separator and dot as thousand separator
      ['$1.234.567,89', ',', '.', 'USD', TRUE],
      ['-$1.234.567,89', ',', '.', 'USD', TRUE],
      ['$-1.234.567,89', ',', '.', 'USD', TRUE],
      ['1.234.567,89', ',', '.', 'USD', TRUE],
      // This is the float format. Encapsulated in strings
      ['1234567.89', ',', '.', 'USD', TRUE],
      // This is the float format.
      [1234567.89, ',', '.', 'USD', TRUE],
      ['$1,234,567.89', ',', '.', 'USD', FALSE],
      ['-$1,234,567.89', ',', '.', 'USD', FALSE],
      ['$-1,234,567.89', ',', '.', 'USD', FALSE],
      // Now with a space as thousand separator
      ['$1 234 567,89', ',', ' ', 'USD', TRUE],
      ['-$1 234 567,89', ',', ' ', 'USD', TRUE],
      ['$-1 234 567,89', ',', ' ', 'USD', TRUE],
      ['1 234 567,89', ',', ' ', 'USD', TRUE],
      // This is the float format. Encapsulated in strings
      ['1234567.89', ',', ' ', 'USD', TRUE],
      // This is the float format.
      [1234567.89, ',', ' ', 'USD', TRUE],
    ];
  }

  /**
   * Create test with unique field name on source.
   */
  public function testCreateContributionSource(): void {

    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => date('Ymd'),
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'non_deductible_amount' => 10.00,
      'fee_amount' => 50.00,
      'net_amount' => 90.00,
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'contribution_source' => 'SSF',
      'contribution_status_id' => 1,
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $this->assertSame('100.00', $contribution['values'][$contribution['id']]['total_amount']);
    $this->assertSame('SSF', $contribution['values'][$contribution['id']]['source']);
  }

  /**
   * Create test with unique field name on source.
   *
   * @param string $thousandSeparator
   *   punctuation used to refer to thousands.
   *
   * @dataProvider getThousandSeparators
   */
  public function testCreateDefaultNow(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $params = $this->_params;
    unset($params['receive_date'], $params['net_amount']);

    $params['total_amount'] = $this->formatMoneyInput(5000.77);
    $params['fee_amount'] = $this->formatMoneyInput(.77);
    $params['skipCleanMoney'] = FALSE;

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['id' => $contribution['id']]);
    $this->assertEquals(date('Y-m-d'), date('Y-m-d', strtotime($contribution['receive_date'])));
    $this->assertSame('5000.77', $contribution['total_amount'], 'failed to handle ' . $this->formatMoneyInput(5000.77));
    $this->assertSame('0.77', $contribution['fee_amount']);
    $this->assertSame('5000.00', $contribution['net_amount']);
  }

  /**
   * Create test with unique field name on source.
   */
  public function testCreateContributionNullOutThankyouDate(): void {

    $params = $this->_params;
    $params['thankyou_date'] = 'yesterday';

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['id' => $contribution['id']]);
    $this->assertEquals(date('Y-m-d', strtotime('yesterday')), date('Y-m-d', strtotime($contribution['thankyou_date'])));

    $params['thankyou_date'] = 'null';
    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $this->assertTrue(empty($contribution['thankyou_date']));
  }

  /**
   * Create test with unique field name on source.
   */
  public function testCreateContributionSourceInvalidContact(): void {

    $params = [
      'contact_id' => 999,
      'receive_date' => date('Ymd'),
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'non_deductible_amount' => 10.00,
      'fee_amount' => 50.00,
      'net_amount' => 90.00,
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'contribution_source' => 'SSF',
      'contribution_status_id' => 1,
    ];

    $this->callAPIFailure('Contribution', 'create', $params, 'contact_id is not valid : 999');
  }

  /**
   * Test note created correctly, from the field name or its unique name.
   *
   * @dataProvider noteFieldNames
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionWithNote(string $noteField): void {
    $contribution = $this->callApiV3Success('Contribution', 'create', $this->_params + [$noteField => 'my contribution note']);
    $note = Note::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_contribution')
      ->addWhere('entity_id', '=', $contribution['id'])
      ->addSelect('note')
      ->execute()->single();
    $this->assertSame('my contribution note', $note['note']);
  }

  public static function noteFieldNames(): array {
    return [
      'note' => ['note'],
      'unique_name' => ['contribution_note'],
    ];
  }

  /**
   * This is the test for creating soft credits.
   */
  public function testCreateContributionWithSoftCredit(): void {
    $softCreditContactID = $this->individualCreate([], 'soft_credit');
    $softParams = [
      'contact_id' => $softCreditContactID,
      'amount' => 50,
      'soft_credit_type_id' => 3,
    ];

    $params = $this->_params + ['soft_credit' => [1 => $softParams]];
    $this->callApiV3Success('Contribution', 'create', $params);
    $result = $this->callApiV3Success('Contribution', 'get', ['return' => 'soft_credit', 'sequential' => 1]);

    $this->assertEquals($softParams['contact_id'], $result['values'][0]['soft_credit'][1]['contact_id']);
    $this->assertEquals($softParams['amount'], $result['values'][0]['soft_credit'][1]['amount']);
    $this->assertEquals($softParams['soft_credit_type_id'], $result['values'][0]['soft_credit'][1]['soft_credit_type']);

  }

  public function testCreateContributionWithSoftCreditDefaults(): void {
    $softCreditContactID = $this->individualCreate([], 'soft_credit');
    $params = $this->_params + [
      'soft_credit_to' => $softCreditContactID,
    ];
    $this->callApiV3Success('Contribution', 'create', $params);
    $result = $this->callApiV3Success('Contribution', 'get', ['return' => 'soft_credit', 'sequential' => 1]);

    $this->assertEquals($softCreditContactID, $result['values'][0]['soft_credit'][1]['contact_id']);
    // Default soft credit amount = contribution.total_amount
    $this->assertEquals($this->_params['total_amount'], $result['values'][0]['soft_credit'][1]['amount']);
    $this->assertEquals(CRM_Core_OptionGroup::getDefaultValue('soft_credit_type'), $result['values'][0]['soft_credit'][1]['soft_credit_type']);

  }

  /**
   * Test creating contribution with Soft Credit by passing in honor_contact_id.
   */
  public function testCreateContributionWithHonoreeContact(): void {
    $softCreditContactID = $this->individualCreate([], 'soft_credit');
    $params = $this->_params + [
      'honor_contact_id' => $softCreditContactID,
    ];
    $this->callApiV3Success('Contribution', 'create', $params);
    $result = $this->callApiV3Success('Contribution', 'get', ['return' => 'soft_credit', 'sequential' => 1]);

    $this->assertEquals($softCreditContactID, $result['values'][0]['soft_credit'][1]['contact_id']);
    // Default soft credit amount = contribution.total_amount
    // Legacy mode in create api (honor_contact_id param) uses the standard "In Honor of" soft credit type
    $this->assertEquals($this->_params['total_amount'], $result['values'][0]['soft_credit'][1]['amount']);
    $softCreditValueTypeID = $result['values'][0]['soft_credit'][1]['soft_credit_type'];
    $this->assertSame('in_honor_of', CRM_Core_PseudoConstant::getName('CRM_Contribute_BAO_ContributionSoft', 'soft_credit_type_id', $softCreditValueTypeID));

  }

  /**
   * Function tests that additional financial records are created when fee amount is recorded.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionWithFee(): void {
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'fee_amount' => 50,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 1,
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $this->assertEquals($contribution['values'][$contribution['id']]['contact_id'], $this->ids['Contact']['individual_0']);
    $this->assertSame('100.00', $contribution['values'][$contribution['id']]['total_amount']);
    $this->assertSame('50.00', $contribution['values'][$contribution['id']]['fee_amount']);
    $this->assertSame('50.00', $contribution['values'][$contribution['id']]['net_amount']);
    $this->assertEquals($contribution['values'][$contribution['id']]['financial_type_id'], $this->getFinancialTypeID('Donation'));
    $this->assertSame('12345', $contribution['values'][$contribution['id']]['trxn_id']);
    $this->assertSame('67890', $contribution['values'][$contribution['id']]['invoice_id']);
    $this->assertSame('SSF', $contribution['values'][$contribution['id']]['source']);
    $this->assertSame('1', $contribution['values'][$contribution['id']]['contribution_status_id']);
    $this->assertSingleContributionLineItem((int) $contribution['id']);
    $this->_checkFinancialRecords($contribution, 'feeAmount');
  }

  /**
   * Assert the contribution has one line item, for the contribution itself.
   *
   * @param int $contributionID
   *
   * @throws \CRM_Core_Exception
   */
  private function assertSingleContributionLineItem(int $contributionID): void {
    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
    $this->assertSame($contributionID, $lineItem['entity_id']);
    $this->assertSame('civicrm_contribution', $lineItem['entity_table']);
  }

  /**
   * Function tests that additional financial records are created when online
   * contribution is created.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionOnline(): void {
    $contributionPage = $this->contributionPageCreate($this->pageParams);
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_page_id' => $contributionPage['id'],
      'payment_processor' => $this->ids['PaymentProcessor']['dummy'],
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 1,

    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $contribution['values'][$contribution['id']];
    $this->assertEquals($params['contact_id'], $contribution['contact_id']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('1', $contribution['contribution_status_id']);
    $contribution['payment_instrument_id'] = $this->getPaymentProcessorInstrumentID($this->ids['PaymentProcessor']['dummy']);
    $this->_checkFinancialRecords($contribution, 'online');
  }

  /**
   * Tests that additional financial records are created.
   *
   * Checks when online contribution with pay later option is created
   */
  public function testCreateContributionPayLaterOnline(): void {
    $this->pageParams['is_pay_later'] = 1;
    $contributionPage = $this->contributionPageCreate($this->pageParams);
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_page_id' => $contributionPage['id'],
      'trxn_id' => '12345',
      'is_pay_later' => 1,
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 'Pending',

    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $contribution['values'][$contribution['id']];
    $this->assertEquals($contribution['contact_id'], $this->ids['Contact']['individual_0']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('2', $contribution['contribution_status_id']);
    $this->_checkFinancialRecords($contribution, 'payLater');
  }

  /**
   * Function tests that additional financial records are created for online contribution with pending option.
   */
  public function testCreateContributionPendingOnline(): void {
    $contributionPage = $this->contributionPageCreate($this->pageParams);
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '20120511',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contribution_page_id' => $contributionPage['id'],
      'trxn_id' => '12345',
      'invoice_id' => '67890',
      'source' => 'SSF',
      'contribution_status_id' => 2,
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $contribution['values'][$contribution['id']];
    $this->assertEquals($contribution['contact_id'], $this->ids['Contact']['individual_0']);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('12345', $contribution['trxn_id']);
    $this->assertSame('67890', $contribution['invoice_id']);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('2', $contribution['contribution_status_id']);
    $this->_checkFinancialRecords($contribution, 'pending');
  }

  /**
   * Test that BAO defaults work.
   */
  public function testCreateBAODefaults(): void {
    unset($this->_params['contribution_source_id'], $this->_params['payment_instrument_id']);
    $contribution = $this->callApiV3Success('Contribution', 'create', $this->_params);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contribution['id'],
      'api.contribution.delete' => 1,
      'return' => ['contribution_status_id', 'payment_instrument'],
    ]);
    $this->assertSame('1', $contribution['contribution_status_id']);
    $this->assertSame('Check', $contribution['payment_instrument']);
    $this->callApiV3Success('Contribution', 'getcount', ['id' => $contribution['id']], 0);
  }

  /**
   * Function tests that line items, financial records are updated when contribution amount is changed.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionChangeTotal(): void {
    $contribution = $this->callApiV3Success('Contribution', 'create', $this->_params);
    $this->assertSame(100.0, $this->getContributionLineTotal($contribution['id']));
    $trxnAmount = $this->_getFinancialTrxnAmount($contribution['id']);
    // Financial trxn SUM = 100 + 5 (fee)
    $this->assertSame('105.00', $trxnAmount);
    $newParams = [

      'id' => $contribution['id'],
      'total_amount' => '125',
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $this->assertSame(125.0, $this->getContributionLineTotal($contribution['id']));
    $trxnAmount = $this->_getFinancialTrxnAmount($contribution['id']);

    // Financial trxn SUM = 125 + 5 (fee).
    $this->assertSame('130.00', $trxnAmount);
    $this->assertSame('125.00', $this->_getFinancialItemAmount($contribution['id']));
  }

  /**
   * Get the line total of the contribution's single line item.
   *
   * @param int $contributionID
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  private function getContributionLineTotal(int $contributionID): float {
    return LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->addSelect('line_total')
      ->execute()->single()['line_total'];
  }

  /**
   * Function tests that line items, financial records are updated when pay later contribution is received.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionPayLater(): void {
    $contributionParams = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-01-01',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'contribution_status_id' => 2,
      'is_pay_later' => 1,

    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);

    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'contribution_status_id' => 1,
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $contribution = $contribution['values'][$contribution['id']];
    $this->assertSame('1', $contribution['contribution_status_id']);
    $lineItems = LineItem::get(FALSE)->addWhere('contribution_id', '=', $contribution['id'])
      ->execute();
    foreach ($lineItems as $item) {
      $params = [
        'entity_id' => $item['id'],
        'entity_table' => 'civicrm_line_item',
      ];
      $compareParams = ['status_id' => 1];
      $this->assertDBCompareValues('CRM_Financial_DAO_FinancialItem', $params, $compareParams);
    }
    $financialTrxns = $this->getFinancialTransactionsForContribution($contribution['id']);
    $trxn = array_pop($financialTrxns);
    $compareParams = [
      'status_id' => 1,
      'from_financial_account_id' => CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($contribution['financial_type_id'], 'Accounts Receivable Account is'),
    ];
    $this->assertDBCompareValues('CRM_Financial_DAO_FinancialTrxn', ['id' => $trxn['financial_trxn_id']], $compareParams);
  }

  /**
   * Function tests that financial records are updated when Payment Instrument is changed.
   *
   * @dataProvider getPositiveAndNegativeAmounts
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionPaymentInstrument(int $amount): void {
    $instrumentId = $this->addPaymentInstrument();
    $contributionParams = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'total_amount' => $amount,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 4,
      'contribution_status_id' => 1,
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);

    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'payment_instrument_id' => $instrumentId,
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $this->checkFinancialTrxnPaymentInstrumentChange($contribution['id'], 4, $instrumentId, $amount);
  }

  public static function getPositiveAndNegativeAmounts(): array {
    return [
      'positive' => [100],
      'negative' => [-100],
    ];
  }

  /**
   * Function tests that financial records are added when Contribution is Refunded.
   *
   * @dataProvider getRefundTrxnIDVariants
   *
   * @param array $refundParams
   *   trxn_id and refund_trxn_id values passed in with the refund.
   * @param string $expectedContributionTrxnID
   * @param array $expectedRefundTrxnValues
   *   Values expected on the refund's financial transaction, beyond the defaults.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionRefund(array $refundParams, string $expectedContributionTrxnID, array $expectedRefundTrxnValues): void {
    $contributionParams = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-01-01',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 4,
      'contribution_status_id' => 1,
      'trxn_id' => 'original_payment',
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);
    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'contribution_status_id' => 'Refunded',
      'cancel_date' => '2015-01-01 09:00',
    ], $refundParams);

    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $this->_checkFinancialTrxn($contribution, 'refund', NULL, $expectedRefundTrxnValues);
    $reversalItem = FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', '=', $this->getContributionLineItem($contribution['id'])['id'])
      ->addWhere('amount', '<', 0)
      ->addSelect('status_id:name', 'financial_account_id', 'amount')
      ->execute()->single();
    $this->assertSame('Paid', $reversalItem['status_id:name']);
    $this->assertSame($this->getFinancialAccountID('Donation'), $reversalItem['financial_account_id']);
    $this->assertSame(-100.0, $reversalItem['amount']);
    $this->assertSame($expectedContributionTrxnID, $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contribution['id'],
      'return' => 'trxn_id',
    ])['trxn_id']);
  }

  /**
   * Get the trxn_id & refund_trxn_id combinations for refunds.
   *
   * The refund financial transaction takes refund_trxn_id if passed in, even
   * when it is empty, falling back to trxn_id. The contribution keeps its
   * trxn_id unless a new one is passed in.
   *
   * @return array
   */
  public static function getRefundTrxnIDVariants(): array {
    return [
      'refund_trxn_id' => [['refund_trxn_id' => 'the refund'], 'original_payment', []],
      'trxn_id' => [['trxn_id' => 'the refund'], 'the refund', []],
      'trxn_id_and_refund_trxn_id' => [['trxn_id' => 'cont id', 'refund_trxn_id' => 'the refund'], 'cont id', []],
      'trxn_id_and_empty_refund_trxn_id' => [['trxn_id' => 'cont id', 'refund_trxn_id' => ''], 'cont id', ['trxn_id' => NULL]],
    ];
  }

  /**
   * Refund a contribution for a financial type with a contra account.
   *
   * CRM-17951 the contra account is a financial account with a relationship to a
   * financial type. It is not always configured but should be reflected
   * in the financial_trxn & financial_item table if it is.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateChargebackContributionDefaultAccount(): void {
    $this->isValidateFinancialTrxnsOnPostAssert = TRUE;
    $contribution = $this->callApiV3Success('Contribution', 'create', $this->_params);
    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contribution['id'],
      'contribution_status_id' => 'Chargeback',
    ]);
    $this->callApiV3Success('Contribution', 'getsingle', ['contribution_status_id' => 'Chargeback']);

    $this->assertSame($this->getFinancialAccountID('Donation'), $this->getReversalFinancialAccountID($contribution['id']));
    FinancialTrxn::get(FALSE)
      ->addWhere('total_amount', '=', -100)
      ->addWhere('status_id:name', '=', 'Chargeback')
      ->addWhere('to_financial_account_id', '=', $this->getFinancialAccountID('Deposit Bank Account'))
      ->execute()->single();
    $paidAmount = Contribution::get(FALSE)
      ->addWhere('id', '=', $contribution['id'])
      ->addSelect('paid_amount')
      ->execute()->single()['paid_amount'];
    $this->assertSame(0.0, (float) $paidAmount, 'paid_amount should reflect the chargeback reversal.');
  }

  /**
   * Reverse a contribution for a financial type with a configured account.
   *
   * CRM-17951 the contra account is a financial account with a relationship to a
   * financial type. It is not always configured but should be reflected
   * in the financial_trxn & financial_item table if it is.
   *
   * @dataProvider getReversalAccounts
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateReversalConfiguredAccount(string $status, string $accountRelationship, string $accountName): void {
    $financialAccountID = $this->createTestEntity('FinancialAccount', [
      'name' => $accountName,
      'is_active' => TRUE,
    ])['id'];
    $this->createTestEntity('EntityFinancialAccount', [
      'entity_id' => $this->getFinancialTypeID('Donation'),
      'entity_table' => 'civicrm_financial_type',
      'account_relationship:name' => $accountRelationship,
      'financial_account_id' => $financialAccountID,
    ]);

    $contribution = $this->callApiV3Success('Contribution', 'create', $this->_params);
    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contribution['id'],
      'contribution_status_id' => $status,
    ]);
    $this->callApiV3Success('Contribution', 'getsingle', ['contribution_status_id' => $status]);
    $this->assertSame($financialAccountID, $this->getReversalFinancialAccountID($contribution['id']));
  }

  public static function getReversalAccounts(): array {
    return [
      'chargeback' => ['Chargeback', 'Chargeback Account is', 'Chargeback Account'],
      'refund' => ['Refunded', 'Credit/Contra Revenue Account is', 'Refund Account'],
    ];
  }

  /**
   * Get the financial account of the negative financial item on the contribution's line item.
   *
   * @param int $contributionID
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  private function getReversalFinancialAccountID(int $contributionID): int {
    $lineItemID = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single()['id'];
    return FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', '=', $lineItemID)
      ->addWhere('amount', '<', 0)
      ->execute()->single()['financial_account_id'];
  }

  /**
   * Function tests invalid contribution status change.
   */
  public function testCreateUpdateContributionInValidStatusChange(): void {
    $contributionParams = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-01-01',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'contribution_status_id' => 1,
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);
    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'contribution_status_id' => 2,
    ]);
    $this->callAPIFailure('Contribution', 'create', $newParams, ts('Cannot change contribution status from Completed to Pending.'));

  }

  /**
   * Function tests that financial records are added when Pending Contribution is Canceled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionCancelPending(): void {
    $contributionParams = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-01-01',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'contribution_status_id' => 2,
      'is_pay_later' => 1,

    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);
    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'contribution_status_id' => 3,
      'cancel_date' => '2012-02-02 09:00',
    ]);
    //Check if trxn_date is same as cancel_date.
    $checkTrxnDate = [
      'trxn_date' => '2012-02-02 09:00:00',
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $this->_checkFinancialTrxn($contribution, 'cancelPending', NULL, $checkTrxnDate);
    $reversalItem = FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', '=', $this->getContributionLineItem($contribution['id'])['id'])
      ->addWhere('amount', '<', 0)
      ->addSelect('status_id:name', 'financial_account_id', 'amount')
      ->execute()->single();
    $this->assertSame('Unpaid', $reversalItem['status_id:name']);
    $this->assertSame($this->getFinancialAccountID('Donation'), $reversalItem['financial_account_id']);
    $this->assertSame(-100.0, $reversalItem['amount']);
  }

  /**
   * Function tests that financial records are added when Financial Type is Changed.
   *
   * @dataProvider getFeeVariants
   *
   * @param array $feeParams
   * @param array $expectedReversalTrxnValues
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateUpdateContributionChangeFinancialType(array $feeParams, array $expectedReversalTrxnValues): void {
    $contributionParams = array_merge([
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-01-01',
      'total_amount' => 100.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument_id' => 1,
      'contribution_status_id' => 1,
    ], $feeParams);
    $contribution = $this->callApiV3Success('Contribution', 'create', $contributionParams);
    $newParams = array_merge($contributionParams, [
      'id' => $contribution['id'],
      'financial_type_id' => $this->getFinancialTypeID('Campaign Contribution'),
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'create', $newParams);
    $this->_checkFinancialTrxn($contribution, 'changeFinancial', NULL, $expectedReversalTrxnValues);
    $lineItemID = $this->getContributionLineItem($contribution['id'])['id'];
    $reversalItem = FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', '=', $lineItemID)
      ->addWhere('amount', '=', -100)
      ->execute()->single();
    $this->assertSame($this->getFinancialAccountID('Donation'), $reversalItem['financial_account_id']);
    $newTypeItem = FinancialItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_line_item')
      ->addWhere('entity_id', '=', $lineItemID)
      ->addWhere('financial_account_id', '=', $this->getFinancialAccountID('Campaign Contribution'))
      ->execute()->single();
    $this->assertSame(100.0, $newTypeItem['amount']);
  }

  public static function getFeeVariants(): array {
    return [
      'no_fee' => [[], []],
      'fee' => [['fee_amount' => 0.57], ['fee_amount' => '-0.57', 'net_amount' => '-99.43']],
    ];
  }

  /**
   * Test that update does not change status id CRM-15105.
   */
  public function testCreateUpdateWithoutChangingPendingStatus(): void {
    $contribution = $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, ['contribution_status_id' => 2]));
    $this->callApiV3Success('Contribution', 'create', ['id' => $contribution['id'], 'source' => 'new source']);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contribution['id'],
    ]);
    $this->assertSame('2', $contribution['contribution_status_id']);
  }

  /**
   * Test Updating a Contribution.
   *
   * CHANGE: we require the API to do an incremental update
   */
  public function testCreateUpdateContribution(): void {
    $contributionID = $this->callApiV3Success('Contribution', 'create', array_merge($this->_params, [
      'trxn_id' => '212355',
      'invoice_id' => 'old_invoice',
    ]))['id'];
    $old_params = [
      'contribution_id' => $contributionID,
    ];
    $original = $this->callApiV3Success('Contribution', 'get', $old_params);
    $this->assertEquals($original['id'], $contributionID);
    //set up list of old params, verify

    //This should not be required on update:
    $old_contact_id = $original['values'][$contributionID]['contact_id'];
    $old_payment_instrument = $original['values'][$contributionID]['instrument_id'];
    $old_fee_amount = $original['values'][$contributionID]['fee_amount'];
    $old_source = $original['values'][$contributionID]['contribution_source'];

    $old_trxn_id = $original['values'][$contributionID]['trxn_id'];
    $old_invoice_id = $original['values'][$contributionID]['invoice_id'];

    //check against values in CiviUnitTestCase::createContribution()
    $this->assertEquals($old_contact_id, $this->ids['Contact']['individual_0']);
    $this->assertSame('5.00', $old_fee_amount);
    $this->assertSame('SSF', $old_source);
    $this->assertSame('212355', $old_trxn_id);
    $this->assertSame('old_invoice', $old_invoice_id);
    $params = [
      'id' => $contributionID,
      'contact_id' => $this->ids['Contact']['individual_0'],
      'total_amount' => 105.00,
      'fee_amount' => 7.00,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'non_deductible_amount' => 22.00,
      'contribution_status_id' => 1,
      'note' => 'Donating for Noble Cause',
    ];

    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'contribution_id' => $contribution['id'],
    ]);

    $this->assertEquals($this->ids['Contact']['individual_0'], $contribution['contact_id']);
    $this->assertSame('105.00', $contribution['total_amount']);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $contribution['financial_type_id']);
    $this->assertSame('Donation', $contribution['financial_type']);
    $this->assertEquals($old_payment_instrument, $contribution['instrument_id']);
    $this->assertSame('22.00', $contribution['non_deductible_amount']);
    $this->assertSame('7.00', $contribution['fee_amount']);
    $this->assertEquals($old_trxn_id, $contribution['trxn_id']);
    $this->assertEquals($old_invoice_id, $contribution['invoice_id']);
    $this->assertEquals($old_source, $contribution['contribution_source']);
    $this->assertSame('Completed', $contribution['contribution_status']);

    $this->assertEquals($contribution['net_amount'], $contribution['total_amount'] - $contribution['fee_amount']);
  }

  /**
   * Check that net_amount is updated when a contribution is updated.
   *
   * Update fee amount AND total amount, just fee amount, just total amount
   * and neither to check that net_amount is keep updated.
   */
  public function testUpdateContributionNetAmountVariants():void {
    $contributionID = $this->createTestEntity('Contribution', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'financial_type_id:name' => 'Donation',
      'total_amount' => 100,
      'fee_amount' => 5,
      'contribution_status_id:name' => 'Completed',
    ])['id'];

    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contributionID,
      'total_amount' => 90,
      'fee_amount' => 6,
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contributionID,
      'return' => ['net_amount', 'fee_amount', 'total_amount'],
    ]);
    $this->assertSame('6.00', $contribution['fee_amount']);
    $this->assertSame('90.00', $contribution['total_amount']);
    $this->assertSame('84.00', $contribution['net_amount']);

    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contributionID,
      'fee_amount' => 3,
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contributionID,
      'return' => ['net_amount', 'fee_amount', 'total_amount'],
    ]);
    $this->assertSame('3.00', $contribution['fee_amount']);
    $this->assertSame('90.00', $contribution['total_amount']);
    $this->assertSame('87.00', $contribution['net_amount']);

    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contributionID,
      'total_amount' => 200,
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contributionID,
      'return' => ['net_amount', 'fee_amount', 'total_amount'],
    ]);
    $this->assertSame('3.00', $contribution['fee_amount']);
    $this->assertSame('200.00', $contribution['total_amount']);
    $this->assertSame('197.00', $contribution['net_amount']);

    $this->callApiV3Success('Contribution', 'create', [
      'id' => $contributionID,
      'payment_instrument' => 'Cash',
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', [
      'id' => $contributionID,
      'return' => ['net_amount', 'fee_amount', 'total_amount'],
    ]);
    $this->assertSame('3.00', $contribution['fee_amount']);
    $this->assertSame('200.00', $contribution['total_amount']);
    $this->assertSame('197.00', $contribution['net_amount']);
  }

  /**
   * Attempt (but fail) to delete a contribution without parameters.
   */
  public function testDeleteEmptyParamsContribution(): void {
    $params = [];
    $this->callAPIFailure('Contribution', 'delete', $params);
  }

  public function testDeleteWrongParamContribution(): void {
    $params = [
      'contribution_source' => 'SSF',
    ];
    $this->callAPIFailure('Contribution', 'delete', $params);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testDeleteContribution(): void {
    $contributionID = $this->createPendingContribution();
    $this->callApiV3Success('Contribution', 'delete', ['id' => $contributionID]);
    $this->assertCount(0, Contribution::get(FALSE)->addWhere('id', '=', $contributionID)->execute());
  }

  /**
   * Create a pending contribution as a fixture.
   *
   * @param array $values
   * @param string $identifier
   *
   * @return int
   */
  private function createPendingContribution(array $values = [], string $identifier = 'default'): int {
    return $this->createTestEntity('Contribution', array_merge([
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2012-05-11',
      'total_amount' => 100,
      'financial_type_id:name' => 'Donation',
      'non_deductible_amount' => 10,
      'fee_amount' => 5,
      'source' => 'SSF',
      'contribution_status_id:name' => 'Pending',
    ], $values), $identifier)['id'];
  }

  /**
   * Test completing a transaction via the API.
   *
   * Note that we are creating a logged-in user because email goes out from
   * that person
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransaction(): void {
    $mut = new CiviMailUtils($this, TRUE);
    Civi::settings()->set('tax_term', 'GST');
    $this->swapMessageTemplateForTestTemplate();
    $this->createLoggedInUser();
    $contributionID = $this->createPendingContribution();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);
    $contribution = $this->getContribution($contributionID);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertSame(date('Y-m-d'), date('Y-m-d', strtotime($contribution['receipt_date'])));
    $mut->checkMailLog([
      'email:::anthony_anderson@civicrm.org',
      'is_monetary:::1',
      'amount:::$100.00',
      'currency:::USD',
      'receive_date:::20120511',
      "receipt_date:::\n",
      'title:::Contribution',
      'contributionStatus:::Completed',
      'taxTerm:::GST',
    ]);
    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Test completing a transaction via the API with a non-USD transaction.
   * @group locale
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionEuro(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->swapMessageTemplateForTestTemplate();
    $this->createLoggedInUser();
    $contributionID = $this->createPendingContribution(['currency' => 'EUR']);

    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);

    $contribution = $this->getContribution($contributionID);
    $this->assertSame('SSF', $contribution['source']);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertSame(date('Y-m-d'), date('Y-m-d', strtotime($contribution['receipt_date'])));

    $entityFinancialTransactions = $this->getFinancialTransactionsForContribution($contributionID);
    $entityFinancialTransaction = reset($entityFinancialTransactions);
    $financialTrxn = FinancialTrxn::get(FALSE)
      ->addWhere('id', '=', $entityFinancialTransaction['financial_trxn_id'])
      ->execute()->single();
    $this->assertSame('EUR', $financialTrxn['currency']);

    $mut->checkMailLog([
      'email:::anthony_anderson@civicrm.org',
      'is_monetary:::1',
      'amount:::€100.00',
      'currency:::EUR',
      'receive_date:::20120511',
      "receipt_date:::\n",
      'title:::Contribution',
      'contributionStatus:::Completed',
    ]);
    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Test to ensure mail is sent for pay later
   *
   * @throws \CRM_Core_Exception
   */
  public function testPayLater(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $mut = new CiviMailUtils($this, TRUE);
    $this->swapMessageTemplateForTestTemplate();
    $this->createLoggedInUser();
    $contributionPageID = $this->createQuickConfigContributionPage();

    $params = [
      'id' => $contributionPageID,
      'price_' . $this->ids['PriceField']['basic'] => $this->ids['PriceFieldValue']['basic'],
      'contact_id' => $this->ids['Contact']['individual_0'],
      "email-$billingLocationTypeID" => 'anthony_anderson@civicrm.org',
      'payment_processor_id' => 0,
      'is_pay_later' => 1,
      'invoiceID' => 'f28e1ddc86f8c4a0ff5bcf46393e4bc8',
      'description' => 'Online Contribution: Help Support CiviCRM!',
    ];
    $this->callApiV3Success('ContributionPage', 'submit', $params);

    $mut->checkMailLog([
      'is_pay_later:::1',
      'email:::anthony_anderson@civicrm.org',
      'pay_later_receipt:::This is a pay later receipt',
      'title:::Test Contribution Page',
      'amount:::CA$100.00',
    ]);
    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Test to check whether contact billing address is used when no contribution address
   *
   * @throws \CRM_Core_Exception
   */
  public function testBillingAddress(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->swapMessageTemplateForTestTemplate();
    $this->createLoggedInUser();

    //Scenario 1: When Contact don't have any address
    $contributionID = $this->createPendingContribution([], 'no_address');
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);
    $mut->checkMailLog([
      'address:::',
    ]);

    // Scenario 2: Contribution using address
    $addressID = $this->createTestEntity('Address', [
      'street_address' => 'contribution billing st',
      'location_type_id:name' => 'Work',
      'contact_id' => $this->ids['Contact']['individual_0'],
    ])['id'];
    $contributionID = $this->createPendingContribution(['address_id' => $addressID], 'contribution_address');
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);
    $mut->checkMailLog([
      'address:::contribution billing st',
    ]);

    // Scenario 3: The address is updated before the contribution is completed.
    Address::update(FALSE)
      ->addWhere('id', '=', $addressID)
      ->addValue('street_address', 'is billing st')
      ->execute();
    $contributionID = $this->createPendingContribution(['address_id' => $addressID], 'updated_address');
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);
    $mut->checkMailLog([
      'address:::is billing st',
    ]);

    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Test completing a transaction via the API.
   *
   * Note that we are creating a logged-in user because email goes out from
   * that person
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionFeeAmount(): void {
    $this->createLoggedInUser();
    $contributionID = $this->createPendingContribution();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'fee_amount' => '.56',
      'trxn_id' => '7778888',
    ]);
    $contribution = $this->getContribution($contributionID);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertSame('7778888', $contribution['trxn_id']);
    $this->assertSame(0.56, $contribution['fee_amount']);
    $this->assertSame(99.44, $contribution['net_amount']);
  }

  /**
   * CRM-19126 Add test to verify when complete transaction is called tax
   * amount is not changed.
   *
   * We start of with a pending contribution.
   *  - total_amount (input) = 100
   *  - total_amount post save (based on tax being added) = 105
   *  - net_amount = 95
   *  - fee_amount = 5
   *  - non_deductible_amount = 10
   *  - tax rate = 5%
   *  - tax_amount = 5
   *  - sum of (calculated) line items = 105
   *
   * Note the fee_amount should really be set when the payment is received
   * and whatever the non_deductible amount is, it is ignored.
   *
   * The fee amount when the payment comes in is 6 rather than 5. The net_amount
   * and fee_amount should change, but not the total_amount or
   * the line items.
   *
   * @param string $thousandSeparator
   *   punctuation used to refer to thousands.
   *
   * @throws \CRM_Core_Exception
   * @dataProvider getThousandSeparators
   */
  public function testCheckTaxAmount(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $this->createFinancialTypeWithSalesTax();
    $financialTypeId = $this->ids['FinancialType']['taxable'];

    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'receive_date' => '2012-05-11',
        'financial_type_id' => $financialTypeId,
        'source' => 'SSF',
      ])
      // 95.24 plus 5% tax gives a total of 100.
      ->addLineItem([
        'line_total' => 95.24,
        'financial_type_id' => $financialTypeId,
      ])
      ->execute()->single()['id'];
    $contributionPrePayment = $this->getContribution($contributionID);
    $this->validateAllContributions();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_id' => '777788888',
      'fee_amount' => '6.00',
      'sequential' => 1,
    ]);
    $contributionPostPayment = $this->getContribution($contributionID);
    $this->assertSame(4.76, $contributionPrePayment['tax_amount']);
    $this->assertSame(4.76, $contributionPostPayment['tax_amount']);
    $this->assertSame(6.0, $contributionPostPayment['fee_amount']);
    $this->assertSame(94.0, $contributionPostPayment['net_amount']);
    $this->validateAllContributions();
    $this->validateAllPayments();
  }

  /**
   * Test repeat contribution successfully creates line item.
   *
   * Disable CiviMember to provide cover for that situation.
   *
   * This is just testing a contribution which matches the recurring.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransaction(): void {
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviMember');
    $originalContribution = $this->setUpRepeatTransaction([], 'single', [], 500);
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => '4567',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertEquals($this->getComparableLineItems($originalContribution['id']), $this->getComparableLineItems($contribution['id']));
    $this->_checkFinancialRecords([
      'id' => $contribution['id'],
      'payment_instrument_id' => $this->getPaymentProcessorInstrumentID($originalContribution['payment_processor_id']),
      'total_amount' => 500,
    ], 'online');
  }

  /**
   * Test custom data is copied over from the template transaction.
   *
   * (Over time various discussions have deemed this to be the most recent one, allowing
   * users to alter custom data going forwards. This is implemented for line items already.)
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionWithCustomData(): void {
    $this->createCustomGroupWithFieldOfType(['extends' => 'Contribution', 'name' => 'Repeat']);
    $originalContribution = $this->setUpRepeatTransaction([], 'single', [$this->getCustomFieldName('text', 4) => 'first']);
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'trxn_id' => 'my_trxn',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $contribution = Contribution::get()
      ->addWhere('trxn_id', '=', 'my_trxn')
      ->addSelect('Custom_Group.Enter_text_here')
      ->addSelect('id')
      ->execute()->first();
    $this->assertSame('first', $contribution['Custom_Group.Enter_text_here']);

    Contribution::update()->setValues(['Custom_Group.Enter_text_here' => 'second'])->addWhere('id', '=', $contribution['id'])->execute();

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => 'number_3',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $contribution = Contribution::get()
      ->addWhere('trxn_id', '=', 'number_3')
      ->setSelect(['id', 'Custom_Group.Enter_text_here'])
      ->execute()->first();
    $this->assertSame('second', $contribution['Custom_Group.Enter_text_here']);
  }

  /**
   * Test repeat contribution successfully creates line items (plural).
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionLineItems(): void {
    // CRM-19309
    $originalContribution = $this->setUpRepeatTransaction([], 'multiple');
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => '1234',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $originalLineItems = $this->getComparableLineItems($originalContribution['id']);
    $this->assertCount(2, $originalLineItems);
    $this->assertEquals($originalLineItems, $this->getComparableLineItems($contribution['id']));

    // CRM-19309 so in future we also want to:
    // check that financial_line_items have been created for entity_id 3 and 4;

    $this->assertCount(0, FinancialItem::get(FALSE)
      ->addWhere('description', '=', 'Sales Tax')
      ->addWhere('amount', '=', 0)
      ->execute());
  }

  /**
   * Test repeat contribution successfully creates is_test transaction.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionIsTest(): void {
    $originalContribution = $this->setUpRepeatTransaction(['is_test' => TRUE], 'single', ['is_test' => TRUE]);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => '1234',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();
    $this->assertCount(2, Contribution::get(FALSE)->addWhere('is_test', '=', TRUE)->execute());
  }

  /**
   * Test repeat contribution passed in status.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionPassedInStatus(): void {
    $originalContribution = $this->setUpRepeatTransaction([], 'single');

    $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'contribution_status_id' => 'Pending',
      'trxn_id' => '1234',
    ]);
    $this->assertCount(1, Contribution::get(FALSE)->addWhere('contribution_status_id:name', '=', 'Pending')->execute());
  }

  /**
   * CRM-19873 Test repeattransaction if contribution_recur_id is a test.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionTestRecurId(): void {
    $contributionRecurID = $this->createContributionRecur([
      'amount' => 1,
      'start_date' => '2017-01-01 00:00:00',
      'is_test' => TRUE,
    ]);
    $this->createCompletedContribution([
      'contribution_recur_id' => $contributionRecurID,
      'is_test' => TRUE,
    ]);

    $repeatedContribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $contributionRecurID,
      'trxn_id' => 'magic_number',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $repeatedContribution['id'])
      ->addValue('total_amount', 1)
      ->addValue('trxn_date', $repeatedContribution['values'][$repeatedContribution['id']]['receive_date'])
      ->execute();

    $this->assertSame('1', $repeatedContribution['values'][$repeatedContribution['id']]['is_test']);
  }

  /**
   * Test repeat contribution when the previous contribution was refunded.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionPreviousContributionRefunded(): void {
    $contributionRecurID = $this->createContributionRecur();
    $this->createCompletedContribution([
      'contribution_recur_id' => $contributionRecurID,
      'contribution_status_id:name' => 'Refunded',
    ]);

    $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $contributionRecurID,
      'trxn_id' => '1234',
    ]);
    $contributionStatuses = Contribution::get(FALSE)
      ->addWhere('contribution_recur_id', '=', $contributionRecurID)
      ->addSelect('contribution_status_id:name')
      ->addOrderBy('id')
      ->execute()->column('contribution_status_id:name');
    $this->assertSame(['Refunded', 'Pending'], $contributionStatuses);
  }

  /**
   * CRM-19945 Tests that Contribute.repeattransaction renews a membership when contribution status=Completed
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionMembershipRenewCompletedContribution(): void {
    [$originalContribution, $membership] = $this->setUpAutoRenewMembership();

    $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'contribution_status_id' => 'Failed',
    ]);

    $this->expireMembership($membership['id']);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'trxn_id' => 'bobsled',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame('New', $this->getMembership($membership['id'])['status_id:name']);
    $this->assertSame('civicrm_membership', $this->getContributionLineItem($contribution['id'])['entity_table']);
    $this->getMembershipContribution($membership['id'], $contribution['id']);
  }

  /**
   * This is one of those tests that locks in existing behaviour.
   *
   * I feel like correct behaviour is arguable & has been discussed in the
   * past. However, if the membership has a date which says it should be
   * expired then the result of repeattransaction is to push that date to be
   * one membership term from 'now'.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeattransactionRenewMembershipOldMembership(): void {
    [$originalContribution, $membership] = $this->setUpAutoRenewMembership();
    Membership::update(FALSE)
      ->addWhere('id', '=', $membership['id'])
      ->setValues([
        'join_date' => date('Y-m-d', strtotime('4 months ago')),
        'start_date' => date('Y-m-d', strtotime('3 months ago')),
        'end_date' => date('Y-m-d', strtotime('2 months ago')),
      ])
      ->execute();

    $this->assertSame('Expired', $this->getMembership($membership['id'])['status_id:name']);

    // So it seems renewing this expired membership results in its new status being current and it being pushed to a future date
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', ['original_contribution_id' => $originalContribution['id']]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();
    $membership = $this->getMembership($membership['id']);
    // If this date calculation winds up being flakey the spirit of the test would be maintained by just checking
    // date is greater than today.
    $this->assertSame(date('Y-m-d', strtotime('+ 1 month -1 day')), $membership['end_date']);
    $this->assertSame('Current', $membership['status_id:name']);
  }

  /**
   * CRM-19945 Tests that Contribute.repeattransaction DOES NOT renew a membership when contribution status=Failed
   *
   * @dataProvider contributionStatusProvider
   *
   * @param string $contributionStatus
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionMembershipRenewContributionNotCompleted(string $contributionStatus): void {
    [$originalContribution, $membership] = $this->setUpAutoRenewMembership();

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->expireMembership($membership['id']);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'contribution_status_id' => $contributionStatus,
      'trxn_id' => 'bobsled',
    ]);

    $updatedMembership = $this->getMembership($membership['id']);
    $this->assertSame(date('Y-m-d', strtotime('yesterday')), $updatedMembership['end_date']);
    $this->assertSame('Expired', $updatedMembership['status_id:name']);
    $this->assertSame('civicrm_membership', $this->getContributionLineItem($contribution['id'])['entity_table']);
    $this->getMembershipContribution($membership['id'], $contribution['id']);
  }

  /**
   * Get the contribution statuses that should not renew a membership.
   *
   * Completed renews, In Progress was never intended for contributions and
   * Partially paid is not valid for a repeat transaction.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public static function contributionStatusProvider(): array {
    $statuses = [];
    $statusNames = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'contribution_status')
      ->addWhere('name', 'NOT IN', ['Completed', 'In Progress', 'Partially paid'])
      ->addSelect('name')
      ->execute()->column('name');
    foreach ($statusNames as $statusName) {
      $statuses[$statusName] = [$statusName];
    }
    return $statuses;
  }

  /**
   * CRM-16397 test that amount can be overridden for single line item contributions.
   *
   * This override can take the form of a parameter or an update to the recurring record.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionAlteredAmount(): void {
    $contributionRecurID = $this->createContributionRecur([
      'amount' => 500,
      'payment_processor_id' => $this->paymentProcessorCreate(),
    ]);
    $originalContributionID = $this->createCompletedContribution(['contribution_recur_id' => $contributionRecurID]);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContributionID,
      'trxn_id' => '1234',
      'total_amount' => '400',
      'fee_amount' => 50,
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 400)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $repeatedContribution = $this->getContribution($contribution['id']);
    $this->assertSame(400.0, $repeatedContribution['total_amount']);
    $this->assertSame(50.0, $repeatedContribution['fee_amount']);
    $this->assertSame(350.0, $repeatedContribution['net_amount']);
    $expectedLineItems = $this->getComparableLineItems($originalContributionID);
    $expectedLineItems[0]['line_total'] = $expectedLineItems[0]['unit_price'] = 400.0;
    $this->assertEquals($expectedLineItems, $this->getComparableLineItems($contribution['id']));

    ContributionRecur::update(FALSE)
      ->addWhere('id', '=', $contributionRecurID)
      ->addValue('amount', 300)
      ->execute();
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContributionID,
      'trxn_id' => '789',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 300)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $repeatedContribution = $this->getContribution($contribution['id']);
    $this->assertSame(300.0, $repeatedContribution['total_amount']);
    $this->assertSame('789', $repeatedContribution['trxn_id']);
  }

  /**
   * Test financial_type_id override behaviour with a single line item.
   *
   * CRM-17718 a passed in financial_type_id is allowed to override the
   * original contribution where there is only one line item.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionPassedInFinancialType(): void {
    $originalContribution = $this->setUpRecurringContribution();

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => '12345',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $repeatedContribution = $this->getContribution($contribution['id']);
    $this->assertSame(100.0, $repeatedContribution['total_amount']);
    $this->assertSame($this->getFinancialTypeID('Member Dues'), $repeatedContribution['financial_type_id']);
    $expectedLineItems = $this->getComparableLineItems($originalContribution['id']);
    $expectedLineItems[0]['financial_type_id'] = $this->getFinancialTypeID('Member Dues');
    $this->assertEquals($expectedLineItems, $this->getComparableLineItems($contribution['id']));
  }

  /**
   * Test financial_type_id override behaviour with a single line item.
   *
   * CRM-17718 a passed in financial_type_id is not allowed to override the
   * original contribution where there is more than one line item.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionPassedInFinancialTypeTwoLineItems(): void {
    $participantOrder = $this->getParticipantOrderParams();
    $originalContribution = $this->setUpRecurringContribution([], $participantOrder['contribution_params'], $participantOrder['line_items']);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => 'repeat',
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    // Retrieve the new contribution and note the financial type passed in has been ignored.
    $this->assertSame($this->getFinancialTypeID('Event Fee'), $this->getContribution($contribution['id'])['financial_type_id']);
    $lineItems = $this->getComparableLineItems($contribution['id']);
    $this->assertCount(2, $lineItems);
    foreach ($lineItems as $lineItem) {
      $this->assertNotEquals($this->getFinancialTypeID('Member Dues'), $lineItem['financial_type_id']);
    }
  }

  /**
   * CRM-17718 test appropriate action if financial type has changed for single
   * line items.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionUpdatedFinancialType(): void {
    $originalContribution = $this->setUpRecurringContribution(['financial_type_id' => $this->getFinancialTypeID('Member Dues')]);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'trxn_id' => '234',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $repeatedContribution = $this->getContribution($contribution['id']);
    $this->assertSame(100.0, $repeatedContribution['total_amount']);
    $this->assertSame($this->getFinancialTypeID('Member Dues'), $repeatedContribution['financial_type_id']);
    $expectedLineItems = $this->getComparableLineItems($originalContribution['id']);
    $expectedLineItems[0]['financial_type_id'] = $this->getFinancialTypeID('Member Dues');
    $this->assertEquals($expectedLineItems, $this->getComparableLineItems($contribution['id']));
  }

  /**
   * CRM-16397 test appropriate action if campaign has been passed in.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionPassedInCampaign(): void {
    $contributionRecurID = $this->createContributionRecur([
      'payment_processor_id' => $this->paymentProcessorCreate(),
    ]);
    $originalContributionID = $this->createCompletedContribution([
      'contribution_recur_id' => $contributionRecurID,
      'campaign_id' => $this->campaignCreate([], 'first'),
    ]);
    $campaignID2 = $this->campaignCreate([], 'second');

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContributionID,
      'trxn_id' => '2345',
      'campaign_id' => $campaignID2,
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame($campaignID2, $this->getContribution($contribution['id'])['campaign_id']);
  }

  /**
   * CRM-17718 campaign stored on contribution recur gets priority.
   *
   * This reflects the fact we permit people to update them.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionUpdatedCampaign(): void {
    $campaignID = $this->campaignCreate();
    $contributionRecurID = $this->createContributionRecur([
      'payment_processor_id' => $this->paymentProcessorCreate(),
      'campaign_id' => $campaignID,
    ]);
    $originalContributionID = $this->createCompletedContribution([
      'contribution_recur_id' => $contributionRecurID,
      'campaign_id' => $this->campaignCreate([], 'second'),
    ]);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContributionID,
      'trxn_id' => '789',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame($campaignID, $this->getContribution($contribution['id'])['campaign_id']);
  }

  /**
   * CRM-20685 Repeattransaction produces incorrect Financial Type ID (in
   * specific circumstance) - if number of lineItems = 1.
   *
   * This case happens when the line item & contribution do not have the same
   * type in his initiating transaction.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionUpdatedFinancialTypeAndNotEquals(): void {
    $originalContribution = $this->setUpRecurringContribution(['financial_type_id' => $this->getFinancialTypeID('Member Dues')]);
    LineItem::update(FALSE)
      ->addWhere('contribution_id', '=', $originalContribution['id'])
      ->addValue('financial_type_id', $this->getFinancialTypeID('Event Fee'))
      ->execute();
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'trxn_id' => '1234',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $repeatedContribution = $this->getContribution($contribution['id']);
    $this->assertSame(100.0, $repeatedContribution['total_amount']);
    $this->assertSame($this->getFinancialTypeID('Member Dues'), $repeatedContribution['financial_type_id']);
    $this->assertEquals($this->getComparableLineItems($originalContribution['id']), $this->getComparableLineItems($contribution['id']));
  }

  /**
   * Test completing a transaction does not 'mess' with net amount (CRM-15960).
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionNetAmountOK(): void {
    $this->createLoggedInUser();
    $contributionID = $this->createPendingContribution();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
    ]);
    $contribution = $this->getContribution($contributionID);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    $this->assertSame(5.0, $contribution['fee_amount']);
    $this->assertSame(95.0, $contribution['net_amount']);
  }

  /**
   * CRM-14151 - Test completing a transaction via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionWithReceiptDateSet(): void {
    $this->swapMessageTemplateForTestTemplate();
    $mut = new CiviMailUtils($this, TRUE);
    $this->createLoggedInUser();
    $contributionID = $this->createPendingContribution(['receipt_date' => date('Y-m-d H:i:s')]);
    $this->callApiV3Success('Contribution', 'completetransaction', ['id' => $contributionID, 'trxn_date' => date('Y-m-d')]);
    $contribution = $this->getContribution($contributionID);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
    // Make sure receive_date is original date and make sure payment date is today
    $this->assertSame('2012-05-11', date('Y-m-d', strtotime($contribution['receive_date'])));
    $payment = Payment::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
    $this->assertSame(date('Y-m-d'), date('Y-m-d', strtotime($payment['trxn_date'])));
    $mut->checkMailLog([
      'Receipt - Contribution',
      'receipt_date:::' . date('Ymd'),
    ]);
    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * CRM-1960 - Test to ensure that completetransaction respects the is_email_receipt setting
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionWithEmailReceiptInput(): void {
    $contributionID = $this->createPendingContribution(['contribution_page_id' => $this->createReceiptableContributionPage()['id']]);
    // Complete the transaction overriding is_email_receipt to = FALSE
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_date' => date('2011-04-09'),
      'trxn_id' => 'kazam',
      'is_email_receipt' => 0,
    ]);
    // Check if a receipt was issued
    $this->assertNull($this->getContribution($contributionID)['receipt_date']);
  }

  /**
   * Test that $is_recur is assigned to the receipt.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionForRecurring(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->swapMessageTemplateForTestTemplate();
    $recurring = $this->setUpRecurringContribution();
    $contributionPage = $this->createReceiptableContributionPage(['is_recur' => TRUE, 'recur_frequency_unit' => ['month'], 'recur_interval' => 1]);

    $contributionID = $this->setUpForCompleteTransaction([
      'contribution_page_id' => $contributionPage['id'],
      'contribution_recur_id' => $recurring['contribution_recur_id'],
    ]);

    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_date' => date('2011-04-09'),
      'trxn_id' => 'kazam',
      'is_email_receipt' => 1,
    ]);

    $mut->checkMailLog([
      'is_recur:::1',
      'cancelSubscriptionUrl:::' . CIVICRM_UF_BASEURL,
    ]);
  }

  /**
   * CRM-19710 - Test to ensure that completetransaction respects the input for
   * is_email_receipt setting.
   *
   * If passed in it will override the default from contribution page.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionWithEmailReceiptInputTrue(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->createLoggedInUser();
    $contributionPageParams = ['is_email_receipt' => 0];
    // Create a Contribution Page with is_email_receipt = FALSE
    $contributionID = $this->createPendingContribution([
      'contribution_page_id' => $this->createQuickConfigContributionPage($contributionPageParams),
      'receipt_date' => date('Y-m-d H:i:s'),
      'amount_level' => 'amount entered',
    ]);
    // Complete the transaction overriding is_email_receipt to = TRUE.
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'is_email_receipt' => 1,
    ]);
    $mut->checkMailLog([
      'Contribution Information',
      'amount entered',
    ]);
    $mut->stop();
  }

  /**
   * A PHP error while sending the receipt does not undo the completion.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionWithReceiptError(): void {
    $contributionID = $this->createPendingContribution();
    $this->hookClass->setHook('civicrm_alterMailParams', function () {
      throw new TypeError('Ruh-roh');
    });
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'is_email_receipt' => 1,
    ]);
    $this->assertSame('Completed', $this->getContribution($contributionID)['contribution_status_id:name']);
  }

  /**
   * A PHP error while updating the membership does not undo the payment.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentWithMembershipError(): void {
    $this->createPriceSetWithPage();
    $this->setUpPendingContribution($this->ids['PriceFieldValue']['one_term_membership']);
    $this->hookClass->setHook('civicrm_pre', function ($op, $objectName) {
      if ($op === 'edit' && $objectName === 'Membership') {
        throw new TypeError('Ruh-roh');
      }
    });
    Payment::create(FALSE)
      ->addValue('contribution_id', $this->getContributionID())
      ->addValue('total_amount', 20)
      ->execute();
    $this->assertSame('Completed', $this->getContribution($this->getContributionID())['contribution_status_id:name']);
  }

  /**
   * Complete the transaction using the template with all the possible.
   */
  public function testCompleteTransactionWithTestTemplate(): void {
    $this->swapMessageTemplateForTestTemplate();
    $contributionID = $this->setUpForCompleteTransaction();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_date' => date('2011-04-09'),
      'trxn_id' => 'kazam',
    ]);
    $this->mut->checkMailLog([
      'email:::anthony_anderson@civicrm.org',
      'is_monetary:::1',
      'amount:::$100.00',
      'currency:::USD',
      'receive_date:::20120511',
      'receipt_date:::' . date('Ymd'),
      'title:::Contribution',
      'trxn_id:::kazam',
      'contactID:::' . $this->ids['Contact']['individual_0'],
      'contributionID:::' . $contributionID,
      'financialTypeId:::' . $this->getFinancialTypeID('Donation'),
      'financialTypeName:::Donation',
    ]);
    $this->mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Complete the transaction using the template with all the possible.
   */
  public function testCompleteTransactionContributionPageFromAddress(): void {
    $contributionPage = $this->createReceiptableContributionPage([
      'currency' => 'NZD',
      'goal_amount' => 50,
      'is_pay_later' => 1,
    ]);
    $contributionID = $this->setUpForCompleteTransaction(['contribution_page_id' => $contributionPage['id']]);
    $this->callApiV3Success('Contribution', 'completetransaction', ['id' => $contributionID]);
    $this->mut->checkMailLog([
      'mickey@mouse.com',
      'Mickey Mouse <',
    ]);
    $this->mut->stop();
  }

  /**
   * Test completing first transaction in a recurring series.
   *
   * The status should be set to 'in progress' and the next scheduled payment date calculated.
   *
   * @dataProvider getScheduledDateData
   *
   * @param array $dataSet
   *
   * @throws \Exception
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionSetStatusToInProgress(array $dataSet): void {
    $contributionRecurID = $this->createContributionRecur(array_merge([
      'installments' => 2,
      'amount' => 500,
      'contribution_status_id:name' => 'Pending',
      'payment_processor_id' => $this->paymentProcessorCreate(),
    ], $dataSet['data']));
    $contributionID = $this->createPendingContribution([
      'contribution_recur_id' => $contributionRecurID,
      'receive_date' => $dataSet['receive_date'],
    ]);
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'receive_date' => $dataSet['receive_date'],
    ]);
    $contributionRecur = $this->getContributionRecur($contributionRecurID);
    $this->assertSame('In Progress', $contributionRecur['contribution_status_id:name']);
    $this->assertSame($dataSet['expected'], $contributionRecur['next_sched_contribution_date']);
    $this->createCompletedContribution(['contribution_recur_id' => $contributionRecurID], 'second_installment');
    $this->assertSame('Completed', $this->getContributionRecur($contributionRecurID)['contribution_status_id:name']);
  }

  /**
   * Get dates for testing.
   *
   * @return array
   */
  public static function getScheduledDateData(): array {
    $result = [];
    $result[]['2016-08-31-1-month'] = [
      'data' => [
        'start_date' => '2016-08-31',
        'frequency_interval' => 1,
        'frequency_unit' => 'month',
      ],
      'receive_date' => '2016-08-31',
      'expected' => '2016-10-01 00:00:00',
    ];
    $result[]['2012-01-01-1-month'] = [
      'data' => [
        'start_date' => '2012-01-01',
        'frequency_interval' => 1,
        'frequency_unit' => 'month',
      ],
      'receive_date' => '2012-01-01',
      'expected' => '2012-02-01 00:00:00',
    ];
    $result[]['2012-01-01-1-month'] = [
      'data' => [
        'start_date' => '2012-01-01',
        'frequency_interval' => 1,
        'frequency_unit' => 'month',
      ],
      'receive_date' => '2012-02-29',
      'expected' => '2012-03-29 00:00:00',
    ];
    $result['receive_date_includes_time']['2012-01-01-1-month'] = [
      'data' => [
        'start_date' => '2012-01-01',
        'frequency_interval' => 1,
        'frequency_unit' => 'month',
        'next_sched_contribution_date' => '2012-02-29',
      ],
      'receive_date' => '2012-02-29 16:00:00',
      'expected' => '2012-03-29 00:00:00',
    ];
    return $result;
  }

  /**
   * Test completing a pledge with the completeTransaction api.
   *
   * Note that we are creating a logged-in user because email goes out from
   * that person.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionUpdatePledgePayment(): void {
    $this->swapMessageTemplateForTestTemplate();
    $mut = new CiviMailUtils($this, TRUE);
    $mut->clearMessages();
    $this->createLoggedInUser();
    $contributionID = $this->createPendingPledgeContribution();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_date' => '1 Feb 2013',
    ]);
    $pledge = Pledge::get(FALSE)
      ->addWhere('id', '=', $this->ids['Pledge']['default'])
      ->addSelect('status_id:name')
      ->execute()->single();
    $this->assertSame('Completed', $pledge['status_id:name']);

    $pledgePayment = PledgePayment::get(FALSE)
      ->addWhere('pledge_id', '=', $this->ids['Pledge']['default'])
      ->addSelect('status_id:name')
      ->execute()->single();
    $this->assertSame('Completed', $pledgePayment['status_id:name']);
    $mut->checkMailLog([
      'amount:::$500.00',
      // The `receive_date` should remain as it was created.
      'receive_date:::20120511',
      "receipt_date:::\n",
    ]);
    $mut->stop();
    $this->revertTemplateToReservedTemplate();
  }

  /**
   * Test repeating a pledge with the repeatTransaction api.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionWithPledgePayment(): void {
    $contributionID = $this->createPendingPledgeContribution(2);
    $contributionRecurID = $this->createTestEntity('ContributionRecur', [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'amount' => 250,
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
    ])['id'];
    Contribution::update()->setValues([
      'id' => $contributionID,
      'contribution_recur_id' => $contributionRecurID,
    ])->execute();
    $this->callApiV3Success('Contribution', 'completetransaction', [
      'id' => $contributionID,
      'trxn_date' => '1 Feb 2013',
    ]);
    $this->assertSame('In Progress', Pledge::get()
      ->addWhere('id', '=', $this->ids['Pledge']['default'])
      ->addSelect('status_id:name')->execute()->first()['status_id:name']
    );
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $contributionRecurID,
      'trxn_id' => '2013',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 250)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame('Completed', Pledge::get()
      ->addWhere('id', '=', $this->ids['Pledge']['default'])
      ->addSelect('status_id:name')->execute()->first()['status_id:name']
    );
  }

  /**
   * Test completing a transaction with an event via the API.
   *
   * Note that we are creating a logged-in user because email goes out from
   * that person
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionWithParticipantRecord(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $mut->clearMessages();
    $contactID = $this->createLoggedInUser();
    $contributionID = $this->createPendingParticipantContribution($contactID, 'Online Event Registration: Annual CiviCRM meet');
    $this->createJoinedProfile(['entity_id' => $this->ids['Event']['PaidEvent'], 'entity_table' => 'civicrm_event']);
    $this->createJoinedProfile(['entity_id' => $this->ids['Event']['PaidEvent'], 'entity_table' => 'civicrm_event', 'weight' => 2], ['name' => 'post_1', 'title' => 'title_post_2', 'frontend_title' => 'public 2']);
    $this->createJoinedProfile(['entity_id' => $this->ids['Event']['PaidEvent'], 'entity_table' => 'civicrm_event', 'weight' => 3], ['name' => 'post_2', 'title' => 'title_post_3', 'frontend_title' => 'public 3']);

    $this->callApiV3Success('Contribution', 'completetransaction', ['id' => $contributionID]);
    $this->assertSame('Online Event Registration: Annual CiviCRM meet', $this->getContribution($contributionID)['source']);
    $participant = Participant::get(FALSE)
      ->addWhere('id', '=', $this->ids['Participant']['default'])
      ->addSelect('status_id:name')
      ->execute()->single();
    $this->assertSame('Registered', $participant['status_id:name']);

    //Assert only three activities are created.
    $activityIDs = array_unique(ActivityContact::get(FALSE)
      ->addWhere('contact_id', '=', $contactID)
      ->execute()->column('activity_id'));
    $activityTypes = Activity::get(FALSE)
      ->addWhere('id', 'IN', $activityIDs)
      ->addSelect('activity_type_id:name')
      ->execute()->column('activity_type_id:name');

    $this->assertCount(3, $activityTypes);
    $activityNames = array_count_values($activityTypes);
    // record two activities before and after completing payment for Event registration
    $this->assertSame(2, $activityNames['Event Registration']);
    // update the original 'Contribution' activity created after completing payment
    $this->assertSame(1, $activityNames['Contribution']);

    $mut->checkMailLog([
      'Annual CiviCRM meet',
      'Event',
      'This is a confirmation that your registration has been received and your status has been updated to Registered.',
      'First Name',
      'Logged In',
      'Public title',
      'public 2',
      'public 3',
    ], ['Back end title', 'title_post_2', 'title_post_3']);
    $mut->stop();
  }

  /**
   * Test membership is renewed when transaction completed.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionMembershipPriceSet(): void {
    $this->createPriceSetWithPage();
    $this->createInitialPaidMembership();
    $membership = $this->getMembership($this->getMembershipID());
    $this->assertSame('Grace', $membership['status_id:name']);
    $this->assertSame(date('Y-m-d', strtotime('yesterday')), $membership['end_date']);

    $this->createSubsequentPendingMembership();
    Payment::create(FALSE)
      ->addValue('contribution_id', $this->getContributionID('second'))
      ->addValue('total_amount', 20)
      ->execute();
    $membership = $this->getMembership($this->getMembershipID());
    // In a leap year, yesterday on Mar 1 is Feb 29, so adding 2 years makes it Mar 1 again
    $adjustmentForLeapYear = ((new \IntlGregorianCalendar())->isLeapYear(date('Y')) && (date('md') === '0301')) ? ' + 1 day' : '';
    $this->assertSame(date('Y-m-d', strtotime('yesterday + 2 year' . $adjustmentForLeapYear)), $membership['end_date']);
    $this->assertCount(3, MembershipLog::get(FALSE)
      ->addWhere('membership_id', '=', $this->getMembershipID())
      ->execute());
    //Assert activities are created.
    $activityNames = (array) ActivityContact::get(FALSE)
      ->addWhere('contact_id', '=', $membership['contact_id'])
      ->addSelect('activity_id.activity_type_id:name')->execute()->indexBy('activity_id.activity_type_id:name');
    $this->assertArrayHasKey('Contribution', $activityNames);
    $this->assertArrayHasKey('Membership Signup', $activityNames);
    $this->assertArrayHasKey('Change Membership Status', $activityNames);
  }

  /**
   * Test if renewal activity is created after changing Pending contribution to
   * Completed via offline
   *
   * @throws \CRM_Core_Exception
   */
  public function testPendingToCompleteContribution(): void {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    $this->createPriceSetWithPage();
    $this->setUpPendingContribution($this->ids['PriceFieldValue']['one_term_membership'], 'new');
    // Case 1: Assert that Membership Signup Activity is created on Pending to Completed Contribution via backoffice
    $this->assertCount(1, $this->getActivities('Membership Signup', $this->getMembershipID(), 'Scheduled'));
    $submittedValues = [
      'total_amount' => 20,
      'net_amount' => 20,
      'fee_amount' => 0,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'contact_id' => $this->ids['Contact']['individual_0'],
      'contribution_status_id' => 1,
      'billing_middle_name' => '',
      'billing_last_name' => 'Adams',
      "billing_street_address-$billingLocationTypeID" => '790L Lincoln St S',
      "billing_city-$billingLocationTypeID" => 'Mary knoll',
      "billing_state_province_id-$billingLocationTypeID" => 1031,
      "billing_postal_code-$billingLocationTypeID" => 10545,
      "billing_country_id-$billingLocationTypeID" => 1228,
      'frequency_interval' => 1,
      'frequency_unit' => 'month',
      'installments' => '',
      'hidden_AdditionalDetail' => 1,
      'hidden_Premium' => 1,
      'from_email_address' => '"civi45" <civi45@civicrm.com>',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'currency' => 'USD',
      'contribution_page_id' => $this->ids['ContributionPage']['default'],
      'source' => 'Membership Signup and Renewal',
    ];
    // Change pending contribution status to 'Completed'.
    $form = $this->getTestForm('CRM_Contribute_Form_Contribution', $submittedValues, [
      'id' => $this->getContributionID(),
      'action' => 'update',
    ]);
    $form->processForm();

    // Case 2: After successful payment for Pending backoffice there are three activities created
    //  2.a Update status of existing Scheduled Membership Signup (created in step 1) to Completed
    $this->assertCount(1, $this->getActivities('Membership Signup', $this->getMembershipID(), 'Completed'));
    // 2.b Contribution activity created to record successful payment
    $this->assertCount(1, $this->getActivities('Contribution', $this->getContributionID(), 'Completed'));

    // 2.c 'Change membership type' activity created to record Membership status change from Grace to Current
    $activities = $this->getActivities('Change Membership Status', $this->getMembershipID(), 'Completed');
    $this->assertCount(1, $activities);
    $this->assertSame('Status changed from Pending to New', $activities[0]['subject']);
    $membershipLogStatuses = MembershipLog::get(FALSE)
      ->addSelect('status_id.name')
      ->addOrderBy('id')
      ->execute()->column('status_id.name');
    $this->assertSame('Pending', $membershipLogStatuses[0]);
    $this->assertSame('New', $membershipLogStatuses[1]);
    //Create another pending contribution for renewal
    $this->setUpPendingContribution($this->ids['PriceFieldValue']['one_term_membership'], 'second', $this->getMembershipID());

    //Update it to Failed.
    $submittedValues['contribution_status_id'] = 4;
    $form = $this->getTestForm('CRM_Contribute_Form_Contribution', $submittedValues, [
      'id' => $this->getContributionID('second'),
      'action' => 'update',
    ]);
    $form->processForm();
    //Existing membership should not get updated to 'Expired'.
    $this->assertNotSame('Expired', $this->getMembership($this->getMembershipID())['status_id:name']);
  }

  /**
   * Get the activities of a type for a source record.
   *
   * @param string $activityType
   * @param int $sourceRecordID
   * @param string $status
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getActivities(string $activityType, int $sourceRecordID, string $status): array {
    return (array) Activity::get(FALSE)
      ->addWhere('activity_type_id:name', '=', $activityType)
      ->addWhere('source_record_id', '=', $sourceRecordID)
      ->addWhere('status_id:name', '=', $status)
      ->addSelect('subject')
      ->execute();
  }

  /**
   * Test membership is renewed for 2 terms when transaction completed based on the line item having 2 terms as qty.
   *
   * Also check that altering the qty for the most recent contribution results in repeattransaction picking it up.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCompleteTransactionMembershipPriceSetTwoTerms(): void {
    $this->createPriceSetWithPage();
    $this->createInitialPaidMembership();
    $this->createSubsequentPendingMembership();

    Payment::create(FALSE)
      ->addValue('contribution_id', $this->getContributionID('second'))
      ->addValue('total_amount', 20)
      ->execute();

    $membership = $this->getMembership($this->getMembershipID());
    // In a leap year, yesterday on Mar 1 is Feb 29, so adding 2 years makes it Mar 1 again
    $adjustmentForLeapYear = ((new \IntlGregorianCalendar())->isLeapYear(date('Y')) && (date('md') === '0301')) ? ' + 1 day' : '';
    $this->assertSame(date('Y-m-d', strtotime('yesterday + 2 years' . $adjustmentForLeapYear)), $membership['end_date']);

    $contributionRecurID = $this->createTestEntity('ContributionRecur', [
      'contact_id' => $membership['contact_id'],
      'payment_processor_id' => $this->paymentProcessorAuthorizeNetCreate(),
      'amount' => 20,
      'frequency_interval' => 1,
    ])['id'];
    Contribution::update(FALSE)
      ->addWhere('id', '=', $this->getContributionID())
      ->addValue('contribution_recur_id', $contributionRecurID)
      ->execute();
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', ['contribution_recur_id' => $contributionRecurID]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 20)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame(date('Y-m-d', strtotime('yesterday + 4 years' . $adjustmentForLeapYear)), $this->getMembership($this->getMembershipID())['end_date']);

    // Update the most recent contribution to have a qty of 1 in its line item and then repeat, expecting just 1 year to be added.
    $contribution = Contribution::get()->setOrderBy(['id' => 'DESC'])->setSelect(['id'])->execute()->first();
    LineItem::update(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->addValue('membership_num_terms', 1)
      ->execute();

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', ['contribution_recur_id' => $contributionRecurID]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 20)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame(date('Y-m-d', strtotime('yesterday + 5 years' . $adjustmentForLeapYear)), $this->getMembership($this->getMembershipID())['end_date']);
  }

  /**
   * Set up a pending membership order with a specific price field value.
   *
   * @param int $priceFieldValueID
   * @param string $key
   * @param int|null $membershipID
   *   An existing membership to renew. If not set a new membership is created.
   *
   * @throws \CRM_Core_Exception
   */
  public function setUpPendingContribution(int $priceFieldValueID, string $key = 'first', ?int $membershipID = NULL): void {
    $contactID = $this->ids['Contact']['individual_0'];
    $lineItem = [
      'price_field_id' => $this->ids['PriceField']['default'],
      'price_field_value_id' => $priceFieldValueID,
      'qty' => 1,
      'entity_table' => 'civicrm_membership',
      'unit_price' => 20,
      'line_total' => 20,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
    ];
    if ($membershipID) {
      $lineItem['entity_id'] = $membershipID;
    }
    else {
      $lineItem['entity_id.contact_id'] = $contactID;
      $lineItem['entity_id.membership_type_id'] = $this->ids['MembershipType']['special'];
    }
    if ($key === 'first') {
      // If we want these after the initial we will set them.
      $lineItem['entity_id.start_date'] = 'yesterday - 1 year';
      $lineItem['entity_id.end_date'] = 'yesterday';
      $lineItem['entity_id.join_date'] = 'yesterday - 1 year';
    }
    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $contactID,
        'receive_date' => date('Y-m-d'),
        'financial_type_id' => $this->getFinancialTypeID('Donation'),
        'payment_instrument_id:name' => 'Credit Card',
        'non_deductible_amount' => 10,
        'source' => 'SSF',
        'contribution_page_id' => $this->ids['ContributionPage']['default'],
      ])
      ->addLineItem($lineItem)
      ->execute()->single()['id'];

    $this->ids['Contribution'][$key] = $contributionID;
    $this->ids['Membership']['default'] = $this->getContributionLineItem($contributionID)['entity_id'];
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMail(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'receive_date' => '2012-05-11',
        'financial_type_id:name' => 'Donation',
        'source' => 'SSF',
        'address_id' => $this->createTestEntity('Address', [
          'name' => 'bob',
          'contact_id' => $this->ids['Contact']['individual_0'],
          'street_address' => 'blah',
          'location_type_id:name' => 'Billing',
        ])['id'],
      ])
      ->addLineItem(['line_total' => 100])
      ->execute()->single()['id'];
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contributionID)
      ->addValue('total_amount', 5)
      ->execute();
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $contributionID,
      'receipt_from_email' => 'api@civicrm.org',
    ]);
    $mut->checkMailLog([
      '$100.00',
      'Contribution Information',
    ], [
      'Event',
    ]);

    $this->checkCreditCardDetails($mut, $contributionID);
    $mut->stop();
    $tplVars = CRM_Core_Smarty::singleton()->getTemplateVars();
    $this->assertSame('USD', $tplVars['currency']);
  }

  /**
   * Test sending a mail via the API.
   * This simulates webform_civicrm using pay later contribution page
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendConfirmationPayLater(): void {
    $mut = new CiviMailUtils($this, TRUE);
    // Create contribution page
    $pageParams = [
      'title' => 'Webform Contributions',
      'is_confirm_enabled' => 1,
      'is_pay_later' => 1,
      'pay_later_text' => 'I will send payment by cheque',
      'pay_later_receipt' => 'Send your cheque payable to "CiviCRM LLC" to the office',
    ];
    $contributionPage = $this->contributionPageCreate($pageParams);

    // Create pay later contribution
    $contribution = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Donation',
        'is_pay_later' => TRUE,
        'contribution_page_id' => $contributionPage['id'],
      ])
      ->addLineItem([
        'entity_table' => 'civicrm_contribution',
        'label' => 'My line item label',
        'qty' => 1,
        'unit_price' => 10,
        'line_total' => 10,
      ])
      ->execute()->single();

    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $contribution['id'],
      'receipt_from_email' => 'api@civicrm.org',
    ]);

    // Retrieve mail & check it has the pay_later_receipt info
    $mut->getMostRecentEmail();
    $mut->checkMailLog(['10', $pageParams['pay_later_receipt']], [
      'Event',
    ]);
    $this->checkReceiptDetails($mut, $contributionPage['id'], $contribution['id'], $pageParams);
    $mut->stop();
  }

  /**
   * Check credit card details in sent mail via API
   *
   * @param CiviMailUtils $mut
   * @param int $contributionID Contribution ID
   */
  public function checkCreditCardDetails(CiviMailUtils $mut, int $contributionID): void {
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $contributionID,
      'receipt_from_email' => 'api@civicrm.org',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
      'receipt_update' => 1,
    ]);
    $mut->checkMailLog([
      // billing header
      'Billing Address',
      // billing name
      'anthony_anderson@civicrm.org',
    ], [
      'Event',
    ]);
  }

  /**
   * Check receipt details in sent mail via API
   *
   * @param CiviMailUtils $mut
   * @param int $pageID Page ID
   * @param int $contributionID Contribution ID
   * @param array $pageParams
   *
   * @throws \CRM_Core_Exception
   */
  public function checkReceiptDetails(CiviMailUtils $mut, int $pageID, int $contributionID, array $pageParams): void {
    $pageReceipt = [
      'receipt_from_name' => 'Page FromName',
      'receipt_from_email' => 'page_from@email.com',
      'cc_receipt' => 'page_cc@email.com',
      'receipt_text' => 'Page Receipt Text',
      'pay_later_receipt' => $pageParams['pay_later_receipt'],
    ];
    $customReceipt = [
      'receipt_from_name' => 'Custom FromName',
      'receipt_from_email' => 'custom_from@email.com',
      'cc_receipt' => 'custom_cc@email.com',
      'receipt_text' => 'Test Custom Receipt Text',
      'pay_later_receipt' => 'Mail your check to test@example.com within 3 business days.',
    ];
    ContributionPage::update(FALSE)
      ->addWhere('id', '=', $pageID)
      ->setValues(['is_email_receipt' => TRUE] + $pageReceipt)
      ->execute();

    $this->callApiV3Success('Contribution', 'sendconfirmation', array_merge([
      'id' => $contributionID,
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
    ], $customReceipt));

    //Verify if custom receipt details are present in email.
    //Page receipt details shouldn't be included.
    $mut->checkMailLog(array_values($customReceipt), array_values($pageReceipt));
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailEvent(): void {
    $mailUtil = new CiviMailUtils($this, TRUE);
    $contributionID = $this->createParticipantOrder($this->ids['Contact']['individual_0'], 'Online Event Registration: API Testing', 'Registered');
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contributionID)
      ->addValue('total_amount', 100)
      ->execute();
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $contributionID,
      'receipt_from_email' => 'api@civicrm.org',
    ]);

    $mailUtil->checkMailLog([
      'Annual CiviCRM meet',
      'Event',
      'To: "Mr. Anthony Anderson II" <anthony_anderson@civicrm.org>',
    ]);
    $mailUtil->stop();
  }

  /**
   * Create a pending contribution & linked pending pledge record.
   *
   * @param int $installments
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  public function createPendingPledgeContribution(int $installments = 1): int {
    $pledgeID = $this->pledgeCreate(['contact_id' => $this->ids['Contact']['individual_0'], 'installments' => $installments, 'amount' => 500]);
    $contributionID = $this->createPendingContribution(['total_amount' => (500 / $installments)]);
    PledgePayment::update(FALSE)
      ->addWhere('id', '=', PledgePayment::get(FALSE)
        ->addWhere('pledge_id', '=', $pledgeID)
        ->addOrderBy('id')
        ->setLimit(1)
        ->execute()->single()['id'])
      ->setValues([
        'contribution_id' => $contributionID,
        'status_id:name' => 'Pending',
        'scheduled_amount' => (500 / $installments),
      ])
      ->execute();
    return $contributionID;
  }

  /**
   * Create a pending contribution & linked pending participant record (along
   * with an event).
   *
   * @param int $contactID
   * @param string $source
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  public function createPendingParticipantContribution(int $contactID, string $source): int {
    return $this->createParticipantOrder($contactID, $source, 'Pending from incomplete transaction');
  }

  /**
   * Create an order for a participant in a paid event with confirmation emails.
   *
   * @param int $contactID
   * @param string $source
   * @param string $participantStatus
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  private function createParticipantOrder(int $contactID, string $source, string $participantStatus): int {
    $this->eventCreatePaid(['is_email_confirm' => 1, 'confirm_from_email' => 'test@civicrm.org', 'confirm_email_text' => '']);
    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $contactID,
        'receive_date' => '2012-05-11',
        'financial_type_id:name' => 'Event Fee',
        'source' => $source,
      ])
      ->addLineItem([
        'price_field_id' => $this->ids['PriceField']['PaidEvent'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student'],
        'entity_table' => 'civicrm_participant',
        'entity_id.event_id' => $this->getEventID('PaidEvent'),
        'entity_id.contact_id' => $contactID,
        'entity_id.role_id' => 1,
        'entity_id.status_id:name' => $participantStatus,
      ])
      ->execute()->single()['id'];
    $this->ids['Participant']['default'] = $this->getContributionLineItem($contributionID)['entity_id'];
    return $contributionID;
  }

  /**
   * Get financial transaction amount.
   *
   * @param int $contId
   *
   * @return null|string
   * @throws \CRM_Core_Exception
   */
  public function _getFinancialTrxnAmount(int $contId): ?string {
    $query = "SELECT
     SUM( ft.total_amount ) AS total
     FROM civicrm_financial_trxn AS ft
     LEFT JOIN civicrm_entity_financial_trxn AS ceft ON ft.id = ceft.financial_trxn_id
     WHERE ceft.entity_table = 'civicrm_contribution'
     AND ceft.entity_id = {$contId}";

    return CRM_Core_DAO::singleValueQuery($query);
  }

  /**
   * @param int $contributionID
   *
   * @return null|string
   * @throws \CRM_Core_Exception
   */
  public function _getFinancialItemAmount(int $contributionID): ?string {
    $lineItem = (int) LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->first()['id'];
    $query = "SELECT
     SUM(amount)
     FROM civicrm_financial_item
     WHERE entity_table = 'civicrm_line_item'
     AND entity_id = {$lineItem}";
    return CRM_Core_DAO::singleValueQuery($query);
  }

  /**
   * Check correct financial transaction entries were created for the change in
   * payment instrument.
   *
   * @param int $contributionID
   * @param int $originalInstrumentID
   * @param int $newInstrumentID
   * @param int $amount
   *
   * @throws \CRM_Core_Exception
   */
  public function checkFinancialTrxnPaymentInstrumentChange(int $contributionID, int $originalInstrumentID, int $newInstrumentID, int $amount = 100): void {

    $entityFinancialTrxns = $this->getFinancialTransactionsForContribution($contributionID);

    $originalTrxnParams = [
      'to_financial_account_id' => CRM_Financial_BAO_EntityFinancialAccount::getInstrumentFinancialAccount($originalInstrumentID),
      'payment_instrument_id' => $originalInstrumentID,
      'amount' => $amount,
      'status_id' => 1,
    ];

    $reversalTrxnParams = [
      'to_financial_account_id' => CRM_Financial_BAO_EntityFinancialAccount::getInstrumentFinancialAccount($originalInstrumentID),
      'payment_instrument_id' => $originalInstrumentID,
      'amount' => -$amount,
      'status_id' => 1,
    ];

    $newTrxnParams = [
      'to_financial_account_id' => CRM_Financial_BAO_EntityFinancialAccount::getInstrumentFinancialAccount($newInstrumentID),
      'payment_instrument_id' => $newInstrumentID,
      'amount' => $amount,
      'status_id' => 1,
    ];

    foreach ([$originalTrxnParams, $reversalTrxnParams, $newTrxnParams] as $index => $transaction) {
      $entityFinancialTrxn = $entityFinancialTrxns[$index];
      $this->assertEquals($entityFinancialTrxn['amount'], $transaction['amount']);

      $financialTrxn = FinancialTrxn::get(FALSE)
        ->addWhere('id', '=', $entityFinancialTrxn['financial_trxn_id'])
        ->execute()->single();
      $this->assertEquals($transaction['status_id'], $financialTrxn['status_id']);
      $this->assertEquals($transaction['amount'], $financialTrxn['total_amount']);
      $this->assertEquals($transaction['amount'], $financialTrxn['net_amount']);
      $this->assertSame(0.0, $financialTrxn['fee_amount']);
      $this->assertEquals($transaction['payment_instrument_id'], $financialTrxn['payment_instrument_id']);
      $this->assertEquals($transaction['to_financial_account_id'], $financialTrxn['to_financial_account_id']);

      // Generic checks.
      $this->assertTrue($financialTrxn['is_payment']);
      $this->assertSame('USD', $financialTrxn['currency']);
      $this->assertEquals(date('Y-m-d'), date('Y-m-d', strtotime($financialTrxn['trxn_date'])));
    }
  }

  /**
   * Check financial transaction.
   *
   * @param array $contribution
   * @param string $context
   * @param int|null $instrumentId
   * @param array $extraParams
   *
   * @todo break this down into sensible functions - most calls to it only use a few lines out of the big if.
   *
   * @throws \CRM_Core_Exception
   */
  public function _checkFinancialTrxn(array $contribution, string $context, ?int $instrumentId = NULL, array $extraParams = []): void {
    $financialTrxns = $this->getFinancialTransactionsForContribution($contribution['id']);
    $trxn = array_pop($financialTrxns);

    $params = ['id' => $trxn['financial_trxn_id']];
    if ($context === 'refund') {
      $compareParams = [
        'to_financial_account_id' => $this->getFinancialAccountID('Deposit Bank Account'),
        'total_amount' => -100,
        'status_id' => 7,
        'trxn_date' => '2015-01-01 09:00:00',
        'trxn_id' => 'the refund',
      ];
      $this->assertDBCompareValues('CRM_Financial_DAO_FinancialTrxn', ['id' => $trxn['financial_trxn_id']], array_merge($compareParams, $extraParams));
    }
    elseif ($context === 'cancelPending') {
      $compareParams = [
        'to_financial_account_id' => $this->getFinancialAccountID('Accounts Receivable'),
        'total_amount' => -100,
        'status_id' => 3,
      ];
      $this->assertDBCompareValues('CRM_Financial_DAO_FinancialTrxn', ['id' => $trxn['financial_trxn_id']], array_merge($compareParams, $extraParams));
    }
    elseif ($context === 'changeFinancial' || $context === 'paymentInstrument') {
      // @todo checkFinancialTrxnPaymentInstrumentChange instead for paymentInstrument.
      // It does the same thing with greater readability.
      // @todo remove handling for

      $entityParams = [
        'entity_id' => $contribution['id'],
        'entity_table' => 'civicrm_contribution',
        'amount' => -100,
      ];
      $trxn = $this->getEntityFinancialTrxns($entityParams)[0];
      $trxnParams1 = [
        'id' => $trxn['financial_trxn_id'],
      ];
      if (empty($extraParams)) {
        $compareParams = [
          'total_amount' => -100,
          'status_id' => 1,
        ];
      }
      elseif ($context !== 'changeFinancial') {
        $compareParams = [
          'total_amount' => 100,
          'status_id' => 1,
        ];
      }
      if ($context === 'paymentInstrument') {
        $compareParams['to_financial_account_id'] = CRM_Financial_BAO_EntityFinancialAccount::getInstrumentFinancialAccount($instrumentId);
        $compareParams['payment_instrument_id'] = $instrumentId;
      }
      else {
        $compareParams['to_financial_account_id'] = $this->getFinancialAccountID('Payment Processor Account');
      }
      $this->assertDBCompareValues('CRM_Financial_DAO_FinancialTrxn', $trxnParams1, array_merge($compareParams, $extraParams));
      $compareParams['total_amount'] = 100;
      // Reverse the extra params now that we will be checking the new positive transaction.
      if ($context === 'changeFinancial' && !empty($extraParams)) {
        foreach ($extraParams as $param => $value) {
          $extraParams[$param] = 0 - $value;
        }
      }
      $this->assertDBCompareValues('CRM_Financial_DAO_FinancialTrxn', $params, array_merge($compareParams, $extraParams));
    }

  }

  /**
   * Add a 'Test Card' payment instrument, with an asset account.
   *
   * @return int
   *   The option value of the payment instrument.
   *
   * @throws \CRM_Core_Exception
   */
  private function addPaymentInstrument(): int {
    $optionValue = $this->createTestEntity('OptionValue', [
      'option_group_id:name' => 'payment_instrument',
      'label' => 'Test Card',
      'name' => 'Test Card',
      'value' => '6',
      'weight' => 6,
      'is_active' => TRUE,
    ], 'test_card');
    $this->createTestEntity('EntityFinancialAccount', [
      'entity_table' => 'civicrm_option_value',
      'entity_id' => $optionValue['id'],
      'account_relationship:name' => 'Asset Account is',
      'financial_account_id' => $this->getFinancialAccountID('Accounts Receivable'),
    ], 'test_card');
    return (int) $optionValue['value'];
  }

  /**
   * Create a recurring contribution as a fixture.
   *
   * @param array $values
   * @param string $identifier
   *
   * @return int
   */
  private function createContributionRecur(array $values = [], string $identifier = 'default'): int {
    return $this->createTestEntity('ContributionRecur', array_merge([
      'contact_id' => $this->ids['Contact']['individual_0'],
      'installments' => 12,
      'frequency_interval' => 1,
      'amount' => 100,
      'contribution_status_id:name' => 'Completed',
      'start_date' => '2012-01-01 00:00:00',
      'currency' => 'USD',
      'frequency_unit' => 'month',
      'payment_processor_id' => $this->ids['PaymentProcessor']['dummy'],
    ], $values), $identifier)['id'];
  }

  /**
   * Create a completed contribution as a fixture.
   *
   * @param array $values
   * @param string $identifier
   *
   * @return int
   */
  private function createCompletedContribution(array $values = [], string $identifier = 'default'): int {
    return $this->createPendingContribution(array_merge(['contribution_status_id:name' => 'Completed'], $values), $identifier);
  }

  /**
   * Set up the basic recurring contribution for tests.
   *
   * @param array $recurValues
   *   Values for the recurring contribution.
   * @param array $contributionValues
   *   Values for the contribution, beyond the defaults.
   * @param array $lineItems
   *   Line items for the contribution - defaults to a single 100 line item.
   *
   * @return array
   *   The id and contribution_recur_id of the paid contribution.
   *
   * @throws \CRM_Core_Exception
   */
  protected function setUpRecurringContribution(array $recurValues = [], array $contributionValues = [], array $lineItems = [['line_total' => 100]]): array {
    $contributionRecurID = $this->createContributionRecur($recurValues);
    $order = Order::create(FALSE)
      ->setContributionValues(array_merge([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'receive_date' => '2012-05-11',
        'financial_type_id' => $this->getFinancialTypeID('Donation'),
        'source' => 'SSF',
      ], $contributionValues, ['contribution_recur_id' => $contributionRecurID]))
      ->setLineItems($lineItems)
      ->execute()->single();
    Payment::create(FALSE)
      ->addValue('contribution_id', $order['id'])
      ->addValue('total_amount', $order['total_amount'])
      ->execute();
    return ['id' => $order['id'], 'contribution_recur_id' => $contributionRecurID];
  }

  /**
   * Set up a basic auto-renew membership for tests.
   *
   * @return array
   *   The paid contribution (id and contribution_recur_id) and the membership.
   *
   * @throws \CRM_Core_Exception
   */
  protected function setUpAutoRenewMembership(): array {
    $contactID = $this->individualCreate([
      'first_name' => 'Testy',
      'last_name' => 'McTesterson',
      'email_primary.email' => 'tmctesterson@example.com',
    ], 'auto_renew');
    $membershipTypeID = $this->createTestEntity('MembershipType', [
      'member_of_contact_id' => CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
      'duration_unit' => 'month',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'name' => 'Standard Member',
      'minimum_fee' => 100,
    ], 'standard')['id'];
    $contributionRecurID = $this->createContributionRecur(['contact_id' => $contactID]);

    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $contactID,
        'receive_date' => '2012-05-11',
        'financial_type_id:name' => 'Member Dues',
        'source' => 'SSF',
        'invoice_id' => '2345',
        'contribution_recur_id' => $contributionRecurID,
      ])
      ->addLineItem([
        'entity_table' => 'civicrm_membership',
        'membership_type_id' => $membershipTypeID,
        'financial_type_id:name' => 'Member Dues',
        'line_total' => 100,
        'membership_num_terms' => 1,
        'entity_id.contact_id' => $contactID,
        'entity_id.membership_type_id' => $membershipTypeID,
        'entity_id.contribution_recur_id' => $contributionRecurID,
        // Otherwise the join date is taken from the 2012 receive date.
        'entity_id.join_date' => date('Y-m-d'),
      ])
      ->execute()->single()['id'];
    Payment::create(FALSE)
      ->addValue('contribution_id', $contributionID)
      ->addValue('total_amount', 100)
      ->addValue('payment_instrument_id:name', 'Credit Card')
      ->execute();
    $lineItem = $this->getContributionLineItem($contributionID);
    $this->assertSame('civicrm_membership', $lineItem['entity_table']);
    $this->assertCount(1, $this->getMembershipContributions($lineItem['entity_id']));

    return [
      ['id' => $contributionID, 'contribution_recur_id' => $contributionRecurID],
      $this->getMembership($lineItem['entity_id']),
    ];
  }

  /**
   * Set up a repeat transaction.
   *
   * @param array $recurValues
   * @param string $flag
   *   'single' for a single line item, 'multiple' for two price set line items.
   * @param array $contributionValues
   * @param float $amount
   *   The line total for a single line item.
   *
   * @return array
   *   The id, contribution_recur_id and payment_processor_id of the paid contribution.
   *
   * @throws \CRM_Core_Exception
   */
  protected function setUpRepeatTransaction(array $recurValues, string $flag, array $contributionValues = [], float $amount = 100): array {
    $paymentProcessorID = $this->paymentProcessorCreate();
    $contributionRecurID = $this->createContributionRecur(array_merge([
      'amount' => 500,
      'payment_processor_id' => $paymentProcessorID,
    ], $recurValues));

    if ($flag === 'multiple') {
      // CRM-19309 create a contribution + also add in line_items (plural):
      $this->createContributionWithTwoLineItemsAgainstPriceSet([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'contribution_recur_id' => $contributionRecurID,
      ]);
      $contributionID = Contribution::get(FALSE)
        ->addWhere('contribution_recur_id', '=', $contributionRecurID)
        ->execute()->single()['id'];
    }
    else {
      $order = Order::create(FALSE)
        ->setContributionValues(array_merge([
          'contact_id' => $this->ids['Contact']['individual_0'],
          'receive_date' => '2012-05-11',
          'financial_type_id' => $this->getFinancialTypeID('Donation'),
          'source' => 'SSF',
          'contribution_recur_id' => $contributionRecurID,
        ], $contributionValues))
        ->addLineItem(['line_total' => $amount])
        ->execute()->single();
      $contributionID = $order['id'];
      // Note the saved contribution amount will include tax.
      Payment::create(FALSE)
        ->addValue('contribution_id', $contributionID)
        ->addValue('total_amount', $order['total_amount'])
        ->execute();
    }
    return [
      'id' => $contributionID,
      'contribution_recur_id' => $contributionRecurID,
      'payment_processor_id' => $paymentProcessorID,
    ];
  }

  /**
   * Common set up routine.
   *
   * @param array $values
   *   Contribution values, beyond the defaults.
   *
   * @return int
   *   The pending contribution ID.
   */
  protected function setUpForCompleteTransaction(array $values = []): int {
    $this->mut = new CiviMailUtils($this, TRUE);
    $this->createLoggedInUser();
    return $this->createPendingContribution(array_merge(['receipt_date' => date('Y-m-d H:i:s')], $values));
  }

  /**
   * Test repeat contribution uses the Payment Processor's payment_instrument setting.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionWithNonCreditCardDefault(): void {
    $contribution1 = $this->createCompletedContribution([
      'contribution_recur_id' => $this->createContributionRecur(),
      'payment_instrument_id:name' => 'Debit Card',
    ]);
    $contribution2 = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'trxn_id' => 'blah',
      'original_contribution_id' => $contribution1,
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution2['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution2['values'][$contribution2['id']]['receive_date'])
      ->execute();
    $this->assertSame('Debit Card', CRM_Contribute_PseudoConstant::getLabel('CRM_Contribute_BAO_Contribution', 'payment_instrument_id', $contribution2['values'][$contribution2['id']]['payment_instrument_id']));
  }

  /**
   * CRM-20008 Tests repeattransaction creates pending membership.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionMembershipCreatePendingContribution(): void {
    [$originalContribution, $membership] = $this->setUpAutoRenewMembership();
    $this->expireMembership($membership['id']);
    $repeatedContribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $originalContribution['contribution_recur_id'],
      'contribution_status_id' => 'Pending',
      'trxn_id' => '1234',
    ]);

    // Let's see if the membership payments got created while we're at it.
    $this->assertCount(2, $this->getMembershipContributions($membership['id']));

    $this->assertSame('Expired', $this->getMembership($membership['id'])['status_id:name']);
    $this->callApiV3Success('Contribution', 'completetransaction', ['id' => $repeatedContribution['id']]);
    $membership = $this->getMembership($membership['id']);
    $this->assertSame('New', $membership['status_id:name']);
    $this->assertSame(date('Y-m-d', strtotime('yesterday + 1 month')), $membership['end_date']);
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailWithAPISetFromDetails(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $this->createCompletedContribution(),
      'receipt_from_email' => 'api@civicrm.org',
      'receipt_from_name' => 'CiviCRM LLC',
    ]);
    $mut->checkMailLog([
      'From: CiviCRM LLC <api@civicrm.org>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Test Sending a mail via the API when contribution is In Progress
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailInProgressContributionWithAPISetFromDetails(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $this->createCompletedContribution(['contribution_status_id:name' => 'In Progress']),
      'receipt_from_email' => 'api@civicrm.org',
      'receipt_from_name' => 'CiviCRM LLC',
    ]);
    $mut->checkMailLog([
      'From: CiviCRM LLC <api@civicrm.org>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailWithNoFromSetFallToDomain(): void {
    $this->createLoggedInUser();
    $mut = new CiviMailUtils($this, TRUE);
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $this->createCompletedContribution(),
    ]);
    [$fromName, $fromEmail] = CRM_Core_BAO_Domain::getNameAndEmail();
    $mut->checkMailLog([
      'From: ' . $fromName . ' <' . $fromEmail . '>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Test custom receipt_text for a membership with Contribution.sendconfirmation
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendconfirmationWithMembershipReceiptText(): void {
    // Ideally we would start spooling lower down because the initial creation
    // will also generate an email that might be misleading, but if we do that
    // then it silently fails to send either email for some reason.
    $mut = new CiviMailUtils($this, TRUE);
    $this->createPriceSetWithPage();
    $this->createInitialPaidMembership();
    // ignore first email
    $mut->clearMessages();
    $this->callApiV3Success('Contribution', 'sendconfirmation', [
      'id' => $this->getContributionID(),
      'receipt_from_email' => 'fromemail@fromemail.com',
      'receipt_from_name' => 'from-email-name',
      'receipt_text' => 'This is the custom receipt text.',
    ]);
    $mut->checkMailLog([
      'fromemail@fromemail.com',
      'This is the custom receipt text.',
    ]);
    $mut->stop();
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailWithRepeatTransactionAPIFailToDomain(): void {
    $this->createLoggedInUser();
    $mut = new CiviMailUtils($this, TRUE);
    $contribution = $this->setUpRepeatTransaction([], 'single');
    $contribution2 = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'trxn_id' => '7890',
      'original_contribution_id' => $contribution['id'],
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution2['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution2['values'][$contribution2['id']]['receive_date'])
      ->execute();

    [$fromName, $fromEmail] = CRM_Core_BAO_Domain::getNameAndEmail();
    $mut->checkMailLog([
      'From: ' . $fromName . ' <' . $fromEmail . '>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailWithRepeatTransactionAPIFallToContributionPage(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $contributionPage = $this->contributionPageCreate(['receipt_from_name' => 'CiviCRM LLC', 'receipt_from_email' => 'contributionpage@civicrm.org', 'is_email_receipt' => 1]);
    $originalContributionID = $this->createCompletedContribution([
      'contribution_recur_id' => $this->createContributionRecur([
        'amount' => 500,
        'payment_processor_id' => $this->paymentProcessorCreate(),
      ]),
      'contribution_page_id' => $contributionPage['id'],
    ]);
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'trxn_id' => '5678',
      'original_contribution_id' => $originalContributionID,
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(TRUE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $mut->checkMailLog([
      'From: CiviCRM LLC <contributionpage@civicrm.org>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Test sending a mail via the API.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendMailWithRepeatTransactionAPIFallToSystemFromNoDefaultFrom(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $originalContribution = $this->setUpRepeatTransaction([], 'single');
    $this->ids['SiteEmailAddress']['default'] = SiteEmailAddress::get(FALSE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->addWhere('is_default', '=', TRUE)
      ->execute()->single()['id'];
    SiteEmailAddress::update(FALSE)
      ->addWhere('id', '=', $this->ids['SiteEmailAddress']['default'])
      ->addValue('is_default', FALSE)
      ->execute();
    $domain = Domain::get(FALSE)
      ->addWhere('id', '=', CRM_Core_Config::domainID())
      ->addSelect('name', 'contact_id.email_primary.email')
      ->execute()->single();
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'trxn_id' => '4567',
      'original_contribution_id' => $originalContribution['id'],
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(TRUE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $mut->checkMailLog([
      'From: ' . $domain['name'] . ' <' . $domain['contact_id.email_primary.email'] . '>',
      'Contribution Information',
    ], [
      'Event',
    ]);
    $mut->stop();
  }

  /**
   * Create a Contribution Page with is_email_receipt = TRUE.
   *
   * @param array $params
   *   Params to overwrite with.
   *
   * @return array
   */
  protected function createReceiptableContributionPage(array $params = []): array {
    return $this->contributionPageCreate(array_merge([
      'receipt_from_name' => 'Mickey Mouse',
      'receipt_from_email' => 'mickey@mouse.com',
      'currency' => 'CAD',
      'is_monetary' => TRUE,
      'is_email_receipt' => TRUE,
    ], $params), 'receiptable');
  }

  /**
   * function to test card_type and pan truncation.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCardTypeAndPanTruncation(): void {
    $creditCardTypeIDs = array_column(Civi::entity('FinancialTrxn')->getOptions('card_type_id'), 'id', 'name');
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'receive_date' => '2016-01-20',
      'total_amount' => 100,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'payment_instrument' => 'Credit Card',
      'card_type_id' => $creditCardTypeIDs['Visa'],
      'pan_truncation' => '4567',
    ];
    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $lastFinancialTrxnId = CRM_Core_BAO_FinancialTrxn::getFinancialTrxnId($contribution['id'], 'DESC');
    $financialTrxn = FinancialTrxn::get(FALSE)
      ->addWhere('id', '=', $lastFinancialTrxnId['financialTrxnId'])
      ->addSelect('card_type_id:name', 'pan_truncation')
      ->execute()->single();
    $this->assertSame('Visa', $financialTrxn['card_type_id:name']);
    $this->assertSame('4567', $financialTrxn['pan_truncation']);
    $params = [
      'id' => $contribution['id'],
      'pan_truncation' => '2345',
      'card_type_id' => $creditCardTypeIDs['Amex'],
    ];
    $this->callApiV3Success('Contribution', 'create', $params);
    $financialTrxn = FinancialTrxn::get(FALSE)
      ->addWhere('id', '=', $lastFinancialTrxnId['financialTrxnId'])
      ->addSelect('card_type_id:name', 'pan_truncation')
      ->execute()->single();
    $this->assertSame('Amex', $financialTrxn['card_type_id:name']);
    $this->assertSame('2345', $financialTrxn['pan_truncation']);
  }

  /**
   * Test repeat contribution uses non default currency
   *
   * @see https://issues.civicrm.org/jira/projects/CRM/issues/CRM-20678
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionWithDifferenceCurrency(): void {
    $originalContribution = $this->setUpRepeatTransaction(['currency' => 'AUD'], 'single', ['currency' => 'AUD']);
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $originalContribution['id'],
      'trxn_id' => '3456',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $this->assertSame('AUD', $contribution['values'][$contribution['id']]['currency']);
  }

  /**
   * Get the financial items for the contribution.
   *
   * @param int $contributionID
   *
   * @return array
   *   Array of associated financial items.
   *
   * @throws \CRM_Core_Exception
   */
  protected function getFinancialTransactionsForContribution(int $contributionID): array {
    return $this->getEntityFinancialTrxns([
      'entity_id' => $contributionID,
      'entity_table' => 'civicrm_contribution',
    ]);
  }

  /**
   * Get the entity financial transactions matching the values, in id order.
   *
   * @param array $values
   * @param bool $latestOnly
   *   Only return the most recent match.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getEntityFinancialTrxns(array $values, bool $latestOnly = FALSE): array {
    $get = EntityFinancialTrxn::get(FALSE)
      ->addOrderBy('id', $latestOnly ? 'DESC' : 'ASC')
      ->setLimit($latestOnly ? 1 : 0);
    foreach ($values as $field => $value) {
      $get->addWhere($field, '=', $value);
    }
    return (array) $get->execute();
  }

  /**
   * Test getunique api call for Contribution entity
   */
  public function testContributionGetUnique(): void {
    $result = $this->callApiV3Success('Contribution', 'getunique');
    $this->assertSame(2, $result['count']);
    $this->assertEquals(['trxn_id'], $result['values']['UI_contrib_trxn_id']);
    $this->assertEquals(['invoice_id'], $result['values']['UI_contrib_invoice_id']);
  }

  /**
   * Test Repeat Transaction Contribution with Tax amount.
   *
   * https://lab.civicrm.org/dev/core/issues/806
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatContributionWithTaxAmount(): void {
    $this->enableTaxAndInvoicing();
    $financialTypeID = $this->createTestEntity('FinancialType', [
      'name' => 'Test taxable financial Type',
      'is_reserved' => FALSE,
      'is_active' => TRUE,
    ])['id'];
    $this->addTaxAccountToFinancialType($financialTypeID);
    // A line total of 90.91 plus 10% tax gives a total of 100, matching the recurring amount.
    $contribution = $this->setUpRepeatTransaction(['amount' => 100], 'single', ['financial_type_id' => $financialTypeID], 90.91);
    $contribution2 = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $contribution['id'],
      'trxn_id' => 'test',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution2['id'])
      ->addValue('total_amount', 100)
      ->addValue('trxn_date', $contribution2['values'][$contribution2['id']]['receive_date'])
      ->execute();

    $payments = (array) Contribution::get(FALSE)
      ->addSelect('total_amount', 'tax_amount')
      ->addOrderBy('id')
      ->execute();
    $this->assertCount(2, $payments);
    //Assert if first payment and repeated payment has the same contribution amount.
    $this->assertSame($payments[0]['total_amount'], $payments[1]['total_amount']);

    //Assert line item records.
    $taxExclusiveAmount = $payments[0]['total_amount'] - $payments[0]['tax_amount'];
    foreach (LineItem::get(FALSE)->execute() as $lineItem) {
      $this->assertEquals($taxExclusiveAmount, $lineItem['unit_price']);
      $this->assertEquals($taxExclusiveAmount, $lineItem['line_total']);
    }
    ContributionRecur::update(FALSE)
      ->addWhere('id', '=', $contribution['contribution_recur_id'])
      ->addValue('amount', 200)
      ->execute();
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'original_contribution_id' => $contribution['id'],
      'trxn_id' => 'test-2',
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $contribution = $this->getContribution($contribution['id']);
    $this->assertSame(200.0, $contribution['total_amount']);
    $this->assertSame(18.18, $contribution['tax_amount']);
  }

  public function testGetCurrencyOptions(): void {
    $result = $this->callApiV3Success('Contribution', 'getoptions', [
      'field' => 'currency',
    ]);
    $this->assertSame('US Dollar', $result['values']['USD']);
    $this->assertNotContains('$', $result['values']);
    $result = $this->callApiV3Success('Contribution', 'getoptions', [
      'field' => 'currency',
      'context' => 'abbreviate',
    ]);
    $this->assertSame('$', $result['values']['USD']);
    $this->assertNotContains('US Dollar', $result['values']);
  }

  /**
   * Test setting custom data in the 'create' hook.
   */
  public function testSetCustomDataInCreateAndHook(): void {
    $this->createCustomGroupWithFieldOfType([], 'int');
    $this->ids['CustomField']['text'] = (int) $this->createTextCustomField(['custom_group_id' => $this->ids['CustomGroup']['Custom Group']])['id'];
    $this->hookClass->setHook('civicrm_post', [
      $this,
      'civicrmPostContributionCustom',
    ]);
    $params = $this->_params;
    $params['custom_' . $this->ids['CustomField']['text']] = 'Some Text';
    $contribution = $this->callApiV3Success('Contribution', 'create', $params);
    $getContribution = $this->callApiV3Success('Contribution', 'get', [
      'id' => $contribution['id'],
      'return' => ['id', 'custom_' . $this->ids['CustomField']['text'], 'custom_' . $this->ids['CustomField']['int']],
    ]);
    $this->assertSame('5', $getContribution['values'][$contribution['id']][$this->getCustomFieldName('int')]);
    $this->assertSame('Some Text', $getContribution['values'][$contribution['id']]['custom_' . $this->ids['CustomField']['text']]);
  }

  /**
   * Implement post hook.
   *
   * @param string $op
   * @param string $objectName
   * @param int|null $objectId
   *
   * @throws \CRM_Core_Exception
   */
  public function civicrmPostContributionCustom(string $op, string $objectName, ?int $objectId): void {
    if ($objectName === 'Contribution' && $op === 'create') {
      Contribution::update(FALSE)
        ->addWhere('id', '=', $objectId)
        ->addValue($this->getCustomFieldName('int', 4), 5)
        ->execute();
    }
  }

  /**
   * Test that passing in label for an option value linked to a custom field
   * works
   *
   * @see dev/core#1816
   */
  public function testCustomValueOptionLabelTest(): void {
    $this->createCustomGroupWithFieldOfType([], 'radio');
    $params = $this->_params;
    $params['custom_' . $this->ids['CustomField']['radio']] = 'Red Testing';
    $this->callApiV3Success('Contribution', 'create', $params);
  }

  /**
   * Test repeatTransaction with installments and next_sched_contribution_date
   *
   * @dataProvider getRepeatTransactionNextSchedData
   *
   * @param array $dataSet
   *
   * @throws \CRM_Core_Exception
   */
  public function testRepeatTransactionUpdateNextSchedContributionDate(array $dataSet): void {
    // Create the contribution before the recur so it doesn't trigger the update of next_sched_contribution_date
    $contributionID = $this->createCompletedContribution(['receive_date' => $dataSet['repeat'][0]['receive_date']]);
    $contributionRecurID = $this->createContributionRecur(array_merge([
      'installments' => NULL,
      'amount' => 500,
      'contribution_status_id:name' => 'Pending',
      'payment_processor_id' => $this->paymentProcessorCreate(),
    ], $dataSet['recur']));
    // Link the existing contribution to the recur *after* creating the recur.
    // If we just created the contribution now the next_sched_contribution_date would be automatically set,
    // and we want to test the case when it is empty.
    Contribution::update(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addValue('contribution_recur_id', $contributionRecurID)
      ->execute();

    // Check that next_sched_contribution_date is empty
    $this->assertNull($this->getContributionRecur($contributionRecurID)['next_sched_contribution_date']);

    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $contributionRecurID,
      'receive_date' => $dataSet['repeat'][0]['receive_date'],
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $dataSet['repeat'][0]['receive_date'])
      ->execute();

    $contributionRecur = $this->getContributionRecur($contributionRecurID);
    // Check that recur has status "In Progress"
    $this->assertSame($dataSet['repeat'][0]['expectedRecurStatus'], $contributionRecur['contribution_status_id:name']);
    // Check that next_sched_contribution_date has been set to 1 period after the contribution receive date (i.e. 1 month)
    $this->assertSame($dataSet['repeat'][0]['expectedNextSched'], $contributionRecur['next_sched_contribution_date']);

    // Now call Contribution.repeattransaction again and check that the next_sched_contribution_date has moved forward by 1 period again
    $contribution = $this->callApiV3Success('Contribution', 'repeattransaction', [
      'contribution_recur_id' => $contributionRecurID,
      'receive_date' => $dataSet['repeat'][1]['receive_date'],
    ]);
    Payment::create(FALSE)
      ->setNotificationForCompleteOrder(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 500)
      ->addValue('trxn_date', $contribution['values'][$contribution['id']]['receive_date'])
      ->execute();

    $contributionRecur = $this->getContributionRecur($contributionRecurID);
    // Check that recur has status "In Progress" or "Completed" depending on whether number of installments has been reached
    $this->assertSame($dataSet['repeat'][1]['expectedRecurStatus'], $contributionRecur['contribution_status_id:name']);
    // Check that next_sched_contribution_date has been set to 1 period after the contribution receive date (i.e. 1 month)
    $this->assertSame($dataSet['repeat'][1]['expectedNextSched'], $contributionRecur['next_sched_contribution_date'] ?? '');
  }

  /**
   * Get dates for testing.
   *
   * @return array
   */
  public static function getRepeatTransactionNextSchedData(): array {
    // Both these tests handle/test the case that next_sched_contribution_date is empty when Contribution.repeattransaction
    //   is called for the first time. Historically setting it was inconsistent but on new updates it should always be set.
    /*
     * This tests that calling Contribution.repeattransaction with installments does the following:
     * - For the first call to repeattransaction the recur status is In Progress and next_sched_contribution_date is updated
     *   to match next expected receive_date.
     * - Once the 3rd contribution is created contributionRecur status = completed and next_sched_contribution_date = ''.
     */
    $result['receive_date_includes_time_with_installments']['2012-01-01-1-month'] = [
      'recur' => [
        'start_date' => '2012-01-01',
        'frequency_interval' => 1,
        'installments' => '3',
        'frequency_unit' => 'month',
      ],
      'repeat' => [
        [
          'receive_date' => '2012-02-29 16:00:00',
          'expectedNextSched' => '2012-03-29 00:00:00',
          'expectedRecurStatus' => 'In Progress',
        ],
        [
          'receive_date' => '2012-03-29 16:00:00',
          'expectedNextSched' => '',
          'expectedRecurStatus' => 'Completed',
        ],
      ],
    ];
    /*
     * This tests that calling Contribution.repeattransaction with no installments does the following:
     * - For each call to repeattransaction the recur status is In Progress and next_sched_contribution_date is updated
     *   to match next expected receive_date.
     */
    $result['receive_date_includes_time_no_installments']['2012-01-01-1-month'] = [
      'recur' => [
        'start_date' => '2012-01-01',
        'frequency_interval' => 1,
        'frequency_unit' => 'month',
      ],
      'repeat' => [
        [
          'receive_date' => '2012-02-29 16:00:00',
          'expectedNextSched' => '2012-03-29 00:00:00',
          'expectedRecurStatus' => 'In Progress',
        ],
        [
          'receive_date' => '2012-03-29 16:00:00',
          'expectedNextSched' => '2012-04-29 00:00:00',
          'expectedRecurStatus' => 'In Progress',
        ],
      ],
    ];
    return $result;
  }

  /**
   * Make sure that recording a payment with Different Payment Instrument update main contribution record payment
   * instrument too. If multiple Payment Recorded, last payment record payment (when No more due) instrument set to main
   * payment
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentVerifyPaymentInstrumentChange(): void {
    // Create Pending contribution with pay later mode, with payment instrument Check
    $contributionID = $this->createPendingContribution([
      'receive_date' => '2020-02-02',
      'is_pay_later' => TRUE,
      'payment_instrument_id:name' => 'Check',
      'fee_amount' => 0,
    ]);

    // Record the Payment with instrument other than Check, e.g. EFT
    Payment::create(FALSE)
      ->setValues([
        'contribution_id' => $contributionID,
        'total_amount' => 50,
        'trxn_date' => '2020-03-04',
        'payment_instrument_id:name' => 'EFT',
      ])
      ->execute();
    $this->assertSame('Partially paid', $this->getContribution($contributionID)['contribution_status_id:name']);

    // Record the Payment with instrument other than Check, e.g. Cash (pay all remaining amount)
    Payment::create(FALSE)
      ->setValues([
        'contribution_id' => $contributionID,
        'total_amount' => 50,
        'trxn_date' => '2020-03-04',
        'payment_instrument_id:name' => 'Cash',
      ])
      ->execute();

    //check if contribution Payment Instrument (Payment Method) is set to "Cash".
    $contribution = $this->getContribution($contributionID);
    $this->assertSame('Cash', $contribution['payment_instrument_id:name']);
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
  }

  /**
   * Test the "clean money" functionality.
   */
  public function testCleanMoney(): void {
    $params = [
      'contact_id' => $this->ids['Contact']['individual_0'],
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'total_amount' => '$100',
      'fee_amount' => '$20',
      'net_amount' => '$80',
      'non_deductible_amount' => '$80',
      'sequential' => 1,
    ];
    $id = $this->callApiV3Success('Contribution', 'create', $params)['id'];
    // Reading the return values of the API isn't reliable here; get the data from the db.
    $contribution = $this->callApiV3Success('Contribution', 'getsingle', ['id' => $id]);
    $this->assertSame('100.00', $contribution['total_amount']);
    $this->assertSame('20.00', $contribution['fee_amount']);
    $this->assertSame('80.00', $contribution['net_amount']);
    $this->assertSame('80.00', $contribution['non_deductible_amount']);
  }

  /**
   * Create a price set with a quick config price set.
   *
   * The params to use this look like
   *
   * ['price_' . $this->ids['PriceField']['basic'] => $this->ids['PriceFieldValue']['basic']]
   *
   * @param array $contributionPageParams
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  private function createQuickConfigContributionPage(array $contributionPageParams = []): int {
    $contributionPageID = $this->contributionPageCreate(array_merge([
      'receipt_from_name' => 'Mickey Mouse',
      'receipt_from_email' => 'mickey@mouse.com',
      'financial_type_id:name' => 'Member Dues',
      'currency' => 'CAD',
      'is_pay_later' => 1,
      'is_quick_config' => TRUE,
      'pay_later_text' => 'I will send payment by check',
      'pay_later_receipt' => 'This is a pay later receipt',
      'is_allow_other_amount' => 1,
      'min_amount' => 10.00,
      'max_amount' => 10000.00,
      'goal_amount' => 100000.00,
      'is_email_receipt' => 1,
      'is_active' => 1,
      'amount_block_is_active' => 1,
      'is_billing_required' => 0,
    ], $contributionPageParams), 'quick_config')['id'];

    $priceSetID = $this->createTestEntity('PriceSet', [
      'name' => 'quick config set',
      'title' => 'basic price set',
      'is_quick_config' => TRUE,
      'extends:name' => ['CiviContribute'],
    ], 'basic')['id'];

    $priceFieldID = PriceField::create()->setValues([
      'price_set_id' => $priceSetID,
      'name' => 'quick config field name',
      'label' => 'quick config field name',
      'html_type' => 'Radio',
    ])->execute()->first()['id'];
    $this->ids['PriceSet']['basic'] = $priceSetID;
    $this->ids['PriceField']['basic'] = $priceFieldID;
    $this->ids['PriceFieldValue']['basic'] = PriceFieldValue::create()->setValues([
      'price_field_id' => $priceFieldID,
      'name' => 'quick config price field',
      'label' => 'quick config price field',
      'amount' => 100,
      'financial_type_id:name' => 'Member Dues',
    ])->execute()->first()['id'];
    CRM_Price_BAO_PriceSet::addTo('civicrm_contribution_page', $contributionPageID, $priceSetID);
    return $contributionPageID;
  }

  /**
   * Get a contribution, with the status & payment instrument names.
   *
   * @param int $contributionID
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getContribution(int $contributionID): array {
    return Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('*', 'contribution_status_id:name', 'payment_instrument_id:name')
      ->execute()->single();
  }

  /**
   * Get a recurring contribution, with the status name.
   *
   * @param int $contributionRecurID
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getContributionRecur(int $contributionRecurID): array {
    return ContributionRecur::get(FALSE)
      ->addWhere('id', '=', $contributionRecurID)
      ->addSelect('*', 'contribution_status_id:name')
      ->execute()->single();
  }

  /**
   * Get a membership, with the status name.
   *
   * @param int $membershipID
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getMembership(int $membershipID): array {
    return Membership::get(FALSE)
      ->addWhere('id', '=', $membershipID)
      ->addSelect('*', 'status_id:name')
      ->execute()->single();
  }

  /**
   * Set the membership to have expired yesterday.
   *
   * @param int $membershipID
   *
   * @throws \CRM_Core_Exception
   */
  private function expireMembership(int $membershipID): void {
    Membership::update(FALSE)
      ->addWhere('id', '=', $membershipID)
      ->setValues([
        'end_date' => date('Y-m-d', strtotime('yesterday')),
        'status_id:name' => 'Expired',
      ])
      ->execute();
  }

  /**
   * Get the single line item for a contribution.
   *
   * @param int $contributionID
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getContributionLineItem(int $contributionID): array {
    return LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
  }

  /**
   * Get the line items for a contribution, without the fields that differ between contributions.
   *
   * @param int $contributionID
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  private function getComparableLineItems(int $contributionID): array {
    $lineItems = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->setSelect(['entity_table', 'qty', 'unit_price', 'line_total', 'label', 'financial_type_id', 'non_deductible_amount', 'price_field_value_id', 'price_field_id'])
      ->addOrderBy('qty')
      ->addOrderBy('id')
      ->execute();
    return array_map(fn(array $lineItem) => array_diff_key($lineItem, ['id' => TRUE]), (array) $lineItems);
  }

  /**
   * Get the payment instrument configured for a payment processor.
   *
   * @param int $paymentProcessorID
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  private function getPaymentProcessorInstrumentID(int $paymentProcessorID): int {
    return PaymentProcessor::get(FALSE)
      ->addWhere('id', '=', $paymentProcessorID)
      ->addSelect('payment_instrument_id')
      ->execute()->single()['payment_instrument_id'];
  }

  /**
   * Get the created contribution ID.
   *
   * @param string $key
   *
   * @return int
   */
  protected function getContributionID(string $key = 'first'): int {
    if (count($this->ids['Contribution']) === 1) {
      return reset($this->ids['Contribution']);
    }
    return (int) $this->ids['Contribution'][$key];
  }

  /**
   * Get the created membership ID.
   *
   * @return int
   */
  protected function getMembershipID(): int {
    return $this->ids['Membership']['default'];
  }

  /**
   * Create a paid membership for renewal tests.
   *
   * @throws \CRM_Core_Exception
   */
  protected function createSubsequentPendingMembership(): void {
    $this->setUpPendingContribution($this->ids['PriceFieldValue']['two_term_membership'], 'second', $this->getMembershipID());
  }

  /**
   * Create a paid membership for renewal tests.
   *
   * @throws \CRM_Core_Exception
   */
  protected function createInitialPaidMembership(): void {
    $this->setUpPendingContribution($this->ids['PriceFieldValue']['two_term_membership']);
    Payment::create(FALSE)
      ->addValue('contribution_id', $this->getContributionID())
      ->addValue('total_amount', 20)
      ->execute();
  }

}
