<?php

return [
  [
    'name' => 'SavedSearch_Scheduled_Jobs_Log',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Scheduled_Jobs_Log',
        'label' => ts('Scheduled Jobs Log'),
        'api_entity' => 'JobLog',
        'api_params' => [
          'version' => 4,
          'select' => [
            'run_time',
            'name',
            'command',
            'description',
            'data',
          ],
          'orderBy' => [],
          'where' => [
            ['domain_id:name', '=', 'current_domain'],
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
    'name' => 'SavedSearch_Scheduled_Jobs_Log_SearchDisplay_Scheduled_Jobs_Log_Table_1',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Scheduled_Jobs_Log_Table_1',
        'label' => ts('Scheduled Jobs Log Table'),
        'saved_search_id.name' => 'Scheduled_Jobs_Log',
        'type' => 'table',
        'settings' => [
          'actions' => FALSE,
          'description' => NULL,
          'sort' => [
            ['run_time', 'DESC'],
          ],
          'limit' => 50,
          'pager' => [
            'show_count' => TRUE,
            'expose_limit' => TRUE,
            'hide_single' => TRUE,
          ],
          'placeholder' => 5,
          'toolbar' => [
            [
              'entity' => '',
              'action' => '',
              'path' => 'civicrm/admin/job?reset=1',
              'text' => 'Scheduled Jobs Listing',
              'icon' => 'fa-left-long',
              'style' => 'default',
              'target' => '',
              'join' => '',
              'task' => '',
              'conditions' => [],
            ],
          ],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'run_time',
              'label' => 'Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'html',
              'key' => 'name',
              'label' => 'Job Name and Command',
              'sortable' => TRUE,
              'rewrite' => '{$name|escape}<br><pre>{$command|escape}</pre>',
            ],
            [
              'type' => 'field',
              'key' => 'description',
              'label' => 'Result',
              'sortable' => TRUE,
            ],
            [
              'type' => 'html',
              'key' => 'data',
              'label' => 'Data',
              'sortable' => TRUE,
              'rewrite' => '<details><summary class="nowrap">{ts escape="html"}View Details{/ts}</summary><pre>{$data|trim|escape}</pre></details>',
            ],
          ],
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
