<?php
namespace Civi\Search;

use api\v4\Api4TestBase;
use Civi\API\Event\AuthorizeEvent;
use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Contact;
use Civi\Test\CiviEnvBuilder;

require_once __DIR__ . '/../../../../../../tests/phpunit/api/v4/Api4TestBase.php';

/**
 * @group headless
 */
class AdminTest extends Api4TestBase {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()->installMe(__DIR__)->apply();
  }

  /**
   */
  public function testGetJoins(): void {
    \CRM_Core_BAO_ConfigSetting::disableComponent('CiviCase');
    $allowedEntities = Admin::getSchema();
    $this->assertArrayNotHasKey('Case', $allowedEntities);
    $this->assertArrayNotHasKey('CaseContact', $allowedEntities);

    \CRM_Core_BAO_ConfigSetting::enableComponent('CiviCase');
    $allowedEntities = Admin::getSchema();
    $this->assertArrayHasKey('Case', $allowedEntities);
    $this->assertArrayHasKey('CaseContact', $allowedEntities);

    $joins = Admin::getJoins($allowedEntities);
    $this->assertNotEmpty($joins);

    $groupContactJoins = \CRM_Utils_Array::filter($joins['Group'], [
      'entity' => 'Contact',
      'bridge' => 'GroupContact',
      'alias' => 'Group_GroupContact_Contact',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $groupContactJoins);
    $groupContactJoin = reset($groupContactJoins);
    $this->assertEquals(
      ['GroupContact', ['id', '=', 'Group_GroupContact_Contact.group_id']],
      $groupContactJoin['conditions']
    );
    $this->assertEquals(
      [
        ['Group_GroupContact_Contact.is_deleted', '=', FALSE],
        ['Group_GroupContact_Contact.status:name', '=', '"Added"'],
      ],
      $groupContactJoin['defaults']
    );

    $relationshipJoins = \CRM_Utils_Array::filter($joins['Contact'], [
      'entity' => 'Contact',
      'bridge' => 'RelationshipCache',
      'alias' => 'Contact_RelationshipCache_Contact',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $relationshipJoins);
    $relationshipJoin = reset($relationshipJoins);
    $this->assertEquals(
      ['RelationshipCache', ['id', '=', 'Contact_RelationshipCache_Contact.far_contact_id']],
      $relationshipJoin['conditions']
    );
    $this->assertEquals(
      [
        ['Contact_RelationshipCache_Contact.is_deleted', '=', FALSE],
        ['Contact_RelationshipCache_Contact.near_relation:name', '=', '"Child of"'],
        ['Contact_RelationshipCache_Contact.is_current', '=', TRUE],
      ],
      $relationshipJoin['defaults']
    );

    $relationshipCacheJoins = $joins['RelationshipCache'];
    $this->assertCount(4, $relationshipCacheJoins);
    $this->assertEquals(['RelationshipType', 'Contact', 'Contact', 'Case'], array_column($relationshipCacheJoins, 'entity'));

    $eventParticipantJoins = \CRM_Utils_Array::filter($joins['Event'], [
      'entity' => 'Participant',
      'alias' => 'Event_Participant_event_id',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $eventParticipantJoins);
    $eventParticipantJoin = reset($eventParticipantJoins);
    $this->assertNull($eventParticipantJoin['bridge'] ?? NULL);
    $this->assertEquals(
      [['id', '=', 'Event_Participant_event_id.event_id']],
      $eventParticipantJoin['conditions']
    );

    $tagActivityJoins = \CRM_Utils_Array::filter($joins['Tag'], [
      'entity' => 'Activity',
      'bridge' => 'EntityTag',
      'alias' => 'Tag_EntityTag_Activity',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $tagActivityJoins);
    $tagActivityJoin = reset($tagActivityJoins);
    $this->assertEquals(
      ['EntityTag', ['id', '=', 'Tag_EntityTag_Activity.tag_id']],
      $tagActivityJoin['conditions']
    );

    $activityTagJoins = \CRM_Utils_Array::filter($joins['Activity'], [
      'entity' => 'Tag',
      'bridge' => 'EntityTag',
      'alias' => 'Activity_EntityTag_Tag',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $activityTagJoins);
    $activityTagJoin = reset($activityTagJoins);
    $this->assertEquals(
      ['EntityTag', ['id', '=', 'Activity_EntityTag_Tag.entity_id'], ['Activity_EntityTag_Tag.entity_table', '=', "'civicrm_activity'"]],
      $activityTagJoin['conditions']
    );

    // Ensure joins exist btw custom group & custom fields
    $customGroupToField = \CRM_Utils_Array::filter($joins['CustomGroup'], [
      'entity' => 'CustomField',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $customGroupToField);
    $customFieldToGroup = \CRM_Utils_Array::filter($joins['CustomField'], [
      'entity' => 'CustomGroup',
      'multi' => FALSE,
    ]);
    $this->assertCount(1, $customFieldToGroup);

    // Ensure joins btw option group and option value
    $optionGroupToValue = \CRM_Utils_Array::filter($joins['OptionGroup'], [
      'entity' => 'OptionValue',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $optionGroupToValue);
    $optionValueToGroup = \CRM_Utils_Array::filter($joins['OptionValue'], [
      'entity' => 'OptionGroup',
      'multi' => FALSE,
    ]);
    $this->assertCount(1, $optionValueToGroup);

    // Location joins
    $addressJoins = \CRM_Utils_Array::filter($joins['Individual'], [
      'entity' => 'Address',
      'multi' => TRUE,
    ]);
    $this->assertCount(1, $addressJoins);
    $addressJoin = reset($addressJoins);
    $this->assertEquals(
      [['id', '=', 'Contact_Address_contact_id.contact_id']],
      $addressJoin['conditions']
    );
    $this->assertEquals(
      [['Contact_Address_contact_id.is_primary', '=', TRUE]],
      $addressJoin['defaults']
    );

    // LocBlock joins
    $locBlockAddress = array_values(\CRM_Utils_Array::filter($joins['LocBlock'], [
      'entity' => 'Address',
    ]));
    $this->assertCount(2, $locBlockAddress);
    $this->assertEquals(
      [['address_id', '=', 'LocBlock_Address_address_id.id']],
      $locBlockAddress[0]['conditions']
    );
    // Should have no defaults because it's a straight 1-1 join
    $this->assertEquals(
      [],
      $locBlockAddress[0]['defaults']
    );
  }

  public function testEntityRefGetJoins(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => 'EntityRefFields',
      'extends' => 'Individual',
    ]);
    $this->createTestRecord('CustomField', [
      'label' => 'Favorite Nephew',
      'name' => 'favorite_nephew',
      'custom_group_id.name' => 'EntityRefFields',
      'html_type' => 'Autocomplete-Select',
      'data_type' => 'EntityReference',
      'fk_entity' => 'Contact',
    ]);
    $allowedEntities = Admin::getSchema();
    $joins = Admin::getJoins($allowedEntities);

    $entityRefJoins = \CRM_Utils_Array::filter($joins['Contact'], ['alias' => 'Contact_Contact_favorite_nephew']);
    $this->assertCount(1, $entityRefJoins);
    $entityRefJoin = reset($entityRefJoins);
    $this->assertEquals([['EntityRefFields.favorite_nephew', '=', 'Contact_Contact_favorite_nephew.id']], $entityRefJoin['conditions']);
    $this->assertStringContainsString('Favorite Nephew', $entityRefJoin['label']);
  }

  public function testMultiRecordCustomGetJoins(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => 'Multiple Things',
      'name' => 'MultiRecordActivity',
      'extends' => 'Activity',
      'is_multiple' => TRUE,
    ]);
    $this->createTestRecord('CustomField', [
      'label' => 'Ref Group',
      'name' => 'ref_group',
      'custom_group_id.name' => 'MultiRecordActivity',
      'html_type' => 'Autocomplete-Select',
      'data_type' => 'EntityReference',
      'fk_entity' => 'Group',
    ]);
    $allowedEntities = Admin::getSchema();
    $joins = Admin::getJoins($allowedEntities);

    $entityRefJoins = \CRM_Utils_Array::filter($joins['Custom_MultiRecordActivity'], ['alias' => 'Custom_MultiRecordActivity_Group_ref_group']);
    $this->assertCount(1, $entityRefJoins);
    $entityRefJoin = reset($entityRefJoins);
    $this->assertEquals([['ref_group', '=', 'Custom_MultiRecordActivity_Group_ref_group.id']], $entityRefJoin['conditions']);

    $reverseJoins = \CRM_Utils_Array::filter($joins['Group'], ['alias' => 'Group_Custom_MultiRecordActivity_ref_group']);
    $this->assertCount(1, $reverseJoins);
    $reverseJoin = reset($reverseJoins);
    $this->assertEquals([['id', '=', 'Group_Custom_MultiRecordActivity_ref_group.ref_group']], $reverseJoin['conditions']);

    $activityToCustomJoins = \CRM_Utils_Array::filter($joins['Activity'], ['alias' => 'Activity_Custom_MultiRecordActivity_entity_id']);
    $this->assertCount(1, $activityToCustomJoins);
    $activityToCustomJoin = reset($activityToCustomJoins);
    $this->assertEquals([['id', '=', 'Activity_Custom_MultiRecordActivity_entity_id.entity_id']], $activityToCustomJoin['conditions']);
    $this->assertSame('Multiple Things', $activityToCustomJoin['label']);

    $customToActivityJoins = \CRM_Utils_Array::filter($joins['Custom_MultiRecordActivity'], ['alias' => 'Custom_MultiRecordActivity_Activity_entity_id']);
    $this->assertCount(1, $customToActivityJoins);
    $customToActivityJoin = reset($customToActivityJoins);
    $this->assertEquals([['entity_id', '=', 'Custom_MultiRecordActivity_Activity_entity_id.id']], $customToActivityJoin['conditions']);
    $this->assertSame('Multiple Things Activity', $customToActivityJoin['label']);
  }

  public function testCustomFileFieldGetJoins(): void {
    $this->createTestRecord('CustomGroup', [
      'title' => 'Multiple Files Group',
      'name' => 'MultiRecordFiles',
      'extends' => 'Activity',
      'is_multiple' => TRUE,
    ]);
    $this->createTestRecord('CustomField', [
      'label' => 'Attached File',
      'name' => 'attached_file',
      'custom_group_id.name' => 'MultiRecordFiles',
      'html_type' => 'File',
      'data_type' => 'File',
    ]);

    $this->createTestRecord('CustomGroup', [
      'title' => 'Single File Group',
      'name' => 'SingleRecordFile',
      'extends' => 'Contact',
    ]);
    $this->createTestRecord('CustomField', [
      'label' => 'Single Attached File',
      'name' => 'single_attached_file',
      'custom_group_id.name' => 'SingleRecordFile',
      'html_type' => 'File',
      'data_type' => 'File',
    ]);

    $allowedEntities = Admin::getSchema();
    $joins = Admin::getJoins($allowedEntities);

    $fileJoins = \CRM_Utils_Array::filter($joins['Custom_MultiRecordFiles'], ['alias' => 'Custom_MultiRecordFiles_File_attached_file']);
    $this->assertCount(1, $fileJoins);
    $fileJoin = reset($fileJoins);
    $this->assertEquals([['attached_file', '=', 'Custom_MultiRecordFiles_File_attached_file.id']], $fileJoin['conditions']);

    $reverseJoins = \CRM_Utils_Array::filter($joins['File'], ['alias' => 'File_Custom_MultiRecordFiles_attached_file']);
    $this->assertCount(1, $reverseJoins);
    $reverseJoin = reset($reverseJoins);
    $this->assertEquals([['id', '=', 'File_Custom_MultiRecordFiles_attached_file.attached_file']], $reverseJoin['conditions']);

    $singleFileJoins = \CRM_Utils_Array::filter($joins['Contact'], ['alias' => 'Contact_File_single_attached_file']);
    $this->assertCount(1, $singleFileJoins);
    $singleFileJoin = reset($singleFileJoins);
    $this->assertEquals([['SingleRecordFile.single_attached_file', '=', 'Contact_File_single_attached_file.id']], $singleFileJoin['conditions']);

    $singleReverseJoins = \CRM_Utils_Array::filter($joins['File'], ['alias' => 'File_Contact_single_attached_file']);
    $this->assertCount(1, $singleReverseJoins);
    $singleReverseJoin = reset($singleReverseJoins);
    $this->assertEquals([['id', '=', 'File_Contact_single_attached_file.SingleRecordFile.single_attached_file']], $singleReverseJoin['conditions']);
  }

  /**
   * An entity whose metadata the user may not read is left out; the others still load.
   */
  public function testGetSchemaSkipsEntityWithoutMetaPermission(): void {
    $denyActivityMeta = function (AuthorizeEvent $event): void {
      $request = $event->getApiRequest();
      if ($request['version'] == 4 && $request->getEntityName() === 'Activity'
        && in_array($request->getActionName(), ['getActions', 'getFields'], TRUE) && $request->getCheckPermissions()) {
        throw new UnauthorizedException('No permission to read Activity metadata');
      }
    };
    \Civi::dispatcher()->addListener('civi.api.authorize', $denyActivityMeta);
    try {
      $schema = Admin::getSchema();
    }
    finally {
      \Civi::dispatcher()->removeListener('civi.api.authorize', $denyActivityMeta);
    }
    $this->assertArrayHasKey('Contact', $schema);
    $this->assertArrayNotHasKey('Activity', $schema);
  }

  public function testGetSchemaSkipsEntityWithoutGetPermission(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'view all contacts'];
    unset(\Civi::$statics['Civi\Api4\Utils\CoreUtil::getAllowedEntityActions']);
    try {
      $schema = Admin::getSchema();
    }
    finally {
      \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
      unset(\Civi::$statics['Civi\Api4\Utils\CoreUtil::getAllowedEntityActions']);
    }
    $this->assertArrayHasKey('Contact', $schema);
    $this->assertArrayNotHasKey('Contribution', $schema);
  }

  public function testEntityRefGetJoinsDefaults(): void {
    $schema = Admin::getSchema();
    $addressEntity = $schema['Address'];
    $contactIdField = array_column($addressEntity['fields'], NULL, 'name')['contact_id'];

    $joins = Admin::getEntityRefJoins($addressEntity, $contactIdField);

    $this->assertEquals(
      [['Contact_Address_contact_id.is_primary', '=', TRUE]],
      $joins['Contact']['defaults']
    );
    $this->assertSame(
      [['Address_Contact_contact_id.is_deleted', '=', FALSE]],
      $joins['Address']['defaults']
    );
  }

  /**
   * @dataProvider getJoinsWithDefaults
   */
  public function testJoinDefaults(string $baseEntity, string $alias, array $expected): void {
    $joins = array_column(Admin::getJoins(Admin::getSchema())[$baseEntity], NULL, 'alias');
    $defaults = array_map(fn($condition) => [substr($condition[0], strlen("$alias.")), $condition[2]], $joins[$alias]['defaults']);
    $this->assertSame($expected, $defaults);
  }

  public static function getJoinsWithDefaults(): array {
    return [
      'direct' => ['Contribution', 'Contribution_Contact_contact_id', [['is_deleted', FALSE]]],
      'direct, to an entity which may be disabled' => ['Contribution', 'Contribution_FinancialType_financial_type_id', []],
      'direct, to an entity which may be a test' => ['Contribution', 'Contribution_ContributionRecur_contribution_recur_id', []],
      '1-n' => ['Contact', 'Contact_Contribution_contact_id', [['is_template', FALSE], ['is_test', FALSE]]],
      '1-n, to an entity which may be disabled' => ['PriceSet', 'PriceSet_PriceField_price_set_id', []],
      '1-n, with a ui_join_filter' => ['Contact', 'Contact_OpenID_contact_id', [['is_primary', TRUE]]],
      'bridge' => ['Contact', 'Contact_GroupContact_Group', [['is_active', TRUE], ['status:name', '"Added"']]],
      'bridge, both ends' => ['Contact', 'Contact_ActivityContact_Activity', [['is_deleted', FALSE], ['is_test', FALSE], ['record_type_id:name', '"Activity Targets"']]],
    ];
  }

  /**
   * Every value in a `@ui_join_filters` annotation must be usable.
   */
  public function testDeclaredJoinFiltersAreValid(): void {
    \CRM_Core_BAO_ConfigSetting::enableAllComponents();
    $invalid = [];
    foreach (Admin::getSchema() as $entity) {
      $fields = array_column($entity['fields'], NULL, 'name');
      foreach ($entity['ui_join_filters'] ?? [] as $filter) {
        [$fieldExpr, $value] = array_pad(explode('=', $filter, 2), 2, 'true');
        $field = $fields[explode(':', $fieldExpr)[0]] ?? NULL;
        if (!$field || ($field['data_type'] === 'Boolean' && !in_array($value, ['true', 'false'], TRUE))) {
          $invalid[] = $entity['name'] . ": $filter";
        }
      }
    }
    $this->assertSame([], $invalid, 'These `@ui_join_filters` have an unknown field or a boolean other than true/false');
  }

  /**
   * Joins leave out the records which APIv4 `get` leaves out by default, and no others.
   */
  public function testJoinsExcludeSameRecordsAsApi(): void {
    \CRM_Core_BAO_ConfigSetting::enableAllComponents();
    $schema = Admin::getSchema();
    $excluded = [];
    foreach (Admin::getJoins($schema) as $joins) {
      foreach ($joins as $join) {
        foreach ($join['defaults'] as [$field, , $value]) {
          if ($value === FALSE) {
            $excluded[$join['multi'] ? 'multi' : 'direct'][substr($field, strlen($join['alias'] . '.'))] = TRUE;
          }
        }
      }
    }
    $this->assertSame(['is_deleted'], array_keys($excluded['direct']));
    $this->assertEqualsCanonicalizing(['is_deleted', 'is_test', 'is_template'], array_keys($excluded['multi']));
  }

  /**
   * @dataProvider getJoinFilters
   */
  public function testJoinFilterValues(string $filter, array $expected): void {
    $schema = array_column(Admin::getSchema(), NULL, 'name');
    $email = ['ui_join_filters' => [$filter]] + $schema['Email'];
    $contactIdField = array_column($email['fields'], NULL, 'name')['contact_id'];

    $defaults = Admin::getEntityRefJoins($email, $contactIdField)['Contact']['defaults'];

    $this->assertSame($expected, $defaults);
  }

  public static function getJoinFilters(): array {
    $alias = 'Contact_Email_contact_id';
    return [
      'boolean without value' => ['is_primary', [["$alias.is_primary", '=', TRUE]]],
      'true' => ['is_primary=true', [["$alias.is_primary", '=', TRUE]]],
      'false' => ['is_primary=false', [["$alias.is_primary", '=', FALSE]]],
      'uppercase' => ['is_primary=FALSE', [["$alias.is_primary", '=', FALSE]]],
      'boolean as number' => ['is_primary=1', []],
      'boolean as another word' => ['is_primary=no', []],
      'boolean with empty value' => ['is_primary=', []],
      'option name' => ['location_type_id:name=Home', [["$alias.location_type_id:name", '=', '"Home"']]],
      'number which is not a boolean' => ['location_type_id=1', [["$alias.location_type_id", '=', '"1"']]],
      'field without value or options' => ['email', [["$alias.email", '=', '']]],
      'unknown field' => ['no_such_field=true', []],
    ];
  }

  /**
   * The default conditions of a relationship join leave out trashed contacts and past relationships.
   */
  public function testRelationshipJoinDefaultsInSearch(): void {
    $contacts = $this->saveTestRecords('Contact', [
      'records' => [
        ['first_name' => 'parent'],
        ['first_name' => 'current'],
        ['first_name' => 'ended'],
        ['first_name' => 'trashed', 'is_deleted' => TRUE],
      ],
      'defaults' => ['contact_type' => 'Individual'],
    ])->column('id', 'first_name');
    $this->saveTestRecords('Relationship', [
      'records' => [
        ['contact_id_a' => $contacts['current']],
        ['contact_id_a' => $contacts['ended'], 'start_date' => '2001-01-01', 'end_date' => '2002-01-01'],
        ['contact_id_a' => $contacts['trashed']],
      ],
      'defaults' => ['contact_id_b' => $contacts['parent'], 'relationship_type_id.name_a_b' => 'Child of'],
    ]);
    $alias = 'Contact_RelationshipCache_Contact';
    $join = array_column(Admin::getJoins(Admin::getSchema())['Contact'], NULL, 'alias')[$alias];
    $getRelated = fn(array $conditions) => Contact::get(FALSE)
      ->addSelect("$alias.id")
      ->addWhere('id', '=', $contacts['parent'])
      ->setJoin([["Contact AS $alias", 'INNER', ...$join['conditions'], ...$conditions]])
      ->execute()->column("$alias.id");

    $this->assertCount(3, $getRelated([]));
    $defaults = array_filter($join['defaults'], fn($condition) => !str_ends_with($condition[0], '.near_relation:name'));
    $this->assertSame([$contacts['current']], $getRelated(array_values($defaults)));
  }

  public function testEntityRefGetJoinsNonDaoEntity(): void {
    $schema = Admin::getSchema();
    $taggedEntity = $schema['TaggedEntity'];
    $tagIdField = array_column($taggedEntity['fields'], NULL, 'name')['tag_id'];
    $this->assertSame('Tag', $tagIdField['fk_entity']);

    $joins = Admin::getEntityRefJoins($taggedEntity, $tagIdField);

    $this->assertEquals([['tag_id', '=', 'TaggedEntity_Tag_tag_id.id']], $joins['TaggedEntity']['conditions']);
    $this->assertEquals([['id', '=', 'Tag_TaggedEntity_tag_id.tag_id']], $joins['Tag']['conditions']);
  }

  public function testEntityRefGetJoinsDfk(): void {
    $schema = Admin::getSchema();
    $aclEntityRole = $schema['ACLEntityRole'];
    $entityIdField = array_column($aclEntityRole['fields'], NULL, 'name')['entity_id'];
    $this->assertArrayHasKey('civicrm_contact', $entityIdField['dfk_entities']);

    $joins = Admin::getEntityRefJoins($aclEntityRole, $entityIdField, 'Contact', 'civicrm_contact', 'entity_table');

    $this->assertEquals([
      ['entity_id', '=', 'ACLEntityRole_Contact_entity_id.id'],
      ['entity_table', '=', "'civicrm_contact'"],
    ], $joins['ACLEntityRole']['conditions']);

    $this->assertEquals([
      ['id', '=', 'Contact_ACLEntityRole_entity_id.entity_id'],
      ['Contact_ACLEntityRole_entity_id.entity_table', '=', "'civicrm_contact'"],
    ], $joins['Contact']['conditions']);

    $this->assertSame('ACL Role Assignment Contact', $joins['ACLEntityRole']['label']);
    $this->assertSame('Contact ACL Role Assignments', $joins['Contact']['label']);

    // LineItem.entity_id straight join should be suppressed to avoid duplicate with contribution_id
    $lineItem = $schema['LineItem'];
    $lineItemEntityId = array_column($lineItem['fields'], NULL, 'name')['entity_id'];
    $lineItemJoins = Admin::getEntityRefJoins($lineItem, $lineItemEntityId, 'Contribution', 'civicrm_contribution', 'entity_table');
    $this->assertArrayNotHasKey('LineItem', $lineItemJoins);
    $this->assertArrayHasKey('Contribution', $lineItemJoins);
  }

  public function testActivityContactImplicitJoinFields(): void {
    $this->createLoggedInUser();
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = ['access CiviCRM', 'manage own search_kit', 'view all activities', 'view all contacts'];
    $schema = array_column(Admin::getAdminMetadata()['schema'], NULL, 'name');
    $fieldNames = array_column($schema['Activity']['fields'], 'name');

    $this->assertContains('source_contact_id.sort_name', $fieldNames);
    $this->assertContains('source_contact_id.display_name', $fieldNames);
    foreach (['target_contact_id', 'assignee_contact_id', 'all_contact_id'] as $multivalued) {
      $this->assertContains($multivalued, $fieldNames);
      $this->assertNotContains("$multivalued.sort_name", $fieldNames);
      $this->assertNotContains("$multivalued.display_name", $fieldNames);
    }
  }

}
