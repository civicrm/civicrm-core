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

use Civi\Api4\Contribution;
use Civi\Api4\LineItem;
use Civi\Api4\Membership;
use Civi\Api4\Order;
use Civi\Api4\OrderCompletionMetadata;
use Civi\Api4\Participant;
use Civi\Api4\Payment;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;
use Civi\Test\EventTestTrait;

/**
 * Class CRM_Financial_BAO_OrderTest
 *
 * @group headless
 */
class CRM_Financial_BAO_OrderTest extends CiviUnitTestCase {
  use EventTestTrait;

  protected $_apiversion = 4;

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderParticipantAndDonation(): void {
    $this->eventCreatePaid();
    $this->individualCreate();
    Order::create()
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'entity_table' => 'civicrm_participant',
        'entity_id.event_id' => $this->getEventID(),
        'entity_id.contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Campaign Contribution',
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      ])
      ->execute();
    $contribution = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual_0'])
      ->execute()->single();
    $this->assertSame(50.0, $contribution['total_amount']);
    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('civicrm_participant', $lineItem['entity_table']);
    $participant = Participant::get()
      ->addWhere('id', '=', $lineItem['entity_id'])
      ->execute()->single();
    $this->assertEquals($this->ids['Contact']['individual_0'], $participant['contact_id']);
    $this->assertSame(50.0, $participant['fee_amount']);
    $this->assertEquals(['Student early bird'], $participant['fee_level']);
  }

  /**
   * A $0 order has nothing to pay, so the contribution should be Completed
   * rather than left Pending.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderForFreeLineItemCompletesContribution(): void {
    $this->eventCreatePaid();
    $this->individualCreate();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'entity_table' => 'civicrm_participant',
        'entity_id.event_id' => $this->getEventID(),
        'entity_id.contact_id' => $this->ids['Contact']['individual_0'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_free'],
      ])
      ->execute()->single();
    $this->assertSame(0.0, $contribution['total_amount']);
    $contribution = Contribution::get(FALSE)
      ->addSelect('contribution_status_id:name')
      ->addWhere('id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('Completed', $contribution['contribution_status_id:name']);
  }

  /**
   * Test that several line items tagged with the same 'identifier' create
   * one Participant, not one per line (dev/core#6773).
   *
   * The entity-creation fields (entity_id.*) are deliberately on the
   * *second* line - this proves the grouping does not depend on them being
   * on a particular line. That same line also declares entity_table, since
   * it's the one providing the entity_id/entity_id.* details.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderParticipantWithMultipleLineItems(): void {
    $this->eventCreatePaid();
    $this->individualCreate();
    Order::create()
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'identifier' => 'participant_1',
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      ])
      ->addLineItem([
        'identifier' => 'participant_1',
        'entity_table' => 'civicrm_participant',
        'entity_id.event_id' => $this->getEventID(),
        'entity_id.contact_id' => $this->ids['Contact']['individual_0'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student'],
      ])
      ->execute();
    $contribution = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual_0'])
      ->execute()->single();
    $this->assertSame(150.0, $contribution['total_amount']);
    $lineItems = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->addOrderBy('id')
      ->execute();
    $this->assertCount(2, $lineItems);
    $this->assertEquals($lineItems[0]['entity_id'], $lineItems[1]['entity_id']);
    $this->assertSame('civicrm_participant', $lineItems[1]['entity_table']);

    $participant = Participant::get()
      ->addWhere('id', '=', $lineItems[0]['entity_id'])
      ->execute()->single();
    $this->assertEquals($this->ids['Contact']['individual_0'], $participant['contact_id']);
    $this->assertSame(150.0, $participant['fee_amount']);
    $this->assertEquals(['Student early bird', 'Student Rate'], $participant['fee_level']);
  }

  /**
   * Test that a line item tagged with an identifier can target an existing
   * entity via 'entity_id.id', rather than creating a new one (dev/core#6773).
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderLineItemForExistingParticipantByIdentifier(): void {
    $this->eventCreatePaid();
    $this->individualCreate();
    $participant = $this->createTestEntity('Participant', [
      'event_id' => $this->getEventID(),
      'contact_id' => $this->ids['Contact']['individual_0'],
    ]);
    Order::create()
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'identifier' => 'participant_1',
        'entity_table' => 'civicrm_participant',
        'entity_id.id' => $participant['id'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      ])
      ->execute();
    $lineItem = LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_participant')
      ->addWhere('entity_id', '=', $participant['id'])
      ->execute()->single();
    $this->assertSame(50.0, $lineItem['line_total']);
    // No new Participant should have been created.
    $this->assertCount(1, Participant::get(FALSE)->execute());
  }

  /**
   * Test that line items sharing an identifier must have entity_table
   * declared on (at least) one of them - it cannot be inferred from the
   * identifier alone (dev/core#6773).
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderWithIdentifierButNoEntityTableThrows(): void {
    $this->eventCreatePaid();
    $this->individualCreate();
    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage('Line items sharing an identifier must declare entity_table');
    Order::create()
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['individual_0'],
        'financial_type_id' => 1,
      ])
      ->addLineItem([
        'identifier' => 'participant_1',
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student_early'],
      ])
      ->addLineItem([
        'identifier' => 'participant_1',
        'entity_id.event_id' => $this->getEventID(),
        'entity_id.contact_id' => $this->ids['Contact']['individual_0'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['PaidEvent_student'],
      ])
      ->execute();
  }

  /**
   * Test create order api for membership
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderForMembership(): void {
    $this->setUpMembershipPriceSet();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        // Because the price field value relates to a membership type
        // the entity_id is understood to be a membership ID.
        // All provided values prefixed by entity_id will be passed to
        // the membership.create api.
        'entity_id.join_date' => '2006-01-21',
        'entity_id.start_date' => '2006-01-21',
        'entity_id.end_date' => '2006-12-21',
        'entity_id.source' => 'Payment',
      ])
      ->execute()->first();

    $lineItem = LineItem::get()
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('civicrm_membership', $lineItem['entity_table']);

    // The line item links the membership to the contribution.
    $this->assertSame(1, $lineItem['membership_num_terms']);
    $this->assertSame(100.0, $lineItem['unit_price']);
    $this->assertSame(100.0, $lineItem['line_total']);
    $this->assertSame(1.0, $lineItem['qty']);

    $membership = Membership::get()
      ->addWhere('id', '=', $lineItem['entity_id'])
      ->execute()->single();
    $this->assertSame('2006-12-21', $membership['end_date']);
  }

  /**
   * A free membership order is completed on creation, so the membership is
   * activated, and a later payment of 0 leaves the contribution Completed.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateFreeOrderForMembershipCompletesOrder(): void {
    $this->setUpMembershipPriceSet(0);
    $contribution = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        'entity_id.source' => 'Test',
      ])
      ->execute()->single();
    $this->assertSame(0.0, $contribution['total_amount']);

    $membershipID = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single()['entity_id'];
    $getContributionStatus = fn() => Contribution::get(FALSE)
      ->addSelect('contribution_status_id:name')
      ->addWhere('id', '=', $contribution['id'])
      ->execute()->single()['contribution_status_id:name'];
    $getMembershipStatus = fn() => Membership::get(FALSE)
      ->addSelect('status_id:name')
      ->addWhere('id', '=', $membershipID)
      ->execute()->single()['status_id:name'];

    $this->assertSame('Completed', $getContributionStatus());
    $this->assertSame('New', $getMembershipStatus());

    Payment::create(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', 0)
      ->execute();

    $this->assertSame('Completed', $getContributionStatus());
    $this->assertSame('New', $getMembershipStatus());
  }

  /**
   * Test create Order API for membership.
   * Specifically testing status_id:name and membership dates using Contribution.receive_date
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateOrderForMembershipWithStatus(): void {
    $this->setUpMembershipPriceSet();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        // Because the price field value relates to a membership type
        // the entity_id is understood to be a membership ID.
        // All provided values prefixed by entity_id will be passed to
        // the membership.create api.
        'entity_id.source' => 'Payment',
        'entity_id.status_id:name' => 'Pending',
      ])
      ->execute()->first();

    $lineItem = LineItem::get()
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('civicrm_membership', $lineItem['entity_table']);

    // The line item links the membership to the contribution.
    $this->assertSame(1, $lineItem['membership_num_terms']);
    $this->assertSame(100.0, $lineItem['unit_price']);
    $this->assertSame(100.0, $lineItem['line_total']);
    $this->assertSame(1.0, $lineItem['qty']);

    $membership = Membership::get()
      ->addSelect('join_date', 'start_date', 'end_date', 'status_id:name')
      ->addWhere('id', '=', $lineItem['entity_id'])
      ->execute()->single();
    $this->assertSame('2010-01-20', $membership['join_date']);
    $this->assertSame('2010-01-20', $membership['start_date']);
    $this->assertSame('2011-01-19', $membership['end_date']);
    $this->assertSame('Pending', $membership['status_id:name']);
  }

  /**
   * Test create order api for membership with recurring contribution
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateRecurringOrderForMembership(): void {
    $this->setUpMembershipPriceSet();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->setContributionRecurValues([
        'frequency_unit' => 'year',
        'is_email_receipt' => 0,
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        // Because the price field value relates to a membership type
        // the entity_id is understood to be a membership ID.
        // All provided values prefixed by entity_id will be passed to
        // the membership.create api.
        'entity_id.join_date' => '2006-01-21',
        'entity_id.start_date' => '2006-01-21',
        'entity_id.end_date' => '2006-12-21',
        'entity_id.source' => 'Payment',
      ])
      ->execute()->first();
    $this->assertNotEmpty($contribution['contribution_recur_id']);
    $contributionRecurID = $contribution['contribution_recur_id'];

    $lineItem = LineItem::get()
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('civicrm_membership', $lineItem['entity_table']);

    // The line item links the membership to the contribution.
    $this->assertSame(1, $lineItem['membership_num_terms']);
    $this->assertSame(100.0, $lineItem['unit_price']);
    $this->assertSame(100.0, $lineItem['line_total']);
    $this->assertSame(1.0, $lineItem['qty']);

    $membership = Membership::get()
      ->addWhere('id', '=', $lineItem['entity_id'])
      ->execute()->single();
    $this->assertSame('2006-12-21', $membership['end_date']);
    $this->assertEquals($contributionRecurID, $membership['contribution_recur_id']);

    $contributionRecur = \Civi\Api4\ContributionRecur::get()
      ->addWhere('id', '=', $contributionRecurID)
      ->execute()->single();
    $this->assertEquals($contribution['contact_id'], $contributionRecur['contact_id']);
    $this->assertEquals($contribution['total_amount'], $contributionRecur['amount']);
    $this->assertEquals($contribution['currency'], $contributionRecur['currency']);
    $this->assertSame('year', $contributionRecur['frequency_unit']);
    $this->assertSame(1, $contributionRecur['frequency_interval']);
    $this->assertEquals($contribution['financial_type_id'], $contributionRecur['financial_type_id']);
    $this->assertFalse($contributionRecur['is_email_receipt']);
  }

  /**
   * OrderCompletionMetadata can be attached via the Order api at two levels:
   * against a contribution alone (eg. receipt/email overrides), via
   * Order::create()->setOrderCompletionMetadata(), or against a specific
   * line item (eg. an explicit end date for the membership it represents,
   * overriding whatever CiviCRM would otherwise calculate), via that line
   * item's own 'order_completion_metadata' key.
   *
   * On payment completion, Civi\Membership\OrderCompleteSubscriber reads a
   * line item's metadata 'entity' bag and merges it into the membership
   * update params, so an explicit end_date wins over the calculated one.
   * CRM_Contribute_BAO_Contribution::completeOrder() reads the
   * contribution-level metadata's 'email' bag for the receipt's
   * userMessageText, same as the 'receipt_text' param already supported by
   * Contribution.sendconfirmation.
   *
   * @throws \CRM_Core_Exception
   */
  public function testOrderCompletionMetadata(): void {
    $this->setUpMembershipPriceSet();
    $endDate = '2027-01-01';

    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Member Dues',
      ])
      ->setOrderCompletionMetadata(['email' => ['userMessageText' => 'Thanks for renewing!']])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        'entity_id.source' => 'Test',
        'order_completion_metadata' => ['entity' => ['end_date' => $endDate]],
      ])
      ->execute()->single();

    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();

    $contributionLevelMetadata = OrderCompletionMetadata::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->addWhere('line_item_id', 'IS NULL')
      ->execute()->single();
    $this->assertEquals(['email' => ['userMessageText' => 'Thanks for renewing!']], $contributionLevelMetadata['metadata']);

    $lineItemLevelMetadata = OrderCompletionMetadata::get(FALSE)
      ->addWhere('line_item_id', '=', $lineItem['id'])
      ->execute()->single();
    $this->assertEquals(['entity' => ['end_date' => $endDate]], $lineItemLevelMetadata['metadata']);

    $mailUtil = new CiviMailUtils($this, TRUE);
    Payment::create(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', $contribution['total_amount'])
      ->execute();

    // OrderCompleteSubscriber applied the metadata's
    // end_date on payment completion, rather than calculating one.
    $membership = Membership::get(FALSE)
      ->addWhere('id', '=', $lineItem['entity_id'])
      ->addSelect('end_date')
      ->execute()->single();
    $this->assertEquals($endDate, $membership['end_date']);

    // CRM_Contribute_BAO_Contribution::completeOrder() should have picked
    // up the contribution-level metadata's userMessageText for the receipt.
    $mailUtil->checkMailLog(['Thanks for renewing!']);

    // Both rows are consumed on completion (entity by OrderCompleteSubscriber,
    // email by Contribution::completeOrder()) and should not linger.
    $this->assertCount(0, OrderCompletionMetadata::get(FALSE)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute());
  }

  /**
   * Completing a membership order clears the status override end date.
   */
  public function testCompleteOrderLeavesNoStatusOverrideEndDate(): void {
    $this->setUpMembershipPriceSet();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        'entity_id.source' => 'Test',
      ])
      ->execute()->single();

    Payment::create(FALSE)
      ->addValue('contribution_id', $contribution['id'])
      ->addValue('total_amount', $contribution['total_amount'])
      ->execute();

    $membership = Membership::get(FALSE)
      ->addJoin('LineItem AS line_item', 'INNER', ['line_item.entity_id', '=', 'id'], ['line_item.entity_table', '=', '"civicrm_membership"'])
      ->addWhere('line_item.contribution_id', '=', $contribution['id'])
      ->addSelect('status_id:name', 'is_override', 'status_override_end_date')
      ->execute()->single();
    $this->assertSame('New', $membership['status_id:name']);
    $this->assertFalse($membership['is_override']);
    $this->assertNull($membership['status_override_end_date']);
  }

  /**
   * OrderCompletionMetadataValidateSubscriber should reject any key we
   * don't have a consumer for, at both the top level and within a known
   * bag, so we don't go live able to silently accumulate data no upgrade
   * script or reader knows how to handle.
   *
   * @throws \CRM_Core_Exception
   */
  public function testOrderCompletionMetadataRejectsUnknownKeys(): void {
    $this->setUpMembershipPriceSet();
    $contactID = $this->individualCreate();

    try {
      Order::create()
        ->setContributionValues([
          'contact_id' => $contactID,
          'financial_type_id:name' => 'Member Dues',
        ])
        ->setOrderCompletionMetadata(['banana' => ['userMessageText' => 'Thanks for renewing!']])
        ->addLineItem(['price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'], 'entity_id.source' => 'Test'])
        ->execute();
      $this->fail('Expected an exception for an unrecognised top-level metadata key.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString("Unrecognised OrderCompletionMetadata key 'banana'", $e->getMessage());
    }

    try {
      Order::create()
        ->setContributionValues([
          'contact_id' => $contactID,
          'financial_type_id:name' => 'Member Dues',
        ])
        ->addLineItem([
          'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
          'entity_id.source' => 'Test',
          'order_completion_metadata' => ['entity' => ['favourite_colour' => 'blue']],
        ])
        ->execute();
      $this->fail('Expected an exception for an unrecognised metadata sub-key.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString("Unrecognised OrderCompletionMetadata['entity'] key(s): favourite_colour", $e->getMessage());
    }
  }

  /**
   * The 'currency' and 'is_test' params should be copied across between
   * Contribution & ContributionRecur when only one side provides them.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateRecurringOrderSharesCurrencyAndIsTestValues(): void {
    $this->setUpMembershipPriceSet();
    $contactID = $this->individualCreate();

    // Provided on the Contribution only -> should be copied to the ContributionRecur.
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $contactID,
        'financial_type_id:name' => 'Member Dues',
        'currency' => 'NZD',
        'is_test' => 1,
      ])
      ->setContributionRecurValues(['frequency_unit' => 'year'])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        'entity_id.join_date' => '2006-01-21',
        'entity_id.start_date' => '2006-01-21',
        'entity_id.end_date' => '2006-12-21',
        'entity_id.source' => 'Payment',
      ])
      ->execute()->first();
    $contributionRecur = \Civi\Api4\ContributionRecur::get(FALSE)
      ->addWhere('id', '=', $contribution['contribution_recur_id'])
      ->execute()->single();
    $this->assertEquals('NZD', $contributionRecur['currency']);
    $this->assertEquals(1, $contributionRecur['is_test']);

    // Provided on the ContributionRecur only -> should be copied to the Contribution.
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $contactID,
        'financial_type_id:name' => 'Member Dues',
      ])
      ->setContributionRecurValues([
        'frequency_unit' => 'year',
        'currency' => 'EUR',
        'is_test' => 1,
      ])
      ->addLineItem([
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
        'entity_id.join_date' => '2007-01-21',
        'entity_id.start_date' => '2007-01-21',
        'entity_id.end_date' => '2007-12-21',
        'entity_id.source' => 'Payment',
      ])
      ->execute()->first();
    $this->assertEquals('EUR', $contribution['currency']);
    $this->assertEquals(1, $contribution['is_test']);
  }

  /**
   * A Contribution and its ContributionRecur have to agree on the shared values,
   * so conflicting values are rejected rather than one side silently winning.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateRecurringOrderRejectsConflictingSharedValues(): void {
    $this->setUpMembershipPriceSet();
    $contactID = $this->individualCreate();
    $conflicts = [
      'currency' => ['NZD', 'EUR'],
      'is_test' => [0, 1],
    ];
    foreach ($conflicts as $field => [$contributionValue, $recurValue]) {
      try {
        Order::create()
          ->setContributionValues([
            'contact_id' => $contactID,
            'financial_type_id:name' => 'Member Dues',
            $field => $contributionValue,
          ])
          ->setContributionRecurValues([
            'frequency_unit' => 'year',
            $field => $recurValue,
          ])
          ->addLineItem([
            'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
            'entity_id.join_date' => '2006-01-21',
            'entity_id.start_date' => '2006-01-21',
            'entity_id.end_date' => '2006-12-21',
            'entity_id.source' => 'Payment',
          ])
          ->execute();
        $this->fail("Expected an exception for conflicting '$field' values.");
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString("'$field' must match between the Contribution and the ContributionRecur", $e->getMessage());
      }
    }
  }

  /**
   * Test creating an order containing items from 2 price sets plus an ad hoc amount.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreateMixedPriceSetOrder(): void {
    $this->setUpMembershipPriceSet();
    $this->setUpGenericPriceSet();

    Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem([
        // As this price field value has a membership type ID attached
        // a membership will be created in response to this.
        // All other values will be loaded from the price field value,
        // with the contact_id defaulting to that of the contribution (above).
        'price_field_value_id' => $this->ids['PriceFieldValue']['membership_first'],
      ])
      ->addLineItem([
        // The amount, financial type will come from the price field value record.
        // Note this price field value is not in the same price set as the above one.
        'price_field_value_id' => $this->ids['PriceFieldValue']['hundred'],
      ])
      ->addLineItem([
        // This will assume the order financial type & quantity = 1,
        // The price field value will be that of the default line item
        // (generally ID = 1) which is the 'generic' one.
        // Note that it is not part of either the above price sets.
        'line_total' => 500,
        'description' => 'Some extra dosh',
      ])
      ->execute()->first();
    $contribution = Contribution::get(FALSE)
      ->addWhere('contact_id', '=', $this->ids['Contact']['individual_0'])
      ->execute()->single();
    $this->assertSame(700.0, $contribution['total_amount']);
    $lineItem = (array) LineItem::get()
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->addSelect('*', 'price_field_value_id.*', 'price_field_id.*')
      ->addOrderBy('id')
      ->execute();
    $this->assertCount(3, $lineItem);
    $firstItem = array_pop($lineItem);
    $secondItem = array_pop($lineItem);
    $thirdItem = array_pop($lineItem);
    $this->assertEquals($this->getDefaultPriceSetID(), $firstItem['price_field_id.price_set_id']);
    $this->assertEquals($this->ids['PriceSet']['generic'], $secondItem['price_field_id.price_set_id']);
    $this->assertEquals($this->ids['PriceSet']['membership'], $thirdItem['price_field_id.price_set_id']);
  }

  /**
   * Test the line item title of an existing contribution includes the price field value description.
   *
   * @throws \CRM_Core_Exception
   */
  public function testLineItemTitleIncludesPriceFieldValueDescription(): void {
    $this->setUpGenericPriceSet();
    PriceFieldValue::update(FALSE)
      ->addWhere('id', '=', $this->ids['PriceFieldValue']['hundred'])
      ->addValue('description', 'Covers the first hundred')
      ->execute();
    $contribution = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem(['price_field_value_id' => $this->ids['PriceFieldValue']['hundred']])
      ->execute()->single();

    $order = new CRM_Financial_BAO_Order();
    $order->setExistingContributionID($contribution['id']);
    $lineItems = $order->getLineItems();
    $this->assertCount(1, $lineItems);
    $this->assertSame('generic_price_set - Hundred Covers the first hundred', reset($lineItems)['title']);
  }

  public function setUpGenericPriceSet(): void {
    $this->createTestEntity('PriceSet', [
      'name' => 'generic_price_set',
      'title' => 'generic price set',
      'is_quick_config' => TRUE,
      'extends:name' => ['CiviContribute'],
    ], 'generic')['id'];

    $this->createTestEntity('PriceField', [
      'price_set_id:name' => 'generic_price_set',
      'name' => 'generic_price_set',
      'label' => 'generic_price_set',
      'html_type' => 'Radio',
    ], 'generic');
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id.name' => 'generic_price_set',
      'name' => 'hundred',
      'label' => 'Hundred',
      'amount' => 100,
      'financial_type_id:name' => 'Donation',
    ], 'hundred');
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id.name' => 'generic_price_set',
      'name' => 'Thousand',
      'label' => 'Thousand',
      'amount' => 1000,
      'financial_type_id:name' => 'Donation',
    ], 'thousand');
  }

  public function testCreateOrderWithInclusiveLineItem(): void {
    $order = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem(['line_total_inclusive' => 500])->execute()->single();
    $this->assertSame(500.0, $order['total_amount']);
    $this->assertSame(0.0, $order['tax_amount']);
    $this->addTaxAccountToFinancialType($order['financial_type_id']);
    $contribution = Contribution::create()
      ->setValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
        'total_amount' => 500,
      ])->execute()->single();
    $order = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Member Dues',
      ])
      ->addLineItem(['line_total_inclusive' => 500])->execute()->single();
    $this->assertSame(500.0, $order['total_amount']);
    $this->assertSame(45.45, round($order['tax_amount'], 2));
    // There is some long-standing messiness with rounding, that is believed to require
    // a schema change. However, it seems reasonable to expect that this
    // should calculate the same as just passing in total_amount to the contribution
    // at this stage - not the post test listener checks the line item totals against this.
    $this->assertEquals($contribution['total_amount'], $order['total_amount']);
    $this->assertEquals(round($contribution['tax_amount'], 6), round($order['tax_amount'], 6));
  }

  /**
   * Test that a line item keeps its quantity when line_total_inclusive is passed with it.
   *
   * The event registration forms pass their calculated line items, which include
   * line_total_inclusive, to Order::create(). Three tickets at 20.00 must be saved
   * as 3 x 20.00, not 1 x 60.00.
   *
   * @dataProvider getBooleanDataProvider
   *
   * @param bool $isTaxed
   */
  public function testCreateOrderKeepsQuantityWithInclusiveLineTotal(bool $isTaxed): void {
    if ($isTaxed) {
      $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Event Fee'));
    }
    $this->createTestEntity('PriceSet', [
      'name' => 'quantity_price_set',
      'title' => 'Quantity price set',
      'extends:name' => ['CiviEvent'],
      'financial_type_id:name' => 'Event Fee',
    ], 'quantity');
    $this->createTestEntity('PriceField', [
      'price_set_id:name' => 'quantity_price_set',
      'name' => 'tickets',
      'label' => 'Tickets',
      'html_type' => 'Text',
      'is_enter_qty' => TRUE,
    ], 'tickets');
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id.name' => 'tickets',
      'name' => 'tickets',
      'label' => 'Tickets',
      'amount' => 20,
      'financial_type_id:name' => 'Event Fee',
    ], 'tickets');
    $taxAmount = $isTaxed ? 6.0 : 0.0;
    $order = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Event Fee',
      ])
      ->addLineItem([
        'price_field_id' => $this->ids['PriceField']['tickets'],
        'price_field_value_id' => $this->ids['PriceFieldValue']['tickets'],
        'qty' => 3,
        'unit_price' => 20.0,
        'line_total' => 60.0,
        'tax_amount' => $taxAmount,
        'line_total_inclusive' => 60.0 + $taxAmount,
      ])->execute()->single();
    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $order['id'])
      ->execute()->single();
    $this->assertSame(3.0, $lineItem['qty']);
    $this->assertSame(20.0, $lineItem['unit_price']);
    $this->assertSame(60.0, $lineItem['line_total']);
    $this->assertSame($taxAmount, $lineItem['tax_amount']);
    $this->assertSame(60.0 + $taxAmount, $order['total_amount']);
  }

  /**
   * Updating a contribution must not alter the tax amounts of its line items.
   *
   * 15.00 including 19% tax is 12.61 + 2.39. Recalculating the tax from the
   * rounded line total would give 19% of 12.61 = 2.3959, which is stored as
   * 2.40, so the line items would add up to 15.01 instead of 15.00.
   */
  public function testUpdateContributionKeepsLineItemTaxAmount(): void {
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Donation'), ['tax_rate' => 19]);
    $order = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem(['line_total_inclusive' => 15])->execute()->single();
    $this->assertSame(15.0, $order['total_amount']);
    $this->assertSame(2.39, $order['tax_amount']);
    $this->assertLineItemAmounts($order['id'], 12.61, 2.39);

    Contribution::update(FALSE)
      ->addWhere('id', '=', $order['id'])
      ->addValue('source', 'updated')
      ->execute();
    $this->assertLineItemAmounts($order['id'], 12.61, 2.39);

    $this->callAPISuccess('Contribution', 'create', [
      'id' => $order['id'],
      'source' => 'updated again',
    ]);
    $this->assertLineItemAmounts($order['id'], 12.61, 2.39);
  }

  /**
   * Changing the total amount of a contribution must recalculate the tax.
   *
   * The stored tax amount of the line item must only be kept as long as the
   * amount stays the same.
   *
   * 20.00 including 19% tax is 16.81 + 3.19, 30.00 is 25.21 + 4.79.
   */
  public function testUpdateContributionTotalAmountRecalculatesLineItemTaxAmount(): void {
    $this->addTaxAccountToFinancialType($this->getFinancialTypeID('Donation'), ['tax_rate' => 19]);
    $order = Order::create()
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'receive_date' => '2010-01-20',
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem(['line_total_inclusive' => 15])->execute()->single();
    $this->assertLineItemAmounts($order['id'], 12.61, 2.39);

    Contribution::update(FALSE)
      ->addWhere('id', '=', $order['id'])
      ->addValue('total_amount', 20)
      ->execute();
    $this->assertLineItemAmounts($order['id'], 16.81, 3.19);
    $this->assertContributionAmounts($order['id'], 20, 3.19);

    $this->callAPISuccess('Contribution', 'create', [
      'id' => $order['id'],
      'total_amount' => 30,
    ]);
    $this->assertLineItemAmounts($order['id'], 25.21, 4.79);
    $this->assertContributionAmounts($order['id'], 30, 4.79);
  }

  /**
   * Assert the stored total and tax amount of a contribution.
   *
   * @param int $contributionID
   * @param float $totalAmount
   * @param float $taxAmount
   */
  private function assertContributionAmounts(int $contributionID, float $totalAmount, float $taxAmount): void {
    $contribution = Contribution::get(FALSE)
      ->addWhere('id', '=', $contributionID)
      ->addSelect('total_amount', 'tax_amount')
      ->execute()->single();
    $this->assertEquals($totalAmount, $contribution['total_amount']);
    $this->assertEquals($taxAmount, $contribution['tax_amount']);
  }

  /**
   * Assert the stored amounts of the single line item of a contribution.
   *
   * @param int $contributionID
   * @param float $lineTotal
   * @param float $taxAmount
   */
  private function assertLineItemAmounts(int $contributionID, float $lineTotal, float $taxAmount): void {
    $lineItem = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->execute()->single();
    $this->assertEquals($lineTotal, $lineItem['line_total']);
    $this->assertEquals($taxAmount, $lineItem['tax_amount']);
  }

  /**
   *
   */
  public function setUpMembershipPriceSet(float $amount = 100): void {
    $this->membershipTypeCreate(['title' => 'First'], 'first');
    $this->membershipTypeCreate(['title' => 'Second'], 'second');
    $this->createTestEntity('PriceSet', [
      'name' => 'price_set',
      'title' => 'membership price set',
      'is_quick_config' => TRUE,
      'extends:name' => ['CiviContribute'],
    ], 'membership')['id'];

    $this->createTestEntity('PriceField', [
      'price_set_id:name' => 'price_set',
      'name' => 'membership_first',
      'label' => 'Membership First',
      'html_type' => 'Radio',
    ], 'membership_first');
    $this->createTestEntity('PriceFieldValue', [
      'price_field_id.name' => 'membership_first',
      'name' => 'membership_first',
      'label' => 'Membership Type',
      'amount' => $amount,
      'financial_type_id:name' => 'Member Dues',
      'membership_type_id.name' => 'First',
    ], 'membership_first');
  }

  /**
   * @return int
   * @throws \CRM_Core_Exception
   */
  public function getDefaultPriceSetID(): int {
    return PriceSet::get(FALSE)
      ->addWhere('name', '=', 'default_contribution_amount')
      ->execute()
      ->first()['id'];
  }

}
