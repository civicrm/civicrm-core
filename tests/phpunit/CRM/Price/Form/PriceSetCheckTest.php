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

use Civi\Api4\PriceField;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;

/**
 * The checks the price set, field and option forms do themselves (CRM_Price_Form_PriceSetCheckTrait).
 * @group headless
 */
class CRM_Price_Form_PriceSetCheckTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Reserved sets: their fields and options can't be changed, not even by posting a view form.
   */
  public function testReservedSetCannotBeChanged(): void {
    $this->createTicketPriceSet('reserved', ['is_reserved' => TRUE]);
    $this->createTicketPriceSet('unreserved');

    try {
      $this->getTestForm('CRM_Price_Form_Field', [], ['action' => 'update', 'fid' => $this->getTestEntityID('PriceField', 'reserved')])
        ->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
      $this->fail('Editing a field of a reserved set should be refused');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // Bounced
    }

    // The same submissions save on an unreserved set, so the reserved set is unchanged only because view mode doesn't save
    $this->getTestForm('CRM_Price_Form_Field', $this->getFieldSubmission(), ['action' => 'update', 'fid' => $this->getTestEntityID('PriceField', 'unreserved')])
      ->processForm();
    $this->assertSame('Changed', $this->getFieldLabel('unreserved'));
    $this->getTestForm('CRM_Price_Form_Field', $this->getFieldSubmission(), ['action' => 'view', 'fid' => $this->getTestEntityID('PriceField', 'reserved')])
      ->processForm();
    $this->assertSame('Ticket', $this->getFieldLabel('reserved'));

    $this->getTestForm('CRM_Price_Form_Option', $this->getOptionSubmission('unreserved'), ['action' => 'update', 'oid' => $this->getTestEntityID('PriceFieldValue', 'unreserved')])
      ->processForm();
    $this->assertSame('Changed', $this->getOptionLabel('unreserved'));
    $this->getTestForm('CRM_Price_Form_Option', $this->getOptionSubmission('reserved'), ['action' => 'view', 'oid' => $this->getTestEntityID('PriceFieldValue', 'reserved')])
      ->processForm();
    $this->assertSame('Ticket', $this->getOptionLabel('reserved'));
  }

  /**
   * A complete submission of the field form for a text field, relabelling it.
   */
  private function getFieldSubmission(): array {
    return [
      'label' => 'Changed',
      'html_type' => 'Text',
      'price' => '10',
      'option_amount' => [],
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'weight' => 1,
      'is_active' => 1,
      'visibility_id' => 1,
      'active_on' => '',
      'expire_on' => '',
    ];
  }

  /**
   * A complete submission of the option form, relabelling the option.
   */
  private function getOptionSubmission(string $identifier): array {
    return [
      'label' => 'Changed',
      'amount' => '10',
      'financial_type_id' => $this->getFinancialTypeID('Event Fee'),
      'weight' => 1,
      'is_active' => 1,
      'visibility_id' => 1,
      'fieldId' => $this->getTestEntityID('PriceField', $identifier),
      'optionId' => $this->getTestEntityID('PriceFieldValue', $identifier),
    ];
  }

  private function getFieldLabel(string $identifier): string {
    return PriceField::get(FALSE)->addWhere('id', '=', $this->getTestEntityID('PriceField', $identifier))->execute()->single()['label'];
  }

  private function getOptionLabel(string $identifier): string {
    return PriceFieldValue::get(FALSE)->addWhere('id', '=', $this->getTestEntityID('PriceFieldValue', $identifier))->execute()->single()['label'];
  }

  /**
   * A text field has a single option.
   */
  public function testTextFieldCannotGetSecondOption(): void {
    $this->createTicketPriceSet('text');
    $this->expectException(CRM_Core_Exception_PrematureExitException::class);
    $this->getTestForm('CRM_Price_Form_Option', [], ['action' => 'add', 'fid' => $this->getTestEntityID('PriceField', 'text')])
      ->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
  }

  /**
   * A field's set comes from the field, not from a sid in the url.
   */
  public function testFieldSetComesFromTheField(): void {
    $this->createTicketPriceSet('first');
    $this->createTicketPriceSet('second');
    $form = $this->getTestForm('CRM_Price_Form_Field', [], [
      'action' => 'update',
      'fid' => $this->getTestEntityID('PriceField', 'first'),
      'sid' => $this->getTestEntityID('PriceSet', 'second'),
    ])->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
    $form = \Civi\Test\Invasive::get([$form, 'form']);
    $this->assertSame($this->getTestEntityID('PriceSet', 'first'), \Civi\Test\Invasive::get([$form, '_sid']));
  }

  /**
   * A set in use isn't deleted, and deleting names the set or field (not the page title).
   */
  public function testDelete(): void {
    $this->createTicketPriceSet('used');
    $event = $this->eventCreateUnpaid();
    CRM_Price_BAO_PriceSet::addTo('civicrm_event', $event['id'], $this->getTestEntityID('PriceSet', 'used'));
    $this->getTestForm('CRM_Price_Form_DeleteSet', [], ['sid' => $this->getTestEntityID('PriceSet', 'used')])
      ->processForm();
    $this->assertSame(1, PriceSet::get(FALSE)->addWhere('id', '=', $this->getTestEntityID('PriceSet', 'used'))->execute()->count());

    $this->createTicketPriceSet('unused');
    CRM_Core_Session::singleton()->getStatus(TRUE);
    $this->getTestForm('CRM_Price_Form_DeleteField', [], ['fid' => $this->getTestEntityID('PriceField', 'unused')])
      ->processForm();
    $this->getTestForm('CRM_Price_Form_DeleteSet', [], ['sid' => $this->getTestEntityID('PriceSet', 'unused')])
      ->processForm();
    $messages = array_column(CRM_Core_Session::singleton()->getStatus(TRUE), 'text');
    $this->assertContains("The Price Field 'Ticket' has been deleted.", $messages);
    $this->assertContains("The Price Set 'Unused set' has been deleted.", $messages);
  }

  /**
   * A set that doesn't exist bounces.
   */
  public function testUnknownSet(): void {
    $this->expectException(CRM_Core_Exception_PrematureExitException::class);
    $this->getTestForm('CRM_Price_Form_DeleteSet', [], ['sid' => 999999])
      ->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
  }

  /**
   * Create a price set with a text field and its option.
   */
  private function createTicketPriceSet(string $identifier, array $values = []): void {
    $this->createTestEntity('PriceSet', $values + [
      'title' => ucfirst($identifier) . ' set',
      'name' => $identifier . '_set',
      'extends' => CRM_Core_Component::getComponentID('CiviEvent'),
      'financial_type_id:name' => 'Event Fee',
    ], $identifier);
    $this->createTestEntity('PriceField', [
      'price_set_id' => $this->getTestEntityID('PriceSet', $identifier),
      'label' => 'Ticket',
      'name' => 'ticket',
      'html_type' => 'Text',
    ], $identifier);
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id' => $this->getTestEntityID('PriceField', $identifier),
      'label' => 'Ticket',
      'name' => 'ticket',
      'amount' => 10,
      'financial_type_id:name' => 'Event Fee',
    ], $identifier);
  }

}
