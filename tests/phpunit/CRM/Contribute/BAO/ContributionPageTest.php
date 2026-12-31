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
 * Class CRM_Contribute_BAO_ContributionPageTest
 * @group headless
 */
class CRM_Contribute_BAO_ContributionPageTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Test setValues() method
   */
  public function testSetValues(): void {

    $params = [
      'title' => 'Test Contribution Page',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'is_active' => 1,
    ];

    $contributionPage = CRM_Contribute_BAO_ContributionPage::writeRecord($params);

    $id = $contributionPage->id;
    $values = [];
    CRM_Contribute_BAO_ContributionPage::setValues($id, $values);

    $this->assertEquals($params['title'], $values['title'], 'Verify contribution title.');
    $this->assertEquals($this->getFinancialTypeID('Donation'), $values['financial_type_id'], 'Verify financial types id.');
    $this->assertSame('1', $values['is_active'], 'Verify contribution is_active value.');
    $this->callAPISuccess('ContributionPage', 'delete', ['id' => $contributionPage->id]);
  }

  /**
   * Test copy() method
   */
  public function testcopy(): void {
    $params = [
      'qfkey' => '9a3ef3c08879ad4c8c109b21c583400e',
      'title' => 'Test Contribution Page',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'intro_text' => '',
      'footer_text' => 'Thanks',
      'is_for_organization' => 0,
      'for_organization' => ' I am contributing on behalf of an organization',
      'goal_amount' => '400',
      'is_active' => 1,
      'honor_block_title' => '',
      'honor_block_text' => '',
      'start_date' => '20091022105900',
      'start_date_time' => '10:59AM',
      'end_date' => '19700101000000',
      'end_date_time' => '',
      'is_credit_card_only' => '',
    ];

    $contributionPage = CRM_Contribute_BAO_ContributionPage::writeRecord($params);
    $copyContributionPage = CRM_Contribute_BAO_ContributionPage::copy($contributionPage->id);
    $this->assertEquals($this->getFinancialTypeID('Donation'), $copyContributionPage->financial_type_id, 'Check for Financial type id.');
    $this->assertSame('400.00', $copyContributionPage->goal_amount, 'Check for goal amount.');
    $this->callAPISuccess('ContributionPage', 'delete', ['id' => $contributionPage->id]);
    $this->callAPISuccess('ContributionPage', 'delete', ['id' => $copyContributionPage->id]);
  }

  /**
   * Test the recurring contribution start notification.
   */
  public function testRecurringNotifyStart(): void {
    $html = $this->sendRecurringNotification(CRM_Contribute_WorkflowMessage_RecurringNotify::START)['html'];
    $this->assertStringContainsString('This recurring contribution will be automatically processed every 2 month(s) for a total of 12 installment(s).', $html);
    $this->assertStringContainsString('Start Date: ' . CRM_Utils_Date::customFormat('2021-07-23 15:39:20'), $html);
    foreach (['civicrm/contribute/unsubscribe', 'civicrm/contribute/updatebilling', 'civicrm/contribute/updaterecur'] as $path) {
      $this->assertStringContainsString(htmlentities($this->getExpectedSubscriptionUrl($path), ENT_QUOTES), $html);
    }
    $this->assertNull(CRM_Core_Smarty::singleton()->getTemplateVars('cancelSubscriptionUrl'));
  }

  /**
   * Test the recurring contribution end notification.
   */
  public function testRecurringNotifyEnd(): void {
    $html = $this->sendRecurringNotification(CRM_Contribute_WorkflowMessage_RecurringNotify::END)['html'];
    $this->assertStringContainsString('You have successfully completed 12 recurring contributions.', $html);
    $this->assertStringContainsString(CRM_Utils_Date::customFormat('2021-07-23 15:39:20'), $html);
    $this->assertStringContainsString(CRM_Utils_Date::customFormat('2022-07-23 15:39:20'), $html);
    $this->assertStringNotContainsString('civicrm/contribute/unsubscribe', $html);
  }

  /**
   * Test the recurring notification is copied to the contribution page's cc and bcc addresses.
   */
  public function testRecurringNotifyCcAndBcc(): void {
    $this->createTestEntity('ContributionPage', [
      'title' => 'Monthly giving',
      'financial_type_id:name' => 'Donation',
      'is_email_receipt' => TRUE,
      'receipt_from_email' => 'from@example.org',
      'cc_receipt' => 'cc@example.org',
      'bcc_receipt' => 'bcc@example.org',
    ]);
    $mailParams = $this->sendRecurringNotification(CRM_Contribute_WorkflowMessage_RecurringNotify::START, [
      'contribution_page_id' => $this->ids['ContributionPage']['default'],
    ]);
    $this->assertSame('cc@example.org', $mailParams['cc']);
    $this->assertSame('bcc@example.org', $mailParams['bcc']);
  }

  /**
   * Send the recurring notification for a recurring contribution, returning the mail params.
   *
   * @param string $type
   * @param array $contributionValues
   *
   * @return array
   */
  private function sendRecurringNotification(string $type, array $contributionValues = []): array {
    putenv('TIME_FUNC=frozen');
    CRM_Utils_Time::setTime('2021-09-18 23:58:00');
    $contactID = $this->individualCreate();
    $recur = $this->createTestEntity('ContributionRecur', [
      'contact_id' => $contactID,
      'amount' => 10,
      'frequency_unit' => 'month',
      'frequency_interval' => 2,
      'installments' => 12,
      'start_date' => '2021-07-23 15:39:20',
      'end_date' => '2022-07-23 15:39:20',
      'is_email_receipt' => TRUE,
      'payment_processor_id' => $this->processorCreate(),
      'financial_type_id:name' => 'Donation',
    ]);
    $contribution = $this->createTestEntity('Contribution', $contributionValues + [
      'contact_id' => $contactID,
      'financial_type_id:name' => 'Donation',
      'total_amount' => 10,
      'contribution_recur_id' => $recur['id'],
    ]);
    $mailParams = NULL;
    Civi::dispatcher()->addListener('hook_civicrm_alterMailParams', function($e) use (&$mailParams) {
      if ($e->context === 'singleEmail') {
        $mailParams = $e->params;
      }
    });
    CRM_Contribute_BAO_ContributionPage::recurringNotify($contribution['id'], $type);
    $this->assertNotNull($mailParams, 'Recurring notification not sent');
    return $mailParams;
  }

  /**
   * Get the url the payment processor gives for the recurring contribution.
   *
   * @param string $path
   *
   * @return string
   */
  private function getExpectedSubscriptionUrl(string $path): string {
    $contactID = $this->ids['Contact']['individual_0'];
    $checksum = CRM_Contact_BAO_Contact_Utils::generateChecksum($contactID, NULL, 'inf');
    return CRM_Utils_System::url($path, 'reset=1&crid=' . $this->ids['ContributionRecur']['default'] . '&cs=' . $checksum, TRUE, NULL, FALSE, TRUE);
  }

}
