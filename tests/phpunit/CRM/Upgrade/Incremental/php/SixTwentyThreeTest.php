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

use Civi\Api4\MessageTemplate;

/**
 * Tests for 6.23 upgrade logic.
 *
 * @group headless
 */
class CRM_Upgrade_Incremental_php_SixTwentyThreeTest extends CiviUnitTestCase {

  private const SETTING = 'member_use_civicrm_membership_payment_table';

  protected function setUp(): void {
    parent::setUp();
    Civi::settings()->revert(self::SETTING);
  }

  protected function tearDown(): void {
    Civi::settings()->revert(self::SETTING);
    $this->revertTemplateToReservedTemplate();
    parent::tearDown();
  }

  public function testKeepMembershipPaymentTableEnabled(): void {
    $this->assertFalse(Civi::settings()->get(self::SETTING));

    CRM_Upgrade_Incremental_php_SixTwentyThree::keepMembershipPaymentTableEnabled();

    $this->assertTrue(Civi::settings()->hasExplicit(self::SETTING));
    $this->assertTrue(Civi::settings()->get(self::SETTING));
  }

  public function testKeepMembershipPaymentTableEnabledLeavesExplicitSetting(): void {
    Civi::settings()->set(self::SETTING, FALSE);

    CRM_Upgrade_Incremental_php_SixTwentyThree::keepMembershipPaymentTableEnabled();

    $this->assertFalse(Civi::settings()->get(self::SETTING));
  }

  /**
   * Test the Smarty variables in a customised recurring notification are swapped for tokens.
   */
  public function testReplaceRecurringNotifyVariables(): void {
    $customised = 'Dear {$displayName},'
      . '{ts 1=$recur_frequency_interval 2=$recur_frequency_unit}Every %1 %2(s){/ts}'
      . '{ts 1=$recur_frequency_interval 2=$recur_frequency_unit 3=$recur_installments}Every %1 %2(s) for %3{/ts}'
      . '{if $recur_installments }{ts 1=$recur_installments}%1 installments{/ts}{/if}'
      . 'Start {$recur_start_date|crmDate} End {$recur_end_date|crmDate} Amount {$recur_amount|crmMoney} {$recur_amount}'
      . '{if $cancelSubscriptionUrl}{ts 1=$cancelSubscriptionUrl}Cancel <a href="%1">here</a>.{/ts}{/if}'
      . '{if $updateSubscriptionBillingUrl}<a href="{$updateSubscriptionBillingUrl}">Update billing</a>{/if}'
      . '{if $updateSubscriptionUrl}{ts 1=$updateSubscriptionUrl}Change <a href="%1">here</a>.{/ts}{/if}';
    MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_recurring_notify')
      ->addWhere('is_default', '=', TRUE)
      ->setValues(['msg_html' => $customised, 'msg_text' => $customised])
      ->execute();
    $this->assertNotEmpty((new CRM_Utils_Check_Component_Tokens())->checkTokens());

    CRM_Upgrade_Incremental_php_SixTwentyThree::replaceRecurringNotifyVariables();

    $expected = 'Dear {contact.display_name},'
      . "{ts 1='{contribution_recur.frequency_interval}' 2='{contribution_recur.frequency_unit:label}'}Every %1 %2(s){/ts}"
      . "{ts 1='{contribution_recur.frequency_interval}' 2='{contribution_recur.frequency_unit:label}' 3='{contribution_recur.installments}'}Every %1 %2(s) for %3{/ts}"
      . "{if {contribution_recur.installments|boolean}}{ts 1='{contribution_recur.installments}'}%1 installments{/ts}{/if}"
      . 'Start {contribution_recur.start_date} End {contribution_recur.end_date} Amount {contribution_recur.amount} {contribution_recur.amount}'
      . "{if {contribution_recur.cancel_url|boolean}}{ts 1='{contribution_recur.cancel_url}'}Cancel <a href=\"%1\">here</a>.{/ts}{/if}"
      . "{if {contribution_recur.update_billing_url|boolean}}<a href=\"{contribution_recur.update_billing_url}\">Update billing</a>{/if}"
      . "{if {contribution_recur.update_url|boolean}}{ts 1='{contribution_recur.update_url}'}Change <a href=\"%1\">here</a>.{/ts}{/if}";
    $template = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_recurring_notify')
      ->addWhere('is_default', '=', TRUE)
      ->addSelect('msg_html', 'msg_text')
      ->execute()->single();
    $this->assertSame($expected, $template['msg_html']);
    $this->assertSame($expected, $template['msg_text']);
    $this->assertEmpty((new CRM_Utils_Check_Component_Tokens())->checkTokens());
  }

  /**
   * Test the credit card variables in the event online receipt are swapped for financial_trxn tokens.
   *
   * Applying the swaps to the previously shipped template gives the shipped template.
   */
  public function testReplaceEventReceiptCardVariables(): void {
    $previous = '              {if !empty($credit_card_type)}
                <tr>
                  <th {$headerStyle}>
                    {ts}Credit Card Information{/ts}
                  </th>
                </tr>
                <tr>
                  <td colspan="2" {$valueStyle}>
                    {$credit_card_type}<br/>
                    {$credit_card_number}<br/>
                    {ts}Expires{/ts}: {$credit_card_exp_date|truncate:7:\'\'|crmDate}
                  </td>
                </tr>
              {/if}';
    MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', 'event_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->setValues(['msg_html' => $previous])
      ->execute();
    $this->assertNotEmpty((new CRM_Utils_Check_Component_Tokens())->checkTokens());

    CRM_Upgrade_Incremental_php_SixTwentyThree::replaceEventReceiptCardVariables();

    $expected = '              {if {financial_trxn.pan_truncation|boolean}}
                <tr>
                  <th {$headerStyle}>
                    {ts}Credit Card Information{/ts}
                  </th>
                </tr>
                <tr>
                  <td colspan="2" {$valueStyle}>
                    {financial_trxn.card_type_id:label}<br/>
                    ************{financial_trxn.pan_truncation}
                  </td>
                </tr>
              {/if}';
    $template = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'event_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->addSelect('msg_html')
      ->execute()->single();
    $this->assertSame($expected, $template['msg_html']);
    $this->assertStringContainsString($expected, file_get_contents(Civi::paths()->getPath('[civicrm.root]/xml/templates/message_templates/event_online_receipt_html.tpl')));
    $this->assertEmpty((new CRM_Utils_Check_Component_Tokens())->checkTokens());
  }

  /**
   * Test the other forms of the card variables in a customised event online receipt are swapped for tokens.
   */
  public function testReplaceEventReceiptCardVariablesCustomised(): void {
    $customised = "{if \$credit_card_type}{\$credit_card_type} {\$credit_card_number}\n{ts}Expires{/ts}: {\$credit_card_exp_date|truncate:7:''|crmDate}{/if}"
      . '{if $credit_card_number}Paid by card{/if}';
    MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', 'event_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->setValues(['msg_html' => $customised, 'msg_text' => $customised])
      ->execute();

    CRM_Upgrade_Incremental_php_SixTwentyThree::replaceEventReceiptCardVariables();

    $expected = "{if {financial_trxn.pan_truncation|boolean}}{financial_trxn.card_type_id:label} ************{financial_trxn.pan_truncation}\n{/if}"
      . '{if {financial_trxn.pan_truncation|boolean}}Paid by card{/if}';
    $template = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'event_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->addSelect('msg_html', 'msg_text')
      ->execute()->single();
    $this->assertSame($expected, $template['msg_html']);
    $this->assertSame($expected, $template['msg_text']);
  }

  /**
   * Test displayName inside a Smarty argument is left for the status check.
   *
   * A token in a quoted argument fails to parse if the name contains a quote,
   * so only the bare variable is swapped.
   */
  public function testReplaceRecurringNotifyVariablesLeavesDisplayNameArguments(): void {
    $customised = '{ts 1=$displayName}Dear %1{/ts}{if $displayName}, hello{/if}';
    MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_recurring_notify')
      ->addWhere('is_default', '=', TRUE)
      ->setValues(['msg_html' => $customised, 'msg_text' => $customised])
      ->execute();

    CRM_Upgrade_Incremental_php_SixTwentyThree::replaceRecurringNotifyVariables();

    $template = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_recurring_notify')
      ->addWhere('is_default', '=', TRUE)
      ->addSelect('msg_html', 'msg_text')
      ->execute()->single();
    $this->assertSame($customised, $template['msg_html']);
    $this->assertSame($customised, $template['msg_text']);
    $this->assertNotEmpty((new CRM_Utils_Check_Component_Tokens())->checkTokens());
  }

}
