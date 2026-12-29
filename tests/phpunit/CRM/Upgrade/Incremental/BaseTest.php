<?php

use Civi\Api4\ActionSchedule;
use Civi\Api4\MessageTemplate;
use Civi\Api4\Translation;

/**
 * @group headless
 */
class CRM_Upgrade_Incremental_BaseTest extends CiviUnitTestCase {
  use CRMTraits_Custom_CustomDataTrait;

  public function tearDown(): void {
    $this->quickCleanup(['civicrm_saved_search', 'civicrm_action_schedule', 'civicrm_translation']);
    if ($this->getTestEntityID('MessageTemplate')) {
      MessageTemplate::delete(FALSE)->addWhere('id', '=', $this->getTestEntityID('MessageTemplate'))->execute();
    }
    $this->revertTemplateToReservedTemplate();
    parent::tearDown();
  }

  /**
   * Test message upgrade process.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMessageTemplateUpgrade(): void {
    $templates = $this->callAPISuccess('MessageTemplate', 'get', ['workflow_name' => 'membership_online_receipt'])['values'];
    foreach ($templates as $template) {
      $this->callAPISuccess('MessageTemplate', 'create', ['msg_html' => 'great what a cool member you are', 'id' => $template['id']]);
      $msg_html = $this->callAPISuccessGetValue('MessageTemplate', ['id' => $template['id'], 'return' => 'msg_html']);
      $this->assertSame('great what a cool member you are', $msg_html);
    }
    $messageTemplateObject = new CRM_Upgrade_Incremental_MessageTemplates('5.69.alpha1');
    $messageTemplateObject->updateTemplates();

    foreach ($templates as $template) {
      $msg_html = MessageTemplate::get()->addWhere('id', '=', $template['id'])->execute()->first()['msg_html'];
      $this->assertStringContainsString('{assign var="greeting" value="{contact.email_greeting_display}"}{if $greeting}<p>{$greeting},</p>{/if}', $msg_html);
    }
  }

  /**
   * Test that a string replacement in a message template can be done.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMessageTemplateStringReplace(): void {
    MessageTemplate::update()->setValues(['msg_html' => '{$display_name}'])->addWhere(
      'workflow_name', '=', 'contribution_invoice_receipt'
    )->execute();
    $upgrader = new CRM_Upgrade_Incremental_MessageTemplates('5.61.0');
    $check = new CRM_Utils_Check_Component_Tokens();
    $message = $check->checkTokens()[0];
    $this->assertSame('<p>You are using tokens that have been removed or deprecated.</p><ul><li>Please review your contribution_invoice_receipt message template and remove references to the token {$display_name} as it has been replaced by {contact.display_name}</li></ul></p>', $message->getMessage());
    $upgrader->replaceTokenInTemplate('contribution_invoice_receipt', '$display_name', 'contact.display_name');
    $templates = MessageTemplate::get()->addSelect('msg_html')
      ->addWhere(
        'workflow_name', '=', 'contribution_invoice_receipt'
      )->execute();
    foreach ($templates as $template) {
      $this->assertSame('{contact.display_name}', $template['msg_html']);
    }
    $messages = $check->checkTokens();
    $this->assertEmpty($messages);
    $this->revertTemplateToReservedTemplate('contribution_invoice_receipt');
  }

  /**
   * Test that a token replacement also updates the template's translations.
   */
  public function testMessageTemplateTranslationStringReplace(): void {
    $invoiceTemplateID = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_invoice_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->execute()->single()['id'];
    $otherTemplateID = MessageTemplate::get(FALSE)
      ->addWhere('workflow_name', '=', 'contribution_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->execute()->single()['id'];
    Translation::save(FALSE)->setRecords([
      ['entity_id' => $invoiceTemplateID, 'entity_field' => 'msg_html', 'status_id:name' => 'active', 'string' => 'Bonjour {$display_name}'],
      ['entity_id' => $invoiceTemplateID, 'entity_field' => 'msg_subject', 'status_id:name' => 'draft', 'string' => 'Facture {$display_name}'],
      ['entity_id' => $otherTemplateID, 'entity_field' => 'msg_html', 'status_id:name' => 'active', 'string' => 'Merci {$display_name}'],
    ])->setDefaults([
      'entity_table' => 'civicrm_msg_template',
      'language' => 'fr_FR',
    ])->execute();
    $check = new CRM_Utils_Check_Component_Tokens();
    $this->assertNotEmpty($check->checkTokens());

    (new CRM_Upgrade_Incremental_MessageTemplates('5.61.0'))->replaceTokenInTemplate('contribution_invoice_receipt', '$display_name', 'contact.display_name');

    $translations = Translation::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_msg_template')
      ->addOrderBy('id')
      ->execute()->column('string');
    $this->assertSame(['Bonjour {contact.display_name}', 'Facture {contact.display_name}', 'Merci {$display_name}'], $translations);
    $this->assertEmpty($check->checkTokens());
  }

  /**
   * Test a replacement whose arguments already have braces, as in the 6.15 upgrade.
   */
  public function testMessageTemplateStringReplaceBracedArguments(): void {
    $templateID = $this->setDefaultTemplateHtml('contribution_online_receipt', 'Price {contribution_product.price|crmMoney}');
    $this->createTestEntity('Translation', [
      'entity_table' => 'civicrm_msg_template',
      'entity_id' => $templateID,
      'entity_field' => 'msg_html',
      'language' => 'fr_FR',
      'status_id:name' => 'active',
      'string' => 'Prix {contribution_product.price|crmMoney}',
    ]);

    (new CRM_Upgrade_Incremental_MessageTemplates('6.15.beta1'))->replaceTokenInTemplate('contribution_online_receipt', '{contribution_product.price|crmMoney}', '{contribution_product.product_id.price|crmMoney}');

    $this->assertSame('Price {contribution_product.product_id.price|crmMoney}', MessageTemplate::get(FALSE)
      ->addWhere('id', '=', $templateID)
      ->execute()->single()['msg_html']);
    $this->assertSame('Prix {contribution_product.product_id.price|crmMoney}', Translation::get(FALSE)
      ->addWhere('entity_id', '=', $templateID)
      ->execute()->single()['string']);
  }

  /**
   * Test an empty replacement removes the token, as in the 6.13 upgrade.
   */
  public function testMessageTemplateStringReplaceEmpty(): void {
    $templateID = $this->setDefaultTemplateHtml('membership_autorenew_billing', 'Hello {$email} end');
    $this->createTestEntity('Translation', [
      'entity_table' => 'civicrm_msg_template',
      'entity_id' => $templateID,
      'entity_field' => 'msg_html',
      'language' => 'fr_FR',
      'status_id:name' => 'active',
      'string' => 'Merci {$email} fin',
    ]);

    (new CRM_Upgrade_Incremental_MessageTemplates('6.13.alpha1'))->replaceTokenInTemplate('membership_autorenew_billing', '$email', '');

    $this->assertSame('Hello  end', MessageTemplate::get(FALSE)
      ->addWhere('id', '=', $templateID)
      ->execute()->single()['msg_html']);
    $this->assertSame('Merci  fin', Translation::get(FALSE)
      ->addWhere('entity_id', '=', $templateID)
      ->execute()->single()['string']);
  }

  /**
   * Set the html of a workflow's default template.
   *
   * @param string $workflowName
   * @param string $html
   *
   * @return int
   *   The default template's id.
   */
  private function setDefaultTemplateHtml(string $workflowName, string $html): int {
    return MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', $workflowName)
      ->addWhere('is_default', '=', TRUE)
      ->addValue('msg_html', $html)
      ->execute()->single()['id'];
  }

  /**
   * Test that a token replacement in non-workflow templates also updates their translations.
   */
  public function testMessageTemplatesTranslationStringReplace(): void {
    $template = $this->createTestEntity('MessageTemplate', [
      'msg_title' => 'Newsletter',
      'msg_subject' => 'News',
      'msg_html' => '{contribution.status}',
    ]);
    $this->createTestEntity('Translation', [
      'entity_table' => 'civicrm_msg_template',
      'entity_id' => $template['id'],
      'entity_field' => 'msg_html',
      'language' => 'fr_FR',
      'status_id:name' => 'active',
      'string' => 'Statut {contribution.status}',
    ]);

    (new CRM_Upgrade_Incremental_MessageTemplates('5.61.0'))->replaceTokenInMessageTemplates('contribution.status', 'contribution.contribution_status_id:label');

    $this->assertSame('Statut {contribution.contribution_status_id:label}', Translation::get(FALSE)
      ->addWhere('entity_id', '=', $template['id'])
      ->execute()->single()['string']);
  }

  /**
   * Test that a $this->string replacement in a message template can be done.
   *
   * @throws \CRM_Core_Exception
   */
  public function testActionScheduleStringReplace(): void {
    ActionSchedule::create(FALSE)->setValues([
      'title' => 'schedule',
      'absolute_date' => '2021-01-01',
      'start_action_date' => '2021-01-01',
      'mapping_id' => 1,
      'entity_value' => 1,
      'body_text' => 'blah {contribution.status}',
      'body_html' => 'blah {contribution.status}',
      'subject' => 'blah {contribution.status}',
    ])->execute();

    $upgrader = new CRM_Upgrade_Incremental_MessageTemplates('5.61.0');
    $upgrader->replaceTokenInActionSchedule('contribution.status', 'contribution.contribution_status_id:label');
    $templates = ActionSchedule::get()->addSelect('body_html', 'subject', 'body_text')->execute();
    foreach ($templates as $template) {
      $this->assertSame('blah {contribution.contribution_status_id:label}', $template['body_html']);
      $this->assertSame('blah {contribution.contribution_status_id:label}', $template['body_text']);
      $this->assertSame('blah {contribution.contribution_status_id:label}', $template['subject']);
    }
  }

  /**
   * Test message upgrade process only edits the default if the template is customised.
   */
  public function testMessageTemplateUpgradeAlreadyCustomised(): void {
    $templates = $this->callAPISuccess('MessageTemplate', 'get', ['workflow_name' => 'membership_online_receipt'])['values'];
    foreach ($templates as $template) {
      if ($template['is_reserved']) {
        $this->callAPISuccess('MessageTemplate', 'create', ['msg_html' => 'great what a cool member you are', 'id' => $template['id']]);
      }
      else {
        $this->callAPISuccess('MessageTemplate', 'create', ['msg_html' => 'great what a silly sausage you are', 'id' => $template['id']]);
      }
    }
    $messageTemplateObject = new CRM_Upgrade_Incremental_MessageTemplates('5.69.alpha1');
    $messageTemplateObject->updateTemplates();

    foreach ($templates as $template) {
      $msg_html = MessageTemplate::get()->addWhere('id', '=', $template['id'])->execute()->first()['msg_html'];
      if ($template['is_reserved']) {
        $this->assertStringContainsString('{assign var="greeting" value="{contact.email_greeting_display}"}{if $greeting}<p>{$greeting},</p>{/if}', $msg_html);
      }
      else {
        $this->assertSame('great what a silly sausage you are', $msg_html);
      }
    }
  }

  /**
   * Test function for messages on upgrade.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMessageTemplateGetUpgradeMessages(): void {
    MessageTemplate::update(FALSE)
      ->addValue('msg_text', 'Edited text')
      ->addWhere('workflow_name', '=', 'event_online_receipt')
      ->addWhere('is_default', '=', TRUE)
      ->execute();
    $messageTemplateObject = new CRM_Upgrade_Incremental_MessageTemplates('5.74.alpha1');
    $messages = $messageTemplateObject->getUpgradeMessages('5.74');
    $this->assertEquals([
      'Events - Registration Confirmation and Receipt (on-line)' => 'Minor space issue in string',
    ], $messages);
  }

}
