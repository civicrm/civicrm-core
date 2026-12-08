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

use Civi\Api4\Job;

/**
 * Tests for 6.23 upgrade logic.
 *
 * @group headless
 */
class CRM_Upgrade_Incremental_php_SixTwentyThreeTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  public function testRepointMjwsharedWebhookJob(): void {
    $this->createTestEntity('Job', [
      'name' => 'Process PaymentProcessor Webhooks',
      'run_frequency' => 'Always',
      'api_entity' => 'Job',
      'api_action' => 'processPaymentprocessorWebhooks',
      'parameters' => "version=4\ncheckPermissions=0\ndeleteOld=-6 month\ntimeLimit=600",
    ], 'api4');
    $this->createTestEntity('Job', [
      'name' => 'Process PaymentProcessor Webhooks (old)',
      'run_frequency' => 'Always',
      'api_entity' => 'Job',
      'api_action' => 'process_paymentprocessor_webhooks',
      'parameters' => "delete_old=0\nqueue_limit=50\nid=\nunknown=1",
    ], 'api3');
    $this->createTestEntity('Job', [
      'name' => 'Unrelated',
      'run_frequency' => 'Daily',
      'api_entity' => 'Job',
      'api_action' => 'cleanup',
      'parameters' => 'session=1',
    ], 'control');

    CRM_Upgrade_Incremental_php_SixTwentyThree::repointMjwsharedWebhookJob(NULL);

    $jobs = Job::get(FALSE)
      ->addWhere('id', 'IN', [$this->ids['Job']['api4'], $this->ids['Job']['api3'], $this->ids['Job']['control']])
      ->addSelect('api_entity', 'api_action', 'parameters')
      ->execute()->indexBy('id');
    $this->assertSame([
      'id' => $this->ids['Job']['api4'],
      'api_entity' => 'PaymentprocessorWebhook',
      'api_action' => 'process',
      'parameters' => "version=4\ncheckPermissions=0\ndeleteOld=-6 month\ntimeLimit=600",
    ], $jobs[$this->ids['Job']['api4']]);
    $this->assertSame([
      'id' => $this->ids['Job']['api3'],
      'api_entity' => 'PaymentprocessorWebhook',
      'api_action' => 'process',
      'parameters' => "version=4\ncheckPermissions=0\ndeleteOld=0\nqueueLimit=50",
    ], $jobs[$this->ids['Job']['api3']]);
    $this->assertSame([
      'id' => $this->ids['Job']['control'],
      'api_entity' => 'Job',
      'api_action' => 'cleanup',
      'parameters' => 'session=1',
    ], $jobs[$this->ids['Job']['control']]);
  }

}
