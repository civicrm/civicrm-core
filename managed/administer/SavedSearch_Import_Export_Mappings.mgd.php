<?php

return [
  [
    'name' => 'SavedSearch_Import_Export_Mappings',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Import_Export_Mappings',
        'label' => ts('Import/Export Mappings'),
        'api_entity' => 'Mapping',
        'api_params' => [
          'version' => 4,
          'select' => [
            'name',
            'description',
            'mapping_type_id:label',
            'id',
          ],
          'orderBy' => [],
          'where' => [
            [
              'mapping_type_id:name',
              '!=',
              'Search Builder',
            ],
          ],
          'groupBy' => [],
          'join' => [],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Import_Export_Mappings_SearchDisplay_Import_Export_Mappings',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Import_Export_Mappings',
        'label' => ts('Import/Export Mappings'),
        'saved_search_id.name' => 'Import_Export_Mappings',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            [
              'mapping_type_id:label',
              'ASC',
            ],
            ['name', 'ASC'],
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
              'key' => 'id',
              'label' => 'ID',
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
              'key' => 'mapping_type_id:label',
              'label' => 'Mapping Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'description',
              'label' => 'Description',
              'sortable' => TRUE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'path' => '',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit',
                  'style' => 'default',
                  'conditions' => [],
                  'task' => '',
                  'entity' => 'Mapping',
                  'action' => 'update',
                  'join' => '',
                  'target' => 'crm-popup',
                ],
                [
                  'task' => 'delete',
                  'entity' => 'Mapping',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete',
                  'style' => 'danger',
                  'path' => '',
                  'action' => '',
                  'conditions' => [],
                ],
              ],
              'type' => 'menu',
              'alignment' => 'text-right',
            ],
          ],
          'actions' => ['delete', 'update'],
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
