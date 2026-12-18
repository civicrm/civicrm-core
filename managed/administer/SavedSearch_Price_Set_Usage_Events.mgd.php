<?php

// The Price Fields screen shows this panel on every site, but the search only works with CiviEvent
// enabled. Moving it to civi_event wouldn't help: a disabled extension's saved searches are kept.
// ('cleanup' => 'always' removes it again when the component is disabled.)
if (!CRM_Core_Component::isEnabled('CiviEvent')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Price_Set_Usage_Events',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Price_Set_Usage_Events',
        'label' => ts('Price Set Usage: Events'),
        'api_entity' => 'PriceSetEntity',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'PriceSetEntity_Event_entity_id_01.title',
            'PriceSetEntity_Event_entity_id_01.event_type_id:label',
            'PriceSetEntity_Event_entity_id_01.start_date',
            'PriceSetEntity_Event_entity_id_01.end_date',
          ],
          'orderBy' => [],
          'where' => [],
          'groupBy' => [],
          'join' => [
            [
              'Event AS PriceSetEntity_Event_entity_id_01',
              'INNER',
              [
                'entity_id',
                '=',
                'PriceSetEntity_Event_entity_id_01.id',
              ],
              [
                'entity_table',
                '=',
                '\'civicrm_event\'',
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Price_Set_Usage_Events_SearchDisplay_Price_Set_Usage_Events',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Price_Set_Usage_Events',
        'label' => ts('Price Set Usage: Events'),
        'saved_search_id.name' => 'Price_Set_Usage_Events',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            [
              'PriceSetEntity_Event_entity_id_01.title',
              'ASC',
            ],
          ],
          'limit' => 50,
          'pager' => [
            'show_count' => TRUE,
            'expose_limit' => TRUE,
            'hide_single' => TRUE,
          ],
          'placeholder' => 5,
          'columns' => [
            [
              'type' => 'field',
              'key' => 'PriceSetEntity_Event_entity_id_01.title',
              'label' => 'Event',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Event',
                'action' => 'view',
                'join' => 'PriceSetEntity_Event_entity_id_01',
                'target' => 'crm-popup',
                'task' => '',
              ],
              'title' => 'View Price Set Entity Event',
            ],
            [
              'type' => 'field',
              'key' => 'PriceSetEntity_Event_entity_id_01.event_type_id:label',
              'label' => 'Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'PriceSetEntity_Event_entity_id_01.start_date',
              'label' => 'Dates',
              'sortable' => TRUE,
              'rewrite' => '[PriceSetEntity_Event_entity_id_01.start_date] - [PriceSetEntity_Event_entity_id_01.end_date]',
            ],
          ],
          'actions' => FALSE,
          'classes' => ['table', 'table-striped'],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
