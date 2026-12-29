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
use Civi\Api4\Email;
use Civi\Api4\SavedSearch;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class SavedSearchTest extends Api4TestBase implements TransactionalInterface {

  /**
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\NotImplementedException
   */
  public function testContactSmartGroup(): void {
    $in = Contact::create(FALSE)->addValue('first_name', 'yes')->addValue('do_not_phone', TRUE)->execute()->first();
    $out = Contact::create(FALSE)->addValue('first_name', 'no')->addValue('do_not_phone', FALSE)->execute()->first();

    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'where' => [
            ['do_not_phone', '=', TRUE],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Contact Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $ins = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertCount(1, $ins);
    $this->assertArrayHasKey($in['id'], (array) $ins);

    $outs = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'NOT IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertArrayHasKey($out['id'], (array) $outs);
    $this->assertArrayNotHasKey($in['id'], (array) $outs);
  }

  public function testEmailSmartGroup(): void {
    $in = Contact::create(FALSE)->addValue('first_name', 'yep')->execute()->first();
    $out = Contact::create(FALSE)->addValue('first_name', 'nope')->execute()->first();
    $email = uniqid() . '@' . uniqid();
    Email::create(FALSE)->addValue('email', $email)->addValue('contact_id', $in['id'])->execute();

    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id'],
          'where' => [
            ['email', '=', $email],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Email Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $ins = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertCount(1, $ins);
    $this->assertArrayHasKey($in['id'], (array) $ins);

    $outs = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'NOT IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertArrayHasKey($out['id'], (array) $outs);
    $this->assertArrayNotHasKey($in['id'], (array) $outs);
  }

  public function testSmartGroupWithHaving(): void {
    $in = Contact::create(FALSE)->addValue('first_name', 'yes')->addValue('last_name', 'siree')->execute()->first();
    $in2 = Contact::create(FALSE)->addValue('first_name', 'yessir')->addValue('last_name', 'ee')->execute()->first();
    $out = Contact::create(FALSE)->addValue('first_name', 'yess')->execute()->first();

    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'CONCAT(first_name, last_name) AS whole_name'],
          'where' => [
            ['id', '>=', $in['id']],
          ],
          'having' => [
            ['whole_name', '=', 'yessiree'],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Having Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $ins = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertCount(2, $ins);
    $this->assertArrayHasKey($in['id'], (array) $ins);
    $this->assertArrayHasKey($in2['id'], (array) $ins);

    $outs = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'NOT IN', [$savedSearch['group']['id']]]],
    ])->indexBy('id');
    $this->assertArrayHasKey($out['id'], (array) $outs);
    $this->assertArrayNotHasKey($in['id'], (array) $outs);
    $this->assertArrayNotHasKey($in2['id'], (array) $outs);
  }

  /**
   * @dataProvider getContactIdAggregates
   */
  public function testGroupedSmartGroupTakesItsMembersFromAnAggregatedId(string $column, bool $takesFirst): void {
    $lastName = uniqid();
    $firstContact = Contact::create(FALSE)->addValue('last_name', $lastName)->execute()->first();
    Contact::create(FALSE)->addValue('last_name', $lastName)->execute();
    $other = Contact::create(FALSE)->addValue('last_name', $lastName . 'x')->execute()->first();

    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => [$column, 'last_name'],
          'where' => [['last_name', 'IN', [$lastName, $lastName . 'x']]],
          'groupBy' => ['last_name'],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Grouped Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $ins = Contact::get(FALSE)
      ->addWhere('groups', 'IN', [$savedSearch['group']['id']])
      ->execute()->column('id');
    $this->assertCount(2, $ins);
    $this->assertContains($other['id'], $ins);
    $this->assertEquals($takesFirst, in_array($firstContact['id'], $ins));
  }

  public static function getContactIdAggregates(): array {
    return [
      'MIN' => ['MIN(id) AS MIN_id', TRUE],
      'MAX' => ['MAX(id) AS MAX_id', FALSE],
      'GROUP_FIRST' => ['GROUP_FIRST(id ORDER BY id) AS GROUP_FIRST_id', TRUE],
    ];
  }

  public function testSmartGroupGroupedByItsContactIdColumn(): void {
    $twice = Contact::create(FALSE)->addValue('first_name', 'twice')->execute()->first();
    $once = Contact::create(FALSE)->addValue('first_name', 'once')->execute()->first();
    $domain = uniqid() . '.example.org';
    foreach ([[$twice, 'a'], [$twice, 'b'], [$once, 'c']] as [$contact, $local]) {
      Email::create(FALSE)->addValue('contact_id', $contact['id'])->addValue('email', "$local@$domain")->execute();
    }

    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => ['contact_id', 'COUNT(id) AS COUNT_id'],
          'where' => [['email', 'LIKE', "%@$domain"]],
          'groupBy' => ['contact_id'],
          'having' => [['COUNT_id', '>=', 2]],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Grouped By Contact Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $ins = Contact::get(FALSE)
      ->addWhere('groups', 'IN', [$savedSearch['group']['id']])
      ->execute()->column('id');
    $this->assertEquals([$twice['id']], $ins);
  }

  public function testSmartGroupRefusesACountAsItsContactIds(): void {
    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'select' => ['COUNT(id) AS COUNT_id', 'contact_type'],
          'groupBy' => ['contact_type'],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Count Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('must hold contact IDs');
    Contact::get(FALSE)
      ->addWhere('groups', 'IN', [$savedSearch['group']['id']])
      ->execute();
  }

  public function testSmartGroupRefusesACountAsItsContactIdsInACombinedSearch(): void {
    $savedSearch = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'EntitySet',
        'api_params' => [
          'version' => 4,
          'select' => ['COUNT_id'],
          'sets' => [
            ['UNION ALL', 'Contact', 'get', ['select' => ['COUNT(id) AS COUNT_id'], 'groupBy' => ['contact_type']]],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['title' => 'Count Set Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('must hold contact IDs');
    Contact::get(FALSE)
      ->addWhere('groups', 'IN', [$savedSearch['group']['id']])
      ->execute();
  }

  /**
   * A smart group whose first column is a contact reference leaves out rows where it is empty.
   */
  public function testSmartGroupOfEmployersSkipsContactsWithoutOne(): void {
    $employerId = $this->createTestRecord('Contact', [
      'contact_type' => 'Organization',
      'organization_name' => 'Employer Test',
    ])['id'];
    $source = uniqid();
    $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'employed', 'employer_id' => $employerId],
        ['first_name' => 'unemployed'],
      ],
      'defaults' => ['contact_type' => 'Individual', 'source' => $source],
    ]);
    $savedSearchId = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'api_params' => [
        'version' => 4,
        'select' => ['employer_id', 'sort_name'],
        'where' => [['source', '=', $source]],
      ],
    ])['id'];
    $groupId = $this->createTestRecord('Group', [
      'title' => 'Employer Test',
      'saved_search_id' => $savedSearchId,
    ])['id'];

    $members = Contact::get(FALSE)
      ->addWhere('groups', 'IN', [$groupId])
      ->execute()->column('id');
    $this->assertSame([$employerId], $members);
  }

  public function testMultipleSmartGroups(): void {
    $inGroup = $outGroup = [];
    $inName = uniqid('inGroup');
    $outName = uniqid('outGroup');
    for ($i = 0; $i < 10; ++$i) {
      $inGroup[] = Contact::create(FALSE)
        ->setValues(['first_name' => "$i", 'last_name' => $inName])
        ->execute()->first()['id'];
      $outGroup[] = Contact::create(FALSE)
        ->setValues(['first_name' => "$i", 'last_name' => $outName])
        ->execute()->first()['id'];
    }

    $parentGroupId = \Civi\Api4\Group::create(FALSE)
      ->setValues(['title' => uniqid()])
      ->execute()->first()['id'];

    $savedSearchA = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'where' => [
            ['last_name', '=', $inName],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['parents' => [$parentGroupId], 'title' => 'In A Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $savedSearchB = civicrm_api4('SavedSearch', 'create', [
      'values' => [
        'api_entity' => 'Contact',
        'api_params' => [
          'version' => 4,
          'where' => [
            ['last_name', 'IN', [$inName, $outName]],
            ['first_name', '>', '4'],
          ],
        ],
      ],
      'chain' => [
        'group' => ['Group', 'create', ['values' => ['parents' => [$parentGroupId], 'title' => 'In B Test', 'saved_search_id' => '$id']], 0],
      ],
    ])->first();

    $bothGroups = civicrm_api4('Contact', 'get', [
      'where' => [['groups:name', 'IN', [$savedSearchA['group']['name'], $savedSearchB['group']['name']]]],
    ]);
    $this->assertCount(15, $bothGroups);

    // Parent group includes both groups a & b so should give the same results as above
    $parentGroup = civicrm_api4('Contact', 'get', [
      'where' => [['groups', 'IN', [$parentGroupId]]],
    ]);
    $this->assertCount(15, $parentGroup);

    $aNotB = civicrm_api4('Contact', 'get', [
      'where' => [
        ['groups:name', 'IN', [$savedSearchA['group']['name']]],
        ['groups:name', 'NOT IN', [$savedSearchB['group']['name']]],
      ],
    ]);
    $this->assertCount(5, $aNotB);
  }

  public function testSearchTemplateGet(): void {
    $name = uniqid();
    $savedSearch = $this->createTestRecord('SavedSearch', [
      'name' => $name,
      'is_template' => TRUE,
    ]);

    // APIv4 automatically excludes is_template from normal GET
    $getWithout = SavedSearch::get(FALSE)
      ->setSelect(['id', 'name'])
      ->execute()->column('name', 'id');
    $this->assertArrayNotHasKey($savedSearch['id'], $getWithout);

    // Get by name will override that exclusion rule
    $getWith = SavedSearch::get(FALSE)
      ->addWhere('name', '=', $name)
      ->setSelect(['id', 'name'])
      ->execute()->column('name', 'id');
    $this->assertCount(1, $getWith);
    $this->assertArrayHasKey($savedSearch['id'], $getWith);
  }

  /**
   * Form values are stored as entered, so that they come back unchanged from the api
   * and mean the same thing to code which reads them straight from the database.
   */
  public function testFormValuesAreNotHtmlEncoded(): void {
    $formValues = [
      'join' => ['Contact_Email_contact_id_01' => 'Emails <primary> & "other"'],
      'age' => ['>=' => '<b>18</b>'],
      'sort_name' => 'a < b > c',
    ];
    $id = $this->createTestRecord('SavedSearch', [
      'api_entity' => 'Contact',
      'form_values' => $formValues,
    ])['id'];
    $this->assertSame($formValues, $this->getStoredFormValues($id));
    $this->assertSame($formValues, $this->getFormValuesFromApi($id));

    $formValues['sort_name'] = 'c > b < a';
    SavedSearch::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('form_values', $formValues)
      ->execute();
    $this->assertSame($formValues, $this->getStoredFormValues($id));
    $this->assertSame($formValues, $this->getFormValuesFromApi($id));
  }

  private function getStoredFormValues(int $id): array {
    $stored = \CRM_Core_DAO::singleValueQuery('SELECT form_values FROM civicrm_saved_search WHERE id = %1', [1 => [$id, 'Integer']]);
    return \CRM_Utils_String::unserialize($stored);
  }

  private function getFormValuesFromApi(int $id): array {
    return SavedSearch::get(FALSE)
      ->addSelect('form_values')
      ->addWhere('id', '=', $id)
      ->execute()->single()['form_values'];
  }

}
