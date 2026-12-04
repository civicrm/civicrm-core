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

use Civi\Api4\Participant;
use Civi\Api4\PriceFieldValue;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\Invasive;

/**
 * Class CRM_Event_Form_Registration_RegisterTest
 * @group headless
 */
class CRM_Event_Form_Registration_RegisterTest extends CiviUnitTestCase {
  use FormTrait;
  protected $_apiversion = 4;

  public function tearDown(): void {
    $this->quickCleanup([], TRUE);
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * CRM-19626 - Test minimum value configured for price set.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMinValueForPriceSet(): void {
    $this->eventCreatePaid([], ['min_amount' => 100]);
    $submittedValues = [
      'email-Primary' => 'someone@example.com',
      'priceSetId' => $this->ids['PriceSet']['PaidEvent'],
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      'payment_processor_id' => 0,
    ];
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', $submittedValues, ['id' => $this->getEventID()]);
    $form->processForm(FormWrapper::VALIDATED);

    //Assert the validation Error.
    $expectedResult = [
      '_qf_default' => ts('A minimum amount of %1 should be selected from Event Fee(s).', [1 => CRM_Utils_Money::format(100)]),
    ];
    $this->assertValidationError($expectedResult);
  }

  public function testValidateEventWithAvailableSpace(): void {
    $event = $this->eventCreateUnpaid(['max_participants' => 2]);
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'additional_participants' => 2,
      'email-Primary' => 'someone@example.com',
    ], ['id' => $this->getEventID()]);
    $form->processForm(FormWrapper::VALIDATED);
    $expectedResult = [
      'additional_participants' => 'There is only enough space left on this event for 2 participant(s).',
    ];
    $this->assertValidationError($expectedResult);
  }

  /**
   * dev/core#6670 A price option configured with a 'count' should count as
   * that many participants towards the event's max_participants cap.
   *
   * @throws \CRM_Core_Exception
   */
  public function testValidateEventWithAvailableSpaceUsesPriceOptionCount(): void {
    $this->eventCreatePaid(['max_participants' => 1]);
    PriceFieldValue::update(FALSE)
      ->addWhere('id', '=', $this->ids['PriceFieldValue']['PaidEvent_student'])
      ->setValues(['count' => 2])
      ->execute();
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'email-Primary' => 'someone@example.com',
      'priceSetId' => $this->ids['PriceSet']['PaidEvent'],
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student'],
      'payment_processor_id' => 0,
    ], ['id' => $this->getEventID()]);
    $form->processForm(FormWrapper::VALIDATED);
    $expectedResult = [
      '_qf_default' => 'Only 1 Registrations available.',
    ];
    $this->assertValidationError($expectedResult);
  }

  /**
   * event#30
   *
   * @throws \CRM_Core_Exception
   */
  public function testDoubleWaitlistRegistration(): void {
    // By default, waitlist participant statuses are disabled (which IMO is poor UX).
    $sql = 'UPDATE civicrm_participant_status_type SET is_active = 1';
    CRM_Core_DAO::executeQuery($sql);

    // Create an event, fill its participant slots.
    $event = $this->eventCreateUnpaid([
      'has_waitlist' => 1,
      'max_participants' => 1,
      'start_date' => 20351021,
      'end_date' => 20351023,
      'registration_end_date' => 20351015,
    ]);
    $this->participantCreate(['event_id' => $event['id']]);

    // Add someone to the waitlist.
    $waitlistContact = $this->individualCreate();

    $this->participantCreate(['event_id' => $event['id'], 'contact_id' => $waitlistContact, 'status_id.name' => 'On waitlist']);

    // We should now have two participants.
    $this->callAPISuccessGetCount('Participant', ['event_id' => $event['id']], 2);

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], [
      'id' => $this->getEventID(),
      'cid' => $waitlistContact,
    ]);
    // We SHOULD get an error when double registering a waitlisted user.
    try {
      $form->processForm(FormWrapper::PREPROCESSED);
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return;
    }
    $this->fail('Wait listed users shouldn\'t be allowed to re-register.');
  }

  /**
   * The duplicate-registration check must use the role being registered.
   *
   * An existing registration only counts as a duplicate when it has the same
   * participant role as the registration being submitted.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDuplicateRegistrationCheckUsesSelectedRole(): void {
    $eventId = $this->eventCreateUnpaid()['id'];
    $defaultRoleId = (int) \Civi\Api4\Event::get(FALSE)
      ->addSelect('default_role_id')
      ->addWhere('id', '=', $eventId)
      ->execute()
      ->single()['default_role_id'];
    $otherRoleId = $defaultRoleId === 1 ? 2 : 1;
    $contactID = $this->individualCreate([], 'duplicate_registration');

    $this->participantCreate([
      'event_id' => $eventId,
      'contact_id' => $contactID,
      'role_id' => $otherRoleId,
      'status_id' => $this->getParticipantStatusID('Registered'),
    ]);

    $wrapper = $this->getTestForm('CRM_Event_Form_Registration_Register', [], [
      'id' => $eventId,
      'cid' => $contactID,
    ]);
    $wrapper->processForm(FormWrapper::PREPROCESSED);
    $form = Invasive::get([$wrapper, 'form']);

    $duplicateDetected = FALSE;
    try {
      CRM_Event_Form_Registration_Register::checkRegistration(['participant_role' => $otherRoleId], $form);
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $duplicateDetected = TRUE;
    }
    $this->assertTrue($duplicateDetected, 'Registering again with the same role should be blocked.');

    $this->assertNull(
      CRM_Event_Form_Registration_Register::checkRegistration(['participant_role' => $defaultRoleId], $form),
      'Registering with a different role should not be blocked.'
    );
  }

  /**
   * Unlike testDoubleWaitlistRegistration, a contact resuming their own
   * pending (pay-later / incomplete-transaction) registration - identified
   * via the participantId url param, which sets _allowConfirmation - must
   * NOT be bounced as a duplicate registration by
   * Register::checkRegistration().
   *
   * @throws \CRM_Core_Exception
   */
  public function testResumePendingRegistrationIsNotBouncedAsDuplicate(): void {
    $event = $this->eventCreateUnpaid();
    $contactID = $this->individualCreate();
    $participantID = $this->participantCreate([
      'event_id' => $event['id'],
      'contact_id' => $contactID,
      'status_id.name' => 'Pending from incomplete transaction',
    ]);

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], [
      'id' => $this->getEventID(),
      'cid' => $contactID,
      'participantId' => $participantID,
    ]);
    // Should not throw - unlike testDoubleWaitlistRegistration, this is a
    // legitimate resume of an existing pending registration, not a fresh
    // duplicate attempt.
    $form->processForm(FormWrapper::PREPROCESSED);
    $this->assertTrue(TRUE);
  }

  /**
   * Test that current event is valid or not.
   *
   * @dataProvider eventDataProvider
   *
   * @return void
   */
  public function testValidEvent(string $fieldName, array $formValues, string $expectedMessage, string $dateFormat): void {
    $event = $this->eventCreateUnpaid();

    // calculate the datetime now since dataproviders run at the start of the
    // test suite and so it might be off by the time we get here
    $offset = NULL;
    if ($dateFormat) {
      // In this case we expect the value to be a relative date string.
      // Keep offset for later.
      $offset = $formValues[$fieldName];
      $formValues[$fieldName] = date($dateFormat, strtotime($offset));
    }

    $this->updateEvent($formValues);
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], [
      'id' => $this->getEventID(),
    ]);

    try {
      $form->processForm(FormWrapper::PREPROCESSED);
      $this->fail('Should have thrown an exception');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $message = CRM_Core_Session::singleton()->getStatus();
      if ($dateFormat) {
        // replace placeholder with formatted expected offset
        $expectedMessage = str_replace('%EXPECTED_DATE%', CRM_Utils_Date::customFormat(date($dateFormat, strtotime($offset))), $expectedMessage);
      }
      $this->assertEquals($expectedMessage, $message[0]['text']);
    }
  }

  public static function eventDataProvider(): array {
    return [
      'inactive_event' => [
        'field_name' => 'is_active',
        'form_values' => ['is_active' => FALSE],
        'expected_message' => 'The event you requested is currently unavailable (contact the site administrator for assistance).',
        'message_date_format' => '',
      ],
      'online_registration_disabled' => [
        'field_name' => 'is_online_registration',
        'form_values' => ['is_online_registration' => FALSE],
        'expected_message' => 'Online registration is not currently available for this event (contact the site administrator for assistance).',
        'message_date_format' => '',
      ],
      'event_is_template' => [
        'field_name' => 'is_template',
        'form_values' => ['is_template' => TRUE],
        'expected_message' => 'Event templates are not meant to be registered.',
        'message_date_format' => '',
      ],
      'start_date_in_future' => [
        'field_name' => 'registration_start_date',
        'form_values' => ['registration_start_date' => '+ 1 day'],
        'expected_message' => 'Registration for this event begins on %EXPECTED_DATE%',
        'message_date_format' => 'YmdH0000',
      ],
      'registration_end_date_in_past' => [
        'field_name' => 'registration_end_date',
        'form_values' => ['registration_end_date' => '- 1 day'],
        'expected_message' => 'Registration for this event ended on %EXPECTED_DATE%',
        'message_date_format' => 'YmdH0000',
      ],
      'event_end_date_in_past' => [
        'field_name' => 'end_date',
        // the stock event always puts the registration end in the future, so
        // we need to get rid of that to test this properly.
        'form_values' => [
          'end_date' => '- 1 day',
          'registration_start_date' => NULL,
          'registration_end_date' => NULL,
        ],
        'expected_message' => 'Registration for this event ended on %EXPECTED_DATE%',
        'message_date_format' => 'YmdHi',
      ],
    ];
  }

  /**
   * Test concurrent registration when is_confirm_enabled is disabled.
   */
  public function testConcurrentRegistrationNoConfirm(): void {
    // Create event with max 1 participant, confirmation screen disabled.
    $event = $this->eventCreateUnpaid([
      'max_participants' => 1,
      'is_confirm_enabled' => 0,
    ]);

    // Construct form wrapper for User B (the one who should get blocked).
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'email-Primary' => 'user_b@example.com',
    ], ['id' => $event['id']]);

    // Process form up to BUILT state (runs preProcess and buildForm when event is empty)
    $form->processForm(FormWrapper::BUILT);

    // Use Invasive to get the protected 'form' property
    /** @var \CRM_Event_Form_Registration_Register $innerForm */
    $innerForm = \Civi\Test\Invasive::get([$form, 'form']);

    // In the background, create a participant for the event (simulating User A completing registration first).
    $this->participantCreate(['event_id' => $event['id']]);

    // User B submits the form
    $innerForm->validate();

    // Verify if validation failed.
    // If it did not fail, it proceeds to postProcess, which we simulate here.
    if (empty($innerForm->_errors)) {
      try {
        $innerForm->postProcess();
      }
      catch (\CRM_Core_Exception_PrematureExitException $e) {
        $this->fail('Registration should not be allowed; exceeds the max_participants limit.');
      }
    }

    // Check how many participants are registered. Should remain 1.
    $count = $this->callAPISuccessGetCount('Participant', ['event_id' => $event['id']]);
    $this->assertSame(1, $count, 'Should not exceed the max_participants limit.');

    // Also verify that a validation error was present.
    $this->assertNotEmpty($innerForm->_errors, 'Should have validation errors on the form.');
  }

  /**
   * Test event registration with a participant custom field of html_type CheckBox.
   */
  public function testRegisterWithParticipantCustomCheckboxField(): void {
    $customGroup = $this->customGroupCreate([
      'title' => 'Participant Custom Group',
      'extends' => 'Participant',
    ]);
    $customField = $this->customFieldCreate([
      'custom_group_id' => $customGroup['id'],
      'label' => 'Participant Checkbox Field',
      'data_type' => 'Int',
      'html_type' => 'CheckBox',
      'option_values' => [
        1 => 'Option A',
        2 => 'Option B',
      ],
    ]);

    $ufGroup = $this->callAPISuccess('UFGroup', 'create', [
      'title' => 'Event Registration Profile',
      'group_type' => 'Individual,Contact,Participant',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroup['id'],
      'field_name' => 'email',
      'field_type' => 'Contact',
      'visibility' => 'Public Pages and Listings',
      'weight' => 1,
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroup['id'],
      'field_name' => 'first_name',
      'field_type' => 'Contact',
      'visibility' => 'Public Pages and Listings',
      'weight' => 2,
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroup['id'],
      'field_name' => 'last_name',
      'field_type' => 'Contact',
      'visibility' => 'Public Pages and Listings',
      'weight' => 3,
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroup['id'],
      'field_name' => 'custom_' . $customField['id'],
      'field_type' => 'Participant',
      'visibility' => 'Public Pages and Listings',
      'weight' => 4,
    ]);

    $event = $this->eventCreateUnpaid();
    CRM_Core_DAO::executeQuery("UPDATE civicrm_uf_join SET uf_group_id = {$ufGroup['id']} WHERE entity_table = 'civicrm_event' AND entity_id = {$event['id']} AND weight = 1");

    $customFieldName = 'custom_' . $customField['id'];
    $submittedValues = [
      'email-Primary' => 'participant@example.com',
      'first_name' => 'John',
      'last_name' => 'Doe',
      $customFieldName => [1 => 1],
    ];

    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', $submittedValues, ['id' => $event['id']])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm');
    $form->processForm();
  }

  /**
   * Test that a custom field only on the additional-participant profile is
   * saved against the additional participant's own record, and not against
   * the primary registrant's.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRegisterWithParticipantCustomFieldOnAdditionalParticipant(): void {
    $this->eventCreateUnpaid();
    $customGroup = $this->createTestEntity('CustomGroup', [
      'title' => 'Participant Custom Group',
      'name' => 'ParticipantCustomGroup',
      'extends' => 'Participant',
    ]);
    $customField = $this->createTestEntity('CustomField', [
      'custom_group_id' => $customGroup['id'],
      'label' => 'Favourite Colour',
      'name' => 'favourite_colour',
      'data_type' => 'String',
      'html_type' => 'Text',
    ]);
    $this->createTestEntity('UFField', [
      'uf_group_id' => $this->ids['UFGroup']['event_pre_additional_event'],
      'field_name' => 'custom_' . $customField['id'],
      'field_type' => 'Participant',
      'label' => 'favourite_colour',
    ], 'favourite_colour');

    $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 1,
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'email-Primary' => 'participant2@example.com',
        'custom_' . $customField['id'] => 'Green',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();

    $participants = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID())
      ->addSelect('registered_by_id', 'ParticipantCustomGroup.favourite_colour')
      ->execute();

    $this->assertCount(2, $participants, 'Should have a primary and an additional participant.');
    foreach ($participants as $participant) {
      if (empty($participant['registered_by_id'])) {
        // The primary participant - registered_by_id is only set on additional participants.
        $this->assertNull($participant['ParticipantCustomGroup.favourite_colour'], 'Primary participant should not have the additional-only custom field value.');
      }
      else {
        $this->assertSame('Green', $participant['ParticipantCustomGroup.favourite_colour'], 'Additional participant should have their own submitted custom field value.');
      }
    }
  }

}
