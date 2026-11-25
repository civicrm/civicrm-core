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
 *  Test CRM_SMS_Provider functions
 *
 * @package CiviCRM_APIv3
 * @subpackage API_Contribution
 * @group headless
 */
require_once 'CiviTest/CiviTestSMSProvider.php';

class CRM_SMS_ProviderTest extends CiviUnitTestCase {

  /**
   * ID of option_value record created in setUp
   * @var int
   */
  private $option_value;

  /**
   * Set Up Function
   */
  public function setUp(): void {
    parent::setUp();
    $option = $this->callAPISuccess('option_value', 'create', ['option_group_id' => 'sms_provider_name', 'name' => 'test_provider_name', 'label' => 'test_provider_name', 'value' => 1]);
    $this->option_value = $option['id'];
  }

  /**
   * Clean up after each test.
   */
  public function tearDown(): void {
    $this->relabelMobileAndHome('Mobile', 'Home');
    parent::tearDown();
    $this->quickCleanup(['civicrm_email', 'civicrm_phone', 'civicrm_activity', 'civicrm_activity_contact', 'civicrm_sms_provider']);
    $this->callAPISuccess('option_value', 'delete', ['id' => $this->option_value]);
  }

  /**
   * CRM-20238 Add test of the processInbound function for SMSs
   */
  public function testProcessInbound(): void {
    $this->individualCreate(['phone' => [1 => ['phone_type_id' => 'Phone', 'location_type_id' => 'Home', 'phone' => '+61487654321']]]);
    $provider = new CiviTestSMSProvider('CiviTestSMSProvider');
    $result = $provider->processInbound('+61412345678', 'This is a test message', '+61487654321');
    $this->assertSame('This is a test message', $result->details);
    $this->assertEquals('+61412345678', $result->phone_number);
  }

  /**
   * CRM-20238 Add test of processInbound function where no To is passed into the function
   */
  public function testProcessInboundNoTo(): void {
    $provider = new CiviTestSMSProvider('CiviTestSMSProvider');
    $result = $provider->processInbound('+61412345678', 'This is a test message', NULL, '12345');
    $this->assertSame('This is a test message', $result->details);
    $this->assertEquals('+61412345678', $result->phone_number);
    $this->assertEquals('12345', $result->result);
    $activity = $this->callAPISuccess('activity', 'getsingle', ['id' => $result->id, 'return' => ['source_contact_id', 'target_contact_id', 'assignee_contact_id']]);
    $contact = $this->callAPISuccess('contact', 'getsingle', ['phone' => '61412345678']);
    // Verify that when no to is passed in by default the same contact is used for the source and target.
    $this->assertEquals($contact['id'], $activity['source_contact_id']);
    $this->assertEquals($contact['id'], $activity['target_contact_id'][0]);
  }

  /**
   * CRM-20238 Add test of ProcessInbound function where no To number is passed into the function but the toContactId gets set in a hook
   */
  public function testProcessInboundSetToContactIDUsingHook(): void {
    $provider = new CiviTestSMSProvider('CiviTestSMSProvider');
    $this->hookClass->setHook('civicrm_inboundSMS', [$this, 'smsHookTest']);
    $result = $provider->processInbound('+61412345678', 'This is a test message', NULL, '12345');
    $this->assertSame('This is a test message', $result->details);
    $this->assertEquals('+61412345678', $result->phone_number);
    $this->assertEquals('12345', $result->result);
    $contact = $this->callAPISuccess('contact', 'getsingle', ['phone' => '+61487654321']);
    $activity = $this->callAPISuccess('activity', 'getsingle', ['id' => $result->id, 'return' => ['source_contact_id', 'target_contact_id', 'assignee_contact_id']]);
    $this->assertEquals($contact['id'], $activity['source_contact_id']);
  }

  /**
   * A contact created for an unknown sender gets a home mobile phone, whatever those types are labelled.
   */
  public function testProcessInboundUnknownSenderWithRelabelledTypes(): void {
    $this->relabelMobileAndHome('Mobiltelefon', 'Privat');
    $provider = new CiviTestSMSProvider('CiviTestSMSProvider');
    $provider->processInbound('+61412345678', 'This is a test message', NULL, '12345');
    $phone = \Civi\Api4\Phone::get(FALSE)
      ->addWhere('phone', '=', '61412345678')
      ->addSelect('phone_type_id:name', 'location_type_id:name')
      ->execute()->single();
    $this->assertSame('Mobile', $phone['phone_type_id:name']);
    $this->assertSame('Home', $phone['location_type_id:name']);
  }

  /**
   * @param string $mobileLabel
   * @param string $homeLabel
   */
  private function relabelMobileAndHome(string $mobileLabel, string $homeLabel): void {
    \Civi\Api4\OptionValue::update(FALSE)
      ->addWhere('option_group_id:name', '=', 'phone_type')
      ->addWhere('name', '=', 'Mobile')
      ->addValue('label', $mobileLabel)
      ->execute();
    \Civi\Api4\LocationType::update(FALSE)
      ->addWhere('name', '=', 'Home')
      ->addValue('display_name', $homeLabel)
      ->execute();
  }

  public function smsHookTest(&$message) {
    $testSourceContact = $this->individualCreate(['phone' => [1 => ['phone' => '+61487654321']]]);
    $message->toContactID = $testSourceContact;
  }

  /**
   * Some providers, like the mock one for these tests at the time of writing,
   * or the dummy SMS provider extension, might not provide a default url,
   * but the form shouldn't fail because of that.
   */
  public function testMissingUrl(): void {
    $form = $this->getFormObject('CRM_SMS_Form_Provider');
    $_REQUEST['key'] = 'CiviTestSMSProvider';

    // This shouldn't give a notice
    $defaults = $form->setDefaultValues();

    $this->assertEquals([
      'name' => 'CiviTestSMSProvider',
      'api_url' => '',
      'is_default' => 1,
      'is_active' => 1,
    ], $defaults);

    unset($_REQUEST['key']);
  }

  /**
   * Test to check Activity is being created for SMS mailing Job.
   *
   */
  public function testActivityCreate(): void {
    $sms_provider = $this->callAPISuccess('SmsProvider', 'create', [
      'sequential' => 1,
      'name' => 'CiviTestSMSProvider',
      'title' => "Test",
      'username' => "Test",
      'password' => "Test",
      'api_type' => 1,
      'is_active' => 1,
      'api_params' => 'From=+1234567890',
    ]);

    // Create contact, group and put contact in group.
    $contactId = $this->individualCreate([
      'phone' => [
        1 => [
          'phone_type_id' => CRM_Core_PseudoConstant::getKey('CRM_Core_DAO_Phone', 'phone_type_id', 'Mobile'),
          'location_type_id' => 'Home',
          'phone' => '+61487654321',
        ],
      ],
    ]);
    $groupId = $this->groupCreate();
    $this->callAPISuccess('group_contact', 'create', [
      'contact_id' => $contactId,
      'group_id' => $groupId,
      'status' => 'Added',
    ]);

    // Create initial SMS mailing.
    $params = [
      'name' => 'mailing name',
      'created_id' => CRM_Core_BAO_Domain::getDomain()->contact_id,
      'sms_provider_id' => $sms_provider['id'],
      'body_text' => 'Test SMS',
    ];
    $mailing = $this->callAPISuccess('Mailing', 'create', $params);

    // Create mailing group and update mailing, which should trigger
    // it to be scheduled.
    $this->callAPISuccess('MailingGroup', 'create', [
      'mailing_id' => $mailing['id'],
      'group_type' => 'Include',
      'entity_table' => CRM_Contact_BAO_Group::getTableName(),
      'entity_id' => $groupId,
    ]);
    $updateParams = [
      'scheduled_id' => $this->individualCreate(),
      'scheduled_date' => 'now',
      'id' => $mailing['id'],
    ];
    $mailing = $this->callAPISuccess('Mailing', 'create', $updateParams);

    // Process the SMS job.
    $this->callApiV3Success('job', 'process_sms', ['runInNonProductionEnvironment' => TRUE]);

    $activity = $this->callAPISuccess('activity', 'get', [
      'activity_type_id' => 'SMS delivery',
      'status_id' => 'Completed',
    ]);
    $this->assertEquals(1, $activity['count'], 'SMS job generates one activity');
    $activityValues = array_pop($activity['values']);
    $activityContacts = \Civi\Api4\ActivityContact::get(TRUE)
      ->addWhere('activity_id', '=', $activityValues['id'])
      ->addWhere('contact_id', '=', $contactId)
      ->execute();
    $this->assertEquals(1, $activityContacts->count(), 'SMS job is with the right contact');
  }

  /**
   * Test that CRM_SMS_Provider::singleton() rejects arbitrary file paths,
   * non-string inputs, invalid class names, and non-provider classes.
   */
  public function testSingletonRejectsInvalidProviders(): void {
    // Path traversal / arbitrary file inclusion payload
    try {
      CRM_SMS_Provider::singleton(['provider' => '/home/user/public.html/wp-login'], TRUE);
      $this->fail('Expected CRM_Core_Exception for unregistered path payload');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('Unknown SMS provider', $e->getMessage());
    }

    // Array input should throw CRM_Core_Exception rather than TypeError
    try {
      CRM_SMS_Provider::singleton(['provider' => ['org.civicrm.sms.twilio']], TRUE);
      $this->fail('Expected CRM_Core_Exception for array provider');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('Provider not known or not provided', $e->getMessage());
    }

    // Even if a non-SMS class is present in sms_provider_name, reject it
    $nonProviderOpt = $this->callAPISuccess('option_value', 'create', [
      'option_group_id' => 'sms_provider_name',
      'name' => 'not_a_provider',
      'label' => 'Not A Provider',
      'value' => 'CRM.Core.Config',
      'is_active' => 1,
    ]);
    // Also test a path-like value present in sms_provider_name
    $badCharsOpt = $this->callAPISuccess('option_value', 'create', [
      'option_group_id' => 'sms_provider_name',
      'name' => 'bad_chars_provider',
      'label' => 'Bad Chars',
      'value' => '/tmp/evil.file',
      'is_active' => 1,
    ]);
    try {
      try {
        CRM_SMS_Provider::singleton(['provider' => 'CRM.Core.Config'], TRUE);
        $this->fail('Expected CRM_Core_Exception for non-CRM_SMS_Provider class');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('Could not locate valid SMS provider class', $e->getMessage());
      }

      try {
        CRM_SMS_Provider::singleton(['provider' => '/tmp/evil.file'], TRUE);
        $this->fail('Expected CRM_Core_Exception for invalid class characters');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('Invalid SMS provider class', $e->getMessage());
      }
    }
    finally {
      $this->callAPISuccess('option_value', 'delete', ['id' => $nonProviderOpt['id']]);
      $this->callAPISuccess('option_value', 'delete', ['id' => $badCharsOpt['id']]);
    }
  }

  /**
   * Test that CRM_SMS_Page_Callback rejects unconfigured, inactive, and malformed requests.
   */
  public function testCallbackRequiresActiveConfiguredProvider(): void {
    $origRequest = $_REQUEST;
    $inactiveProvider = $this->callAPISuccess('SmsProvider', 'create', [
      'name' => 'CiviTestSMSProvider',
      'title' => 'Inactive Test Provider',
      'username' => 'Test',
      'password' => 'Test',
      'api_type' => 1,
      'is_active' => 0,
      'api_params' => 'From=+1234567890',
    ]);
    try {
      $page = new CRM_SMS_Page_Callback();

      // Arbitrary path payload
      $_REQUEST = ['provider' => '/home/user/public.html/wp-login'];
      try {
        $page->run();
        $this->fail('Expected CRM_Core_Exception for arbitrary provider path');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('No active SMS provider found', $e->getMessage());
      }

      // Array payload
      $_REQUEST = ['provider' => ['CiviTestSMSProvider']];
      try {
        $page->run();
        $this->fail('Expected CRM_Core_Exception for array provider');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('Provider not known or not provided', $e->getMessage());
      }

      // Inactive configured provider (by name and by id)
      $_REQUEST = ['provider' => 'CiviTestSMSProvider'];
      try {
        $page->run();
        $this->fail('Expected CRM_Core_Exception for inactive provider by name');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('No active SMS provider found', $e->getMessage());
      }

      $_REQUEST = ['provider_id' => $inactiveProvider['id']];
      try {
        $page->run();
        $this->fail('Expected CRM_Core_Exception for inactive provider by id');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('No active SMS provider found', $e->getMessage());
      }
    }
    finally {
      $_REQUEST = $origRequest;
      $this->callAPISuccess('SmsProvider', 'delete', ['id' => $inactiveProvider['id']]);
    }
  }

}
