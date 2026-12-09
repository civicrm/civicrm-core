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

use Civi\Api4\Activity;
use Civi\Api4\ContributionRecur;

/**
 *  Test APIv3 civicrm_contribute_recur* functions
 *
 * @package CiviCRM_APIv3
 * @subpackage API_Contribution
 * @group headless
 */
class api_v3_ContributionRecurTest extends CiviUnitTestCase {
  protected $_apiversion = 4;
  protected array $params;

  /**
   * @throws \CRM_Core_Exception
   */
  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
    $this->ids['contact'][0] = $this->individualCreate();
    $this->params = [
      'contact_id' => $this->ids['contact'][0],
      'installments' => '12',
      'frequency_interval' => '1',
      'amount' => '500.00',
      'contribution_status_id' => 1,
      'start_date' => '2012-01-01 00:00:00',
      'currency' => 'USD',
      'frequency_unit' => 'day',
    ];
  }

  /**
   * Basic get test.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetContributionRecur(): void {
    $this->createTestEntity('ContributionRecur', $this->params);
    $getParams = ['amount' => '500'];
    $result = $this->callApiV3Success('ContributionRecur', 'get', $getParams);
    $this->assertSame(1, $result['count']);
  }

  /**
   * Test creating a recurring contribution with a payment token.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateContributionRecurWithToken(): void {
    $this->createLoggedInUser();
    $token = $this->createTestEntity('PaymentToken', [
      'payment_processor_id' => $this->processorCreate(),
      'token' => 'hhh',
      'contact_id' => $this->individualCreate(),
    ]);
    $result = $this->callApiV3Success('ContributionRecur', 'create', $this->params + ['payment_token_id' => $token['id']]);
    $this->assertSame(1, $result['count']);
    $contributionRecur = ContributionRecur::get(FALSE)
      ->addWhere('id', '=', $result['id'])
      ->addSelect('payment_token_id')
      ->execute()->single();
    $this->assertSame($token['id'], $contributionRecur['payment_token_id']);
  }

  /**
   * Test expected apiv3 outputs.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetFieldsContributionRecur(): void {
    $result = $this->callApiV3Success('ContributionRecur', 'getfields', ['action' => 'create']);
    $this->assertSame(12, $result['values']['start_date']['type']);
  }

  /**
   * Test that we can cancel a contribution and add a cancel_reason via the api.
   */
  public function testContributionRecurCancel(): void {
    $contributionRecurID = $this->createTestEntity('ContributionRecur', $this->params)['id'];
    $this->callApiV3Success('ContributionRecur', 'cancel', ['id' => $contributionRecurID, 'cancel_reason' => 'just cos', 'processor_message' => 'big fail']);
    $cancelled = ContributionRecur::get(FALSE)
      ->addWhere('id', '=', $contributionRecurID)
      ->addSelect('cancel_reason', 'cancel_date', 'contribution_status_id:name')
      ->execute()->single();
    $this->assertSame('just cos', $cancelled['cancel_reason']);
    $this->assertSame('Cancelled', $cancelled['contribution_status_id:name']);
    $this->assertSame(date('Y-m-d'), date('Y-m-d', strtotime($cancelled['cancel_date'])));
    $activity = Activity::get(FALSE)
      ->addWhere('activity_type_id:name', '=', 'Cancel Recurring Contribution')
      ->addWhere('source_record_id', '=', $contributionRecurID)
      ->addSelect('subject', 'details', 'activity_date_time', 'source_contact_id', 'status_id:name')
      ->execute()->single();
    $this->assertSame('Recurring contribution cancelled', $activity['subject']);
    $this->assertSame('big fail<br/>The recurring contribution of 500.00, every 1 day has been cancelled.', $activity['details']);
    $this->assertSame(date('Y-m-d'), date('Y-m-d', strtotime($activity['activity_date_time'])));
    $this->assertSame($this->params['contact_id'], $activity['source_contact_id']);
    $this->assertSame('Completed', $activity['status_id:name']);
  }

}
