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

use Civi\Api4\Contribution;
use Civi\Api4\EntityFinancialAccount;
use Civi\Api4\FinancialAccount;
use Civi\Api4\FinancialTrxn;
use Civi\Api4\FinancialType;
use Civi\Core\HookInterface;

/**
 * Class CRM_Financial_BAO_FinancialAccountTest
 * @group headless
 */
class CRM_Financial_BAO_FinancialAccountTest extends CiviUnitTestCase implements HookInterface {
  use CRMTraits_Financial_OrderTrait;

  protected $_apiversion = 4;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction(TRUE);
    $this->organizationCreate();
  }

  /**
   * Check method add()
   */
  public function testAdd(): void {
    $params = [
      'name' => 'Donations',
      'is_deductible' => 0,
      'is_active' => 1,
    ];
    $financialAccount = CRM_Financial_BAO_FinancialAccount::writeRecord($params);

    $result = $this->assertDBNotNull(
      'CRM_Financial_BAO_FinancialAccount',
      $financialAccount->id,
      'name',
      'id',
      'Database check on updated financial type record.'
    );

    $this->assertSame('Donations', $result, 'Verify financial type name.');
  }

  /**
   * Check method retrive()
   */
  public function testRetrieve(): void {
    $params = [
      'name' => 'Donations',
      'is_deductible' => 0,
      'is_active' => 1,
    ];
    $defaults = [];
    CRM_Financial_BAO_FinancialAccount::writeRecord($params);

    $result = CRM_Financial_BAO_FinancialAccount::retrieve($params, $defaults);

    $this->assertSame('Donations', $result->name, 'Verify financial account name.');
  }

  /**
   * Check method del()
   *
   * @throws \CRM_Core_Exception
   */
  public function testDel(): void {
    $params = [
      'name' => 'Donations',
      'is_deductible' => 0,
      'is_active' => 1,
    ];
    $financialAccount = CRM_Financial_BAO_FinancialAccount::writeRecord($params);

    CRM_Financial_BAO_FinancialAccount::del($financialAccount->id);
    $params = ['id' => $financialAccount->id];
    $result = CRM_Financial_BAO_FinancialAccount::retrieve($params);
    $this->assertEmpty($result, 'Verify financial account record deletion.');
  }

  /**
   * Check delete fails if a related contribution exists.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDeleteIfHasContribution(): void {
    $financialType = FinancialType::create(FALSE)->setValues([
      'name' => 'Donation Test',
      'is_reserved' => 1,
    ])->execute()->first();

    $financialAccount = FinancialAccount::get(FALSE)->setWhere([
      ['name', '=', 'Donation Test'],
      ['is_active', '=', TRUE],
    ])->setSelect(['id'])->execute()->first();

    $contactId = $this->individualCreate();
    $contributionParams = [
      'total_amount' => 300,
      'currency' => 'USD',
      'contact_id' => $contactId,
      'financial_type_id' => $financialType['id'],
      'contribution_status_id' => 1,
    ];
    $this->callAPISuccess('Contribution', 'create', $contributionParams);
    CRM_Financial_BAO_FinancialAccount::del($financialAccount['id']);

    $this->assertCount(1, FinancialAccount::get(FALSE)->setWhere([
      ['id', '=', $financialAccount['id']],
    ])->selectRowCount()->execute(), 'Financial account should not be deleted as it is in use.');
  }

  /**
   * Deleting an account used by a financial type should name that type, not call it a header account.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6262
   */
  public function testDeleteAssignedToFinancialTypeNamesType(): void {
    $financialType = $this->createTestEntity('FinancialType', [
      'name' => 'dues_test',
      'label' => 'Dues Test Label',
    ]);
    $financialAccountID = EntityFinancialAccount::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_financial_type')
      ->addWhere('entity_id', '=', $financialType['id'])
      ->addWhere('account_relationship:name', '=', 'Income Account is')
      ->execute()->single()['financial_account_id'];

    try {
      FinancialAccount::delete(FALSE)->addWhere('id', '=', $financialAccountID)->execute();
      $this->fail('Financial account assigned to a financial type should not be deleted.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('This financial account cannot be deleted because it is assigned to: Financial Type: Dues Test Label. Remove those assignments before deleting it.', $e->getMessage());
    }
  }

  /**
   * Deleting an account used by a payment method should name that payment method.
   */
  public function testDeleteAssignedToPaymentInstrumentNamesPaymentInstrument(): void {
    $financialAccount = $this->createTestEntity('FinancialAccount', [
      'name' => 'Test Asset Account',
      'financial_account_type_id:name' => 'Asset',
    ]);
    $paymentInstrument = $this->createTestEntity('OptionValue', [
      'option_group_id:name' => 'payment_instrument',
      'label' => 'Test Payment Method',
    ]);
    $this->createTestEntity('EntityFinancialAccount', [
      'entity_table' => 'civicrm_option_value',
      'entity_id' => $paymentInstrument['id'],
      'financial_account_id' => $financialAccount['id'],
      'account_relationship:name' => 'Asset Account is',
    ]);

    try {
      FinancialAccount::delete(FALSE)->addWhere('id', '=', $financialAccount['id'])->execute();
      $this->fail('Financial account assigned to a payment method should not be deleted.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('This financial account cannot be deleted because it is assigned to: Payment Instrument: Test Payment Method. Remove those assignments before deleting it.', $e->getMessage());
    }
  }

  /**
   * A live/test payment processor pair shares one title, which should be listed once.
   */
  public function testDeleteAssignedToPaymentProcessorListsTitleOnce(): void {
    $financialAccount = $this->createTestEntity('FinancialAccount', [
      'name' => 'Test Processor Account',
      'financial_account_type_id:name' => 'Asset',
    ]);
    foreach (['live' => FALSE, 'test' => TRUE] as $identifier => $isTest) {
      $this->createTestEntity('PaymentProcessor', [
        'name' => 'test_processor',
        'title' => 'Test Processor',
        'payment_processor_type_id:name' => 'Dummy',
        'is_test' => $isTest,
        'financial_account_id' => $financialAccount['id'],
      ], $identifier);
    }

    try {
      FinancialAccount::delete(FALSE)->addWhere('id', '=', $financialAccount['id'])->execute();
      $this->fail('Financial account assigned to a payment processor should not be deleted.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('This financial account cannot be deleted because it is assigned to: Payment Processor: Test Processor. Remove those assignments before deleting it.', $e->getMessage());
    }
  }

  /**
   * An account only referenced as the "from" account of a transaction should not be deleted.
   */
  public function testDeleteUsedAsFromAccountOfTransaction(): void {
    $financialAccount = $this->createTestEntity('FinancialAccount', [
      'name' => 'Test From Account',
      'financial_account_type_id:name' => 'Asset',
    ]);
    CRM_Financial_BAO_FinancialTrxn::writeRecord([
      'from_financial_account_id' => $financialAccount['id'],
      'to_financial_account_id' => FinancialAccount::get(FALSE)
        ->addWhere('name', '=', 'Deposit Bank Account')
        ->execute()->single()['id'],
      'total_amount' => 10,
      'currency' => 'USD',
      'trxn_date' => date('YmdHis'),
    ]);

    try {
      FinancialAccount::delete(FALSE)->addWhere('id', '=', $financialAccount['id'])->execute();
      $this->fail('Financial account used by a financial transaction should not be deleted.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('This financial account cannot be deleted because a financial transaction has been recorded against it.', $e->getMessage());
    }
  }

  /**
   * Check method getAccountingCode()
   */
  public function testGetAccountingCode(): void {
    $params = [
      'name' => 'Donations',
      'is_active' => 1,
      'is_reserved' => 0,
    ];

    $financialType = CRM_Financial_BAO_FinancialType::writeRecord($params);
    $financialAccountid = $this->getFinancialAccountID('Donations');
    CRM_Core_DAO::setFieldValue('CRM_Financial_DAO_FinancialAccount', $financialAccountid, 'accounting_code', '4800');
    $accountingCode = CRM_Financial_BAO_FinancialAccount::getAccountingCode($financialType->id);
    $this->assertSame('4800', $accountingCode, 'Verify accounting code.');
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltIn(): void {
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Income Account is'));
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship with label changed.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltInLabel(): void {
    // change the label
    $optionValue = $this->callAPISuccess('OptionValue', 'get', [
      'option_group_id' => 'account_relationship',
      'name' => 'Income Account is',
    ]);
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Changed label',
    ]);
    // run test
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Income Account is'));
    // restore label
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Income Account is',
    ]);
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltInRefunded(): void {
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Credit/Contra Revenue Account is'));
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship with label changed.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltInRefundedLabel(): void {
    // change the label
    $optionValue = $this->callAPISuccess('OptionValue', 'get', [
      'option_group_id' => 'account_relationship',
      'name' => 'Credit/Contra Revenue Account is',
    ]);
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Changed label',
    ]);
    // run test
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Credit/Contra Revenue Account is'));
    // restore label
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Credit/Contra Revenue Account is',
    ]);
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltInChargeBack(): void {
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Chargeback Account is'));
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship with label changed.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipBuiltInChargeBackLabel(): void {
    // change the label
    $optionValue = $this->callAPISuccess('OptionValue', 'get', [
      'option_group_id' => 'account_relationship',
      'name' => 'Chargeback Account is',
    ]);
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Changed label',
    ]);
    // run test
    $this->assertEquals($this->getFinancialAccountID('Member Dues'), CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Chargeback Account is'));
    // restore label
    $this->callAPISuccess('OptionValue', 'create', [
      'id' => $optionValue['id'],
      'label' => 'Chargeback Account is',
    ]);
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship.
   */
  public function testGetFinancialAccountByFinancialTypeAndRelationshipCustomAddedRefunded(): void {
    $financialAccount = $this->callAPISuccess('FinancialAccount', 'create', [
      'name' => 'Refund Account',
      'is_active' => TRUE,
    ]);

    $this->callAPISuccess('EntityFinancialAccount', 'create', [
      'entity_id' => $this->getFinancialTypeID('Member Dues'),
      'entity_table' => 'civicrm_financial_type',
      'account_relationship' => 'Credit/Contra Revenue Account is',
      'financial_account_id' => 'Refund Account',
    ]);
    $this->assertEquals($financialAccount['id'],
      CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($this->getFinancialTypeID('Member Dues'), 'Credit/Contra Revenue Account is'));
  }

  /**
   * Test getting financial account relations for a given financial type.
   */
  public function testGetFinancialAccountRelations(): void {
    $fAccounts = $rAccounts = [];
    $relations = CRM_Financial_BAO_FinancialAccount::getfinancialAccountRelations();
    $links = [
      'Expense Account is' => 'Expenses',
      'Accounts Receivable Account is' => 'Asset',
      'Income Account is' => 'Revenue',
      'Asset Account is' => 'Asset',
      'Cost of Sales Account is' => 'Cost of Sales',
      'Premiums Inventory Account is' => 'Asset',
      'Discounts Account is' => 'Revenue',
      'Sales Tax Account is' => 'Liability',
      'Deferred Revenue Account is' => 'Liability',
      'Accounts Payable Account is' => 'Liability',
    ];
    $dao = CRM_Core_DAO::executeQuery("SELECT ov.value, ov.name
      FROM civicrm_option_value ov
      INNER JOIN civicrm_option_group og ON og.id = ov.option_group_id
      AND og.name = 'financial_account_type'");
    while ($dao->fetch()) {
      $fAccounts[$dao->value] = $dao->name;
    }
    $dao = CRM_Core_DAO::executeQuery("SELECT ov.value, ov.name
      FROM civicrm_option_value ov
      INNER JOIN civicrm_option_group og ON og.id = ov.option_group_id
      AND og.name = 'account_relationship'");
    while ($dao->fetch()) {
      $rAccounts[$dao->value] = $dao->name;
    }
    foreach ($links as $accountRelation => $accountType) {
      $financialAccountLinks[array_search($accountRelation, $rAccounts)] = array_search($accountType, $fAccounts);
    }
    $this->assertTrue(($relations == $financialAccountLinks), "The two arrays are not the same");
  }

  /**
   * Test getting deferred financial type.
   */
  public function testGetDeferredFinancialType(): void {
    $result = $this->_createDeferredFinancialAccount();
    $financialTypes = CRM_Financial_BAO_FinancialAccount::getDeferredFinancialType();
    $this->assertTrue(array_key_exists($result, $financialTypes), "The financial type created does not have a deferred account relationship");
  }

  /**
   * Test getting financial account for a given financial Type with a particular relationship.
   */
  public function testValidateFinancialAccount(): void {
    // Create a record with financial item having financial account as Event Fee.
    $this->createPartiallyPaidParticipantOrder();
    $financialAccounts = CRM_Contribute_PseudoConstant::financialAccount();
    $financialAccountId = array_search('Event Fee', $financialAccounts);
    $message = CRM_Financial_BAO_FinancialAccount::validateFinancialAccount($financialAccountId);
    $this->assertTrue($message, "The financial account cannot be deleted. Failed asserting this was true.");
    $financialAccountId = array_search('Member Dues', $financialAccounts);
    $message = CRM_Financial_BAO_FinancialAccount::validateFinancialAccount($financialAccountId);
    $this->assertFalse($message, "The financial account can be deleted. Failed asserting this was true.");
  }

  /**
   * Test for validating financial type has deferred revenue account relationship.
   *
   * @throws \CRM_Core_Exception
   */
  public function testcheckFinancialTypeHasDeferred(): void {
    Civi::settings()->set('deferred_revenue_enabled', TRUE);
    $params = [];
    $valid = CRM_Financial_BAO_FinancialAccount::checkFinancialTypeHasDeferred($params);
    $this->assertFalse($valid, "This should have been false");
    $cid = $this->individualCreate();
    $params = [
      'contact_id' => $cid,
      'receive_date' => '2016-01-20',
      'total_amount' => 100,
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'revenue_recognition_date' => date('Ymd', strtotime("+1 month")),
      'line_items' => [
        [
          'line_item' => [
            [
              'entity_table' => 'civicrm_contribution',
              'price_field_id' => 8,
              'price_field_value_id' => 16,
              'label' => 'test 1',
              'qty' => 1,
              'unit_price' => 100,
              'line_total' => 100,
              'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
            ],
            [
              'entity_table' => 'civicrm_contribution',
              'price_field_id' => 8,
              'price_field_value_id' => 17,
              'label' => 'Test 2',
              'qty' => 1,
              'unit_price' => 200,
              'line_total' => 200,
              'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
            ],
          ],
        ],
      ],
    ];
    try {
      CRM_Financial_BAO_FinancialAccount::checkFinancialTypeHasDeferred($params);
    }
    catch (CRM_Core_Exception $e) {
      $this->fail("Missed expected exception");
    }
    $params = [
      'contact_id' => $cid,
      'receive_date' => '2016-01-20',
      'total_amount' => 100,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'revenue_recognition_date' => date('Ymd', strtotime("+1 month")),
    ];
    try {
      CRM_Financial_BAO_FinancialAccount::checkFinancialTypeHasDeferred($params);
      $this->fail("Missed expected exception");
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('Revenue Recognition Date cannot be processed unless there is a Deferred Revenue account setup for the Financial Type. Please remove Revenue Recognition Date, select a different Financial Type with a Deferred Revenue account setup for it, or setup a Deferred Revenue account for this Financial Type.', $e->getMessage());
    }
  }

  /**
   * Test testGetAllDeferredFinancialAccount.
   */
  public function testGetAllDeferredFinancialAccount(): void {
    $financialAccount = CRM_Financial_BAO_FinancialAccount::getAllDeferredFinancialAccount();
    // The two deferred financial accounts which are created by default.
    $expected = [
      "Deferred Revenue - Member Dues (2740)",
      "Deferred Revenue - Event Fee (2730)",
    ];
    $this->assertEquals(array_count_values($expected), array_count_values($financialAccount), "The two arrays are not the same");
    $this->_createDeferredFinancialAccount();
    $financialAccount = CRM_Financial_BAO_FinancialAccount::getAllDeferredFinancialAccount();
    $expected[] = "TestFinancialAccount_1 (4800)";
    $this->assertEquals(array_count_values($expected), array_count_values($financialAccount), "The two arrays are not the same");
  }

  /**
   * CRM-20037: Test balance due amount, if contribution is done using deferred Financial Type
   */
  public function testBalanceDueIfDeferredRevenueEnabled(): void {
    Civi::settings()->set('deferred_revenue_enabled', TRUE);
    $deferredFinancialTypeID = $this->_createDeferredFinancialAccount();

    $totalAmount = 100.00;
    $contribution = $this->callAPISuccess('Contribution', 'create', [
      'contact_id' => $this->individualCreate(),
      'receive_date' => '20120511',
      'total_amount' => $totalAmount,
      'financial_type_id' => $deferredFinancialTypeID,
      'non_deductible_amount' => 10.00,
      'fee_amount' => 5.00,
      'net_amount' => 95.00,
      'source' => 'SSF',
      'contribution_status_id' => 1,
    ]);
    $balance = CRM_Contribute_BAO_Contribution::getContributionBalance($contribution['id'], $totalAmount);
    $this->assertSame(0.0, $balance);
    Civi::settings()->set('deferred_revenue_enabled', FALSE);
  }

  /**
   * Helper function to create deferred financial account.
   */
  public function _createDeferredFinancialAccount() {
    $params = [
      'name' => 'TestFinancialAccount_1',
      'accounting_code' => 4800,
      'contact_id' => 1,
      'is_deductible' => 0,
      'is_active' => 1,
      'is_reserved' => 0,
    ];

    $financialAccount = $this->callAPISuccess('FinancialAccount', 'create', $params);
    $financialType = $this->callAPISuccess('FinancialType', 'create', [
      'name' => 'test_financialType1',
      'is_deductible' => 0,
      'is_active' => 1,
      'is_reserved' => 0,
    ]);
    $relationTypeId = key(CRM_Core_PseudoConstant::accountOptionValues('account_relationship', NULL, " AND v.name LIKE 'Deferred Revenue Account is' "));
    $financialParams = [
      'entity_table' => 'civicrm_financial_type',
      'entity_id' => $financialType['id'],
      'account_relationship' => $relationTypeId,
      'financial_account_id' => $financialAccount['id'],
    ];

    $this->callAPISuccess('EntityFinancialAccount', 'create', $financialParams);
    $result = $this->assertDBNotNull(
      'CRM_Financial_DAO_EntityFinancialAccount',
      $financialAccount['id'],
      'entity_id',
      'financial_account_id',
      'Database check on added financial type record.'
    );
    $this->assertEquals($result, $financialType['id'], 'Verify Account Type');
    return $result;
  }

  public function testAccountsPayableRecorded(): void {
    \Civi::dispatcher()->addListener('hook_civicrm_pre', [__CLASS__, 'preHook'], 100);
    $financialType = FinancialType::create(FALSE)->setValues([
      'name' => 'Donation Test',
      'is_reserved' => 1,
    ])->execute()->first();

    $financialAccount = FinancialAccount::get(FALSE)->setWhere([
      ['name', '=', 'Donation Test'],
      ['is_active', '=', TRUE],
    ])->setSelect(['id'])->execute()->first();

    $contactId = $this->individualCreate();
    $financialAccount = FinancialAccount::create(FALSE)
      ->addValue('name', 'dontion_test_accounts_payable')
      ->addValue('label', 'Donation Test Accounts Pyable')
      ->addValue('contact_id', $contactId)
      ->addValue('financial_account_type_id:name', 'Liability')
      ->execute();

    EntityFinancialAccount::create(FALSE)
      ->addValue('entity_id', $financialType['id'])
      ->addValue('entity_table', 'civicrm_financial_type')
      ->addValue('financial_account_id', $financialAccount[0]['id'])
      ->addValue('account_relationship:name', 'Accounts Payable Account is')
      ->execute();

    $contributionParams = [
      'total_amount' => 300,
      'currency' => 'USD',
      'contact_id' => $contactId,
      'financial_type_id' => $financialType['id'],
      'contribution_status_id' => 1,
    ];
    $contribution = $this->callAPISuccess('Contribution', 'create', $contributionParams);
    $this->callAPISuccess('Contribution', 'create', [
      'id' => $contribution['id'],
      'contribution_status_id' => CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending refund'),
    ]);
    $financialTrxns = FinancialTrxn::get(FALSE)
      ->addWhere('to_financial_account_id', '=', $financialAccount[0]['id'])
      ->execute();
    $this->assertCount(1, $financialTrxns);
  }

  public static function preHook(\Civi\Core\Event\PreEvent $event): void {
    // Record transaction to Accounts Payable account if we are planning to refund a contribution
    if ($event->entity === 'Contribution' && $event->action == 'edit') {
      $currentContributionRecord = Contribution::get(FALSE)
        ->addWhere('id', '=', $event->id)
        ->execute()->first();
      if ($event->params['contribution_status_id'] === CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'contribution_status_id', 'Pending refund') &&
        !empty(\CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($currentContributionRecord['financial_type_id'], 'Accounts Payable Account is'))) {
        $financialTrxnParams = [
          'is_payment' => 0,
          'entity_table' => 'civicrm_contribution',
          'entity_id' => $event->id,
          'total_amount' => $currentContributionRecord['total_amount'],
          'from_financial_account_id' => \CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($currentContributionRecord['financial_type_id'], 'Income Account Is'),
          'to_financial_account_id' => \CRM_Financial_BAO_FinancialAccount::getFinancialAccountForFinancialTypeByRelationship($currentContributionRecord['financial_type_id'], 'Accounts Payable Account is'),
          'trxn_date' => date('YmdHis'),
        ];
        CRM_Financial_BAO_FinancialTrxn::create($financialTrxnParams);
      }
    }
  }

}
