<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_Report_Templates_Create',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Report_Templates_Create',
        'label' => E::ts('Create New Report from Template'),
        'api_entity' => 'OptionValue',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'label',
            'value',
            'description',
            'component_id:label',
            'weight',
            'COUNT(OptionValue_ReportInstance_report_id_01.id) AS COUNT_OptionValue_ReportInstance_report_id_01_id',
          ],
          'orderBy' => [],
          'where' => [
            ['option_group_id:name', '=', 'report_template'],
            ['is_active', '=', TRUE],
          ],
          'groupBy' => [
            'id',
          ],
          'join' => [
            [
              'ReportInstance AS OptionValue_ReportInstance_report_id_01',
              'LEFT',
              ['value', '=', 'OptionValue_ReportInstance_report_id_01.report_id'],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Report_Templates_Create_SearchDisplay_Report_Templates_Create_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Report_Templates_Create_Table',
        'label' => E::ts('Report Templates'),
        'saved_search_id.name' => 'Report_Templates_Create',
        'type' => 'table',
        'settings' => [
          'description' => '',
          'sort' => [
            ['component_id:label', 'ASC'],
            ['weight', 'ASC'],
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
              'key' => 'component_id:label',
              'label' => 'Component',
              'sortable' => TRUE,
              'empty_value' => 'Contact',
            ],
            [
              'type' => 'field',
              'key' => 'label',
              'label' => 'Template',
              'sortable' => TRUE,
              'link' => [
                'path' => 'civicrm/report/[value]?reset=1',
                'entity' => '',
                'action' => '',
                'join' => '',
                'target' => '',
              ],
              'title' => 'Create report from this template',
            ],
            [
              'type' => 'field',
              'key' => 'description',
              'label' => 'Description',
              'sortable' => FALSE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'links' => [
                [
                  'path' => 'civicrm/report/[value]?reset=1',
                  'icon' => 'fa-plus',
                  'text' => 'Create Report',
                  'style' => 'default',
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => '',
                  'task' => '',
                  'conditions' => [],
                ],
                [
                  'path' => 'civicrm/report/list?reset=1&ovid=[id]',
                  'icon' => 'fa-list',
                  'text' => 'Existing Reports',
                  'style' => 'default',
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => '',
                  'task' => '',
                  'conditions' => [
                    ['COUNT_OptionValue_ReportInstance_report_id_01_id', '>', 0],
                  ],
                ],
              ],
              'type' => 'buttons',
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
