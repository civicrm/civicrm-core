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
use Civi\Api4\Address;
use Civi\Api4\Domain;
use Civi\Api4\Email;
use Civi\Api4\EntityFile;
use Civi\Api4\Order;

/**
 *  Test APIv3 civicrm_contribute_* functions
 *
 * @package CiviCRM_APIv3
 * @subpackage API_Contribution
 * @group headless
 */
class CRM_Contribute_Form_Task_InvoiceTest extends CiviUnitTestCase {

  protected $_individualId;

  /**
   * Clean up after each test.
   */
  public function tearDown(): void {
    $_GET = $_REQUEST = [];
    $this->quickCleanUpFinancialEntities();
    $this->revertTemplateToReservedTemplate('contribution_invoice_receipt');
    CRM_Utils_Hook::singleton()->reset();
    parent::tearDown();
  }

  /**
   * CRM-17815 - Test due date and payment advice block in generated
   * invoice pdf for pending and completed contributions
   */
  public function testInvoiceForDueDate(): void {
    $contactIds = [];
    $params = [
      'output' => 'pdf_invoice',
      'forPage' => 1,
    ];

    $contactID = $this->individualCreate();
    $this->callAPISuccess('Address', 'create', [
      'contact_id' => $contactID,
      'street_address' => '9 Downing Street',
      'state_province_id' => 'Maine',
      'supplemental_address_1' => 'Back Alley',
      'supplemental_address_2' => 'Left corner',
      'postal_code' => '90990',
      'city' => 'Auckland',
      'country_id' => 'US',
    ]);
    $contributionParams = [
      'contact_id' => $contactID,
      'total_amount' => 100,
      'financial_type_id' => 'Donation',
      'source' => 'Donor gift',
    ];
    $result = $this->callAPISuccess('Contribution', 'create', $contributionParams);

    $contributionParams['contribution_status_id'] = 2;
    $contributionParams['is_pay_later'] = 1;
    $contribution = $this->callAPISuccess('Contribution', 'create', $contributionParams);

    $contribution3 = $this->callAPISuccess('Contribution', 'create', $contributionParams);
    $this->callAPISuccess('Payment', 'create', ['total_amount' => 8, 'contribution_id' => $contribution3['id']]);

    $this->callAPISuccess('Contribution', 'create', ['id' => $contribution3['id'], 'is_pay_later' => 0]);

    $contributionIDs = [
      [$result['id']],
      [$contribution['id']],
      [$contribution3['id']],
    ];

    $contactIds[] = $this->_individualId;
    foreach ($contributionIDs as $contributionID) {
      $invoiceHTML[current($contributionID)] = CRM_Contribute_Form_Task_Invoice::printPDF($contributionID, $params, $contactIds);
    }

    $this->assertStringNotContainsString('Due Date', $invoiceHTML[$result['id']]);
    $this->assertStringNotContainsString('PAYMENT ADVICE', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('Mr. Anthony Anderson II', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('Left corner ME', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('9 Downing Street Back Alley', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('Auckland  90990', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('United States', $invoiceHTML[$result['id']]);
    $this->assertStringContainsString('Donor gift', $invoiceHTML[$result['id']]);

    $this->assertStringContainsString('Due Date', $invoiceHTML[$contribution['id']]);
    $this->assertStringContainsString('PAYMENT ADVICE', $invoiceHTML[$contribution['id']]);

    $this->assertStringContainsString('AMOUNT DUE:</font></b></td>
        <td style="text-align:right;"><b><font size="1">$92.00</font></b></td>', $invoiceHTML[$contribution3['id']]);
  }

  /**
   * PR 13477 - Fix incorrect display of Line Items created via API
   * when printing invoice (for Participants).
   *
   * @throws \CRM_Core_Exception
   */
  public function testInvoiceForLineItems(): void {

    $this->enableTaxAndInvoicing();

    $event = $this->eventCreatePaid([]);

    $individualOneID = $this->individualCreate();
    $individualTwoID = $this->individualCreate();

    $priceSetId = $this->ids['PriceSet']['PaidEvent'];
    $priceField = $this->callAPISuccess('PriceField', 'get', ['price_set_id' => $priceSetId]);
    $priceFieldValues = $this->callAPISuccess('PriceFieldValue', 'get', [
      'sequential' => 1,
      'price_field_id' => $priceField['id'],
    ]);

    $lineItemParams = [
      [
        'line_item' => [
          $this->ids['PriceField']['PaidEvent'] => [
            'price_field_id' => $priceField['id'],
            'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_standard'],
            'qty' => 1,
            'entity_table' => 'civicrm_participant',
          ],
        ],
        // participant params
        'params' => [
          'contact_id' => $individualOneID,
          'event_id' => $event['id'],
          'status_id' => 1,
        ],
      ],
      [
        'line_item' => [
          $this->ids['PriceField']['PaidEvent'] => [
            'price_field_id' => $priceField['id'],
            'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student'],
            'qty' => 1,
            'entity_table' => 'civicrm_participant',
          ],
        ],
        // participant params
        'params' => [
          'contact_id' => $individualTwoID,
          'event_id' => $event['id'],
          'status_id' => 1,
        ],
      ],
    ];

    $orderParams = [
      'contact_id' => $individualOneID,
      'financial_type_id' => $priceFieldValues['values'][0]['financial_type_id'],
      'currency' => 'USD',
      'line_items' => $lineItemParams,
    ];

    $order = $this->callAPISuccess('Order', 'create', $orderParams);

    $pdfParams = [
      'output' => 'pdf_invoice',
      'forPage' => 1,
    ];

    $invoiceHTML = CRM_Contribute_Form_Task_Invoice::printPDF([$order['id']], $pdfParams, [$individualOneID]);

    $lineItems = $this->callAPISuccess('LineItem', 'get', ['contribution_id' => $order['id']]);

    foreach ($lineItems['values'] as $lineItem) {
      $this->assertStringContainsString("<font size=\"1\">$" . $lineItem['line_total'] . '</font>', $invoiceHTML);
    }

    $totalAmount = $this->formatMoneyInput($order['values'][$order['id']]['total_amount']);
    $this->assertStringContainsString("TOTAL USD</font></b></td>
        <td style=\"text-align:right;\"><font size=\"1\">$" . $totalAmount . '</font>', $invoiceHTML);

  }

  /**
   * Test invoices if payment is made with different currency.
   *
   * https://lab.civicrm.org/dev/core/issues/2269
   */
  public function testThatInvoiceShowsTheActualContributionCurrencyInsteadOfTheDefaultOne(): void {
    $this->setDefaultCurrency('USD');
    $contactID = Domain::get()->addSelect('contact_id')->execute()->first()['contact_id'];
    Address::create()->setValues(['contact_id' => $contactID, 'city' => 'Beverley Hills', 'state_province_id:label' => 'California', 'country_id:label' => 'United States', 'postal_code' => '90210'])->execute();
    Civi::cache('metadata')->clear();
    $this->_individualId = $this->individualCreate();

    $contributionID = $this->setupContribution();

    $params = [
      'output' => 'pdf_invoice',
      'forPage' => 1,
    ];

    $invoiceHTML = CRM_Contribute_Form_Task_Invoice::printPDF([$contributionID], $params, [$this->_individualId]);

    $this->assertStringNotContainsString('$', $invoiceHTML);
    $this->assertStringNotContainsString('Amount USD', $invoiceHTML);
    $this->assertStringNotContainsString('TOTAL USD', $invoiceHTML);
    $this->assertStringContainsString('£0.00', $invoiceHTML);
    $this->assertStringContainsString('£100.00', $invoiceHTML);
    $this->assertStringContainsString('Amount GBP', $invoiceHTML);
    $this->assertStringContainsString('TOTAL GBP', $invoiceHTML);
    $this->assertStringContainsString('California', $invoiceHTML);
    $this->assertStringContainsString('90210', $invoiceHTML);
    $this->assertStringContainsString('United States', $invoiceHTML);
    $this->assertStringContainsString('Default Domain Name', $invoiceHTML);
  }

  /**
   * Test invoice contact fields.
   */
  public function testInvoiceContactFields(): void {
    $this->swapMessageTemplateForTestTemplate('contribution_invoice_receipt');
    $contactID = $this->individualCreate([
      'postal_code' => '2345',
      'street_address' => 'on my street',
      'supplemental_address_1' => 'and more detail',
      'supplemental_address_2' => 'and more',
      'stateProvinceAbbreviation' => 'ME',
      'city' => 'Baltimore',
      'country' => 'US',
      'external_identifier' => '2345',
    ]);
    $params = [
      'output' => 'pdf_invoice',
      'forPage' => 1,
    ];
    $invoiceHTML = CRM_Contribute_Form_Task_Invoice::printPDF([$this->setupContribution(['contact_id' => $contactID])], $params, [$contactID]);
    $expected = [
      'externalIdentifier (token):::2345',
      'displayName (token):::Mr. Anthony Anderson II',
      'currency (token):::GBP',
      'currency (smarty):::GBP',
    ];
    foreach ($expected as $string) {
      $this->assertStringContainsString($string, $invoiceHTML);
    }
  }

  /**
   * Set up a contribution.
   *
   * @param array $params
   *
   * @return int
   */
  protected function setupContribution(array $params = []): int {
    $contributionParams = array_merge([
      'contact_id' => $this->_individualId,
      'total_amount' => 100,
      'currency' => 'GBP',
      'financial_type_id' => 'Donation',
      'contribution_status_id' => 1,
    ], $params);
    return (int) $this->callAPISuccess('Contribution', 'create', $contributionParams)['id'];
  }

  /**
   * The activity's copy of a downloaded invoice is saved before the PDF is
   * streamed, so nothing renders a PDF after the response is complete.
   */
  public function testDownloadSavesActivityBeforeStreaming(): void {
    $this->createLoggedInUser();
    $contactID = $this->individualCreate();
    $contributionID = $this->setupContribution(['contact_id' => $contactID]);
    try {
      CRM_Contribute_Form_Task_Invoice::printPDF([$contributionID], ['output' => 'pdf_invoice'], [$contactID]);
      $this->fail('Expected the PDF to be streamed');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $this->assertSame('pdf', $e->errorData['output']);
    }
    $activity = Activity::get(FALSE)
      ->addSelect('id')
      ->addWhere('activity_type_id:name', '=', 'Downloaded Invoice')
      ->addWhere('target_contact_id', 'CONTAINS', $contactID)
      ->execute()->single();
    $this->assertCount(1, EntityFile::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_activity')
      ->addWhere('entity_id', '=', $activity['id'])
      ->execute());
  }

  /**
   * Emailing an invoice checks whether the contribution's contact can be
   * emailed, not the logged-in user.
   */
  public function testEmailSkipsContactWhoCannotBeEmailed(): void {
    $this->createLoggedInUser();
    $contactID = $this->individualCreate(['do_not_email' => 1]);
    $contributionID = $this->setupContribution(['contact_id' => $contactID]);
    $fromEmails = CRM_Core_BAO_Email::getFromEmail();
    $form = $this->getTestForm('CRM_Contribute_Form_Task_Invoice', [
      'output' => 'email_invoice',
      'from_email_address' => array_key_first($fromEmails),
      'email_comment' => '',
    ], ['id' => $contributionID]);
    $form->processForm();
    $this->assertSame(0, $form->getMailCount());
  }

  /**
   * Downloading an invoice records the activity against the contribution's
   * contact, not the logged-in user.
   */
  public function testDownloadActivityTargetsContributionContact(): void {
    $this->createLoggedInUser();
    $contactID = $this->individualCreate();
    $contributionID = $this->setupContribution(['contact_id' => $contactID]);
    $form = $this->getTestForm('CRM_Contribute_Form_Task_Invoice', [
      'output' => 'pdf_invoice',
    ], ['id' => $contributionID]);
    $form->processForm();
    $this->assertSame('pdf', $form->getException()->errorData['output']);
    $activity = Activity::get(FALSE)
      ->addSelect('target_contact_id')
      ->addWhere('activity_type_id:name', '=', 'Downloaded Invoice')
      ->execute()->single();
    $this->assertSame([$contactID], $activity['target_contact_id']);
  }

  public function testPDFGenerationPermissionChecks(): void {
    $params = [
      'output' => 'pdf_invoice',
      'forPage' => 1,
    ];

    $contactID = $this->individualCreate();
    $this->callAPISuccess('Address', 'create', [
      'contact_id' => $contactID,
      'street_address' => '9 Downing Street',
      'state_province_id' => 'Maine',
      'supplemental_address_1' => 'Back Alley',
      'supplemental_address_2' => 'Left corner',
      'postal_code' => '90990',
      'city' => 'Auckland',
      'country_id' => 'US',
    ]);
    $contributionParams = [
      'contact_id' => $contactID,
      'total_amount' => 100,
      'financial_type_id' => 'Donation',
      'source' => 'Donor gift',
    ];
    $result = $this->callAPISuccess('Contribution', 'create', $contributionParams);
    $loggedInContactID = $this->createLoggedInUser();
    $this->setPermissions(['view my invoices']);
    $form = $this->getTestForm('CRM_Contribute_Form_Task_Invoice', $params, ['id' => $result['id'], 'cid' => $loggedInContactID]);
    try {
      $form->processForm(\Civi\Test\FormWrapper::VALIDATED);
    }
    catch (\CRM_Core_Exception_PrematureExitException $e) {
      $this->assertStringContainsString('Cannot generate invoices for these contributions. Select only your own contributions', $e->getMessage());
    }
    $this->setPermissions(['access CiviContribute']);
    $form->processForm();
    $this->callAPISuccess('Contribution', 'create', [
      'id' => $result['id'],
      'contact_id' => $loggedInContactID,
    ]);
    $this->setPermissions(['view my invoices']);
    $form->processForm();
  }

  /**
   * The invoice route checks the cid in the URL; a cid sent by POST must not open another contact's invoice.
   */
  public function testViewMyInvoicesRefusesPostedContactId(): void {
    $otherContactID = $this->individualCreate([], 'other');
    $otherContributionID = $this->setupContribution(['contact_id' => $otherContactID]);
    $loggedInContactID = $this->createLoggedInUser();
    $this->setPermissions(['view my invoices']);

    $this->assertTrue($this->isPrintPDFRefused(['cid' => $loggedInContactID], ['cid' => $otherContactID, 'id' => $otherContributionID]), "Another contact's invoice was printed");
  }

  public function testViewMyInvoicesPrintsOwnInvoice(): void {
    $loggedInContactID = $this->createLoggedInUser();
    $ownContributionID = $this->setupContribution(['contact_id' => $loggedInContactID]);
    $this->setPermissions(['view my invoices']);

    $this->assertFalse($this->isPrintPDFRefused(['cid' => $loggedInContactID, 'id' => $ownContributionID]), 'The own invoice was refused');
  }

  /**
   * Request the invoice route's page callback with the given GET and POST values.
   */
  private function isPrintPDFRefused(array $get, array $post = []): bool {
    $_GET = $get;
    $_REQUEST = $post + $get;
    $this->assertTrue(CRM_Core_Permission::checkDownloadInvoice(), 'The route refused the request');
    ob_start();
    try {
      CRM_Contribute_Form_Task_Invoice::getPrintPDF();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return str_contains($e->getMessage(), 'Select only your own contributions');
    }
    finally {
      ob_end_clean();
    }
    return FALSE;
  }

  /**
   * Emailing a contribution's invoice copies the CC chosen on the form,
   * in place of the contribution page's own cc and bcc.
   */
  public function testEmailCopiesFormCc(): void {
    $this->createLoggedInUser();
    $contactID = $this->individualCreate();
    $contributionPage = $this->createTestEntity('ContributionPage', [
      'title' => 'Invoice page',
      'financial_type_id:name' => 'Donation',
      'cc_receipt' => 'page.cc@example.org',
      'bcc_receipt' => 'page.bcc@example.org',
    ]);
    $contributionID = $this->setupContribution([
      'contact_id' => $contactID,
      'contribution_page_id' => $contributionPage['id'],
    ]);
    $ccContactID = $this->individualCreate(['email' => 'cc.invoice@example.org'], 1);
    $ccEmailID = Email::get(FALSE)
      ->addSelect('id')
      ->addWhere('contact_id', '=', $ccContactID)
      ->execute()->single()['id'];
    $mut = new CiviMailUtils($this, TRUE);

    CRM_Contribute_Form_Task_Invoice::printPDF([$contributionID], [
      'output' => 'email_invoice',
      'from_email_address' => array_key_first(CRM_Core_BAO_Email::getFromEmail()),
      'email_comment' => '',
      'cc_id' => (string) $ccEmailID,
    ], [$contactID]);

    $mails = $mut->getAllMessages('array');
    $mut->stop();
    $this->assertCount(1, $mails);
    $this->assertMatchesRegularExpression('/^Cc: .*cc\.invoice@example\.org/m', $mails[0]['headers']);
    $recipients = $mails[0]['headers'] . $mails[0]['recipient_email'];
    $this->assertStringNotContainsString('page.cc@example.org', $recipients);
    $this->assertStringNotContainsString('page.bcc@example.org', $recipients);
  }

  /**
   * Special characters in the names of CC contacts don't break the Cc header.
   */
  public function testEmailEscapesCcNames(): void {
    $this->createLoggedInUser();
    $contactID = $this->individualCreate();
    $contributionID = $this->setupContribution(['contact_id' => $contactID]);
    $ccContacts = [
      'quoted@example.org' => ['first_name' => 'Quote "Demo"', 'last_name' => 'Review'],
      'backslash@example.org' => ['first_name' => 'Back\\', 'last_name' => 'Slash (Test'],
    ];
    $ccEmailIDs = $expected = [];
    foreach ($ccContacts as $address => $name) {
      $ccContact = $this->createTestEntity('Contact', $name + ['contact_type' => 'Individual'], $address);
      $ccEmailIDs[] = $this->createTestEntity('Email', [
        'contact_id' => $ccContact['id'],
        'email' => $address,
      ], $address)['id'];
      $expected[$address] = '"' . addcslashes($name['last_name'] . ', ' . $name['first_name'], '"\\') . '"';
    }
    $mut = new CiviMailUtils($this, TRUE);

    CRM_Contribute_Form_Task_Invoice::printPDF([$contributionID], [
      'output' => 'email_invoice',
      'from_email_address' => array_key_first(CRM_Core_BAO_Email::getFromEmail()),
      'email_comment' => '',
      'cc_id' => implode(',', $ccEmailIDs),
    ], [$contactID]);

    $mails = $mut->getAllMessages('array');
    $mut->stop();
    $this->assertCount(1, $mails);
    $headers = preg_replace('/\r?\n[ \t]+/', ' ', $mails[0]['headers']);
    $this->assertSame(1, preg_match('/^Cc: (.*)$/m', $headers, $matches));
    // The SMTP mailer uses this parser to find the recipients.
    $parsed = (new Mail_RFC822())->parseAddressList(trim($matches[1]), 'localhost', FALSE);
    $this->assertIsArray($parsed, 'The Cc header is not a valid address list: ' . $matches[1]);
    $actual = [];
    foreach ($parsed as $recipient) {
      $actual[$recipient->mailbox . '@' . $recipient->host] = $recipient->personal;
    }
    ksort($expected);
    ksort($actual);
    $this->assertSame($expected, $actual);
  }

  /**
   * An emailed invoice for an event registration is titled after the event.
   */
  public function testEmailedEventInvoiceSubject(): void {
    $this->createLoggedInUser();
    $event = $this->eventCreatePaid(['title' => 'Annual Gala']);
    $contactID = $this->individualCreate();
    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $contactID,
        'financial_type_id:name' => 'Event Fee',
      ])
      ->addLineItem([
        'entity_table' => 'civicrm_participant',
        'entity_id.event_id' => $event['id'],
        'entity_id.contact_id' => $contactID,
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_standard'],
      ])
      ->execute()->single()['id'];
    $mut = new CiviMailUtils($this, TRUE);

    CRM_Contribute_Form_Task_Invoice::printPDF([$contributionID], [
      'output' => 'email_invoice',
      'from_email_address' => array_key_first(CRM_Core_BAO_Email::getFromEmail()),
      'email_comment' => '',
    ], [$contactID]);

    $mails = $mut->getAllMessages('array');
    $mut->stop();
    $this->assertCount(1, $mails);
    $this->assertMatchesRegularExpression('/^Subject: Event Registration Invoice: Annual Gala\s+- /m', $mails[0]['headers']);
    $activity = Activity::get(FALSE)
      ->addSelect('subject')
      ->addWhere('activity_type_id:name', '=', 'Emailed Invoice')
      ->addWhere('source_record_id', '=', $contributionID)
      ->execute()->single();
    $this->assertStringContainsString('Event Registration Invoice: Annual Gala', $activity['subject']);
  }

}
