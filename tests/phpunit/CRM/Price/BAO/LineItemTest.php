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

use Civi\Api4\LineItem;
use Civi\Api4\Order;

/**
 * @group headless
 */
class CRM_Price_BAO_LineItemTest extends CiviUnitTestCase {

  use CRMTraits_Custom_CustomDataTrait;

  public function tearDown(): void {
    $this->cleanupCustomGroups();
    $this->quickCleanUpFinancialEntities();
    Civi::cache('long')->clear();
    parent::tearDown();
  }

  /**
   * A membership payment record with no matching line item should be detected.
   */
  public function testSiteHasMembershipPaymentRecordsNotReflectedInLineItems(): void {
    Civi::settings()->set('member_use_civicrm_membership_payment_table', TRUE);
    $this->assertFalse(CRM_Price_BAO_LineItem::siteHasMembershipPaymentRecordsNotReflectedInLineItems());

    $contactID = $this->individualCreate();
    $membershipID = $this->contactMembershipCreate(['contact_id' => $contactID]);
    $contributionID = $this->contributionCreate(['contact_id' => $contactID]);
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, %2)', [
      1 => [$membershipID, 'Integer'],
      2 => [$contributionID, 'Integer'],
    ]);

    Civi::cache('long')->clear();
    $this->assertTrue(CRM_Price_BAO_LineItem::siteHasMembershipPaymentRecordsNotReflectedInLineItems());

    Civi::settings()->set('member_use_civicrm_membership_payment_table', FALSE);
    Civi::cache('long')->clear();
    $this->assertFalse(CRM_Price_BAO_LineItem::siteHasMembershipPaymentRecordsNotReflectedInLineItems());
  }

  /**
   * Custom data for a line item passed to Order.create is saved.
   */
  public function testOrderCreateSavesLineItemCustomData(): void {
    $this->createTestEntity('OptionValue', [
      'option_group_id:name' => 'cg_extend_objects',
      'label' => 'Line Item',
      'value' => 'LineItem',
      'name' => 'civicrm_line_item',
      'is_active' => TRUE,
    ]);
    $this->createCustomGroupWithFieldOfType(['extends' => 'LineItem'], 'text');
    $customField = $this->getCustomFieldName('text', 4);
    $defaultPriceSet = CRM_Price_BAO_PriceSet::getDefaultPriceSet('contribution');

    $contribution = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->individualCreate(),
        'financial_type_id:name' => 'Donation',
      ])
      ->addLineItem([
        'price_field_value_id' => reset($defaultPriceSet)['priceFieldValueID'],
        'qty' => 1,
        'unit_price' => 10,
        'line_total' => 10,
        $customField => 'Some value',
      ])
      ->execute()->single();

    $lineItem = LineItem::get(FALSE)
      ->addSelect($customField)
      ->addWhere('contribution_id', '=', $contribution['id'])
      ->execute()->single();
    $this->assertSame('Some value', $lineItem[$customField]);
  }

}
