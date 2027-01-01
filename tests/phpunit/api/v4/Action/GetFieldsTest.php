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


namespace api\v4\Action;

use api\v4\Api4TestBase;
use Civi\Api4\ACLEntityRole;
use Civi\Api4\Activity;
use Civi\Api4\Address;
use Civi\Api4\Campaign;
use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\ContributionSoft;
use Civi\Api4\CustomGroup;
use Civi\Api4\Email;
use Civi\Api4\EntityTag;
use Civi\Api4\Afform;
use Civi\Api4\OptionGroup;
use Civi\Api4\OptionValue;
use Civi\Api4\PCP;
use Civi\Api4\Tag;
use Civi\Api4\UserJob;
use Civi\Api4\Utils\CoreUtil;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class GetFieldsTest extends Api4TestBase implements TransactionalInterface {

  protected ?array $enableComponents = ['*'];

  public function testOptionsAreReturned(): void {
    $fields = Contact::getFields(FALSE)
      ->execute()
      ->indexBy('name');
    $this->assertTrue($fields['gender_id']['options']);
    $this->assertFalse($fields['first_name']['options']);

    $fields = Contact::getFields(FALSE)
      ->setLoadOptions(TRUE)
      ->execute()
      ->indexBy('name');
    $this->assertTrue(is_array($fields['gender_id']['options']));
    $this->assertFalse($fields['first_name']['options']);
  }

  public function testLoadOptionsWildcard(): void {
    $contactFields = Contact::getFields(FALSE)
      ->setLoadOptions('*')
      ->addWhere('name', 'IN', ['first_name', 'contact_type'])
      ->execute()->indexBy('name');
    $this->assertFalse($contactFields['first_name']['options']);
    $this->assertEqualsCanonicalizing(['id', 'name', 'label', 'icon'], array_keys($contactFields['contact_type']['options'][0]));

    // Group names are only fetched by the option callback if requested
    $group = $this->createTestRecord('Group', ['name' => 'wildcard_group', 'title' => 'Wildcard Title']);
    $groupField = Contact::getFields(FALSE)
      ->setLoadOptions('*')
      ->addWhere('name', '=', 'groups')
      ->execute()->single();
    $groupNames = array_column($groupField['options'], 'name', 'id');
    $this->assertSame('wildcard_group', $groupNames[$group['id']]);

    // Internal option keys (e.g. table_name) are not returned
    $extends = CustomGroup::getFields(FALSE)
      ->setLoadOptions('*')
      ->addWhere('name', '=', 'extends')
      ->execute()->single();
    $activity = array_column($extends['options'], NULL, 'id')['Activity'];
    $this->assertSame('activity_type_id', $activity['grouping']);
    $this->assertArrayNotHasKey('table_name', $activity);
    $this->assertArrayNotHasKey('allow_is_multiple', $activity);
  }

  public function testLoadOptionsRejectsOtherStrings(): void {
    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('Parameter "loadOptions" is not of the correct type');
    Contact::getFields(FALSE)
      ->setLoadOptions('label')
      ->execute();
  }

  public function testContactGetFields(): void {
    $fields = Contact::getFields(FALSE)
      ->setAction('create')
      ->execute()
      ->indexBy('name');
    // Ensure table & column are returned
    $this->assertSame('civicrm_contact', $fields['contact_type']['table_name']);
    $this->assertSame('display_name', $fields['display_name']['column_name']);

    // Check suffixes
    $this->assertEquals(['name', 'label', 'icon'], $fields['contact_type']['suffixes']);
    $this->assertEquals(['name', 'label', 'icon'], $fields['contact_sub_type']['suffixes']);

    // Check `readonly`
    $this->assertTrue($fields['display_name']['readonly']);
    $this->assertTrue($fields['sort_name']['readonly']);
    $this->assertFalse($fields['first_name']['readonly']);
    $this->assertTrue($fields['id']['readonly']);

    // Check `required` and `nullable`
    $this->assertFalse($fields['is_opt_out']['required']);
    $this->assertFalse($fields['is_deleted']['required']);
    $this->assertFalse($fields['is_deleted']['nullable']);
    $this->assertFalse($fields['id']['nullable']);
    $this->assertFalse($fields['id']['required']);
    $this->assertNull($fields['id']['default_value']);

    $this->assertEquals(['import', 'export', 'duplicate_matching'], $fields['id']['usage']);

    $this->assertSame('contact_type', $fields['contact_sub_type']['input_attrs']['control_field']);
    $this->assertTrue($fields['contact_sub_type']['input_attrs']['multiple']);

    // Check date format
    $this->assertTrue($fields['birth_date']['input_attrs']['date']);
    $this->assertFalse($fields['birth_date']['input_attrs']['time']);
    $this->assertArrayNotHasKey('format_type', $fields['birth_date']['input_attrs']);

    // Check extra fields
    $this->assertSame('Integer', $fields['address_primary']['data_type']);
    $this->assertSame('Email', $fields['email_primary']['fk_entity']);
  }

  public function testComponentFields(): void {
    \CRM_Core_BAO_ConfigSetting::disableComponent('CiviCampaign');
    $fields = \Civi\Api4\Event::getFields()
      ->addWhere('name', 'CONTAINS', 'campaign')
      ->execute();
    $this->assertCount(0, $fields);
    \CRM_Core_BAO_ConfigSetting::enableComponent('CiviCampaign');
    $fields = \Civi\Api4\Event::getFields()
      ->addWhere('name', 'CONTAINS', 'campaign')
      ->execute();
    $this->assertCount(1, $fields);
  }

  public function testEmailFields(): void {
    $getFields = Email::getFields(FALSE)
      ->setAction('get')
      ->execute()->indexBy('name');

    $this->assertSame('Text', $getFields['email']['input_type']);

    $createFields = Email::getFields(FALSE)
      ->setAction('create')
      ->execute()->indexBy('name');

    $this->assertSame('Email', $createFields['email']['input_type']);
    $this->assertIsInt($createFields['location_type_id']['default_value']);

    // Check `required` and `nullable`
    $this->assertFalse($createFields['is_primary']['required']);
    $this->assertFalse($createFields['is_primary']['nullable']);
    $this->assertFalse($createFields['is_primary']['default_value']);
    $this->assertFalse($createFields['id']['required']);
    $this->assertFalse($createFields['id']['nullable']);
    $this->assertNull($createFields['id']['default_value']);
  }

  public function testInternalPropsAreHidden(): void {
    // Public getFields should not contain @internal props
    $fields = Contact::getFields(FALSE)
      ->execute();
    foreach ($fields as $field) {
      $this->assertArrayNotHasKey('output_formatters', $field);
    }
    // Internal entityFields should contain @internal props
    $fields = Contact::get(FALSE)
      ->entityFields();
    foreach ($fields as $field) {
      $this->assertArrayHasKey('output_formatters', $field);
    }
  }

  public function testPrefetchDisabled(): void {
    Campaign::create()->setValues(['name' => 'Big Campaign', 'title' => 'Biggie'])->execute();
    // The campaign_id field has prefetch = disabled in the schema,
    // Which means the options will NOT load but suffixes are still available
    $fields = Contribution::getFields(FALSE)
      ->setLoadOptions(['name', 'label'])
      ->execute()->indexBy('name');
    $this->assertFalse($fields['campaign_id']['options']);
    $this->assertEquals(['name', 'label'], $fields['campaign_id']['suffixes']);
  }

  public function testRequiredAndNullableAndDeprecated(): void {
    $actFields = Activity::getFields(FALSE)
      ->setAction('create')
      ->execute()->indexBy('name');

    $this->assertFalse($actFields['id']['required']);
    $this->assertFalse($actFields['id']['nullable']);
    $this->assertTrue($actFields['activity_type_id']['required']);
    $this->assertFalse($actFields['activity_type_id']['nullable']);
    $this->assertNull($actFields['activity_type_id']['default_value']);
    $this->assertFalse($actFields['is_deleted']['required']);
    $this->assertFalse($actFields['is_deleted']['nullable']);
    $this->assertFalse($actFields['is_deleted']['default_value']);
    $this->assertFalse($actFields['subject']['required']);
    $this->assertTrue($actFields['subject']['nullable']);
    $this->assertFalse($actFields['subject']['deprecated']);
    $this->assertTrue($actFields['phone_id']['deprecated']);
    $this->assertSame('now', $actFields['created_date']['default_value']);
    $this->assertSame('now', $actFields['activity_date_time']['default_value']);
    $this->assertSame('Date', $actFields['activity_date_time']['input_type']);

    $getFields = Activity::getFields(FALSE)
      ->setAction('get')
      ->execute()->indexBy('name');

    $this->assertFalse($getFields['is_deleted']['required']);
    $this->assertFalse($getFields['is_deleted']['nullable']);
    $this->assertFalse($getFields['is_deleted']['default_value']);

    $aclFields = ACLEntityRole::getFields(FALSE)
      ->setAction('create')
      ->execute()->indexBy('name');
    $this->assertTrue($aclFields['is_active']['default_value']);
    $this->assertFalse($aclFields['is_active']['nullable']);
    $this->assertFalse($aclFields['is_active']['required']);

    $optionValueFields = OptionValue::getFields(FALSE)
      ->setAction('create')
      ->execute()->indexBy('name');
    $this->assertIsInt($optionValueFields['filter']['default_value']);
    $this->assertSame(0, $optionValueFields['filter']['default_value']);
  }

  public function testActivityTagGetFields(): void {
    Tag::delete(FALSE)
      ->addWhere('used_for:name', 'CONTAINS', 'Activity')
      ->execute();

    $tagField = Activity::getFields(FALSE)
      ->addWhere('name', '=', 'tags')
      ->setLoadOptions(['id', 'name', 'label', 'description', 'color'])
      ->execute()->single();
    $this->assertEquals([], $tagField['options']);

    Tag::create(FALSE)
      ->addValue('used_for:name', ['Activity'])
      ->addValue('label', 'Act Tag')
      ->addValue('description', 'Test tag for activities')
      ->addValue('color', '#aaaaaa')
      ->execute();

    $tagField = Activity::getFields(FALSE)
      ->addWhere('name', '=', 'tags')
      ->setLoadOptions(['id', 'name', 'label', 'description', 'color'])
      ->execute()->single();
    $this->assertCount(1, $tagField['options']);
    $this->assertIsInt($tagField['options'][0]['id']);
    $this->assertSame('Act_Tag', $tagField['options'][0]['name']);
    $this->assertSame('Test tag for activities', $tagField['options'][0]['description']);
    $this->assertSame('#aaaaaa', $tagField['options'][0]['color']);
  }

  public function testIdIsInt(): void {
    $field = ContributionSoft::getFields(FALSE)
      ->addWhere('name', '=', 'soft_credit_type_id')
      ->setLoadOptions(['id', 'name'])
      ->execute()->single();

    $this->assertIsInt($field['options'][0]['id']);
  }

  public function testGetSuffixes(): void {
    $actFields = Activity::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertEquals(['name', 'label', 'description'], $actFields['engagement_level']['suffixes']);
    $this->assertEquals(['name', 'label', 'description', 'icon'], $actFields['activity_type_id']['suffixes']);
    $this->assertEquals(['name', 'label', 'description', 'color'], $actFields['status_id']['suffixes']);
    $this->assertEquals(['name', 'label', 'description', 'color'], $actFields['tags']['suffixes']);

    $addressFields = Address::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertEquals(['label', 'abbr'], $addressFields['country_id']['suffixes']);
    $this->assertEquals(['label', 'abbr'], $addressFields['county_id']['suffixes']);
    $this->assertEquals(['label', 'abbr'], $addressFields['state_province_id']['suffixes']);

    $customGroupFields = CustomGroup::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertEquals(['name', 'label', 'grouping', 'icon'], $customGroupFields['extends']['suffixes']);
    $this->assertEquals(['name', 'label', 'grouping'], $customGroupFields['extends_entity_column_id']['suffixes']);

    $userJobFields = UserJob::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertEquals(['name', 'label', 'url'], $userJobFields['job_type']['suffixes']);
  }

  public function testDynamicFks(): void {
    $tagFields = EntityTag::getFields(FALSE)
      ->execute()->indexBy('name');
    $this->assertSame('Tag', $tagFields['tag_id']['fk_entity']);
    $this->assertEmpty($tagFields['entity_id']['fk_entity']);
    $this->assertSame('Activity', $tagFields['entity_id']['dfk_entities']['civicrm_activity']);
    $this->assertSame('entity_table', $tagFields['entity_id']['input_attrs']['control_field']);

    $tagFields = EntityTag::getFields(FALSE)
      ->addValue('entity_table', 'civicrm_activity')
      ->execute()->indexBy('name');
    // fk_entity should be specific to specified entity_table, but dfk_entities should still contain all values
    $this->assertSame('Activity', $tagFields['entity_id']['fk_entity']);
    $this->assertSame('Contact', $tagFields['entity_id']['dfk_entities']['civicrm_contact']);
    $this->assertSame('id', $tagFields['entity_id']['fk_column']);

    $tagFields = EntityTag::getFields(FALSE)
      ->addValue('entity_table:name', 'Contact')
      ->execute()->indexBy('name');
    $this->assertSame('Contact', $tagFields['entity_id']['fk_entity']);
    $this->assertSame('SavedSearch', $tagFields['entity_id']['dfk_entities']['civicrm_saved_search']);

    $pcpFields = PCP::getFields(FALSE)
      ->addValue('page_type:name', 'ContributionPage')
      ->setLoadOptions(['id', 'name', 'label'])
      ->execute()->indexBy('name');
    $this->assertSame('ContributionPage', $pcpFields['page_id']['fk_entity']);
    $this->assertSame('ContributionPage', $pcpFields['page_id']['dfk_entities']['contribute']);
    $this->assertSame('Event', $pcpFields['page_id']['dfk_entities']['event']);
    $options = array_column($pcpFields['page_type']['options'], 'name', 'id');
    $this->assertSame('ContributionPage', $options['contribute']);
    $this->assertSame('Event', $options['event']);

    // A value naming no target, such as an unlinked UFJoin, leaves the FK unresolved.
    foreach (['', 'civicrm_nonexistent'] as $entityTable) {
      $tagFields = EntityTag::getFields(FALSE)
        ->addValue('entity_table', $entityTable)
        ->execute()->indexBy('name');
      $this->assertEmpty($tagFields['entity_id']['fk_entity']);
    }
  }

  public function testEmptyOptionListIsReturnedAsAnArray(): void {
    Tag::delete(FALSE)
      ->addWhere('used_for', '=', 'civicrm_activity')
      ->execute();
    $field = EntityTag::getFields(FALSE)
      ->addValue('entity_table', 'civicrm_activity')
      ->addWhere('name', '=', 'tag_id')
      ->setLoadOptions(TRUE)
      ->execute()->single();
    // There are no tags for Activity but it should still be returned as an array
    $this->assertIsArray($field['options']);
    $this->assertEmpty($field['options']);
  }

  public function testFiltersAreReturned(): void {
    $field = Contact::getFields(FALSE)
      ->addWhere('name', '=', 'employer_id')
      ->execute()->single();
    $this->assertEquals(['contact_type' => 'Organization'], $field['input_attrs']['filter']);
  }

  public function testTopSortFields(): void {
    $sampleFields = [
      [
        'name' => 'd',
        'title' => 'Fourth',
        'input_attrs' => [
          'control_field' => 'a',
        ],
      ],
      [
        'name' => 'a',
        'title' => 'Third',
        'input_attrs' => [
          'control_field' => 'c',
        ],
      ],
      [
        'name' => 'b',
        'title' => 'First',
      ],
      [
        'name' => 'c',
        'title' => 'Second',
        'input_attrs' => [
          'control_field' => 'b',
        ],
      ],
    ];
    CoreUtil::topSortFields($sampleFields);
    $this->assertEquals(['First', 'Second', 'Third', 'Fourth'], array_column($sampleFields, 'title'));
  }

  public static function entityFieldsWithDependencies(): array {
    return [
      ['Contact', ['contact_type', 'contact_sub_type']],
      ['Case', ['case_type_id', 'status_id']],
      ['EntityTag', ['entity_table', 'tag_id']],
      ['Address', ['country_id', 'state_province_id', 'county_id']],
      ['ActionSchedule', ['mapping_id', 'entity_value', 'entity_status']],
      ['CustomGroup', ['extends', 'extends_entity_column_id', 'extends_entity_column_value']],
    ];
  }

  /**
   * @dataProvider entityFieldsWithDependencies
   */
  public function testTopSortEntityFields(string $entityName, array $orderedFieldNames): void {
    $entityFields = (array) civicrm_api4($entityName, 'getFields', [
      'checkPermissions' => FALSE,
      'where' => [['name', 'IN', $orderedFieldNames]],
    ]);
    // Try sorting with different starting orders; the outcome should always be the same
    $entityFields2 = array_reverse($entityFields);
    CoreUtil::topSortFields($entityFields);
    CoreUtil::topSortFields($entityFields2);
    $this->assertEquals($orderedFieldNames, array_column($entityFields, 'name'));
    $this->assertEquals($orderedFieldNames, array_column($entityFields2, 'name'));
  }

  /**
   * `grouping` is an offered option-value field but is also a reserved word in SQL,
   * so loading options for a field that uses it must still produce valid sql.
   */
  public function testLoadOptionsWithReservedWordFieldName(): void {
    // `afform_type` is a pseudoconstant on a Basic entity, so its options are read
    // by BasicGetFieldsAction rather than through the schema.
    OptionGroup::update(FALSE)
      ->addWhere('name', '=', 'afform_type')
      ->addValue('option_value_fields', ['name', 'label', 'icon', 'description', 'grouping'])
      ->execute();
    OptionValue::update(FALSE)
      ->addWhere('option_group_id.name', '=', 'afform_type')
      ->addWhere('name', '=', 'search')
      ->addValue('grouping', 'searchlike')
      ->execute();
    \Civi::cache('metadata')->clear();

    $field = Afform::getFields(FALSE)
      ->setLoadOptions(['id', 'name', 'label', 'grouping'])
      ->addWhere('name', '=', 'type')
      ->execute()->single();

    $options = array_column($field['options'], 'grouping', 'name');
    $this->assertArrayHasKey('search', $options);
    $this->assertSame('searchlike', $options['search']);
  }

}
