<?php

use Civi\Api4\CustomGroup;
use Civi\Api4\UFGroup;
use Civi\Test\Invasive;

/**
 * Class CRM_Core_BAO_UFGroupTest.
 *
 * @group headless
 */
class CRM_Core_BAO_UFGroupTest extends CiviUnitTestCase {

  public function implementHookPre($op, $objectName, $id, &$params): void {
    if ($objectName === 'UFGroup') {
      if ($op === 'create') {
        $params['is_active'] = 0;
      }
      elseif ($op === 'delete') {
        $this->callAPISuccess('SystemLog', 'create', [
          'message' => "CRM_Core_BAO_UFGroupTest::implementHookPre $id",
          'level' => 'info',
        ]);
      }
    }
  }

  public function implementHookPost($op, $objectName, $objectId, $objectRef): void {
    if ($objectName === 'UFGroup') {
      if ($op === 'create') {
        $objectRef->is_active = 0;
      }
      elseif ($op === 'delete') {
        $this->callAPISuccess('SystemLog', 'create', [
          'message' => "CRM_Core_BAO_UFGroupTest::implementHookPost $objectId",
          'level' => 'info',
        ]);
      }
    }
  }

  /**
   * Test that when creating a UFGroup the registered pre-hook is called.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPreHookIsCalledForCreate(): void {
    // Specify pre hook implementation.
    $this->hookClass->setHook('civicrm_pre', [$this, 'implementHookPre']);

    $this->createUFGroup([
      'title' => 'testPreHookIsCalledForCreate',
      'is_active' => 1,
    ]);
    // Assert that pre hook implementation was called.
    $ufGroup = UFGroup::get()->addWhere('title', '=', 'testPreHookIsCalledForCreate')->execute()->first();
    $this->assertFalse($ufGroup['is_active'], 'Is active should be 0');
  }

  /**
   * Test the hook is called during delete.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPreHookIsCalledForDelete(): void {
    $this->hookClass->setHook('civicrm_pre', [$this, 'implementHookPre']);

    $ufGroupID = $this->createUFGroup([
      'title' => 'testPreHookIsCalledForDelete',
      'is_active' => 1,
    ])['id'];

    UFGroup::delete()->addWhere('id', '=', $ufGroupID)->execute();

    // Assert that pre hook implementation was called for delete op.
    $systemLogCount = $this->callAPISuccess('SystemLog', 'getcount', [
      'message' => "CRM_Core_BAO_UFGroupTest::implementHookPre $ufGroupID",
      'level' => 'info',
    ]);

    $this->assertSame(1, $systemLogCount, 'There should be one system log entry with message "CRM_Core_BAO_UFGroupTest::implementHookPre ' . $ufGroupID . '"');
  }

  /**
   * Test the hook is called when created a UF Group.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPostHookIsCalledForCreate(): void {
    $this->hookClass->setHook('civicrm_post', [$this, 'implementHookPost']);
    $ufGroup = $this->createUFGroup([
      'title' => 'testPostHookIsCalledForCreate',
      'is_active' => 1,
    ]);

    // Assert that pre hook implementation was called.
    $this->assertSame('testPostHookIsCalledForCreate', $ufGroup['title']);
    $this->assertFalse($ufGroup['is_active'], 'Is active should be 0');
  }

  /**
   * Test that the hook fires during UFGroup (profile) delete.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPostHookIsCalledForDelete(): void {
    $this->hookClass->setHook('civicrm_post', [$this, 'implementHookPost']);

    $ufGroupID = UFGroup::create()->setValues([
      'title' => 'testPostHookIsCalledForDelete',
      'is_active' => 1,
    ])->execute()->first()['id'];

    UFGroup::delete()->addWhere('id', '=', $ufGroupID)->execute();

    // Assert that pre hook implementation was called for delete op.
    $systemLogCount = $this->callAPISuccess('SystemLog', 'getcount', [
      'message' => "CRM_Core_BAO_UFGroupTest::implementHookPost $ufGroupID",
      'level' => 'info',
    ]);

    $this->assertSame(1, $systemLogCount, 'There should be one system log entry with message "CRM_Core_BAO_UFGroupTest::implementHookPost ' . $ufGroupID . '"');
  }

  public function implementHookUFGroupTypes(&$ufGroupTypes): void {
    $ufGroupTypes['Test Placement'] = 'Test Placement';
  }

  /**
   * Test that a uf_join module registered by an extension is offered on the profile form
   * and is created and deleted along with the types core declares itself.
   */
  public function testUFGroupTypesHook(): void {
    $this->hookClass->setHook('civicrm_ufGroupTypes', [$this, 'implementHookUFGroupTypes']);

    $this->assertArrayHasKey('Test Placement', CRM_Core_SelectValues::ufGroupTypes());

    $ufGroupID = $this->createUFGroup([
      'title' => 'testUFGroupTypesHook',
      'is_active' => 1,
    ])['id'];

    // A join for a module nobody declares should survive being edited around, the way
    // component-managed joins such as CiviEvent do.
    $componentJoin = ['uf_group_id' => $ufGroupID, 'module' => 'CiviEvent'];
    CRM_Core_BAO_UFGroup::addUFJoin($componentJoin);

    CRM_Core_BAO_UFGroup::createUFJoin(1, ['Profile' => 1, 'Test Placement' => 1], $ufGroupID);
    $this->assertEquals(['CiviEvent', 'Profile', 'Test Placement'], $this->getUFJoinModules($ufGroupID));

    // This is what pre-ticks the checkbox when the form is reopened.
    $this->assertContains('Test Placement', CRM_Core_BAO_UFGroup::getUFJoinRecord($ufGroupID));

    CRM_Core_BAO_UFGroup::createUFJoin(1, ['Profile' => 1], $ufGroupID);
    $this->assertEquals(['CiviEvent', 'Profile'], $this->getUFJoinModules($ufGroupID));
  }

  /**
   * @return array
   */
  protected function getUFJoinModules(int $ufGroupID): array {
    $modules = (array) \Civi\Api4\UFJoin::get(FALSE)
      ->addWhere('uf_group_id', '=', $ufGroupID)
      ->execute()->column('module');
    sort($modules);
    return $modules;
  }

  /**
   * Create a UF Group.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  protected function createUFGroup($values): ?array {
    $ufGroup = UFGroup::create()->setValues($values)->execute()->first();
    $this->ids['UFGroup'][] = $ufGroup['id'];
    return $ufGroup;
  }

  /**
   * Test copying a profile using the form with action=copy and original=[id].
   */
  public function testCopyProfileForm(): void {
    $originalProfile = $this->createTestEntity('UFGroup', [
      'title' => 'Profile to Copy',
      'frontend_title' => 'Profile to Copy Public',
      'is_active' => 1,
    ], 'original');

    $this->createTestEntity('UFField', [
      'uf_group_id' => $originalProfile['id'],
      'field_name' => 'first_name',
      'label' => 'First Name',
      'is_active' => 1,
    ], 'original_field');

    $formWrapper = $this->getTestForm('CRM_UF_Form_Group', [], [
      'action' => 'copy',
      'original' => $originalProfile['id'],
    ]);
    $formWrapper->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
    $form = Invasive::get([$formWrapper, 'form']);
    $defaults = $form->setDefaultValues();
    $this->assertSame('Profile to Copy (Copy)', $defaults['title']);
    $this->assertSame('Profile to Copy Public (Copy)', $defaults['frontend_title']);

    $this->getTestForm('CRM_UF_Form_Group', [
      'title' => 'Profile to Copy (Copy)',
      'frontend_title' => 'Profile to Copy Public (Copy)',
      'is_active' => 1,
    ], [
      'action' => 'copy',
      'original' => $originalProfile['id'],
    ])->processForm();

    $copiedProfile = UFGroup::get(FALSE)
      ->addWhere('title', '=', 'Profile to Copy (Copy)')
      ->execute()
      ->first();
    $this->assertNotEmpty($copiedProfile);
    $this->ids['UFGroup'][] = $copiedProfile['id'];

    $copiedFields = \Civi\Api4\UFField::get(FALSE)
      ->addWhere('uf_group_id', '=', $copiedProfile['id'])
      ->execute();
    $this->assertCount(1, $copiedFields);
    $this->assertSame('first_name', $copiedFields[0]['field_name']);
    $this->assertSame('First Name', $copiedFields[0]['label']);
  }

  /**
   * Only mailing list groups go through double opt-in, whatever the group type is labelled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testDoubleOptInGroupIdsWithRelabelledGroupType(): void {
    Civi::settings()->set('profile_double_optin', TRUE);
    $this->relabelMailingListGroupType('Mailingliste');
    $mailingListType = CRM_Core_PseudoConstant::getKey('CRM_Contact_BAO_Group', 'group_type', 'Mailing List');
    $mailingListID = $this->groupCreate(['name' => 'mailing_list', 'title' => 'Newsletter', 'group_type' => [$mailingListType]], 'mailing_list');
    $plainGroupID = $this->groupCreate(['name' => 'plain_group', 'title' => 'Volunteers', 'group_type' => []], 'plain_group');

    $params = ['group' => [$mailingListID => 1, $plainGroupID => 1], 'email-Primary' => 'volunteer@example.org'];
    $subscribeGroupIDs = CRM_Core_BAO_UFGroup::getDoubleOptInGroupIds($params);

    $this->assertEquals([$mailingListID => $mailingListID], $subscribeGroupIDs);
    $this->assertEquals([$plainGroupID => 1], $params['group']);
  }

  /**
   * @param string $label
   */
  private function relabelMailingListGroupType(string $label): void {
    \Civi\Api4\OptionValue::update(FALSE)
      ->addWhere('option_group_id:name', '=', 'group_type')
      ->addWhere('name', '=', 'Mailing List')
      ->addValue('label', $label)
      ->execute();
  }

  protected function tearDown(): void {
    $this->relabelMailingListGroupType('Mailing List');
    Civi::settings()->revert('profile_double_optin');
    $this->quickCleanup(['civicrm_group']);
    if ($this->getTestEntityID('UFGroup', 'case_records')) {
      UFGroup::delete(FALSE)->addWhere('id', '=', $this->getTestEntityID('UFGroup', 'case_records'))->execute();
    }
    if ($this->getTestEntityID('CustomGroup', 'case_records')) {
      CustomGroup::delete(FALSE)->addWhere('id', '=', $this->getTestEntityID('CustomGroup', 'case_records'))->execute();
    }
    unset(Civi::$statics['UFFieldsFlat']);
    parent::tearDown();
  }

  /**
   * A profile holding a multi-record ("Tab with table") case field loads it.
   *
   * The field keeps its data type, which the profile templates read (e.g. to
   * set up a contact reference field's picker), and counts towards the
   * profile type, which is Case.
   */
  public function testMultiRecordCaseFieldIsLoadedAndTypesTheProfile(): void {
    CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    $this->createTestEntity('CustomGroup', [
      'title' => 'Case records',
      'extends' => 'Case',
      'is_multiple' => TRUE,
      'style' => 'Tab with table',
    ], 'case_records');
    $fieldName = 'custom_' . $this->createTestEntity('CustomField', [
      'custom_group_id' => $this->getTestEntityID('CustomGroup', 'case_records'),
      'label' => 'Record title',
      'data_type' => 'String',
      'html_type' => 'Text',
    ])['id'];
    unset(Civi::$statics['UFFieldsFlat']);
    $ufGroupID = $this->createTestEntity('UFGroup', [
      'title' => 'Case records profile',
      'is_active' => TRUE,
    ], 'case_records')['id'];
    $this->createTestEntity('UFField', [
      'uf_group_id' => $ufGroupID,
      'field_name' => $fieldName,
      'field_type' => 'Case',
      'label' => 'Record title',
      'is_active' => TRUE,
    ]);

    $fields = CRM_Core_BAO_UFGroup::getFields($ufGroupID, FALSE, NULL, NULL, NULL, TRUE, NULL, TRUE);

    $this->assertSame([$fieldName], array_keys($fields));
    $this->assertSame('Case', $fields[$fieldName]['field_type']);
    $this->assertSame('String', $fields[$fieldName]['data_type']);
    $this->assertSame(['Case' => 'Case'], CRM_Core_BAO_UFGroup::calculateGroupType($ufGroupID));
    $this->assertSame('Case', CRM_Core_DAO::getFieldValue('CRM_Core_DAO_UFGroup', $ufGroupID, 'group_type'));
  }

}
