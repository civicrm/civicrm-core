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

use Civi\Api4\PriceField;
use Civi\Api4\PriceSetEntity;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\Invasive;

/**
 *  Test APIv3 civicrm_contribute_* functions
 *
 * @package CiviCRM_APIv3
 * @subpackage API_Contribution
 * @group headless
 */
class CRM_Contribute_Form_Contribution_MainTest extends CiviUnitTestCase {

  use FormTrait;

  /**
   * The id of the contribution page's payment processor.
   *
   * @var int
   */
  private $paymentProcessorId;

  /**
   * Clean up DB.
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_relationship']);
    if (!empty($this->ids['UFGroup'])) {
      \Civi\Api4\UFJoin::delete(FALSE)->addWhere('uf_group_id', 'IN', $this->ids['UFGroup'])->execute();
    }
    $this->cleanupCustomGroups();
    parent::tearDown();
  }

  /**
   * Custom field values passed in the url (&custom_N=...) pre-fill the
   * contribution page, for fields extending the contact or the contribution.
   * Rich text values keep safe markup but lose scripts and event attributes.
   */
  public function testCustomFieldDefaultsFromUrl(): void {
    $this->createTestEntity('CustomGroup', [
      'title' => 'Individual Group',
      'extends' => 'Individual',
      'style' => 'Inline',
    ], 'individual');
    $selectField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $this->ids['CustomGroup']['individual'],
      'label' => 'Marital Status',
      'html_type' => 'Select',
      'data_type' => 'String',
      'option_values' => ['S' => 'Single', 'M' => 'Married'],
    ], 'select');
    $this->createTestEntity('CustomGroup', [
      'title' => 'Contribution Group',
      'extends' => 'Contribution',
      'style' => 'Inline',
    ], 'contribution');
    $textField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $this->ids['CustomGroup']['contribution'],
      'label' => 'Note',
      'html_type' => 'Text',
      'data_type' => 'String',
    ], 'text');
    $richTextField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $this->ids['CustomGroup']['contribution'],
      'label' => 'Message',
      'html_type' => 'RichTextEditor',
      'data_type' => 'Memo',
    ], 'rich_text');
    $contributionPage = $this->contributionPageCreate([
      'is_monetary' => TRUE,
      'is_pay_later' => TRUE,
      'pay_later_text' => 'Send a cheque',
    ]);
    PriceSetEntity::create(FALSE)->setValues([
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $contributionPage['id'],
      'price_set_id:name' => 'default_contribution_amount',
    ])->execute();

    $defaults = $this->getTestForm('CRM_Contribute_Form_Contribution_Main', [], [
      'reset' => 1,
      'id' => $contributionPage['id'],
      'custom_' . $selectField['id'] => 'Single',
      'custom_' . $textField['id'] => 'Hello',
      'custom_' . $richTextField['id'] => '<p>Hello <strong>there</strong></p><script>alert(1)</script><img src="x.png" onerror="alert(2)">',
    ])->processForm(FormWrapper::BUILT)->getDefaultValues();

    $this->assertSame('S', $defaults['custom_' . $selectField['id']]);
    $this->assertSame('Hello', $defaults['custom_' . $textField['id']]);

    $richText = $defaults['custom_' . $richTextField['id']];
    $this->assertStringContainsString('<p>Hello <strong>there</strong></p>', $richText);
    $this->assertStringContainsString('<img src="x.png"', $richText);
    $this->assertStringNotContainsString('<script', $richText);
    $this->assertStringNotContainsString('alert', $richText);
    $this->assertStringNotContainsString('onerror', $richText);
  }

  /**
   * Given a membership type ID, return the price field value.
   */
  private function getPriceFieldValue($membershipTypeID): int {
    return (int) $this->callAPISuccessGetSingle('PriceFieldValue', ['membership_type_id' => $membershipTypeID, 'return' => 'id', 'price_field_id' => $this->ids['PriceField']['membership']])['id'];
  }

  /**
   * Establish a standard list of submit params to more accurately test the submission.
   */
  private function getSubmitParams(): array {
    return [
      'id' => $this->ids['ContributionPage']['test'],
      'amount' => 80,
      'first_name' => 'Billy',
      'last_name' => 'Gruff',
      'email' => 'billy@goat.gruff',
      'payment_processor_id' => $this->paymentProcessorId,
      'credit_card_number' => '4111111111111111',
      'credit_card_type' => 'Visa',
      'credit_card_exp_date' => ['M' => 9, 'Y' => 2040],
      'cvv2' => '123',
      'auto_renew' => 1,
      'priceSetId' => $this->ids['PriceSet']['membership'],
    ];
  }

  /**
   * Test that the membership is set to recurring if the membership type is always autorenew.
   */
  public function testSetRecurFunction(): void {
    $this->membershipTypeCreate(['auto_renew' => 2, 'minimum_fee' => 80]);
    $form = $this->getContributionForm();
    $form->postProcess();
    $this->assertIsRecur(1);
  }

  /**
   * Test that the membership is set to recurring if the membership type is optionally autorenew and is_recur is true.
   */
  public function testSetRecurFunctionOptionalYes(): void {
    $this->membershipTypeCreate(['auto_renew' => 1, 'minimum_fee' => 80]);
    $form = $this->getContributionForm();
    $form->postProcess();
    $this->assertIsRecur(1);
  }

  /**
   * Test that the membership is not set to recurring if the membership type is optionally autorenew and is_recur is false.
   */
  public function testSetRecurFunctionOptionalNo(): void {
    $this->membershipTypeCreate(['auto_renew' => 1, 'minimum_fee' => 80]);
    $form = $this->getContributionForm(['auto_renew' => 0]);
    $form->postProcess();
    $this->assertIsRecur(0);
  }

  /**
   * Test that the membership doesn't have an "is_recur" key if the membership type can never autorenew.
   */
  public function testSetRecurFunctionNotAvailable(): void {
    $this->membershipTypeCreate(['auto_renew' => 0, 'minimum_fee' => 80]);
    $form = $this->getContributionForm();
    $form->postProcess();
    $this->assertIsRecur(NULL);
  }

  /**
   * Get a contribution form object for testing.
   *
   * @param array $submittedValues
   * @param array $params
   * @param int $formState
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getContributionForm(array $submittedValues = [], array $params = [], int $formState = FormWrapper::VALIDATED): FormWrapper {
    try {
      $this->ids['PriceSet']['membership'] = $params['priceSetID'] ?? $this->callAPISuccessGetValue('PriceSet', [
        'name' => 'default_membership_type_amount',
        'return' => 'id',
      ]);
      $this->ids['PriceField']['membership'] = PriceField::get(FALSE)->addWhere('price_set_id', '=', $this->ids['PriceSet']['membership'])->execute()->first()['id'];

      $paymentProcessor = $submittedValues['payment_processor_id'] = $this->paymentProcessorCreate([
        'payment_processor_type_id:name' => 'Dummy',
        'is_test' => 0,
      ]);
      $this->paymentProcessorId = $paymentProcessor;
      $this->supportPreApproval();

      $contributionPageParams = (array_merge($params, [
        'currency' => 'NZD',
        'goal_amount' => 6000,
        'is_pay_later' => 0,
        'is_monetary' => 1,
        'pay_later_text' => 'Front up',
        'pay_later_receipt' => 'Ta',
        'is_email_receipt' => 1,
        'payment_processor' => [$paymentProcessor],
        'amount_block_is_active' => 1,
      ]));
      $contributionPage = $this->contributionPageCreate($contributionPageParams);
      CRM_Price_BAO_PriceSet::addTo('civicrm_contribution_page', $contributionPage['id'], $this->ids['PriceSet']['membership']);

      $submittedValues = array_merge($this->getSubmitParams(), [
        'price_' . $this->ids['PriceField']['membership'] => $this->getPriceFieldValue($this->ids['MembershipType']['test']),
      ], $submittedValues);
      $submittedValues['id'] = (int) $contributionPage['id'];
      $form = $this->getTestForm('CRM_Contribute_Form_Contribution_Main', $submittedValues, ['id' => $submittedValues['id']]);
      $form->processForm($formState);
      return $form;
    }
    catch (CRM_Core_Exception $e) {
      $this->fail('Failed to prepare form' . $e->getMessage());
    }
  }

  /**
   * A custom greeting requires the corresponding custom text.
   *
   * @throws \CRM_Core_Exception
   */
  public function testFormRuleRequiresCustomGreeting(): void {
    $this->membershipTypeCreate(['minimum_fee' => 80]);
    $wrapper = $this->getContributionForm();
    $form = Invasive::get([$wrapper, 'form']);
    $customizedValue = CRM_Core_PseudoConstant::getKey('CRM_Contact_BAO_Contact', 'email_greeting_id', 'Customized');
    $fields = [
      'amount_other' => 10,
      'email_greeting' => $customizedValue,
    ];

    $errors = CRM_Contribute_Form_Contribution_Main::formRule($fields, [], $form);
    $this->assertArrayHasKey('email_greeting_custom', $errors);

    $errors = CRM_Contribute_Form_Contribution_Main::formRule($fields + ['email_greeting_custom' => 'Dear friend'], [], $form);
    $this->assertArrayNotHasKey('email_greeting_custom', $errors);
  }

  /**
   * Test expired priceset are not returned from buildPriceSet() Function.
   */
  public function testExpiredPriceSet(): void {
    $priceSetParams1 = [
      'name' => 'priceset',
      'title' => 'Priceset with Multiple Terms',
      'is_active' => 1,
      'extends:name' => ['CiviMember'],
      'financial_type_id' => $this->getFinancialTypeID('Member Dues'),
      'is_quick_config' => 1,
      'is_reserved' => 1,
    ];
    $priceSet = $this->createTestEntity('PriceSet', $priceSetParams1);

    // Create valid price field.
    $params = [
      'price_set_id' => $this->ids['PriceSet']['default'],
      'name' => 'test_valid_price_field',
      'label' => 'test valid price field',
      'html_type' => 'Radio',
      'is_enter_qty' => 1,
      'is_active' => 1,
    ];
    $priceField1 = $this->createTestEntity('PriceField', $params);

    // Create expired price field.
    $params = [
      'price_set_id' => $priceSet['id'],
      'name' => 'test_expired_price_field',
      'label' => 'test expired price field',
      'html_type' => 'Radio',
      'is_enter_qty' => 1,
      'is_active' => 1,
      'expire_on' => date('Y-m-d', strtotime('-1 days')),
    ];
    $priceField2 = $this->createTestEntity('PriceField', $params, 'expired');

    //Create price options.
    $this->membershipTypeCreate(['member_of_contact_id' => $this->organizationCreate()]);
    foreach ([$priceField1, $priceField2] as $priceField) {
      $priceFieldValueParams = [
        'price_field_id' => $priceField['id'],
        'name' => 'rye grass',
        'membership_type_id' => $this->ids['MembershipType']['test'],
        'label' => 'juicy and healthy',
        'amount' => 1,
        'membership_num_terms' => 2,
        'financial_type_id' => $this->getFinancialTypeID('Donation'),
      ];
      $this->callAPISuccess('PriceFieldValue', 'create', $priceFieldValueParams);
    }

    $form = $this->getContributionForm([], ['priceSetID' => $priceSet['id']]);
    $allFields = $form->getPriceFieldMetadata();
    $this->assertCount(1, $allFields);
    $field = current($allFields);
    $expectedValues = [
      'name' => 'test_valid_price_field',
      'label' => 'test valid price field',
      'html_type' => 'Radio',
      'is_enter_qty' => 1,
      'weight' => TRUE,
      'is_display_amounts' => TRUE,
      'options_per_line' => 1,
      'is_active' => TRUE,
      'active_on' => NULL,
      'expire_on' => NULL,
      'javascript' => NULL,
      'visibility_id:name' => 'public',
      'visibility_id' => 1,
      'is_required' => TRUE,
    ];
    foreach ($expectedValues as $key => $value) {
      $this->assertEquals($value, $field[$key]);
    }

    $option = reset($field['options']);
    $expectedValues = [
      'name' => 'rye grass',
      'label' => 'juicy and healthy',
      'amount' => 1,
      'weight' => 1,
      'membership_type_id' => $this->ids['MembershipType']['test'],
      'membership_num_terms' => 2,
      'is_default' => FALSE,
      'is_active' => TRUE,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'non_deductible_amount' => 0,
      'visibility_id' => '1',
    ];
    foreach ($expectedValues as $key => $value) {
      $this->assertEquals($value, $option[$key]);
    }

  }

  /**
   * A contact holding several concurrent memberships, offered as CheckBox
   * options on the renewal price set, should have every one of them
   * pre-ticked - not just the last one encountered while building the
   * price set.
   */
  public function testSetDefaultValuesPreTicksEveryRenewableMembership(): void {
    $contactID = $this->createLoggedInUser();
    $membershipTypeIDHeld1 = $this->membershipTypeCreate();
    $membershipTypeIDHeld2 = $this->membershipTypeCreate(['title' => 'Student'], 'student');
    $membershipTypeIDNotHeld = $this->membershipTypeCreate(['title' => 'Corporate'], 'corporate');

    $priceSet = $this->createMembershipCheckBoxPriceSet([
      $membershipTypeIDHeld1,
      $membershipTypeIDHeld2,
      $membershipTypeIDNotHeld,
    ]);

    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeIDHeld1]);
    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeIDHeld2]);

    $form = $this->getContributionForm([], ['priceSetID' => $priceSet['priceSetID']], FormWrapper::BUILT);
    $defaults = $form->getDefaultValues();

    $this->assertEquals([
      $priceSet['priceFieldValueIDs'][$membershipTypeIDHeld1] => 1,
      $priceSet['priceFieldValueIDs'][$membershipTypeIDHeld2] => 1,
    ], $defaults['price_' . $priceSet['priceFieldID']]);
  }

  /**
   * A lifetime membership can't be renewed, so it should not be pre-ticked
   * even though the contact holds it - unlike a held membership with a
   * fixed term, which should be.
   */
  public function testSetDefaultValuesExcludesLifetimeMembershipFromPreTick(): void {
    $contactID = $this->createLoggedInUser();
    $membershipTypeIDTerm = $this->membershipTypeCreate();
    $membershipTypeIDLifetime = $this->membershipTypeCreate(['title' => 'Life', 'duration_unit' => 'lifetime'], 'lifetime');

    $priceSet = $this->createMembershipCheckBoxPriceSet([
      $membershipTypeIDTerm,
      $membershipTypeIDLifetime,
    ]);

    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeIDTerm]);
    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeIDLifetime]);

    $form = $this->getContributionForm([], ['priceSetID' => $priceSet['priceSetID']], FormWrapper::BUILT);
    $defaults = $form->getDefaultValues();

    $this->assertEquals([
      $priceSet['priceFieldValueIDs'][$membershipTypeIDTerm] => 1,
    ], $defaults['price_' . $priceSet['priceFieldID']]);
  }

  /**
   * A membership inherited from an employer belongs to the employer, so it is
   * not offered to the employee as one of their own to renew.
   */
  public function testInheritedMembershipIsNotOfferedForRenewal(): void {
    $contactID = $this->createLoggedInUser();
    $membershipTypeIDOwn = $this->membershipTypeCreate();
    $membershipTypeIDInherited = $this->membershipTypeCreate([
      'title' => 'Corporate',
      'relationship_type_id' => [$this->getRelationshipTypeID('Employee of')],
      'relationship_direction' => ['b_a'],
    ], 'corporate');
    $priceSet = $this->createMembershipCheckBoxPriceSet([$membershipTypeIDOwn, $membershipTypeIDInherited]);

    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeIDOwn]);
    $employerID = $this->organizationCreate();
    // A current membership: only current memberships are inherited.
    $this->createTestEntity('Membership', [
      'contact_id' => $employerID,
      'membership_type_id' => $membershipTypeIDInherited,
    ], 'employer');
    $this->createTestEntity('Relationship', [
      'contact_id_a' => $contactID,
      'contact_id_b' => $employerID,
      'relationship_type_id:name' => 'Employee of',
    ]);

    $form = $this->getContributionForm([], ['priceSetID' => $priceSet['priceSetID']], FormWrapper::BUILT);

    $this->assertEquals([
      $priceSet['priceFieldValueIDs'][$membershipTypeIDOwn] => 1,
    ], $form->getDefaultValues()['price_' . $priceSet['priceFieldID']]);
  }

  /**
   * A renewal pre-fills membership custom fields from the membership being
   * renewed, not from the membership sharing its ID with the membership type.
   */
  public function testSetDefaultValuesUsesRenewedMembershipCustomData(): void {
    $customGroup = $this->createTestEntity('CustomGroup', ['title' => 'Renewal data', 'extends' => 'Membership']);
    $customField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $customGroup['id'],
      'label' => 'Renewal note',
      'data_type' => 'String',
      'html_type' => 'Text',
    ]);
    $fieldName = 'custom_' . $customField['id'];
    $membershipTypeID = $this->membershipTypeCreate();

    // Another member's membership gets the same ID as the membership type.
    CRM_Core_DAO::executeQuery('ALTER TABLE civicrm_membership AUTO_INCREMENT = ' . $membershipTypeID);
    $otherMembershipID = $this->contactMembershipCreate([
      'contact_id' => $this->individualCreate(),
      'membership_type_id' => $membershipTypeID,
      $fieldName => 'other member',
    ]);
    $this->assertSame($membershipTypeID, $otherMembershipID);

    $contactID = $this->createLoggedInUser();
    $this->contactMembershipCreate(['contact_id' => $contactID, 'membership_type_id' => $membershipTypeID, $fieldName => 'own value']);

    $priceSet = $this->createMembershipCheckBoxPriceSet([$membershipTypeID]);
    $profile = $this->createTestEntity('UFGroup', ['title' => 'Renewal profile', 'group_type' => 'Membership,Individual']);
    $this->createTestEntity('UFField', [
      'uf_group_id' => $profile['id'],
      'field_name' => $fieldName,
      'label' => 'Renewal note',
      'field_type' => 'Membership',
    ]);
    $contributionPage = $this->contributionPageCreate(['is_pay_later' => 1, 'is_monetary' => 0]);
    CRM_Price_BAO_PriceSet::addTo('civicrm_contribution_page', $contributionPage['id'], $priceSet['priceSetID']);
    $this->createTestEntity('MembershipBlock', [
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $contributionPage['id'],
      'is_active' => TRUE,
    ]);
    $this->createTestEntity('UFJoin', [
      'module' => 'CiviContribute',
      'weight' => 1,
      'uf_group_id' => $profile['id'],
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $contributionPage['id'],
    ]);
    $form = $this->getTestForm('CRM_Contribute_Form_Contribution_Main', [], ['id' => $contributionPage['id']]);
    $form->processForm(FormWrapper::BUILT);
    $this->assertSame('own value', $form->getDefaultValues()[$fieldName]);
  }

  /**
   * Create a price set, extending CiviMember, with a single CheckBox price
   * field offering the given membership types.
   *
   * @param int[] $membershipTypeIDs
   *
   * @return array
   *   ['priceSetID' => int, 'priceFieldID' => int, 'priceFieldValueIDs' => [membershipTypeID => priceFieldValueID]]
   */
  private function createMembershipCheckBoxPriceSet(array $membershipTypeIDs): array {
    $priceSet = $this->createTestEntity('PriceSet', [
      'name' => 'checkbox_membership',
      'title' => 'CheckBox Membership',
      'is_active' => 1,
      'extends' => CRM_Core_Component::getComponentID('CiviMember'),
      'financial_type_id:name' => 'Member Dues',
    ], 'checkboxMembership');

    $priceField = $this->createTestEntity('PriceField', [
      'price_set_id' => $priceSet['id'],
      'name' => 'membership_types',
      'label' => 'Membership Types',
      'html_type' => 'CheckBox',
      'is_active' => 1,
    ], 'checkboxMembership');

    $priceFieldValueIDs = [];
    foreach ($membershipTypeIDs as $membershipTypeID) {
      $priceFieldValue = $this->createTestEntity('PriceFieldValue', [
        'price_field_id' => $priceField['id'],
        'name' => 'membership_type_' . $membershipTypeID,
        'label' => 'Membership Type ' . $membershipTypeID,
        'amount' => 100,
        'membership_type_id' => $membershipTypeID,
        'membership_num_terms' => 1,
        'financial_type_id:name' => 'Member Dues',
        'is_active' => 1,
      ], 'checkboxMembership_' . $membershipTypeID);
      $priceFieldValueIDs[$membershipTypeID] = $priceFieldValue['id'];
    }

    return [
      'priceSetID' => $priceSet['id'],
      'priceFieldID' => $priceField['id'],
      'priceFieldValueIDs' => $priceFieldValueIDs,
    ];
  }

  /**
   * @param int|null $expected
   */
  protected function assertIsRecur(?int $expected): void {
    $isRecur = \Civi::$statics['CRM_Core_Payment_Dummy']['doPreApproval']['is_recur'] ?? NULL;
    $this->assertEquals($expected, $isRecur);
  }

  /**
   * Set the dummy processor to support preApproval.
   *
   * @throws \CRM_Core_Exception
   */
  protected function supportPreApproval(): void {
    $processors = CRM_Financial_BAO_PaymentProcessor::getAllPaymentProcessors('live');
    $cacheKey = 'CRM_Financial_BAO_Payment_Processor_live__' . CRM_Core_Config::domainID();
    foreach ($processors as $processor) {
      if ($processor['payment_processor_type'] === 'Dummy') {
        $processor['object']->setSupports(['PreApproval' => TRUE]);
      }
    }
    CRM_Utils_Cache::singleton()->set($cacheKey, $processors);
  }

}
