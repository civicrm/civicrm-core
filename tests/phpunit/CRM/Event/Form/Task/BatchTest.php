<?php

use Civi\Api4\Contribution;
use Civi\Api4\Participant;

/**
 *  Test CRM_Event_Form_Registration functions.
 *
 * @package   CiviCRM
 * @group headless
 */
class CRM_Event_Form_Task_BatchTest extends CiviUnitTestCase {
  use CRMTraits_Financial_OrderTrait;

  protected function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Test the submit function on the event participant submit function.
   */
  public function testSubmit(): void {
    $group = $this->customGroupCreate(['extends' => 'Participant', 'title' => 'Participant']);
    $field = $this->customFieldCreate(['custom_group_id' => $group['id'], 'html_type' => 'CheckBox', 'option_values' => ['two' => 'A couple', 'three' => 'A few', 'four' => 'Too Many']]);
    $participantID = $this->participantCreate();
    $participant = $this->callAPISuccessGetSingle('Participant', ['id' => $participantID]);
    $this->assertEquals($this->getParticipantStatusID('Attended'), $participant['participant_status_id']);

    $this->getTestForm('CRM_Event_Form_Task_Batch', [
      'field' => [$participantID => ['participant_status_id' => $this->getParticipantStatusID('Registered'), 'custom_' . $field['id'] => ['two' => 1, 'four' => 1]]],
    ])->postProcess();

    $participant = $this->callAPISuccessGetSingle('Participant', ['id' => $participantID]);
    $this->assertEquals($this->getParticipantStatusID('Registered'), $participant['participant_status_id']);
  }

  /**
   * Cancelling a pay-later online registration cancels its pending contribution.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCancel(): void {
    $this->createPayLaterRegistration('Online Event Registration: Annual CiviCRM meet', 'Pending from pay later');
    $this->submitParticipantStatus('Cancelled');
    $this->assertContributionStatus('Cancelled');
  }

  /**
   * The contribution is cancelled whatever its source says.
   *
   * The source may have been stored in another language or typed in by the
   * registrant through a participant_source profile field.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCancelWithOtherSource(): void {
    $this->createPayLaterRegistration('Anmeldung zu Annual CiviCRM meet (online)', 'Pending from pay later');
    $this->submitParticipantStatus('Cancelled');
    $this->assertContributionStatus('Cancelled');
  }

  /**
   * The pending contribution is cancelled whichever status the participant had before.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCancelRegisteredParticipantCancelsPendingContribution(): void {
    $this->createPayLaterRegistration('Online Event Registration: Annual CiviCRM meet', 'Registered');
    $this->submitParticipantStatus('Cancelled');
    $this->assertContributionStatus('Cancelled');
  }

  /**
   * A contribution in progress may have a payment under way, so it is left alone.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitCancelKeepsInProgressContribution(): void {
    $this->createPayLaterRegistration('Online Event Registration: Annual CiviCRM meet', 'Pending from pay later');
    Contribution::update(FALSE)
      ->addWhere('id', '=', $this->ids['Contribution'][0])
      ->addValue('contribution_status_id:name', 'In Progress')
      ->execute();
    $this->submitParticipantStatus('Cancelled');
    $this->assertContributionStatus('In Progress');
  }

  /**
   * Registering the participant does not mark the pay-later contribution as paid.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSubmitRegisteredKeepsContributionPending(): void {
    $this->createPayLaterRegistration('Online Event Registration: Annual CiviCRM meet', 'Pending from pay later');
    $this->submitParticipantStatus('Registered');
    $this->assertContributionStatus('Pending');
  }

  /**
   * The confirm email says the registration was approved when the status moves to 'Pending from approval'.
   */
  public function testSubmitPendingFromApprovalEmail(): void {
    $this->submitStatusChangeAndCheckEmail('Awaiting approval', 'Pending from approval',
      ['Your registration has been approved. This is an invitation to complete your registration.'],
      ['initially waitlisted']
    );
  }

  /**
   * The confirm email keeps the waitlist wording when the status moves to 'Pending from waitlist'.
   */
  public function testSubmitPendingFromWaitlistEmail(): void {
    $this->submitStatusChangeAndCheckEmail('On waitlist', 'Pending from waitlist',
      ['This is an invitation to complete your registration that was initially waitlisted.'],
      ['has been approved']
    );
  }

  /**
   * @param string $fromStatus
   * @param string $toStatus
   * @param string[] $expected
   * @param string[] $absent
   */
  private function submitStatusChangeAndCheckEmail(string $fromStatus, string $toStatus, array $expected, array $absent): void {
    $participantID = $this->participantCreate(['status_id' => $this->getParticipantStatusID($fromStatus)]);
    $this->ids['Participant'][0] = $participantID;
    $mut = new CiviMailUtils($this);
    $this->submitParticipantStatus($toStatus);
    $mut->checkMailLog($expected, $absent);
    $mut->stop();
  }

  /**
   * Create a pending pay-later event order with the given source and participant status.
   *
   * @param string $source
   * @param string $participantStatus
   *
   * @throws \CRM_Core_Exception
   */
  private function createPayLaterRegistration(string $source, string $participantStatus): void {
    $this->createEventOrder(['source' => $source, 'is_pay_later' => 1]);
    Participant::update(FALSE)
      ->addWhere('id', '=', $this->ids['Participant'][0])
      ->addValue('status_id:name', $participantStatus)
      ->execute();
  }

  /**
   * Submit the batch update form with a new status for the participant.
   *
   * @param string $status
   */
  private function submitParticipantStatus(string $status): void {
    $statusID = $this->getParticipantStatusID($status);
    $this->getTestForm('CRM_Event_Form_Task_Batch', [
      'field' => [$this->ids['Participant'][0] => ['participant_status' => $statusID]],
    ])->postProcess();
    $this->assertEquals($status, Participant::get(FALSE)
      ->addWhere('id', '=', $this->ids['Participant'][0])
      ->addSelect('status_id:name')
      ->execute()->single()['status_id:name']);
  }

  /**
   * @param string $status
   *
   * @throws \CRM_Core_Exception
   */
  private function assertContributionStatus(string $status): void {
    $this->assertSame($status, Contribution::get(FALSE)
      ->addWhere('id', '=', $this->ids['Contribution'][0])
      ->addSelect('contribution_status_id:name')
      ->execute()->single()['contribution_status_id:name']);
  }

}
