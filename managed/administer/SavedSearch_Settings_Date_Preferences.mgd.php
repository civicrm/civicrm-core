<?php

return [
  [
    'name' => 'SavedSearch_Settings_Date_Preferences',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Settings_Date_Preferences',
        'label' => ts('Settings - Date Preferences'),
        'api_entity' => 'PreferencesDate',
        'api_params' => [
          'version' => 4,
          'select' => [
            'name',
            'description',
            'date_format',
            'start',
            'end',
          ],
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
    'name' => 'SavedSearch_Settings_Date_Preferences_SearchDisplay_Settings_Date_Preferences',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Settings_Date_Preferences',
        'label' => ts('Settings - Date Preferences'),
        'saved_search_id.name' => 'Settings_Date_Preferences',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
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
              'key' => 'name',
              'label' => 'Date Class',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'description',
              'label' => 'Description',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'date_format',
              'label' => 'Date Format',
              'sortable' => TRUE,
              'rewrite' => '',
              'empty_value' => 'Default',
            ],
            [
              'type' => 'field',
              'key' => 'start',
              'label' => 'Start Offset',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'end',
              'label' => 'End Offset',
              'sortable' => TRUE,
            ],
            [
              'links' => [
                [
                  'entity' => 'PreferencesDate',
                  'action' => 'update',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
                ],
              ],
              'type' => 'links',
              'size' => 'btn-xs',
              'alignment' => 'text-right',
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
