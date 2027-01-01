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
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */


namespace api\v4\Entity;

use api\v4\Api4TestBase;
use Civi\Api4\ExampleData;
use Civi\Api4\MessageTemplate;
use Civi\Api4\Translation;
use Civi\Api4\WorkflowMessage;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 * @group msgtpl
 */
class WorkflowMessageTest extends Api4TestBase implements TransactionalInterface {

  /**
   * Basic get test.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGet(): void {
    $result = WorkflowMessage::get(FALSE)
      ->addWhere('name', 'LIKE', 'case%')
      ->execute()
      ->indexBy('name');
    $this->assertTrue(isset($result['case_activity']));
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testRenderDefaultTemplate(): void {
    \CRM_Core_DAO::executeQuery("
      INSERT INTO civicrm_msg_template (msg_text, workflow_name, is_active, is_default)
      VALUES('" . '{foreach from=$activity.fields item=field}
{$field.label} : {$field.value}
{/foreach}' . "', 'case_activity_test', 1, 1)
    ");

    $ex = ExampleData::get(FALSE)
      ->addWhere('name', '=', 'workflow/case_activity_test/CaseModelExample')
      ->addSelect('data')
      ->addChain('render', WorkflowMessage::render()
        ->setWorkflow('$data.workflow')
        ->setValues('$data.modelProps'))
      ->execute()
      ->single();
    $result = $ex['render'][0];
    $this->assertMatchesRegularExpression('/Case ID : 1234/', $result['text']);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testRenderCustomTemplate(): void {
    $ex = ExampleData::get(0)
      ->addWhere('name', '=', 'workflow/case_activity_test/CaseModelExample')
      ->addSelect('data')
      ->execute()
      ->single();
    $result = WorkflowMessage::render(0)
      ->setWorkflow('case_activity_test')
      ->setValues($ex['data']['modelProps'])
      ->setMessageTemplate([
        'msg_text' => 'The role is {$contact.role}.',
      ])
      ->execute()
      ->single();
    $this->assertMatchesRegularExpression('/The role is myrole./', $result['text']);
  }

  /**
   * Rendering with a contact the user may not view is refused.
   */
  public function testRenderChecksAccessToReferencedContact(): void {
    $contactID = $this->createTestRecord('Individual')['id'];
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'render templates'];

    try {
      WorkflowMessage::render()
        ->setWorkflow('generic')
        ->setValues(['contactID' => $contactID])
        ->setMessageTemplate(['msg_subject' => 'x', 'msg_text' => '{contact.hash}'])
        ->execute();
      $this->fail('Rendering for a contact the user may not view should fail.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('not visible', $e->getMessage());
    }

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'render templates', 'view all contacts'];
    $result = WorkflowMessage::render()
      ->setWorkflow('generic')
      ->setValues(['contactID' => $contactID])
      ->setMessageTemplate(['msg_subject' => 'x', 'msg_text' => 'id {contact.id}'])
      ->execute()
      ->single();
    $this->assertSame('id ' . $contactID, $result['text']);
  }

  public static function referencedRecordProvider(): array {
    return [
      'contribution' => ['contribution_offline_receipt', 'contributionID', 'Contribution', ['total_amount' => 4242.17, 'source' => 'HiddenSource'], '{contribution.source}', ['access CiviContribute']],
      'participant' => ['event_offline_receipt', 'participantID', 'Participant', ['source' => 'HiddenSource'], '{participant.source}', ['access CiviEvent', 'view event participants']],
      'membership' => ['membership_offline_receipt', 'membershipID', 'Membership', ['source' => 'HiddenSource'], '{membership.source}', ['access CiviMember']],
      'activity' => ['case_activity', 'activityID', 'Activity', ['subject' => 'HiddenSource'], '{activity.subject}', []],
      'case' => ['case_activity', 'caseID', 'Case', ['subject' => 'HiddenSource'], '{case.subject}', ['access all cases and activities']],
      'membership passed as record' => ['membership_offline_receipt', 'membership', 'Membership', ['source' => 'HiddenSource'], '{membership.source}', ['access CiviMember'], TRUE],
    ];
  }

  /**
   * Rendering with a record the user may not view does not leak its data.
   *
   * @dataProvider referencedRecordProvider
   */
  public function testRenderChecksAccessToReferencedRecord(string $workflow, string $field, string $entity, array $values, string $token, array $componentPermissions, bool $passRecord = FALSE): void {
    $ownerID = $this->createTestRecord('Individual')['id'];
    $values += ['contact_id' => $ownerID];
    if ($entity === 'Activity') {
      $values = ['source_contact_id' => $ownerID, 'target_contact_id' => [$ownerID], 'activity_type_id:name' => 'Meeting'] + array_diff_key($values, ['contact_id' => 1]);
    }
    if ($entity === 'Case') {
      \CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
      $values += ['creator_id' => $ownerID];
    }
    $recordID = $this->createTestRecord($entity, $values)['id'];
    $userID = $this->createLoggedInUser();
    $render = fn() => WorkflowMessage::render()
      ->setWorkflow($workflow)
      ->setValues(['contactID' => $userID, $field => $passRecord ? ['id' => $recordID] : $recordID])
      ->setMessageTemplate(['msg_subject' => 'x', 'msg_text' => 'value ' . $token])
      ->execute()
      ->single();

    // Control: a user who may view everything gets the value.
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = array_merge(['access CiviCRM', 'render templates', 'view all contacts', 'view all activities'], $componentPermissions);
    $this->assertSame('value HiddenSource', $render()['text']);

    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'render templates', 'view my contact'];
    try {
      $text = $render()['text'];
    }
    catch (\CRM_Core_Exception $e) {
      $text = 'refused: ' . $e->getMessage();
    }
    $this->assertStringNotContainsString('HiddenSource', $text, "$entity data rendered for a user who may not view it");
  }

  /**
   * The template preview renders example data whose ids need not exist on the site.
   */
  public function testRenderExampleDataWithPermissionChecks(): void {
    $example = ExampleData::get(FALSE)
      ->addWhere('name', '=', 'workflow/contribution_offline_receipt/basic_USD')
      ->addSelect('data')
      ->execute()->single()['data'];
    $this->assertNotEmpty($example['modelProps']['contributionID']);
    $this->assertSame(0, \Civi\Api4\Contribution::get(FALSE)->addWhere('id', '=', $example['modelProps']['contributionID'])->execute()->count());
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'render templates', 'view all contacts', 'access CiviContribute'];

    $result = WorkflowMessage::render()
      ->setWorkflow($example['workflow'])
      ->setValues($example['modelProps'])
      ->execute()
      ->single();
    $this->assertNotEmpty($result['subject']);
    $this->assertNotEmpty($result['html']);
  }

  /**
   * Test rendering a specific message template by its ID.
   *
   * The template is loaded by its ID rather than the workflow's own default
   * template. Only default templates can be loaded this way.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderTemplateById(): void {
    $templateId = $this->createTestRecord('MessageTemplate', [
      'msg_text' => 'Rendered by ID',
      'workflow_name' => 'test_render_specific_template',
      'is_active' => TRUE,
      'is_default' => TRUE,
    ])['id'];

    $ex = ExampleData::get(FALSE)
      ->addWhere('name', '=', 'workflow/case_activity_test/CaseModelExample')
      ->addSelect('data')
      ->execute()->single();
    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow('case_activity_test')
      ->setValues($ex['data']['modelProps'])
      ->setMessageTemplateId($templateId)
      ->execute()->single();
    $this->assertMatchesRegularExpression('/Rendered by ID/', $result['text']);
  }

  /**
   * An explicit template id must be honoured whether or not that template is
   * the default one for its workflow. Every workflow ships two rows - the
   * editable default and the reserved original - so half of them could not be
   * rendered by id at all.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderNonDefaultTemplateById(): void {
    $templateId = $this->createTestRecord('MessageTemplate', [
      'msg_text' => 'Rendered from the non-default template',
      'workflow_name' => 'test_render_specific_template',
      'is_active' => TRUE,
      'is_default' => FALSE,
    ])['id'];

    $ex = ExampleData::get(FALSE)
      ->addWhere('name', '=', 'workflow/case_activity_test/CaseModelExample')
      ->addSelect('data')
      ->execute()->single();
    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow('case_activity_test')
      ->setValues($ex['data']['modelProps'])
      ->setMessageTemplateId($templateId)
      ->execute()->single();
    $this->assertMatchesRegularExpression('/Rendered from the non-default template/', $result['text']);
  }

  /**
   * Contribution examples built from a non-quick-config price set render their lines.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderPriceSetContributionExample(): void {
    $priceSet = $this->createTestRecord('PriceSet', [
      'title' => 'Example price set',
      'extends:name' => ['CiviContribute'],
      'is_quick_config' => FALSE,
      'financial_type_id:name' => 'Donation',
    ]);
    $priceField = $this->createTestRecord('PriceField', [
      'price_set_id' => $priceSet['id'],
      'label' => 'Tickets',
      'html_type' => 'Text',
      'is_enter_qty' => TRUE,
    ]);
    $this->createTestRecord('PriceFieldValue', [
      'price_field_id' => $priceField['id'],
      'label' => 'Example ticket',
      'amount' => 10,
      'financial_type_id:name' => 'Donation',
    ]);

    $example = ['workflow' => 'contribution_offline_receipt', 'is_show_line_items' => TRUE];
    (new \CRM_Contribute_WorkflowMessage_Contribution_BasicContribution())->build($example);
    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow('contribution_offline_receipt')
      ->setValues($example['data']['modelProps'])
      ->execute()->single();
    $this->assertStringContainsString('Example ticket', $result['html']);
  }

  public function testRenderExamplesBaseline(): void {
    $examples = $this->getRenderExamples();
    $this->assertTrue(isset($examples['workflow/contribution_recurring_edit/AlexCancelled']));
  }

  public static function getRenderExamples(): array {
    // Phpunit resolves data-providers at a moment where bootstrap is awkward.
    // Dynamic data-providers should call-out to subprocess which can do full/normal boot.
    $uf = getenv('CIVICRM_UF');
    try {
      putenv('CIVICRM_UF=');
      $metas = cv('api4 ExampleData.get +s name,workflow \'{"where":[["tags","CONTAINS","phpunit"]]}\'');
    }
    finally {
      putenv("CIVICRM_UF={$uf}");
    }

    $results = [];
    foreach ($metas as $meta) {
      if (!empty($meta['workflow'])) {
        continue;
      }
      if ($exampleFilter = getenv('WORKFLOW_EXAMPLES')) {
        if (!preg_match($exampleFilter, $meta['name'])) {
          continue;
        }
      }
      $results[$meta['name']] = [$meta['name']];
    }
    return $results;
  }

  /**
   * Test examples render.
   *
   * Only examples tagged phpunit will be checked.
   *
   * @param string $name
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   * @dataProvider getRenderExamples
   */
  public function testRenderExamples(string $name): void {
    $example = $this->getTestRecord('ExampleData', ['name' => $name], ['name', 'file', 'data', 'asserts']);

    $this->assertNotEmpty($example['data']['modelProps'], sprintf('Example (%s) is tagged phpunit. It should have modelProps.', $example['name']));
    $this->assertNotEmpty($example['asserts']['default'], sprintf('Example (%s) is tagged phpunit. It should have assertions.', $example['name']));
    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow($example['data']['workflow'])
      ->setValues($example['data']['modelProps'])
      ->execute()
      ->single();
    foreach ($example['asserts']['default'] as $num => $assert) {
      $msg = sprintf('Check assertion(%s) on example (%s)', $num, $example['name']);
      if (isset($assert['regex'])) {
        $this->assertMatchesRegularExpression($assert['regex'], $result[$assert['for']], $msg);
      }
      else {
        $this->fail('Unrecognized assertion: ' . json_encode($assert));
      }
    }
  }

  /**
   * Test rendering a translation with no text version.
   *
   * In this scenario the parent DOES have a text version.
   *
   * The text version should fall back on the translated html,
   * not the untranslated parent.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRenderWithoutText(): void {
    $workflow = 'contribution_dupalert';
    $id = MessageTemplate::update(FALSE)
      ->addWhere('workflow_name', '=', $workflow)
      ->addWhere('is_default', '=', TRUE)
      ->setValues(['msg_text' => 'hi'])
      ->execute()->single()['id'];

    Translation::save(FALSE)
      ->setDefaults(['language' => 'es_ES', 'entity_table' => 'civicrm_msg_template', 'entity_id' => $id])
      ->setRecords([
        ['entity_field' => 'msg_html', 'string' => '<b>hola</b>'],
        ['entity_field' => 'msg_subject', 'string' => 'hola'],
        ['entity_field' => 'msg_text', 'string' => ''],
      ])
      ->setLanguage('es_ES')
      ->execute();
    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow($workflow)
      ->execute()
      ->single();
    $this->assertSame('hi', $result['text']);

    $result = WorkflowMessage::render(FALSE)
      ->setWorkflow($workflow)
      ->setLanguage('es_ES')
      ->execute()
      ->single();

    $this->assertArrayNotHasKey('text', $result);
  }

  /**
   * Test WorkflowMessage::getTemplateFields action.
   */
  public function testGetTemplateFields(): void {
    // Default format is metadata
    $fields = WorkflowMessage::getTemplateFields(FALSE)
      ->setWorkflow('case_activity')
      ->execute()
      ->indexBy('name');
    $this->assertNotEmpty($fields);
    $this->assertArrayHasKey('activity', $fields);

    // The metadata is the FieldSpec, not the fields of a workflow. Without the
    // scope, nothing downstream can tell which token context or Smarty
    // variable a model property feeds.
    $this->assertEquals(['tokenContext' => 'contactId', 'tplParams' => 'contactID'], $fields['contactID']['scope']);
    $this->assertEquals(['int'], $fields['contactID']['type']);
    $this->assertEquals('Integer', $fields['contactID']['data_type']);
    $this->assertEquals('Contact', $fields['contactID']['fk_entity']);
    $this->assertEquals(['tokenContext' => 'activity'], $fields['activity']['scope']);

    // Format 'example' is a single record keyed by the model's own field
    // names, ready to hand back to Render::$values.
    $example = WorkflowMessage::getTemplateFields(FALSE)
      ->setWorkflow('case_activity')
      ->setFormat('example')
      ->execute()
      ->single();
    $this->assertNotEmpty($example);
    $this->assertArrayHasKey('contactID', $example);
    $this->assertArrayHasKey('activity', $example);
    // The example carries a value for every field the metadata describes
    // (ksorted, where the metadata keeps the model's declaration order).
    $metadataNames = array_keys((array) $fields);
    $exampleNames = array_keys($example);
    sort($metadataNames);
    sort($exampleNames);
    $this->assertEquals($metadataNames, $exampleNames);

    // Required workflow parameter validation
    try {
      WorkflowMessage::getTemplateFields(FALSE)->execute();
      $this->fail('Expected CRM_Core_Exception because workflow is required.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('Parameter "workflow" is required.', $e->getMessage());
    }
  }

}
