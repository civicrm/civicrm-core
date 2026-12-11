<?php

return [
  [
    'name' => 'SavedSearch_Queues',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Queues',
        'label' => ts('Queues'),
        'api_entity' => 'Queue',
        'api_params' => [
          'version' => 4,
          'select' => ['id', 'name', 'type:label', 'status:label'],
          'orderBy' => [],
          'where' => [],
          'groupBy' => [],
          'join' => [],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Queues_SearchDisplay_Queues_Table_1',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Queues_Table_1',
        'label' => ts('Queues'),
        'saved_search_id.name' => 'Queues',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [],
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
              'key' => 'id',
              'label' => 'System Queue ID',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'name',
              'label' => 'Name',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'type:label',
              'label' => 'Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'status:label',
              'label' => 'Status',
              'sortable' => TRUE,
              'rewrite' => '',
              'editable' => TRUE,
            ],
          ],
          'actions' => FALSE,
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
