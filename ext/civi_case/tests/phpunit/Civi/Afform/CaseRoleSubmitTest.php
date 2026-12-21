<?php
namespace Civi\Afform;

use Civi\Api4\Afform;
use Civi\Api4\Relationship;
use Civi\Test\Api4TestTrait;
use Civi\Test\HeadlessInterface;

/**
 * Submitting case roles through a form.
 *
 * @group headless
 */
class CaseRoleSubmitTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  use Api4TestTrait;

  private string $formName;

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->install(['org.civicrm.search_kit', 'org.civicrm.afform', 'civi_case'])
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->formName = 'caseRoleSubmit' . rand(0, 100000);
  }

  public function tearDown(): void {
    Afform::revert(FALSE)
      ->addWhere('name', '=', $this->formName)
      ->execute();
    $this->deleteTestRecords();
    parent::tearDown();
  }

  /**
   * Assigning someone a role they already hold for the same client on another
   * case adds the role to this case instead of moving it from the other one.
   */
  public function testRoleHeldOnAnotherCaseIsNotMovedToThisCase(): void {
    $roleTypeId = $this->createTestRecord('RelationshipType', [
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ])['id'];
    $clientId = $this->createTestRecord('Individual')['id'];
    $holderId = $this->createTestRecord('Individual')['id'];
    $otherCaseId = $this->createTestRecord('Case', ['contact_id' => $clientId])['id'];
    $thisCaseId = $this->createTestRecord('Case', ['contact_id' => $clientId])['id'];
    $otherCaseRoleId = $this->createTestRecord('Relationship', [
      'case_id' => $otherCaseId,
      'relationship_type_id' => $roleTypeId,
      'contact_id_a' => $clientId,
      'contact_id_b' => $holderId,
    ])['id'];

    $this->createRoleForm($roleTypeId);
    Afform::submit(FALSE)
      ->setName($this->formName)
      ->setArgs(['Case1' => $thisCaseId, 'Client' => $clientId, 'RoleHolder' => $holderId])
      ->setValues([
        'Client' => [['fields' => ['id' => $clientId]]],
        'RoleHolder' => [['fields' => ['id' => $holderId]]],
        'Role' => [['fields' => []]],
      ])
      ->execute();

    $roles = Relationship::get(FALSE)
      ->addSelect('id', 'case_id', 'is_active')
      ->addWhere('relationship_type_id', '=', $roleTypeId)
      ->addWhere('contact_id_a', '=', $clientId)
      ->addWhere('contact_id_b', '=', $holderId)
      ->execute()
      ->indexBy('case_id');
    $this->assertCount(2, $roles);
    $this->assertSame($otherCaseRoleId, $roles[$otherCaseId]['id']);
    $this->assertTrue($roles[$otherCaseId]['is_active']);
    $this->assertTrue($roles[$thisCaseId]['is_active']);
  }

  /**
   * Resubmitting a role on the same case updates it rather than adding another.
   */
  public function testResubmittingRoleOnSameCaseKeepsOneRelationship(): void {
    $roleTypeId = $this->createTestRecord('RelationshipType', [
      'contact_type_a' => 'Individual',
      'contact_type_b' => 'Individual',
    ])['id'];
    $clientId = $this->createTestRecord('Individual')['id'];
    $holderId = $this->createTestRecord('Individual')['id'];
    $caseId = $this->createTestRecord('Case', ['contact_id' => $clientId])['id'];
    $existingRoleId = $this->createTestRecord('Relationship', [
      'case_id' => $caseId,
      'relationship_type_id' => $roleTypeId,
      'contact_id_a' => $clientId,
      'contact_id_b' => $holderId,
    ])['id'];

    $this->createRoleForm($roleTypeId);
    Afform::submit(FALSE)
      ->setName($this->formName)
      ->setArgs(['Case1' => $caseId, 'Client' => $clientId, 'RoleHolder' => $holderId])
      ->setValues([
        'Client' => [['fields' => ['id' => $clientId]]],
        'RoleHolder' => [['fields' => ['id' => $holderId]]],
        'Role' => [['fields' => []]],
      ])
      ->execute();

    $roleIds = Relationship::get(FALSE)
      ->addWhere('relationship_type_id', '=', $roleTypeId)
      ->addWhere('case_id', '=', $caseId)
      ->execute()
      ->column('id');
    $this->assertSame([$existingRoleId], $roleIds);
  }

  private function createRoleForm(int $roleTypeId): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity type="Case" name="Case1" label="Case 1" actions="{create: false, update: true}" security="FBAC" url-autofill="1" />
  <af-entity type="Individual" name="Client" label="Client" actions="{create: false, update: true}" security="FBAC" url-autofill="1" />
  <af-entity type="Individual" name="RoleHolder" label="Role Holder" actions="{create: false, update: true}" security="FBAC" url-autofill="1" />
  <af-entity type="Relationship" name="Role" label="Role" actions="{create: true, update: true}" security="FBAC" data="{case_id: 'Case1', contact_id_a: ['Client'], contact_id_b: ['RoleHolder'], relationship_type_id: '$roleTypeId'}" />
  <fieldset af-fieldset="Client"><af-field name="id"></af-field></fieldset>
  <fieldset af-fieldset="RoleHolder"><af-field name="id"></af-field></fieldset>
  <fieldset af-fieldset="Role"></fieldset>
</af-form>
EOHTML;
    Afform::create(FALSE)
      ->addValue('name', $this->formName)
      ->addValue('title', 'Case role form')
      ->addValue('layout', $layout)
      ->addValue('permission', \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION)
      ->execute();
  }

}
