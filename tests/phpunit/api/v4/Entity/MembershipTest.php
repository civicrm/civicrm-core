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

use api\v4\Api4TestBase;
use Civi\Api4\Contact;
use Civi\Api4\Domain;
use Civi\Api4\Membership;
use Civi\Api4\MembershipType;
use Civi\Test\EntityTrait;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class MembershipTest extends Api4TestBase implements TransactionalInterface {
  use EntityTrait;

  public function testUpdateWeights(): void {
    $getValues = function($domain) {
      return MembershipType::get(FALSE)
        ->addWhere('domain_id.name', '=', $domain)
        ->addOrderBy('weight')
        ->execute()->column('weight', 'title');
    };

    // Create 2 domains. Control domain is to ensure updating one doesn't affect the other
    foreach (['controlDomain', 'experimentalDomain'] as $domain) {
      Domain::create(FALSE)
        ->addValue('name', $domain)
        ->addValue('version', \CRM_Utils_System::version())
        ->execute();
      $sampleData = [
        ['title' => 'One'],
        ['title' => 'Two'],
        ['title' => 'Three'],
        ['title' => 'Four'],
      ];
      MembershipType::save(FALSE)
        ->setRecords($sampleData)
        ->addDefault('domain_id.name', $domain)
        ->addDefault('financial_type_id:name', 'Donation')
        ->addDefault('duration_unit', 'day')
        ->addDefault('period_type', 'rolling')
        ->addDefault('member_of_contact_id', Contact::create(FALSE)
          ->addValue('organization_name', $domain)->execute()->first()['id'])
        ->execute();
      $this->assertEquals(['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4], $getValues($domain));
    }

    // Move first option to third position
    MembershipType::update(FALSE)
      ->addWhere('domain_id.name', '=', 'experimentalDomain')
      ->addWhere('title', '=', 'One')
      ->addValue('weight', 3)
      ->execute();
    // Experimental domain should be updated, control domain should not
    $this->assertEquals(['Two' => 1, 'Three' => 2, 'One' => 3, 'Four' => 4], $getValues('experimentalDomain'));
    $this->assertEquals(['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4], $getValues('controlDomain'));

  }

  /**
   * Test getting options
   */
  public function testGetOptions(): void {
    $fields = MembershipType::getFields(FALSE)
      ->setLoadOptions(['name', 'id', 'label'])
      ->execute()->indexBy('name');
    $this->assertSame('rolling', $fields['period_type']['options'][0]['name']);
    $this->assertSame('rolling', $fields['period_type']['options'][0]['id']);
    $this->assertSame('Rolling', $fields['period_type']['options'][0]['label']);
  }

  public function testGetIsMembershipNew() : void {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => 1,
      'domain_id' => 1,
      'financial_type_id:name' => 'Member Dues',
      'is_active' => 1,
      'sequential' => 1,
      'visibility' => 'Public',
    ]);
    $this->createTestEntity('Contact', ['first_name' => 'Bob', 'contact_type' => 'Individual'], 1);
    $this->createTestEntity('Contact', ['first_name' => 'Bob too', 'contact_type' => 'Individual'], 2);
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact'][1],
      'start_date' => 'now',
      'membership_type_id:name' => 'General',
      'status_id:name' => 'New',
    ], 1);
    $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact'][2],
      'start_date' => '4 months ago',
      'membership_type_id.name' => 'General',
      'status_id:name' => 'Current',
    ], 2);
    $memberships = Membership::get()->addSelect('status_id.is_new')->execute();
    $this->assertTrue($memberships[0]['status_id.is_new']);
    $this->assertFalse($memberships[1]['status_id.is_new']);
  }

  /**
   * An update that names neither status nor override keeps an overridden status.
   */
  public function testUpdateKeepsOverriddenStatus(): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2020-12-31', TRUE);

    Membership::update()->addWhere('id', '=', $membership['id'])->addValue('source', 'Changed')->execute();

    $updated = Membership::get()->addSelect('status_id:name', 'is_override')->addWhere('id', '=', $membership['id'])->execute()->single();
    $this->assertSame('Current', $updated['status_id:name']);
    $this->assertTrue($updated['is_override']);
  }

  /**
   * Saving a whole record with unchanged dates keeps a pending status.
   */
  public function testSavingUnchangedDatesKeepsPendingStatus(): void {
    $membership = $this->createGeneralMembership('Pending', date('Y-m-d'), date('Y-m-d', strtotime('+1 year -1 day')));

    Membership::save()->addRecord([
      'id' => $membership['id'],
      'join_date' => $membership['join_date'],
      'start_date' => $membership['start_date'],
      'end_date' => $membership['end_date'],
      'source' => 'Changed',
    ])->execute();

    $this->assertSame('Pending', $this->getStatusName($membership['id']));
  }

  /**
   * An update that changes a date recalculates the status.
   */
  public function testUpdateChangingEndDateRecalculatesStatus(): void {
    $membership = $this->createGeneralMembership('Current', '2020-01-01', '2020-12-31');

    Membership::update()->addWhere('id', '=', $membership['id'])->addValue('end_date', '2021-12-31')->execute();

    $this->assertSame('Expired', $this->getStatusName($membership['id']));
  }

  private function createGeneralMembership(string $status, string $startDate, string $endDate, bool $isOverride = FALSE): array {
    $this->createTestEntity('MembershipType', [
      'name' => 'General',
      'duration_unit' => 'year',
      'duration_interval' => 1,
      'period_type' => 'rolling',
      'member_of_contact_id' => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'financial_type_id:name' => 'Member Dues',
    ]);
    $this->createTestEntity('Contact', ['first_name' => 'Bob', 'contact_type' => 'Individual']);
    return $this->createTestEntity('Membership', [
      'contact_id' => $this->ids['Contact']['default'],
      'membership_type_id:name' => 'General',
      'join_date' => $startDate,
      'start_date' => $startDate,
      'end_date' => $endDate,
      'status_id:name' => $status,
      'is_override' => $isOverride,
    ]);
  }

  private function getStatusName(int $membershipID): string {
    return Membership::get()->addSelect('status_id:name')->addWhere('id', '=', $membershipID)->execute()->single()['status_id:name'];
  }

}
