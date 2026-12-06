<?php

class CRM_Contribute_Form_ContributionPage_SettingsTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanup(['civicrm_contribution_page']);
    parent::tearDown();
  }

  /**
   * Set up a correct array of form values.
   *
   * @return array
   */
  private function getCorrectFormFields() {
    return [
      'title' => 'Test contribution page',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'start_date' => date('Y-m-d'),
      'end_date' => date('Y-m-d', time() + 86400),
    ];
  }

  /**
   * Test correct form submission.
   */
  public function testValidFormSubmission(): void {
    $values = $this->getCorrectFormFields();
    $form = new CRM_Contribute_Form_ContributionPage_Settings();
    $validationResult = \CRM_Contribute_Form_ContributionPage_Settings::formRule($values, [], $form);
    $this->assertEmpty($validationResult);
  }

  /**
   * Test end date not allowed with only 'time' part.
   */
  public function testEndDateWithoutDateNotAllowed(): void {
    $values = $this->getCorrectFormFields();
    $values['end_date'] = '00:01';
    $form = new CRM_Contribute_Form_ContributionPage_Settings();
    $validationResult = \CRM_Contribute_Form_ContributionPage_Settings::formRule($values, [], $form);
    $this->assertArrayHasKey('end_date', $validationResult);
  }

  /**
   * Test end date must be after start date.
   */
  public function testEndDateBeforeStartDateNotAllowed(): void {
    $values = $this->getCorrectFormFields();
    $values['end_date'] = '1900-01-01 00:00';
    $form = new CRM_Contribute_Form_ContributionPage_Settings();
    $validationResult = \CRM_Contribute_Form_ContributionPage_Settings::formRule($values, [], $form);
    $this->assertArrayHasKey('end_date', $validationResult);
  }

  /**
   * Test that the Save button returns to the same tab.
   *
   * @see https://lab.civicrm.org/dev/core/-/issues/6949
   */
  public function testSaveReturnsToTab(): void {
    $contributionPage = $this->createTestEntity('ContributionPage', [
      'title' => 'Test contribution page',
      'financial_type_id:name' => 'Donation',
    ]);
    $form = $this->getTestForm('CRM_Contribute_Form_ContributionPage_Settings', [
      '_qf_button_name' => '_qf_Settings_upload',
      // Always submitted by the browser, even when empty.
      'goal_amount' => '',
    ] + $this->getCorrectFormFields(), ['action' => 'update', 'reset' => 1, 'id' => $contributionPage['id']]);
    $form->processForm();
    $this->assertStringContainsString('civicrm/admin/contribute/settings', $form->getException()->errorData['url']);
  }

}
