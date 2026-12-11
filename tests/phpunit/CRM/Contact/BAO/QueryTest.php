<?php

/**
 *  Include dataProvider for tests
 *
 * @group headless
 */
class CRM_Contact_BAO_QueryTest extends CiviUnitTestCase {

  use CRMTraits_Financial_FinancialACLTrait;
  use CRMTraits_Financial_PriceSetTrait;

  /**
   * @return array
   */
  public static function dataProvider(): array {
    return [
      //  Include static group 3
      [
        'fv' => ['group' => '3'],
        'id' => [
          '17',
          '18',
          '19',
          '20',
          '21',
          '22',
          '23',
          '24',
        ],
      ],
      //  Include static group 5
      [
        'fv' => ['group' => '5'],
        'id' => [
          '13',
          '14',
          '15',
          '16',
          '21',
          '22',
          '23',
          '24',
        ],
      ],
      //  Include static groups 3 and 5
      [
        'fv' => ['group' => ['3', '5']],
        'id' => [
          '13',
          '14',
          '15',
          '16',
          '17',
          '18',
          '19',
          '20',
          '21',
          '22',
          '23',
          '24',
        ],
      ],
      //  Include static groups 3 and 5 in legacy format
      [
        'fv' => ['group' => ['3' => 1, '5' => 1]],
        'id' => [
          '13',
          '14',
          '15',
          '16',
          '17',
          '18',
          '19',
          '20',
          '21',
          '22',
          '23',
          '24',
        ],
      ],
      //  Include tag 7
      [
        'fv' => ['tag' => '7'],
        'id' => [
          '11',
          '12',
          '15',
          '16',
          '19',
          '20',
          '23',
          '24',
        ],
      ],
      //  Include tag 9
      [
        'fv' => ['tag' => ['9' => 1]],
        'id' => [
          '10',
          '12',
          '14',
          '16',
          '18',
          '20',
          '22',
          '24',
          '25',
          '26',
        ],
      ],
      //  Include tags 7 and 9
      [
        'fv' => ['tag' => ['7', '9']],
        'id' => [
          '10',
          '11',
          '12',
          '14',
          '15',
          '16',
          '18',
          '19',
          '20',
          '22',
          '23',
          '24',
          '25',
          '26',
        ],
      ],
      //  Include tags 7 and 10
      [
        'fv' => ['tag' => ['7', '10']],
        'id' => [
          '11',
          '12',
          '15',
          '16',
          '19',
          '20',
          '23',
          '24',
          '25',
          '26',
        ],
      ],
      //  Include tags 10 and 11
      [
        'fv' => ['tag' => ['10', '11']],
        'id' => [
          '25',
          '26',
        ],
      ],
      // gender_id 1 = 'Female'
      [
        'fv' => ['gender_id' => 1],
        'id' => ['9', '20', '22'],
      ],
      // prefix_id 2 = 'Ms.'
      [
        'fv' => ['prefix_id' => 2],
        'id' => ['10', '13'],
      ],
      // suffix_id 6 = 'V'
      [
        'fv' => ['suffix_id' => 6],
        'id' => ['16', '19', '20', '21'],
      ],
    ];
  }

  /**
   * Clean up after test.
   *
   * @throws \CRM_Core_Exception
   */
  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $tablesToTruncate = [
      'civicrm_group_contact',
      'civicrm_group',
      'civicrm_saved_search',
      'civicrm_entity_tag',
      'civicrm_tag',
      'civicrm_contact',
      'civicrm_address',
    ];
    $this->quickCleanup($tablesToTruncate);
    parent::tearDown();
  }

  /**
   *  Test CRM_Contact_BAO_Query::searchQuery().
   *
   * @dataProvider dataProvider
   *
   * @param array $formValues
   * @param array $ids
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearch(array $formValues, array $ids): void {
    $savedSearch4 = $this->callAPISuccess('SavedSearch', 'create', ['form_values' => 'a:9:{s:5:"qfKey";s:32:"0123456789abcdef0123456789abcdef";s:13:"includeGroups";a:1:{i:0;s:1:"3";}s:13:"excludeGroups";a:0:{}s:11:"includeTags";a:0:{}s:11:"excludeTags";a:0:{}s:4:"task";s:2:"14";s:8:"radio_ts";s:6:"ts_all";s:14:"customSearchID";s:1:"4";s:17:"customSearchClass";s:36:"CRM_Contact_Form_Search_Custom_Group";}'])['id'];
    $savedSearch6 = $this->callAPISuccess('SavedSearch', 'create', ['form_values' => 'a:9:{s:5:"qfKey";s:32:"0123456789abcdef0123456789abcdef";s:13:"includeGroups";a:1:{i:0;s:1:"3";}s:13:"excludeGroups";a:0:{}s:11:"includeTags";a:0:{}s:11:"excludeTags";a:0:{}s:4:"task";s:2:"14";s:8:"radio_ts";s:6:"ts_all";s:14:"customSearchID";s:1:"4";s:17:"customSearchClass";s:36:"CRM_Contact_Form_Search_Custom_Group";}'])['id'];

    $tag7 = $this->ids['Tag'][7] = $this->tagCreate(['name' => 'Test Tag 7', 'description' => 'Test Tag 7'])['id'];
    $tag9 = $this->ids['Tag'][9] = $this->tagCreate(['name' => 'Test Tag 9', 'description' => 'Test Tag 9'])['id'];
    $tag10 = $this->ids['Tag'][10] = $this->tagCreate(['name' => 'Test Tag 10', 'description' => 'Test Tag 10', 'parent_id' => $tag9])['id'];
    $tag11 = $this->ids['Tag'][11] = $this->tagCreate(['name' => 'Test Tag 11', 'description' => 'Test Tag 11', 'parent_id' => $tag10])['id'];

    $groups = [
      3 => ['name' => 'Test Group 3'],
      4 => ['name' => 'Test Smart Group 4', 'saved_search_id' => $savedSearch4],
      5 => ['name' => 'Test Group 5'],
      6 => ['name' => 'Test Smart Group 6', 'saved_search_id' => $savedSearch6],
    ];

    foreach ($groups as $id => $group) {
      $this->ids['Group'][$id] = $this->groupCreate(array_merge($group, ['title' => $group['name']]));
    }
    $individuals = [
      ['first_name' => 'Test', 'last_name' => 'Test Contact 9', 'gender_id' => 1, 'prefix_id' => 1, 'suffix_id' => 1],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 10', 'gender_id' => 2, 'prefix_id' => 2, 'suffix_id' => 2, 'api.entity_tag.create' => ['tag_id' => $tag9]],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 11', 'gender_id' => 3, 'prefix_id' => 3, 'suffix_id' => 3, 'api.entity_tag.create' => ['tag_id' => $tag7]],
      [
        'first_name' => 'Test',
        'last_name' => 'Test Contact 12',
        'gender_id' => 3,
        'prefix_id' => 4,
        'suffix_id' => 4,
        'api.entity_tag.create' => ['tag_id' => $tag9],
        'api.entity_tag.create.2' => ['tag_id' => $tag7],
      ],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 13', 'gender_id' => 2, 'prefix_id' => 2, 'suffix_id' => 2],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 14', 'gender_id' => 3, 'prefix_id' => 4, 'suffix_id' => 4, 'api.entity_tag.create' => ['tag_id' => $tag9]],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 15', 'gender_id' => 3, 'prefix_id' => 4, 'suffix_id' => 5, 'api.entity_tag.create' => ['tag_id' => $tag7]],
      [
        'first_name' => 'Test',
        'last_name' => 'Test Contact 16',
        'gender_id' => 3,
        'prefix_id' => 4,
        'suffix_id' => 6,
        'api.entity_tag.create' => ['tag_id' => $tag9],
        'api.entity_tag.create.2' => ['tag_id' => $tag7],
      ],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 17', 'gender_id' => 2, 'prefix_id' => 4, 'suffix_id' => 7],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 18', 'gender_id' => 2, 'prefix_id' => 4, 'suffix_id' => 4, 'api.entity_tag.create' => ['tag_id' => $tag9]],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 19', 'gender_id' => 2, 'prefix_id' => 4, 'suffix_id' => 6, 'api.entity_tag.create.2' => ['tag_id' => $tag7]],
      [
        'first_name' => 'Test',
        'last_name' => 'Test Contact 20',
        'gender_id' => 1,
        'prefix_id' => 4,
        'suffix_id' => 6,
        'api.entity_tag.create' => ['tag_id' => $tag9],
        'api.entity_tag.create.2' => ['tag_id' => $tag7],
      ],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 21', 'gender_id' => 3, 'prefix_id' => 1, 'suffix_id' => 6],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 22', 'gender_id' => 1, 'prefix_id' => 1, 'suffix_id' => 1, 'api.entity_tag.create' => ['tag_id' => $tag9]],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 23', 'gender_id' => 3, 'prefix_id' => 1, 'suffix_id' => 1, 'api.entity_tag.create' => ['tag_id' => $tag7]],
      [
        'first_name' => 'Test',
        'last_name' => 'Test Contact 24',
        'gender_id' => 3,
        'prefix_id' => 3,
        'suffix_id' => 2,
        'api.entity_tag.create' => ['tag_id' => $tag9],
        'api.entity_tag.create.2' => ['tag_id' => $tag7],
      ],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 25', 'api.entity_tag.create' => ['tag_id' => $tag10]],
      ['first_name' => 'Test', 'last_name' => 'Test Contact 26', 'api.entity_tag.create' => ['tag_id' => $tag11]],
    ];
    foreach ($individuals as $individual) {
      $this->ids['Contact'][$individual['last_name']] = $this->individualCreate($individual);
    }
    $groupContacts = [
      [5 => 13],
      [5 => 14],
      [5 => 15],
      [5 => 16],
      [5 => 21],
      [5 => 22],
      [5 => 23],
      [5 => 24],
      [3 => 17],
      [3 => 18],
      [3 => 19],
      [3 => 20],
      [3 => 21],
      [3 => 22],
      [3 => 23],
      [3 => 24],
    ];
    foreach ($groupContacts as $group) {
      $groupID = $this->ids['Group'][key($group)];
      $contactID = $this->ids['Contact']['Test Contact ' . reset($group)];
      $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $contactID, 'status' => 'Added']);
    }

    // We have migrated from a hard-coded dataset to a dynamic one but are still working with the same
    // data provider at this stage -> wrangle.
    foreach ($formValues as $key => $value) {
      $entity = ucfirst($key);
      if (!array_key_exists($entity, $this->ids)) {
        continue;
      }
      if (is_numeric($value)) {
        $formValues[$key] = $this->ids[$entity][$value];
      }
      elseif (!empty($value[0])) {
        foreach ($value as $index => $oldGroup) {
          $formValues[$key][$index] = $this->ids[$entity][$oldGroup];
        }
      }
      else {
        foreach (array_keys($value) as $index) {
          unset($formValues[$key][$index]);
          $formValues[$key][$this->ids[$entity][$index]] = 1;
        }
      }
    }

    $params = CRM_Contact_BAO_Query::convertFormValues($formValues);
    $obj = new CRM_Contact_BAO_Query($params);

    // let's set useGroupBy=true since we are listing contacts here who might belong to
    // more than one group / tag / notes etc.
    $obj->_useGroupBy = TRUE;

    $dao = $obj->searchQuery();

    $contacts = [];
    while ($dao->fetch()) {
      $contacts[] = $dao->contact_id;
    }

    sort($contacts, SORT_NUMERIC);

    $expectedIDs = [];
    foreach ($ids as $id) {
      $expectedIDs[] = $this->ids['Contact']['Test Contact ' . $id];
    }

    $this->assertEquals($expectedIDs, $contacts);
  }

  /**
   * A quote in a value that ends up in an RLIKE clause must not break out of the string literal.
   */
  public function testRegexValueIsEscaped(): void {
    $phoneContactID = $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Anna', 'last_name' => 'Regex', 'preferred_communication_method' => [1]], 'phone')['id'];
    $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Ben', 'last_name' => 'Regex', 'preferred_communication_method' => [2]], 'email');
    $injection = "1' OR 1 OR '";

    $this->callAPISuccessGetCount('Contact', ['last_name' => 'Regex', 'preferred_communication_method' => 1], 1);
    $this->callAPISuccessGetCount('Contact', ['last_name' => 'Regex', 'preferred_communication_method' => $injection], 0);

    $this->assertSame([$phoneContactID], $this->getContactIDsForQuery([['first_name', 'RLIKE', '^An', 0, 0]]));
    $this->assertSame([], $this->getContactIDsForQuery([['first_name', 'RLIKE', $injection, 0, 0]]));
  }

  private function getContactIDsForQuery(array $params): array {
    $dao = (new CRM_Contact_BAO_Query($params))->searchQuery();
    $contactIDs = [];
    while ($dao->fetch()) {
      $contactIDs[] = (int) $dao->contact_id;
    }
    return $contactIDs;
  }

  /**
   * Show the severity of the unescaped RLIKE sink and that the fix closes it.
   *
   * The payload's result is decided solely by a sub-query against a different
   * table (civicrm_email), proving that an attacker could run arbitrary SQL and
   * read data the contact query never touches. The real buildClause() must treat
   * the same payload as a literal regex, so it matches nothing.
   */
  public function testRegexInjectionCannotRunCrossTableSubquery(): void {
    $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Carla', 'last_name' => 'Subquery'], 'with_email');
    $this->callAPISuccess('Email', 'create', ['contact_id' => $this->ids['Contact']['with_email'], 'email' => 'injection-probe@example.org']);
    $this->createTestEntity('Contact', ['contact_type' => 'Individual', 'first_name' => 'Dan', 'last_name' => 'Subquery'], 'no_email');

    $totalContacts = (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_contact');

    // A value that never matches a first name on its own, closed off so the
    // trailing quote from the clause is commented out. The result hangs on
    // whether the sub-query against civicrm_email finds the probe address.
    $payload = static fn(string $comparison): string =>
      "zzz' OR (SELECT COUNT(id) FROM civicrm_email WHERE email = 'injection-probe@example.org') = $comparison -- ";

    // The vulnerable pattern: the value dropped into the clause with no escaping,
    // exactly as the pre-fix buildClause() did. Built here so core stays fixed.
    $runVulnerable = static fn(string $value): int => (int) CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM civicrm_contact contact_a WHERE CAST(contact_a.first_name AS BINARY) RLIKE BINARY '$value'"
    );

    // Sub-query true (one probe row) selects every contact; false selects none.
    // The gap is controlled entirely by the read of the other table.
    $this->assertSame($totalContacts, $runVulnerable($payload('1')));
    $this->assertSame(0, $runVulnerable($payload('999')));

    // The fixed clause escapes the value, so the same payload is a literal regex
    // that no first name matches and no sub-query runs.
    $this->assertSame([], $this->getContactIDsForQuery([['first_name', 'RLIKE', $payload('1'), 0, 0]]));
  }

  /**
   * Check that we get a successful result querying for home address.
   * CRM-14263 search builder failure with search profile & address in criteria
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchProfileHomeCityCRM14263(): void {
    $contactID = $this->individualCreate();
    Civi::settings()->set('defaultSearchProfileID', 1);
    $this->callAPISuccess('address', 'create', [
      'contact_id' => $contactID,
      'city' => 'Cool City',
      'location_type_id' => $this->getLocationTypeID('Home'),
    ]);
    $params = [
      0 => [
        0 => 'city-' . $this->getLocationTypeID('Home'),
        1 => '=',
        2 => 'Cool City',
        3 => 1,
        4 => 0,
      ],
    ];
    $returnProperties = [
      'contact_type' => 1,
      'contact_sub_type' => 1,
      'sort_name' => 1,
    ];

    $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties);
    try {
      $resultDAO = $queryObj->searchQuery();
      $this->assertTrue($resultDAO->fetch());
    }
    catch (PEAR_Exception $e) {
      $err = $e->getCause();
      $this->fail('invalid SQL created' . $e->getMessage() . ' ' . $err->userinfo);

    }
  }

  public function testSearchProfileWithPhone() {
    $ufGroupID = $this->callAPISuccess('UFGroup', 'create', [
      'group_type' => 'Individual,Contact',
      'title' => 'Test Search Profile',
      'name' => 'test_search_profile',
    ])['id'];
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'first_name',
      'is_required' => FALSE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'First Name',
      'field_type' => 'Individual',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'last_name',
      'is_required' => FALSE,
      'visibility' => 'Public Pages and Listings',
      'label' => 'Last Name',
      'field_type' => 'Individual',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'phone',
      'is_required' => FALSE,
      'visibility' => 'Public Pages and Listings',
      'location_type_id' => $this->getLocationTypeID('Home'),
      'phone_type_id' => 1,
      'label' => 'Phone-Phone (Primary)',
      'field_type' => 'Contact',
    ]);
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $ufGroupID,
      'field_name' => 'city',
      'is_required' => FALSE,
      'visibility' => 'Public Pages and Listings',
      'in_selector' => 1,
      'label' => 'City (Primary)',
      'field_type' => 'Contact',
    ]);

    Civi::settings()->set('defaultSearchProfileID', $ufGroupID);
    $params = [
      0 => [
        0 => 'entryURL',
        1 => '=',
        2 => 'http://dmaster.brienne/civicrm/contact/search/advanced?reset=1',
        3 => 0,
        4 => 0,
      ],
      1 => [
        0 => 'group_search_selected',
        1 => '=',
        2 => 'group',
        3 => 0,
        4 => 0,
      ],
      2 => [
        0 => 'privacy_operator',
        1 => '=',
        2 => 'OR',
        3 => 0,
        4 => 0,
      ],
      3 => [
        0 => 'privacy_toggle',
        1 => '=',
        2 => '1',
        3 => 0,
        4 => 0,
      ],
      4 => [
        0 => 'phone_numeric',
        1 => '=',
        2 => '301',
        3 => 0,
        4 => 0,
      ],
    ];
    $returnProperties = [
      'first_name' => 1,
      'last_name' => 1,
      'location' => [
        1 => [
          'location_type' => 'Primary',
          'phone-1' => '1',
          'city' => 1,
        ],
      ],
      'contact_type' => 1,
      'contact_sub_type' => 1,
      'sort_name' => 1,
    ];
    $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties, NULL, FALSE, FALSE, 1, FALSE, TRUE, FALSE, "");
    $queryObj->alphabetQuery();
  }

  /**
   * Check that we get a successful result querying for home address.
   * CRM-14263 search builder failure with search profile & address in criteria
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchProfileHomeCityNoResultsCRM14263(): void {
    $contactID = $this->individualCreate();
    Civi::settings()->set('defaultSearchProfileID', 1);
    $this->callAPISuccess('address', 'create', [
      'contact_id' => $contactID,
      'city' => 'Cool City',
      'location_type_id' => $this->getLocationTypeID('Home'),
    ]);
    $params = [
      0 => [
        0 => 'city-' . $this->getLocationTypeID('Home'),
        1 => '=',
        2 => 'Dumb City',
        3 => 1,
        4 => 0,
      ],
    ];
    $returnProperties = [
      'contact_type' => 1,
      'contact_sub_type' => 1,
      'sort_name' => 1,
    ];

    $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties);
    try {
      $resultDAO = $queryObj->searchQuery();
      $this->assertFalse($resultDAO->fetch());
    }
    catch (PEAR_Exception $e) {
      $err = $e->getCause();
      $this->fail('invalid SQL created' . $e->getMessage() . ' ' . $err->userinfo);

    }
  }

  /**
   * Test searchPrimaryDetailsOnly setting.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchPrimaryLocTypes(): void {
    $contactID = $this->individualCreate();
    $params = [
      'contact_id' => $contactID,
      'email' => 'primary@example.com',
      'is_primary' => 1,
    ];
    $this->callAPISuccess('email', 'create', $params);

    unset($params['is_primary']);
    $params['email'] = 'secondary@team.com';
    $this->callAPISuccess('email', 'create', $params);

    foreach ([0, 1] as $searchPrimary) {
      Civi::settings()->set('searchPrimaryDetailsOnly', $searchPrimary);

      $params = [
        0 => [
          0 => 'email',
          1 => 'LIKE',
          2 => 'sEcondary@example.com',
          3 => 0,
          4 => 1,
        ],
      ];
      $returnProperties = [
        'contact_type' => 1,
        'contact_sub_type' => 1,
        'sort_name' => 1,
      ];

      $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties);
      $resultDAO = $queryObj->searchQuery();

      if ($searchPrimary) {
        $this->assertSame(0, $resultDAO->N);
      }
      else {
        //Assert secondary email gets included in search results.
        while ($resultDAO->fetch()) {
          $this->assertSame('secondary@example.com', $resultDAO->email);
        }
      }

      // API should always return primary email.
      $result = $this->callAPISuccess('Contact', 'get', ['contact_id' => $contactID]);
      $this->assertSame('primary@example.com', $result['values'][$contactID]['email']);
    }
  }

  /**
   *  Test created to prove failure of search on state when location
   *  display name is different form location name (issue 607)
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchOtherLocationUpperLower(): void {

    $params = [
      0 => [
        0 => 'state_province-' . $this->getLocationTypeID('Other'),
        1 => 'IS NOT EMPTY',
        2 => '',
        3 => 1,
        4 => 0,
      ],
    ];
    $returnProperties = [
      'contact_type' => 1,
      'contact_sub_type' => 1,
      'sort_name' => 1,
      'location' => [
        'other' => [
          'location_type' => $this->getLocationTypeID('Other'),
          'state_province' => 1,
        ],
      ],
    ];

    // update with the api does not work because it updates both the name and the
    // the display_name. Plain SQL however does the job
    CRM_Core_DAO::executeQuery('update civicrm_location_type set name=%2 where id=%1',
      [
        1 => [$this->getLocationTypeID('Other'), 'Integer'],
        2 => ['other', 'String'],
      ]);

    $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties);

    $resultDAO = $queryObj->searchQuery();
    $resultDAO->fetch();
  }

  /**
   * CRM-14263 search builder failure with search profile & address in criteria.
   *
   * We are retrieving primary here - checking the actual sql seems super prescriptive - but since the massive query object has
   * so few tests detecting any change seems good here :-)
   *
   * @dataProvider getSearchProfileData
   *
   * @param array $params
   * @param string $selectClause
   * @param string $whereClause
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchProfilePrimaryCityCRM14263($params, $selectClause, $whereClause) {
    $contactID = $this->individualCreate();
    Civi::settings()->set('defaultSearchProfileID', 1);
    $this->callAPISuccess('address', 'create', [
      'contact_id' => $contactID,
      'city' => 'Cool CITY',
      'street_address' => 'Long STREET',
      'location_type_id' => $this->getLocationTypeID('Home'),
    ]);
    $returnProperties = [
      'contact_type' => 1,
      'contact_sub_type' => 1,
      'sort_name' => 1,
    ];
    $expectedSQL = 'SELECT contact_a.id as contact_id, contact_a.contact_type as `contact_type`, contact_a.contact_sub_type as `contact_sub_type`, contact_a.sort_name as `sort_name`, civicrm_address.id as address_id, ' . $selectClause . "  FROM civicrm_contact contact_a LEFT JOIN civicrm_address ON ( contact_a.id = civicrm_address.contact_id AND civicrm_address.is_primary = 1 ) WHERE  (  ( " . $whereClause . " )  )  AND ( 1 ) AND (contact_a.is_deleted = 0)    ORDER BY `contact_a`.`sort_name` ASC, `contact_a`.`id` ";
    $queryObj = new CRM_Contact_BAO_Query($params, $returnProperties);
    try {
      $this->assertLike($expectedSQL, $queryObj->getSearchSQL());
      [$select, $from, $where, $having] = $queryObj->query();
      $dao = CRM_Core_DAO::executeQuery("$select $from $where $having");
      $dao->fetch();
      $this->assertSame('Anderson, Anthony II', $dao->sort_name);
    }
    catch (PEAR_Exception $e) {
      $err = $e->getCause();
      $this->fail('invalid SQL created' . $e->getMessage() . ' ' . $err->userinfo);

    }
  }

  /**
   * Get data sets to test for search.
   */
  public static function getSearchProfileData() {
    return [
      [
        [['city', '=', 'Cool City', 1, 0]],
        'civicrm_address.city as `city`',
        "civicrm_address.city = 'Cool City'",
      ],
      [
        // Note that in the query 'long street' is lower cased. We eventually want to change that & not mess with the vars - it turns out
        // it doesn't work on some charsets. However, the the lcasing affects more vars & we are looking to stagger removal of lcasing 'in case'
        // (although we have been removing without blowback since 2017)
        [['street_address', '=', 'Long Street', 1, 0]],
        'civicrm_address.street_address as `street_address`',
        "civicrm_address.street_address LIKE '%Long Street%'",
      ],
    ];
  }

  /**
   * Test similarly handled activity fields qill and where clauses.
   *
   * @throws \CRM_Core_Exception
   */
  public function testSearchBuilderActivityType(): void {
    $queryObj = new CRM_Contact_BAO_Query([['activity_type', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.activity_type_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Activity Type = Email', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_type_id', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.activity_type_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Activity Type ID = Email', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_status', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.status_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Activity Status = Cancelled', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_status_id', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.status_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Activity Status = Cancelled', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_engagement_level', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.engagement_level = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Engagement Index = 3', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_id', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Activity ID = 3', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_campaign_id', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.campaign_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Campaign ID = 3', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_priority_id', '=', '3', 1, 0]]);
    $this->assertStringContainsString('WHERE  (  ( civicrm_activity.priority_id = 3 )', $queryObj->getSearchSQL());
    $this->assertSame('Priority = Low', $queryObj->_qill[1][0]);

    $queryObj = new CRM_Contact_BAO_Query([['activity_subject', '=', '3', 1, 0]]);
    $this->assertStringContainsString("WHERE  (  ( civicrm_activity.subject = '3' )", $queryObj->getSearchSQL());
    $this->assertSame("Subject = '3'", $queryObj->_qill[1][0]);
  }

  /**
   * Test set up to test calling the query object per GroupContactCache BAO usage.
   *
   * CRM-17254 ensure that if only the contact_id is required other fields should
   * not be appended.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGroupContactCacheAddSearch(): void {
    $returnProperties = ['contact_id'];
    $params = [['group', 'IN', [1], 0, 0]];

    $query = new CRM_Contact_BAO_Query(
      $params, $returnProperties,
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );

    [$select] = $query->query();
    $this->assertSame('SELECT contact_a.id as contact_id', $select);
  }

  /**
   * Test smart groups with non-numeric don't fail on range queries.
   *
   * @see https://issues.civicrm.org/jira/browse/CRM-14720
   *
   * @throws \CRM_Core_Exception
   */
  public function testNumericPostal(): void {
    // Precaution as hitting some inconsistent set up running in isolation vs in the suite.
    CRM_Core_DAO::executeQuery('UPDATE civicrm_address SET postal_code = NULL');

    $this->individualCreate(['api.address.create' => ['postal_code' => '5', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => 'EH10 4RB-889', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => '4', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => '6', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['street_address' => 'just a street', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => '12345678444455555555555555555555555555555555551314151617181920', 'location_type_id' => 'Main']]);

    $params = [['postal_code_low', '=', 5, 0, 0]];
    CRM_Contact_BAO_Query::convertFormValues($params);

    $query = new CRM_Contact_BAO_Query(
      $params, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );

    $sql = $query->query();
    $result = CRM_Core_DAO::executeQuery(implode(' ', $sql));
    $this->assertSame(2, $result->N);

    // We save this as a smart group and then load it. With mysql warnings on & CRM-14720 this
    // results in mysql warnings & hence fatal errors.
    /// I was unable to get mysql warnings to activate in the context of the unit tests - but
    // felt this code still provided a useful bit of coverage as it runs the various queries to load
    // the group & could generate invalid sql if a bug were introduced.
    $groupParams = ['title' => 'postal codes', 'formValues' => $params, 'is_active' => 1];
    $group = CRM_Contact_BAO_Group::createSmartGroup($groupParams);
    CRM_Contact_BAO_GroupContactCache::load($group);
  }

  /**
   * Test searches are case insensitive.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCaseInsensitive(): void {
    $orgID = $this->organizationCreate(['organization_name' => 'BOb']);
    $params = [
      'display_name' => 'Minnie Mouse',
      'first_name' => 'Minnie',
      'last_name' => 'Mouse',
      'employer_id' => $orgID,
      'contact_type' => 'Individual',
      'nick_name' => 'Mins',
    ];
    $this->callAPISuccess('Contact', 'create', $params);
    unset($params['contact_type']);
    foreach ($params as $key => $value) {
      if ($key === 'employer_id') {
        $searchParams = [['current_employer', '=', 'bob', 0, 1]];
      }
      else {
        $searchParams = [[$key, '=', strtolower($value), 0, 1]];
      }

      [$result] = CRM_Contact_BAO_Query::apiQuery($searchParams);
      $this->assertCount(1, $result, 'search for ' . $key);
      $contact = reset($result);
      $this->assertSame('Minnie Mouse', $contact['display_name']);
      $this->assertSame('BOb', $contact['current_employer']);
    }
  }

  /**
   * Test smart groups with non-numeric don't fail on equal queries.
   *
   * @see https://issues.civicrm.org/jira/browse/CRM-14720
   *
   * @throws \CRM_Core_Exception
   */
  public function testNonNumericEqualsPostal(): void {
    $this->individualCreate(['api.address.create' => ['postal_code' => '5', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => 'EH10 4RB-889', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => '4', 'location_type_id' => 'Main']]);
    $this->individualCreate(['api.address.create' => ['postal_code' => '6', 'location_type_id' => 'Main']]);

    $params = [['postal_code', '=', 'EH10 4RB-889', 0, 0]];
    CRM_Contact_BAO_Query::convertFormValues($params);

    $query = new CRM_Contact_BAO_Query(
      $params, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );

    $sql = $query->query(FALSE);
    $this->assertSame("WHERE  ( civicrm_address.postal_code = 'EH10 4RB-889' )  AND (contact_a.is_deleted = 0)", $sql[2]);
    $result = CRM_Core_DAO::executeQuery(implode(' ', $sql));
    $this->assertSame(1, $result->N);

  }

  /**
   * Test that postal code form values are trimmed by convertFormValues / fixWhereValues.
   */
  public function testConvertFormValuesTrimsPostalCodes(): void {
    $formValues = [
      'postal_code' => "  90210 \t",
      'postal_code_low' => "  10000 \n",
      'postal_code_high' => "\t 20000 ",
    ];

    $params = CRM_Contact_BAO_Query::convertFormValues($formValues);

    $this->assertSame([
      ['postal_code', '=', '90210', 0, 0],
      ['postal_code_low', '=', '10000', 0, 0],
      ['postal_code_high', '=', '20000', 0, 0],
    ], $params);
  }

  /**
   * Test that postal code searches ignore leading and trailing whitespace.
   *
   * @throws \CRM_Core_Exception
   */
  public function testPostalCodeSearchWithWhitespace(): void {
    $contact = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'whitespace_contact');
    $this->createTestEntity('Address', [
      'contact_id' => $contact['id'],
      'postal_code' => 'EH10 4RB',
      'location_type_id:name' => 'Home',
    ], 'whitespace_address');

    $params = [['postal_code', '=', '  EH10 4RB  ', 0, 0]];
    $query = new CRM_Contact_BAO_Query($params, ['contact_id']);
    $sql = $query->query(FALSE);
    $this->assertSame("WHERE  ( civicrm_address.postal_code = 'EH10 4RB' )  AND (contact_a.is_deleted = 0)", $sql[2]);
    $result = CRM_Core_DAO::executeQuery(implode(' ', $sql));
    $this->assertSame(1, (int) $result->N);
  }

  /**
   * Test that numeric postal code range searches with whitespace cast and compare properly.
   *
   * @throws \CRM_Core_Exception
   */
  public function testNumericPostalRangeWithWhitespace(): void {
    CRM_Core_DAO::executeQuery('UPDATE civicrm_address SET postal_code = NULL');

    $contact = $this->createTestEntity('Contact', ['contact_type' => 'Individual'], 'numeric_contact');
    $this->createTestEntity('Address', [
      'contact_id' => $contact['id'],
      'postal_code' => '500',
      'location_type_id:name' => 'Home',
    ], 'numeric_address');

    $params = [['postal_code_low', '=', "  400 \n ", 0, 0]];
    $query = new CRM_Contact_BAO_Query($params, ['contact_id']);
    $sql = $query->query(FALSE);
    $result = CRM_Core_DAO::executeQuery(implode(' ', $sql));
    $this->assertSame(1, (int) $result->N);

    $paramsHigh = [['postal_code_high', '=', " \t 600 ", 0, 0]];
    $queryHigh = new CRM_Contact_BAO_Query($paramsHigh, ['contact_id']);
    $sqlHigh = $queryHigh->query(FALSE);
    $resultHigh = CRM_Core_DAO::executeQuery(implode(' ', $sqlHigh));
    $this->assertSame(1, (int) $resultHigh->N);
  }

  /**
   * Test relationship description.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRelationshipDescription(): void {
    $relType = $this->callAPISuccess('RelationshipType', 'create', [
      'name_a_b' => 'blah',
      'name_b_a' => 'other blah',
    ]);
    $contactID_a = $this->individualCreate([], 1);
    $contactID_b = $this->individualCreate([], 2);
    $contactID_c = $this->individualCreate([], 3);
    $contactID_d = $this->individualCreate([], 4);
    $desc = uniqid('rel', TRUE);
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $contactID_a,
      'contact_id_b' => $contactID_b,
      'relationship_type_id' => $relType['id'],
      'is_active' => 1,
      'description' => $desc,
    ]);
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $contactID_c,
      'contact_id_b' => $contactID_d,
      'relationship_type_id' => $relType['id'],
      'is_active' => 1,
      'description' => 'nothing of interest',
    ]);
    $params = [
      ['relation_description', '=', substr($desc, 3, 18), 0, 0],
    ];

    $query = new CRM_Contact_BAO_Query($params);
    $dao = $query->searchQuery();
    // This is a little weird but seems consistent with the behavior of the search form in general.
    // Technically there are 2 contacts who share a relationship with the description searched for,
    // so one might expect the search form to return both of them instead of just Contact A... but it doesn't.
    $this->assertSame(1, $dao->N, 'Search query returns exactly 1 result?');
    $this->assertTrue($dao->fetch(), 'Search query returns success?');
    $this->assertEquals($contactID_a, $dao->contact_id, 'Search query returns contact A?');
  }

  /**
   * Test non-reciprocal relationship.
   *
   * @throws \CRM_Core_Exception
   */
  public function testNonReciprocalRelationshipTargetGroupIsCorrectResults(): void {
    $contactID_a = $this->individualCreate();
    $contactID_b = $this->individualCreate();
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $contactID_a,
      'contact_id_b' => $contactID_b,
      'relationship_type_id' => $this->getRelationshipTypeID('Child of'),
      'is_active' => 1,
    ]);
    // Create a group and add contact A to it.
    $groupID = $this->groupCreate();
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $contactID_a, 'status' => 'Added']);

    // Add another (sans-relationship) contact to the group,
    $contactID_c = $this->individualCreate();
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $contactID_c, 'status' => 'Added']);

    $params = [
      [
        0 => 'relation_type_id',
        1 => 'IN',
        2 =>
          [
            0 => $this->getRelationshipTypeID('Child of') . '_b_a',
          ],
        3 => 0,
        4 => 0,
      ],
      [
        0 => 'relation_target_group',
        1 => 'IN',
        2 =>
          [
            0 => $groupID,
          ],
        3 => 0,
        4 => 0,
      ],
    ];

    $query = new CRM_Contact_BAO_Query($params);
    $dao = $query->searchQuery();
    $this->assertSame(1, $dao->N, 'Search query returns exactly 1 result?');
    $this->assertTrue($dao->fetch(), 'Search query returns success?');
    $this->assertEquals($contactID_b, $dao->contact_id, 'Search query returns parent of contact A?');
  }

  /**
   * Relationship search with custom fields.
   *
   * @throws \CRM_Core_Exception
   */
  public function testReciprocalRelationshipWithCustomFields(): void {
    $params = [
      'extends' => 'Relationship',
    ];
    $customGroup = $this->customGroupCreate($params);
    $customFieldId = $this->customFieldCreate(['custom_group_id' => $customGroup['id']])['id'];
    $contactID_a = $this->individualCreate();
    $contactID_b = $this->individualCreate();
    $relationship = $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $contactID_a,
      'contact_id_b' => $contactID_b,
      'relationship_type_id' => $this->getRelationshipTypeID('Spouse of'),
      'is_active' => 1,
      "custom_{$customFieldId}" => 'testvalue',
    ]);
    $params = [
      [
        0 => 'relation_type_id',
        1 => 'IN',
        2 =>
          [
            0 => $this->getRelationshipTypeID('Spouse of') . '_a_b',
          ],
        3 => 0,
        4 => 0,
      ],
      [
        0 => "custom_{$customFieldId}",
        1 => '=',
        2 => 'testvalue',
        3 => 0,
        4 => 0,
      ],
    ];

    $query = new CRM_Contact_BAO_Query($params);
    $dao = $query->searchQuery();
    $this->assertSame(2, $dao->N);
    $this->callAPISuccess('Relationship', 'delete', ['id' => $relationship['id']]);
    $this->callAPISuccess('Contact', 'delete', ['id' => $contactID_a, 'skip_undelete' => 1]);
    $this->callAPISuccess('Contact', 'delete', ['id' => $contactID_b, 'skip_undelete' => 1]);
    $this->callAPISuccess('CustomField', 'delete', ['id' => $customFieldId, 'skip_undelete' => 1]);
    $this->callAPISuccess('CustomGroup', 'delete', ['id' => $customGroup['id']]);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testReciprocalRelationshipTargetGroupIsCorrectResults(): void {
    $contactID_a = $this->individualCreate();
    $contactID_b = $this->individualCreate();
    $this->callAPISuccess('Relationship', 'create', [
      'contact_id_a' => $contactID_a,
      'contact_id_b' => $contactID_b,
      'relationship_type_id' => $this->getRelationshipTypeID('Spouse of'),
      'is_active' => 1,
    ]);
    // Create a group and add contact A to it.
    $groupID = $this->groupCreate();
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $contactID_a, 'status' => 'Added']);

    // Add another (sans-relationship) contact to the group,
    $contactID_c = $this->individualCreate();
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $contactID_c, 'status' => 'Added']);

    $params = [
      [
        0 => 'relation_type_id',
        1 => 'IN',
        2 =>
          [
            0 => $this->getRelationshipTypeID('Spouse of') . '_a_b',
          ],
        3 => 0,
        4 => 0,
      ],
      [
        0 => 'relation_target_group',
        1 => 'IN',
        2 =>
          [
            0 => $groupID,
          ],
        3 => 0,
        4 => 0,
      ],
    ];

    $query = new CRM_Contact_BAO_Query($params);
    $dao = $query->searchQuery();
    $this->assertSame(1, $dao->N, 'Search query returns exactly 1 result?');
    $this->assertTrue($dao->fetch(), 'Search query returns success?');
    $this->assertEquals($contactID_b, $dao->contact_id, 'Search query returns spouse of contact A?');
  }

  /**
   * Test correct temporary table in reciprocal relationship search.
   *
   * @throws \CRM_Core_Exception
   */
  public function testReciprocalRelationshipTargetGroupUsesTempTable(): void {
    $groupID = $this->groupCreate();
    $params = [
      [
        0 => 'relation_type_id',
        1 => 'IN',
        2 =>
          [
            0 => $this->getRelationshipTypeID('Spouse of') . '_a_b',
          ],
        3 => 0,
        4 => 0,
      ],
      [
        0 => 'relation_target_group',
        1 => 'IN',
        2 =>
          [
            0 => $groupID,
          ],
        3 => 0,
        4 => 0,
      ],
    ];
    $sql = CRM_Contact_BAO_Query::getQuery($params);
    $this->assertStringContainsStringIgnoringCase('INNER JOIN civicrm_tmp_e', $sql, 'Query appears to use temporary table of compiled relationships?');
  }

  /**
   * Test relationship permission clause.
   *
   * @throws \CRM_Core_Exception
   */
  public function testRelationshipPermissionClause(): void {
    $params = [['relation_type_id', 'IN', [$this->getRelationshipTypeID('Child of') . '_b_a'], 0, 0], ['relation_permission', 'IN', [2], 0, 0]];
    $sql = CRM_Contact_BAO_Query::getQuery($params);
    $this->assertStringContainsString('(civicrm_relationship.is_permission_a_b IN (2))', $sql);
  }

  /**
   * Test Relationship Clause
   *
   * @throws \CRM_Core_Exception
   */
  public function testRelationshipClause(): void {
    $today = date('Ymd');
    $householdMemberOf = $this->getRelationshipTypeID('Household Member of');
    $supervisedBy = $this->getRelationshipTypeID('Supervised by');
    $from1 = ' FROM civicrm_contact contact_a LEFT JOIN civicrm_relationship ON (civicrm_relationship.contact_id_a = contact_a.id ) LEFT JOIN civicrm_contact contact_b ON (civicrm_relationship.contact_id_b = contact_b.id )';
    $from2 = ' FROM civicrm_contact contact_a LEFT JOIN civicrm_relationship ON (civicrm_relationship.contact_id_b = contact_a.id ) LEFT JOIN civicrm_contact contact_b ON (civicrm_relationship.contact_id_a = contact_b.id )';
    $where1 = "WHERE  ( (
civicrm_relationship.is_active = 1 AND
( civicrm_relationship.end_date IS NULL OR civicrm_relationship.end_date >= {$today} ) AND
( civicrm_relationship.start_date IS NULL OR civicrm_relationship.start_date <= {$today} )
) AND (contact_b.is_deleted = 0) AND civicrm_relationship.relationship_type_id IN ({$householdMemberOf}) )  AND (contact_a.is_deleted = 0)";
    $where2 = "WHERE  ( (
civicrm_relationship.is_active = 1 AND
( civicrm_relationship.end_date IS NULL OR civicrm_relationship.end_date >= {$today} ) AND
( civicrm_relationship.start_date IS NULL OR civicrm_relationship.start_date <= {$today} )
) AND (contact_b.is_deleted = 0) AND civicrm_relationship.relationship_type_id IN ({$householdMemberOf},{$supervisedBy}) )  AND (contact_a.is_deleted = 0)";
    // Test Traditional single select format
    $params1 = [['relation_type_id', '=', $householdMemberOf . '_a_b', 0, 0]];
    $query1 = new CRM_Contact_BAO_Query(
      $params1, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );
    $sql1 = $query1->query();
    $this->assertLike($from1, $sql1[1]);
    $this->assertLike($where1, $sql1[2]);
    // Test single relationship type selected in multiple select.
    $params2 = [['relation_type_id', 'IN', [$householdMemberOf . '_a_b'], 0, 0]];
    $query2 = new CRM_Contact_BAO_Query(
      $params2, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );
    $sql2 = $query2->query(FALSE);
    $this->assertLike($from1, $sql2[1]);
    $this->assertLike($where1, $sql2[2]);
    // Test multiple relationship types selected.
    $params3 = [['relation_type_id', 'IN', [$householdMemberOf . '_a_b', $supervisedBy . '_a_b'], 0, 0]];
    $query3 = new CRM_Contact_BAO_Query(
      $params3, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );
    $sql3 = $query3->query(FALSE);
    $this->assertLike($from1, $sql3[1]);
    $this->assertLike($where2, $sql3[2]);
    // Test Multiple Relationship type selected where one doesn't actually exist.
    $params4 = [['relation_type_id', 'IN', [$householdMemberOf . '_a_b', $supervisedBy . '_a_b', '14_a_b'], 0, 0]];
    $query4 = new CRM_Contact_BAO_Query(
      $params4, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );
    $sql4 = $query4->query();
    $this->assertLike($from1, $sql4[1]);
    $this->assertLike($where2, $sql4[2]);

    // Test Multiple b to a Relationship type  .
    $params5 = [['relation_type_id', 'IN', [$householdMemberOf . '_b_a', $supervisedBy . '_b_a', '14_b_a'], 0, 0]];
    $query5 = new CRM_Contact_BAO_Query(
      $params5, ['contact_id'],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );
    $sql5 = $query5->query(FALSE);
    $this->assertLike($from2, $sql5[1]);
    $this->assertLike($where2, $sql5[2]);
  }

  /**
   * Test we can narrow a group get by status.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetByGroupWithStatus(): void {
    $groupID = $this->groupCreate();
    $this->groupContactCreate($groupID, 3);
    $groupContactID = $this->callAPISuccessGetSingle('GroupContact', ['group_id' => $groupID, 'options' => ['limit' => 1]])['id'];
    $this->callAPISuccess('GroupContact', 'create', ['id' => $groupContactID, 'status' => 'Removed']);
    $queryObj = new CRM_Contact_BAO_Query([['group', '=', $groupID, 0, 0], ['group_contact_status', 'IN', ['Removed' => 1], 0, 0]]);
    $resultDAO = $queryObj->searchQuery();
    $this->assertSame(1, $resultDAO->N);

    $queryObj = new CRM_Contact_BAO_Query([['group', '=', $groupID, 0, 0], ['group_contact_status', 'IN', ['Added' => 1], 0, 0]]);
    $resultDAO = $queryObj->searchQuery();
    $this->assertSame(2, $resultDAO->N);

    $queryObj = new CRM_Contact_BAO_Query([['group', '=', $groupID, 0, 0]]);
    $resultDAO = $queryObj->searchQuery();
    $this->assertSame(2, $resultDAO->N);
  }

  /**
   * Test we can narrow a group get by status.
   *
   * @throws \Exception
   */
  public function testGetByGroupWithStatusSmartGroup(): void {
    $groupID = $this->smartGroupCreate();
    // This means they are actually all hard-added, which is fine for this purpose.
    $this->groupContactCreate($groupID, 3);
    $groupContactID = $this->callAPISuccessGetSingle('GroupContact', ['group_id' => $groupID, 'options' => ['limit' => 1]])['id'];
    $this->callAPISuccess('GroupContact', 'create', ['id' => $groupContactID, 'status' => 'Removed']);

    $queryObj = new CRM_Contact_BAO_Query([['group', '=', $groupID, 0, 0], ['group_contact_status', 'IN', ['Removed' => 1], 0, 0]]);
    $resultDAO = $queryObj->searchQuery();
    $this->assertSame(1, $resultDAO->N);

    $queryObj = new CRM_Contact_BAO_Query([['group', 'IS NOT EMPTY', '', 0, 0], ['group_contact_status', 'IN', ['Removed' => 1], 0, 0]]);
    $resultDAO = $queryObj->searchQuery();
    $this->assertSame(1, $resultDAO->N);
  }

  /**
   * Test the group contact clause does not contain an OR.
   *
   * The search should return 3 contacts - 2 households in the smart group of
   * Contact Type = Household and one Individual hard-added to it. The
   * Household that meets both criteria should be returned once.
   *
   * @throws \Exception
   */
  public function testGroupClause(): void {
    $this->householdCreate();
    $householdID = $this->householdCreate();
    $individualID = $this->individualCreate();
    $groupID = $this->smartGroupCreate();
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $individualID, 'status' => 'Added']);
    $this->callAPISuccess('GroupContact', 'create', ['group_id' => $groupID, 'contact_id' => $householdID, 'status' => 'Added']);

    // Refresh the cache for test purposes. It would be better to alter to alter the GroupContact add function to add contacts to the cache.
    CRM_Contact_BAO_GroupContactCache::invalidateGroupContactCache($groupID);

    $sql = CRM_Contact_BAO_Query::getQuery(
      [['group', 'IN', [$groupID], 0, 0]],
      ['contact_id']
    );

    $dao = CRM_Core_DAO::executeQuery($sql);
    $this->assertSame(3, $dao->N);
    $this->assertFalse(strstr($sql, ' OR '));

    $sql = CRM_Contact_BAO_Query::getQuery(
      [['group', 'IN', [$groupID], 0, 0]],
      ['contact_id' => 1, 'group' => 1]
    );

    $dao = CRM_Core_DAO::executeQuery($sql);
    $this->assertSame(3, $dao->N);
    $this->assertFalse(strstr($sql, ' OR '), 'Query does not include or');
    while ($dao->fetch()) {
      $this->assertTrue(($dao->groups == $groupID || $dao->groups == ',' . $groupID || $dao->groups == $groupID . ',' . $groupID), $dao->groups . ' includes ' . $groupID);
    }
  }

  /**
   * CRM-19562 ensure that only ids are used for contact_id searching.
   */
  public function testContactIDClause(): void {
    $params = [
      ['mark_x_2', '=', 1, 0, 0],
      ['mark_x_foo@example.com', '=', 1, 0, 0],
    ];
    $returnProperties = [
      'sort_name' => 1,
      'email' => 1,
      'do_not_email' => 1,
      'is_deceased' => 1,
      'on_hold' => 1,
      'display_name' => 1,
    ];
    $numberOfContacts = 2;

    try {
      CRM_Contact_BAO_Query::apiQuery($params, $returnProperties, NULL, NULL, 0, $numberOfContacts);
    }
    catch (Exception $e) {
      $this->assertSame(
        'One of parameters  (value: foo@example.com) is not of the type Positive',
        $e->getMessage()
      );
      $this->assertTrue(TRUE);
      return;
    }
    $this->fail('Test failed for some reason which is not good');
  }

  /**
   * Test the sorting on the contact ID query works.
   *
   * Checking for lack of fatal.
   *
   * @param string $sortOrder
   *   Param reflecting how sort is passed in.
   *   - 1_d is column 1 descending.
   *
   * @dataProvider getSortOptions
   */
  public function testContactIDQuery($sortOrder) {
    $selector = new CRM_Contact_Selector(NULL, ['radio_ts' => 'ts_all'], NULL, ['sort_name' => 1]);
    $selector->contactIDQuery([], $sortOrder);
  }

  /**
   * Test that contact_a.id is used as a deterministic sort key.
   */
  public function testOrderByAlwaysIncludesContactId(): void {
    // With no explicit sort, fall back to sort_name and contact_a.id.
    $query = new CRM_Contact_BAO_Query();
    $this->assertStringContainsString(
      'ORDER BY `contact_a`.`sort_name` ASC, `contact_a`.`id`',
      $query->getSearchSQL()
    );

    // Do not append contact_a.id a second time when it is already in the sort.
    $query = new CRM_Contact_BAO_Query();
    $this->assertSame(
      1,
      substr_count($query->getSearchSQL(0, 0, 'contact_a.id DESC'), '`contact_a`.`id`')
    );
  }

  /**
   * Test the sorting on the contact ID query works with a profile search.
   *
   * Checking for lack of fatal.
   */
  public function testContactIDQueryProfileSearchResults(): void {
    $this->ids['UFGroup']['search'] = $this->callAPISuccess('UFGroup', 'create', ['group_type' => 'Contact', 'name' => 'search', 'title' => 'search'])['id'];
    $this->callAPISuccess('UFField', 'create', [
      'uf_group_id' => $this->ids['UFGroup']['search'],
      'field_name' => 'postal_code',
      'field_type' => 'Contact',
      'in_selector' => TRUE,
      'is_searchable' => TRUE,
      'label' => 'postal code',
      'visibility' => 'Public Pages and Listings',
    ]);
    $selector = new CRM_Contact_Selector(NULL, ['radio_ts' => 'ts_all', 'uf_group_id' => $this->ids['UFGroup']['search']], NULL, ['sort_name' => 1]);
    $selector->contactIDQuery([], '2_d');
  }

  /**
   * Get search options to reflect how a UI search would look.
   *
   * @return array
   */
  public static function getSortOptions(): array {
    return [
      ['1_d'],
      ['2_d'],
      ['3_d'],
      ['4_d'],
      ['5_d'],
      ['6_d'],
    ];
  }

  /**
   * Test the summary query does not add an acl clause when acls not enabled..
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetSummaryQueryWithFinancialACLDisabled(): void {
    $this->createContributionsForSummaryQueryTests();

    // Test the function in action
    $queryObject = new CRM_Contact_BAO_Query([['contribution_source', '=', 'SSF', '', '']]);
    $summary = $queryObject->summaryContribution();
    $this->assertEquals([
      'total' => [
        'avg' => '$ 233.33',
        'amount' => '$ 1,400.00',
        'count' => 6,
      ],
      'cancel' => [
        'count' => 2,
        'amount' => '$ 100.00',
        'avg' => '$ 50.00',
      ],
      'soft_credit' => [
        'count' => 0,
        'avg' => 0,
        'amount' => 0,
      ],
    ], $summary);
  }

  /**
   * Test the summary query accurately adds financial acl filters.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetSummaryQueryWithFinancialACLEnabled(): void {

    $this->createContributionsForSummaryQueryTests();
    $this->enableFinancialACLs();
    $this->createLoggedInUserWithFinancialACL();

    // Test the function in action
    $queryObject = new CRM_Contact_BAO_Query([['contribution_source', '=', 'SSF', '', '']]);
    $summary = $queryObject->summaryContribution();
    $this->assertEquals([
      'total' => [
        'avg' => '$ 200.00',
        'amount' => '$ 400.00',
        'count' => 2,
      ],
      'cancel' => [
        'count' => 1,
        'amount' => '$ 50.00',
        'avg' => '$ 50.00',
      ],
      'soft_credit' => [
        'count' => 0,
        'avg' => 0,
        'amount' => 0,
      ],
    ], $summary);
    $this->disableFinancialACLs();
  }

  /**
   * Test relative date filters to ensure they generate correct SQL.
   *
   * @dataProvider relativeDateFilters
   *
   * @param string $filter
   * @param string $expectedWhere
   *
   * @throws \CRM_Core_Exception
   */
  public function testRelativeDateFilters(string $filter, string $expectedWhere): void {
    $params = [['created_date_relative', '=', $filter, 0, 0]];

    $dates = CRM_Utils_Date::getFromTo($filter, NULL, NULL);
    $expectedWhere = str_replace(['date0', 'date1'], [$dates[0], $dates[1]], $expectedWhere);

    $query = new CRM_Contact_BAO_Query(
      $params, [],
      NULL, TRUE, FALSE, 1,
      TRUE,
      TRUE, FALSE
    );

    [$select, $from, $where] = $query->query();
    $this->assertEquals($expectedWhere, $where);
  }

  /**
   * Data provider to relative date filter configurations.
   *
   * @return array
   */
  public static function relativeDateFilters(): array {
    $dataProvider[] = ['this.year', "WHERE  ( contact_a.created_date BETWEEN 'date0' AND 'date1' )  AND (contact_a.is_deleted = 0)"];
    $dataProvider[] = ['greater.day', "WHERE  ( contact_a.created_date >= 'date0' )  AND (contact_a.is_deleted = 0)"];
    $dataProvider[] = ['earlier.week', "WHERE  ( contact_a.created_date <= 'date1' )  AND (contact_a.is_deleted = 0)"];
    return $dataProvider;
  }

  /**
   * Create contributions to test summary calculations.
   *
   * financial type     | cancel_date        |total_amount| source    | line_item_financial_types  |number_line_items| line_amounts
   * Donation           |NULL                | 100.00     |SSF         | Donation                  | 1                | 100.00
   * Member Dues        |NULL                | 100.00     |SSF         | Member Dues               | 1                | 100.00
   * Donation           |NULL                | 300.00     |SSF         | Event Fee,Event Fee       | 2                | 200.00,100.00
   * Donation           |NULL                | 300.00     |SSF         | Event Fee,Donation        | 2                | 200.00,100.00
   * Donation           |NULL                | 300.00     |SSF         | Donation,Donation         | 2                | 200.00,100.00
   * Donation           |2019-02-13 00:00:00 | 50.00      |SSF         | Donation                  | 1                | 50.00
   * Member Dues        |2019-02-13 00:00:00 | 50.00      |SSF         | Member Dues               | 1                | 50.00
   */
  protected function createContributionsForSummaryQueryTests(): void {
    $contactID = $this->individualCreate();
    $this->contributionCreate(['contact_id' => $contactID]);
    $this->contributionCreate([
      'contact_id' => $contactID,
      'total_amount' => 100,
      'financial_type_id' => 'Member Dues',
    ]);
    $eventFeeType = $this->getFinancialTypeID('Event Fee');
    $this->createContributionWithTwoLineItemsAgainstPriceSet(['contact_id' => $contactID, 'source' => 'SSF']);
    $this->createContributionWithTwoLineItemsAgainstPriceSet(['contact_id' => $contactID, 'source' => 'SSF'], [
      $this->getFinancialTypeID('Donation'),
      $eventFeeType,
    ], 'event_fee');
    $this->createContributionWithTwoLineItemsAgainstPriceSet(['contact_id' => $contactID, 'source' => 'SSF'], [
      $this->getFinancialTypeID('Donation'),
      $this->getFinancialTypeID('Donation'),
    ], 'two_donations');
    $this->createContributionWithTwoLineItemsAgainstPriceSet(['contact_id' => $contactID, 'source' => 'SSF', 'financial_type_id' => $eventFeeType], [
      $this->getFinancialTypeID('Donation'),
      $this->getFinancialTypeID('Donation'),
    ], 'two_more_donations');
    $this->contributionCreate([
      'contact_id' => $contactID,
      'total_amount' => 50,
      'contribution_status_id' => 'Cancelled',
      'cancel_date' => 'yesterday',
    ]);
    $this->contributionCreate([
      'contact_id' => $contactID,
      'total_amount' => 50,
      'contribution_status_id' => 'Cancelled',
      'cancel_date' => 'yesterday',
      'financial_type_id' => 'Member Dues',
    ]);
  }

  /**
   * Test the options are handled for the qill.
   */
  public function testQillOptions(): void {
    $qill = CRM_Contact_BAO_Query::buildQillForFieldValue('CRM_Activity_BAO_Activity', 'activity_type_id', 2, '=');
    $this->assertEquals(['=', 'Phone Call'], $qill);

    $qill = CRM_Contact_BAO_Query::buildQillForFieldValue('CRM_Activity_BAO_Activity', 'priority_id', 2, '=');
    $this->assertEquals(['=', 'Normal'], $qill);
  }

  /**
   * Test tests that a value on 'any entity' with the right metadata will be handled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGenericWhereHandling(): void {
    $query = new CRM_Contact_BAO_Query([['suffix_id', '=', 2, 0]]);
    $this->assertSame('contact_a.suffix_id = 2', $query->_where[0][0]);
    $this->assertSame('Individual Suffix = Sr.', $query->_qill[0][0]);
    $this->assertNotTrue(isset($query->_tables['civicrm_activity']));

    $query = new CRM_Contact_BAO_Query([['prefix_id', '=', 2, 0]]);
    $this->assertSame('contact_a.prefix_id = 2', $query->_where[0][0]);
    $this->assertSame('Individual Prefix = Ms.', $query->_qill[0][0]);
    $this->assertNotTrue(isset($query->_tables['civicrm_activity']));

    $query = new CRM_Contact_BAO_Query([['gender_id', '=', 2, 0]]);
    $this->assertSame('contact_a.gender_id = 2', $query->_where[0][0]);
    $this->assertSame('Gender = Male', $query->_qill[0][0]);
    $this->assertNotTrue(isset($query->_tables['civicrm_activity']));

    $query = new CRM_Contact_BAO_Query([['communication_style_id', '=', 2, 0]]);
    $this->assertSame('contact_a.communication_style_id = 2', $query->_where[0][0]);
    $this->assertSame('Communication Style = Familiar', $query->_qill[0][0]);

    $query = new CRM_Contact_BAO_Query([['communication_style_id', '=', 2, 0]]);
    $this->assertSame('contact_a.communication_style_id = 2', $query->_where[0][0]);
    $this->assertSame('Communication Style = Familiar', $query->_qill[0][0]);

    $query = new CRM_Contact_BAO_Query([['contact_type', '=', 'Household', 0]]);
    $this->assertSame("contact_a.contact_type = 'Household'", $query->_where[0][0]);
    $this->assertSame('Contact Type = Household', $query->_qill[0][0]);

    $query = new CRM_Contact_BAO_Query([['on_hold', '=', 0, 0]]);
    $this->assertSame('civicrm_email.on_hold = 0', $query->_where[0][0]);
    $this->assertSame('On Hold = 0', $query->_qill[0][0]);

    $query = new CRM_Contact_BAO_Query([['on_hold', '=', 1, 0]]);
    $this->assertSame('civicrm_email.on_hold = 1', $query->_where[0][0]);
    $this->assertSame('On Hold = 1', $query->_qill[0][0]);

    $query = new CRM_Contact_BAO_Query([['world_region', '=', 3, 0]]);
    $this->assertSame('civicrm_worldregion.id = 3', $query->_where[0][0]);
    $this->assertSame('World Region = Middle East and North Africa', $query->_qill[0][0]);
  }

  /**
   * Test that the privacy options operator is case-insensitive.
   *
   * @dataProvider privacyOperatorProvider
   *
   * @param string $operator
   * @param string $expectedOperator
   */
  public function testPrivacyOperatorIsCaseInsensitive(string $operator, string $expectedOperator): void {
    $params = [
      ['privacy_options', 'IN', ['do_not_email', 'do_not_phone'], 0, 0],
      ['privacy_operator', '=', $operator, 0, 0],
      ['privacy_toggle', '=', 2, 0, 0],
    ];

    $query = new CRM_Contact_BAO_Query($params);
    $this->assertStringContainsString(" $expectedOperator ", $query->_where[0][0]);
  }

  /**
   * Data provider for testPrivacyOperatorIsCaseInsensitive.
   *
   * @return array
   */
  public static function privacyOperatorProvider(): array {
    return [
      'uppercase AND' => ['AND', 'AND'],
      'lowercase AND' => ['and', 'AND'],
      'uppercase OR' => ['OR', 'OR'],
      'lowercase OR' => ['or', 'OR'],
    ];
  }

  /**
   * Tests the advanced search query by searching on related contacts and contact type same time.
   *
   * Preparation:
   *   Create an individual contact Contact A
   *   Create an organization contact Contact B
   *   Create an "Employer of" relationship between them.
   *
   * Searching:
   *   Go to advanced search
   *   Click on View contact as related contact
   *   Select Employee of as relationship type
   *   Select "Organization" as contact type
   *
   * Expected results
   *   We expect to find contact A.
   *
   * @throws \Exception
   */
  public function testAdvancedSearchWithDisplayRelationshipsAndContactType(): void {
    $employeeRelationshipTypeId = $this->callAPISuccess('RelationshipType', 'getvalue', ['return' => 'id', 'name_a_b' => 'Employee of']);
    $indContactID = $this->individualCreate(['first_name' => 'John', 'last_name' => 'Smith']);
    $orgContactID = $this->organizationCreate(['contact_type' => 'Organization', 'organization_name' => 'Healthy Planet Fund']);
    $this->callAPISuccess('Relationship', 'create', ['contact_id_a' => $indContactID, 'contact_id_b' => $orgContactID, 'relationship_type_id' => $employeeRelationshipTypeId]);

    // Search setup
    $formValues = ['display_relationship_type' => $employeeRelationshipTypeId . '_a_b', 'contact_type' => 'Organization'];
    $params = CRM_Contact_BAO_Query::convertFormValues($formValues, 0, FALSE, NULL, []);
    $isDeleted = FALSE;
    $selector = new CRM_Contact_Selector(
      'CRM_Contact_Selector',
      $formValues,
      $params,
      NULL,
      CRM_Core_Action::NONE,
      NULL,
      FALSE,
      'advanced'
    );
    $queryObject = $selector->getQueryObject();
    $sql = $queryObject->query(FALSE, FALSE, FALSE, $isDeleted);
    // Run the search
    $rows = CRM_Core_DAO::executeQuery(implode(' ', $sql))->fetchAll();
    // Check expected results.
    $this->assertCount(1, $rows);
    $this->assertSame('John', $rows[0]['first_name']);
    $this->assertSame('Smith', $rows[0]['last_name']);
  }

  /**
   * Tests if a space is replaced by the wildcard on sort_name when operation is 'LIKE' and there is no comma
   *
   * CRM-22060 fix if condition
   *
   * @throws \CRM_Core_Exception
   */
  public function testReplaceSpaceByWildcardCondition(): void {
    //Check for wildcard
    $params = [
      0 => [
        0 => 'sort_name',
        1 => 'LIKE',
        2 => 'John Doe',
        3 => 0,
        4 => 1,
      ],
    ];
    $query = new CRM_Contact_BAO_Query($params);
    [, , $where] = $query->query();
    $this->assertStringContainsString("contact_a.sort_name LIKE '%John%Doe%'", $where);

    //Check for NO wildcard due to comma
    $params[0][2] = 'Doe, John';
    $query = new CRM_Contact_BAO_Query($params);
    [, , $where] = $query->query();
    $this->assertStringContainsString("contact_a.sort_name LIKE '%Doe, John%'", $where);
  }

  /**
   * Test combining all_tag_types with Activity and Case filters.
   *
   * Ensures duplicate unaliased joins are not generated.
   *
   * @dataProvider allTagSearchFiltersDataProvider
   * @throws \CRM_Core_Exception
   */
  public function testAllTagSearchCombinedWithActivityAndCase(array $params): void {
    $queryObj = new CRM_Contact_BAO_Query($params);
    $sql = $queryObj->getSearchSQL();
    $this->assertNotEmpty($sql);
    $dao = CRM_Core_DAO::executeQuery($sql);
    $this->assertNotNull($dao);
  }

  /**
   * Data provider for testAllTagSearchCombinedWithActivityAndCase.
   *
   * @return array
   */
  public static function allTagSearchFiltersDataProvider(): array {
    return [
      'tag + activity' => [
        [
          ['all_tag_types', '=', 1, 0, 0],
          ['tag', '=', 3, 0, 0],
          ['activity_type_id', '=', 3, 0, 0],
        ],
      ],
      'tag_search + activity' => [
        [
          ['all_tag_types', '=', 1, 0, 0],
          ['tag_search', '=', 'test', 0, 0],
          ['activity_type_id', '=', 3, 0, 0],
        ],
      ],
      'tag + case' => [
        [
          ['all_tag_types', '=', 1, 0, 0],
          ['tag', '=', 3, 0, 0],
          ['case_type_id', '=', 1, 0, 0],
        ],
      ],
      'tag_search + case' => [
        [
          ['all_tag_types', '=', 1, 0, 0],
          ['tag_search', '=', 'test', 0, 0],
          ['case_type_id', '=', 1, 0, 0],
        ],
      ],
    ];
  }

  /**
   * Test SQL injection prevention in location_type search parameter.
   */
  public function testLocationTypeSqlInjection(): void {
    $params = [
      [
        0 => 'location_type',
        1 => '=',
        2 => ['0) OR (1=1'],
        3 => 1,
        4 => 0,
      ],
    ];
    $query = new CRM_Contact_BAO_Query($params);
    $query->query(FALSE);
    $this->assertStringNotContainsString('1=1', $query->_whereClause);
    $this->assertStringContainsString('civicrm_address.location_type_id IN (0)', $query->_whereClause);
  }

  /**
   * Test SQL injection prevention in the relationship type search parameter.
   */
  public function testRelationshipTypeSqlInjection(): void {
    $relationshipTypeID = $this->getEmployeeRelationshipTypeID();
    $query = new CRM_Contact_BAO_Query([['relation_type_id', 'IN', ["$relationshipTypeID) OR (1=1_a_b"], 0, 0]]);
    $query->query(FALSE);
    $this->assertStringNotContainsString('1=1', $query->_whereClause);
  }

  /**
   * Test SQL injection prevention in the relationship target group search parameter.
   */
  public function testRelationshipTargetGroupSqlInjection(): void {
    $query = new CRM_Contact_BAO_Query([
      ['relation_type_id', 'IN', [$this->getEmployeeRelationshipTypeID() . '_a_b'], 0, 0],
      ['relation_target_group', 'IN', ['0) OR (1=1'], 0, 0],
    ]);
    $query->query(FALSE);
    $this->assertStringNotContainsString('1=1', $query->_whereClause);
    $this->assertStringContainsString('civicrm_relationship_group_contact.group_id IN (0)', $query->_whereClause);
  }

  /**
   * Test SQL injection prevention in the relationship permission search parameter.
   */
  public function testRelationshipPermissionSqlInjection(): void {
    $this->expectException(CRM_Core_Exception::class);
    new CRM_Contact_BAO_Query([
      ['relation_type_id', 'IN', [$this->getEmployeeRelationshipTypeID() . '_a_b'], 0, 0],
      ['relation_permission', 'IN', ['0) OR (1=1'], 0, 0],
    ]);
  }

  /**
   * Searching by relationship permission still accepts "no permission" (0).
   */
  public function testRelationshipPermissionNone(): void {
    $query = new CRM_Contact_BAO_Query([
      ['relation_type_id', 'IN', [$this->getEmployeeRelationshipTypeID() . '_a_b'], 0, 0],
      ['relation_permission', 'IN', ['0', '1'], 0, 0],
    ]);
    $query->query(FALSE);
    $this->assertStringContainsString('civicrm_relationship.is_permission_a_b IN (0,1)', $query->_whereClause);
  }

  private function getEmployeeRelationshipTypeID(): int {
    return \Civi\Api4\RelationshipType::get(FALSE)->addWhere('name_a_b', '=', 'Employee of')->execute()->single()['id'];
  }

  /**
   * A table value that is itself a join statement is used as-is.
   *
   * The join keyword may be at the very start of the string, in which case
   * it must not be wrapped in another JOIN ... ON (...) clause.
   */
  public function testFromClauseWithJoinAtStartOfTableValue(): void {
    $tables = [
      'civicrm_email' => 'JOIN civicrm_email ON civicrm_email.contact_id = contact_a.id',
    ];
    $from = CRM_Contact_BAO_Query::fromClause($tables);
    $this->assertStringContainsString('JOIN civicrm_email ON civicrm_email.contact_id = contact_a.id', $from);
    $this->assertStringNotContainsString('ON ( JOIN', $from);
  }

}
