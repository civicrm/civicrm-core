<?php
namespace api\v4\SearchDisplay;

// Not sure why this is needed but without it Jenkins crashed
require_once __DIR__ . '/../../../../../../../tests/phpunit/api/v4/Api4TestBase.php';

use api\v4\Api4TestBase;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Activity;
use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\ContactType;
use Civi\Api4\Email;
use Civi\Api4\SavedSearch;
use Civi\Api4\SearchDisplay;
use Civi\Api4\UFMatch;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SearchRunTest extends Api4TestBase implements TransactionalInterface {
  use \Civi\Test\ACLPermissionTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    // Civi\Test has many helpers, like install(), uninstall(), sql(), and sqlFile().
    // See: https://docs.civicrm.org/dev/en/latest/testing/phpunit/#civitest
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  /**
   * @inheritDoc
   */
  protected function setUp(): void {
    \CRM_Core_BAO_ConfigSetting::enableAllComponents();
    parent::setUp();
  }

  /**
   * @inheritDoc
   */
  public function tearDown(): void {
    \Civi\Api4\Setting::revert(FALSE)
      ->addSelect('geoProvider')
      ->execute();
    parent::tearDown();
  }

  /**
   * Test running a searchDisplay with various filters.
   */
  public function testCountContacts():void {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName],
      ['first_name' => 'Two', 'last_name' => $lastName],
      ['first_name' => 'Three', 'last_name' => $lastName],
    ];
    Contact::save(FALSE)->setRecords($sampleData)->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['COUNT(first_name) AS COUNT_first_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ],
      'display' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertSame(3, $result[0]['data']['COUNT_first_name']);
  }

  public function testRunWithFilters() {
    foreach (['Tester', 'Bot'] as $type) {
      ContactType::create(FALSE)
        ->addValue('parent_id.name', 'Individual')
        ->addValue('label', $type)
        ->addValue('name', $type)
        ->execute();
    }

    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName, 'contact_sub_type' => ['Tester', 'Bot']],
      ['first_name' => 'Two', 'last_name' => $lastName, 'contact_sub_type' => ['Tester']],
      ['first_name' => 'Three', 'last_name' => $lastName, 'contact_sub_type' => ['Bot']],
      ['first_name' => 'Four', 'middle_name' => 'None', 'last_name' => $lastName],
      ['first_name' => 'Five', 'last_name' => $lastName],
    ];
    $this->saveTestRecords('Individual', [
      'records' => $sampleData,
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'middle_name', 'last_name', 'contact_sub_type:label', 'is_deceased'],
          'where' => [
            ['do_not_email', 'IS EMPTY'],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 4,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
            [
              'key' => 'first_name',
              'label' => 'First Name',
              'type' => 'field',
            ],
            [
              'key' => 'last_name',
              'label' => 'Last Name',
              'type' => 'field',
            ],
            [
              'key' => 'contact_sub_type:label',
              'label' => 'Type',
              'type' => 'field',
            ],
            [
              'key' => 'is_deceased',
              'label' => 'Deceased',
              'type' => 'field',
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
      'filters' => ['last_name' => $lastName],
      'afform' => NULL,
    ];

    // Check row count
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(5, $count);

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    $params['filters']['first_name'] = ['One', 'Two'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertSame('One', $result[0]['data']['first_name']);
    $this->assertSame('Two', $result[1]['data']['first_name']);
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(2, $count);

    // Raw value should be boolean, view value should be string
    $this->assertFalse($result[0]['data']['is_deceased']);
    $this->assertEquals(ts('No'), $result[0]['columns'][4]['val']);

    $params['filters'] = ['last_name' => $lastName, 'id' => ['>' => $result[0]['data']['id'], '<=' => $result[1]['data']['id'] + 1]];
    $params['sort'] = [['first_name', 'ASC']];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertSame('Three', $result[0]['data']['first_name']);
    $this->assertSame('Two', $result[1]['data']['first_name']);
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(2, $count);

    $params['filters'] = ['last_name' => $lastName, 'contact_sub_type:label' => ['Tester', 'Bot']];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(3, $count);

    // Comma indicates first_name OR last_name
    $params['filters'] = ['first_name,last_name' => $lastName, 'contact_sub_type' => ['Tester']];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(2, $count);

    // Comma indicates first_name OR middle_name, matches "One" or "None"
    $params['filters'] = ['first_name,middle_name' => 'one', 'last_name' => $lastName];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(2, $count);
  }

  /**
   * A filter on a field that only a link adds to the SELECT clause must also apply to row counts.
   */
  public function testRowCountWithFilterAllowedByLink(): void {
    $contactIds = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'One', 'middle_name' => 'Linked'],
        ['first_name' => 'Two', 'middle_name' => 'Linked'],
        ['first_name' => 'Three', 'middle_name' => 'Other'],
      ],
    ])->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'row_count',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name'],
          'where' => [['id', 'IN', $contactIds]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First Name',
              'type' => 'field',
              // middle_name is only in the SELECT clause because of this link
              'link' => ['path' => 'civicrm/test?middle=[middle_name]'],
            ],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    $this->assertCount(3, civicrm_api4('SearchDisplay', 'run', $params));

    $params['filters'] = ['middle_name' => 'Linked'];
    $this->assertCount(2, civicrm_api4('SearchDisplay', 'run', $params));
    $params['return'] = 'page:1';
    $this->assertCount(2, civicrm_api4('SearchDisplay', 'run', $params));
  }

  public function testDefaultDisplayLinks(): void {
    $group1 = $this->createTestRecord('Group', ['title' => uniqid('a')])['id'];
    $group2 = $this->createTestRecord('Group', ['title' => uniqid('b')])['id'];
    $contact1 = $this->createTestRecord('Individual', ['last_name' => 'b', 'first_name' => 'b'])['id'];
    $contact2 = $this->createTestRecord('Individual', ['last_name' => 'a', 'first_name' => 'a'])['id'];
    // Add both contacts to group2
    $this->saveTestRecords('GroupContact', [
      'records' => [
        ['contact_id' => $contact1, 'group_id' => $group2],
        ['contact_id' => $contact2, 'group_id' => $group2],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Group',
        'api_params' => [
          'version' => 4,
          'select' => [
            'title',
            'Group_GroupContact_Contact_01.sort_name',
          ],
          'join' => [
            [
              'Contact AS Group_GroupContact_Contact_01',
              'LEFT',
              'GroupContact',
              ['id', '=', 'Group_GroupContact_Contact_01.group_id'],
              ['Group_GroupContact_Contact_01.status:name', '=', '"Added"'],
            ],
          ],
          'where' => [],
        ],
      ],
      'display' => NULL,
      'sort' => [
        ['title', 'ASC'],
        ['Group_GroupContact_Contact_01.sort_name', 'ASC'],
      ],
      'filters' => ['id' => [$group1, $group2]],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result[0]['columns'][0]['links']);
    $this->assertSame('', $result[0]['columns'][1]['val']);
    $this->assertArrayNotHasKey('links', $result[0]['columns'][1]);
    $this->assertCount(1, $result[1]['columns'][0]['links']);
    $this->assertCount(1, $result[1]['columns'][1]['links']);
    $this->assertCount(1, $result[2]['columns'][0]['links']);
    $this->assertCount(1, $result[2]['columns'][1]['links']);
    $this->assertContains('View Group', array_column($result[0]['columns'][2]['links'], 'text'));
    $this->assertContains('Update Group', array_column($result[0]['columns'][2]['links'], 'text'));
    $this->assertContains('Delete Group', array_column($result[0]['columns'][2]['links'], 'text'));
    // Add and browse links should not be shown in rows
    $this->assertNotContains('Add Group', array_column($result[0]['columns'][2]['links'], 'text'));
    $this->assertNotContains('Browse Group', array_column($result[0]['columns'][2]['links'], 'text'));
    // No contact links in 1st row since the group is empty
    $this->assertNotContains('View Contact', array_column($result[0]['columns'][2]['links'], 'text'));
    $this->assertNotContains('Delete Contact', array_column($result[0]['columns'][2]['links'], 'text'));
    $this->assertContains('View Contact', array_column($result[1]['columns'][2]['links'], 'text'));
    $this->assertContains('Delete Contact', array_column($result[1]['columns'][2]['links'], 'text'));
    $this->assertContains('View Contact', array_column($result[2]['columns'][2]['links'], 'text'));
    $this->assertContains('Delete Contact', array_column($result[2]['columns'][2]['links'], 'text'));
    // Add and browse links should not be shown in rows
    $this->assertNotContains('Add Contact', array_column($result[1]['columns'][2]['links'], 'text'));
    $this->assertNotContains('Browse Contact', array_column($result[2]['columns'][2]['links'], 'text'));
  }

  /**
   * Test return values are augmented by tokens.
   */
  public function testWithTokens() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName, 'source' => 'Unit test'],
      ['first_name' => 'Two', 'last_name' => $lastName, 'source' => 'Unit test'],
    ];
    Contact::save(FALSE)->setRecords($sampleData)->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'display_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
            [
              'key' => 'display_name',
              'label' => 'Display Name',
              'type' => 'field',
              'link' => [
                'path' => 'civicrm/test/token-[sort_name]',
              ],
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertNotEmpty($result->first()['data']['display_name']);
    // Assert that display name was added to the search due to the link token
    $this->assertNotEmpty($result->first()['data']['sort_name']);

    // These items are not part of the search, but will be added via links
    $this->assertArrayNotHasKey('contact_type', $result->first()['data']);
    $this->assertArrayNotHasKey('source', $result->first()['data']);
    $this->assertArrayNotHasKey('last_name', $result->first()['data']);

    // Add links
    $params['display']['settings']['columns'][] = [
      'type' => 'links',
      'label' => 'Links',
      'links' => [
        ['path' => 'civicrm/test-[source]-[contact_type]'],
        ['path' => 'civicrm/test-[last_name]'],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame('Individual', $result->first()['data']['contact_type']);
    $this->assertSame('Unit test', $result->first()['data']['source']);
    $this->assertEquals($lastName, $result->first()['data']['last_name']);
  }

  public function testActionAndTaskLinks():void {
    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['total_amount' => 100],
      ],
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id.display_name'],
          'where' => [['id', 'IN', $contributions->column('id')]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'contact_id.display_name',
              'label' => 'Contact',
              'type' => 'field',
            ],
            [
              'type' => 'buttons',
              'links' => [
                [
                  'entity' => 'Contribution',
                  'task' => 'contribution.' . \CRM_Contribute_Task::PDF_RECEIPT,
                  'icon' => 'fa-external-link',
                ],
                [
                  'entity' => 'Contribution',
                  'task' => 'update',
                  'icon' => 'fa-pencil',
                ],
                [
                  'entity' => 'Contribution',
                  'title' => 'Delete',
                  'action' => 'delete',
                  'icon' => 'fa-trash',
                  'target' => 'crm-popup',
                ],
                [
                  // Intentional user-error (omitting the `?`) AbstractRunAction::preprocessLink should automatically fix this
                  'path' => 'civicrm/test&foo=1&bar=2',
                  'text' => 'Test Link',
                  'title' => 'View [contact_id.display_name]',
                  'icon' => 'fa-test',
                ],
              ],
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    // TODO: This test may need to be updated as core tasks evolve
    $this->assertSame(1, $result->count());
    // 1st link is to a quickform-based search task (CRM_Contribute_Task::PDF_RECEIPT)
    $this->assertArrayNotHasKey('task', $result[0]['columns'][1]['links'][0]);
    $this->assertStringContainsString('id=' . $contributions[0]['id'] . '&qfKey=', $result[0]['columns'][1]['links'][0]['url']);
    $this->assertSame('fa-external-link', $result[0]['columns'][1]['links'][0]['icon']);
    // 2nd link is to the native SK bulk-update task
    $this->assertArrayNotHasKey('url', $result[0]['columns'][1]['links'][1]);
    $this->assertArrayNotHasKey('action', $result[0]['columns'][1]['links'][1]);
    $this->assertSame('update', $result[0]['columns'][1]['links'][1]['task']);
    $this->assertSame('fa-pencil', $result[0]['columns'][1]['links'][1]['icon']);
    // 3rd link is a popup link to the delete contribution quickform
    $this->assertArrayNotHasKey('task', $result[0]['columns'][1]['links'][2]);
    $this->assertStringContainsString('action=delete&id=' . $contributions[0]['id'], $result[0]['columns'][1]['links'][2]['url']);
    $this->assertSame('crm-popup', $result[0]['columns'][1]['links'][2]['target']);
    $this->assertSame('fa-trash', $result[0]['columns'][1]['links'][2]['icon']);
    $this->assertSame('Delete', $result[0]['columns'][1]['links'][2]['title']);
    // 4th link tests token replacement in title
    $this->assertSame('Test Link', $result[0]['columns'][1]['links'][3]['text']);
    $this->assertEquals('View ' . $result[0]['data']['contact_id.display_name'], $result[0]['columns'][1]['links'][3]['title']);
    $this->assertSame('fa-test', $result[0]['columns'][1]['links'][3]['icon']);
    // The user-error malformed path should have been fixed
    $this->assertStringContainsString('?q=civicrm/test&foo=1&bar=2', $result[0]['columns'][1]['links'][3]['url']);
  }

  public function testContactMapLink(): void {
    \Civi::settings()->set('mapProvider', 'OpenStreetMaps');
    \CRM_Contact_Task::$_tasks = [];

    $contacts = $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'MappingTest'],
      ],
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'display_name'],
          'where' => [['id', 'IN', $contacts->column('id')]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'display_name',
              'label' => 'Contact',
              'type' => 'field',
            ],
            [
              'type' => 'buttons',
              'links' => [
                [
                  'entity' => 'Contact',
                  'task' => 'contact.104',
                  'icon' => 'fa-map',
                ],
              ],
            ],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(1, $result->count());
    // The task link should have been converted to a legacy URL link
    $this->assertArrayNotHasKey('task', $result[0]['columns'][1]['links'][0]);
    // The URL parameter should be "cids", not "cid" or "id"
    $url = $result[0]['columns'][1]['links'][0]['url'];
    $query = parse_url($url, PHP_URL_QUERY);
    parse_str($query, $queryParams);
    $this->assertEquals($contacts[0]['id'], $queryParams['cids']);
    $this->assertArrayNotHasKey('cid', $queryParams);
    $this->assertArrayNotHasKey('id', $queryParams);
  }

  public function testEnableDisableTaskLinks():void {
    $contributionPage = $this->createTestRecord('ContributionPage', [
      'is_active' => TRUE,
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'ContributionPage',
        'api_params' => [
          'version' => 4,
          'select' => ['title'],
          'where' => [['id', '=', $contributionPage['id']]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'title',
              'label' => 'Title',
              'type' => 'field',
            ],
            [
              'type' => 'buttons',
              'links' => [
                [
                  'entity' => 'ContributionPage',
                  'task' => 'enable',
                  'icon' => 'fa-pencil',
                ],
                [
                  'entity' => 'ContributionPage',
                  'task' => 'disable',
                  'icon' => 'fa-pencil',
                ],
              ],
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(1, $result->count());
    $this->assertCount(1, $result[0]['columns'][1]['links']);
    // Native SK tasks should not have a url
    $this->assertArrayNotHasKey('url', $result[0]['columns'][1]['links'][0]);
    $this->assertArrayNotHasKey('action', $result[0]['columns'][1]['links'][0]);
    $this->assertSame('disable', $result[0]['columns'][1]['links'][0]['task']);
    $this->assertSame('fa-pencil', $result[0]['columns'][1]['links'][0]['icon']);
  }

  public function testGroupEnableDisableTaskLinks(): void {
    $this->createLoggedInUser();

    $unreservedActive = $this->createTestRecord('Group', [
      'is_reserved' => FALSE,
      'is_active' => TRUE,
    ]);
    $unreservedInactive = $this->createTestRecord('Group', [
      'is_reserved' => FALSE,
      'is_active' => FALSE,
    ]);
    $reservedActive = $this->createTestRecord('Group', [
      'is_reserved' => TRUE,
      'is_active' => TRUE,
    ]);
    $reservedInactive = $this->createTestRecord('Group', [
      'is_reserved' => TRUE,
      'is_active' => FALSE,
    ]);

    $search = SavedSearch::create(FALSE)
      ->setValues([
        'name' => uniqid(__FUNCTION__),
        'api_entity' => 'Group',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'title'],
          'where' => [['id', 'IN', [
            $unreservedActive['id'],
            $unreservedInactive['id'],
            $reservedActive['id'],
            $reservedInactive['id'],
          ],
          ],
          ],
        ],
      ])
      ->addChain('display', SearchDisplay::create()
        ->setValues([
          'type' => 'table',
          'label' => uniqid(__FUNCTION__),
          'saved_search_id' => '$id',
          'settings' => [
            'actions' => TRUE,
            'pager' => [],
            'columns' => [
              [
                'key' => 'title',
                'label' => 'Title',
                'type' => 'field',
              ],
              [
                'type' => 'menu',
                'links' => [
                  [
                    'task' => 'enable',
                    'entity' => 'Group',
                    'target' => 'crm-popup',
                    'icon' => 'fa-toggle-on',
                    'text' => 'Enable',
                    'style' => 'default',
                    'condition' => [],
                  ],
                  [
                    'task' => 'disable',
                    'entity' => 'Group',
                    'target' => 'crm-popup',
                    'icon' => 'fa-toggle-off',
                    'text' => 'Disable',
                    'style' => 'default',
                    'condition' => [],
                  ],
                ],
              ],
            ],
            'sort' => [
              ['id', 'ASC'],
            ],
          ],
        ]), 0)
      ->execute()->first();

    $params = [
      'return' => 'page:1',
      'savedSearch' => $search['name'],
      'display' => $search['display']['name'],
    ];

    // User without 'administer reserved groups'
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'edit groups',
      'view all contacts',
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $rows = [];
    foreach ($result as $row) {
      $rows[$row['data']['id']] = $row['columns'][1]['links'];
    }

    // Unreserved groups show enable or disable according to is_active
    $this->assertCount(1, $rows[$unreservedActive['id']]);
    $this->assertSame('disable', $rows[$unreservedActive['id']][0]['task']);
    $this->assertCount(1, $rows[$unreservedInactive['id']]);
    $this->assertSame('enable', $rows[$unreservedInactive['id']][0]['task']);

    // Reserved groups have no enable/disable links without permission
    $this->assertCount(0, $rows[$reservedActive['id']]);
    $this->assertCount(0, $rows[$reservedInactive['id']]);

    // Grant 'administer reserved groups'
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'edit groups',
      'view all contacts',
      'administer reserved groups',
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $rows = [];
    foreach ($result as $row) {
      $rows[$row['data']['id']] = $row['columns'][1]['links'];
    }

    // All groups show enable or disable according to is_active
    $this->assertCount(1, $rows[$unreservedActive['id']]);
    $this->assertSame('disable', $rows[$unreservedActive['id']][0]['task']);
    $this->assertCount(1, $rows[$unreservedInactive['id']]);
    $this->assertSame('enable', $rows[$unreservedInactive['id']][0]['task']);

    $this->assertCount(1, $rows[$reservedActive['id']]);
    $this->assertSame('disable', $rows[$reservedActive['id']][0]['task']);
    $this->assertCount(1, $rows[$reservedInactive['id']]);
    $this->assertSame('enable', $rows[$reservedInactive['id']][0]['task']);
  }

  public function testRelationshipCacheLinks():void {
    $case = $this->createTestRecord('Case');
    $relationships = $this->saveTestRecords('Relationship', [
      'records' => [
        ['contact_id_a' => $this->createTestRecord('Contact')['id'], 'is_active' => TRUE],
        ['contact_id_a' => $this->createTestRecord('Contact')['id'], 'is_active' => FALSE, 'case_id' => $case['id']],
      ],
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'RelationshipCache',
        'api_params' => [
          'version' => 4,
          'select' => ['near_contact_id.display_name'],
          'where' => [['relationship_id', 'IN', $relationships->column('id')]],
          'join' => [
            [
              'Case AS RelationshipCache_Case_case_id_01',
              'LEFT',
              ['case_id', '=', 'RelationshipCache_Case_case_id_01.id'],
            ],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'near_contact_id.display_name',
              'label' => 'Contact',
              'type' => 'field',
            ],
            [
              'type' => 'links',
              'links' => [
                [
                  'entity' => 'Relationship',
                  'action' => 'view',
                  'icon' => 'fa-external-link',
                ],
                [
                  'title' => '0',
                  'entity' => 'Relationship',
                  'task' => 'delete',
                  'icon' => 'fa-trash',
                ],
                [
                  'entity' => 'Relationship',
                  'task' => 'enable',
                ],
                [
                  'entity' => 'Relationship',
                  'task' => 'disable',
                ],
                [
                  'entity' => 'Case',
                  'action' => 'view',
                  'join' => 'RelationshipCache_Case_case_id_01',
                  'text' => 'Manage Case',
                ],
              ],
            ],
          ],
          'sort' => [
            ['relationship_id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);
    $this->assertCount(3, $result[0]['columns'][1]['links']);
    $this->assertCount(4, $result[2]['columns'][1]['links']);
    // 1st link is to a quickform-based action
    $this->assertArrayNotHasKey('task', $result[0]['columns'][1]['links'][0]);
    $this->assertStringContainsString('id=' . $relationships[0]['id'], $result[0]['columns'][1]['links'][0]['url']);
    // 2nd link is to delete
    $this->assertSame('fa-trash', $result[0]['columns'][1]['links'][1]['icon']);
    // Ensure "empty" titles are still returned
    $this->assertSame('0', $result[0]['columns'][1]['links'][1]['title']);
    // 3rd link is the disable task for active relationships or the enable task for inactive ones
    $this->assertSame('disable', $result[0]['columns'][1]['links'][2]['task']);
    $this->assertSame('disable', $result[1]['columns'][1]['links'][2]['task']);
    $this->assertSame('enable', $result[2]['columns'][1]['links'][2]['task']);
    $this->assertSame('enable', $result[3]['columns'][1]['links'][2]['task']);
    $this->assertStringContainsString('Enable', $result[3]['columns'][1]['links'][2]['title']);
    // 4th link is to the case, and only for the relevant entity
    $this->assertSame('Manage Case', $result[2]['columns'][1]['links'][3]['text']);
    $this->assertStringContainsString("id={$case['id']}", $result[3]['columns'][1]['links'][3]['url']);
  }

  public function testCaseManagerJoinedContactLinks(): void {
    $uid = $this->createLoggedInUser();
    $client = $this->createTestRecord('Contact');
    $case = $this->createTestRecord('Case', [
      'creator_id' => 'user_contact_id',
      'contact_id' => $client['id'],
    ]);

    $params = [
      'checkPermissions' => TRUE,
      'savedSearch' => [
        'api_entity' => 'Case',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'GROUP_CONCAT(DISTINCT Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01.display_name) AS case_manager_name',
          ],
          'join' => [
            [
              'Contact AS Case_CaseContact_Contact_01',
              'LEFT',
              'CaseContact',
              ['id', '=', 'Case_CaseContact_Contact_01.case_id'],
            ],
            [
              'Contact AS Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01',
              'LEFT',
              'RelationshipCache',
              ['Case_CaseContact_Contact_01.id', '=', 'Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01.far_contact_id'],
              ['Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01.near_relation:name', '=', '"Homeless Services Coordinator"'],
              ['Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01.case_id', '=', 'id'],
            ],
          ],
          'where' => [['id', '=', $case['id']]],
          'groupBy' => ['id'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'columns' => [
            [
              'key' => 'case_manager_name',
              'label' => 'Case Manager',
              'type' => 'field',
              'link' => [
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01',
              ],
            ],
            [
              'type' => 'buttons',
              'links' => [
                [
                  'entity' => 'Contact',
                  'action' => 'view',
                  'join' => 'Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01',
                  'text' => 'View Contact Button',
                ],
              ],
            ],
            [
              'type' => 'menu',
              'links' => [
                [
                  'entity' => 'Contact',
                  'action' => 'view',
                  'join' => 'Case_CaseContact_Contact_01_Contact_RelationshipCache_Contact_01',
                  'text' => 'View Contact Menu',
                ],
              ],
            ],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertNotEmpty($result[0]['columns'][0]['links']);
    $this->assertStringContainsString("cid=$uid", $result[0]['columns'][0]['links'][0]['url']);
    $this->assertNotEmpty($result[0]['columns'][1]['links']);
    $this->assertStringContainsString("cid=$uid", $result[0]['columns'][1]['links'][0]['url']);
    $this->assertNotEmpty($result[0]['columns'][2]['links']);
    $this->assertStringContainsString("cid=$uid", $result[0]['columns'][2]['links'][0]['url']);
  }

  public function testRelatedContactSearch(): void {
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Relationship',
      'name' => 'test_rel_fields',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_rel_fields',
      'label' => 'Opts',
      'html_type' => 'Select',
      'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
    ]);

    $cids = $this->saveTestRecords('Individual', [
      'records' => 3,
    ])->column('id');

    $this->saveTestRecords('Relationship', [
      'defaults' => [
        'contact_id_a' => $cids[0],
        'relationship_type_id:name' => 'Child of',
      ],
      'records' => [
        ['contact_id_b' => $cids[1], 'test_rel_fields.Opts' => 'r'],
        ['contact_id_b' => $cids[2], 'test_rel_fields.Opts' => 'g'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Individual',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'Contact_RelationshipCache_Contact_01.test_rel_fields.Opts:label',
          ],
          'where' => [['id', 'IN', $cids]],
          'join' => [
            [
              'Contact AS Contact_RelationshipCache_Contact_01',
              'INNER',
              'RelationshipCache',
              ['id', '=', 'Contact_RelationshipCache_Contact_01.far_contact_id'],
              ['Contact_RelationshipCache_Contact_01.near_relation:name', '=', '"Child of"'],
            ],
          ],
        ],
      ],
      'display' => NULL,
      'sort' => [
        ['Contact_RelationshipCache_Contact_01.test_rel_fields.Opts:label', 'ASC'],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertSame('Green', $result[0]['columns'][1]['val']);
    $this->assertSame('Red', $result[1]['columns'][1]['val']);
  }

  public function testRelatedContactSearchWithRelationshipCustomFieldFilter(): void {
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Relationship',
      'name' => 'test_rel_fields',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_rel_fields',
      'label' => 'Opts',
      'html_type' => 'Select',
      'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
    ]);

    $cids = $this->saveTestRecords('Individual', [
      'records' => 3,
    ])->column('id');

    $this->saveTestRecords('Relationship', [
      'defaults' => [
        'contact_id_a' => $cids[0],
        'relationship_type_id:name' => 'Child of',
      ],
      'records' => [
        ['contact_id_b' => $cids[1], 'test_rel_fields.Opts' => 'r'],
        ['contact_id_b' => $cids[2], 'test_rel_fields.Opts' => 'g'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Individual',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'Contact_RelationshipCache_Contact_01.test_rel_fields.Opts:label',
          ],
          'where' => [
            ['id', 'IN', $cids],
          ],
          'join' => [
            [
              "Contact AS Contact_RelationshipCache_Contact_01",
              "INNER",
              "RelationshipCache",
              [
                "id",
                "=",
                "Contact_RelationshipCache_Contact_01.far_contact_id",
              ],
              [
                "Contact_RelationshipCache_Contact_01.near_relation:name",
                "=",
                "\"Child of\"",
              ],
              [
                "Contact_RelationshipCache_Contact_01.test_rel_fields.Opts",
                "=",
                "\"r\"",
              ],
            ],
          ],
        ],
      ],
      'display' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertSame('Red', $result[0]['columns'][1]['val']);
  }

  /**
   * Test smarty rewrite syntax.
   */
  public function testRunWithSmartyRewrite() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName, 'nick_name' => 'Uno'],
      ['first_name' => 'Two', 'last_name' => $lastName],
    ];
    $contacts = Contact::save(FALSE)->setRecords($sampleData)->execute();
    Email::create(FALSE)
      ->addValue('contact_id', $contacts[0]['id'])
      ->addValue('email', 'testmail@unit.test')
      ->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'last_name', 'nick_name', 'Contact_Email_contact_id_01.email', 'Contact_Email_contact_id_01.location_type_id:label'],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            [
              "Email AS Contact_Email_contact_id_01",
              "LEFT",
              ["id", "=", "Contact_Email_contact_id_01.contact_id"],
              ["Contact_Email_contact_id_01.is_primary", "=", TRUE],
            ],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'id',
              'label' => 'Contact ID',
              'type' => 'field',
            ],
            [
              'key' => 'first_name',
              'label' => 'Name',
              'type' => 'field',
              'rewrite' => '{if $nick_name}{$nick_name}{else}[first_name]{/if} [last_name]',
            ],
            [
              'key' => 'Contact_Email_contact_id_01.email',
              'label' => 'Email',
              'type' => 'field',
              'rewrite' => '{if $Contact_Email_contact_id_01.email}{$Contact_Email_contact_id_01.email} ({$Contact_Email_contact_id_01.location_type_id_label}){/if}',
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame("Uno $lastName", $result[0]['columns'][1]['val']);
    $this->assertSame("Two $lastName", $result[1]['columns'][1]['val']);
    $this->assertSame("testmail@unit.test (Home)", $result[0]['columns'][2]['val']);
    $this->assertSame("", $result[1]['columns'][2]['val']);

    // Try running it with illegal tags like {crmApi}
    $params['display']['columns'][1]['rewrite'] = '{crmApi entity="Email" action="get" va="notAllowed"}';
    try {
      civicrm_api4('SearchDisplay', 'run', $params);
      $this->fail();
    }
    catch (\Exception $e) {
    }

    // Start with email as base entity and use implicit join

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'email', 'contact_id', 'contact_id.first_name', 'contact_id.last_name', 'contact_id.nick_name'],
          'where' => [['contact_id.last_name', '=', $lastName]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'contact_id',
              'label' => 'Contact ID',
              'type' => 'field',
              'rewrite' => '#{$contact_id.id} is #{$contact_id}',
            ],
            [
              'key' => 'first_name',
              'label' => 'Name',
              'type' => 'field',
              'rewrite' => '{if $contact_id.nick_name}{$contact_id.nick_name}{else}[contact_id.first_name]{/if} {$contact_id.last_name}',
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame("#{$contacts[0]['id']} is #{$contacts[0]['id']}", $result[0]['columns'][0]['val']);
    $this->assertSame("Uno $lastName", $result[0]['columns'][1]['val']);
  }

  /**
   * Test conditional punctuation in rewrite syntax.
   */
  public function testRunWithConditionalPunctuation() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'Alpha', 'middle_name' => 'Middle', 'last_name' => $lastName, 'nick_name' => 'Al'],
      ['first_name' => 'Beta', 'last_name' => $lastName],
    ];
    Contact::save(FALSE)->setRecords($sampleData)->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'middle_name', 'last_name', 'nick_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplayPunctuation',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'Full Name',
              'type' => 'field',
              'rewrite' => '[first_name]{ }[middle_name]{ }[last_name]',
            ],
            [
              'key' => 'nick_name',
              'label' => 'Name & Nickname',
              'type' => 'field',
              'rewrite' => '[first_name]{ (}[nick_name]{)}',
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame("Alpha Middle $lastName", $result[0]['columns'][0]['val']);
    $this->assertSame("Beta $lastName", $result[1]['columns'][0]['val']);
    $this->assertSame("Alpha (Al)", $result[0]['columns'][1]['val']);
    $this->assertSame("Beta", $result[1]['columns'][1]['val']);
  }

  /**
   * Test running a searchDisplay as a restricted user.
   */
  public function testDisplayACLCheck() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'User', 'last_name' => uniqid('user')],
      ['first_name' => 'One', 'last_name' => $lastName],
      ['first_name' => 'Two', 'last_name' => $lastName],
      ['first_name' => 'Three', 'last_name' => $lastName],
      ['first_name' => 'Four', 'last_name' => $lastName],
    ];
    $sampleData = Contact::save(FALSE)
      ->setRecords($sampleData)->execute()
      ->column('id', 'first_name');

    // Create logged-in user
    UFMatch::delete(FALSE)
      ->addWhere('uf_id', '=', 6)
      ->execute();
    UFMatch::create(FALSE)->setValues([
      'contact_id' => $sampleData['User'],
      'uf_name' => 'superman',
      'uf_id' => 6,
    ])->execute();

    $session = \CRM_Core_Session::singleton();
    $session->set('userID', $sampleData['User']);
    $hooks = \CRM_Utils_Hook::singleton();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
    ];

    $search = SavedSearch::create(FALSE)
      ->setValues([
        'name' => uniqid(__FUNCTION__),
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'last_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ])
      ->addChain('display', SearchDisplay::create()
        ->setValues([
          'type' => 'table',
          'label' => uniqid(__FUNCTION__),
          'saved_search_id' => '$id',
          'settings' => [
            'limit' => 20,
            'pager' => TRUE,
            'columns' => [
              [
                'key' => 'id',
                'label' => 'Contact ID',
                'type' => 'field',
              ],
              [
                'key' => 'first_name',
                'label' => 'First Name',
                'type' => 'field',
                'link' => [
                  'entity' => 'Contact',
                  'action' => 'update',
                ],
              ],
              [
                'key' => 'last_name',
                'label' => 'Last Name',
                'type' => 'field',
              ],
            ],
            'sort' => [
              ['id', 'ASC'],
            ],
          ],
        ]), 0)
      ->execute()->first();

    $params = [
      'return' => 'page:1',
      'savedSearch' => $search['name'],
      'display' => $search['display']['name'],
      'afform' => NULL,
    ];

    $hooks->setHook('civicrm_aclWhereClause', [$this, 'aclWhereHookNoResults']);
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(0, $result);

    $this->allowedContactId = $sampleData['Two'];
    $hooks->setHook('civicrm_aclWhereClause', [$this, 'aclWhereOnlyOne']);
    $this->cleanupCachedPermissions();
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($sampleData['Two'], $result[0]['data']['id']);

    $hooks->setHook('civicrm_aclWhereClause', [$this, 'aclWhereGreaterThan']);
    $this->cleanupCachedPermissions();
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertEquals($sampleData['Three'], $result[0]['data']['id']);
    $this->assertEquals($sampleData['Four'], $result[1]['data']['id']);

    // Ensure edit link is only shown for contacts we have permission to edit
    $hooks->setHook('civicrm_aclWhereClause', [$this, 'aclViewAllEditOne']);
    $this->cleanupCachedPermissions();
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);
    $this->assertNotEmpty($result[1]['columns'][1]['links']);
    $this->assertTrue(empty($result[1]['columns'][0]['links']));
    $this->assertTrue(empty($result[1]['columns'][2]['links']));
    $this->assertTrue(empty($result[1]['columns'][3]['links']));
  }

  public function testWithACLBypass() {
    $config = \CRM_Core_Config::singleton();
    $config->userPermissionClass->permissions = ['all CiviCRM permissions and ACLs'];

    $lastName = uniqid(__FUNCTION__);
    $searchName = uniqid(__FUNCTION__);
    $displayName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName],
      ['first_name' => 'Two', 'last_name' => $lastName],
      ['first_name' => 'Three', 'last_name' => $lastName],
      ['first_name' => 'Four', 'last_name' => $lastName],
    ];
    Contact::save()->setRecords($sampleData)->execute();

    // Super admin may create a display with acl_bypass
    $search = SavedSearch::create()
      ->setValues([
        'name' => $searchName,
        'title' => 'Test Saved Search',
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'last_name'],
          'where' => [],
        ],
      ])
      ->addChain('display', SearchDisplay::create()
        ->setValues([
          'saved_search_id' => '$id',
          'name' => $displayName,
          'type' => 'table',
          'label' => 'TestDisplay',
          'acl_bypass' => TRUE,
          'settings' => [
            'limit' => 20,
            'pager' => TRUE,
            'columns' => [
              [
                'key' => 'id',
                'label' => 'Contact ID',
                'type' => 'field',
              ],
              [
                'key' => 'first_name',
                'label' => 'First Name',
                'type' => 'field',
              ],
              [
                'key' => 'last_name',
                'label' => 'Last Name',
                'type' => 'field',
              ],
            ],
            'sort' => [
              ['id', 'ASC'],
            ],
          ],
        ]))
      ->execute()->first();

    // Super admin may update a display with acl_bypass
    SearchDisplay::update()->addWhere('name', '=', $displayName)
      ->addValue('label', 'Test Display')
      ->execute();

    $checkAccess = SavedSearch::checkAccess()
      ->addValue('name', $searchName)
      ->setAction('update')
      ->execute()->single();
    $this->assertTrue($checkAccess['access']);
    $this->assertSame($search['id'], $checkAccess['id']);

    $checkAccess = SearchDisplay::checkAccess()
      ->addValue('name', $displayName)
      ->setAction('update')
      ->execute()->single();
    $this->assertTrue($checkAccess['access']);
    $this->assertSame($search['display'][0]['id'], $checkAccess['id']);

    $config->userPermissionClass->permissions = ['administer CiviCRM'];

    // Ordinary admin may not edit display because it has acl_bypass

    $checkAccess = SearchDisplay::checkAccess()
      ->addValue('name', $displayName)
      ->setAction('update')
      ->execute()->single();
    $this->assertFalse($checkAccess['access']);
    $this->assertNull($checkAccess['id']);

    $error = NULL;
    try {
      SearchDisplay::update()->addWhere('name', '=', $displayName)
        ->addValue('label', 'Test Display')
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    // Ordinary admin may not change the value of acl_bypass
    $error = NULL;
    try {
      SearchDisplay::update()->addWhere('name', '=', $displayName)
        ->addValue('acl_bypass', FALSE)
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    // Ordinary admin may not edit the search because the display has acl_bypass

    $checkAccess = SavedSearch::checkAccess()
      ->addValue('name', $searchName)
      ->setAction('update')
      ->execute()->single();
    $this->assertFalse($checkAccess['access']);
    $this->assertNull($checkAccess['id']);

    $error = NULL;
    try {
      SavedSearch::update()->addWhere('name', '=', $searchName)
        ->addValue('title', 'Tested Search')
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => $searchName,
      'display' => $displayName,
      'filters' => ['last_name' => $lastName],
      'afform' => NULL,
    ];

    $config->userPermissionClass->permissions = ['access CiviCRM'];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    $config->userPermissionClass->permissions = ['all CiviCRM permissions and ACLs'];
    $params['checkPermissions'] = TRUE;

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    $config->userPermissionClass->permissions = ['administer CiviCRM'];
    $error = NULL;
    try {
      civicrm_api4('SearchDisplay', 'run', $params);
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('denied', $error);

    $config->userPermissionClass->permissions = ['all CiviCRM permissions and ACLs'];

    // Super users can update the acl_bypass field
    SearchDisplay::update()->addWhere('name', '=', $displayName)
      ->addValue('acl_bypass', FALSE)
      ->execute();

    $config->userPermissionClass->permissions = ['view all contacts'];
    // And ordinary users can now run it
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    // But not edit
    $error = NULL;
    try {
      SearchDisplay::update()->addWhere('name', '=', $displayName)
        ->addValue('label', 'Tested Display')
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    $config->userPermissionClass->permissions = ['administer CiviCRM'];

    // Admins can edit the search and the display
    SavedSearch::update()->addWhere('name', '=', $searchName)
      ->addValue('title', 'Tested Search')
      ->execute();
    SearchDisplay::update()->addWhere('name', '=', $displayName)
      ->addValue('label', 'Tested Display')
      ->execute();

    // But they can't edit the acl_bypass field
    $error = NULL;
    try {
      SearchDisplay::update()->addWhere('name', '=', $displayName)
        ->addValue('acl_bypass', TRUE)
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);
  }

  /**
   * Test running a searchDisplay with random sorting.
   */
  public function testSortByRand() {
    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      ['first_name' => 'One', 'last_name' => $lastName],
      ['first_name' => 'Two', 'last_name' => $lastName],
      ['first_name' => 'Three', 'last_name' => $lastName],
      ['first_name' => 'Four', 'last_name' => $lastName],
    ];
    Contact::save(FALSE)->setRecords($sampleData)->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'last_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ],
      'display' => [
        'type' => 'list',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First Name',
              'type' => 'field',
            ],
          ],
          'sort' => [
            ['RAND()', 'ASC'],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    // Without seed, results are returned in unpredictable order
    // (hard to test this, but we can at least assert we get the correct number of results back)
    $unseeded = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $unseeded);

    // Seed must be an integer
    $params['seed'] = 'hello';
    try {
      civicrm_api4('SearchDisplay', 'run', $params);
      $this->fail();
    }
    catch (\CRM_Core_Exception $e) {
    }

    // With a random seed, results should be shuffled in stable order
    $params['seed'] = 12345678987654321;
    $seeded = civicrm_api4('SearchDisplay', 'run', $params);

    // Same seed, same order every time
    for ($i = 0; $i <= 9; ++$i) {
      $repeat = civicrm_api4('SearchDisplay', 'run', $params);
      $this->assertEquals($seeded->column('data'), $repeat->column('data'));
    }
  }

  public function testRunWithGroupBy() {
    Activity::delete(FALSE)
      ->addWhere('activity_type_id:name', 'IN', ['Meeting', 'Phone Call'])
      ->execute();

    $cid = Contact::create(FALSE)
      ->execute()->first()['id'];
    $sampleData = [
      ['subject' => 'abc', 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $cid],
      ['subject' => 'def', 'activity_type_id:name' => 'Meeting', 'source_contact_id' => $cid],
      ['subject' => 'xyz', 'activity_type_id:name' => 'Phone Call', 'source_contact_id' => $cid],
    ];
    $aids = Activity::save(FALSE)
      ->setRecords($sampleData)
      ->execute()->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Activity',
        'api_params' => [
          'version' => 4,
          'select' => [
            "activity_type_id:label",
            "GROUP_CONCAT(DISTINCT subject) AS GROUP_CONCAT_subject",
          ],
          'groupBy' => ['activity_type_id'],
          'where' => [],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);

    $this->assertEquals(['abc', 'def'], $result[0]['data']['GROUP_CONCAT_subject']);
    $this->assertEquals(['xyz'], $result[1]['data']['GROUP_CONCAT_subject']);
  }

  /**
   * Test conditional styles
   */
  public function testCssRules() {
    $lastName = uniqid(__FUNCTION__);
    $sampleContacts = [
      ['first_name' => 'Zero', 'last_name' => $lastName, 'is_deceased' => TRUE],
      ['first_name' => 'One', 'last_name' => $lastName, 'birth_date' => 'now - 10 years'],
      ['first_name' => 'Two', 'last_name' => $lastName, 'birth_date' => 'now - 20 years'],
      ['first_name' => 'Three', 'last_name' => $lastName, 'birth_date' => 'now - 30 years'],
    ];
    $contacts = Contact::save(FALSE)->setRecords($sampleContacts)->execute();
    $sampleEmails = [
      ['contact_id' => $contacts[0]['id'], 'email' => 'abc@123', 'on_hold' => 1],
      ['contact_id' => $contacts[0]['id'], 'email' => 'def@123', 'on_hold' => 0],
      ['contact_id' => $contacts[1]['id'], 'email' => 'ghi@123', 'on_hold' => 0],
      ['contact_id' => $contacts[2]['id'], 'email' => 'jkl@123', 'on_hold' => 2],
    ];
    Email::save(FALSE)->setRecords($sampleEmails)->execute();

    $search = [
      'name' => 'Test',
      'label' => 'Test Me',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'display_name',
          'GROUP_CONCAT(DISTINCT Contact_Email_contact_id_01.email) AS GROUP_CONCAT_Contact_Email_contact_id_01_email',
          'birth_date',
        ],
        'where' => [['last_name', '=', $lastName]],
        'groupBy' => ['id'],
        'join' => [
          [
            'Email AS Contact_Email_contact_id_01',
            'LEFT',
            ['id', '=', 'Contact_Email_contact_id_01.contact_id'],
          ],
        ],
        'having' => [],
      ],
      'acl_bypass' => FALSE,
    ];

    $display = [
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'limit' => 50,
        'classes' => ['table', 'table-striped'],
        'pager' => [
          'show_count' => TRUE,
          'expose_limit' => TRUE,
        ],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'id',
            'label' => 'Contact ID',
            'sortable' => TRUE,
            'alignment' => 'text-center',
          ],
          [
            'type' => 'field',
            'key' => 'display_name',
            'label' => 'Display Name',
            'sortable' => TRUE,
            'link' => [
              'entity' => 'Contact',
              'action' => 'view',
              'target' => '_blank',
            ],
            'title' => 'View Contact',
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_CONCAT_Contact_Email_contact_id_01_email',
            'label' => '(List) Contact Emails: Email',
            'sortable' => TRUE,
            'alignment' => 'text-right',
            'cssRules' => [
              [
                'bg-danger',
                'Contact_Email_contact_id_01.on_hold:label',
                '=',
                'On Hold Bounce',
              ],
              [
                'bg-warning',
                'Contact_Email_contact_id_01.on_hold:label',
                '=',
                'On Hold Opt Out',
              ],
            ],
            'rewrite' => '',
            'title' => NULL,
          ],
          [
            'type' => 'field',
            'key' => 'birth_date',
            'label' => 'Birthday',
            'sortable' => TRUE,
            'cssRules' => [
              [
                'bg-danger',
                'birth_date',
                '>',
                'now - 15 years',
              ],
              [
                'bg-warning',
                'birth_date',
                '<',
                'now - 15 years',
              ],
            ],
          ],
        ],
        'cssRules' => [
          ['strikethrough', 'is_deceased', '=', TRUE],
        ],
      ],
    ];

    $result = SearchDisplay::Run(FALSE)
      ->setSavedSearch($search)
      ->setDisplay($display)
      ->setReturn('page:1')
      ->setSort([['id', 'ASC']])
      ->execute();

    // Non-conditional style rule
    $this->assertSame('text-center', $result[0]['columns'][0]['cssClass']);
    // First contact is deceased, gets strikethrough class
    $this->assertSame('strikethrough', $result[0]['cssClass']);
    $this->asserttrue(empty($result[1]['cssClass']));
    // Ensure the view contact link was formed
    $this->assertStringContainsString('cid=' . $contacts[0]['id'], $result[0]['columns'][1]['links'][0]['url']);
    $this->assertSame('_blank', $result[0]['columns'][1]['links'][0]['target']);
    // 1st column gets static + conditional style
    $this->assertStringContainsString('text-right', $result[0]['columns'][2]['cssClass']);
    $this->assertStringContainsString('bg-danger', $result[0]['columns'][2]['cssClass']);
    // 2nd row gets static style but no conditional styles apply
    $this->assertSame('text-right', $result[1]['columns'][2]['cssClass']);
    // 3rd column gets static + conditional style
    $this->assertStringContainsString('text-right', $result[2]['columns'][2]['cssClass']);
    $this->assertStringContainsString('bg-warning', $result[2]['columns'][2]['cssClass']);
    // 4th column gets relative-date rule
    $this->assertStringContainsString('bg-danger', $result[1]['columns'][3]['cssClass']);
    $this->assertStringContainsString('bg-warning', $result[2]['columns'][3]['cssClass']);
    $this->assertStringContainsString('bg-warning', $result[3]['columns'][3]['cssClass']);
  }

  /**
   * Test conditional and field-based icons
   */
  public function testIcons() {
    $subject = uniqid(__FUNCTION__);

    $source = $this->createTestRecord('Contact');

    $activities = [
      ['activity_type_id:name' => 'Meeting', 'subject' => $subject, 'status_id:name' => 'Scheduled'],
      ['activity_type_id:name' => 'Phone Call', 'subject' => $subject, 'status_id:name' => 'Completed'],
    ];
    $this->saveTestRecords('Activity', [
      'defaults' => ['source_contact_id' => $source['id']],
      'records' => $activities,
    ]);

    $search = [
      'api_entity' => 'Activity',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
        ],
        'orderBy' => [],
        'where' => [
          ['subject', '=', $subject],
        ],
        'groupBy' => [],
        'join' => [],
        'having' => [],
      ],
    ];

    $display = [
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'limit' => 50,
        'classes' => [
          'table',
          'table-striped',
        ],
        'pager' => [
          'show_count' => TRUE,
          'expose_limit' => TRUE,
        ],
        'sort' => [],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'id',
            'label' => 'Activity ID',
            'sortable' => TRUE,
            'icons' => [
              [
                'field' => 'activity_type_id:icon',
                'side' => 'left',
              ],
              [
                'icon' => 'fa-star',
                'side' => 'right',
                'if' => [
                  'status_id:name',
                  '=',
                  'Completed',
                ],
              ],
            ],
          ],
        ],
      ],
      'acl_bypass' => FALSE,
    ];

    $result = SearchDisplay::Run(FALSE)
      ->setSavedSearch($search)
      ->setDisplay($display)
      ->setReturn('page:1')
      ->setSort([['id', 'ASC']])
      ->execute();

    // Icon based on activity type
    $this->assertEquals(['left' => ['fa-slideshare']], $result[0]['columns'][0]['icons']);
    // Activity type icon + conditional icon based on status
    $this->assertEquals(['right' => ['fa-star'], 'left' => ['fa-phone']], $result[1]['columns'][0]['icons']);
  }

  /**
   * Test value substitutions with empty fields & placeholders
   */
  public function testPlaceholderFields() {
    $lastName = uniqid(__FUNCTION__);
    $sampleContacts = [
      ['first_name' => 'Zero', 'last_name' => $lastName, 'nick_name' => 'Nick'],
      ['first_name' => 'First', 'last_name' => $lastName],
    ];
    Contact::save(FALSE)->setRecords($sampleContacts)->execute();

    $search = [
      'name' => 'Test',
      'label' => 'Test Me',
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['id', 'nick_name'],
        'where' => [['last_name', '=', $lastName]],
      ],
      'acl_bypass' => FALSE,
    ];

    $display = [
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'columns' => [
          [
            'type' => 'field',
            'key' => 'id',
            'label' => 'Contact ID',
            'sortable' => TRUE,
            'alignment' => 'text-center',
          ],
          [
            'type' => 'field',
            'key' => 'nick_name',
            'label' => 'Display Name',
            'sortable' => TRUE,
            'rewrite' => '[nick_name] [last_name]',
            'empty_value' => '[first_name] [last_name]',
            'link' => [
              'entity' => 'Contact',
              'action' => 'view',
              'target' => '_blank',
            ],
            'title' => '[display_name]',
          ],
        ],
      ],
    ];

    $result = SearchDisplay::Run(FALSE)
      ->setSavedSearch($search)
      ->setDisplay($display)
      ->setReturn('page:1')
      ->setSort([['id', 'ASC']])
      ->execute();

    // Has a nick name
    $this->assertSame("Nick $lastName", $result[0]['columns'][1]['val']);
    $this->assertSame("Nick $lastName", $result[0]['columns'][1]['links'][0]['text']);
    // Title is display name
    $this->assertSame("Zero $lastName", $result[0]['columns'][1]['title']);
    // No nick name - using first name instead per empty_value setting
    $this->assertSame("First $lastName", $result[1]['columns'][1]['val']);
    $this->assertSame("First $lastName", $result[1]['columns'][1]['title']);
    $this->assertSame("First $lastName", $result[1]['columns'][1]['links'][0]['text']);
    // Check links
    $this->assertNotEmpty($result[0]['columns'][1]['links'][0]['url']);
    $this->assertNotEmpty($result[1]['columns'][1]['links'][0]['url']);
  }

  /**
   * Ensure SearchKit can cope with a non-DAO-based entity
   */
  public function testRunWithNonDaoEntity() {
    $search = [
      'api_entity' => 'Entity',
      'api_params' => [
        'version' => 4,
        'select' => ['name'],
        'where' => [['name', '=', 'Contact']],
      ],
    ];

    $display = [
      'type' => 'table',
      'settings' => [
        'actions' => TRUE,
        'columns' => [
          [
            'type' => 'field',
            'key' => 'name',
            'label' => 'Name',
            'sortable' => TRUE,
          ],
        ],
      ],
    ];

    $result = SearchDisplay::Run(FALSE)
      ->setSavedSearch($search)
      ->setDisplay($display)
      ->setReturn('page:1')
      ->execute();

    $this->assertCount(1, $result);
    $this->assertSame('Contact', $result[0]['columns'][0]['val']);
  }

  public function testGroupByContactType(): void {
    $source = uniqid(__FUNCTION__);
    $sampleData = [
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Organization'],
      ['contact_type' => 'Organization'],
      ['contact_type' => 'Household'],
    ];
    Contact::save(FALSE)
      ->addDefault('source', $source)
      ->setRecords($sampleData)
      ->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_type:label', 'COUNT(id) AS COUNT_id'],
          'where' => [['source', '=', $source]],
          'groupBy' => ['contact_type'],
        ],
      ],
      'display' => NULL,
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);
    $data = array_column($result->column('data'), 'COUNT_id', 'contact_type:label');
    $this->assertSame(3, $data['Individual']);
    $this->assertSame(2, $data['Organization']);
    $this->assertSame(1, $data['Household']);
  }

  public function testGroupByAddress(): void {
    $source = uniqid(__FUNCTION__);
    $sampleData = [
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Individual'],
      ['contact_type' => 'Organization'],
      ['contact_type' => 'Organization'],
      ['contact_type' => 'Household'],
    ];
    Contact::save(FALSE)
      ->addDefault('source', $source)
      ->setRecords($sampleData)
      ->addChain('address', Address::create()
        ->addValue('contact_id', '$id')
        ->addValue('street_address', '123')
      )
      ->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'COUNT(id) AS COUNT_id',
            'Contact_Address_contact_id_01.street_address',
            'GROUP_CONCAT(DISTINCT sort_name) AS GROUP_CONCAT_sort_name',
            'GROUP_CONCAT(DISTINCT contact_type:label) AS GROUP_CONCAT_contact_type_label',
            'GROUP_CONCAT(DISTINCT contact_sub_type:label) AS GROUP_CONCAT_contact_sub_type_label',
          ],
          'where' => [
            ['source', '=', $source],
          ],
          'groupBy' => [
            'Contact_Address_contact_id_01.street_address',
          ],
          'join' => [
            [
              'Address AS Contact_Address_contact_id_01',
              'LEFT',
              ['id', '=', 'Contact_Address_contact_id_01.contact_id'],
              ['Contact_Address_contact_id_01.is_primary', '=', TRUE],
            ],
          ],
        ],
      ],
      'display' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertSame(6, $result[0]['data']['COUNT_id']);
    $this->assertSame('123', $result[0]['data']['Contact_Address_contact_id_01.street_address']);
    sort($result[0]['data']['GROUP_CONCAT_contact_type_label']);
    $this->assertEquals(['Household', 'Individual', 'Organization'], $result[0]['data']['GROUP_CONCAT_contact_type_label']);
  }

  public function testGroupByFunction(): void {
    $source = uniqid(__FUNCTION__);
    $sampleData = [
      ['birth_date' => '2009-02-05'],
      ['birth_date' => '1999-02-22'],
      ['birth_date' => '2012-05-06'],
    ];
    Contact::save(FALSE)
      ->addDefault('source', $source)
      ->setRecords($sampleData)
      ->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['COUNT(id) AS COUNT_id'],
          'where' => [['source', '=', $source]],
          'groupBy' => ['MONTH(birth_date)'],
        ],
      ],
      'display' => NULL,
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $data = array_column($result->column('data'), 'COUNT_id');
    sort($data);
    $this->assertEquals([1, 2], $data);
  }

  public function testContributionCurrency():void {
    $cid = $this->saveTestRecords('Contact', ['records' => 3])->column('id');
    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['total_amount' => 100, 'currency' => 'GBP', 'contact_id' => $cid[0]],
        ['total_amount' => 200, 'currency' => 'USD', 'contact_id' => $cid[1]],
        ['total_amount' => 500, 'currency' => 'JPY', 'contact_id' => $cid[2]],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          // Include `id` column so the `sort` works
          'select' => ['total_amount', 'id'],
          'where' => [['id', 'IN', $contributions->column('id')]],
        ],
      ],
      'display' => NULL,
      'sort' => [['id', 'DESC']],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // Currency should have been fetched automatically and used to format the value
    $this->assertSame('GBP', $result[2]['data']['currency']);
    $this->assertSame('£100.00', $result[2]['columns'][0]['val']);

    $this->assertSame('USD', $result[1]['data']['currency']);
    $this->assertSame('$200.00', $result[1]['columns'][0]['val']);

    $this->assertSame('JPY', $result[0]['data']['currency']);
    $this->assertSame('¥500', $result[0]['columns'][0]['val']);

    // Now do a search for the contribution line-items
    $params['savedSearch'] = [
      'api_entity' => 'LineItem',
      'api_params' => [
        'version' => 4,
        'select' => ['line_total', 'id'],
        'where' => [['contribution_id', 'IN', $contributions->column('id')]],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // An automatic join should have been added to fetch the contribution currency
    $this->assertSame('GBP', $result[2]['data']['contribution_id.currency']);
    $this->assertSame('£100.00', $result[2]['columns'][0]['val']);

    $this->assertSame('USD', $result[1]['data']['contribution_id.currency']);
    $this->assertSame('$200.00', $result[1]['columns'][0]['val']);

    $this->assertSame('JPY', $result[0]['data']['contribution_id.currency']);
    $this->assertSame('¥500', $result[0]['columns'][0]['val']);

    // Now try it via joins
    $params['savedSearch'] = [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['line_item.line_total', 'id'],
        'where' => [['contribution.id', 'IN', $contributions->column('id')]],
        'join' => [
          ['Contribution AS contribution', 'INNER', ['id', '=', 'contribution.contact_id']],
          ['LineItem AS line_item', 'INNER', ['contribution.id', '=', 'line_item.contribution_id']],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // The parent join should have been used rather than adding an unnecessary implicit join
    $this->assertSame('GBP', $result[2]['data']['contribution.currency']);
    $this->assertSame('£100.00', $result[2]['columns'][0]['val']);

    $this->assertSame('USD', $result[1]['data']['contribution.currency']);
    $this->assertSame('$200.00', $result[1]['columns'][0]['val']);

    $this->assertSame('JPY', $result[0]['data']['contribution.currency']);
    $this->assertSame('¥500', $result[0]['columns'][0]['val']);
  }

  public function testContributionAggregateCurrency():void {
    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['total_amount' => 100, 'currency' => 'GBP'],
        ['total_amount' => 150, 'currency' => 'USD'],
        ['total_amount' => 500, 'currency' => 'JPY'],
        ['total_amount' => 250, 'currency' => 'USD'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => ['SUM(total_amount) AS total', 'COUNT(id) AS count', 'currency'],
          'where' => [['id', 'IN', $contributions->column('id')]],
          'groupBy' => ['currency'],
        ],
      ],
      'display' => NULL,
      'sort' => [['currency', 'ASC']],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // Currency should have been used to format the aggregated values
    $this->assertSame('GBP', $result[0]['data']['currency']);
    $this->assertSame('£100.00', $result[0]['columns'][0]['val']);
    $this->assertSame(1, $result[0]['columns'][1]['val']);

    $this->assertSame('JPY', $result[1]['data']['currency']);
    $this->assertSame('¥500', $result[1]['columns'][0]['val']);
    $this->assertSame(1, $result[1]['columns'][1]['val']);

    $this->assertSame('USD', $result[2]['data']['currency']);
    $this->assertSame('$400.00', $result[2]['columns'][0]['val']);
    $this->assertSame(2, $result[2]['columns'][1]['val']);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => ['SUM(line_item.line_total) AS total', 'id'],
          'where' => [['id', 'IN', $contributions->column('id')]],
          'groupBy' => ['id'],
          'join' => [
            ['LineItem AS line_item', 'INNER', ['id', '=', 'line_item.contribution_id']],
          ],
        ],
      ],
      'display' => NULL,
      'sort' => [['id', 'ASC']],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(4, $result);

    // Currency should have been used to format the aggregated values
    $this->assertSame('GBP', $result[0]['data']['currency']);
    $this->assertSame('£100.00', $result[0]['columns'][0]['val']);

    $this->assertSame('USD', $result[1]['data']['currency']);
    $this->assertSame('$150.00', $result[1]['columns'][0]['val']);

    $this->assertSame('JPY', $result[2]['data']['currency']);
    $this->assertSame('¥500', $result[2]['columns'][0]['val']);

    $this->assertSame('USD', $result[3]['data']['currency']);
    $this->assertSame('$250.00', $result[3]['columns'][0]['val']);
  }

  public function testCustomFieldCurrency(): void {
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Participant',
      'name' => 'test_part_grp',
      'title' => 'Test Participant Group',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_part_grp',
      'name' => 'custom_currency',
      'label' => 'Custom Currency',
      'data_type' => 'Currency',
      'html_type' => 'Select',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_part_grp',
      'name' => 'custom_money_custom',
      'label' => 'Custom Money Custom',
      'data_type' => 'Money',
      'html_type' => 'Text',
      'control_field' => 'test_part_grp.custom_currency',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_part_grp',
      'name' => 'custom_money_core',
      'label' => 'Custom Money Core',
      'data_type' => 'Money',
      'html_type' => 'Text',
      'control_field' => 'fee_currency',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_part_grp',
      'name' => 'custom_money_default',
      'label' => 'Custom Money Default',
      'data_type' => 'Money',
      'html_type' => 'Text',
    ]);

    $contactId = $this->createTestRecord('Contact', ['contact_type' => 'Individual'])['id'];
    $eventId = $this->createTestRecord('Event', ['title' => 'Test Event'])['id'];

    $participants = $this->saveTestRecords('Participant', [
      'records' => [
        [
          'contact_id' => $contactId,
          'event_id' => $eventId,
          'fee_currency' => 'GBP',
          'test_part_grp.custom_currency' => 'JPY',
          'test_part_grp.custom_money_custom' => 500,
          'test_part_grp.custom_money_core' => 300,
          'test_part_grp.custom_money_default' => 200,
        ],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Participant',
        'api_params' => [
          'version' => 4,
          'select' => [
            'test_part_grp.custom_money_custom',
            'test_part_grp.custom_money_core',
            'test_part_grp.custom_money_default',
            'id',
          ],
          'where' => [['id', 'IN', $participants->column('id')]],
        ],
      ],
      'display' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);

    // 1. Custom money field controlled by another custom Currency field (JPY -> ¥500)
    $this->assertSame('JPY', $result[0]['data']['test_part_grp.custom_currency']);
    $this->assertSame('¥500', $result[0]['columns'][0]['val']);

    // 2. Custom money field controlled by core fee_currency field (GBP -> £300.00)
    $this->assertSame('GBP', $result[0]['data']['fee_currency']);
    $this->assertSame('£300.00', $result[0]['columns'][1]['val']);

    // 3. Custom money field with no control field (uses default currency -> $200.00)
    $this->assertSame('$200.00', $result[0]['columns'][2]['val']);
  }

  public function testTally(): void {
    // Really long custom group name - testing to see if tally works with > 64 character column keys
    $groupName = str_repeat('a', 63);
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Individual',
      'name' => $groupName,
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => $groupName,
      'label' => 'text',
      'html_type' => 'Text',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => $groupName,
      'label' => 'colors',
      'html_type' => 'Select',
      'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
    ]);

    $contacts = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'A', 'last_name' => 'A', 'birth_date' => 'now - 20 year 1 month', "$groupName.text" => 'aa'],
        ['first_name' => 'B', 'last_name' => 'B', "$groupName.colors" => 'b'],
        ['first_name' => 'C', 'last_name' => 'C', 'birth_date' => 'now - 19 year 1 month'],
      ],
    ]);

    $this->createTestRecord('SavedSearch', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'api_entity' => 'Individual',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'first_name',
          'last_name',
          'age_years',
          "$groupName.text",
          "$groupName.colors:label",
        ],
        'where' => [
          ['id', 'IN', $contacts->column('id')],
        ],
      ],
    ]);
    $this->createTestRecord('SearchDisplay', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'saved_search_id.name' => __FUNCTION__,
      'type' => 'table',
      'settings' => [
        'description' => NULL,
        'sort' => [
          ['last_name', 'DESC'],
        ],
        'limit' => 50,
        'pager' => [],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'id',
            'label' => 'ID',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'COUNT',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'first_name',
            'label' => 'First Name',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'MIN',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'last_name',
            'label' => 'Last Name',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_CONCAT',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'age_years',
            'label' => 'Age',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'AVG',
            ],
          ],
          [
            'type' => 'field',
            'key' => "$groupName.text",
            'label' => 'Text',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'MIN',
            ],
          ],
          [
            'type' => 'field',
            'key' => "$groupName.colors:label",
            'label' => 'Text',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'MAX',
            ],
          ],
        ],
        'actions' => TRUE,
        'tally' => [
          'label' => 'Total',
        ],
      ],
    ]);

    $tally = SearchDisplay::run(FALSE)
      ->setReturn('tally')
      ->setDisplay(__FUNCTION__)
      ->setSavedSearch(__FUNCTION__)
      ->execute()->single();

    $this->assertSame('3', $tally['id']);
    $this->assertSame('A', $tally['first_name']);
    $this->assertSame(['A', 'B', 'C'], $tally['last_name']);
    $this->assertSame('18.5', $tally['age_years']);
    $this->assertSame('aa', $tally["$groupName.text"]);
    $this->assertSame('Blue', $tally["$groupName.colors:label"]);
  }

  /**
   * Tally a search whose select contains several to-many columns sharing the
   * same alias.
   *
   * When more than one field is pulled through a to-many join, SearchKit emits
   * each as `GROUP_CONCAT(...) AS GROUP_CONCAT_` - i.e. with the same alias. The
   * tally wraps the search as a derived table, where MySQL forbids duplicate
   * column names (error 1060). The duplicate, un-tallied columns must not prevent
   * the base-entity COUNT from being tallied.
   *
   * @throws \CRM_Core_Exception
   */
  public function testTallyWithDuplicateGroupConcatAlias(): void {
    $lastName = uniqid(__FUNCTION__);
    $contacts = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'A', 'last_name' => $lastName],
        ['first_name' => 'B', 'last_name' => $lastName],
        ['first_name' => 'C', 'last_name' => $lastName],
      ],
    ]);
    // Give some contacts >1 email so the to-many join multiplies the joined rows.
    $this->saveTestRecords('Email', [
      'records' => [
        ['contact_id' => $contacts[0]['id'], 'email' => 'a1@example.com', 'location_type_id' => 1],
        ['contact_id' => $contacts[0]['id'], 'email' => 'a2@example.com', 'location_type_id' => 2],
        ['contact_id' => $contacts[1]['id'], 'email' => 'b1@example.com', 'location_type_id' => 1],
      ],
    ]);

    $this->createTestRecord('SavedSearch', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => [
          'id',
          'display_name',
          // Two aggregated to-many columns emitted with the SAME alias, exactly
          // as SearchKit does for plain fields selected through a to-many join.
          'GROUP_CONCAT(DISTINCT Contact_Email_email_01.email) AS GROUP_CONCAT_',
          'GROUP_CONCAT(DISTINCT Contact_Email_email_01.location_type_id) AS GROUP_CONCAT_',
        ],
        'join' => [
          [
            'Email AS Contact_Email_email_01',
            'LEFT',
            ['id', '=', 'Contact_Email_email_01.contact_id'],
          ],
        ],
        'where' => [
          ['id', 'IN', $contacts->column('id')],
        ],
        'groupBy' => ['id'],
      ],
    ]);
    $this->createTestRecord('SearchDisplay', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'saved_search_id.name' => __FUNCTION__,
      'type' => 'table',
      'settings' => [
        'limit' => 50,
        'pager' => [],
        'columns' => [
          [
            'type' => 'field',
            'key' => 'id',
            'label' => 'ID',
            'sortable' => TRUE,
            // Only the base id is tallied; the duplicate-aliased columns are not.
            'tally' => ['fn' => 'COUNT'],
          ],
          [
            'type' => 'field',
            'key' => 'display_name',
            'label' => 'Name',
            'sortable' => TRUE,
          ],
        ],
        'actions' => TRUE,
        'tally' => ['label' => 'Total'],
      ],
    ]);

    $tally = SearchDisplay::run(FALSE)
      ->setReturn('tally')
      ->setDisplay(__FUNCTION__)
      ->setSavedSearch(__FUNCTION__)
      ->execute()->single();

    // One row per contact (grouped by id), so COUNT is 3 - not the 4 joined
    // email rows.
    $this->assertSame('3', $tally['id']);
  }

  public function testTallyWithGroupBy(): void {
    \Civi::settings()->set('dateformatshortdate', '%m/%d/%Y');
    $contacts = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'A', 'last_name' => 'A'],
        ['first_name' => 'B', 'last_name' => 'B'],
        ['first_name' => 'C', 'last_name' => 'C'],
      ],
    ]);

    $this->createTestRecord('CustomGroup', [
      'extends' => 'Contribution',
      'name' => 'test_contrib_fields',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_contrib_fields',
      'label' => 'text',
      'html_type' => 'Text',
    ]);
    $this->createTestRecord('CustomField', [
      'custom_group_id.name' => 'test_contrib_fields',
      'label' => 'options',
      'html_type' => 'Select',
      'option_values' => ['r' => 'Red', 'g' => 'Green', 'b' => 'Blue'],
    ]);

    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['total_amount' => 100, 'contact_id' => $contacts[0]['id'], 'receive_date' => '2024-02-02', 'financial_type_id:name' => 'Donation', 'test_contrib_fields.text' => 'a', 'test_contrib_fields.options' => 'r'],
        ['total_amount' => 200, 'contact_id' => $contacts[0]['id'], 'receive_date' => '2021-02-02', 'financial_type_id:name' => 'Campaign Contribution', 'test_contrib_fields.text' => 'b', 'test_contrib_fields.options' => 'g'],
        ['total_amount' => 300, 'contact_id' => $contacts[1]['id'], 'receive_date' => '2022-02-02', 'financial_type_id:name' => 'Member Dues', 'test_contrib_fields.text' => 'c', 'test_contrib_fields.options' => 'b'],
        ['total_amount' => 400, 'contact_id' => $contacts[2]['id'], 'receive_date' => '2023-02-02', 'financial_type_id:name' => 'Donation', 'test_contrib_fields.text' => 'd', 'test_contrib_fields.options' => 'r'],
      ],
    ]);

    $this->createTestRecord('SavedSearch', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'api_entity' => 'Contribution',
      'api_params' => [
        'version' => 4,
        'select' => [
          'COUNT(id) AS COUNT_id',
          'GROUP_CONCAT(DISTINCT contact_id.sort_name) AS GROUP_CONCAT_contact_id_sort_name',
          'SUM(total_amount) AS SUM_total_amount',
          'GROUP_FIRST(receive_date ORDER BY receive_date ASC) AS GROUP_FIRST_receive_date',
          'GROUP_FIRST(financial_type_id:label ORDER BY receive_date ASC) AS GROUP_FIRST_financial_type_id_label',
          'GROUP_CONCAT(test_contrib_fields.text ORDER BY receive_date ASC) AS GROUP_CONCAT_test_contrib_fields_text',
          'GROUP_FIRST(test_contrib_fields.options:label ORDER BY receive_date ASC) AS GROUP_FIRST_test_contrib_fields_options_label',
        ],
        'where' => [
          ['id', 'IN', $contributions->column('id')],
        ],
        'groupBy' => [
          'contact_id',
        ],
      ],
    ]);

    $this->createTestRecord('SearchDisplay', [
      'name' => __FUNCTION__,
      'label' => __FUNCTION__,
      'saved_search_id.name' => __FUNCTION__,
      'type' => 'table',
      'settings' => [
        'description' => NULL,
        'sort' => [],
        'limit' => 50,
        'pager' => [],
        'placeholder' => 5,
        'columns' => [
          [
            'type' => 'field',
            'key' => 'COUNT_id',
            'label' => '(Count) Contribution ID',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'SUM',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_CONCAT_contact_id_sort_name',
            'label' => '(List) Contact Sort Name',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_CONCAT',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'SUM_total_amount',
            'label' => '(Sum) Total Amount',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'SUM',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_FIRST_receive_date',
            'label' => 'First Contribution Date',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_FIRST',
            ],
            'format' => 'dateformatshortdate',
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_FIRST_financial_type_id_label',
            'label' => '(First) Financial Type',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_FIRST',
              'rewrite' => '[GROUP_FIRST_financial_type_id_label], Innit',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_FIRST_test_contrib_fields_options_label',
            'label' => '(First) Options',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_FIRST',
            ],
          ],
          [
            'type' => 'field',
            'key' => 'GROUP_CONCAT_test_contrib_fields_text',
            'label' => '(List) Text',
            'sortable' => TRUE,
            'tally' => [
              'fn' => 'GROUP_FIRST',
            ],
          ],
        ],
        'actions' => TRUE,
        'tally' => [
          'label' => 'Total',
        ],
      ],
    ]);

    $tally = SearchDisplay::run(FALSE)
      ->setReturn('tally')
      ->setDisplay(__FUNCTION__)
      ->setSavedSearch(__FUNCTION__)
      ->execute()->single();

    $this->assertSame('4', $tally['COUNT_id']);
    $this->assertEquals(['A, A', 'B, B', 'C, C'], $tally['GROUP_CONCAT_contact_id_sort_name']);
    $this->assertSame('$1,000.00', $tally['SUM_total_amount']);
    $this->assertSame('02/02/2021', $tally['GROUP_FIRST_receive_date']);
    $this->assertSame('Donation, Innit', $tally['GROUP_FIRST_financial_type_id_label']);
    $this->assertSame('Blue', $tally['GROUP_FIRST_test_contrib_fields_options_label']);
    $this->assertSame('b', $tally['GROUP_CONCAT_test_contrib_fields_text']);
  }

  public function testContributionTotalCountWithTestAndTemplateContributions():void {
    // Add a source here for the where below, as if we use id, we get the test and template contributions
    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['is_test' => TRUE, 'source' => 'TestTemplate'],
        ['is_template' => TRUE, 'source' => 'TestTemplate'],
        ['source' => 'TestTemplate'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => ['id'],
          'where' => [['source', '=', 'TestTemplate']],
        ],
      ],
      'display' => [
        'settings' => [
          'columns' => [
            [
              'type' => 'field',
              'key' => 'id',
              'tally' => [
                'fn' => 'COUNT',
              ],
            ],
          ],
        ],
      ],
    ];

    $return = civicrm_api4('SearchDisplay', 'run', $params);
    $params['return'] = 'tally';
    $total = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertEquals($return->rowCount, $total[0]['id']);
  }

  public function testSelectEquations() {
    $activities = $this->saveTestRecords('Activity', [
      'records' => [
        ['duration' => 60],
        ['duration' => 120],
        ['duration' => 180],
      ],
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Activity',
        'api_params' => [
          'version' => 4,
          'select' => ['id', '(duration / 60)'],
          'where' => [['id', 'IN', $activities->column('id')]],
        ],
      ],
      'display' => NULL,
      'sort' => [['id', 'ASC']],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    $this->assertSame(1.0, $result[0]['columns'][1]['val']);
    $this->assertSame(2.0, $result[1]['columns'][1]['val']);
    $this->assertSame(3.0, $result[2]['columns'][1]['val']);
  }

  public function testSelectPseudoFields() {
    $activities = $this->saveTestRecords('Activity', [
      'records' => 2,
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Activity',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'NOW()', 'CURDATE()', 'result_row_num'],
          'where' => [['id', 'IN', $activities->column('id')]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'id',
              'label' => 'ID',
            ],
            [
              'type' => 'field',
              'key' => 'result_row_num',
              'label' => 'Row',
            ],
            [
              'type' => 'field',
              'key' => 'CURDATE()',
              'label' => 'Date',
            ],
            [
              'type' => 'field',
              'key' => 'NOW()',
              'label' => 'Date + Time',
            ],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    $date = date('Y-m-d');

    // Check CURDATE()
    $this->assertEquals($date, $result[0]['data']['CURDATE:']);
    $this->assertEquals($date, $result[1]['data']['CURDATE:']);
    $this->assertEquals(\CRM_Utils_Date::customFormat($date), $result[0]['columns'][2]['val']);
    $this->assertEquals(\CRM_Utils_Date::customFormat($date), $result[1]['columns'][2]['val']);

    // Check NOW()
    $this->assertStringStartsWith("$date ", $result[0]['data']['NOW:']);
    $this->assertStringStartsWith("$date ", $result[1]['data']['NOW:']);
    $this->assertEquals(\CRM_Utils_Date::customFormat($result[0]['data']['NOW:']), $result[0]['columns'][3]['val']);
    $this->assertEquals(\CRM_Utils_Date::customFormat($result[1]['data']['NOW:']), $result[1]['columns'][3]['val']);

    // Check result_row_num
    $this->assertSame(1, $result[0]['columns'][1]['val']);
    $this->assertSame(2, $result[1]['columns'][1]['val']);
  }

  public function testLinkConditions() {
    $activities = $this->saveTestRecords('Activity', [
      'records' => [
        ['activity_date_time' => 'now - 1 day'],
        ['activity_date_time' => 'now + 1 day'],
      ],
    ]);
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Activity',
        'api_params' => [
          'version' => 4,
          'select' => ['id'],
          'where' => [['id', 'IN', $activities->column('id')]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'sort' => [['id', 'ASC']],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'id',
              'label' => 'ID',
            ],
            [
              'type' => 'buttons',
              'links' => [
                [
                  'entity' => 'Activity',
                  'task' => 'update',
                  'icon' => 'fa-pencil',
                  'condition' => [
                    'activity_date_time',
                    '>',
                    'now',
                  ],
                ],
              ],
            ],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    // Link should appear for 2nd activity but not the first
    $this->assertCount(0, $result[0]['columns'][1]['links']);
    $this->assertCount(1, $result[1]['columns'][1]['links']);
  }

  /**
   * Test link condition with 'current_domain' substitution across ID, :name, and :label field formats.
   */
  public function testLinkConditionsCurrentDomain(): void {
    $otherDomain = $this->createTestRecord('Domain', ['name' => uniqid('Other Domain ')]);
    $navRecords = $this->saveTestRecords('Navigation', [
      'records' => [
        ['label' => 'Nav 1 Current Domain', 'domain_id' => \CRM_Core_Config::domainID()],
        ['label' => 'Nav 2 Other Domain', 'domain_id' => $otherDomain['id']],
      ],
    ]);

    foreach (['domain_id', 'domain_id:name', 'domain_id:label'] as $fieldKey) {
      $params = [
        'checkPermissions' => FALSE,
        'return' => 'page:1',
        'savedSearch' => [
          'api_entity' => 'Navigation',
          'api_params' => [
            'version' => 4,
            'select' => ['id', 'domain_id', 'domain_id:name', 'domain_id:label'],
            'where' => [['id', 'IN', $navRecords->column('id')]],
          ],
        ],
        'display' => [
          'type' => 'table',
          'label' => 'testDisplay',
          'settings' => [
            'actions' => TRUE,
            'pager' => [],
            'sort' => [['id', 'ASC']],
            'columns' => [
              [
                'type' => 'field',
                'key' => 'id',
                'label' => 'ID',
              ],
              [
                'type' => 'buttons',
                'links' => [
                  [
                    'entity' => 'Navigation',
                    'action' => 'update',
                    'text' => 'Edit',
                    'condition' => [
                      $fieldKey,
                      '=',
                      'current_domain',
                    ],
                  ],
                ],
              ],
            ],
          ],
        ],
      ];

      $result = civicrm_api4('SearchDisplay', 'run', $params);
      $this->assertCount(2, $result);

      // Link should appear for current domain record (row 0), but not other domain record (row 1)
      $this->assertCount(1, $result[0]['columns'][1]['links'], "Link should appear for current domain using field $fieldKey");
      $this->assertCount(0, $result[1]['columns'][1]['links'], "Link should not appear for other domain using field $fieldKey");

      // Invert operator to '!='
      $params['display']['settings']['columns'][1]['links'][0]['condition'][1] = '!=';
      $result = civicrm_api4('SearchDisplay', 'run', $params);
      $this->assertCount(0, $result[0]['columns'][1]['links'], "Link should not appear for current domain with != using field $fieldKey");
      $this->assertCount(1, $result[1]['columns'][1]['links'], "Link should appear for other domain with != using field $fieldKey");
    }
  }

  public function testLinksWithGroupBy() {
    $cid = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'A', 'last_name' => 'A'],
        ['first_name' => 'B', 'last_name' => 'B'],
        ['first_name' => 'C', 'last_name' => 'C'],
      ],
    ])->column('id');
    $eid = $this->saveTestRecords('Email', [
      'records' => [
        ['contact_id' => $cid[1]],
        ['contact_id' => $cid[1]],
        ['contact_id' => $cid[1]],
        ['contact_id' => $cid[0]],
      ],
    ])->column('id');
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'sort_name',
            'GROUP_CONCAT(Contact_Email_01.id) AS GROUP_CONCAT_email_id',
          ],
          'orderBy' => [],
          'where' => [
            ['id', 'IN', $cid],
          ],
          'groupBy' => [
            'id',
          ],
          'join' => [
            [
              'Email AS Contact_Email_01',
              'LEFT',
              [
                'Contact_Email_01.contact_id',
                '=',
                'id',
              ],
            ],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'sort' => [],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'sort_name',
              'label' => 'Contact Sort Name',
              'link' => [
                'entity' => 'Contact',
                'action' => 'view',
              ],
              'title' => 'View Contact',
            ],
            [
              'type' => 'field',
              'key' => 'GROUP_CONCAT_email_id',
              'label' => 'Email links',
              'link' => [
                'path' => 'test/email?id=[GROUP_CONCAT_email_id]',
              ],
            ],
            [
              'type' => 'field',
              'key' => 'id',
              'link' => [
                'path' => 'test/all-emails?ids=[GROUP_CONCAT_email_id]',
              ],
            ],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // First column: contact links. Should all be singular.
    $this->assertCount(1, $result[0]['columns'][0]['links']);
    $this->assertStringContainsString("id={$cid[0]}", $result[0]['columns'][0]['links'][0]['url']);
    $this->assertCount(1, $result[1]['columns'][0]['links']);
    $this->assertStringContainsString("id={$cid[1]}", $result[1]['columns'][0]['links'][0]['url']);
    $this->assertCount(1, $result[2]['columns'][0]['links']);
    $this->assertStringContainsString("id={$cid[2]}", $result[2]['columns'][0]['links'][0]['url']);

    // Second column: email links. Contains 1, 3 and 0 respectively
    $this->assertCount(1, $result[0]['columns'][1]['links']);
    $this->assertStringEndsWith("id={$eid[3]}", $result[0]['columns'][1]['links'][0]['url']);
    $this->assertCount(3, $result[1]['columns'][1]['links']);
    $this->assertStringEndsWith("id={$eid[0]}", $result[1]['columns'][1]['links'][0]['url']);
    $this->assertStringEndsWith("id={$eid[1]}", $result[1]['columns'][1]['links'][1]['url']);
    $this->assertStringEndsWith("id={$eid[2]}", $result[1]['columns'][1]['links'][2]['url']);
    $this->assertCount(0, $result[2]['columns'][1]['links'] ?? []);

    // Third column contains a compound link to all contact emails (comma separated)
    $this->assertCount(1, $result[0]['columns'][2]['links']);
    $this->assertStringEndsWith("ids={$eid[3]}", $result[0]['columns'][2]['links'][0]['url']);
    $this->assertCount(1, $result[1]['columns'][2]['links']);
    $this->assertStringEndsWith("ids={$eid[0]},{$eid[1]},{$eid[2]}", $result[1]['columns'][2]['links'][0]['url']);
    // Third column link is hidden because contact has no email
    $this->assertCount(0, $result[2]['columns'][2]['links'] ?? []);
  }

  public function testContactTypeIcons(): void {
    $this->createTestRecord('ContactType', [
      'label' => 'Star',
      'name' => 'Star',
      'parent_id:name' => 'Individual',
      'icon' => 'fa-star',
    ]);
    $this->createTestRecord('ContactType', [
      'label' => 'None',
      'name' => 'None',
      'parent_id:name' => 'Individual',
      'icon' => NULL,
    ]);

    $lastName = uniqid(__FUNCTION__);
    $sampleData = [
      [
        'first_name' => 'Starry',
        'contact_sub_type' => ['Star'],
      ],
      [
        'first_name' => 'No icon',
        'contact_sub_type' => ['None'],
      ],
      [
        'first_name' => 'Both',
        'contact_sub_type' => ['None', 'Star'],
      ],
    ];
    $records = $this->saveTestRecords('Contact', [
      'records' => $sampleData,
      'defaults' => ['last_name' => $lastName],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'last_name'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First',
              'type' => 'field',
              'icons' => [
                ['field' => 'contact_sub_type:icon'],
                ['field' => 'contact_type:icon'],
              ],
            ],
          ],
          'sort' => [
            ['sort_name', 'ASC'],
          ],
        ],
      ],
      'filters' => ['last_name' => $lastName],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // Contacts will be returned in order by sort_name
    $this->assertSame('Both', $result[0]['columns'][0]['val']);
    $this->assertSame('fa-star', $result[0]['columns'][0]['icons']['left'][0]);
    $this->assertSame('No icon', $result[1]['columns'][0]['val']);
    $this->assertSame('fa-user', $result[1]['columns'][0]['icons']['left'][0]);
    $this->assertSame('Starry', $result[2]['columns'][0]['val']);
    $this->assertSame('fa-star', $result[2]['columns'][0]['icons']['left'][0]);
  }

  public function testKeyIsReturned(): void {
    $contact = $this->createTestRecord('Contact');
    $id = $this->createTestRecord('Email', ['contact_id' => $contact['id']])['id'];
    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['email'],
          'where' => [
            ['id', 'IN', [$id]],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'actions' => TRUE,
          'columns' => [
            [
              'key' => 'email',
              'label' => 'Email',
              'type' => 'field',
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $this->assertEquals($id, $result[0]['key']);
  }

  public function testRunWithToolbar(): void {
    $params = [
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'contact_type'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'toolbar' => [
            [
              'entity' => 'Contact',
              'action' => 'add',
              'text' => 'Add Contact',
              'target' => 'crm-popup',
              'icon' => 'fa-plus',
              'style' => 'primary',
            ],
          ],
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First',
              'type' => 'field',
            ],
          ],
          'sort' => [],
        ],
      ],
      'filters' => ['contact_type' => 'Individual'],
    ];
    // No 'add contacts' permission == no "Add contacts" button
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = [
      'access CiviCRM',
      'administer search_kit',
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(0, $result->toolbar);
    // With 'add contacts' permission the button will be shown
    \CRM_Core_Config::singleton()->userPermissionClass->permissions[] = 'add contacts';
    // Clear getLinks cache after changing permissions
    \Civi::$statics = [];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result->toolbar);
    $menu = $result->toolbar[0];
    $this->assertSame('Add Contact', $menu['text']);
    $this->assertSame('fa-plus', $menu['icon']);
    $button = $menu['children'][0];
    $this->assertSame('fa-user', $button['icon']);
    $this->assertSame('Add Individual', $button['text']);
    $this->assertStringContainsString('=Individual', $button['url']);

    // Try with pseudoconstant (for proper test the label needs to be different from the name)
    ContactType::update(FALSE)
      ->addValue('label', 'Disorganization')
      ->addWhere('name', '=', 'Organization')
      ->execute();
    $params['filters'] = ['contact_type:label' => 'Disorganization'];
    // Use default label this time
    unset($params['display']['settings']['toolbar'][0]['text']);
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $menu = $result->toolbar[0];
    $this->assertSame('Add Disorganization', $menu['text']);
    $button = $menu['children'][0];
    $this->assertStringContainsString('=Organization', $button['url']);
    $this->assertSame('Add Disorganization', $button['text']);

    // Test legacy 'addButton' setting
    $params['display']['settings']['toolbar'] = NULL;
    $params['display']['settings']['addButton'] = [
      'path' => 'civicrm/test/url?test=[contact_type]',
      'text' => 'Test',
      'icon' => 'fa-old',
      'autoOpen' => TRUE,
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result->toolbar);
    $button = $result->toolbar[0];
    $this->assertStringContainsString('test=Organization', $button['url']);
    $this->assertTrue($button['autoOpen']);
  }

  /**
   * A toolbar link flagged with a "no results" condition should only appear in the
   * (single) `toolbar` array when the search has zero matching rows, and be excluded
   * from it otherwise - same array as every other toolbar button, just conditional.
   */
  public function testToolbarNoResultsCondition(): void {
    Contact::create(FALSE)
      ->addValue('first_name', 'ToolbarNoResultsTest')
      ->addValue('contact_type', 'Individual')
      ->execute();

    $params = [
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testNoResultsToolbar',
        'settings' => [
          'pager' => [],
          'toolbar' => [
            [
              'path' => 'civicrm/test/always',
              'text' => 'Always',
            ],
            [
              'path' => 'civicrm/test/no-results-only',
              'text' => 'Add New',
              'conditions' => [['no results', '=']],
            ],
          ],
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First',
              'type' => 'field',
            ],
          ],
          'sort' => [],
        ],
      ],
      'filters' => ['first_name' => 'NameThatDoesNotExistAnywhere123'],
    ];

    // No matching contacts: both buttons appear in the same toolbar array.
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(0, $result->rowCount);
    $this->assertCount(2, $result->toolbar);
    $this->assertSame('Always', $result->toolbar[0]['text']);
    $this->assertSame('Add New', $result->toolbar[1]['text']);

    // With matching contacts: the "no results" button is excluded from the toolbar.
    $params['filters'] = ['first_name' => 'ToolbarNoResultsTest'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertGreaterThan(0, $result->rowCount);
    $this->assertCount(1, $result->toolbar);
    $this->assertSame('Always', $result->toolbar[0]['text']);
  }

  /**
   * Ensure a multivalued field like contact_sub_type can still be used as a token
   * even though the filter operator will be CONTAINS.
   */
  public function testToolbarWithCustomLink(): void {
    $params = [
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'contact_type', 'contact_sub_type'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'toolbar' => [
            [
              'text' => 'Add Contact',
              'path' => 'civicrm/test/url?contact_type=[contact_type]&contact_sub_type=[contact_sub_type]',
            ],
          ],
          'columns' => [
            [
              'key' => 'first_name',
              'label' => 'First',
              'type' => 'field',
            ],
          ],
          'sort' => [],
        ],
      ],
      'filters' => [
        'contact_type' => 'Individual',
        'contact_sub_type' => 'Student',
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertStringEndsWith('contact_type=Individual&contact_sub_type=Student', $result->toolbar[0]['url']);
  }

  public static function toolbarLinkPermissions(): array {
    $sets = [];
    $sets[] = [
      'CONTAINS',
      ['access CiviCRM', 'administer CiviCRM'],
      ['access CiviCRM'],
      TRUE,
    ];
    $sets[] = [
      '=',
      ['access CiviCRM', 'administer CiviCRM'],
      ['access CiviCRM'],
      FALSE,
    ];
    $sets[] = [
      '!=',
      ['access CiviCRM', 'administer CiviCRM'],
      ['access CiviCRM'],
      TRUE,
    ];
    $sets[] = [
      'CONTAINS',
      ['access CiviCRM', 'administer CiviCRM'],
      [],
      FALSE,
    ];
    $sets[] = [
      '=',
      [],
      [],
      TRUE,
    ];
    return $sets;
  }

  /**
   * @dataProvider toolbarLinkPermissions
   */
  public function testToolbarLinksPermissionOperators($linkOperator, $linkPerms, $userPerms, $shouldBeVisible): void {
    $params = [
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'contact_type'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'toolbar' => [
            [
              'path' => '/test',
              'text' => 'Test',
              'condition' => [
                'check user permission',
                $linkOperator,
                $linkPerms,
              ],
            ],
          ],
          'columns' => [],
        ],
      ],
    ];
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = array_merge(['administer search_kit'], $userPerms);
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount((int) $shouldBeVisible, $result->toolbar);
  }

  /**
   * Test link condition with 'user_contact_id' substitution for scalar and array-valued operators.
   */
  public function testLinkConditionsUserContactId(): void {
    $myContactId = $this->createLoggedInUser();
    $otherContactId = $this->createTestRecord('Individual')['id'];

    $activities = $this->saveTestRecords('Activity', [
      'records' => [
        ['subject' => 'My Activity', 'source_contact_id' => $myContactId],
        ['subject' => 'Other Activity', 'source_contact_id' => $otherContactId],
      ],
      'defaults' => ['activity_type_id:name' => 'Meeting'],
    ]);

    foreach ([['=', 'user_contact_id'], ['IN', ['user_contact_id']]] as [$operator, $value]) {
      $params = [
        'return' => 'page:1',
        'checkPermissions' => FALSE,
        'savedSearch' => [
          'api_entity' => 'Activity',
          'api_params' => [
            'version' => 4,
            'select' => ['id', 'subject', 'source_contact_id'],
            'orderBy' => ['id' => 'ASC'],
            'where' => [['id', 'IN', $activities->column('id')]],
          ],
        ],
        'display' => [
          'type' => 'table',
          'label' => 'testUserContactId',
          'settings' => [
            'pager' => [],
            'sort' => [],
            'columns' => [
              ['type' => 'field', 'key' => 'subject', 'label' => 'Subject'],
              [
                'type' => 'links',
                'links' => [
                  [
                    'text' => 'My Activity Only',
                    'path' => 'civicrm/test',
                    'condition' => ['source_contact_id', $operator, $value],
                  ],
                ],
              ],
            ],
          ],
        ],
      ];
      $result = civicrm_api4('SearchDisplay', 'run', $params);
      $this->assertCount(1, $result[0]['columns'][1]['links'], "operator $operator: my activity should show the link");
      $this->assertCount(0, $result[1]['columns'][1]['links'], "operator $operator: other activity should not show the link");
    }
  }

  public function testRunWithEntityFile(): void {
    $cid = $this->createTestRecord('Contact')['id'];
    $notes = $this->saveTestRecords('Note', [
      'records' => 2,
      'defaults' => ['entity_table' => 'civicrm_contact', 'entity_id' => $cid],
    ])->column('id');

    foreach (['text/plain' => 'txt', 'image/png' => 'png', 'image/foo' => 'foo'] as $mimeType => $ext) {
      $file = $this->createTestRecord('File', [
        'file_name' => 'test_file.' . $ext,
        'mime_type' => $mimeType,
        'content' => 'hello',
      ]);
      $this->createTestRecord('EntityFile', [
        'file_id' => $file['id'],
        'entity_table' => 'civicrm_note',
        'entity_id' => $notes[0],
      ]);
    }

    $params = [
      'checkPermissions' => FALSE,
      'debug' => TRUE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Note',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'subject',
            'note',
            'note_date',
            'modified_date',
            'contact_id.sort_name',
            'GROUP_CONCAT(UNIQUE Note_EntityFile_File_01.file_name) AS GROUP_CONCAT_Note_EntityFile_File_01_file_name',
            'GROUP_CONCAT(UNIQUE Note_EntityFile_File_01.url) AS GROUP_CONCAT_Note_EntityFile_File_01_url',
            'GROUP_CONCAT(UNIQUE Note_EntityFile_File_01.icon) AS GROUP_CONCAT_Note_EntityFile_File_01_icon',
          ],
          'where' => [
            ['entity_id', 'IN', [$cid]],
            ['entity_table:name', '=', 'Contact'],
          ],
          'groupBy' => [
            'id',
          ],
          'join' => [
            [
              'File AS Note_EntityFile_File_01',
              'LEFT',
              'EntityFile',
              [
                'id',
                '=',
                'Note_EntityFile_File_01.entity_id',
              ],
              [
                'Note_EntityFile_File_01.entity_table',
                '=',
                "'civicrm_note'",
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'tesdDisplay',
        'settings' => [
          'limit' => 20,
          'pager' => TRUE,
          'actions' => TRUE,
          'columns' => [
            [
              'type' => 'field',
              'key' => 'id',
              'label' => 'ID',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'GROUP_CONCAT_Note_EntityFile_File_01_file_name',
              'label' => ts('Attachments'),
              'sortable' => TRUE,
              'link' => [
                'path' => '[GROUP_CONCAT_Note_EntityFile_File_01_url]',
                'entity' => '',
                'action' => '',
                'join' => '',
                'target' => '',
              ],
              'icons' => [
                [
                  'field' => 'Note_EntityFile_File_01.icon',
                  'side' => 'left',
                ],
                [
                  'icon' => 'fa-search',
                  'side' => 'right',
                  'if' => ['Note_EntityFile_File_01.is_image'],
                ],
              ],
              'cssRules' => [
                ['crm-image-popup', 'Note_EntityFile_File_01.is_image', '=', TRUE],
              ],
            ],
          ],
          'sort' => [
            ['id', 'ASC'],
          ],
        ],
      ],
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
    $this->assertEquals(['fa-file-text-o', 'fa-file-image-o', 'fa-file-image-o'], $result[0]['columns'][1]['icons']['left']);
    $this->assertEquals([NULL, 'fa-search', NULL], $result[0]['columns'][1]['icons']['right']);
    $this->assertEquals(['', 'crm-image-popup', ''], array_column($result[0]['columns'][1]['links'], 'style'));
    $this->assertEquals(['test_file.txt', 'test_file.png', 'test_file_foo.unknown'], array_column($result[0]['columns'][1]['links'], 'text'));
  }

  public function testRunWithAddressProximity(): void {
    require_once __DIR__ . '/../../../../../../../tests/phpunit/CRM/Utils/Geocode/TestProvider.php';
    $contact = $this->createTestRecord('Contact');
    $sampleData = [
      ['geo_code_1' => \CRM_Utils_Geocode_TestProvider::GEO_CODE_1, 'geo_code_2' => \CRM_Utils_Geocode_TestProvider::GEO_CODE_2],
      ['geo_code_1' => \CRM_Utils_Geocode_TestProvider::GEO_CODE_1 - .05, 'geo_code_2' => \CRM_Utils_Geocode_TestProvider::GEO_CODE_2 + .05],
      ['geo_code_1' => '0', 'geo_code_2' => '0'],
    ];
    $addresses = $this->saveTestRecords('Address', [
      'records' => $sampleData,
      'defaults' => ['contact_id' => $contact['id']],
    ])
      ->column('id');

    \Civi\Api4\Setting::set(FALSE)
      ->addValue('geoProvider', 'TestProvider')
      ->execute();

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Address',
        'api_params' => [
          'version' => 4,
          // Hack proximity into select clause to allow filter
          'select' => ['id', 'proximity'],
          'where' => [
            ['id', 'IN', $addresses],
          ],
        ],
      ],
      'display' => NULL,
      'filters' => ['proximity' => ['distance' => 1000, 'address' => \CRM_Utils_Geocode_TestProvider::ADDRESS]],
      'afform' => NULL,
      'debug' => TRUE,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);
  }

  public function testRunWithTags(): void {
    $contactId = $this->saveTestRecords('Contact', ['records' => 6])->column('id');
    $tags = $this->saveTestRecords('Tag', [
      'records' => [
        ['label' => uniqid('a')],
        ['label' => uniqid('b')],
      ],
    ]);
    $tagId = $tags->column('id');
    $this->saveTestRecords('EntityTag', [
      'records' => [
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[0]],
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[1]],
        ['entity_id' => $contactId[1], 'tag_id' => $tagId[0]],
        ['entity_id' => $contactId[2], 'tag_id' => $tagId[1]],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'result_row_num',
            'id',
            'sort_name',
            'GROUP_CONCAT(DISTINCT Contact_EntityTag_Tag_01.label) AS GROUP_CONCAT_Contact_EntityTag_Tag_01_label',
          ],
          'orderBy' => [],
          'where' => [
            ['id', 'IN', $contactId],
          ],
          'groupBy' => [
            'id',
          ],
          'join' => [
            [
              'Tag AS Contact_EntityTag_Tag_01',
              'LEFT',
              'EntityTag',
              [
                'id',
                '=',
                'Contact_EntityTag_Tag_01.entity_id',
              ],
              [
                'Contact_EntityTag_Tag_01.entity_table',
                '=',
                "'civicrm_contact'",
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'display' => NULL,
      'sort' => [
        ['id', 'ASC'],
      ],
      'limit' => 5,
      'debug' => TRUE,
    ];

    // Check row count
    $count = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertCount(6, $count);

    $result = civicrm_api4('SearchDisplay', 'run', ['return' => 'page:1'] + $params);
    $this->assertCount(5, $result);
    $row = $result->column('columns');

    $this->assertSame(1, $row[0][0]['val']);
    $this->assertEquals($tags->column('label'), $row[0][3]['val']);

    $this->assertSame(2, $row[1][0]['val']);
    $this->assertEquals([$tags[0]['label']], $row[1][3]['val']);

    $this->assertSame(3, $row[2][0]['val']);
    $this->assertEquals([$tags[1]['label']], $row[2][3]['val']);

    $this->assertSame(4, $row[3][0]['val']);
    $this->assertSame('', $row[3][3]['val']);
  }

  /**
   * Tests the `colors` column option: a companion GROUP_CONCAT'd color
   * expression should be reflected per-value in `columns[$index]['colors']`,
   * mirroring how `icons` already works.
   */
  public function testRunWithColorsColumn(): void {
    $contactId = $this->saveTestRecords('Contact', ['records' => 3])->column('id');
    $tags = $this->saveTestRecords('Tag', [
      'records' => [
        ['label' => uniqid('a'), 'color' => '#ff0000'],
        ['label' => uniqid('b'), 'color' => '#00ff00'],
      ],
    ]);
    $tagId = $tags->column('id');
    $this->saveTestRecords('EntityTag', [
      'records' => [
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[0]],
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[1]],
        ['entity_id' => $contactId[1], 'tag_id' => $tagId[0]],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'GROUP_CONCAT(DISTINCT Contact_EntityTag_Tag_01.label) AS GROUP_CONCAT_Contact_EntityTag_Tag_01_label',
            'GROUP_CONCAT(DISTINCT Contact_EntityTag_Tag_01.color) AS GROUP_CONCAT_Contact_EntityTag_Tag_01_color',
          ],
          'orderBy' => ['id' => 'ASC'],
          'where' => [
            ['id', 'IN', $contactId],
          ],
          'groupBy' => ['id'],
          'join' => [
            [
              'Tag AS Contact_EntityTag_Tag_01',
              'LEFT',
              'EntityTag',
              ['id', '=', 'Contact_EntityTag_Tag_01.entity_id'],
              ['Contact_EntityTag_Tag_01.entity_table', '=', "'civicrm_contact'"],
            ],
          ],
          'having' => [],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testColorsDisplay',
        'settings' => [
          'limit' => 20,
          'columns' => [
            ['type' => 'field', 'key' => 'id', 'label' => 'ID'],
            [
              'type' => 'field',
              'key' => 'GROUP_CONCAT_Contact_EntityTag_Tag_01_label',
              'label' => 'Tags',
              'colors' => [
                ['field' => 'GROUP_CONCAT_Contact_EntityTag_Tag_01_color'],
              ],
            ],
          ],
          'sort' => [['id', 'ASC']],
        ],
      ],
      'afform' => NULL,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(3, $result);

    // First contact has 2 tags with 2 different colors.
    $this->assertEqualsCanonicalizing(['#ff0000', '#00ff00'], $result[0]['columns'][1]['colors']);
    // Second contact has 1 tag with 1 color.
    $this->assertEquals(['#ff0000'], $result[1]['columns'][1]['colors']);
    // Third contact has no tags - colors is empty (consistent with how `icons` behaves).
    $this->assertEmpty($result[2]['columns'][1]['colors']);
  }

  public function testRunWithTagFilter(): void {
    $contactId = $this->saveTestRecords('Contact', ['records' => 6])->column('id');
    $tags = $this->saveTestRecords('Tag', [
      'records' => [
        ['label' => uniqid('a')],
        ['label' => uniqid('b')],
      ],
    ]);
    $tagId = $tags->column('id');
    $this->saveTestRecords('EntityTag', [
      'records' => [
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[0]],
        ['entity_id' => $contactId[0], 'tag_id' => $tagId[1]],
        ['entity_id' => $contactId[1], 'tag_id' => $tagId[0]],
        ['entity_id' => $contactId[2], 'tag_id' => $tagId[1]],
        ['entity_id' => $contactId[3], 'tag_id' => $tagId[0]],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'sort_name',
            'tags',
          ],
          'orderBy' => [],
          'where' => [
            ['id', 'IN', $contactId],
          ],
          'groupBy' => [
            'id',
          ],
        ],
      ],
      'display' => NULL,
      'sort' => [
        ['id', 'ASC'],
      ],
      'debug' => TRUE,
    ];

    $result = civicrm_api4('SearchDisplay', 'run', ['filters' => ['tags' => [$tagId[0]]]] + $params);
    $this->assertCount(3, $result);

    $result = civicrm_api4('SearchDisplay', 'run', ['filters' => ['tags' => [$tagId[1]]]] + $params);
    $this->assertCount(2, $result);

    $result = civicrm_api4('SearchDisplay', 'run', ['filters' => ['tags:name' => $tags->column('name')]] + $params);
    $this->assertCount(4, $result);
  }

  /**
   * Returns all contacts in VIEW mode but only specified contact for EDIT.
   *
   * @implements CRM_Utils_Hook::aclWhereClause
   *
   * @param int $type
   * @param array $tables
   * @param array $whereTables
   * @param int $contactID
   * @param string|null $where
   */
  public function aclViewAllEditOne(int $type, array &$tables, array &$whereTables, int &$contactID, ?string &$where): void {
    if ($type === \CRM_Core_Permission::VIEW) {
      $where = ' (1) ';
    }
    elseif ($type === \CRM_Core_Permission::EDIT) {
      $where = ' contact_a.id = ' . $this->allowedContactId;
    }
  }

  public function testFormatCustomData(): void {
    $this->createTestRecord('CustomGroup', [
      'extends' => 'Individual',
      'name' => 'test_person_fields',
    ]);
    $this->saveTestRecords('CustomField', [
      'defaults' => ['custom_group_id.name' => 'test_person_fields'],
      'records' => [
        ['html_type' => 'Text', 'name' => 'float', 'data_type' => 'Float'],
        ['html_type' => 'Text', 'name' => 'money', 'data_type' => 'Money'],
        ['html_type' => 'Radio', 'name' => 'bool', 'data_type' => 'Boolean'],
        ['html_type' => 'Select', 'name' => 'floatopts', 'data_type' => 'Float', 'option_values' => ['1' => 'One', '2' => 'Two']],
      ],
    ]);

    $lastName = uniqid(__FUNCTION__);
    $this->saveTestRecords('Individual', [
      'defaults' => ['last_name' => $lastName],
      'records' => [
        ['test_person_fields.float' => .1234567889, 'test_person_fields.money' => 12345678.89, 'test_person_fields.floatopts' => 2],
        ['test_person_fields.float' => 0, 'test_person_fields.money' => 1, 'test_person_fields.floatopts' => NULL],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Individual',
        'api_params' => [
          'version' => 4,
          'select' => ['test_person_fields.float', 'test_person_fields.money', 'test_person_fields.bool', 'test_person_fields.floatopts:label'],
          'where' => [
            ['last_name', '=', $lastName],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'columns' => [
            [
              'type' => 'field',
              'key' => 'test_person_fields.float',
              'format' => [
                \NumberFormatter::MAX_FRACTION_DIGITS => 5,
                \NumberFormatter::MIN_FRACTION_DIGITS => 2,
              ],
            ],
            [
              'type' => 'field',
              'key' => 'test_person_fields.money',
            ],
            [
              'type' => 'field',
              'key' => 'test_person_fields.bool',
            ],
            [
              'type' => 'field',
              'key' => 'test_person_fields.floatopts:label',
            ],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);

    $this->assertCount(2, $result);

    $this->assertSame('0.12346', $result[0]['columns'][0]['val']);
    $this->assertSame('$12,345,678.89', $result[0]['columns'][1]['val']);
    $this->assertSame('', $result[0]['columns'][2]['val']);
    $this->assertSame('Two', $result[0]['columns'][3]['val']);

    $this->assertSame('0.00', $result[1]['columns'][0]['val']);
    $this->assertSame('$1.00', $result[1]['columns'][1]['val']);
    $this->assertSame('', $result[1]['columns'][2]['val']);
    $this->assertSame('', $result[1]['columns'][3]['val']);
  }

  public function testManageOwn(): void {
    $config = \CRM_Core_Config::singleton();
    $savedSearchAPI = \Civi\Api4\SavedSearch::create(FALSE)
      ->addValue('name', ' API Test Search')
      ->addValue('api_entity', 'Contact')
      ->addValue('api_params', [
        'version' => 4,
        'select' => [
          'id',
          'sort_name',
          'contact_type:label',
          'contact_sub_type:label',
        ],
        'orderBy' => [],
        'where' => [['contact_type:name', '=', 'Individual']],
      ])
      ->addValue('created_id', 1)
      ->addValue('modified_id', 1)
      ->execute()->first();
    $savedSearchBAO = \CRM_Contact_BAO_SavedSearch::writeRecord([
      'check_permission' => FALSE,
      'name' => 'BAO Test Search',
      'created_id' => 1,
      'modified_id' => 1,
    ]);
    $config->userPermissionClass->permissions = [
      'access CiviCRM',
      'manage own search_kit',
    ];
    $this->createLoggedInUser();

    // Make sure a `manage own search_kit` user can't edit a SavedSearch owned by someone else using API4.
    $error = '';
    try {
      $result = \Civi\Api4\SavedSearch::update(TRUE)
        ->addValue('label', 'Update API Test Search')
        ->addWhere('id', '=', $savedSearchAPI['id'])
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    // Make sure a `manage own search_kit` user can't edit a SavedSearch owned by someone else using BAO.
    $error = '';
    try {
      \CRM_Contact_BAO_SavedSearch::writeRecord([
        'check_permission' => TRUE,
        'label' => 'Update BAO Test Search',
        'id' => $savedSearchBAO->id,
      ]);
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('permission', $error);

    // Make sure a `manage own search_kit` user can't delete a SavedSearch owned by someone else using API4.
    $error = '';
    try {
      $result = \Civi\Api4\SavedSearch::delete(TRUE)
        ->addWhere('id', '=', $savedSearchAPI['id'])
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('failed', $error);

    // Make sure a `manage own search_kit` user can't delete a SavedSearch owned by someone else using BAO.
    $error = '';
    try {
      \CRM_Contact_BAO_SavedSearch::deleteRecord([
        'check_permission' => TRUE,
        'id' => $savedSearchBAO->id,
      ]);
    }
    catch (UnauthorizedException $e) {
      $error = $e->getMessage();
    }
    $this->assertStringContainsString('permission', $error);

    $config->userPermissionClass->permissions = [
      'access CiviCRM',
      'administer search_kit',
    ];

    // Make sure a `administer search_kit` user can edit any SavedSearch record using API4.
    try {
      $result = \Civi\Api4\SavedSearch::update(TRUE)
        ->addValue('label', 'Update Test Search')
        ->addWhere('id', '=', $savedSearchAPI['id'])
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $this->fail();
    }

    // Make sure a `administer search_kit` user can edit any SavedSearch using BAO.
    try {
      \CRM_Contact_BAO_SavedSearch::writeRecord([
        'check_permission' => TRUE,
        'label' => 'Update BAO Test Search',
        'id' => $savedSearchBAO->id,
      ]);
    }
    catch (UnauthorizedException $e) {
      $this->fail();
    }

    // Make sure a `administer search_kit` user can delete any SavedSearch record using API4.
    try {
      $result = \Civi\Api4\SavedSearch::delete(TRUE)
        ->addWhere('id', '=', $savedSearchAPI['id'])
        ->execute();
    }
    catch (UnauthorizedException $e) {
      $this->fail();
    }

    // Make sure a `administer search_kit` user can delete any SavedSearch using BAO.
    try {
      \CRM_Contact_BAO_SavedSearch::deleteRecord([
        'check_permission' => TRUE,
        'id' => $savedSearchBAO->id,
      ]);
    }
    catch (UnauthorizedException $e) {
      $this->fail();
    }
  }

  public function testRunWithBooleanFunctionFilters(): void {
    $lastName = uniqid(__FUNCTION__);
    $cids = $this->saveTestRecords('Individual', [
      'records' => [
        [],
        [],
        ['phone_primary.phone' => '1234567890'],
        ['phone_primary.phone' => '2345678900'],
      ],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');

    $params = [
      'display' => NULL,
      'savedSearch' => [
        'api_entity' => 'Individual',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'last_name',
            'Contact_Phone_contact_id_01.phone',
            'ISNOTNULL(Contact_Phone_contact_id_01.id) AS notnull',
          ],
          'where' => [],
          'groupBy' => [],
          'join' => [
            [
              'Phone AS Contact_Phone_contact_id_01',
              'LEFT',
              [
                'id',
                '=',
                'Contact_Phone_contact_id_01.contact_id',
              ],
              [
                'Contact_Phone_contact_id_01.is_primary',
                '=',
                TRUE,
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'sort' => [
        ['id', 'ASC'],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params + [
      'filters' => ['last_name' => $lastName],
    ]);
    $this->assertCount(4, $result);
    $this->assertEquals($cids, $result->column('key'));

    $result = civicrm_api4('SearchDisplay', 'run', $params + [
      'filters' => ['last_name' => $lastName, 'notnull' => TRUE],
    ]);
    $this->assertCount(2, $result);
    $this->assertEquals([$cids[2], $cids[3]], $result->column('key'));

    $result = civicrm_api4('SearchDisplay', 'run', $params + [
      'filters' => ['last_name' => $lastName, 'notnull' => FALSE],
    ]);
    $this->assertCount(2, $result);
    $this->assertEquals([$cids[0], $cids[1]], $result->column('key'));
  }

  public function testGroupByCaseStatus(): void {
    $cases = $this->saveTestRecords('Case', [
      'records' => [
        ['status_id:name' => 'Open'],
        ['status_id:name' => 'Open'],
        ['status_id:name' => 'Closed'],
      ],
    ]);
    $caseIds = $cases->column('id');

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Case',
        'api_params' => [
          'version' => 4,
          'select' => [
            'COUNT(id) AS COUNT_id',
            'status_id:label',
          ],
          'orderBy' => [],
          'where' => [
            ['id', 'IN', $caseIds],
          ],
          'groupBy' => [
            'status_id',
          ],
          'join' => [],
          'having' => [],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'testDisplay',
        'settings' => [
          'actions' => TRUE,
          'pager' => [],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'COUNT_id',
              'label' => 'Count',
              'sortable' => TRUE,
            ],
          ],
          'sort' => [
            ['status_id:label', 'ASC'],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    $data = array_column($result->column('data'), 'COUNT_id', 'status_id:label');
    $this->assertSame(1, $data['Resolved']);
    $this->assertSame(2, $data['Ongoing']);
  }

  /**
   * Test that a display column's `format` key controls the date formatting.
   *
   * Verifies the feature introduced by commit 6281d10e: when a column carries
   * a `format` value (e.g. 'dateformatYear'), the Run action formats the date
   * using that named CiviCRM date-format setting instead of the site default.
   */
  public function testSelectableDateFormat(): void {
    $lastName = uniqid(__FUNCTION__);
    $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'Alice', 'last_name' => $lastName, 'birth_date' => '1985-03-15'],
        ['first_name' => 'Bob', 'last_name' => $lastName, 'birth_date' => '2001-11-07'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['first_name', 'birth_date'],
          'where' => [['last_name', '=', $lastName]],
          'orderBy' => ['first_name' => 'ASC'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'Test',
        'settings' => [
          'columns' => [
            [
              'type' => 'field',
              'key' => 'first_name',
              'label' => 'First Name',
            ],
            [
              'type' => 'field',
              'key' => 'birth_date',
              'label' => 'Birth Date',
              // Request year-only formatting via a named CiviCRM date setting.
              'format' => 'dateformatYear',
            ],
          ],
        ],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    // Column index 1 is the birth_date column.
    $this->assertSame('1985', $result[0]['columns'][1]['val']);
    $this->assertSame('2001', $result[1]['columns'][1]['val']);

    // Test with custom strftime format
    $params['display']['settings']['columns'][1]['format'] = '%Y-%m';
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame('1985-03', $result[0]['columns'][1]['val']);
    $this->assertSame('2001-11', $result[1]['columns'][1]['val']);
  }

  /**
   * Test that a Money column's `format` key can suppress the currency symbol.
   *
   * When format is empty (default) the value is formatted as currency.
   * When format is 'number' the value is formatted as a plain number
   * (same locale-aware formatting as a Float field, without the currency symbol).
   */
  public function testMoneyColumnFormat(): void {
    $lastName = uniqid(__FUNCTION__);
    $cid = $this->saveTestRecords('Individual', [
      'records' => [['first_name' => 'Donor', 'last_name' => $lastName]],
    ])->first()['id'];
    $this->saveTestRecords('Contribution', [
      'records' => [['contact_id' => $cid, 'total_amount' => 1234.56, 'financial_type_id:name' => 'Donation']],
    ]);

    $columnBase = [
      'type' => 'field',
      'key' => 'total_amount',
      'label' => 'Amount',
    ];

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => ['total_amount'],
          'where' => [['contact_id', '=', $cid]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => 'Test',
        'settings' => [
          'columns' => [$columnBase],
        ],
      ],
    ];

    // Default (currency) format: value should contain a currency symbol / code.
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $currencyFormatted = $result[0]['columns'][0]['val'];
    // The formatted currency string must differ from the bare numeric value.
    $this->assertNotEquals('1234.56', $currencyFormatted);

    // Number format: value should be a plain number without currency symbol.
    $params['display']['settings']['columns'] = [['format' => 'number'] + $columnBase];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(1, $result);
    $numberFormatted = $result[0]['columns'][0]['val'];

    $expected = \CRM_Utils_Number::formatLocaleNumeric('1234.56');
    $this->assertEquals($expected, $numberFormatted);

    // The two formats must produce different strings.
    $this->assertNotEquals($currencyFormatted, $numberFormatted);
  }

  /**
   * Test that filtering on a GROUP_FIRST date field works correctly.
   *
   * GROUP_FIRST uses SUBSTRING_INDEX(GROUP_CONCAT(...)) which returns dates as
   * a varchar string in "Y-m-d H:i:s" format. Filters applied via FormBuilder
   * must compare against this format, not the alternate "YmdHis" format.
   *
   * @see https://lab.civicrm.org/dev/core/-/work_items/6612
   * @see \Civi\Api4\Utils\FormattingUtil::formatInputValue
   */
  public function testGroupFirstDateFilter(): void {
    $contacts = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'Alpha', 'last_name' => uniqid('A')],
        ['first_name' => 'Beta', 'last_name' => uniqid('B')],
        ['first_name' => 'Gamma', 'last_name' => uniqid('C')],
      ],
    ]);

    // Alpha: Feb 2023 — excluded by filter > 2023-03-01
    // Beta:  Jun 2023 — included
    // Gamma: Sep 2023 — included
    $contributions = $this->saveTestRecords('Contribution', [
      'records' => [
        ['contact_id' => $contacts[0]['id'], 'total_amount' => 100, 'receive_date' => '2023-02-01', 'financial_type_id:name' => 'Donation'],
        ['contact_id' => $contacts[1]['id'], 'total_amount' => 200, 'receive_date' => '2023-06-01', 'financial_type_id:name' => 'Donation'],
        ['contact_id' => $contacts[2]['id'], 'total_amount' => 300, 'receive_date' => '2023-09-01', 'financial_type_id:name' => 'Donation'],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => [
            'contact_id',
            'GROUP_FIRST(receive_date ORDER BY receive_date ASC) AS GROUP_FIRST_receive_date',
            'SUM(total_amount) AS SUM_total_amount',
          ],
          'where' => [
            ['id', 'IN', $contributions->column('id')],
          ],
          'groupBy' => ['contact_id'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'limit' => 50,
          'pager' => [],
          'columns' => [
            ['type' => 'field', 'key' => 'contact_id', 'sortable' => TRUE],
            ['type' => 'field', 'key' => 'GROUP_FIRST_receive_date', 'sortable' => TRUE],
            ['type' => 'field', 'key' => 'SUM_total_amount', 'sortable' => TRUE],
          ],
        ],
      ],
      'filters' => ['GROUP_FIRST_receive_date' => ['>' => '2023-03-01']],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);

    // Only Beta (June) and Gamma (September) should be returned (after 2023-03-01).
    // Alpha (February) should be excluded.
    $this->assertCount(2, $result, 'Should return 2 groups (Beta and Gamma), not Alpha');

    $returnedContactIds = array_column(array_column($result->getArrayCopy(), 'data'), 'contact_id');
    $this->assertContains($contacts[1]['id'], $returnedContactIds, 'Beta (June 2023) should be included');
    $this->assertContains($contacts[2]['id'], $returnedContactIds, 'Gamma (September 2023) should be included');
    $this->assertNotContains($contacts[0]['id'], $returnedContactIds, 'Alpha (February 2023) should be excluded');
  }

  /**
   * Test filtering a hierarchical group SearchDisplay by title.
   *
   * Replicates issue where filtering by group title only returns matching top-level groups,
   * while matching child groups are dropped because their parent groups are excluded by the filter.
   */
  public function testHierarchicalGroupFilterByTitle(): void {
    $parentGroup = $this->createTestRecord('Group', [
      'title' => 'Parent Group ' . uniqid(),
    ]);
    $childGroup = $this->createTestRecord('Group', [
      'title' => 'Child Group ' . uniqid(),
      'parents' => [$parentGroup['id']],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Group',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'title', 'parents'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'hierarchical' => TRUE,
          'columns' => [
            ['type' => 'field', 'key' => 'title', 'sortable' => TRUE],
          ],
        ],
      ],
      'filters' => [
        'title' => $childGroup['title'],
      ],
    ];

    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $returnedIds = array_column(array_column($result->getArrayCopy(), 'data'), 'id');
    $this->assertContains($childGroup['id'], $returnedIds, 'Matching child group should be returned when filtering by title');
  }

  /**
   * Test row_count for a hierarchical SearchDisplay with multi-parent groups.
   */
  public function testHierarchicalMultiParentRowCount(): void {
    $prefix = uniqid(__FUNCTION__) . '_';
    $parent1 = $this->createTestRecord('Group', ['title' => $prefix . 'P1']);
    $parent2 = $this->createTestRecord('Group', ['title' => $prefix . 'P2']);
    $child = $this->createTestRecord('Group', [
      'title' => $prefix . 'Child',
      'parents' => [$parent1['id'], $parent2['id']],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Group',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'title'],
          'where' => [['id', 'IN', [$parent1['id'], $parent2['id'], $child['id']]]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'hierarchical' => TRUE,
          'limit' => 2,
          'columns' => [
            ['type' => 'field', 'key' => 'title', 'sortable' => TRUE],
          ],
        ],
      ],
    ];

    $page1 = civicrm_api4('SearchDisplay', 'run', ['return' => 'page:1'] + $params);
    $this->assertCount(2, $page1);

    $rowCount = civicrm_api4('SearchDisplay', 'run', ['return' => 'row_count'] + $params);
    $this->assertSame(4, $rowCount->count());
    $this->assertSame(0, $rowCount->countFetched());
  }

  public function testMultiEntityAndGroupByRowKeys(): void {
    $lastName = uniqid(__FUNCTION__);
    $cids = $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'Fred'],
        ['first_name' => 'Ford'],
      ],
      'defaults' => ['last_name' => $lastName],
    ])->column('id');

    $emailIds = $this->saveTestRecords('Email', [
      'records' => [
        ['contact_id' => $cids[0], 'email' => 'fred1@example.com'],
        ['contact_id' => $cids[0], 'email' => 'fred2@example.com'],
        ['contact_id' => $cids[1], 'email' => 'ford1@example.com'],
      ],
    ])->column('id');

    // 1. Group By contact_id.id (dev/core#6894): row.key, return:'id', and download rowKeys all use contact_id.id
    $groupedParams = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id.id', 'COUNT(id) AS COUNT_id'],
          'where' => [['contact_id.last_name', '=', $lastName]],
          'groupBy' => ['contact_id.id'],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'columns' => [
            ['type' => 'field', 'key' => 'contact_id.id', 'label' => 'Contact ID'],
            ['type' => 'field', 'key' => 'COUNT_id', 'label' => 'Emails'],
          ],
          'sort' => [['contact_id.id', 'ASC']],
        ],
      ],
    ];
    $groupedPage = civicrm_api4('SearchDisplay', 'run', $groupedParams + ['return' => 'page:1']);
    $this->assertSame($cids, $groupedPage->column('key'));
    $groupedIds = civicrm_api4('SearchDisplay', 'run', $groupedParams + ['return' => 'id']);
    $this->assertSame($cids, (array) $groupedIds);

    $groupedDownload = (array) civicrm_api4('SearchDisplay', 'download', $groupedParams + [
      'format' => 'array',
      'rowKeys' => [$cids[1]],
    ]);
    $this->assertCount(2, $groupedDownload);
    $this->assertSame($cids[1], $groupedDownload[1][0]);

    // 2. Multi-entity join without groupBy: composite row.key + in-row joined task link + download rowKeys
    $multiParams = [
      'checkPermissions' => FALSE,
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'Contact_Email_contact_id_01.email'],
          'where' => [['last_name', '=', $lastName]],
          'join' => [
            ['Email AS Contact_Email_contact_id_01', 'INNER', ['id', '=', 'Contact_Email_contact_id_01.contact_id']],
          ],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'actions' => TRUE,
          'actions_entities' => ['', 'Contact_Email_contact_id_01'],
          'columns' => [
            ['type' => 'field', 'key' => 'first_name', 'label' => 'First Name'],
            ['type' => 'field', 'key' => 'Contact_Email_contact_id_01.email', 'label' => 'Email'],
            [
              'type' => 'links',
              'links' => [
                ['entity' => 'Email', 'join' => 'Contact_Email_contact_id_01', 'task' => 'delete'],
              ],
            ],
          ],
          'sort' => [['Contact_Email_contact_id_01.id', 'ASC']],
        ],
      ],
    ];
    $expectedKeys = [
      "{$cids[0]},{$emailIds[0]}",
      "{$cids[0]},{$emailIds[1]}",
      "{$cids[1]},{$emailIds[2]}",
    ];
    $multiPage = civicrm_api4('SearchDisplay', 'run', $multiParams + ['return' => 'page:1']);
    $this->assertSame($expectedKeys, $multiPage->column('key'));
    $this->assertSame('Contact_Email_contact_id_01:delete', $multiPage[0]['columns'][2]['links'][0]['task']);

    $multiIds = civicrm_api4('SearchDisplay', 'run', $multiParams + ['return' => 'id']);
    $this->assertSame($expectedKeys, (array) $multiIds);

    $multiDownload = (array) civicrm_api4('SearchDisplay', 'download', $multiParams + [
      'format' => 'array',
      'rowKeys' => ["{$cids[0]},{$emailIds[1]}"],
    ]);
    $this->assertCount(2, $multiDownload);
    $this->assertSame('fred2@example.com', $multiDownload[1][1]);

    // 3. Task link on an aggregated join must NOT fall back to the main entity's task
    $aggLinkParams = $multiParams;
    $aggLinkParams['savedSearch']['api_params']['select'] = ['id', 'first_name', 'GROUP_CONCAT(Contact_Email_contact_id_01.email) AS emails'];
    $aggLinkParams['savedSearch']['api_params']['groupBy'] = ['id'];
    $aggLinkParams['display']['settings']['actions_entities'] = [''];
    $aggLinkParams['display']['settings']['columns'][1]['key'] = 'emails';
    $aggLinkParams['display']['settings']['sort'] = [['id', 'ASC']];
    $aggLinkPage = civicrm_api4('SearchDisplay', 'run', $aggLinkParams + ['return' => 'page:1']);
    $this->assertEmpty($aggLinkPage[0]['columns'][2]['links']);
  }

  /**
   * Search displays only show links whose routes the current user has permission to access.
   */
  public function testLinkRoutePermissions(): void {
    $this->createLoggedInUser();
    $contact = $this->createTestRecord('Individual', [
      'first_name' => 'RouteTest',
      'last_name' => uniqid(__FUNCTION__),
    ]);

    $params = [
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name', 'display_name'],
          'where' => [['id', '=', $contact['id']]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'label' => __FUNCTION__,
        'settings' => [
          'toolbar' => [
            [
              'path' => 'civicrm/admin/custom/group/edit',
              'text' => 'Restricted Toolbar',
            ],
            [
              'path' => 'https://example.com/toolbar',
              'text' => 'External Toolbar',
            ],
          ],
          'columns' => [
            [
              'key' => 'display_name',
              'type' => 'field',
              'link' => [
                'entity' => 'Contact',
                'action' => 'view',
              ],
            ],
            [
              'key' => 'first_name',
              'type' => 'field',
              'link' => [
                'path' => 'civicrm/admin/custom/group/edit?reset=1&id=[id]',
              ],
            ],
            [
              'type' => 'links',
              'links' => [
                [
                  'entity' => 'Contact',
                  'action' => 'view',
                  'text' => 'View Contact',
                ],
                [
                  'path' => 'civicrm/admin/custom/group/edit?reset=1&id=[id]',
                  'text' => 'Restricted Path',
                ],
                [
                  'path' => 'https://example.com/contact/[id]',
                  'text' => 'External Link',
                ],
              ],
            ],
          ],
        ],
      ],
    ];

    $permissionClass = \CRM_Core_Config::singleton()->userPermissionClass;

    // 1. User lacks both 'access CiviCRM' (Contact view route) and the custom group route's 'administer CiviCRM data' + 'access all custom data'
    $permissionClass->permissions = ['view all contacts', 'administer search_kit'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(['External Toolbar'], array_column($result->toolbar, 'text'));
    $this->assertArrayNotHasKey('links', $result[0]['columns'][0]);
    $this->assertArrayNotHasKey('links', $result[0]['columns'][1]);
    $this->assertSame(['External Link'], array_column($result[0]['columns'][2]['links'], 'text'));

    // 2. Granting 'access CiviCRM' reveals Contact view links, while custom group route remains hidden
    $permissionClass->permissions = ['access CiviCRM', 'view all contacts', 'administer search_kit'];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(['External Toolbar'], array_column($result->toolbar, 'text'));
    $this->assertCount(1, $result[0]['columns'][0]['links']);
    $this->assertArrayNotHasKey('links', $result[0]['columns'][1]);
    $this->assertSame(['View Contact', 'External Link'], array_column($result[0]['columns'][2]['links'], 'text'));

    // 3. Granting 'administer CiviCRM data' and 'access all custom data' reveals all links
    $permissionClass->permissions[] = 'administer CiviCRM data';
    $permissionClass->permissions[] = 'access all custom data';
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame(['Restricted Toolbar', 'External Toolbar'], array_column($result->toolbar, 'text'));
    $this->assertCount(1, $result[0]['columns'][0]['links']);
    $this->assertCount(1, $result[0]['columns'][1]['links']);
    $this->assertSame(['View Contact', 'Restricted Path', 'External Link'], array_column($result[0]['columns'][2]['links'], 'text'));

    // 4. checkPermissions => FALSE bypasses route permission checks
    $permissionClass->permissions = ['view all contacts', 'administer search_kit'];
    $result = civicrm_api4('SearchDisplay', 'run', ['checkPermissions' => FALSE] + $params);
    $this->assertSame(['Restricted Toolbar', 'External Toolbar'], array_column($result->toolbar, 'text'));
    $this->assertCount(1, $result[0]['columns'][0]['links']);
    $this->assertCount(1, $result[0]['columns'][1]['links']);
    $this->assertSame(['View Contact', 'Restricted Path', 'External Link'], array_column($result[0]['columns'][2]['links'], 'text'));
  }

  /**
   * A subsearch column is only embedded in rows that meet its conditions;
   * other rows show the empty_value placeholder.
   */
  public function testSubsearchConditions(): void {
    $lastName = uniqid(__FUNCTION__);
    $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'Alive', 'last_name' => $lastName, 'is_deceased' => FALSE],
        ['first_name' => 'Deceased', 'last_name' => $lastName, 'is_deceased' => TRUE],
      ],
    ]);

    $params = [
      'checkPermissions' => FALSE,
      'return' => 'page:1',
      'savedSearch' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'first_name'],
          'where' => [['last_name', '=', $lastName]],
        ],
      ],
      'display' => [
        'type' => 'table',
        'settings' => [
          'columns' => [
            [
              'type' => 'subsearch',
              'rewrite' => 'Emails of [first_name]',
              'empty_value' => 'No emails for [first_name]',
              // Condition field is not part of the search's select clause
              'conditions' => [['is_deceased', '=', FALSE]],
              'subsearch' => [
                'search' => 'TestSubsearch',
                'display' => 'TestSubsearchDisplay',
                'subsearch_mode' => 'collapsed',
                'filters' => [['subsearch_field' => 'contact_id', 'parent_field' => 'id']],
              ],
            ],
          ],
          'sort' => [['first_name', 'ASC']],
        ],
      ],
    ];
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertCount(2, $result);

    $shown = $result[0]['columns'][0];
    $this->assertSame('Emails of Alive', $shown['val']);
    $this->assertSame('TestSubsearch', $shown['subsearch']['search']);
    $this->assertSame(['contact_id' => $result[0]['data']['id']], $shown['subsearch']['filters']);

    $hidden = $result[1]['columns'][0];
    $this->assertSame('No emails for Deceased', $hidden['val']);
    $this->assertArrayNotHasKey('subsearch', $hidden);

    // Without a placeholder, the column is blank
    unset($params['display']['settings']['columns'][0]['empty_value']);
    $result = civicrm_api4('SearchDisplay', 'run', $params);
    $this->assertSame('', $result[1]['columns'][0]['val']);
    $this->assertArrayNotHasKey('subsearch', $result[1]['columns'][0]);
  }

}
