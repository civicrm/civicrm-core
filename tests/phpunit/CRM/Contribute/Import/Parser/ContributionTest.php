<?php
/**
 * @file
 * File for the \Civi\Import\ContributionParser class.
 */

use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\ContributionSoft;
use Civi\Api4\Country;
use Civi\Api4\DedupeRule;
use Civi\Api4\DedupeRuleGroup;
use Civi\Api4\Email;
use Civi\Api4\Import;
use Civi\Api4\Note;
use Civi\Api4\OptionValue;
use Civi\Api4\Payment;
use Civi\Api4\StateProvince;
use Civi\Api4\UserJob;
use Civi\Import\ContributionParser;

/**
 *  Test Contribution import parser.
 *
 * @package CiviCRM
 * @group headless
 * @group import
 */
class CRM_Contribute_Import_Parser_ContributionTest extends CiviUnitTestCase {
  use CRMTraits_Custom_CustomDataTrait;
  use CRMTraits_Import_ParserTrait;

  /**
   * Default entity for class.
   *
   * @var string
   */
  protected string $entity = 'Contribution';

  /**
   * Original value for background processing.
   *
   * @var bool
   */
  protected $enableBackgroundQueueOriginalValue;

  /**
   * @param string $action
   *
   * @return void
   * @throws \CRM_Core_Exception
   */
  public function updateContributionAction(string $action): void {
    $metadata = UserJob::get(FALSE)
      ->addWhere('id', '=', $this->userJobID)
      ->execute()->single()['metadata'];
    $metadata['entity_configuration']['Contribution']['action'] = $action;
    UserJob::update(FALSE)
      ->addValue('metadata', $metadata)
      ->addWhere('id', '=', $this->userJobID)
      ->execute();
  }

  protected function setUp(): void {
    parent::setUp();
    \Civi\Api4\Extension::enable(FALSE)->addWhere('key', '=', 'civiimport')->execute();
    $this->enableBackgroundQueueOriginalValue = Civi::settings()->get('enableBackgroundQueue');
  }

  /**
   * Cleanup function.
   *
   * @throws \CRM_Core_Exception
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_user_job', 'civicrm_queue', 'civicrm_queue_item', 'civicrm_campaign', 'civicrm_note'], TRUE);
    OptionValue::delete()->addWhere('name', '=', 'random')->execute();
    DedupeRule::delete()
      ->addWhere('rule_table', '!=', 'civicrm_email')
      ->addWhere('dedupe_rule_group_id.name', '=', 'IndividualUnsupervised')->execute();
    Civi::settings()->set('enableBackgroundQueue', $this->enableBackgroundQueueOriginalValue);
    foreach (['pledge.csv', 'contributions_update.csv'] as $csv) {
      if (file_exists(__DIR__ . '/data/' . $csv)) {
        unlink(__DIR__ . '/data/' . $csv);
      }
    }
    parent::tearDown();
  }

  /**
   * Test import parser will add contribution and soft contribution each for different contact.
   *
   * In this case primary contact and secondary contact both are identified by external identifier.
   *
   * @dataProvider getThousandSeparators
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportParserWithSoftCreditsByExternalIdentifier(string $thousandSeparator): void {
    $this->setCurrencySeparators($thousandSeparator);
    $mainContactID = $this->individualCreate([
      'first_name' => 'Contact',
      'last_name' => 'One',
      'external_identifier' => 'ext-1',
      'contact_type' => 'Individual',
    ]);
    $softCreditContactID = $this->individualCreate([
      'first_name' => 'Contact',
      'last_name' => 'Two',
      'external_identifier' => 'ext-2',
      'contact_type' => 'Individual',
    ]);

    $mapping = [
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.external_identifier'],
      ['name' => 'SoftCreditContact.external_identifier', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 1]]],
      ['name' => 'Contribution.note'],
    ];
    $this->importCSV('contributions_amount_validate.csv', $mapping);

    $contributionsOfMainContact = Contribution::get()->addWhere('contact_id', '=', $mainContactID)->execute();
    // Although there are 2 rows in the csv, 1 should fail each time due to conflicting money formats.
    $this->assertCount(1, $contributionsOfMainContact, 'Wrong number of contributions imported');
    $this->assertSame(1230.99, $contributionsOfMainContact->first()['total_amount']);
    $this->assertSame(1230.99, $contributionsOfMainContact->first()['net_amount']);
    $this->assertSame(0.0, $contributionsOfMainContact->first()['fee_amount']);

    $contributionsOfSoftContact = ContributionSoft::get()->addWhere('contact_id', '=', $softCreditContactID)->execute();
    $this->assertCount(1, $contributionsOfSoftContact, 'Contribution Soft not added for primary contact');
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $this->assertSame(1, $dataSource->getRowCount([CRM_Import_Parser::ERROR]));
    $this->assertSame(1, $dataSource->getRowCount([\CRM_Import_Parser::SOFT_CREDIT]));
    $this->assertSame(1, $dataSource->getRowCount([CRM_Import_Parser::VALID]));
  }

  /**
   * Test import parser can add to a soft credit contact of a different type.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportParserWithSoftCreditDifferentContactType(): void {
    $mainContactID = $this->individualCreate([
      'first_name' => 'Contact',
      'last_name' => 'One',
      'email' => 'harry@example.com',
      'external_identifier' => 'ext-1',
      'contact_type' => 'Individual',
    ]);
    $softCreditContactID = $this->organizationCreate([
      'organization_name' => 'The firm',
      'external_identifier' => 'ext-2',
      'email_primary.email' => 'the-firm@example.com',
      'contact_type' => 'Organization',
    ]);

    $mapping = [
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => ''],
      ['name' => ''],
      ['name' => 'Contact.email_primary.email'],
      ['name' => 'SoftCreditContact.email_primary.email', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 1]]],
    ];
    $this->importCSV('contributions_amount_validate.csv', $mapping, [], 'create', ['SoftCreditContact' => ['dedupe_rule' => ['OrganizationUnsupervised'], 'contact_type' => 'Organization', 'action' => 'save']]);

    $contributionsOfMainContact = Contribution::get()->addWhere('contact_id', '=', $mainContactID)->execute();
    // Although there are 2 rows in the csv, 1 should fail each time due to conflicting money formats.
    $this->assertCount(1, $contributionsOfMainContact, 'Wrong number of contributions imported');

    $contributionsOfSoftContact = ContributionSoft::get()->addWhere('contact_id', '=', $softCreditContactID)->execute();
    $this->assertCount(1, $contributionsOfSoftContact, 'Contribution Soft not added for primary contact');
  }

  /**
   * Test importing a payment field (pan_truncation).
   *
   * We also check that if the total_amount is modified in a pre hook on the
   * contribution that is reflected in the payment.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentTypeLabel(): void {
    $this->addRandomOption();
    $contactID = $this->individualCreate();

    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.payment_instrument_id' => 'Check'];
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['Contribution.contact_id' => $contactID]);
    $this->assertSame('Check', $contribution['payment_instrument']);

    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.payment_instrument_id' => 'not at all random'];
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $contactID, 'payment_instrument_id' => 'random']);
    $this->assertSame('not at all random', $contribution['payment_instrument']);
  }

  /**
   * Test payment field is imported (pan_truncation).
   *
   * Also test that if the amount is altered by a hook the altered amount is used
   * to create the contribution.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPaymentField(): void {
    \Civi::dispatcher()->addListener('hook_civicrm_pre', [__CLASS__, 'preHook'], 100);

    $values = [
      'Contribution.contact_id' => $this->individualCreate([], 'donor'),
      'Contribution.total_amount' => 10,
      'Contribution.financial_type_id' => 'Donation',
      'Contribution.payment_instrument_id' => 'Credit Card',
      'Payment.pan_truncation' => 567,
    ];
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['Contribution.contact_id' => $this->ids['Contact']['donor']]);
    $this->assertSame('Credit Card', $contribution['payment_instrument']);
    // Changed from 10 to 9 in the hook.
    $this->assertSame('9.00', $contribution['total_amount']);

    $payment = Payment::get()
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('567', $payment['pan_truncation']);
    $this->assertSame(9.0, $payment['total_amount']);
  }

  public static function preHook($event): void {
    if ($event->entity === 'Contribution' && $event->action === 'create') {
      // Alter the amount in the hook to simulate a currency adjustment.
      // We want to check the payment is made for the adjusted amount.
      $line = &$event->params['line_item'][0][0];
      $event->params['total_amount'] = $line['line_total'] = $line['line_total_inclusive'] = $line['unit_price'] = 9;
    }
  }

  /**
   * Test handling of contribution statuses.
   *
   * @throws \CRM_Core_Exception
   */
  public function testContributionStatusLabel(): void {
    $contactID = $this->individualCreate();
    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.payment_instrument_id' => 'Check', 'Contribution.contribution_status_id' => 'Pending'];
    // Note that the expected result should logically be CRM_Import_Parser::valid but writing test to reflect not fix here
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $contactID]);
    $this->assertSame('Pending Label**', $contribution['contribution_status']);

    $this->addRandomOption('contribution_status');
    $values['Contribution.contribution_status_id'] = 'not at all random';
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $contactID, 'contribution_status_id' => 'random']);
    $this->assertSame('not at all random', $contribution['contribution_status']);

    $values['Contribution.contribution_status_id'] = 'just say no';
    $this->runImport($values, 'create');
    $this->callAPISuccessGetCount('Contribution', ['contact_id' => $contactID], 2);

    // Per https://lab.civicrm.org/dev/core/issues/1285 it's a bit arguable but Ok we can support id...
    $values['Contribution.contribution_status_id'] = 3;
    $this->runImport($values, 'create');
    $this->callAPISuccessGetCount('Contribution', ['contact_id' => $contactID, 'contribution_status_id' => 3], 1);

  }

  /**
   * Test that when a contribution is merged to a deleted contact the kept contact is used.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportToMergedContact(): void {
    $contactID = $this->individualCreate();
    $contactID2 = $this->individualCreate();
    Contact::mergeDuplicates()
      ->setContactId($contactID2)
      ->setDuplicateId($contactID)
      ->execute();
    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.payment_instrument_id' => 'Check', 'Contribution.contribution_status_id' => 'Pending'];
    $this->runImport($values, 'create');
    $contribution = Contribution::get()
      ->addWhere('contact_id', '=', $contactID2)
      ->execute();
    $this->assertCount(1, $contribution);

    // Fully delete the trashed contact, the new contact should still be found.
    Contact::delete(FALSE)
      ->setUseTrash(FALSE)
      ->addWhere('id', '=', $contactID)
      ->execute();
    $this->runImport($values, 'create');
    $contribution = Contribution::get()
      ->addWhere('contact_id', '=', $contactID2)
      ->execute();
    $this->assertCount(2, $contribution);
  }

  /**
   * Test the an import can be done based on saved configuration in the UserJob.
   *
   * This also demonstrates some advanced import handling that the quickForm
   * layer does not support but if you can get the config INTO the user_job
   * table it runs... (ie via the angular form).
   *
   * These features are
   *  - default_value for each field.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportFromUserJobConfiguration(bool $isBackGroundProcessing): void {
    Civi::settings()->set('enableBackgroundQueue', $isBackGroundProcessing);
    $this->createLoggedInUser();
    $importMappings = [
      ['name' => 'Contact.organization_name'],
      ['name' => 'Contact.legal_name'],
      ['name' => 'Contribution.total_amount'],
      // Note that default_value is supported via the parser and the angular form
      // but there is no way to enter it on the quick form.
      ['name' => 'Contribution.financial_type_id', 'default_value' => 'Donation'],
      ['name' => 'Contact.source'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contact.external_identifier'],
      ['name' => 'SoftCreditContact.email_primary.email', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      ['name' => 'SoftCreditContact.first_name', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      ['name' => 'SoftCreditContact.last_name', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      [],
    ];
    $submittedValues = $this->doUserJobImport($importMappings);

    $this->submitPreviewForm($submittedValues);
    $row = $this->getDataSource()->getRow();
    // a valid status here means it has been able to incorporate the default_value.
    $this->assertSame('soft_credit_imported', $row['_status']);
  }

  /**
   * @param array $importMappings
   *
   * @return array
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function doUserJobImport(array $importMappings): array {
    $submittedValues = [
      'skipColumnHeader' => TRUE,
      'fieldSeparator' => ',',
      'dataSource' => 'CRM_Import_DataSource_CSV',
    ];
    $this->submitDataSourceForm('soft_credit_extended.csv', $submittedValues);
    $metadata = UserJob::get()->addWhere('id', '=', $this->userJobID)->addSelect('metadata')->execute()->first()['metadata'];
    $metadata['import_mappings'] = $importMappings;
    $metadata['entity_configuration'] = [
      'Contribution' => ['action' => 'create'],
      'Contact' => [
        'action' => 'create',
        'contact_type' => 'Organization',
        'dedupe_rule' => ['OrganizationUnsupervised'],
      ],
      'SoftCreditContact' => [
        'contact_type' => 'Individual',
        'action' => 'create',
        'dedupe_rule' => ['IndividualSupervised'],
        'soft_credit_type_id' => 1,
      ],
    ];
    UserJob::update()->addWhere('id', '=', $this->userJobID)
      ->setValues(['metadata' => $metadata])->execute();
    $wrapper = $this->getMapFieldForm($submittedValues);
    $wrapper->processForm(\Civi\Test\FormWrapper::VALIDATED);
    $this->assertEquals([], $wrapper->getValidationOutput());
    $wrapper->postProcess();
    $this->getPreviewForm($submittedValues)->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
    return $submittedValues;
  }

  /**
   * Test the an import can be done based on saved configuration in the UserJob.
   *
   * This also demonstrates some advanced import handling that the quickForm
   * layer does not support but if you can get the config INTO the user_job
   * table it runs... (ie via the angular form).
   *
   * These features are
   *  - default_value for each field.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportFromUserJobConfigurationInvalidCountry(bool $isBackGroundProcessing): void {
    Civi::settings()->set('enableBackgroundQueue', $isBackGroundProcessing);
    $this->createLoggedInUser();
    $importMappings = [
      ['name' => 'Contact.organization_name'],
      ['name' => 'Contact.legal_name'],
      ['name' => 'Contribution.total_amount'],
      // Note that default_value is supported via the parser and the angular form
      // but there is no way to enter it on the quick form.
      ['name' => 'Contribution.financial_type_id', 'default_value' => 'Donation'],
      ['name' => 'Contact.source'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contact.external_identifier'],
      ['name' => 'SoftCreditContact.email_primary.email', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      ['name' => 'SoftCreditContact.first_name', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      ['name' => 'SoftCreditContact.last_name', 'entity_data' => ['soft_credit' => ['soft_credit_type_id' => 5]]],
      ['name' => 'Contact.address_primary.country_id', 'default_value' => 'Naha'],
    ];
    $this->doUserJobImport($importMappings);
    $row = $this->getDataSource()->getRow();
    $this->assertSame('ERROR', $row['_status']);
    $this->assertSame('Invalid value for field(s) : Contact Country', $row['_status_message']);
  }

  /**
   * Test dates are parsed.
   */
  public function testParsedCustomDates(): void {
    $this->createCustomGroupWithFieldOfType([], 'date');
    $this->individualCreate(['external_identifier' => 'ext-1']);
    $mapping = [
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.external_identifier'],
      ['name' => 'Contribution.' . $this->getCustomFieldName('date', 4)],
    ];
    $this->importCSV('contributions_date_validate.csv', $mapping, ['dateFormats' => 32]);
    $contribution = $this->callAPISuccessGetSingle('Contribution', []);
    $this->assertSame('2019-10-26 00:00:00', $contribution['receive_date']);
    $this->assertSame('2019-10-20 00:00:00', $contribution[$this->getCustomFieldName('date')]);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testParsedCustomOption(): void {
    $contactID = $this->individualCreate();
    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.payment_instrument_id' => 'Check', 'Contribution.contribution_status_id' => 'Pending'];
    // Note that the expected result should logically be CRM_Import_Parser::valid but writing test to reflect not fix here
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccess('Contribution', 'getsingle', ['contact_id' => $contactID]);
    $this->createCustomGroupWithFieldOfType([], 'radio');
    $values['Contribution.id'] = $contribution['id'];
    $values['Contribution.' . $this->getCustomFieldName('radio', 4)] = 'Red Testing';
    unset(Civi::$statics['CRM_Core_BAO_OptionGroup']);
    $this->runImport($values, 'update');
    $contribution = $this->callAPISuccess('Contribution', 'get', ['contact_id' => $contactID, $this->getCustomFieldName('radio') => 'Red Testing']);
    $this->assertSame('5', $contribution['values'][$contribution['id']]['custom_' . $this->ids['CustomField']['radio']]);
  }

  /**
   * Test importing to a pledge.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPledgeImport(): void {
    $contactID = $this->individualCreate(['email' => 'mum@example.com']);
    $pledgeID = $this->pledgeCreate(['contact_id' => $contactID]);
    // The csv references the pledge by id, so it is written once the pledge exists.
    file_put_contents(__DIR__ . '/data/pledge.csv', "Email,Amount,Pledge ID,Receive date,Financial Type\nmum@example.com,20,$pledgeID,2022-01-07,Donation\n");
    $this->importCSV('pledge.csv', [
      ['name' => 'Contact.email_primary.email'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'pledge_id'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
    ]);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $this->assertSame(1, $dataSource->getRowCount([\CRM_Import_Parser::PLEDGE_PAYMENT]), $dataSource->getRow()['_status_message']);
    $this->assertSame(1, $dataSource->getRowCount([CRM_Import_Parser::VALID]));
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['contact_id' => $contactID]);
    $this->callAPISuccessGetSingle('PledgePayment', ['pledge_id' => $pledgeID, 'contribution_id' => $contribution['id']]);
  }

  /**
   * Test phone is included if it is part of dedupe rule.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPhoneMatchOnContact(): void {
    // Update existing unsupervised rule, change to general.
    $unsupervisedRuleGroup = $this->callAPISuccess('RuleGroup', 'getsingle', [
      'used' => 'Unsupervised',
      'contact_type' => 'Individual',
    ]);
    $this->callAPISuccess('RuleGroup', 'create', [
      'id' => $unsupervisedRuleGroup['id'],
      'used' => 'General',
    ]);

    // Create new unsupervised rule with Phone field.
    $ruleGroup = $this->callAPISuccess('RuleGroup', 'create', [
      'contact_type' => 'Individual',
      'threshold' => 10,
      'used' => 'Unsupervised',
      'name' => 'MatchingPhone',
      'title' => 'Matching Phone',
      'is_reserved' => 0,
    ]);
    $this->callAPISuccess('Rule', 'create', [
      'dedupe_rule_group_id' => $ruleGroup['id'],
      'rule_table' => 'civicrm_phone',
      'rule_weight' => 10,
      'rule_field' => 'phone_numeric',
    ]);
    $parser = new ContributionParser();
    $parser->setUserJobID($this->getUserJobID());
    $fields = $parser->getFieldsMetadata();
    $this->assertArrayHasKey('Contact.phone_primary.phone', $fields);
    $this->callAPISuccess('RuleGroup', 'create', [
      'id' => $unsupervisedRuleGroup['id'],
      'used' => 'Unsupervised',
    ]);
    DedupeRule::delete()->addWhere('dedupe_rule_group_id', '=', $ruleGroup['id'])->execute();
    DedupeRuleGroup::delete()->addWhere('id', '=', $ruleGroup['id'])->execute();
  }

  /**
   * Test custom multi-value checkbox field is imported properly.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCustomSerializedCheckBox(): void {
    $this->createCustomGroupWithFieldOfType([], 'checkbox');
    $customField = $this->getCustomFieldName('checkbox', 4);
    $contactID = $this->individualCreate();
    $values = ['Contribution.contact_id' => $contactID, 'Contribution.total_amount' => 10, 'Contribution.financial_type_id' => 'Donation', 'Contribution.' . $customField => 'L,V'];
    $this->runImport($values, 'create');
    $initialContribution = Contribution::get()->addWhere('contact_id', '=', $contactID)
      ->addSelect($customField)
      ->execute()->first();
    $this->assertContains('L', $initialContribution[$customField], 'Contribution Duplicate Skip Import contains L');
    $this->assertContains('V', $initialContribution[$customField], 'Contribution Duplicate Skip Import contains V');

    // Now update.
    $values['Contribution.id'] = $initialContribution['id'];
    $values['Contribution.' . $customField] = 'V';
    $this->runImport($values, 'update');

    $updatedContribution = Contribution::get()->addWhere('id', '=', $initialContribution['id'])
      ->addSelect($customField)
      ->execute()->first();

    $this->assertNotContains('L', $updatedContribution[$customField], 'Contribution Duplicate Update Import does not contain L');
    $this->assertContains('V', $updatedContribution[$customField], 'Contribution Duplicate Update Import contains V');

  }

  /**
   * Test the full form-flow import.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportNoMatch() :void {
    $dataSource = $this->importContributionsDotCSV();
    $row = $dataSource->getRow();
    $this->assertSame('ERROR', $row['_status']);
    $this->assertSame('No matching Contact found', $row['_status_message']);
  }

  /**
   * Test that both the form flow & the api import trim spaces for csv files.
   *
   * In this case state_province_id is ' ' which has to be trimmed to '' or
   * it will be picked up as an invalid state during import
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportSpaceForState() :void {
    $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Bob', 'external_identifier' => 'bob']);
    $this->importCSV('contributions_need_trim.csv', [
      ['name' => 'Contact.external_identifier'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.email_primary.email'],
      ['name' => 'Contact.address_primary.state_province_id'],
      ['name' => 'Contribution.source'],
      ['name' => 'Contribution.note'],
      [],
    ]);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $row = $dataSource->getRow();
    $this->assertSame('IMPORTED', $row['_status']);

    // Now update it to 'NEW' and try again using the api to import.
    Import::update($this->userJobID)->setValues(['_status' => 'NEW', '_entity_id' => NULL])
      ->addWhere('_status', '=', 'IMPORTED')->execute();
    Import::import($this->userJobID)->execute();

    $row = Import::get($this->userJobID)->execute()->first();
    $this->assertSame('IMPORTED', $row['_status'], $row['_status_message']);
  }

  /**
   * Test the contact's state is resolved using the imported country.
   *
   * 'ON' is a province in Canada, Namibia and Nigeria, so it is resolved using
   * the country in the row, or the site default country if there is none. A
   * state that is not in the imported country is reported as invalid.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportStateProvince(): void {
    $canadaID = Country::get(FALSE)->addWhere('iso_code', '=', 'CA')->execute()->single()['id'];
    Civi::settings()->set('defaultContactCountry', $canadaID);
    $stateIDs = StateProvince::get(FALSE)
      ->addWhere('country_id', '=', $canadaID)
      ->addWhere('name', 'IN', ['Ontario', 'British Columbia'])
      ->execute()->column('id', 'name');
    $externalIdentifiers = ['ontario', 'british_columbia', 'no_country', 'wrong_country_abbreviation', 'wrong_country_name'];
    foreach ($externalIdentifiers as $externalIdentifier) {
      $this->createTestEntity('Contact', [
        'contact_type' => 'Individual',
        'first_name' => $externalIdentifier,
        'external_identifier' => $externalIdentifier,
      ], $externalIdentifier);
    }

    $this->importCSV('contributions_state_province.csv', [
      ['name' => 'Contact.external_identifier'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.address_primary.state_province_id'],
      ['name' => 'Contact.address_primary.country_id'],
    ], [], 'create', ['Contact' => ['action' => 'save']]);

    $rows = Import::get($this->userJobID)->addOrderBy('_id')->execute();
    $this->assertSame(['IMPORTED', 'IMPORTED', 'IMPORTED', 'ERROR', 'ERROR'], $rows->column('_status'));
    $savedStates = Address::get(FALSE)
      ->addSelect('state_province_id', 'contact_id.external_identifier')
      ->addWhere('contact_id.external_identifier', 'IN', $externalIdentifiers)
      ->addOrderBy('id')
      ->execute()->column('state_province_id', 'contact_id.external_identifier');
    $this->assertSame([
      'ontario' => $stateIDs['Ontario'],
      'british_columbia' => $stateIDs['British Columbia'],
      'no_country' => $stateIDs['Ontario'],
    ], $savedStates);
  }

  /**
   * Test the full form-flow import.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportMatch() :void {
    $this->individualCreate(['email' => 'mum@example.com']);
    $this->importContributionsDotCSV();
    $contribution = Contribution::get()->execute()->first();
    $this->assertSame('Word of mouth', $contribution['source']);
    $note = Note::get()
      ->addWhere('entity_id', '=', $contribution['id'])
      ->addWhere('entity_table', '=', 'civicrm_contribution')->execute()->first();
    $this->assertSame('Call him back', $note['note']);

    // Now change the note & re-do it. The same note should be updated.
    Note::update()
      ->addWhere('entity_id', '=', $contribution['id'])
      ->addValue('note', 'changed')
      ->execute();
    $this->importContributionsDotCSV([], 'update');
    $note = Note::get()
      ->addWhere('entity_id', '=', $contribution['id'])
      ->addWhere('entity_table', '=', 'civicrm_contribution')->execute()->first();
    $this->assertSame('Call him back', $note['note']);

  }

  /**
   * Test using a rule that matches the first matching contact.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportMatchFirst() :void {
    $this->individualCreate(['email' => 'mum@example.com'], 'mum');
    $this->individualCreate(['email' => 'mum@example.com'], 'mum2');
    $this->importContributionsDotCSV([], 'create', ['Contact' => ['dedupe_rule' => 'IndividualUnsupervised.first']]);
    $contribution = Contribution::get()->execute()->first();
    $this->assertTrue(in_array($contribution['contact_id'], [$this->ids['Contact']['mum'], $this->ids['Contact']['mum2']]));
  }

  /**
   * Test whether importing a contribution using email match will match a non-primary.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportMatchNonPrimary(): void {
    $anthony = $this->individualCreate();
    Email::create()->setValues([
      'contact_id' => $anthony,
      'location_type_id:name' => 'Billing',
      'is_primary' => FALSE,
      'email' => 'mum@example.com',
    ])->execute();
    $this->importContributionsDotCSV();
    $contribution = Contribution::get()->execute()->first();
    $this->assertEquals($anthony, $contribution['contact_id']);
  }

  /**
   * Test import parser will pass MapField validation with rules including email and a custom field.
   *
   * @dataProvider validateData
   */
  public function testValidateMappingWithCustomDedupeRule($data): void {
    $this->addToDedupeRule();
    $mappings = [
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contribution.total_amount'],
    ];
    foreach ($data['fields'] as $field) {
      $mappings[] = ['name' => ($field === 'custom' ? 'Contact.' . $this->getCustomFieldName('text', 4) : $field)];
    }
    $contactType = 'Individual';
    $this->submitDataSourceForm('contributions.csv');
    $this->updateJobMetadata($mappings, $contactType, ['IndividualUnsupervised']);
    $wrapper = $this->getMapFieldForm();
    $wrapper->processForm(\Civi\Test\FormWrapper::VALIDATED);
    $this->assertEquals($data['valid'], empty($wrapper->getValidationOutput()), print_r($wrapper->getValidationOutput(), TRUE));
  }

  /**
   * Get data to test validation on.
   *
   * Enough is email or any combo of first_name, last_name, custom field.
   *
   * @return array
   */
  public static function validateData(): array {
    return [
      'email_first_name_last_name' => [['fields' => ['Contact.email_primary.email', 'Contact.first_name', 'Contact.last_name'], 'valid' => TRUE]],
      'email_last_name' => [['fields' => ['Contact.email_primary.email', 'Contact.last_name'], 'valid' => TRUE]],
      'email_first_name' => [['fields' => ['Contact.email_primary.email', 'Contact.first_name'], 'valid' => TRUE]],
      'first_name_last_name' => [['fields' => ['Contact.first_name', 'Contact.last_name'], 'valid' => TRUE]],
      'email' => [['fields' => ['Contact.email_primary.email'], 'valid' => TRUE]],
      'first_name' => [['fields' => ['Contact.first_name'], 'valid' => FALSE]],
      'last_name' => [['fields' => ['Contact.last_name'], 'valid' => FALSE]],
      'last_name_custom' => [['fields' => ['Contact.last_name', 'custom'], 'valid' => TRUE]],
      'first_name_custom' => [['fields' => ['Contact.first_name', 'custom'], 'valid' => TRUE]],
      'custom' => [['fields' => ['custom'], 'valid' => FALSE]],
      'first_name_street_address' => [['fields' => ['Contact.address_primary.street_address', 'first_name'], 'valid' => TRUE]],
    ];
  }

  /**
   * Test that a trxn_id is enough in update mode to void the total_amount requirement.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportFieldsNotRequiredWithTrxnID(): void {
    $this->individualCreate(['email' => 'mum@example.com']);
    $this->campaignCreate();
    $this->callAPISuccess('System', 'flush', []);
    $fieldMappings = [
      ['name' => 'Contact.first_name'],
      ['name' => ''],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.email_primary.email'],
      ['name' => ''],
      ['name' => ''],
      ['name' => 'Contribution.trxn_id'],
      ['name' => 'Contribution.campaign_id'],
      ['name' => 'Contribution.contact_id'],
    ];
    // First we try to create without total_amount mapped.
    // It will fail in create mode as total_amount is required for create.
    $this->submitDataSourceForm('contributions.csv');
    $this->updateJobMetadata($fieldMappings, 'Individual', ['IndividualUnsupervised']);
    $wrapper = $this->getMapFieldForm([
      'mapper' => $this->getMapperFromFieldMappings($fieldMappings),
      'contactType' => 'Individual',
    ]);
    $wrapper->processForm(\Civi\Test\FormWrapper::VALIDATED);
    $this->assertEquals(['_qf_default' => 'Missing required field: Total Amount'], $wrapper->getValidationOutput());

    // Now we add in total amount - it works in create mode.
    $fieldMappings[1]['name'] = 'Contribution.total_amount';
    $this->importCSV('contributions.csv', $fieldMappings);

    $row = $this->getDataSource()->getRows()[0];
    $this->assertSame('IMPORTED', $row[11]);
    $contribution = Contribution::get()->addSelect('source', 'id')->execute()->first();
    $this->assertEmpty($contribution['source']);

    // Now we re-import as an update, only setting the 'source' field.
    $fieldMappings = [
      ['name' => ''],
      ['name' => ''],
      ['name' => ''],
      ['name' => ''],
      ['name' => ''],
      ['name' => ''],
      ['name' => 'Contribution.source'],
      ['name' => 'Contribution.trxn_id'],
      ['name' => 'Contribution.campaign_id'],
    ];
    $this->importCSV('contributions.csv', $fieldMappings, [], 'update');

    $row = $this->getDataSource()->getRows()[0];
    $this->assertSame('IMPORTED', $row[11]);
    $contribution = Contribution::get()->addSelect('source', 'id')->execute()->first();
    $this->assertSame('Call him back', $contribution['source']);
  }

  /**
   * Test that campaign_id is properly validated.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportFieldsValidateCampaignID(): void {
    $this->individualCreate(['email' => 'mum@example.com']);
    $this->campaignCreate();
    $this->callApiV3Success('System', 'flush', []);
    $fieldMappings = [
      ['name' => 'Contact.first_name'],
      ['name' => ''],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.email_primary.email'],
      ['name' => ''],
      ['name' => ''],
      ['name' => 'Contribution.trxn_id'],
      ['name' => 'Contribution.campaign_id'],
    ];
    // First we try to create without total_amount mapped.
    // It will fail in create mode as total_amount is required for create.
    $this->submitDataSourceForm('contributions_bad_campaign.csv');
    $this->updateJobMetadata($fieldMappings, 'Individual');
    $wrapper = $this->getMapFieldForm();
    $wrapper->processForm(\Civi\Test\FormWrapper::VALIDATED);
    $this->assertNotEmpty($wrapper->getValidationOutput());

    // Now we add in total amount - it works in create mode.
    $fieldMappings[1]['name'] = 'Contribution.total_amount';
    $submittedValues = [
      'skipColumnHeader' => TRUE,
      'fieldSeparator' => ',',
      'contactType' => 'Individual',
      'mapper' => $this->getMapperFromFieldMappings($fieldMappings),
      'dataSource' => 'CRM_Import_DataSource_CSV',
      'file' => ['name' => 'contributions_bad_campaign.csv'],
      'dateFormats' => CRM_Utils_Date::DATE_yyyy_mm_dd,
      'groups' => [],
    ];
    $this->submitDataSourceForm('contributions_bad_campaign.csv', $submittedValues);
    $this->updateJobMetadata($fieldMappings, 'Individual');
    $wrapper = $this->getMapFieldForm($submittedValues);
    $this->updateContributionAction('update');
    $wrapper->processForm(\Civi\Test\FormWrapper::VALIDATED);
    $this->assertEquals([], $wrapper->getValidationOutput());
    $wrapper->postProcess();
    $this->getPreviewForm($submittedValues)->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
    $row = $this->getDataSource()->getRows()[0];
    $this->assertSame('ERROR', $row[10]);
    $this->assertSame('Invalid value for field(s) : Contribution Campaign', $row[11]);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testImportWithMatchByExternalIdentifier() :void {
    CRM_Core_DAO::executeQuery('ALTER TABLE civicrm_contact AUTO_INCREMENT = 1000000');

    $contactRubyParams = [
      'first_name' => 'Ruby',
      'external_identifier' => 'ruby',
      'contact_type' => 'Individual',
    ];
    $contactSapphireParams = [
      'first_name' => 'Sapphire',
      'external_identifier' => 'sapphire',
      'contact_type' => 'Individual',
    ];
    $contactRubyId = $this->individualCreate($contactRubyParams);
    $contactSapphireId = $this->individualCreate($contactSapphireParams);

    // make sure we're testing dev/core#3784
    $this->assertSame('1', substr($contactRubyId, 0, 1));
    $this->assertSame('1', substr($contactSapphireId, 0, 1));

    $mapping = [
      ['name' => 'Contact.external_identifier'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
    ];
    $this->importCSV('contributions_match_external_id.csv', $mapping);

    $contributionsOfRuby = Contribution::get()
      ->addWhere('contact_id', '=', $contactRubyId)->execute();
    $contributionsOfSapphire = Contribution::get()
      ->addWhere('contact_id', '=', $contactSapphireId)->execute();

    $this->assertCount(1, $contributionsOfRuby, 'Wrong number of contributions imported');
    $this->assertCount(1, $contributionsOfSapphire, 'Wrong number of contributions imported');
    $this->assertSame(22222.0, $contributionsOfRuby->first()['total_amount']);
    $this->assertSame(5.0, $contributionsOfSapphire->first()['total_amount']);

    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    $this->assertSame(0, $dataSource->getRowCount([CRM_Import_Parser::ERROR]));
    $this->assertSame(2, $dataSource->getRowCount([CRM_Import_Parser::VALID]));
  }

  /**
   * A PHP error while validating one row marks that row as failed and the other rows are imported.
   *
   * @throws \CRM_Core_Exception
   */
  public function testValidateRowErrorDoesNotAbortImport(): void {
    $this->setUpRowErrorImport('validate', 'sapphire');
    $this->importCSV('contributions_match_external_id.csv', $this->getRowErrorMapping());
    $rows = (array) Import::get($this->userJobID)->addOrderBy('_id')->execute();
    $this->assertEquals(['ERROR', 'Ruh-roh'], [$rows[0]['_status'], $rows[0]['_status_message']]);
    $this->assertSame('IMPORTED', $rows[1]['_status'], $rows[1]['_status_message']);
  }

  /**
   * A PHP error while importing one row is recorded against that row, by the queue and by the api import action.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportRowErrorDoesNotAbortImport(): void {
    $this->setUpRowErrorImport('import', 'ruby');
    $this->importCSV('contributions_match_external_id.csv', $this->getRowErrorMapping());
    $rows = (array) Import::get($this->userJobID)->addOrderBy('_id')->execute();
    $this->assertSame('IMPORTED', $rows[0]['_status'], $rows[0]['_status_message']);
    $this->assertEquals(['ERROR', 'Ruh-roh'], [$rows[1]['_status'], $rows[1]['_status_message']]);

    Import::update($this->userJobID)->setValues(['_status' => 'NEW', '_status_message' => '', '_entity_id' => NULL])
      ->addWhere('_id', '>', 0)->execute();
    Import::import($this->userJobID)->execute();
    $rows = (array) Import::get($this->userJobID)->addOrderBy('_id')->execute();
    $this->assertSame('IMPORTED', $rows[0]['_status'], $rows[0]['_status_message']);
    $this->assertEquals(['ERROR', 'Ruh-roh'], [$rows[1]['_status'], $rows[1]['_status_message']]);
  }

  /**
   * Create the contacts for contributions_match_external_id.csv and fail one row with a PHP error.
   *
   * @param string $context
   *   The importAlterMappedRow context to fail in, validate or import.
   * @param string $externalIdentifier
   *   The row to fail.
   */
  private function setUpRowErrorImport(string $context, string $externalIdentifier): void {
    $this->individualCreate(['external_identifier' => 'ruby']);
    $this->individualCreate(['external_identifier' => 'sapphire']);
    CRM_Utils_Hook::singleton()->setHook('civicrm_importAlterMappedRow', function($importType, $hookContext, &$mappedRow, $rowValues) use ($context, $externalIdentifier) {
      if ($hookContext === $context && in_array($externalIdentifier, $rowValues, TRUE)) {
        throw new TypeError('Ruh-roh');
      }
    });
  }

  /**
   * @return array
   */
  private function getRowErrorMapping(): array {
    return [
      ['name' => 'Contact.external_identifier'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
    ];
  }

  /**
   * Run the import parser.
   *
   * @param array $originalValues
   *
   * @param string $action
   * @param array $mappings
   * @param array|null $fields
   *   Array of field names. Will be calculated from $originalValues if not passed in.
   *
   * @throws \CRM_Core_Exception
   */
  protected function runImport(array $originalValues, string $action, array $mappings = [], ?array $fields = NULL): void {
    if (!$fields) {
      $fields = array_keys($originalValues);
    }
    if ($mappings) {
      $importMappings = $this->getMapperFromFieldMappings($mappings);
    }
    else {
      $importMappings = [];
      foreach ($fields as $field) {
        $importMappings[] = ['name' => $field];
      }
    }
    $values = array_values($originalValues);
    $parser = new ContributionParser();
    $this->userJobID = $this->getUserJobID([], $importMappings);
    $parser->setUserJobID($this->userJobID);
    $this->updateContributionAction($action);
    $parser->init();
    try {
      $parser->validateValues($values);
      $parser->import($values);
    }
    catch (CRM_Core_Exception $e) {
      // Validation failed.
    }
  }

  /**
   * @param array $submittedValues
   * @param array $importMappings
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  protected function getUserJobID(array $submittedValues = [], array $importMappings = []): int {
    $isCsv = ($submittedValues['dataSource'] ?? NULL) === 'CRM_Import_DataSource_CSV';
    if (!$isCsv && !empty($submittedValues['mapper']) && empty($submittedValues['sqlQuery'])) {
      $submittedValues['sqlQuery'] = 'SELECT ';
      $submittedClauses = [];
      foreach ($submittedValues['mapper'] as $field) {
        $submittedClauses[] = "'' as " . CRM_Utils_String::munge($field[0]);
      }
      $submittedValues['sqlQuery'] .= implode(',', $submittedClauses);
    }
    $queryFields = ['first_name'];
    foreach (array_keys($importMappings) as $key) {
      if ($key > 0) {
        $queryFields[] = '"value_' . $key . '" AS field_' . $key;
      }
    }
    $userJobID = UserJob::create()->setValues([
      'metadata' => [
        'submitted_values' => array_merge([
          'dataSource' => 'CRM_Import_DataSource_SQL',
          'sqlQuery' => 'SELECT ' . implode(', ', $queryFields) . ' FROM civicrm_contact',
          'dateFormats' => CRM_Utils_Date::DATE_yyyy_mm_dd,
        ], $submittedValues),
        'import_mappings' => $importMappings,
      ],
      'status_id:name' => 'draft',
      'job_type' => 'contribution_import',
    ])->execute()->first()['id'];
    if ($isCsv) {
      $dataSource = new CRM_Import_DataSource_CSV($userJobID);
    }
    else {
      $dataSource = new CRM_Import_DataSource_SQL($userJobID);
    }
    $dataSource->initialize();
    return $userJobID;
  }

  /**
   * Test that existing contributions are found and updated.
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportUpdateExisting(): void {
    $contributionID = $this->contributionCreate([
      'contact_id' => $this->individualCreate(),
      'trxn_id' => 'abc',
      'invoice_id' => '65',
      'total_amount' => 8,
      'financial_type_id:name' => 'Event Fee',
    ]);
    // The csv references the contribution by id, so it is written once the contribution exists.
    file_put_contents(__DIR__ . '/data/contributions_update.csv', "Contribution ID,Invoice ID,Trxn ID,Contact ID,Total Amount,Receive Date,Financial Type,Reason,Row Status
$contributionID,67,abc,8,999,2008-09-20,Donation,Invoice ID mismatch,invalid
$contributionID,67,abcd,8,999,2008-09-20,Donation,Trxn ID mismatch,invalid
$contributionID,65,abc,3,999,2008-09-20,Donation,All fields OK,valid
,65,abc,3,999,2008-09-20,Donation,Only Invoice ID OK,valid
$contributionID,,\"\",3,99,2008-09-20,Donation,Only Contribution ID OK,valid
");
    $mapping = [
      ['name' => 'Contribution.id'],
      ['name' => 'Contribution.invoice_id'],
      ['name' => 'Contribution.trxn_id'],
      ['name' => ''],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.source'],
      ['name' => ''],
    ];
    $this->importCSV('contributions_update.csv', $mapping, [], 'update');
    $rows = $this->getDataSource()->getRows();
    foreach ($rows as $row) {
      if ($row[8] === 'valid') {
        $this->assertSame('IMPORTED', $row[10], $row[11]);
      }
      else {
        $this->assertSame('ERROR', $row[10], $row[11] . print_r($rows, TRUE));
      }
    }
  }

  /**
   * Test that amount label is imported successfully
   *
   * @throws \CRM_Core_Exception
   */
  public function testImportAmountLabel(): void {
    $contactID = $this->individualCreate();
    $values = [
      'Contribution.contact_id' => $contactID,
      'Contribution.receive_date' => '2026-05-01',
      'Contribution.payment_instrument_id' => 'EFT',
      'Contribution.total_amount' => 10,
      'Contribution.financial_type_id' => 'Member Dues',
      'Contribution.contribution_status_id' => 'Failed',
      'Contribution.amount_level' => 'REJ:56',
    ];
    $this->runImport($values, 'create');
    $contribution = $this->callAPISuccessGetSingle('Contribution', ['Contribution.contact_id' => $contactID]);
    $this->assertEquals($values['Contribution.amount_level'], $contribution['amount_level']);
  }

  /**
   * Add a random extra option value
   */
  protected function addRandomOption(string $optionGroup = 'payment_instrument'): void {
    $this->callAPISuccess('OptionValue', 'create', [
      'option_group_id' => $optionGroup,
      'value' => 777,
      'name' => 'random',
      'label' => 'not at all random',
    ]);
  }

  /**
   * Get the import's datasource form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getDataSourceForm(array $submittedValues): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_Contribute_Import_Form_DataSource', $submittedValues);
  }

  /**
   * Get the import's mapField form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getMapFieldForm(array $submittedValues = ['_qf_default' => 1]): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_Contribute_Import_Form_MapField', $submittedValues, ['id' => $this->userJobID]);
  }

  /**
   * Get the import's preview form.
   *
   * Defaults to contribution - other classes should override.
   *
   * @param array $submittedValues
   *
   * @return \Civi\Test\FormWrapper
   */
  protected function getPreviewForm(array $submittedValues): \Civi\Test\FormWrapper {
    return $this->getTestForm('CRM_CiviImport_Form_Generic_Preview', $submittedValues, ['id' => $this->userJobID]);
  }

  /**
   * @param array $submittedValues
   * @param string $action
   * @param array $entityConfiguration
   *
   * @return \CRM_Import_DataSource_CSV
   * @throws \CRM_Core_Exception
   */
  private function importContributionsDotCSV(array $submittedValues = [], string $action = 'create', array $entityConfiguration = []): CRM_Import_DataSource_CSV {
    $this->importCSV('contributions.csv', [
      ['name' => 'Contact.first_name'],
      ['name' => 'Contribution.total_amount'],
      ['name' => 'Contribution.receive_date'],
      ['name' => 'Contribution.financial_type_id'],
      ['name' => 'Contact.email_primary.email'],
      ['name' => 'Contribution.source'],
      ['name' => 'Contribution.note'],
      ['name' => 'Contribution.trxn_id'],
    ], $submittedValues, $action, $entityConfiguration);
    return new CRM_Import_DataSource_CSV($this->userJobID);
  }

  /**
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  protected function validateSoftCreditImport(array $mapping): void {
    Contribution::delete()->addWhere('id', '>', 0)->execute();
    $this->callAPISuccessGetCount('ContributionSoft', [], 0);
    $this->importCSV('contributions_amount_validate.csv', $mapping);
    $dataSource = new CRM_Import_DataSource_CSV($this->userJobID);
    // Check a row imported.
    $this->assertSame(1, $dataSource->getRowCount([CRM_Import_Parser::VALID]));
    $this->callAPISuccessGetCount('ContributionSoft', [], 1);
  }

}
