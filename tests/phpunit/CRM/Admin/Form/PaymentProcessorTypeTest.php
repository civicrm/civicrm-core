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

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\PaymentProcessor;
use Civi\Api4\PaymentProcessorType;
use Civi\Test\FormTrait;

/**
 * Tests for CRM_Admin_Form_PaymentProcessorType.
 *
 * @group headless
 */
class CRM_Admin_Form_PaymentProcessorTypeTest extends CiviUnitTestCase {
  use FormTrait;

  private const TYPE_NAME = 'form_test_processor_type';

  public function tearDown(): void {
    PaymentProcessorType::delete(FALSE)
      ->addWhere('name', '=', self::TYPE_NAME)
      ->execute();
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Adding a type saves the submitted values, with empty optional fields stored as NULL.
   */
  public function testAdd(): void {
    $this->setPermissions($this->getAdminPermissions());

    $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', $this->getSubmittedValues(), ['action' => 'add'])
      ->processForm();

    $type = $this->getSavedType();
    $this->assertSame('Form Test Processor Type', $type['title']);
    $this->assertSame('Payment_Dummy', $type['class_name']);
    $this->assertSame(1, $type['billing_mode']);
    $this->assertSame('https://example.org/live', $type['url_site_default']);
    $this->assertNull($type['url_button_default']);
    $this->assertNull($type['description']);
    $this->assertTrue($type['is_active']);
    $this->assertFalse($type['is_default']);
    $this->assertFalse($type['is_recur']);
  }

  /**
   * Editing a type updates the existing record.
   */
  public function testUpdate(): void {
    $this->setPermissions($this->getAdminPermissions());
    $typeID = $this->createType();

    $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', ['title' => 'Renamed Type', 'is_recur' => 1] + $this->getSubmittedValues(), [
      'action' => 'update',
      'id' => $typeID,
    ])->processForm();

    $type = $this->getSavedType();
    $this->assertSame($typeID, $type['id']);
    $this->assertSame('Renamed Type', $type['title']);
    $this->assertTrue($type['is_recur']);
  }

  /**
   * Marking a type as default does not alter which payment processor is the default.
   */
  public function testDefaultTypeLeavesDefaultProcessorAlone(): void {
    $this->setPermissions($this->getAdminPermissions());
    $processorID = $this->processorCreate(['is_default' => TRUE]);

    $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', ['is_default' => 1] + $this->getSubmittedValues(), ['action' => 'add'])
      ->processForm();

    $this->assertTrue($this->getSavedType()['is_default']);
    $processor = PaymentProcessor::get(FALSE)
      ->addWhere('id', '=', $processorID)
      ->addSelect('is_default')
      ->execute()
      ->single();
    $this->assertTrue($processor['is_default']);
  }

  /**
   * Deleting through the form removes the type.
   */
  public function testDelete(): void {
    $this->setPermissions($this->getAdminPermissions());
    $typeID = $this->createType();

    $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', [], [
      'action' => 'delete',
      'id' => $typeID,
    ])->processForm();

    $this->assertCount(0, PaymentProcessorType::get(FALSE)->addWhere('id', '=', $typeID)->execute());
  }

  /**
   * The form cannot save a type for a user who lacks the API permission.
   */
  public function testSaveRequiresPermission(): void {
    $this->setPermissions(['access CiviCRM']);

    try {
      $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', $this->getSubmittedValues(), ['action' => 'add'])
        ->processForm();
      $this->fail('Expected UnauthorizedException when saving without permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessorType::save', $e->getMessage());
    }

    $this->assertCount(0, PaymentProcessorType::get(FALSE)->addWhere('name', '=', self::TYPE_NAME)->execute());
  }

  /**
   * The form cannot delete a type for a user who lacks the API permission.
   */
  public function testDeleteRequiresPermission(): void {
    $typeID = $this->createType();
    $this->setPermissions(['access CiviCRM']);

    try {
      $this->getTestForm('CRM_Admin_Form_PaymentProcessorType', [], [
        'action' => 'delete',
        'id' => $typeID,
      ])->processForm();
      $this->fail('Expected UnauthorizedException when deleting without permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessorType::delete', $e->getMessage());
    }

    $this->assertCount(1, PaymentProcessorType::get(FALSE)->addWhere('id', '=', $typeID)->execute());
  }

  /**
   * Permissions that satisfy the PaymentProcessorType API.
   *
   * @return string[]
   */
  private function getAdminPermissions(): array {
    return ['administer payment processors'];
  }

  private function getSubmittedValues(): array {
    return [
      'name' => self::TYPE_NAME,
      'title' => 'Form Test Processor Type',
      'billing_mode' => 1,
      'class_name' => 'Payment_Dummy',
      'url_site_default' => 'https://example.org/live',
      'url_recur_default' => 'https://example.org/live/recur',
      'url_site_test_default' => 'https://example.org/test',
      'url_recur_test_default' => 'https://example.org/test/recur',
      'is_active' => 1,
      'is_default' => 0,
      'is_recur' => 0,
    ];
  }

  private function createType(): int {
    return PaymentProcessorType::create(FALSE)
      ->setValues([
        'name' => self::TYPE_NAME,
        'title' => 'Form Test Processor Type',
        'billing_mode' => 1,
        'class_name' => 'Payment_Dummy',
      ])
      ->execute()
      ->single()['id'];
  }

  private function getSavedType(): array {
    return PaymentProcessorType::get(FALSE)
      ->addWhere('name', '=', self::TYPE_NAME)
      ->execute()
      ->single();
  }

}
