<?php

use Civi\Api4\OptionValue;
use Civi\Test\Invasive;

/**
 * Test CRM_Admin_Form_LabelFormats.
 *
 * @group headless
 */
class CRM_Admin_Form_LabelFormatsTest extends CiviUnitTestCase {

  use \Civi\Test\FormTrait;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction(TRUE);
  }

  /**
   * Editing a name badge format must preserve its option_group_id.
   */
  public function testEditNameBadgePreservesOptionGroup(): void {
    $badge = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'weight')
      ->addWhere('option_group_id:name', '=', 'name_badge')
      ->setLimit(1)
      ->execute()
      ->single();

    $submittedValues = [
      'label' => 'Updated Name Badge',
      'description' => 'Updated description',
      'paper_size' => 'a4',
      'orientation' => 'portrait',
      'font_name' => 'helvetica',
      'font_size' => 12,
      'metric' => 'mm',
      'width' => 83,
      'height' => 57,
      'NX' => 2,
      'NY' => 4,
      'tMargin' => 26,
      'lMargin' => 15,
      'SpaceX' => 10,
      'SpaceY' => 5,
      'lPadding' => 3,
      'tPadding' => 3,
      'weight' => $badge['weight'],
    ];

    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', $submittedValues, [
      'id' => $badge['id'],
      'group' => 'name_badge',
    ]);
    $formObject = Invasive::get([$form, 'form']);
    $formObject->_action = CRM_Core_Action::UPDATE;
    $formObject->set('id', $badge['id']);
    $form->processForm(\Civi\Test\FormWrapper::SUBMITTED);

    $updated = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'description')
      ->addWhere('id', '=', $badge['id'])
      ->execute()
      ->single();

    $this->assertSame('name_badge', $updated['option_group_id:name']);
    $this->assertSame($badge['option_group_id'], $updated['option_group_id']);
    $this->assertSame('Updated Name Badge', $updated['label']);
    $this->assertSame('Updated description', $updated['description']);
  }

  /**
   * Editing a mailing label format preserves its label_format option group.
   */
  public function testEditLabelFormatPreservesOptionGroup(): void {
    $values = [
      'label' => 'Test Mailing Label',
      'description' => 'Initial description',
      'is_default' => FALSE,
      'paper-size' => 'letter',
      'orientation' => 'portrait',
      'font-name' => 'helvetica',
      'font-size' => 10,
      'font-style' => '',
      'metric' => 'mm',
      'width' => 66.7,
      'height' => 25.4,
      'NX' => 3,
      'NY' => 10,
      'tMargin' => 12.7,
      'lMargin' => 4.762,
      'SpaceX' => 3.175,
      'SpaceY' => 0,
      'lPadding' => 2,
      'tPadding' => 2,
      'weight' => 100,
    ];
    $bao = new CRM_Core_BAO_LabelFormat();
    $bao->saveLabelFormat($values, NULL, 'label_format');

    $labelFormat = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'weight')
      ->addWhere('id', '=', $bao->id)
      ->execute()
      ->single();

    $submittedValues = [
      'label' => 'Updated Mailing Label',
      'description' => 'Updated label description',
      'paper_size' => 'letter',
      'orientation' => 'portrait',
      'font_name' => 'helvetica',
      'font_size' => 10,
      'metric' => 'mm',
      'width' => 66.7,
      'height' => 25.4,
      'NX' => 3,
      'NY' => 10,
      'tMargin' => 12.7,
      'lMargin' => 4.762,
      'SpaceX' => 3.175,
      'SpaceY' => 0,
      'lPadding' => 2,
      'tPadding' => 2,
      'weight' => $labelFormat['weight'],
    ];

    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', $submittedValues, [
      'id' => $labelFormat['id'],
      'group' => 'label_format',
    ]);
    $formObject = Invasive::get([$form, 'form']);
    $formObject->_action = CRM_Core_Action::UPDATE;
    $formObject->set('id', $labelFormat['id']);
    $form->processForm(\Civi\Test\FormWrapper::SUBMITTED);

    $updated = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label')
      ->addWhere('id', '=', $labelFormat['id'])
      ->execute()
      ->single();

    $this->assertSame('label_format', $updated['option_group_id:name']);
    $this->assertSame($labelFormat['option_group_id'], $updated['option_group_id']);
    $this->assertSame('Updated Mailing Label', $updated['label']);
  }

}
