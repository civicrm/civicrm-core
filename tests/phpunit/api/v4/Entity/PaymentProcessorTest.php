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

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\PaymentProcessor;

/**
 * @group headless
 */
class PaymentProcessorTest extends \CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  public function testGetFields(): void {
    $this->setPermissions(['access CiviCRM']);

    $fields = PaymentProcessor::getFields()
      ->execute()->indexBy('name');

    $this->assertFalse($fields['title']['required']);
    $this->assertSame('empty($values.frontend_title) && empty($values.name)', $fields['title']['required_if']);

    $this->assertFalse($fields['frontend_title']['required']);
    $this->assertSame('empty($values.title) && empty($values.name)', $fields['frontend_title']['required_if']);
  }

  /**
   * Test Refund action.
   */
  public function testRefund(): void {
    $dummyProcessor = $this->dummyProcessorCreate();
    $paymentProcessorID = $dummyProcessor->getID();

    // Test successful refund
    $result = PaymentProcessor::refund(FALSE)
      ->setPaymentProcessorID($paymentProcessorID)
      ->setAmountToRefund(10.00)
      ->setCurrency('USD')
      ->setTransactionID('xyz123')
      ->execute();
    $this->assertInstanceOf(\Civi\Api4\Generic\Result::class, $result);

    // Test when refund is not supported by payment processor
    $dummyProcessor->setSupports(['Refund' => FALSE]);
    try {
      PaymentProcessor::refund(FALSE)
        ->setPaymentProcessorID($paymentProcessorID)
        ->setAmountToRefund(10.00)
        ->setTransactionID('xyz123')
        ->execute();
      $this->fail('Expected CRM_Core_Exception because processor does not support refund');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertSame('Payment Processor does not support refund', $e->getMessage());
    }
  }

  /**
   * The refund action requires 'refund contributions', not 'administer CiviCRM'.
   */
  public function testRefundPermission(): void {
    $paymentProcessorID = $this->dummyProcessorCreate()->getID();

    $this->setPermissions(['access CiviCRM']);
    try {
      $this->refundDummyProcessor($paymentProcessorID);
      $this->fail('Expected UnauthorizedException without the refund contributions permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessor::refund', $e->getMessage());
    }

    $this->setPermissions(['access CiviCRM', 'refund contributions']);
    $result = $this->refundDummyProcessor($paymentProcessorID);
    $this->assertInstanceOf(\Civi\Api4\Generic\Result::class, $result);
  }

  /**
   * Test CRUD permissions on PaymentProcessor.
   *
   * Get works with 'administer CiviCRM' or 'administer payment processors'.
   * All write actions require 'administer payment processors'.
   */
  public function testCrudPermissions(): void {
    $dummyProcessor = $this->dummyProcessorCreate();
    $paymentProcessorID = $dummyProcessor->getID();

    $this->setPermissions(['administer CiviCRM']);

    // Get works with only 'administer CiviCRM'
    $fetched = PaymentProcessor::get()
      ->addWhere('id', '=', $paymentProcessorID)
      ->execute()
      ->single();
    $this->assertSame($paymentProcessorID, $fetched['id']);

    try {
      PaymentProcessor::create()
        ->addValue('name', 'Test Processor No Perm')
        ->addValue('payment_processor_type_id:name', 'Dummy')
        ->addValue('is_test', TRUE)
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessor::create', $e->getMessage());
    }

    try {
      PaymentProcessor::update()
        ->addWhere('id', '=', $paymentProcessorID)
        ->addValue('title', 'Test Processor No Perm')
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessor::update', $e->getMessage());
    }

    try {
      PaymentProcessor::delete()
        ->addWhere('id', '=', $paymentProcessorID)
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessor::delete', $e->getMessage());
    }

    // 'administer payment processors' stands alone (implies 'access CiviCRM').
    $this->setPermissions(['administer payment processors']);

    $fields = PaymentProcessor::getFields()->execute();
    $this->assertNotEmpty($fields);

    $fetched = PaymentProcessor::get()
      ->addWhere('id', '=', $paymentProcessorID)
      ->execute()
      ->single();
    $this->assertSame($paymentProcessorID, $fetched['id']);

    $created = PaymentProcessor::create()
      ->addValue('name', 'Test Processor With Perm')
      ->addValue('payment_processor_type_id:name', 'Dummy')
      ->addValue('is_test', TRUE)
      ->execute()
      ->single();
    $this->assertNotEmpty($created['id']);

    $updated = PaymentProcessor::update()
      ->addWhere('id', '=', $created['id'])
      ->addValue('title', 'Updated Processor Title')
      ->execute()
      ->single();
    $this->assertSame('Updated Processor Title', $updated['title']);

    $deleted = PaymentProcessor::delete()
      ->addWhere('id', '=', $created['id'])
      ->execute();
    $this->assertCount(1, $deleted);
  }

  private function refundDummyProcessor(int $paymentProcessorID): \Civi\Api4\Generic\Result {
    return PaymentProcessor::refund()
      ->setPaymentProcessorID($paymentProcessorID)
      ->setAmountToRefund(10.00)
      ->setCurrency('USD')
      ->setTransactionID('xyz123')
      ->execute();
  }

}
