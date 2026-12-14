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

  public function getOptionGroups(): array {
    return [
      'name_badge' => ['name_badge'],
      'label_format' => ['label_format'],
    ];
  }

  /**
   * Build valid form values for submitting CRM_Admin_Form_LabelFormats.
   */
  private function getSubmittedValues(array $overrides = []): array {
    return $overrides + [
      'label' => 'Test Label Format',
      'description' => 'Test description',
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
      'weight' => 100,
    ];
  }

  /**
   * Editing a label format or name badge must preserve its option_group_id.
   *
   * @dataProvider getOptionGroups
   */
  public function testEditPreservesOptionGroup(string $groupName): void {
    $values = [
      'label' => 'Initial ' . $groupName,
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
    $bao->saveLabelFormat($values, NULL, $groupName);

    $original = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'weight')
      ->addWhere('id', '=', $bao->id)
      ->execute()
      ->single();

    $submittedValues = $this->getSubmittedValues([
      'label' => 'Updated ' . $groupName,
      'description' => 'Updated description',
      'weight' => $original['weight'],
    ]);

    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', $submittedValues, [
      'id' => $original['id'],
      'group' => $groupName,
    ]);
    $formObject = Invasive::get([$form, 'form']);
    $formObject->_action = CRM_Core_Action::UPDATE;
    $formObject->set('id', $original['id']);
    $form->processForm(\Civi\Test\FormWrapper::SUBMITTED);

    $updated = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'description')
      ->addWhere('id', '=', $original['id'])
      ->execute()
      ->single();

    $this->assertSame($groupName, $updated['option_group_id:name']);
    $this->assertSame($original['option_group_id'], $updated['option_group_id']);
    $this->assertSame('Updated ' . $groupName, $updated['label']);
    $this->assertSame('Updated description', $updated['description']);
  }

  /**
   * Copying a label format opens the edit form with copy defaults without saving yet.
   */
  public function testCopyLabelFormatOpensEditFormBeforeSaving(): void {
    $original = OptionValue::get(FALSE)
      ->addSelect('id', 'label', 'option_group_id:name')
      ->addWhere('option_group_id:name', '=', 'label_format')
      ->addWhere('is_reserved', '=', TRUE)
      ->setLimit(1)
      ->execute()
      ->single();

    $initialCount = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'label_format')
      ->selectRowCount()
      ->execute()
      ->count();

    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', [], [
      'id' => $original['id'],
      'group' => 'label_format',
    ]);
    $formObject = Invasive::get([$form, 'form']);
    $formObject->_action = CRM_Core_Action::COPY;
    $form->processForm(\Civi\Test\FormWrapper::BUILT);

    $afterBuildCount = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'label_format')
      ->selectRowCount()
      ->execute()
      ->count();
    $this->assertSame($initialCount, $afterBuildCount);

    $defaults = $form->getDefaultValues();
    $this->assertSame('Copy of ' . $original['label'], $defaults['label']);
    $this->assertSame(0, $defaults['is_default']);
    $this->assertFalse($formObject->getElement('label')->isFrozen());
    $this->assertNull($formObject->getElement('label')->getAttribute('disabled'));
  }

  /**
   * Submitting the copy form creates a new format and leaves the original untouched.
   */
  public function testCopyNameBadgeSavesNewRecordOnSubmit(): void {
    $original = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'weight')
      ->addWhere('option_group_id:name', '=', 'name_badge')
      ->setLimit(1)
      ->execute()
      ->single();

    $submittedValues = $this->getSubmittedValues([
      'label' => 'Copied Name Badge',
      'description' => 'Custom copy',
      'width' => 90,
      'height' => 60,
      'weight' => $original['weight'],
    ]);

    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', $submittedValues, [
      'id' => $original['id'],
      'group' => 'name_badge',
    ]);
    $formObject = Invasive::get([$form, 'form']);
    $formObject->_action = CRM_Core_Action::COPY;
    $form->processForm(\Civi\Test\FormWrapper::SUBMITTED);

    $copied = OptionValue::get(FALSE)
      ->addSelect('id', 'option_group_id', 'option_group_id:name', 'label', 'grouping', 'is_reserved')
      ->addWhere('label', '=', 'Copied Name Badge')
      ->execute()
      ->single();

    $this->assertNotSame($original['id'], $copied['id']);
    $this->assertSame('name_badge', $copied['option_group_id:name']);
    $this->assertSame($original['option_group_id'], $copied['option_group_id']);
    $this->assertSame('Custom', $copied['grouping']);
    $this->assertFalse($copied['is_reserved']);

    $originalAfter = OptionValue::get(FALSE)
      ->addSelect('label')
      ->addWhere('id', '=', $original['id'])
      ->execute()
      ->single();
    $this->assertSame($original['label'], $originalAfter['label']);
  }

  /**
   * Copying without an id throws an exception referencing id.
   */
  public function testCopyWithoutIdThrowsException(): void {
    $form = $this->getTestForm('CRM_Admin_Form_LabelFormats', [], [
      'group' => 'label_format',
    ]);
    Invasive::get([$form, 'form'])->_action = CRM_Core_Action::COPY;

    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage('Could not find valid value for id');
    $form->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
  }

}
