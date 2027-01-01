<?php

use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\MessageTemplate;
use Civi\Api4\Translation;
use Civi\Test\Invasive;
use Civi\Token\TokenProcessor;
use Civi\WorkflowMessage\WorkflowMessage;

/**
 * Class CRM_Core_BAO_MessageTemplateTest
 * @group headless
 * @group msgtpl
 */
class CRM_Core_BAO_MessageTemplateTest extends CiviUnitTestCase {
  use CRMTraits_Custom_CustomDataTrait;

  /**
   * Post test cleanup.
   */
  public function tearDown(): void {
    if (!empty($this->ids['MessageTemplate'])) {
      MessageTemplate::delete(FALSE)->addWhere('id', 'IN', $this->ids['MessageTemplate'])->execute();
    }
    $this->quickCleanup(['civicrm_address', 'civicrm_phone', 'civicrm_im', 'civicrm_website', 'civicrm_openid', 'civicrm_email', 'civicrm_translation'], TRUE);
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
    Civi::cache('metadata')->clear();
    unset($GLOBALS['tsLocale'], $GLOBALS['dbLocale'], $GLOBALS['civicrmLocale']);
  }

  /**
   * Test rendering the template.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderTemplate(): void {
    $contactId = $this->individualCreate([
      'first_name' => 'Abba',
      'last_name' => 'Baa',
      'prefix_id' => NULL,
      'suffix_id' => NULL,
    ]);
    $rendered = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'case_activity',
      'tokenContext' => [
        'contactId' => $contactId,
      ],
      'messageTemplate' => [
        'msg_subject' => 'Hello testRenderTemplate {contact.display_name}!',
        'msg_text' => 'Hello testRenderTemplate {contact.display_name}!',
        'msg_html' => '<p>Hello testRenderTemplate {contact.display_name}!</p>',
      ],
    ]);
    $this->assertSame('Hello testRenderTemplate Abba Baa!', $rendered['subject']);
    $this->assertSame('Hello testRenderTemplate Abba Baa!', $rendered['text']);
    $this->assertStringContainsString('<p>Hello testRenderTemplate Abba Baa!</p>', $rendered['html']);
  }

  /**
   * Test the shipped greeting renders a name containing quotes.
   */
  public function testRenderGreetingWithQuotes(): void {
    $contactID = $this->individualCreate([
      'first_name' => 'Alex "Ace"',
      'last_name' => "O'Brien",
    ]);
    $greeting = '{if {contact.email_greeting_display|boolean}}<p>{contact.email_greeting_display},</p>{/if}';
    $rendered = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'dummy',
      'tokenContext' => ['contactId' => $contactID],
      'messageTemplate' => ['msg_html' => $greeting, 'msg_text' => $greeting],
    ]);
    $this->assertSame('<p>Dear Alex &quot;Ace&quot;,</p>', $rendered['html']);
    $this->assertSame('<p>Dear Alex "Ace",</p>', $rendered['text']);
  }

  /**
   * Test rendering a specific message template by its ID.
   *
   * The template is loaded purely from its ID, with no workflow. Only
   * default templates can be loaded this way.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderTemplateByID(): void {
    $templateID = MessageTemplate::create(FALSE)->setValues([
      'msg_html' => '<p>Rendered by ID</p>',
      'workflow_name' => 'test_render_specific_template',
      'is_active' => TRUE,
      'is_default' => TRUE,
    ])->execute()->first()['id'];

    $rendered = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'messageTemplateID' => $templateID,
    ]);
    $this->assertStringContainsString('<p>Rendered by ID</p>', $rendered['html']);
  }

  public function testGetTokenEntityOptionsSkipsDisabledComponents(): void {
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviCase');
    $this->assertArrayNotHasKey('Case', CRM_Core_BAO_MessageTemplate::getTokenEntityOptions());
    $this->assertArrayHasKey('Contact', CRM_Core_BAO_MessageTemplate::getTokenEntityOptions());

    CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    $this->assertArrayHasKey('Case', CRM_Core_BAO_MessageTemplate::getTokenEntityOptions());
    CRM_Core_BAO_ConfigSetting::disableComponent('CiviCase');
  }

  /**
   * The `case_activity` WorkflowMessage class declares both `caseId` and
   * `activityId` as `@scope tokenContext`, plus the inherited `contactId`.
   */
  public function testGetWorkflowTokenSchemaCaseActivity(): void {
    $schema = CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema('case_activity');
    sort($schema);
    $this->assertEquals(['activityId', 'caseId', 'contactId'], $schema);
  }

  /**
   * `participant_confirm` pulls in `CRM_Event_WorkflowMessage_ParticipantTrait`,
   * which declares `participantId`/`eventId` and, in turn, uses
   * `ContributionTrait` (paid events involve a Contribution too).
   */
  public function testGetWorkflowTokenSchemaParticipantConfirm(): void {
    $schema = CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema('participant_confirm');
    $this->assertContains('contactId', $schema);
    $this->assertContains('eventId', $schema);
    $this->assertContains('participantId', $schema);
    $this->assertContains('contributionId', $schema);
  }

  public function testGetWorkflowTokenSchemaContributionOnlineReceipt(): void {
    $schema = CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema('contribution_online_receipt');
    $this->assertContains('contactId', $schema);
    $this->assertContains('contributionId', $schema);
  }

  /**
   * An unrecognised workflow name resolves to `GenericWorkflowMessage`, which
   * only declares `contactId` as `tokenContext` scope.
   */
  public function testGetWorkflowTokenSchemaUnknownWorkflowFallsBackToGeneric(): void {
    $schema = CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema('not_a_real_workflow_xyz');
    $this->assertEquals(['contactId'], $schema);
  }

  public function testGetWorkflowTokenSchemaNullWorkflowIsEmpty(): void {
    $this->assertEquals([], CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema(NULL));
  }

  /**
   * Covers the fallback order `resolveTokenSchema()` promises: an explicit
   * stored `usage` beats the workflow-derived default, which beats the
   * User Driven default of contact and mailing tokens -- and `$extraSchema`
   * is always merged in on top regardless of which of those applied.
   */
  public function testResolveTokenSchemaPrecedence(): void {
    // Explicit stored usage wins, even with a workflow_name present.
    $schema = CRM_Core_BAO_MessageTemplate::resolveTokenSchema(['usage' => ['Case'], 'workflow_name' => 'participant_confirm']);
    $this->assertEquals(['caseId'], $schema);

    // No stored usage -> falls back to the workflow-derived schema.
    $schema = CRM_Core_BAO_MessageTemplate::resolveTokenSchema(['usage' => NULL, 'workflow_name' => 'case_activity']);
    sort($schema);
    $this->assertEquals(['activityId', 'caseId', 'contactId'], $schema);

    // No usage, no workflow -> User Driven default of contact and mailing tokens.
    $schema = CRM_Core_BAO_MessageTemplate::resolveTokenSchema(['usage' => NULL, 'workflow_name' => NULL]);
    $this->assertEquals(['contactId', 'mailingId'], $schema);

    // extraSchema is always merged in on top.
    $schema = CRM_Core_BAO_MessageTemplate::resolveTokenSchema(['usage' => ['Case'], 'workflow_name' => NULL], NULL, ['activityId']);
    sort($schema);
    $this->assertEquals(['activityId', 'caseId'], $schema);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testResolveTokenSchemaById(): void {
    $templateID = $this->createTestEntity('MessageTemplate', [
      'msg_html' => '<p>Schema by id</p>',
      'workflow_name' => 'participant_confirm',
      'usage' => ['Contribution'],
      'is_active' => TRUE,
    ])['id'];

    // The saved template's own usage wins over its own workflow_name.
    $schema = CRM_Core_BAO_MessageTemplate::resolveTokenSchema($templateID);
    $this->assertEquals(['contributionId'], $schema);

    // The editors open a saved template by id alone.
    $schema = MessageTemplate::getTokenSchema(FALSE)->setId($templateID)->execute()->first()['schema'];
    $this->assertEquals(['contributionId'], $schema);
  }

  /**
   * The editors pass an unsaved Usage selection, which replaces the stored one; an empty selection falls back to the workflow, then the User Driven default.
   */
  public function testGetTokenSchemaWithUnsavedUsage(): void {
    $templateID = $this->createTestEntity('MessageTemplate', [
      'msg_html' => '<p>Unsaved usage</p>',
      'workflow_name' => 'participant_confirm',
      'usage' => ['Contribution'],
      'is_active' => TRUE,
    ])['id'];

    $schema = MessageTemplate::getTokenSchema(FALSE)->setId($templateID)->setUsage(['Case', 'Contact'])->execute()->first()['schema'];
    $this->assertEquals(['caseId', 'contactId'], $schema);

    $schema = MessageTemplate::getTokenSchema(FALSE)->setId($templateID)->setUsage([])->execute()->first()['schema'];
    $this->assertEqualsCanonicalizing(CRM_Core_BAO_MessageTemplate::getWorkflowTokenSchema('participant_confirm'), $schema);

    $schema = MessageTemplate::getTokenSchema(FALSE)->setUsage([])->execute()->first()['schema'];
    $this->assertEquals(['contactId', 'mailingId'], $schema);
  }

  public function testGetTokens(): void {
    $tokens = MessageTemplate::getTokens(FALSE)->setSchema(['contactId', 'activityId'])->execute()->first()['tokens'];
    $activityGroup = array_values(array_filter($tokens, fn($group) => $group['text'] === 'Activity'))[0] ?? NULL;
    $this->assertNotNull($activityGroup);
    $this->assertContains('{activity.subject}', array_column($activityGroup['children'], 'id'));

    $tokens = MessageTemplate::getTokens(FALSE)->setSchema(['contactId'])->execute()->first()['tokens'];
    $this->assertContains('Contact', array_column($tokens, 'text'));
    $this->assertNotContains('Activity', array_column($tokens, 'text'));
  }

  /**
   * A User Driven template with no Usage can be CiviMail content, so its pickers offer mailing and action tokens as well as contact tokens.
   */
  public function testGetTokensUserDrivenDefault(): void {
    $schema = MessageTemplate::getTokenSchema(FALSE)->execute()->first()['schema'];
    $groups = array_column(MessageTemplate::getTokens(FALSE)->setSchema($schema)->execute()->first()['tokens'], 'text');
    $this->assertContains('Contact', $groups);
    $this->assertContains('Mailing', $groups);
    $this->assertContains('Action', $groups);
  }

  public function testConvertEntityToSchemaKey(): void {
    $this->assertEquals('caseId', CRM_Core_BAO_MessageTemplate::convertEntityToSchemaKey('Case'));
    $this->assertEquals('contribution_productId', CRM_Core_BAO_MessageTemplate::convertEntityToSchemaKey('ContributionProduct'));
  }

  /**
   * Data provider for locale configurations to test.
   *
   * @return array
   */
  public static function getLocaleConfigurations(): array {
    $yesPartials = ['partial_locales' => TRUE, 'uiLanguages' => ['en_US']];
    $noPartials = ['partial_locales' => FALSE, 'uiLanguages' => ['en_US'], 'format_locale' => 'en_US'];

    $allTemplates = [];
    $allTemplates['*'] = ['subject' => 'Hello', 'html' => 'Look there!', 'text' => '{contribution.total_amount}'];
    $allTemplates['fr_FR'] = ['subject' => 'Bonjour', 'html' => 'Voila!', 'text' => '{contribution.total_amount}'];
    $allTemplates['fr_CA'] = ['subject' => 'Bonjour Canada', 'html' => 'Voila! Canada', 'text' => '{contribution.total_amount}'];
    $allTemplates['es_PR'] = ['subject' => 'Buenos dias', 'html' => 'Listo', 'text' => '{contribution.total_amount}'];
    $allTemplates['th_TH'] = ['subject' => 'สวัสดี', 'html' => 'ดังนั้น', 'text' => '{contribution.total_amount}'];
    // en_US is the default language. We add it to ensure the translation is loaded rather than falling back to
    // the message template. While it might seem you don't need a translation for the site default language
    // all the draft & approval logic is attached to the translation, not the template.
    $allTemplates['en_US'] = ['subject' => 'site default', 'html' => 'site default language', 'text' => '{contribution.total_amount}'];

    $rendered = [];
    // $rendered['*'] = ['subject' => 'Hello', 'html' => 'Look there!', 'text' => '$ 100.00'];
    $rendered['*'] = ['subject' => 'Hello', 'html' => 'Look there!', 'text' => '$100.00'];
    $rendered['fr_FR'] = ['subject' => 'Bonjour', 'html' => 'Voila!', 'text' => '100,00 $US'];
    $rendered['fr_CA'] = ['subject' => 'Bonjour Canada', 'html' => 'Voila! Canada', 'text' => '100,00 $ US'];
    $rendered['es_PR'] = ['subject' => 'Buenos dias', 'html' => 'Listo', 'text' => '100.00 $US'];
    $rendered['th_TH'] = ['subject' => 'สวัสดี', 'html' => 'ดังนั้น', 'text' => 'US$100.00'];
    $rendered['en_US'] = ['subject' => 'site default', 'html' => 'site default language', 'text' => '$100.00'];

    $result = [/* settings, templates, preferredLanguage, expectMessage */];

    $result['fr_FR matches fr_FR (all-tpls; yes-partials)'] = [$yesPartials, $allTemplates, 'fr_FR', $rendered['fr_FR']];
    $result['fr_FR matches fr_FR (all-tpls; no-partials)'] = [$noPartials, $allTemplates, 'fr_FR', $rendered['fr_FR']];
    $result['fr_FR falls back to fr_CA (ltd-tpls; yes-partials)'] = [$yesPartials, self::getLocaleTemplates($allTemplates, ['*', 'fr_CA']), 'fr_FR', $rendered['fr_CA']];
    $result['fr_FR falls back to fr_CA (ltd-tpls; no-partials)'] = [$noPartials, self::getLocaleTemplates($allTemplates, ['*', 'fr_CA']), 'fr_FR', $rendered['fr_CA']];

    $result['fr_CA matches fr_CA (all-tpls; yes-partials)'] = [$yesPartials, $allTemplates, 'fr_CA', $rendered['fr_CA']];
    $result['fr_CA matches fr_CA (all-tpls; no-partials)'] = [$noPartials, $allTemplates, 'fr_CA', $rendered['fr_CA']];
    $result['fr_CA falls back to fr_FR (ltd-tpls; yes-partials)'] = [$yesPartials, self::getLocaleTemplates($allTemplates, ['*', 'fr_FR']), 'fr_CA', $rendered['fr_FR']];
    $result['fr_CA falls back to fr_FR (ltd-tpls; no-partials)'] = [$noPartials, self::getLocaleTemplates($allTemplates, ['*', 'fr_FR']), 'fr_CA', $rendered['fr_FR']];

    $result['th_TH matches th_TH (all-tpls; yes-partials)'] = [$yesPartials, $allTemplates, 'th_TH', $rendered['th_TH']];
    $result['th_TH falls back to site default translation (all-tpls; no-partials)'] = [$noPartials, $allTemplates, 'th_TH', $rendered['en_US']];
    // Absent a translation for the site default language it should fall back to the message template.
    $result['th_TH falls back to system default (all-tpls; no-partials)'] = [$noPartials, array_diff_key($allTemplates, ['en_US' => TRUE]), 'th_TH', $rendered['*']];
    // ^^ The essence of the `partial_locales` setting -- whether partially-supported locales (th_TH) use mixed-mode or fallback to completely diff locale.
    $result['th_TH falls back to system default (ltd-tpls; yes-partials)'] = [$yesPartials, self::getLocaleTemplates($allTemplates, ['*']), 'th_TH', $rendered['*']];
    $result['th_TH falls back to system default (ltd-tpls; no-partials)'] = [$noPartials, self::getLocaleTemplates($allTemplates, ['*']), 'th_TH', $rendered['*']];

    // Check that the en_US template is loaded, if exists.
    $result['en_US matches en_US (all-tpls; yes-partials)'] = [$yesPartials, $allTemplates, 'en_US', $rendered['en_US']];
    // We have no translation for Danish but there IS an en_US one & en_US is the site-default language. We should
    // fall back to it rather than the message template. Ref https://github.com/civicrm/civicrm-core/pull/26232
    $result['da_DK matches en_US (all-tpls; yes-partials)'] = [$yesPartials, $allTemplates, 'da_DK', $rendered['en_US']];

    return $result;
  }

  /**
   * Filter allTemplates to get the subset for the locales required.
   *
   * @param array $allTemplates
   * @param array $locales
   *
   * @return array
   */
  public static function getLocaleTemplates(array $allTemplates, array $locales): array {
    return CRM_Utils_Array::subset($allTemplates, $locales);
  }

  /**
   * Create a default, active message template for a given workflow.
   *
   * @param string $workflowName
   * @param string $subject
   * @param string $html
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  private function createMessageTemplateForTest(string $workflowName, string $subject, string $html): int {
    $id = MessageTemplate::create(FALSE)->setValues([
      'msg_subject' => $subject,
      'msg_html' => $html,
      'workflow_name' => $workflowName,
      'is_active' => TRUE,
      'is_default' => TRUE,
    ])->execute()->first()['id'];
    $this->ids['MessageTemplate'][] = $id;
    return $id;
  }

  /**
   * Save translation records for a message template.
   *
   * @param int $entityID
   * @param array $records
   * @param string|null $language
   *   Default language to apply to any record that doesn't specify its own.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  private function saveTranslationsForTest(int $entityID, array $records, ?string $language = NULL): void {
    $defaults = [
      'entity_table' => 'civicrm_msg_template',
      'entity_id' => $entityID,
      'status_id:name' => 'active',
    ];
    if ($language !== NULL) {
      $defaults['language'] = $language;
    }
    Translation::save()->setRecords($records)->setDefaults($defaults)->execute();
  }

  /**
   * Test that translated strings are rendered for templates where they exist.
   *
   * This system has a relatively open localization policy where any translation can be used,
   * even if the system doesn't allow it in the web UI. Ex: The sysadmin has configured 'fr_FR'
   * strings. The user has requested 'fr_CA', and we'll fallback to 'fr_CA'.
   *
   * @throws \CRM_Core_Exception
   * @group locale
   * @dataProvider getLocaleConfigurations
   */
  public function testRenderTranslatedTemplate($settings, $templates, $preferredLanguage, $expectRendered): void {
    if (empty($settings['partial_locales']) && count(CRM_Core_I18n::languages(FALSE)) <= 1) {
      $this->markTestIncomplete('Full testing of localization requires l10n data.');
    }
    $cleanup = \CRM_Utils_AutoClean::swapSettings($settings);

    $this->individualCreate(['preferred_language' => $preferredLanguage]);
    $contributionID = $this->contributionCreate(['contact_id' => $this->ids['Contact']['individual_0']]);
    $messageTemplateID = MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', '=', 'contribution_online_receipt')
      ->addSelect('id')
      ->execute()->first()['id'];

    foreach ($templates as $tplLocale => $tplData) {
      if ($tplLocale === '*') {
        MessageTemplate::update()
          ->addWhere('id', '=', $messageTemplateID)
          ->setValues([
            'msg_subject' => $tplData['subject'],
            'msg_html' => $tplData['html'],
            'msg_text' => $tplData['text'],
          ])
          ->execute();
      }
      else {
        Translation::save()->setRecords([
          ['entity_field' => 'msg_subject', 'string' => $tplData['subject']],
          ['entity_field' => 'msg_html', 'string' => $tplData['html']],
          ['entity_field' => 'msg_text', 'string' => $tplData['text']],
        ])->setDefaults([
          'entity_table' => 'civicrm_msg_template',
          'entity_id' => $messageTemplateID,
          'status_id:name' => 'active',
          'language' => $tplLocale,
        ])->execute();
      }
    }

    $myMessageTemplate = MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', '=', 'contribution_online_receipt')
      ->addSelect('id', 'msg_subject', 'msg_html', 'msg_text')
      ->setLanguage($preferredLanguage)
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    // In our examples, subject+html are constant values, but text has tokens.
    $this->assertEquals($expectRendered['subject'], $myMessageTemplate['msg_subject']);
    $this->assertEquals($expectRendered['html'], $myMessageTemplate['msg_html']);
    $this->assertNotEquals($expectRendered['text'], $myMessageTemplate['msg_text']);

    $rendered = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'contribution_online_receipt',
      'tokenContext' => [
        'contactId' => $this->ids['Contact']['individual_0'],
        'contributionId' => $contributionID,
      ],
    ]);
    $this->assertEquals(
      CRM_Utils_Array::subset($expectRendered, ['subject', 'html', 'text']),
      CRM_Utils_Array::subset($rendered, ['subject', 'html', 'text'])
    );
    // Explicitly unset & initiate __destruct so it is clear there is a reason to set it.
    $cleanup->cleanup();
  }

  /**
   * Test that a suitable translated message is retrieved when there
   * is an incomplete translation set.
   *
   * This covers a scenario where there is a translated template
   * for both Spanish and Mexican for one template but for
   * the other there is only Spanish. It should fall back
   * to Spanish for the second but, as of writing, it is
   * not doing so IF another template has a Mexican option.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationIncompleteTemplateSet(): void {
    $messageTemplates = (array) MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', 'LIKE', 'contribution_%')
      ->addSelect('id', 'workflow_name')
      ->setLimit(3)
      ->execute()->indexBy('workflow_name');
    [$firstTemplate, $secondTemplate, $thirdTemplate] = array_keys($messageTemplates);
    foreach ($messageTemplates as $workflowName => $messageTemplate) {
      // The translation for the site default language is only used when neither of the other 2 exist.
      $records = [
        ['entity_field' => 'msg_subject', 'string' => 'subject - site default translation', 'language' => 'en_US'],
        ['entity_field' => 'msg_html', 'string' => 'html - site default translation', 'language' => 'en_US'],
      ];
      if ($workflowName !== $thirdTemplate) {
        // All except one template gets a Spanish translation. This should be used where there is no Mexican translation.
        $records[] = ['entity_field' => 'msg_subject', 'string' => 'subject - Spanish', 'language' => 'es_ES'];
        $records[] = ['entity_field' => 'msg_html', 'string' => 'html -Spanish', 'language' => 'es_ES'];
      }
      if ($secondTemplate === $workflowName) {
        // One gets a Mexican translation. This should be used.
        $records[] = ['entity_field' => 'msg_subject', 'string' => 'subject - Mexican', 'language' => 'es_MX'];
        $records[] = ['entity_field' => 'msg_html', 'string' => 'html - Mexican', 'language' => 'es_MX'];
      }

      $this->saveTranslationsForTest($messageTemplate['id'], $records);
    }
    $translatedTemplate = MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', '=', $secondTemplate)
      ->addSelect('id', 'msg_subject', 'msg_html', 'msg_text')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();
    $this->assertSame('subject - Mexican', $translatedTemplate['msg_subject']);
    $this->assertSame('html - Mexican', $translatedTemplate['msg_html']);
    $this->assertSame('es_MX', $translatedTemplate['actual_language']);

    // This should fall back to Spanish...
    $translatedTemplate = MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', '=', $firstTemplate)
      ->addSelect('id', 'msg_subject', 'msg_html', 'msg_text')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();
    $this->assertSame('subject - Spanish', $translatedTemplate['msg_subject']);
    $this->assertSame('html -Spanish', $translatedTemplate['msg_html']);

    // This should fall back to en_US translation...
    $translatedTemplate = MessageTemplate::get()
      ->addWhere('is_default', '=', 1)
      ->addWhere('workflow_name', '=', $thirdTemplate)
      ->addSelect('id', 'msg_subject', 'msg_html', 'msg_text')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();
    $this->assertSame('subject - site default translation', $translatedTemplate['msg_subject']);
    $this->assertSame('html - site default translation', $translatedTemplate['msg_html']);
  }

  /**
   * Test that a template without any translation of its own in the desired
   * language falls back to its own site-default translation.
   *
   * We make sure of this even when some unrelated template happens to have
   * a translation in that language because getTranslatedFieldsForRequest() looks
   * up translations for the entity_table in general (not limited to the entity_id
   * being rendered).
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationFallback(): void {
    $targetTemplateID = $this->createMessageTemplateForTest('test_fallback_target', 'untranslated subject', 'untranslated');
    $this->saveTranslationsForTest($targetTemplateID, [
      ['entity_field' => 'msg_subject', 'string' => 'site default subject'],
      ['entity_field' => 'msg_html', 'string' => 'site default html'],
    ], 'en_US');

    $otherTemplateID = $this->createMessageTemplateForTest('test_fallback_other', 'other subject', 'other');
    $this->saveTranslationsForTest($otherTemplateID, [
      ['entity_field' => 'msg_subject', 'string' => 'unrelated subject'],
      ['entity_field' => 'msg_html', 'string' => 'unrelated html'],
    ], 'es_MX');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $targetTemplateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('site default subject', $translated['msg_subject']);
    $this->assertSame('site default html', $translated['msg_html']);
    $this->assertSame('en_US', $translated['actual_language']);
  }

  /**
   * Test that actual_language reflects the fields that were actually used,
   * not just whichever field happened to be translated in the site-default
   * language.
   *
   * A template may have some fields translated in the requested language and
   * others only in the site-default language. In that case the requested-
   * language content the user actually sees should determine actual_language.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationActualLanguagePartial(): void {
    $templateID = $this->createMessageTemplateForTest('test_partial_translation', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'site default subject'],
    ], 'en_US');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_html', 'string' => 'es_MX html'],
    ], 'es_MX');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('site default subject', $translated['msg_subject']);
    $this->assertSame('es_MX html', $translated['msg_html']);
    $this->assertSame('es_MX', $translated['actual_language']);
  }

  /**
   * Test that a sibling language is preferred over the site-default language when
   * the negotiated language falls back to the site default (any Norwegian in this case).
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationSiblingPreferredOverSiteDefaultNorwegian(): void {
    $templateID = $this->createMessageTemplateForTest('test_norwegian_fallback', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'site default subject'],
      ['entity_field' => 'msg_html', 'string' => 'site default html'],
    ], 'en_US');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'nynorsk subject'],
      ['entity_field' => 'msg_html', 'string' => 'nynorsk html'],
    ], 'nn_NO');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('nb_NO')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('nynorsk subject', $translated['msg_subject']);
    $this->assertSame('nynorsk html', $translated['msg_html']);
    $this->assertSame('nn_NO', $translated['actual_language']);
  }

  /**
   * Test that a sibling language is preferred over the site-default language
   * when negotiation falls back to the site default (as above but with Spanish)
   *
   * Here the user asks for Argentine Spanish (es_AR), which isn't itself
   * translated and isn't one of the handful of Spanish variants CiviCRM's
   * locale negotiation specifically recognises (hardcoded array in
   * getLocalePrecedence()) so negotiation falls back to the site default
   * language. But a translation does exist in Uruguayan Spanish (es_UY) and
   * it should be selected over the unrelated site-default language.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationSiblingPreferredOverSiteDefaultNonCurated(): void {
    $templateID = $this->createMessageTemplateForTest('test_es_ar_fallback', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'site default subject'],
      ['entity_field' => 'msg_html', 'string' => 'site default html'],
    ], 'en_US');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'uruguayan subject'],
      ['entity_field' => 'msg_html', 'string' => 'uruguayan html'],
    ], 'es_UY');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('es_AR')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('uruguayan subject', $translated['msg_subject']);
    $this->assertSame('uruguayan html', $translated['msg_html']);
    $this->assertSame('es_UY', $translated['actual_language']);
  }

  /**
   * Test that a sibling language is used even when there is no site-default
   * translation at all to fall back to.
   *
   * Locale::renegotiate() returns NULL here, because nn_NO isn't itself in
   * nb_NO's fallback precedence and there's no site-default translation for
   * renegotiate() to land on either - but we still want any Norwegian.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationSiblingUsedWithoutSiteDefaultNorwegian(): void {
    $templateID = $this->createMessageTemplateForTest('test_norwegian_no_default', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'nynorsk subject'],
      ['entity_field' => 'msg_html', 'string' => 'nynorsk html'],
    ], 'nn_NO');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('nb_NO')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('nynorsk subject', $translated['msg_subject']);
    $this->assertSame('nynorsk html', $translated['msg_html']);
    $this->assertSame('nn_NO', $translated['actual_language']);
  }

  /**
   * Test that when the requested language is the site default it outranks a
   * sibling variant that shares the same two-letter language prefix, in two ways:
   *
   * - msg_subject is translated by both languages, so the requested language
   *   must win.
   * - msg_html is translated only by the sibling language, so it's used as-is,
   *   but actual_language should still be the requested language.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationSiteDefaultGenuineMatchNotClobberedBySibling(): void {
    $cleanup = \CRM_Utils_AutoClean::swapSettings(['lcMessages' => 'en_GB']);

    $templateID = $this->createMessageTemplateForTest('test_exact_site_default_match', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'US subject'],
      ['entity_field' => 'msg_html', 'string' => 'US html'],
    ], 'en_US');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'GB subject'],
    ], 'en_GB');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('en_GB')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('GB subject', $translated['msg_subject']);
    $this->assertSame('US html', $translated['msg_html']);
    $this->assertSame('en_GB', $translated['actual_language']);

    $cleanup->cleanup();
  }

  /**
   * Test that a template with no translation at all - not in the negotiated
   * language, not in any sibling variant, not even in the site-default
   * language - is returned exactly as stored, untranslated, with no
   * actual_language set.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationNoneAvailable(): void {
    $templateID = $this->createMessageTemplateForTest('test_no_translation_at_all', 'raw subject', 'raw content');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('raw subject', $translated['msg_subject']);
    $this->assertSame('raw content', $translated['msg_html']);
    $this->assertArrayNotHasKey('actual_language', $translated);
  }

  /**
   * Test that actual_language is NULL when a translation exists for the
   * entity but not for any of the fields actually selected in this request.
   *
   * Only msg_text is translated (into es_MX) here, but the request selects
   * msg_subject/msg_html, which have no translation and are returned as
   * raw/untranslated. actual_language must reflect that nothing shown was
   * translated.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationActualLanguageNotSetFromUnselectedField(): void {
    $templateID = $this->createMessageTemplateForTest('test_unselected_field_translated', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_text', 'string' => 'es_MX text'],
    ], 'es_MX');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('es_MX')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('raw subject', $translated['msg_subject']);
    $this->assertSame('raw html', $translated['msg_html']);
    $this->assertArrayHasKey('actual_language', $translated);
    $this->assertNull($translated['actual_language']);
  }

  /**
   * Test that among languages that are neither the site default nor the
   * negotiated match, we pick the sibling with higher precendence, i.e.
   * the more common / globally-used language.
   *
   * So here we want en_GB over en_AU when requesting en_CA, but en_GB's
   * translation is saved first and en_AU's second, so that without
   * ordering languages by precedence, we'd get en_AU.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function testGetTemplateTranslationOtherLanguagesOrderedByPrecedence(): void {
    $templateID = $this->createMessageTemplateForTest('test_other_languages_precedence', 'raw subject', 'raw html');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_html', 'string' => 'en_CA html'],
    ], 'en_CA');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'en_GB subject'],
    ], 'en_GB');
    $this->saveTranslationsForTest($templateID, [
      ['entity_field' => 'msg_subject', 'string' => 'en_AU subject'],
    ], 'en_AU');

    $translated = MessageTemplate::get()
      ->addWhere('id', '=', $templateID)
      ->addSelect('msg_subject', 'msg_html')
      ->setLanguage('en_CA')
      ->setTranslationMode('fuzzy')
      ->execute()->first();

    $this->assertSame('en_GB subject', $translated['msg_subject']);
    $this->assertSame('en_CA html', $translated['msg_html']);
    $this->assertSame('en_CA', $translated['actual_language']);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testSendTemplate_RenderMode_OpenTemplate(): void {
    $contactId = $this->individualCreate([
      'first_name' => 'Abba',
      'last_name' => 'Baa',
      'prefix_id' => NULL,
      'suffix_id' => NULL,
    ]);
    [$sent, $subject, $messageText, $messageHtml] = CRM_Core_BAO_MessageTemplate::sendTemplate(
      [
        'workflow' => 'case_activity',
        'contactId' => $contactId,
        'from' => 'admin@example.com',
        // No 'toEmail'/'toName' address => not sendable, but still returns rendered value.
        'attachments' => NULL,
        'messageTemplate' => [
          'msg_subject' => 'Hello testSendTemplate_RenderMode_OpenTemplate {contact.display_name}!',
          'msg_text' => 'Hello testSendTemplate_RenderMode_OpenTemplate {contact.display_name}!',
          'msg_html' => '<p>Hello testSendTemplate_RenderMode_OpenTemplate {contact.display_name}!</p>',
        ],
      ]
    );
    $this->assertFalse($sent);
    $this->assertSame('Hello testSendTemplate_RenderMode_OpenTemplate Abba Baa!', $subject);
    $this->assertSame('Hello testSendTemplate_RenderMode_OpenTemplate Abba Baa!', $messageText);
    $this->assertStringContainsString('<p>Hello testSendTemplate_RenderMode_OpenTemplate Abba Baa!</p>', $messageHtml);
  }

  public function testSendTemplate_RenderMode_DefaultTpl(): void {
    CRM_Core_Transaction::create(TRUE)->run(function (CRM_Core_Transaction $tx) {
      $tx->rollback();

      MessageTemplate::update()
        ->addWhere('workflow_name', '=', 'case_activity')
        ->addWhere('is_reserved', '=', 0)
        ->setValues([
          'msg_subject' => 'Hello testSendTemplate_RenderMode_Default {contact.display_name}!',
          'msg_text' => 'Hello testSendTemplate_RenderMode_Default {contact.display_name}!',
          'msg_html' => '<p>Hello testSendTemplate_RenderMode_Default {contact.display_name}!</p>',
        ])
        ->execute();

      $contactId = $this->individualCreate([
        'first_name' => 'Abba',
        'last_name' => 'Baa',
        'prefix_id' => NULL,
        'suffix_id' => NULL,
      ]);

      [$sent, $subject, $messageText, $messageHtml] = CRM_Core_BAO_MessageTemplate::sendTemplate(
        [
          'workflow' => 'case_activity',
          'contactId' => $contactId,
          'from' => 'admin@example.com',
          // No 'toEmail'/'toName' address => not sendable, but still returns rendered value.
          'attachments' => NULL,
        ]
      );
      $this->assertFalse($sent);
      $this->assertSame('Hello testSendTemplate_RenderMode_Default Abba Baa!', $subject);
      $this->assertSame('Hello testSendTemplate_RenderMode_Default Abba Baa!', $messageText);
      $this->assertStringContainsString('<p>Hello testSendTemplate_RenderMode_Default Abba Baa!</p>', $messageHtml);
    });
  }

  /**
   * Test that sendTemplate returns 5 values including errorMessage with actual errors.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendTemplate_ErrorMessage(): void {
    $contactId = $this->individualCreate([
      'first_name' => 'Abba',
      'last_name' => 'Baa',
      'prefix_id' => NULL,
      'suffix_id' => NULL,
    ]);

    // First test: successful send returns 5 values with NULL errorMessage
    $result = CRM_Core_BAO_MessageTemplate::sendTemplate(
      [
        'workflow' => 'case_activity',
        'contactId' => $contactId,
        'from' => 'admin@example.com',
        'toEmail' => 'test@example.com',
        'toName' => 'Test User',
        'attachments' => NULL,
        'messageTemplate' => [
          'msg_subject' => 'Test Subject',
          'msg_text' => 'Test Text',
          'msg_html' => '<p>Test HTML</p>',
        ],
      ]
    );

    // Verify 5 return values
    $this->assertIsArray($result, 'sendTemplate should return an array');
    $this->assertCount(5, $result, 'sendTemplate should return 5 values');

    [$sent, $subject, $messageText, $messageHtml, $errorMessage] = $result;

    // Verify types
    $this->assertIsBool($sent, 'First return value should be boolean');
    $this->assertIsString($subject, 'Second return value should be string');
    $this->assertIsString($messageText, 'Third return value should be string');
    $this->assertIsString($messageHtml, 'Fourth return value should be string');
    $this->assertTrue(
      $errorMessage === NULL || is_string($errorMessage),
      'Fifth return value (errorMessage) should be NULL or string'
    );

    // Verify content
    $this->assertSame('Test Subject', $subject);

    // In successful case, errorMessage should be NULL
    if ($sent === TRUE) {
      $this->assertNull($errorMessage, 'errorMessage should be NULL when email is sent successfully');
    }
  }

  /**
   * Test that sendTemplate returns error message when SMTP fails.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSendTemplate_SMTPError(): void {
    $contactId = $this->individualCreate([
      'first_name' => 'Abba',
      'last_name' => 'Baa',
      'prefix_id' => NULL,
      'suffix_id' => NULL,
    ]);

    // Force SMTP error using alterMailer hook
    $mockMailer = new CRM_Utils_FakeObject([
      'send' => function ($recipients, $headers, $body) {
        throw new \Exception('SMTP connection failed: Connection refused to mail.invalid.test:25');
      },
    ]);

    CRM_Utils_Hook::singleton()->setHook(
      'civicrm_alterMailer',
      function (&$mailer, $driver, $params) use ($mockMailer) {
        $mailer = $mockMailer;
      }
    );

    $result = CRM_Core_BAO_MessageTemplate::sendTemplate(
      [
        'workflow' => 'case_activity',
        'contactId' => $contactId,
        'from' => 'admin@example.com',
        'toEmail' => 'test@example.com',
        'toName' => 'Test User',
        'attachments' => NULL,
        'messageTemplate' => [
          'msg_subject' => 'Test Subject',
          'msg_text' => 'Test Text',
          'msg_html' => '<p>Test HTML</p>',
        ],
      ]
    );

    // Verify error case
    $this->assertCount(5, $result, 'sendTemplate should return 5 values even on error');
    [$sent, $subject, $messageText, $messageHtml, $errorMessage] = $result;

    $this->assertFalse($sent, 'Email should not be sent when mailer throws exception');
    $this->assertIsString($errorMessage, 'errorMessage should be a string when there is an error');
    $this->assertStringContainsString('SMTP connection failed', $errorMessage, 'errorMessage should contain the actual error');
  }

  public function testSendTemplateRenderModeTokenContext(): void {
    CRM_Core_Transaction::create(TRUE)->run(function (CRM_Core_Transaction $tx) {
      $tx->rollback();

      MessageTemplate::update()
        ->addWhere('workflow_name', '=', 'case_activity')
        ->addWhere('is_reserved', '=', 0)
        ->setValues([
          'msg_subject' => 'Hello {contact.display_name} about {activity.subject}!',
          'msg_text' => 'Hello {contact.display_name} about {activity.subject}!',
          'msg_html' => '<p>Hello {contact.display_name} about {activity.subject}!</p>',
        ])
        ->execute();

      $contactId = $this->individualCreate([
        'first_name' => 'Abba',
        'last_name' => 'Baa',
        'prefix_id' => NULL,
        'suffix_id' => NULL,
      ]);
      $activityId = $this->activityCreate(['subject' => 'Something Something'])['id'];

      [$sent, $subject, $messageText, $messageHtml] = CRM_Core_BAO_MessageTemplate::sendTemplate(
        [
          'workflow' => 'case_activity',
          'tokenContext' => [
            'contactId' => $contactId,
            'activityId' => $activityId,
          ],
          'from' => 'admin@example.com',
          // No 'toEmail'/'toName' address => not sendable, but still returns rendered value.
          'attachments' => NULL,
        ]
      );
      $this->assertFalse($sent);
      $this->assertSame('Hello Abba Baa about Something Something!', $subject);
      $this->assertSame('Hello Abba Baa about Something Something!', $messageText);
      $this->assertStringContainsString('<p>Hello Abba Baa about Something Something!</p>', $messageHtml);
    });
  }

  /**
   * Test message template send.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCaseActivityCopyTemplate(): void {
    $client_id = $this->individualCreate();
    $contact_id = $this->individualCreate();
    \CRM_Core_DAO::executeQuery("
      INSERT INTO civicrm_msg_template (msg_text, msg_subject, workflow_name, is_active, is_default)
      VALUES('" . $this->getActivityCaseText() . "', '" . $this->getActivityCaseSubject() . "', 'case_activity_test', 1, 1)
    ");
    $msg = WorkflowMessage::create('case_activity_test', [
      'modelProps' => [
        'contactID' => $contact_id,
        'contact' => ['role' => 'Sand grain counter'],
        'isCaseActivity' => 1,
        'clientId' => $client_id,
        // activityTypeName means label here not name, but it's ok because label is desired here (dev/core#1116-ok-label)
        'activityTypeName' => 'Follow up',
        'activityFields' => [
          [
            'label' => 'Case ID',
            'type' => 'String',
            'value' => '1234',
          ],
        ],
        'activitySubject' => 'Test 123',
        'idHash' => substr(sha1(CIVICRM_SITE_KEY . '1234'), 0, 7),
      ],
    ]);

    $this->assertEquals([], Invasive::get([$msg, '_extras']));

    [, $subject, $message] = $msg->sendTemplate([
      'workflow' => 'case_activity_test',
      'from' => 'admin@example.com',
      'toName' => 'Demo',
      'toEmail' => 'admin@example.com',
      'attachments' => NULL,
    ]);

    $this->assertEquals('[case #' . $msg->getIdHash() . '] Test 123', $subject);
    $this->assertStringContainsString('Your Case Role(s) : Sand grain counter', $message);
    $this->assertStringContainsString('Case ID : 1234', $message);
  }

  public function testSendToEmail_variantA(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $this->individualCreate();

    $msg = WorkflowMessage::create('petition_sign', [
      'from' => '"The Sender" <sender-a@example.com>',
      'toEmail' => 'demo-a@example.com',
      'contactId' => 204,
    ]);
    $msg->sendTemplate([
      'messageTemplate' => [
        'msg_subject' => 'Hello world',
        'msg_text' => 'Hello',
        'msg_html' => '<p>Hello</p>',
      ],
    ]);
    $mut->checkMailLog([
      'From: "The Sender" <sender-a@example.com>',
      'To: <demo-a@example.com>',
      "Subject: Hello world",
    ]);
    $mut->stop();
  }

  /**
   * Get the contents of the case activity text template, from when the test was written.
   * @return string
   */
  public function getActivityCaseSubject(): string {
    return '{if !empty($idHash)}[case #{$idHash}]{/if} {$activitySubject}';
  }

  /**
   * Get the contents of the case activity text template, from when the test was written.
   * @return string
   */
  public function getActivityCaseText(): string {
    return '===========================================================
{ts}Activity Summary{/ts} - {$activityTypeName}
===========================================================
{if !empty($isCaseActivity)}
{ts}Your Case Role(s){/ts} : {$contact.role|default:""}
{if !empty($manageCaseURL)}
{ts}Manage Case{/ts} : {$manageCaseURL}
{/if}
{/if}

{if !empty($editActURL)}
{ts}Edit activity{/ts} : {$editActURL}
{/if}
{if !empty($viewActURL)}
{ts}View activity{/ts} : {$viewActURL}
{/if}

{foreach from=$activity.fields item=field}
{if $field.type eq "Date"}
{$field.label} : {$field.value|crmDate:$config->dateformatDatetime}
{else}
{$field.label} : {$field.value}
{/if}
{/foreach}

{if !empty($activity.customGroups)}
{foreach from=$activity.customGroups key=customGroupName item=customGroup}
==========================================================
{$customGroupName}
==========================================================
{foreach from=$customGroup item=field}
{if $field.type eq "Date"}
{$field.label} : {$field.value|crmDate:$config->dateformatDatetime}
{else}
{$field.label} : {$field.value}
{/if}
{/foreach}

{/foreach}
{/if}
';
  }

  public function testSendToEmail_variantB(): void {
    $mut = new CiviMailUtils($this, TRUE);
    $cid = $this->individualCreate();

    WorkflowMessage::create('petition_sign')
      ->setFrom(['name' => 'The Sender', 'email' => 'sender-b@example.com'])
      ->setTo(['name' => 'The Recipient', 'email' => 'demo-b@example.com'])
      ->setContactID($cid)
      ->setTemplate([
        'msg_subject' => 'Bonjour le monde',
        'msg_text' => 'Ça va',
        'msg_html' => '<p>Ça va</p>',
      ])
      ->sendTemplate();
    $mut->checkMailLog([
      'From: The Sender <sender-b@example.com>',
      'To: The Recipient <demo-b@example.com>',
      "Subject: Bonjour le monde",
    ]);
    $mut->stop();
  }

  /**
   * Test rendering of domain tokens.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDomainTokens(): void {
    $values = $this->getDomainTokenData();
    $this->callAPISuccess('Domain', 'create', [
      'id' => CRM_Core_Config::domainID(),
      'description' => $values['description'],
    ]);
    $this->callAPISuccess('Address', 'create', array_merge($values['address'], ['contact_id' => CRM_Core_BAO_Domain::getDomain()->contact_id]));
    $this->callAPISuccess('Email', 'create', array_merge(['email' => $values['email']], ['contact_id' => CRM_Core_BAO_Domain::getDomain()->contact_id, 'is_primary' => 1]));
    $tokenString = '{domain.' . implode('} ~ {domain.', array_keys($values)) . '}';

    $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'dummy',
      'messageTemplate' => [
        'msg_html' => $tokenString,
        // Check the space is stripped.
        'msg_subject' => $tokenString . ' ',
        'msg_text' => $tokenString,
      ],
    ]);

    $this->assertSame('Default Domain Name ~  ~ <div class="location vcard"><span class="adr"><span class="street-address">Buckingham palace</span><br /><span class="extended-address">Up the road</span><br /><span class="locality">London</span>, <span class="postal-code">90210</span><br /></span></div> ~ crown@example.com ~ 1 ~ rather nice', $messageContent['html']);
    $this->assertSame('Default Domain Name ~  ~ Buckingham palace
Up the road
London, 90210
 ~ crown@example.com ~ 1 ~ rather nice', $messageContent['text']);
    $this->assertSame('Default Domain Name ~  ~ Buckingham palace Up the road London, 90210  ~ crown@example.com ~ 1 ~ rather nice', $messageContent['subject']);
  }

  /**
   * Test rendering of smarty tokens.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderTemplateSmarty(): void {
    $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'dummy',
      'messageTemplate' => [
        'msg_html' => '{$tokenString}',
        // Check the space is stripped.
        'msg_subject' => '{$tokenString} ',
        'msg_text' => '{$tokenString}',
      ],
      'tplParams' => ['tokenString' => 'Something really witty'],
    ]);
    $this->assertSame('Something really witty', $messageContent['text']);
    $this->assertSame('Something really witty', $messageContent['html']);
    $this->assertSame('Something really witty', $messageContent['subject']);
  }

  /**
   * Test rendering of smarty tokens.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderTemplateIgnoreSmarty(): void {
    $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'dummy',
      'messageTemplate' => [
        'msg_html' => '{$tokenString}',
        // Check the space is stripped.
        'msg_subject' => '{$tokenString} ',
        'msg_text' => '{$tokenString}',
      ],
      'disableSmarty' => TRUE,
      'tplParams' => ['tokenString' => 'Something really witty'],
    ]);

    $this->assertSame('{$tokenString}', $messageContent['text']);
    $this->assertSame('{$tokenString}', $messageContent['html']);
    $this->assertSame('{$tokenString}', $messageContent['subject']);
  }

  /**
   * Test rendering of contact tokens.
   *
   * @throws \CRM_Core_Exception
   */
  public function testContactTokens(): void {
    // Freeze the time at the start of the test, so checksums don't suffer from second rollovers.
    $this->useFrozenTime();

    $this->hookClass->setHook('civicrm_tokenValues', [$this, 'hookTokenValues']);
    $this->hookClass->setHook('civicrm_tokens', [$this, 'hookTokens']);

    $this->createCustomGroupWithFieldsOfAllTypes([]);
    $tokenData = $this->getOldContactTokens();
    $address = $this->setupContactFromTokeData($tokenData);
    $advertisedTokens = CRM_Core_SelectValues::contactTokens();

    // let's unset special afform submission tokens which are kind of related to contact
    // but not exactly as contact is not yet created
    unset($advertisedTokens['{afformSubmission.validateSubmissionUrl}']);
    unset($advertisedTokens['{afformSubmission.validateSubmissionLink}']);

    $this->assertEquals($this->getAdvertisedTokens(), $advertisedTokens);

    CRM_Core_Smarty::singleton()->assign('pre_assigned_smarty', 'woo');
    // This string contains the 4 types of possible replaces just to be sure they
    // work in combination.
    $tokenString = '{$pre_assigned_smarty}{$passed_smarty}
{domain.name}
{important_stuff.favourite_emoticon}
';
    foreach (array_keys($tokenData) as $key) {
      $tokenString .= "$key:{contact.$key}\n";
    }
    $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'workflow' => 'dummy',
      'messageTemplate' => [
        'msg_html' => $tokenString,
        // Check the space is stripped.
        'msg_subject' => $tokenString . ' ',
        'msg_text' => $tokenString,
      ],
      'tokenContext' => ['contactId' => $tokenData['contact_id']],
      'tplParams' => ['passed_smarty' => 'hoo'],
    ]);
    $expected = 'woohoo
Default Domain Name
emo
';
    $expected .= $this->getExpectedContactOutput($address['id'], $tokenData, $messageContent['html']);
    $this->assertEquals($expected, $messageContent['html']);
    $textDifferences = [
      '<p>',
      '</p>',
      '<a href="https://civicrm.org" ',
      'target="_blank">',
      '</a>',
    ];
    foreach ($textDifferences as $html) {
      $expected = str_replace($html, '', $expected);
    }
    $this->assertEquals($expected, $messageContent['text']);
    $checksum_position = strpos($messageContent['subject'], 'cs=');
    $this->assertNotFalse($checksum_position);
    $fixedExpected = rtrim(str_replace("\n", ' ', $expected));
    $this->assertEquals(substr($fixedExpected, 0, $checksum_position), substr($messageContent['subject'], 0, $checksum_position));
    $returned_parts = explode('_', substr($messageContent['subject'], $checksum_position));
    $expected_parts = explode('_', substr($fixedExpected, $checksum_position));
    $this->assertEquals($expected_parts[0], $returned_parts[0]);
    $this->assertEqualsWithDelta($expected_parts[1], $returned_parts[1], 2);
    $this->assertEquals($expected_parts[2], $returned_parts[2]);
  }

  /**
   * Test tokens resolve when parsed one at a time.
   *
   * Assuming that `testContactTokens()` has asserted tokens work en masse, we have another
   * question -- do the tokens work the same when evaluated en-masse and individually?
   */
  public function testTokensIndividually(): void {
    // Freeze the time at the start of the test, so checksums don't suffer from second rollovers.
    $this->useFrozenTime();

    $this->hookClass->setHook('civicrm_tokenValues', [$this, 'hookTokenValues']);
    $this->hookClass->setHook('civicrm_tokens', [$this, 'hookTokens']);

    $this->createCustomGroupWithFieldsOfAllTypes([]);
    $tokenData = $this->getOldContactTokens();
    $this->setupContactFromTokeData($tokenData);

    $context = ['contactId' => $tokenData['contact_id']];

    // Build $tokenLines, a list of expressions like 'contact.display_name:{contact.display_name}'
    $tokenLines = [];
    $tokenNames = array_keys(array_merge($this->getAdvertisedTokens(), $tokenData));
    foreach ($tokenNames as $tokenName) {
      $tokenLines[] = trim($tokenName, '{}') . ':' . $tokenName;
    }
    foreach (array_keys($tokenData) as $key) {
      $tokenLines[] = "contact.$key:{contact.$key}";
    }
    $tokenLines = array_unique($tokenLines);
    sort($tokenLines);

    // Evaluate all these token lines
    $oneByOne = [];
    foreach ($tokenLines as $tokenLine) {
      $oneByOne[] = CRM_Core_TokenSmarty::render(['text' => $tokenLine], $context)['text'];
    }
    $allAtOnce = CRM_Core_TokenSmarty::render(['text' => implode("\n", $tokenLines)], $context)['text'];
    $this->assertEquals($allAtOnce, implode("\n", $oneByOne));

    $emptyLines = preg_grep('/:$/', $oneByOne);
    $this->assertEquals([
      'contact.Custom_Group.My_file:',
      'contact.Custom_Group.Number_select:label:',
      'contact.address_primary.county_id:label:',
      'contact.contact_is_deleted:',
      'contact.county:',
      'contact.' . $this->getCustomFieldName('file') . ':',
      'contact.deceased_date:',
      'contact.do_not_phone:',
    ], array_values($emptyLines), 'Most tokens should have data.');
  }

  /**
   * Test that old contact tokens still work, as we add new-style support.
   *
   * @throws \CRM_Core_Exception
   */
  public function testLegacyTokens(): void {
    $contactID = $this->individualCreate(['gender_id' => 'Female', 'communication_style' => 1, 'preferred_communication_method' => 'Phone']);
    $mappings = [
      ['old' => '{contact.individual_prefix}', 'new' => '{contact.prefix_id:label}', 'output' => 'Mr.'],
      ['old' => '{contact.individual_suffix}', 'new' => '{contact.suffix_id:label}', 'output' => 'II'],
      ['old' => '{contact.gender}', 'new' => '{contact.gender_id:label}', 'output' => 'Female'],
      ['old' => '{contact.communication_style}', 'new' => '{contact.communication_style_id:label}', 'output' => 'Formal'],
      ['old' => '{contact.contact_id}', 'new' => '{contact.id}', 'output' => $contactID],
      ['old' => '{contact.email_greeting}', 'new' => '{contact.email_greeting_display}', 'output' => 'Dear Anthony'],
      ['old' => '{contact.postal_greeting}', 'new' => '{contact.postal_greeting_display}', 'output' => 'Dear Anthony'],
      ['old' => '{contact.addressee}', 'new' => '{contact.addressee_display}', 'output' => 'Mr. Anthony J. Anderson II'],
    ];

    foreach ($mappings as $mapping) {
      foreach (['old', 'new'] as $type) {
        $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
          'contactId' => $contactID,
          'messageTemplate' => [
            'msg_text' => $mapping[$type],
          ],
        ])['text'];
        $this->assertEquals($mapping['output'], $messageContent, 'could not resolve ' . $mapping[$type]);
      }
    }
  }

  /**
   * Empty contact tokens render empty from the prefetched contact, without fetching it again.
   */
  public function testEmptyContactTokensFetchContactOnce(): void {
    $contactID = Contact::create(FALSE)
      ->setValues(['contact_type' => 'Individual', 'first_name' => 'Ana'])
      ->execute()->first()['id'];
    [$text, $contactGets] = $this->renderContactTokens(
      '{contact.first_name}|{contact.birth_date}|{contact.middle_name}|{contact.prefix_id:label}|{contact.individual_suffix}|{contact.phone}|{contact.city}',
      ['contactId' => $contactID]
    );
    $this->assertEquals('Ana||||||', $text);
    $this->assertEquals(1, $contactGets);
  }

  /**
   * A caller-supplied contact row with empty keys renders from its other keys, without a fetch.
   *
   * An empty preferred key falls through to its populated alias, an empty label is computed
   * from its base field, and an empty date leaves the row's other tokens in place.
   */
  public function testSuppliedContactRowWithEmptyKeys(): void {
    $contactID = $this->individualCreate();
    [$text, $contactGets] = $this->renderContactTokens('{contact.email_greeting}|{contact.prefix_id:label}|{contact.birth_date}|{contact.first_name}', [
      'contactId' => $contactID,
      'contact' => [
        'id' => $contactID,
        'email_greeting_display' => NULL,
        'email_greeting' => 'Dear Supplied',
        'prefix_id:label' => NULL,
        'prefix_id' => CRM_Core_PseudoConstant::getKey('CRM_Contact_BAO_Contact', 'prefix_id', 'Dr.'),
        'birth_date' => NULL,
        'first_name' => 'Supplied',
      ],
    ]);
    $this->assertEquals('Dear Supplied|Dr.||Supplied', $text);
    $this->assertEquals(0, $contactGets);
  }

  /**
   * Render one plain-text message for one row, counting the Contact.get calls it makes.
   *
   * @return array
   *   The rendered text and the number of Contact.get calls.
   */
  private function renderContactTokens(string $text, array $context): array {
    $contactGets = 0;
    $listener = function ($event) use (&$contactGets): void {
      $request = $event->getApiRequest();
      if ($request instanceof \Civi\Api4\Generic\AbstractAction
        && $request->getEntityName() === 'Contact' && $request->getActionName() === 'get') {
        $contactGets++;
      }
    };
    \Civi::dispatcher()->addListener('civi.api.prepare', $listener);
    try {
      $tokenProcessor = new TokenProcessor(\Civi::dispatcher(), ['schema' => ['contactId'], 'smarty' => FALSE]);
      $tokenProcessor->addMessage('text', $text, 'text/plain');
      $tokenProcessor->addRow($context);
      $tokenProcessor->evaluate();
      return [$tokenProcessor->getRow(0)->render('text'), $contactGets];
    }
    finally {
      \Civi::dispatcher()->removeListener('civi.api.prepare', $listener);
    }
  }

  /**
   * Implement token values hook.
   */
  public function hookTokenValues(array &$details): void {
    foreach ($details as $index => $detail) {
      $details[$index]['important_stuff.favourite_emoticon'] = 'emo';
    }
  }

  /**
   * Test that unresolved tokens are not causing a fatal error in smarty.
   *
   * @throws \CRM_Core_Exception
   */
  public function testUnresolvedTokens(): void {
    CRM_Core_BAO_MessageTemplate::renderTemplate([
      'messageTemplate' => [
        'msg_text' => '{contact.blah}',
      ],
    ])['text'];
  }

  /**
   * An empty label token on a related entity renders empty.
   *
   * The contact has no IM and no address, so both label tokens have no value.
   */
  public function testEmptyRelatedPseudoTokens(): void {
    $contactID = $this->individualCreate();
    $messageContent = CRM_Core_BAO_MessageTemplate::renderTemplate([
      'contactId' => $contactID,
      'messageTemplate' => [
        'msg_text' => '{contact.first_name}|{contact.im_primary.provider_id:label}|{contact.address_primary.country_id.region_id:name}',
      ],
    ])['text'];
    $this->assertEquals('Anthony||', $messageContent);
  }

  /**
   * Hook to advertise tokens.
   */
  public function hookTokens(array &$hookTokens): void {
    $hookTokens['important_stuff'] = ['important_stuff.favourite_emoticon' => 'Best coolest emoticon'];
  }

  /**
   * Test the contact tokens rendered by the token processor.
   *
   * This test will be obsolete once the renderMessageTemplate
   * function uses the token processor - at that point the test above
   * will be testing the same thing.
   *
   * @throws \CRM_Core_Exception
   */
  public function testContactTokensRenderedByTokenProcessor(): void {
    $this->createCustomGroupWithFieldsOfAllTypes([]);
    $tokenData = $this->getOldContactTokens();
    $address = $this->setupContactFromTokeData($tokenData);
    $tokenString = '';
    foreach (array_keys($tokenData) as $key) {
      $tokenString .= "$key:{contact.$key}\n";
    }
    $newStyleTokenString = '';
    foreach (array_keys($this->getAdvertisedTokens()) as $key) {
      $newStyleTokenString .= substr($key, 9, -1) . ' |' . $key . "\n";
    }
    $tokenProcessor = new TokenProcessor(Civi::dispatcher(), []);
    $tokenProcessor->addMessage('html', $tokenString, 'text/html');
    $tokenProcessor->addMessage('new', $newStyleTokenString, 'text/html');

    $tokenProcessor->addRow(['contactId' => $tokenData['contact_id']]);
    $tokenProcessor->evaluate();
    $rendered = $newStyleRendered = '';
    foreach ($tokenProcessor->getRows() as $row) {
      $rendered = $row->render('html');
      $newStyleRendered = $row->render('new');
    }
    $expected = $this->getExpectedContactOutput($address['id'], $tokenData, $rendered);
    $this->assertEquals($expected, $rendered);
    $this->assertEquals($this->getExpectedContactOutputNewStyle($address['id'], $tokenData, $newStyleRendered), $newStyleRendered);

  }

  /**
   * Gets the values needed to render domain tokens.
   *
   * This is keyed by all the available tokens and fills
   * them with sample data.
   *
   * @return array
   */
  protected function getDomainTokenData(): array {
    return [
      'name' => 'Default Domain Name',
      'phone' => '123',
      'address' => [
        'street_address' => 'Buckingham palace',
        'supplemental_address_1' => 'Up the road',
        'postal_code' => '90210',
        'geocode_1' => 789,
        'geocode_2' => 890,
        'city' => 'London',
      ],
      'email' => 'crown@example.com',
      'id' => CRM_Core_Config::domainID(),
      'description' => 'rather nice',
    ];
  }

  /**
   * Get the tokens we expect to see advertised.
   *
   * @return string[]
   */
  public function getAdvertisedTokens(): array {
    return [
      '{contact.contact_type:label}' => 'Contact Type',
      '{contact.do_not_email:label}' => 'Do Not Email',
      '{contact.do_not_phone:label}' => 'Do Not Phone',
      '{contact.do_not_mail:label}' => 'Do Not Mail',
      '{contact.do_not_sms:label}' => 'Do Not Sms',
      '{contact.do_not_trade:label}' => 'Do Not Trade',
      '{contact.is_opt_out:label}' => 'No Bulk Emails (User Opt Out)',
      '{contact.external_identifier}' => 'External Identifier',
      '{contact.sort_name}' => 'Sort Name',
      '{contact.display_name}' => 'Display Name',
      '{contact.nick_name}' => 'Nickname',
      '{contact.image_URL}' => 'Image Url',
      '{contact.preferred_communication_method:label}' => 'Preferred Communication Method',
      '{contact.preferred_language:label}' => 'Preferred Language',
      '{contact.hash}' => 'Contact Hash',
      '{contact.source}' => 'Contact Source',
      '{contact.first_name}' => 'First Name',
      '{contact.middle_name}' => 'Middle Name',
      '{contact.last_name}' => 'Last Name',
      '{contact.prefix_id:label}' => 'Individual Prefix',
      '{contact.suffix_id:label}' => 'Individual Suffix',
      '{contact.formal_title}' => 'Formal Title',
      '{contact.communication_style_id:label}' => 'Communication Style',
      '{contact.job_title}' => 'Job Title',
      '{contact.gender_id:label}' => 'Gender',
      '{contact.birth_date}' => 'Birth Date',
      '{contact.deceased_date}' => 'Deceased / Closed Date',
      '{contact.employer_id}' => 'Current Employer ID',
      '{contact.is_deleted:label}' => 'Contact is in Trash',
      '{contact.created_date}' => 'Created Date',
      '{contact.modified_date}' => 'Modified Date',
      '{contact.addressee_display}' => 'Addressee',
      '{contact.email_greeting_display}' => 'Email Greeting',
      '{contact.postal_greeting_display}' => 'Postal Greeting',
      '{contact.employer_id.display_name}' => 'Current Employer',
      '{contact.address_primary.location_type_id:label}' => 'Address Location Type',
      '{contact.address_primary.id}' => 'Address ID',
      '{contact.address_primary.street_address}' => 'Street Address',
      '{contact.address_primary.street_number}' => 'Street Number',
      '{contact.address_primary.street_number_suffix}' => 'Street Number Suffix',
      '{contact.address_primary.street_name}' => 'Street Name',
      '{contact.address_primary.street_unit}' => 'Street Unit',
      '{contact.address_primary.supplemental_address_1}' => 'Supplemental Address 1',
      '{contact.address_primary.supplemental_address_2}' => 'Supplemental Address 2',
      '{contact.address_primary.supplemental_address_3}' => 'Supplemental Address 3',
      '{contact.address_primary.city}' => 'City',
      '{contact.address_primary.postal_code_suffix}' => 'Postal Code Suffix',
      '{contact.address_primary.postal_code}' => 'Postal Code',
      '{contact.address_primary.geo_code_1}' => 'Latitude',
      '{contact.address_primary.geo_code_2}' => 'Longitude',
      '{contact.address_primary.name}' => 'Address Name',
      '{contact.address_primary.master_id}' => 'Master Address ID',
      '{contact.address_primary.county_id:label}' => 'County',
      '{contact.address_primary.state_province_id:abbr}' => 'State/Province',
      '{contact.address_primary.country_id:label}' => 'Country',
      '{contact.address_primary.country_id:abbr}' => 'Country ISO Code',
      '{contact.phone_primary.phone}' => 'Phone',
      '{contact.phone_primary.phone_ext}' => 'Phone Extension',
      '{contact.phone_primary.phone_type_id:label}' => 'Phone Type',
      '{contact.email_primary.email}' => 'Email',
      '{contact.email_primary.on_hold:label}' => 'On Hold',
      '{contact.email_primary.signature_text}' => 'Signature Text',
      '{contact.email_primary.signature_html}' => 'Signature Html',
      '{contact.im_primary.provider_id:label}' => 'IM Provider',
      '{contact.im_primary.name}' => 'IM Screen Name',
      '{contact.address_primary.country_id.region_id:name}' => 'World Region',
      '{contact.website_first.url}' => 'Website',
      '{contact.Custom_Group.Contact_reference_field.display_name}' => 'Contact reference field :: Custom Group',
      '{contact.Custom_Group.Country:label}' => 'Custom Group: Country',
      '{contact.Custom_Group.Country_multi:label}' => 'Custom Group: Country-multi',
      '{contact.Custom_Group.Enter_integer_here}' => 'Enter integer here :: Custom Group',
      '{contact.Custom_Group.Enter_text_here}' => 'Enter text here :: Custom Group',
      '{contact.Custom_Group.My_file}' => 'My file :: Custom Group',
      '{contact.Custom_Group.Pick_Color:label}' => 'Custom Group: Pick Color',
      '{contact.Custom_Group.Pick_Shade:label}' => 'Custom Group: Pick Shade',
      '{contact.Custom_Group.State:label}' => 'Custom Group: State',
      '{contact.Custom_Group.State_multi:label}' => 'Custom Group: State-multi',
      '{contact.Custom_Group.test_link}' => 'test_link :: Custom Group',
      '{contact.Custom_Group.Yes_No:label}' => 'Yes No :: Custom Group',
      '{contact.Custom_Group.test_date}' => 'Test Date :: Custom Group',
      '{contact.Custom_Group.Integer_radio:label}' => 'Custom Group: Integer radio',
      '{contact.Custom_Group.Number_select:label}' => 'Custom Group: Number select',
      '{contact.checksum}' => 'Checksum (with cs=)',
      '{contact.checksum_value}' => 'Checksum value',
      '{contact.id}' => 'Contact ID',
      '{important_stuff.favourite_emoticon}' => 'Best coolest emoticon',
      '{site.message_header}' => 'Message Header',
    ];
  }

  /**
   * Get all the available tokens with usable data.
   *
   * This is the result rendered from CRM_Core_SelectValues::contactTokens();
   * and has been gathered by calling that function.
   *
   * I have hard-coded them so we have a record of what we have
   * seemingly committed to support.
   *
   * Note it will render additional custom fields if they exist.
   *
   * @return array
   * @noinspection PhpDocMissingThrowsInspection
   */
  public function getOldContactTokens(): array {
    return [
      'contact_type' => 'Individual',
      'do_not_email' => 1,
      'do_not_phone' => 0,
      'do_not_mail' => 1,
      'do_not_sms' => 1,
      'do_not_trade' => 1,
      'is_opt_out' => 1,
      'external_identifier' => 'blah',
      'sort_name' => 'Smith, Robert II',
      'display_name' => 'Robert Smith',
      'nick_name' => 'Bob',
      'image_URL' => 'https://example.com',
      'preferred_communication_method' => 'Phone',
      'preferred_language' => 'fr_CA',
      'hash' => 'xyz',
      'contact_source' => 'Contact Source',
      'first_name' => 'Robert',
      'middle_name' => 'Frank',
      'last_name' => 'Smith',
      'individual_prefix' => 'Mr.',
      'individual_suffix' => 'II',
      'formal_title' => 'Dogsbody',
      'communication_style' => 'Formal',
      'job_title' => 'Busy person',
      'gender' => 'Female',
      'birth_date' => '1998-12-31',
      'current_employer_id' => $this->organizationCreate(),
      'contact_is_deleted' => 0,
      'created_date' => '2020-01-01',
      'modified_date' => '2020-01-01',
      'addressee' => '{contact.prefix_id:label}{ }{contact.first_name}{ }{contact.middle_name}{ }{contact.last_name}{ }{contact.suffix_id:label}',
      'email_greeting' => 'Dear {contact.first_name}',
      'postal_greeting' => 'Dear {contact.first_name}',
      'current_employer' => 'Unit Test Organization',
      'location_type' => 'Main',
      'address_id' => Address::create(FALSE)->setValues(['street_address' => 'Street Address'])->execute()->first()['id'],
      'street_address' => 'Street Address',
      'street_number' => '123',
      'street_number_suffix' => 'S',
      'street_name' => 'Main St',
      'street_unit' => '45B',
      'supplemental_address_1' => 'Round the corner',
      'supplemental_address_2' => 'Up the road',
      'supplemental_address_3' => 'By the big tree',
      'city' => 'New York',
      'postal_code_suffix' => '4578',
      'postal_code' => '90210',
      'geo_code_1' => '48.858093',
      'geo_code_2' => '2.294694',
      'manual_geo_code' => TRUE,
      'address_name' => 'The white house',
      'master_id' => $this->callAPISuccess('Address', 'create', [
        'contact_id' => $this->individualCreate(),
        'street_address' => 'Street Address',
        'street_number' => '123',
        'street_number_suffix' => 'S',
        'street_name' => 'Main St',
        'street_unit' => '45B',
        'supplemental_address_1' => 'Round the corner',
        'supplemental_address_2' => 'Up the road',
        'supplemental_address_3' => 'By the big tree',
        'city' => 'New York',
        'postal_code_suffix' => '4578',
        'postal_code' => '90210',
        'location_type' => 'Main',
      ])['id'],
      'county' => 'Harris County',
      'state_province' => 'Texas',
      'country' => 'United States',
      'phone' => '123-456',
      'phone_ext' => '77',
      'phone_type_id' => 'Mobile',
      'phone_type' => 'Mobile',
      'email' => 'anthony_anderson@civicrm.org',
      'on_hold' => FALSE,
      'signature_text' => 'Yours sincerely',
      'signature_html' => '<p>Yours</p>',
      'im_provider' => 'Yahoo',
      'im' => 'IM Screen Name',
      'openid' => 'OpenID',
      'world_region' => 'World Region',
      'url' => 'https://civicrm.org',
      $this->getCustomFieldName() => 'Bobsled',
      $this->getCustomFieldName('select_string') => 'R',
      $this->getCustomFieldName('select_date') => '2021-01-20',
      $this->getCustomFieldName('int') => 999,
      $this->getCustomFieldName('link') => 'https://civicrm.org',
      $this->getCustomFieldName('file') => '',
      $this->getCustomFieldName('country') => 'New Zealand',
      $this->getCustomFieldName('multi_country') => ['France', 'Canada'],
      $this->getCustomFieldName('contact_reference') => $this->individualCreate(['first_name' => 'Spider', 'last_name' => 'Man']),
      $this->getCustomFieldName('state') => 'Queensland',
      $this->getCustomFieldName('multi_state') => ['Victoria', 'New South Wales'],
      $this->getCustomFieldName('boolean') => TRUE,
      $this->getCustomFieldName('checkbox') => 'P',
      $this->getCustomFieldName('contact_reference') => $this->individualCreate(['first_name' => 'Spider', 'last_name' => 'Man']),
      'checksum' => 'Checksum',
      'contact_id' => $this->individualCreate(['first_name' => 'Peter', 'last_name' => 'Parker']),
    ];
  }

  /**
   * Test tokens that we briefly introduced before changing our minds....
   *
   * The style I thought we were going to go with looked like
   *
   * {contact.primary_address.street_address} but.... we went with
   * {contact.address_primary.street_address} at the apiv4 level - which is what
   * we are trying to mirror. It's likely no-one ever used these as we didn't
   * advertise them and the old 'random' v3 style tokens continued to work.
   *
   * But, we should support them for a bit - which means testing them...
   */
  public function testBrieflyPopularTokens(): void {
    $this->createCustomGroupWithFieldsOfAllTypes([]);
    $tokenData = $this->getOldContactTokens();
    $this->setupContactFromTokeData($tokenData);
    // One token from each entity....
    $tokenString = "primary_email:{contact.primary_email.email}\n"
      . "primary_address:{contact.primary_address.street_address}\n"
      . "primary_im:{contact.primary_im.name}\n"
      . "primary_website:{contact.primary_website.url}\n"
      . "primary_openid:{contact.primary_openid.openid}\n"
      . "primary_phone:{contact.primary_phone.phone}\n";

    $tokenProcessor = new TokenProcessor(Civi::dispatcher(), []);
    $tokenProcessor->addMessage('html', $tokenString, 'text/html');
    $tokenProcessor->addRow(['contactId' => $tokenData['contact_id']]);
    $tokenProcessor->evaluate();
    $messageHtml = $tokenProcessor->getRow(0)->render('html');
    $this->assertSame('primary_email:anthony_anderson@civicrm.org
primary_address:Street Address
primary_im:IM Screen Name
primary_website:https://civicrm.org
primary_openid:OpenID
primary_phone:123-456
', $messageHtml);
  }

  /**
   * @return array|int
   */
  protected function setupContactFromTokeData(array $tokenData) {
    $this->callAPISuccess('Contact', 'create', $tokenData);
    $address = $this->callAPISuccess('Address', 'create', array_merge($tokenData, ['is_primary' => TRUE]));
    $this->callAPISuccess('Phone', 'create', array_merge($tokenData, ['is_primary' => TRUE]));
    $this->callAPISuccess('Email', 'create', array_merge($tokenData, ['is_primary' => TRUE]));
    $this->callAPISuccess('Website', 'create', array_merge($tokenData, ['is_primary' => TRUE]));
    $this->callAPISuccess('Im', 'create', [
      'is_primary' => TRUE,
      'name' => $tokenData['im'],
      'provider_id' => $tokenData['im_provider'],
      'contact_id' => $tokenData['contact_id'],
    ]);
    $this->callAPISuccess('OpenID', 'create', array_merge($tokenData, [
      'is_primary' => TRUE,
      'contact_id' => $tokenData['contact_id'],
      'openid' => $tokenData['openid'],
    ]));
    return $address;
  }

  /**
   * Get the expected rendered string.
   *
   * @param int $id
   * @param array $tokenData
   * @param string $actualOutput
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  protected function getExpectedContactOutput(int $id, array $tokenData, string $actualOutput): string {
    $checksum = substr($actualOutput, (strpos($actualOutput, 'cs=') + 3), 47);
    $contact = Contact::get(FALSE)->addWhere('id', '=', $tokenData['contact_id'])->setSelect(['modified_date', 'employer_id'])->execute()->first();
    return 'contact_type:Individual
do_not_email:1
do_not_phone:
do_not_mail:1
do_not_sms:1
do_not_trade:1
is_opt_out:1
external_identifier:blah
sort_name:Smith, Robert II
display_name:Mr. Robert Smith II
nick_name:Bob
image_URL:https://example.com
preferred_communication_method:Phone
preferred_language:fr_CA
hash:xyz
contact_source:Contact Source
first_name:Robert
middle_name:Frank
last_name:Smith
individual_prefix:Mr.
individual_suffix:II
formal_title:Dogsbody
communication_style:Formal
job_title:Busy person
gender:Female
birth_date:December 31st, 1998
current_employer_id:' . $contact['employer_id'] . '
contact_is_deleted:
created_date:January 1st, 2020
modified_date:' . CRM_Utils_Date::customFormat($contact['modified_date']) . '
addressee:Mr. Robert Frank Smith II
email_greeting:Dear Robert
postal_greeting:Dear Robert
current_employer:Unit Test Organization
location_type:Home
address_id:' . $id . '
street_address:Street Address
street_number:123
street_number_suffix:S
street_name:Main St
street_unit:45B
supplemental_address_1:Round the corner
supplemental_address_2:Up the road
supplemental_address_3:By the big tree
city:New York
postal_code_suffix:4578
postal_code:90210
geo_code_1:48.858093
geo_code_2:2.294694
manual_geo_code:1
address_name:The white house
master_id:' . $tokenData['master_id'] . '
county:
state_province:TX
country:United States
phone:123-456
phone_ext:77
phone_type_id:2
phone_type:Mobile
email:anthony_anderson@civicrm.org
on_hold:No
signature_text:Yours sincerely
signature_html:<p>Yours</p>
im_provider:Yahoo
im:IM Screen Name
openid:OpenID
world_region:America South, Central, North and Caribbean
url:https://civicrm.org
' . $this->getCustomFieldName() . ':Bobsled
' . $this->getCustomFieldName('select_string') . ':Red
' . $this->getCustomFieldName('select_date') . ':01/20/2021 12:00AM
' . $this->getCustomFieldName('int') . ':999
' . $this->getCustomFieldName('link') . ':<a href="https://civicrm.org" target="_blank">https://civicrm.org</a>
' . $this->getCustomFieldName('file') . ':
' . $this->getCustomFieldName('country') . ':New Zealand
' . $this->getCustomFieldName('multi_country') . ':France, Canada
' . $this->getCustomFieldName('contact_reference') . ':Mr. Spider Man II
' . $this->getCustomFieldName('state') . ':Queensland
' . $this->getCustomFieldName('multi_state') . ':Victoria, New South Wales
' . $this->getCustomFieldName('boolean') . ':Yes
' . $this->getCustomFieldName('checkbox') . ':Purple
checksum:cs=' . $checksum . '
contact_id:' . $tokenData['contact_id'] . '
';
  }

  /**
   * Get the expected rendered string.
   *
   * @param int $id
   * @param array $tokenData
   * @param string $actualOutput
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  protected function getExpectedContactOutputNewStyle(int $id, array $tokenData, string $actualOutput): string {
    $checksum = substr($actualOutput, (strpos($actualOutput, 'cs=') + 3), 47);
    $contact = Contact::get(FALSE)->addWhere('id', '=', $tokenData['contact_id'])->setSelect(['modified_date', 'employer_id'])->execute()->first();
    return 'contact_type:label |Individual
do_not_email:label |Yes
do_not_phone:label |No
do_not_mail:label |Yes
do_not_sms:label |Yes
do_not_trade:label |Yes
is_opt_out:label |Yes
external_identifier |blah
sort_name |Smith, Robert II
display_name |Mr. Robert Smith II
nick_name |Bob
image_URL |https://example.com
preferred_communication_method:label |Phone
preferred_language:label |French (Canada)
hash |xyz
source |Contact Source
first_name |Robert
middle_name |Frank
last_name |Smith
prefix_id:label |Mr.
suffix_id:label |II
formal_title |Dogsbody
communication_style_id:label |Formal
job_title |Busy person
gender_id:label |Female
birth_date |December 31st, 1998
deceased_date |
employer_id |' . $contact['employer_id'] . '
is_deleted:label |No
created_date |January 1st, 2020
modified_date |' . CRM_Utils_Date::customFormat($contact['modified_date']) . '
addressee_display |Mr. Robert Frank Smith II
email_greeting_display |Dear Robert
postal_greeting_display |Dear Robert
employer_id.display_name |Unit Test Organization
address_primary.location_type_id:label |Home
address_primary.id |' . $id . '
address_primary.street_address |Street Address
address_primary.street_number |123
address_primary.street_number_suffix |S
address_primary.street_name |Main St
address_primary.street_unit |45B
address_primary.supplemental_address_1 |Round the corner
address_primary.supplemental_address_2 |Up the road
address_primary.supplemental_address_3 |By the big tree
address_primary.city |New York
address_primary.postal_code_suffix |4578
address_primary.postal_code |90210
address_primary.geo_code_1 |48.858093
address_primary.geo_code_2 |2.294694
address_primary.name |The white house
address_primary.master_id |' . $tokenData['master_id'] . '
address_primary.county_id:label |
address_primary.state_province_id:abbr |TX
address_primary.country_id:label |United States
address_primary.country_id:abbr |US
phone_primary.phone |123-456
phone_primary.phone_ext |77
phone_primary.phone_type_id:label |Mobile
email_primary.email |anthony_anderson@civicrm.org
email_primary.on_hold:label |No
email_primary.signature_text |Yours sincerely
email_primary.signature_html |&lt;p&gt;Yours&lt;/p&gt;
im_primary.provider_id:label |Yahoo
im_primary.name |IM Screen Name
address_primary.country_id.region_id:name |America South, Central, North and Caribbean
website_first.url |https://civicrm.org
Custom_Group.Contact_reference_field.display_name |Mr. Spider Man II
Custom_Group.Country:label |New Zealand
Custom_Group.Country_multi:label |France, Canada
Custom_Group.Enter_integer_here |999
Custom_Group.Enter_text_here |Bobsled
Custom_Group.My_file |
Custom_Group.Pick_Color:label |Red
Custom_Group.Pick_Shade:label |Purple
Custom_Group.State:label |Queensland
Custom_Group.State_multi:label |Victoria, New South Wales
Custom_Group.test_link |https://civicrm.org
Custom_Group.Yes_No:label |Yes
Custom_Group.test_date |January 20th, 2021
Custom_Group.Integer_radio:label |100
Custom_Group.Number_select:label |
checksum |cs=' . $checksum . '
checksum_value |' . $checksum . '
id |' . $tokenData['contact_id'] . '
t_stuff.favourite_emoticon |
sage_header |<div><!-- This content comes from the site message header token--></div>
';
  }

}
