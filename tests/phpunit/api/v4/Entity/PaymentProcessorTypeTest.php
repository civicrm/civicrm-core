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
use Civi\Api4\PaymentProcessorType;

/**
 * @group headless
 */
class PaymentProcessorTypeTest extends \CiviUnitTestCase {

  private const TYPE_NAMES = ['api_test_type_fixture', 'api_test_type_no_perm', 'api_test_type_with_perm'];

  public function tearDown(): void {
    PaymentProcessorType::delete(FALSE)
      ->addWhere('name', 'IN', self::TYPE_NAMES)
      ->execute();
    parent::tearDown();
  }

  /**
   * Test CRUD permissions on PaymentProcessorType.
   *
   * Get works with 'administer CiviCRM' or 'administer payment processors'.
   * All write actions require 'administer payment processors'.
   */
  public function testCrudPermissions(): void {
    $typeID = PaymentProcessorType::create(FALSE)
      ->setValues($this->getTypeValues('api_test_type_fixture'))
      ->execute()
      ->single()['id'];

    $this->setPermissions(['administer CiviCRM']);

    // Get works with only 'administer CiviCRM'
    $fetched = PaymentProcessorType::get()
      ->addWhere('id', '=', $typeID)
      ->execute()
      ->single();
    $this->assertSame($typeID, $fetched['id']);

    try {
      PaymentProcessorType::create()
        ->setValues($this->getTypeValues('api_test_type_no_perm'))
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessorType::create', $e->getMessage());
    }

    try {
      PaymentProcessorType::update()
        ->addWhere('id', '=', $typeID)
        ->addValue('title', 'Test Type No Perm')
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessorType::update', $e->getMessage());
    }

    try {
      PaymentProcessorType::delete()
        ->addWhere('id', '=', $typeID)
        ->execute();
      $this->fail('Expected UnauthorizedException without administer payment processors permission');
    }
    catch (UnauthorizedException $e) {
      $this->assertStringContainsString('PaymentProcessorType::delete', $e->getMessage());
    }

    // 'administer payment processors' stands alone (implies 'access CiviCRM').
    $this->setPermissions(['administer payment processors']);

    $fetched = PaymentProcessorType::get()
      ->addWhere('id', '=', $typeID)
      ->execute()
      ->single();
    $this->assertSame($typeID, $fetched['id']);

    $created = PaymentProcessorType::create()
      ->setValues($this->getTypeValues('api_test_type_with_perm'))
      ->execute()
      ->single();
    $this->assertNotEmpty($created['id']);

    $updated = PaymentProcessorType::update()
      ->addWhere('id', '=', $created['id'])
      ->addValue('title', 'Updated Type Title')
      ->execute()
      ->single();
    $this->assertSame('Updated Type Title', $updated['title']);

    $deleted = PaymentProcessorType::delete()
      ->addWhere('id', '=', $created['id'])
      ->execute();
    $this->assertCount(1, $deleted);
  }

  private function getTypeValues(string $name): array {
    return [
      'name' => $name,
      'title' => 'API Test Type',
      'billing_mode' => 1,
      'class_name' => 'Payment_Dummy',
    ];
  }

}
