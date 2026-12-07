<?php

namespace Civi\Legacyprofiles;

use Civi\Api4\UFField;
use Civi\Api4\UFGroup;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\EntityTrait;
use Civi\Test\FormTrait;
use Civi\Test\HeadlessInterface;

/**
 * @group headless
 */
class ProfileFieldFormTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  use EntityTrait;
  use FormTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function tearDown(): void {
    if (!empty($this->ids['UFGroup'])) {
      UFField::delete(FALSE)->addWhere('uf_group_id', 'IN', $this->ids['UFGroup'])->execute();
      UFGroup::delete(FALSE)->addWhere('id', 'IN', $this->ids['UFGroup'])->execute();
    }
    parent::tearDown();
  }

  /**
   * Test a profile field can be deleted while this extension adds its settings to the field form.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/6928
   */
  public function testDeleteProfileField(): void {
    $profile = $this->createTestEntity('UFGroup', [
      'title' => 'Legacy profile delete test',
      'group_type' => 'Individual,Contact',
    ]);
    $field = $this->createTestEntity('UFField', [
      'uf_group_id' => $profile['id'],
      'field_name' => 'first_name',
      'field_type' => 'Individual',
      'label' => 'First name',
    ]);

    $this->getTestForm('CRM_UF_Form_Field', [], [
      'action' => \CRM_Core_Action::DELETE,
      'id' => $field['id'],
      'gid' => $profile['id'],
    ])->processForm();

    $this->assertCount(0, UFField::get(FALSE)->addWhere('id', '=', $field['id'])->execute());
  }

}
