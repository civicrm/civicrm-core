<?php

use Civi\Api4\Contribution;
use Civi\Api4\OptionValue;

/**
 * @group headless
 */
class CRM_Invoicing_UtilsTest extends CiviUnitTestCase {

  protected function tearDown(): void {
    $this->relabelInvoicesOption('Invoices / Credit Notes');
    foreach (['tax_enabled', 'invoicing_enabled', 'invoice_is_email_pdf', 'user_dashboard_options'] as $setting) {
      Civi::settings()->revert($setting);
    }
    CRM_Contribute_Task::$_tasks = [];
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Toggling invoicing adds and removes the dashboard tab, whatever it is labelled.
   */
  public function testToggleInvoicingWithRelabelledDashboardOption(): void {
    $this->relabelInvoicesOption('Rechnungen / Gutschriften');
    $invoicesValue = $this->getInvoicesDashboardValue();

    Civi::settings()->set('invoicing_enabled', TRUE);
    $this->assertContains($invoicesValue, $this->getDashboardOptions());
    $this->assertNotContains(FALSE, $this->getDashboardOptions());

    Civi::settings()->set('invoicing_enabled', FALSE);
    $this->assertNotContains($invoicesValue, $this->getDashboardOptions());
  }

  public static function settingCombinations(): array {
    return [
      'neither' => [FALSE, FALSE],
      'tax only' => [TRUE, FALSE],
      'invoicing only' => [FALSE, TRUE],
      'both' => [TRUE, TRUE],
    ];
  }

  /**
   * Tax and invoicing each switch on their own features only.
   *
   * @dataProvider settingCombinations
   */
  public function testSettingCombination(bool $tax, bool $invoicing): void {
    Civi::settings()->set('invoicing_enabled', TRUE);
    Civi::settings()->set('invoice_is_email_pdf', TRUE);
    Civi::settings()->set('tax_enabled', $tax);
    Civi::settings()->set('invoicing_enabled', $invoicing);

    // The deprecated setting is on if either is on.
    $this->assertSame($tax || $invoicing, $this->getLegacySetting());

    // Invoicing: dashboard tab, invoice task, invoice numbers, emailed invoices.
    $this->assertSame($invoicing, in_array($this->getInvoicesDashboardValue(), $this->getDashboardOptions()));
    CRM_Contribute_Task::$_tasks = [];
    $this->assertSame($invoicing, array_key_exists(CRM_Contribute_Task::PDF_INVOICE, CRM_Contribute_Task::tasks()));
    $contactID = $this->individualCreate();
    $contributionID = $this->contributionCreate(['contact_id' => $contactID]);
    $invoiceNumber = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('invoice_number')
      ->execute()->single()['invoice_number'];
    $this->assertSame($invoicing ? 'INV_' . $contributionID : NULL, $invoiceNumber);
    $this->assertSame($invoicing, (bool) Civi::settings()->get('invoice_is_email_pdf'));

    // Tax: the invoice's tax column and totals.
    $html = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'contribution_invoice_receipt',
      'tokenContext' => ['contributionId' => $contributionID, 'contactId' => $contactID],
      'messageTemplate' => [
        'msg_subject' => '',
        'msg_text' => '',
        'msg_html' => file_get_contents(__DIR__ . '/../../../../xml/templates/message_templates/contribution_invoice_receipt_html.tpl'),
      ],
    ])['html'];
    $this->assertSame($tax, str_contains($html, 'Sub Total'));
    $this->assertSame($tax, str_contains($html, Civi::settings()->get('tax_term')));
  }

  /**
   * Setting the deprecated 'invoicing' setting sets both new ones, and is not stored.
   */
  public function testLegacySettingSetsBoth(): void {
    $this->setLegacySetting(TRUE);
    $this->assertTrue(Civi::settings()->get('tax_enabled'));
    $this->assertTrue(Civi::settings()->get('invoicing_enabled'));
    $this->assertContains($this->getInvoicesDashboardValue(), $this->getDashboardOptions());
    $this->assertNull(Civi::settings()->getExplicit('invoicing'));

    // Turning one of them off leaves the deprecated setting on.
    Civi::settings()->set('tax_enabled', FALSE);
    $this->assertTrue($this->getLegacySetting());

    $this->setLegacySetting(FALSE);
    $this->assertFalse(Civi::settings()->get('tax_enabled'));
    $this->assertFalse(Civi::settings()->get('invoicing_enabled'));
    $this->assertFalse($this->getLegacySetting());
    $this->assertNotContains($this->getInvoicesDashboardValue(), $this->getDashboardOptions());
  }

  /**
   * The upgrade copies the old setting into both new ones and removes it.
   */
  public function testUpgradeSplitsSetting(): void {
    CRM_Core_DAO::executeQuery("DELETE FROM civicrm_setting WHERE name IN ('tax_enabled', 'invoicing_enabled', 'invoicing')");
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_setting (name, value, domain_id, is_domain) VALUES ('invoicing', %1, %2, 1)", [
      1 => [serialize(TRUE), 'String'],
      2 => [CRM_Core_Config::domainID(), 'Integer'],
    ]);
    CRM_Upgrade_Incremental_php_SixTwentyThree::splitTaxAndInvoicingSetting();
    Civi::service('settings_manager')->flush();
    $this->assertTrue(Civi::settings()->get('tax_enabled'));
    $this->assertTrue(Civi::settings()->get('invoicing_enabled'));
    $this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM civicrm_setting WHERE name = 'invoicing'"));
  }

  /**
   * Read the deprecated setting, checking that it warns.
   */
  private function getLegacySetting(): bool {
    $deprecations = self::captureErrors(E_USER_DEPRECATED, function () use (&$value) {
      $value = Civi::settings()->get('invoicing');
    });
    $this->assertCount(1, $deprecations);
    $this->assertStringContainsString("'invoicing' setting is deprecated", $deprecations[0]);
    return $value;
  }

  /**
   * Set the deprecated setting, checking that it warns.
   */
  private function setLegacySetting(bool $value): void {
    $deprecations = self::captureErrors(E_USER_DEPRECATED, function () use ($value) {
      Civi::settings()->set('invoicing', $value);
    });
    $this->assertCount(1, $deprecations);
    $this->assertStringContainsString("'invoicing' setting is deprecated", $deprecations[0]);
  }

  private function getInvoicesDashboardValue(): string {
    return CRM_Core_OptionGroup::getRowValues('user_dashboard_options', 'Invoices / Credit Notes')['value'];
  }

  private function getDashboardOptions(): array {
    return $this->callAPISuccess('Setting', 'get', ['return' => 'user_dashboard_options'])['values'][CRM_Core_Config::domainID()]['user_dashboard_options'];
  }

  /**
   * @param string $label
   */
  private function relabelInvoicesOption(string $label): void {
    OptionValue::update(FALSE)
      ->addWhere('option_group_id:name', '=', 'user_dashboard_options')
      ->addWhere('name', '=', 'Invoices / Credit Notes')
      ->addValue('label', $label)
      ->execute();
  }

}
