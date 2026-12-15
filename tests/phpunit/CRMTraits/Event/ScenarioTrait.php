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
use Civi\Test\EventTestTrait;

/**
 * Trait to do set up for event scenarios.
 *
 * This allows multiple test classes to act on various scenarios. e.g a
 * user might complete a pending registration using the back office form, an api
 * call or the horrible front end form overload method.
 *
 * It might make sense to move this to Civi\Test for extensions to use
 * but it might need to 'settle' a bit first as there is a balance to be found
 * between accepting parameters & winding up with crazy complex functions.
 */
trait CRMTraits_Event_ScenarioTrait {

  use EventTestTrait;

  /**
   * Mail sent during form submission.
   *
   * @var array
   */
  protected $sentMail = [];

  /**
   * Create a participant registration with 2 registered_by participants.
   *
   * This follows the front end form multiple participant flow with tax enabled.
   *
   * @throws \Civi\API\Exception\UnauthorizedException
   * @throws \CRM_Core_Exception
   */
  protected function createScenarioMultipleParticipantPendingWithTax(): void {
    $this->eventCreatePaid();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Event Fee'));
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'job_title' => 'oracle',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 2,
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_standard'],
      'defaultRole' => 1,
      'participant_role_id' => '1',
      'button' => '_qf_Register_upload',
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'job_title' => 'wizard',
        'email-Primary' => 'participant2@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant3',
        'last_name' => 'LastName',
        'job_title' => 'seer',
        'email-Primary' => 'participant3@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student_plus'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    $this->assertSame(660.0, $form->getTotalAmount());
    $this->assertSame(60.0, $form->getTotalTaxAmount());
    $this->sentMail = $form->getMail();
    $participants = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID('PaidEvent'))
      ->addOrderBy('registered_by_id')
      ->execute();
    foreach ($participants as $index => $participant) {
      $identifier = $participant['registered_by_id'] ? 'participant_' . $index : 'primary';
      $this->setTestEntity('Participant', $participant, $identifier);
      $this->setTestEntityID('Contact', $participant['contact_id'], $identifier);
    }

  }

  /**
   * Create a participant registration with 2 registered_by participants,
   * one of whom is skipped part-way through (their price selection must not
   * be counted in the total).
   *
   * This follows the front end form multiple participant flow with tax enabled.
   *
   * @throws \Civi\API\Exception\UnauthorizedException
   * @throws \CRM_Core_Exception
   */
  protected function createScenarioMultipleParticipantPendingWithTaxSkippingSecond(): void {
    $this->eventCreatePaid();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Event Fee'));
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'job_title' => 'oracle',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 2,
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_standard'],
      'defaultRole' => 1,
      'participant_role_id' => '1',
      'button' => '_qf_Register_upload',
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'job_title' => 'wizard',
        'email-Primary' => 'participant2@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student'],
        // Clicking 'Skip Participant' submits this key (see
        // AdditionalParticipant::buildQuickForm()) - this participant's
        // price selection above must be excluded from the total even
        // though the field values are still present in the submission.
        '_qf_Participant_1_next_skip' => 'Skip Participant',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant3',
        'last_name' => 'LastName',
        'job_title' => 'seer',
        'email-Primary' => 'participant3@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student_plus'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    $this->assertSame(550.0, $form->getTotalAmount());
    $this->assertSame(50.0, $form->getTotalTaxAmount());
    $this->sentMail = $form->getMail();
    $participants = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID('PaidEvent'))
      ->addOrderBy('registered_by_id')
      ->execute();
    foreach ($participants as $index => $participant) {
      $identifier = $participant['registered_by_id'] ? 'participant_' . $index : 'primary';
      $this->setTestEntity('Participant', $participant, $identifier);
      $this->setTestEntityID('Contact', $participant['contact_id'], $identifier);
    }
  }

  /**
   * Create a participant registration with 2 registered_by participants, in which
   * the primary participant selects zero line-items.
   *
   * This follows the front end form multiple participant flow with tax enabled.
   *
   * @throws \Civi\API\Exception\UnauthorizedException
   * @throws \CRM_Core_Exception
   */
  protected function createScenarioMultipleParticipantPendingWithTaxNoPrimaryFee(): void {
    $this->eventCreatePaid();
    \Civi\Api4\PriceField::update(FALSE)
      ->addWhere('id', '=', $this->ids['PriceField']['PaidEvent'])
      ->addValue('is_required', FALSE)
      ->execute();
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Event Fee'));
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'job_title' => 'oracle',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 1,
      'payment_processor_id' => 0,
      'priceSetId' => $this->getPriceSetID('PaidEvent'),
      'price_' . $this->ids['PriceField']['PaidEvent'] => 0,
      'defaultRole' => 1,
      'participant_role_id' => '1',
      'button' => '_qf_Register_upload',
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'job_title' => 'wizard',
        'email-Primary' => 'participant2@example.com',
        'priceSetId' => $this->getPriceSetID('PaidEvent'),
        'price_' . $this->ids['PriceField']['PaidEvent'] => $this->ids['PriceFieldValue']['PaidEvent_student'],
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    $this->assertSame(110.0, $form->getTotalAmount());
    $this->assertSame(10.0, $form->getTotalTaxAmount());
    $this->sentMail = $form->getMail();
    $participants = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID('PaidEvent'))
      ->addOrderBy('registered_by_id')
      ->execute();
    foreach ($participants as $index => $participant) {
      $identifier = $participant['registered_by_id'] ? 'participant_' . $index : 'primary';
      $this->setTestEntity('Participant', $participant, $identifier);
      $this->setTestEntityID('Contact', $participant['contact_id'], $identifier);
    }

  }

  /**
   * Create a participant registration with 2 registered_by participants.
   *
   * This follows the front end form multiple participant flow with tax enabled.
   *
   * @throws \Civi\API\Exception\UnauthorizedException
   * @throws \CRM_Core_Exception
   */
  protected function createScenarioMultipleParticipantPendingFreeEvent(): void {
    $this->eventCreateUnpaid();
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Participant1',
      'last_name' => 'LastName',
      'job_title' => 'oracle',
      'email-Primary' => 'participant1@example.com',
      'additional_participants' => 2,
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant2',
        'last_name' => 'LastName',
        'job_title' => 'wizard',
        'email-Primary' => 'participant2@example.com',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Participant3',
        'last_name' => 'LastName',
        'job_title' => 'seer',
        'email-Primary' => 'participant3@example.com',
      ])
      ->addSubsequentForm('CRM_Event_Form_Registration_Confirm')
      ->processForm();
    $this->sentMail = $form->getMail();
    $participants = Participant::get(FALSE)
      ->addWhere('event_id', '=', $this->getEventID('PaidEvent'))
      ->addOrderBy('registered_by_id')
      ->execute();
    foreach ($participants as $index => $participant) {
      $identifier = $participant['registered_by_id'] ? 'participant_' . $index : 'primary';
      $this->setTestEntity('Participant', $participant, $identifier);
      $this->setTestEntityID('Contact', $participant['contact_id'], $identifier);
    }

  }

}
