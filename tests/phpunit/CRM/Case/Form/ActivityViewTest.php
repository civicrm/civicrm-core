<?php

use Civi\Api4\CaseActivity;
use Civi\Api4\WordReplacement;
use Civi\Test\FormTrait;

/**
 * Viewing a case activity.
 *
 * @group headless
 */
class CRM_Case_Form_ActivityViewTest extends CiviCaseTestCase {
  use FormTrait;

  public function tearDown(): void {
    WordReplacement::delete(FALSE)->addWhere('id', '>', 0)->execute();
    CRM_Core_BAO_WordReplacement::rebuild();
    $this->quickCleanup(['civicrm_entity_tag', 'civicrm_tag']);
    parent::tearDown();
  }

  /**
   * Line breaks in the details are kept, whatever the details row is labelled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDetailsLineBreaksWithTranslatedLabel(): void {
    WordReplacement::save(FALSE)
      ->setRecords([['find_word' => 'Details', 'replace_word' => 'Einzelheiten', 'match_type' => 'exactMatch']])
      ->execute();
    CRM_Core_BAO_WordReplacement::rebuild();
    $clientID = $this->individualCreate();
    $caseID = $this->createCase($clientID, $this->getLoggedInUser())->id;
    $activityID = $this->callAPISuccess('Activity', 'create', [
      'case_id' => $caseID,
      'activity_type_id' => 'Follow up',
      'source_contact_id' => $this->getLoggedInUser(),
      'target_contact_id' => $clientID,
      'subject' => 'Call',
      'details' => "First line\nSecond line",
    ])['id'];

    $this->getTestForm('CRM_Case_Form_ActivityView', [], ['aid' => $activityID, 'cid' => $clientID])
      ->processForm(\Civi\Test\FormWrapper::BUILT);
    $html = CRM_Core_Smarty::singleton()->fetch('CRM/Case/Form/ActivityView.tpl');

    $this->assertStringContainsString('Einzelheiten', $html);
    $this->assertMatchesRegularExpression('/First line<br\s*\/?>\s*Second line/', $html);
  }

  /**
   * The tags row added by the form renders like the rows from the activity report.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTagsRowRenders(): void {
    $clientID = $this->individualCreate();
    $caseID = $this->createCase($clientID, $this->getLoggedInUser())->id;
    $activityID = $this->callAPISuccess('Activity', 'create', [
      'case_id' => $caseID,
      'activity_type_id' => 'Follow up',
      'source_contact_id' => $this->getLoggedInUser(),
      'target_contact_id' => $clientID,
      'subject' => 'Call',
    ])['id'];
    $tagID = $this->createTestEntity('Tag', ['name' => 'Urgent call', 'used_for' => 'civicrm_activity'])['id'];
    $this->createTestEntity('EntityTag', ['entity_table' => 'civicrm_activity', 'entity_id' => $activityID, 'tag_id' => $tagID]);

    $this->getTestForm('CRM_Case_Form_ActivityView', [], ['aid' => $activityID, 'cid' => $clientID])
      ->processForm(\Civi\Test\FormWrapper::BUILT);
    $html = CRM_Core_Smarty::singleton()->fetch('CRM/Case/Form/ActivityView.tpl');

    $this->assertMatchesRegularExpression('/<td colspan="2">\s*Urgent call<\/td>/', $html);
  }

  /**
   * An activity filed on two cases is shown in the case which the link names.
   *
   * Links spell the parameter "caseid" (as the case activity form does) or "caseID".
   *
   * @dataProvider caseParameterNames
   */
  public function testCaseFromUrl(string $parameterName): void {
    $clientID = $this->individualCreate();
    $firstCaseID = (int) $this->createCase($clientID, $this->getLoggedInUser())->id;
    $secondCaseID = (int) $this->createCase($clientID, $this->getLoggedInUser())->id;
    $activityID = $this->createTestEntity('Activity', [
      'activity_type_id:name' => 'Meeting',
      'source_contact_id' => $clientID,
      'case_id' => $firstCaseID,
    ])['id'];
    CaseActivity::create(FALSE)
      ->addValue('case_id', $secondCaseID)
      ->addValue('activity_id', $activityID)
      ->execute();

    $form = $this->getTestForm('CRM_Case_Form_ActivityView', [], [
      'aid' => $activityID,
      $parameterName => $secondCaseID,
    ])->processForm(\Civi\Test\FormWrapper::BUILT);
    $this->assertSame($secondCaseID, (int) $form->getTemplateVariable('caseID'));
  }

  public static function caseParameterNames(): array {
    return ['caseid' => ['caseid'], 'caseID' => ['caseID']];
  }

}
