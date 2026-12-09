<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_event extension.
if (!CRM_Core_Component::isEnabled('CiviEvent')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Administer_Participant_Statuses',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Administer_Participant_Statuses',
        'label' => E::ts('Administer Participant Statuses'),
        'api_entity' => 'ParticipantStatusType',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'label',
            'name',
            'class:label',
            'is_reserved',
            'is_active',
            'is_counted',
            'weight',
            'visibility_id:label',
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
    'name' => 'SavedSearch_Administer_Participant_Statuses_SearchDisplay_Participant_Statuses_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Participant_Statuses_Table',
        'label' => E::ts('Participant Statuses'),
        'saved_search_id.name' => 'Administer_Participant_Statuses',
        'type' => 'table',
        'settings' => [
          'description' => '',
          'sort' => [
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
              'key' => 'label',
              'label' => 'Label',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'name',
              'label' => 'Name (Status ID)',
              'sortable' => TRUE,
              'rewrite' => '[name] ([id])',
            ],
            [
              'type' => 'field',
              'key' => 'class:label',
              'label' => 'Class',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'is_reserved',
              'label' => 'Reserved',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'is_counted',
              'label' => 'Counted',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'visibility_id:label',
              'label' => 'Visibility',
              'sortable' => TRUE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'entity' => 'ParticipantStatusType',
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
                [
                  'task' => 'enable',
                  'entity' => 'ParticipantStatusType',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-on',
                  'text' => 'Enable',
                  'style' => 'default',
                  'path' => '',
                  'action' => '',
                  'conditions' => [],
                ],
                [
                  'task' => 'disable',
                  'entity' => 'ParticipantStatusType',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-off',
                  'text' => 'Disable',
                  'style' => 'default',
                  'path' => '',
                  'action' => '',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                  ],
                ],
                // Reserved statuses that are disabled by default (waitlist & approval) can be disabled again.
                [
                  'task' => 'disable',
                  'entity' => 'ParticipantStatusType',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-off',
                  'text' => 'Disable',
                  'style' => 'default',
                  'path' => '',
                  'action' => '',
                  'conditions' => [
                    ['is_reserved', '=', TRUE],
                    ['name', 'IN', ['On waitlist', 'Awaiting approval', 'Pending from waitlist', 'Pending from approval', 'Rejected']],
                  ],
                ],
                [
                  'entity' => 'ParticipantStatusType',
                  'action' => 'delete',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete',
                  'style' => 'danger',
                  'path' => '',
                  'task' => '',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                  ],
                ],
              ],
              'type' => 'menu',
              'alignment' => 'text-right',
            ],
          ],
          'actions' => ['download'],
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
          'draggable' => 'weight',
          'cssRules' => [
            ['disabled', 'is_active', '=', FALSE],
          ],
          'toolbar' => [
            [
              'action' => 'add',
              'entity' => 'ParticipantStatusType',
              'text' => 'Add Participant Status',
              'icon' => 'fa-plus',
              'style' => 'primary',
              'target' => 'crm-popup',
              'join' => '',
              'path' => '',
              'task' => '',
              'conditions' => [],
            ],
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
