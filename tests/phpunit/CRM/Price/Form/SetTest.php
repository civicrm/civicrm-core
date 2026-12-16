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

use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;

/**
 * Test class for CRM_Price_Form_Set.
 * @group headless
 */
class CRM_Price_Form_SetTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Price Set titles are stored html-ish-encoded (CRM_Utils_API_HTMLInputCoder),
   * so the form heading must decode them once rather than displaying the
   * encoded value, which downstream rendering would otherwise escape a
   * second time (dev/core#6812).
   */
  public function testEditTitleIsNotHtmlEncoded(): void {
    $priceSetID = $this->createTestEntity('PriceSet', [
      'title' => 'Test-Small (< 20 employees)',
      'name' => 'test_small_price_set',
      'extends' => CRM_Core_Component::getComponentID('CiviMember'),
    ])['id'];

    $form = $this->getTestForm('CRM_Price_Form_Set', [], [
      'sid' => $priceSetID,
      'action' => CRM_Core_Action::UPDATE,
    ])->processForm(\Civi\Test\FormWrapper::PREPROCESSED);

    $this->assertSame('Edit Test-Small (< 20 employees)', $form->getTitle());
  }

  /**
   * Copy opens the form filled in from the original set, and only creates the copy, with its fields, on submit.
   */
  public function testCopy(): void {
    $original = $this->createTestEntity('PriceSet', [
      'title' => 'Workshops',
      'name' => 'workshops',
      'extends' => CRM_Core_Component::getComponentID('CiviEvent'),
      'financial_type_id:name' => 'Event Fee',
    ], 'original');
    $this->createTestEntity('PriceField', [
      'price_set_id' => $original['id'],
      'label' => 'Morning workshop',
      'name' => 'morning_workshop',
      'html_type' => 'Text',
    ], 'original');
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id' => $this->getTestEntityID('PriceField', 'original'),
      'label' => 'Morning workshop',
      'name' => 'morning_workshop',
      'amount' => 25,
      'financial_type_id:name' => 'Event Fee',
    ], 'original');
    $this->createTestEntity('PriceSet', [
      'title' => 'Copy of Workshops',
      'name' => 'copy_of_workshops',
      'extends' => CRM_Core_Component::getComponentID('CiviEvent'),
      'financial_type_id:name' => 'Event Fee',
    ], 'existing_copy');

    $priceSetCount = PriceSet::get(FALSE)->selectRowCount()->execute()->count();
    $urlParameters = ['sid' => $original['id'], 'action' => 'copy'];
    $form = $this->getTestForm('CRM_Price_Form_Set', [], $urlParameters)
      ->processForm(\Civi\Test\FormWrapper::BUILT);
    $this->assertSame('Copy Workshops', $form->getTitle());
    $this->assertSame('Copy 2 of Workshops', $form->getDefaultValues()['title']);
    $this->assertSame($priceSetCount, PriceSet::get(FALSE)->selectRowCount()->execute()->count());

    $this->getTestForm('CRM_Price_Form_Set', [
      'title' => 'Afternoon workshops',
      'extends' => [CRM_Core_Component::getComponentID('CiviEvent') => 1],
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'min_amount' => 10,
      'is_active' => 1,
    ], $urlParameters)->processForm();

    $copy = PriceSet::get(FALSE)
      ->addWhere('title', '=', 'Afternoon workshops')
      ->execute()->single();
    $this->assertNotSame($original['id'], $copy['id']);
    $this->assertSame(10.0, $copy['min_amount']);
    $this->assertSame('Workshops', PriceSet::get(FALSE)->addWhere('id', '=', $original['id'])->execute()->single()['title']);
    $copiedValues = PriceFieldValue::get(FALSE)
      ->addSelect('label', 'amount')
      ->addWhere('price_field_id.price_set_id', '=', $copy['id'])
      ->execute();
    $this->assertSame([['label' => 'Morning workshop', 'amount' => 25.0]], array_map(fn($value) => array_intersect_key($value, ['label' => 1, 'amount' => 1]), (array) $copiedValues));
  }

}
