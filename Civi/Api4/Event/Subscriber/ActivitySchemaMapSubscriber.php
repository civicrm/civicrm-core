<?php

namespace Civi\Api4\Event\Subscriber;

use Civi\Core\Attribute\CiviEventListener;
use Civi\Api4\Event\SchemaMapBuildEvent;
use Civi\Api4\Service\Schema\Joinable\ExtraJoinable;
use Civi\Api4\Service\Schema\Joinable\Joinable;
use Civi\Api4\Service\Spec\Provider\ActivitySpecProvider;

/**
 * @service civi.api4.activitySchema
 * @internal
 */
class ActivitySchemaMapSubscriber extends \Civi\Core\Service\AutoService {

  /**
   * Allows implicit joins from an activity to its source contact, e.g. `source_contact_id.display_name`.
   *
   * Target & assignee contacts are multivalued, so cannot be joined this way.
   *
   * @see \Civi\Api4\Service\Spec\Provider\ActivitySpecProvider
   */
  #[CiviEventListener(event: 'api.schema_map.build')]
  public function onSchemaBuild(SchemaMapBuildEvent $event): void {
    $table = $event->getSchemaMap()->getTableByName('civicrm_activity');

    $link = (new ExtraJoinable('civicrm_contact', 'id', 'source_contact_id'))
      ->setBaseTable('civicrm_activity')
      ->setJoinType(Joinable::JOIN_TYPE_MANY_TO_ONE)
      ->addCondition('`{target_table}`.`id` = ' . ActivitySpecProvider::getSourceContactSubquery('`{base_table}`'))
      ->addCondition('`{target_table}`.`is_deleted` = 0');
    $table->addTableLink('id', $link);
  }

}
