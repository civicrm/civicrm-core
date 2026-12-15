<?php

namespace Civi\Contribute;

use Civi\Api4\Job;
use Civi\Api4\Managed;
use Civi\Api4\PaymentprocessorWebhook;
use Civi\Test;
use Civi\Test\Api4TestTrait;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use PHPUnit\Framework\TestCase;

/**
 * Test the PaymentprocessorWebhook.process action run by the scheduled job.
 *
 * @group headless
 */
class PaymentprocessorWebhookProcessTest extends TestCase implements HeadlessInterface, TransactionalInterface {

  use Api4TestTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    return Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function testExceptionMarksEventErrorAndBatchContinues(): void {
    $processorID = $this->createProcessor('Payment_WebhookStubForProcessTest');
    $throwing = $this->queueEvent($processorID, 'throw');
    $succeeding = $this->queueEvent($processorID, 'succeed');

    $result = PaymentprocessorWebhook::process(FALSE)->setDeleteOld(NULL)->execute();

    $this->assertSame(1, $result['errors']);
    $this->assertSame(1, $result['successes']);
    $throwingRow = $this->getEvent($throwing);
    $this->assertSame('error', $throwingRow['status']);
    $this->assertStringContainsString('Stub processor failure', $throwingRow['message']);
    $this->assertNotNull($throwingRow['processed_date']);
    $this->assertSame('success', $this->getEvent($succeeding)['status']);
  }

  public function testUnloadableProcessorMarksEventError(): void {
    $processorID = $this->createProcessor('Payment_NoSuchClassForProcessTest');
    $eventID = $this->queueEvent($processorID, 'succeed');

    $result = PaymentprocessorWebhook::process(FALSE)->setDeleteOld(NULL)->execute();

    $this->assertSame(1, $result['errors']);
    $row = $this->getEvent($eventID);
    $this->assertSame('error', $row['status']);
    $this->assertNotNull($row['processed_date']);
  }

  public function testDeleteOldRemovesOrphanedEvents(): void {
    $processorID = $this->createProcessor('Payment_WebhookStubForProcessTest');
    $oldOrphan = $this->queueEvent($processorID, 'succeed', '-4 month');
    $recentOrphan = $this->queueEvent($processorID, 'succeed');
    // Deleting a processor sets its events' payment_processor_id to NULL.
    \CRM_Core_DAO::executeQuery('UPDATE civicrm_paymentprocessor_webhook SET payment_processor_id = NULL WHERE id IN (%1, %2)', [
      1 => [$oldOrphan, 'Positive'],
      2 => [$recentOrphan, 'Positive'],
    ]);

    $result = PaymentprocessorWebhook::process(FALSE)->setDeleteOld('-3 month')->execute();

    $this->assertSame(1, $result['deleted']);
    $this->assertNull($this->getEvent($oldOrphan));
    $this->assertNotNull($this->getEvent($recentOrphan));
  }

  public function testJobTakesOverMjwsharedManagedRecord(): void {
    $jobID = Job::get(FALSE)
      ->addWhere('api_entity', '=', 'PaymentprocessorWebhook')
      ->addWhere('api_action', '=', 'process')
      ->execute()->single()['id'];
    // Recreate the state of a site where mjwshared declared the job.
    Managed::delete(FALSE)
      ->addWhere('entity_type', '=', 'Job')
      ->addWhere('entity_id', '=', $jobID)
      ->execute();
    Managed::create(FALSE)
      ->addValue('module', 'mjwshared')
      ->addValue('name', 'ProcessPaymentProcessorWebhooks')
      ->addValue('entity_type', 'Job')
      ->addValue('entity_id', $jobID)
      ->addValue('cleanup', 'always')
      ->execute();

    \CRM_Core_ManagedEntities::singleton()->reconcile();

    $managed = Managed::get(FALSE)
      ->addSelect('module', 'name')
      ->addWhere('entity_type', '=', 'Job')
      ->addWhere('entity_id', '=', $jobID)
      ->execute();
    $this->assertSame([['civi_contribute', 'Process PaymentProcessor Webhooks']], array_map(fn($m) => [$m['module'], $m['name']], (array) $managed));
  }

  private function createProcessor(string $className): int {
    $typeID = $this->createTestRecord('PaymentProcessorType', [
      'name' => $className,
      'class_name' => $className,
      'billing_mode' => 1,
    ])['id'];
    return $this->createTestRecord('PaymentProcessor', [
      'name' => $className,
      'payment_processor_type_id' => $typeID,
      'domain_id' => \CRM_Core_Config::domainID(),
      'is_test' => FALSE,
    ])['id'];
  }

  private function queueEvent(int $processorID, string $data, string $created = 'now'): int {
    $id = PaymentprocessorWebhook::create(FALSE)
      ->addValue('payment_processor_id', $processorID)
      ->addValue('event_id', uniqid('evt_'))
      ->addValue('trigger', 'test.event')
      ->addValue('data', $data)
      ->execute()->single()['id'];
    \CRM_Core_DAO::executeQuery('UPDATE civicrm_paymentprocessor_webhook SET created_date = %1 WHERE id = %2', [
      1 => [date('Y-m-d H:i:s', strtotime($created)), 'String'],
      2 => [$id, 'Positive'],
    ]);
    return $id;
  }

  private function getEvent(int $id): ?array {
    return PaymentprocessorWebhook::get(FALSE)->addWhere('id', '=', $id)->execute()->first();
  }

}

/**
 * Processor whose processWebhookEvent() throws or succeeds depending on the event's data.
 */
class WebhookStubForProcessTest extends \CRM_Core_Payment_Dummy implements \Civi\Payment\PaymentProcessorWebhookInterface {

  public function handlePaymentNotification(): void {
  }

  public function processWebhookEvent(array $webhookEvent): bool {
    if ($webhookEvent['data'] === 'throw') {
      throw new \CRM_Core_Exception('Stub processor failure');
    }
    PaymentprocessorWebhook::update(FALSE)
      ->addWhere('id', '=', $webhookEvent['id'])
      ->addValue('status', 'success')
      ->addValue('processed_date', 'now')
      ->execute();
    return TRUE;
  }

}

class_alias(WebhookStubForProcessTest::class, 'CRM_Core_Payment_WebhookStubForProcessTest');
