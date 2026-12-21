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

use Civi\Api4\MembershipStatus;

/**
 * Class CRM_Member_BAO_MembershipStatusTest
 * @group headless
 */
class CRM_Member_BAO_MembershipStatusTest extends CiviUnitTestCase {

  protected function tearDown(): void {
    foreach ($this->ids as $entity => $ids) {
      foreach ($ids as $id) {
        $this->callAPISuccess($entity, 'Delete', ['id' => $id]);
      }
    }
    parent::tearDown();
  }

  /**
   * Check function add()
   */
  public function testAdd(): void {
    $params = [
      'name' => 'added',
      'is_active' => 1,
    ];

    $this->ids['MembershipStatus'][0] = $this->callAPISuccess('MembershipStatus', 'create', $params)['id'];

    $result = $this->assertDBNotNull('CRM_Member_BAO_MembershipStatus', $this->ids['MembershipStatus'][0],
      'name', 'id',
      'Database check on updated membership status record.'
    );
    $this->assertSame('added', $result, 'Verify membership status is_active.');
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testExpiredDisabled(): void {
    $this->callAPISuccess('MembershipStatus', 'get', [
      'name' => 'Expired',
      'api.MembershipStatus.create' => ['label' => 'Expiiiired'],
    ]);

    // Calling it 'Expiiiired' is OK.
    $this->callApiV3Success('Job', 'process_membership', []);

    $this->callAPISuccess('MembershipStatus', 'get', [
      'name' => 'Expired',
      'api.MembershipStatus.create' => ['is_active' => 0],
    ]);

    // Disabling 'Expired' is OK.
    $this->callApiV3Success('Job', 'process_membership', []);

    $this->callAPISuccess('MembershipStatus', 'get', [
      'name' => 'Expired',
      'api.MembershipStatus.delete' => [],
    ]);

    // Deleting 'Expired' is OK.
    $this->callApiV3Success('Job', 'process_membership', []);

    // Put things back like normal
    $this->callAPISuccess('MembershipStatus', 'create', [
      'name' => 'Expired',
      'label' => 'Expired',
      'start_event' => 'end_date',
      'start_event_adjust_unit' => 'month',
      'start_event_adjust_interval' => 1,
      'is_current_member' => 0,
      'is_admin' => 0,
      'weight' => 4,
      'is_default' => 0,
      'is_active' => 1,
      'is_reserved' => 0,
    ]);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_membership_status SET id=4 WHERE name='Expired'");

  }

  public function testGetMembershipStatusByDate(): void {
    $params = [
      'name' => uniqid('Current'),
      'is_active' => 1,
      'start_event' => 'start_date',
      'end_event' => 'end_date',
    ];

    $membershipStatus = CRM_Member_BAO_MembershipStatus::add($params);
    $toDate = date('Ymd');

    $result = CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate($toDate, $toDate, $toDate, 'now', TRUE, NULL, $params);
    $this->assertEquals($params['name'], $result['name'], 'Verify membership status record.');

    $this->callAPISuccess('MembershipStatus', 'Delete', ['id' => $membershipStatus->id]);
  }

  /**
   * A status created or deleted during the request is used by the next calculation.
   */
  public function testGetMembershipStatusByDateAfterStatusChanges(): void {
    $startDate = date('Y-m-d', strtotime('-6 months'));
    $endDate = date('Y-m-d', strtotime('+6 months'));
    $joinDate = date('Y-m-d', strtotime('-2 years'));
    $this->assertSame('Current', CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate($startDate, $endDate, $joinDate)['name']);

    $this->createTestEntity('MembershipStatus', [
      'name' => 'Before_Current',
      'start_event' => 'start_date',
      'end_event' => 'end_date',
      'weight' => 0,
      'is_active' => TRUE,
    ], 'before_current');
    $this->assertSame('Before_Current', CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate($startDate, $endDate, $joinDate)['name']);

    MembershipStatus::delete(FALSE)->addWhere('id', '=', $this->ids['MembershipStatus']['before_current'])->execute();
    unset($this->ids['MembershipStatus']['before_current']);
    $this->assertSame('Current', CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate($startDate, $endDate, $joinDate)['name']);
  }

  /**
   * Test getMembershipStatusByDate more
   *
   * @dataProvider statusByDateProvider
   *
   * @param array $input
   * @param array $expected
   */
  public function testGetMembershipStatusByDateMore($input, $expected) {
    // Sanity check we have something close to the stock install.
    $this->assertSame(7, $this->callAPISuccess('MembershipStatus', 'getcount'));
    // The data provider runs before the statuses exist, so it gives the name; look up the id.
    $expected['id'] = (string) $this->getMembershipStatusID($expected['name']);

    $this->assertEquals(
      $expected,
      CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate(
        $input['startDate'],
        $input['endDate'],
        $input['joinDate'],
        $input['statusDate']
      )
    );
  }

  /**
   * Data provider for testGetMembershipStatusByDateMore
   * @return array
   */
  public static function statusByDateProvider():array {
    return [
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-03-01',
        ],
        [
          'name' => 'New',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-04-29',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-05-01',
        ],
        [
          'name' => 'Grace',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-06-01',
        ],
        [
          'name' => 'Expired',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2019-01-01',
          'statusDate' => '2020-03-01',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2019-01-01',
          'statusDate' => '2020-04-29',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2019-01-01',
          'statusDate' => '2020-05-01',
        ],
        [
          'name' => 'Grace',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2020-04-30',
          'joinDate' => '2019-01-01',
          'statusDate' => '2020-06-01',
        ],
        [
          'name' => 'Expired',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-03-01',
        ],
        [
          'name' => 'New',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-04-29',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-12-30',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2021-01-01',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2021-01-31',
        ],
        [
          'name' => 'Current',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2021-02-21',
        ],
        [
          'name' => 'Grace',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '2021-01-31',
          'joinDate' => '2020-01-01',
          'statusDate' => '2021-03-21',
        ],
        [
          'name' => 'Expired',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-03-01',
        ],
        [
          'name' => 'New',
        ],
      ],
      [
        [
          'startDate' => '2020-02-01',
          'endDate' => '',
          'joinDate' => '2020-01-01',
          'statusDate' => '2020-06-01',
        ],
        [
          'name' => 'Current',
        ],
      ],
    ];
  }

  public function testgetMembershipStatusCurrent(): void {
    $params = [
      'name' => uniqid('Current'),
      'is_active' => 1,
      'is_current_member' => 1,
    ];

    $membershipStatus = CRM_Member_BAO_MembershipStatus::add($params);
    $result = CRM_Member_BAO_MembershipStatus::getMembershipStatusCurrent();

    $this->assertFalse(empty($result), 'Verify membership status records is_current_member.');

    $this->callAPISuccess('MembershipStatus', 'Delete', ['id' => $membershipStatus->id]);
  }

}
