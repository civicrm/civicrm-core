<?php

namespace api\v4\Custom;

use api\v4\Api4TestBase;
use Civi\Test\CiviEnvBuilder;

/**
 * @group headless
 */
class CustomGroupDisplaysTest extends Api4TestBase {

  public function setUpHeadless(): CiviEnvBuilder {
    $env = \Civi\Test::headless()
      ->install(['org.civicrm.search_kit'])
      ->apply();
    $this->applyComponentSettings();
    return $env;
  }

  public function testGetSearchKit(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => __FUNCTION__,
      'extends' => 'Contact',
      'style' => 'Tab with table',
      'is_multiple' => TRUE,
    ]);

    $this->saveTestRecords('CustomField', [
      'records' => [
        ['label' => 'column1'],
        ['label' => 'column2', 'is_active' => FALSE],
        ['label' => 'column3', 'in_selector' => FALSE],
        ['label' => 'column4'],
      ],
      'defaults' => [
        'custom_group_id.name' => __FUNCTION__,
        'is_active' => TRUE,
        'in_selector' => TRUE,
      ],
    ]);

    // check the managed record rendering
    $mgd = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', __FUNCTION__)
      ->execute()->single()['managed'];

    $this->assertCount(2, $mgd);
    // Match params should be set to prevent error on existing records
    $this->assertSame(['name'], $mgd[0]['params']['match']);
    $this->assertEquals(['saved_search_id', 'name'], $mgd[1]['params']['match']);
    // Inactive and not-in-selector columns should be excluded
    $this->assertEquals([
      'column1',
      'column4',
      'id',
      'entity_id',
    ], $mgd[0]['params']['values']['api_params']['select']);
    $this->assertEquals([
      'column1',
      'column4',
    ], array_column($mgd[1]['params']['values']['settings']['columns'], 'key'));
    $this->assertSame('Custom_testGetSearchKit', $mgd[1]['params']['values']['settings']['toolbar'][0]['entity']);
    $this->assertSame('add', $mgd[1]['params']['values']['settings']['toolbar'][0]['action']);

    // check the search kit exists
    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'Custom_testGetSearchKit_Search')
      ->execute()
      ->single();

    // check the search columns
    $this->assertEquals(['column1', 'column4', 'id', 'entity_id'], $search['api_params']['select']);

    // add a new field
    $this->saveTestRecords('CustomField', [
      'records' => [
        ['label' => 'column5'],
      ],
      'defaults' => [
        'custom_group_id.name' => __FUNCTION__,
        'is_active' => TRUE,
        'in_selector' => TRUE,
      ],
    ]);

    // check the new field column has been added
    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', 'Custom_testGetSearchKit_Search')
      ->execute()
      ->single();

    // check the search columns
    $this->assertTrue(in_array('column5', $search['api_params']['select']));

    // add date field
    $this->saveTestRecords('CustomField', [
      'records' => [
        ['label' => 'date_col', 'data_type' => 'Date', 'date_format' => 'yy'],
      ],
      'defaults' => [
        'custom_group_id.name' => __FUNCTION__,
        'is_active' => TRUE,
        'in_selector' => TRUE,
      ],
    ]);

    $mgd = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', __FUNCTION__)
      ->execute()->single()['managed'];

    $dateCol = array_values(array_filter($mgd[1]['params']['values']['settings']['columns'], fn($col) => ($col['key'] ?? NULL) === 'date_col'))[0] ?? NULL;
    $this->assertNotNull($dateCol);
    $this->assertSame('%Y', $dateCol['format']);
  }

  public function testContactReferenceField(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => __FUNCTION__,
      'extends' => 'Contact',
      'style' => 'Tab with table',
      'is_multiple' => TRUE,
    ]);

    $this->createTestRecord('CustomField', [
      'label' => 'my_contact_ref',
      'custom_group_id.name' => __FUNCTION__,
      'data_type' => 'ContactReference',
      'html_type' => 'Autocomplete-Select',
      'is_active' => TRUE,
      'in_selector' => TRUE,
    ]);

    $mgd = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', __FUNCTION__)
      ->execute()->single()['managed'];

    $savedSearchSelect = $mgd[0]['params']['values']['api_params']['select'];
    $this->assertContains('my_contact_ref', $savedSearchSelect);

    $columns = $mgd[1]['params']['values']['settings']['columns'];
    $col = array_values(array_filter($columns, fn($c) => ($c['key'] ?? NULL) === 'my_contact_ref.display_name'))[0] ?? NULL;
    $this->assertNotNull($col);
    $this->assertEquals([
      'entity' => 'Contact',
      'action' => 'view',
      'join' => 'my_contact_ref',
    ], $col['link']);
  }

  public function testEntityReferenceField(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => __FUNCTION__,
      'extends' => 'Contact',
      'style' => 'Tab with table',
      'is_multiple' => TRUE,
    ]);

    $this->createTestRecord('CustomField', [
      'label' => 'my_activity_ref',
      'custom_group_id.name' => __FUNCTION__,
      'data_type' => 'EntityReference',
      'fk_entity' => 'Activity',
      'html_type' => 'Autocomplete-Select',
      'is_active' => TRUE,
      'in_selector' => TRUE,
    ]);

    $this->createTestRecord('CustomField', [
      'label' => 'my_tag_ref',
      'custom_group_id.name' => __FUNCTION__,
      'data_type' => 'EntityReference',
      'fk_entity' => 'Tag',
      'html_type' => 'Autocomplete-Select',
      'is_active' => TRUE,
      'in_selector' => TRUE,
    ]);

    $mgd = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', __FUNCTION__)
      ->execute()->single()['managed'];

    $savedSearchSelect = $mgd[0]['params']['values']['api_params']['select'];
    $this->assertContains('my_activity_ref', $savedSearchSelect);
    $this->assertContains('my_tag_ref', $savedSearchSelect);

    $columns = $mgd[1]['params']['values']['settings']['columns'];

    // Activity reference has a view path, so it should have a link, icons, empty_value
    $actCol = array_values(array_filter($columns, fn($c) => ($c['key'] ?? NULL) === 'my_activity_ref.subject'))[0] ?? NULL;
    $this->assertNotNull($actCol);
    $this->assertSame('(no subject)', $actCol['empty_value'] ?? NULL);
    $this->assertSame('my_activity_ref.activity_type_id:icon', $actCol['icons'][0]['field'] ?? NULL);
    $this->assertEquals([
      'entity' => 'Activity',
      'action' => 'view',
      'join' => 'my_activity_ref',
    ], $actCol['link']);

    // Tag has no view path, so it should not have a link
    $tagCol = array_values(array_filter($columns, fn($c) => ($c['key'] ?? NULL) === 'my_tag_ref.label'))[0] ?? NULL;
    $this->assertNotNull($tagCol);
    $this->assertArrayNotHasKey('link', $tagCol);
  }

  public function testEntityReferenceFieldWithRewrite(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => __FUNCTION__,
      'extends' => 'Contact',
      'style' => 'Tab with table',
      'is_multiple' => TRUE,
    ]);

    $this->createTestRecord('CustomField', [
      'label' => 'my_contrib_ref',
      'custom_group_id.name' => __FUNCTION__,
      'data_type' => 'EntityReference',
      'fk_entity' => 'Contribution',
      'html_type' => 'Autocomplete-Select',
      'is_active' => TRUE,
      'in_selector' => TRUE,
    ]);

    $mgd = \Civi\Api4\CustomGroup::getSearchKit(FALSE)
      ->addWhere('name', '=', __FUNCTION__)
      ->execute()->single()['managed'];

    $savedSearchSelect = $mgd[0]['params']['values']['api_params']['select'];
    $this->assertContains('my_contrib_ref', $savedSearchSelect);

    $columns = $mgd[1]['params']['values']['settings']['columns'];
    $contribCol = array_values(array_filter($columns, fn($c) => ($c['key'] ?? NULL) === 'my_contrib_ref.contact_id.sort_name'))[0] ?? NULL;
    $this->assertNotNull($contribCol);
    $this->assertSame('[my_contrib_ref.contact_id.sort_name] - [my_contrib_ref.total_amount]', $contribCol['rewrite']);
    $this->assertEquals([
      'entity' => 'Contribution',
      'action' => 'view',
      'join' => 'my_contrib_ref',
    ], $contribCol['link']);
  }

  public function testGroupAndFieldSyncOnUpdateAndDelete(): void {
    $group = $this->createTestRecord('CustomGroup', [
      'title' => __FUNCTION__,
      'extends' => 'Contact',
      'style' => 'Tab with table',
      'is_multiple' => TRUE,
    ]);

    $this->saveTestRecords('CustomField', [
      'records' => [
        ['label' => 'col_a'],
        ['label' => 'col_b'],
      ],
      'defaults' => [
        'custom_group_id' => $group['id'],
        'is_active' => TRUE,
        'in_selector' => TRUE,
      ],
    ]);

    $searchName = "Custom_{$group['name']}_Search";
    $displayName = "Custom_{$group['name']}_Tab";

    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->execute()
      ->single();
    $this->assertContains('col_a', $search['api_params']['select']);
    $this->assertContains('col_b', $search['api_params']['select']);

    // Update a field to inactive and verify SavedSearch & SearchDisplay update
    \Civi\Api4\CustomField::update(FALSE)
      ->addWhere('custom_group_id', '=', $group['id'])
      ->addWhere('name', '=', 'col_b')
      ->addValue('is_active', FALSE)
      ->execute();

    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->execute()
      ->single();
    $this->assertContains('col_a', $search['api_params']['select']);
    $this->assertNotContains('col_b', $search['api_params']['select']);

    // Delete a field and verify stale metadata cache is not used
    \Civi\Api4\CustomField::delete(FALSE)
      ->addWhere('custom_group_id', '=', $group['id'])
      ->addWhere('name', '=', 'col_a')
      ->execute();

    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->execute()
      ->single();
    $this->assertNotContains('col_a', $search['api_params']['select']);

    $display = \Civi\Api4\SearchDisplay::get(FALSE)
      ->addWhere('saved_search_id.name', '=', $searchName)
      ->addWhere('name', '=', $displayName)
      ->execute()
      ->single();
    $this->assertNotContains('col_a', array_column($display['settings']['columns'], 'key'));

    // Update CustomGroup without passing name (exercises $e->object->name fallback)
    \Civi\Api4\CustomGroup::update(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->addValue('title', 'Updated Group Title')
      ->execute();

    $search = \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->execute()
      ->single();
    $this->assertSame('Updated Group Title Search', $search['label']);

    // Deactivate CustomGroup -> SavedSearch and SearchDisplay should be removed
    \Civi\Api4\CustomGroup::update(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->addValue('is_active', FALSE)
      ->execute();

    $this->assertSame(0, \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->selectRowCount()
      ->execute()
      ->count());

    // Re-activate CustomGroup -> SavedSearch and SearchDisplay should be recreated
    \Civi\Api4\CustomGroup::update(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->addValue('is_active', TRUE)
      ->execute();

    $this->assertSame(1, \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->selectRowCount()
      ->execute()
      ->count());

    // Delete CustomGroup -> SavedSearch should be removed
    \Civi\Api4\CustomGroup::delete(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->execute();

    $this->assertSame(0, \Civi\Api4\SavedSearch::get(FALSE)
      ->addWhere('name', '=', $searchName)
      ->selectRowCount()
      ->execute()
      ->count());
  }

}
