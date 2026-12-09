<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_Administer_Relationship_Types',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Administer_Relationship_Types',
        'label' => E::ts('Administer Relationship Types'),
        'api_entity' => 'RelationshipType',
        'api_params' => [
          'version' => 4,
          'select' => [
            'weight',
            'label_a_b',
            'label_b_a',
            'contact_type_a:label',
            'contact_type_b:label',
            'contact_sub_type_a:label',
            'contact_sub_type_b:label',
            'is_active',
          ],
          'orderBy' => [
            'weight' => 'ASC',
          ],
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
    'name' => 'SavedSearch_Administer_Relationship_Types_SearchDisplay_Administer_Relationship_Types_Table_1',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Administer_Relationship_Types_Table_1',
        'label' => E::ts('Administer Relationship Types'),
        'saved_search_id.name' => 'Administer_Relationship_Types',
        'type' => 'table',
        'settings' => [
          'actions' => ['download'],
          'limit' => 50,
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
          'pager' => [
            'show_count' => TRUE,
            'expose_limit' => TRUE,
            'hide_single' => TRUE,
          ],
          'placeholder' => 5,
          'sort' => [
            ['weight', 'ASC'],
          ],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'label_a_b',
              'label' => 'Relationship A to B',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'label_b_a',
              'label' => 'Relationship B to A',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'contact_sub_type_a:label',
              'rewrite' => '{if $contact_sub_type_a_label}[contact_sub_type_a:label]{elseif $contact_type_a_label}[contact_type_a:label]{else}{ts}Any{/ts}{/if}',
              'label' => 'Contact Type A',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'contact_sub_type_b:label',
              'rewrite' => '{if $contact_sub_type_b_label}[contact_sub_type_b:label]{elseif $contact_type_b_label}[contact_type_b:label]{else}{ts}Any{/ts}{/if}',
              'label' => 'Contact Type B',
              'sortable' => TRUE,
            ],
            [
              'size' => 'btn-xs',
              'links' => [
                [
                  'entity' => 'RelationshipType',
                  'action' => 'view',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View',
                  'style' => 'default',
                  'path' => '',
                  'conditions' => [],
                ],
                [
                  'entity' => 'RelationshipType',
                  'action' => 'update',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit',
                  'style' => 'default',
                  'path' => '',
                  'conditions' => [],
                ],
                [
                  'task' => 'enable',
                  'entity' => 'RelationshipType',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-on',
                  'text' => 'Enable',
                  'style' => 'default',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                  ],
                ],
                [
                  'task' => 'disable',
                  'entity' => 'RelationshipType',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-off',
                  'text' => 'Disable',
                  'style' => 'default',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                  ],
                ],
                [
                  'entity' => 'RelationshipType',
                  'action' => 'delete',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete',
                  'style' => 'danger',
                  'path' => '',
                  'conditions' => [
                    ['is_reserved', '=', FALSE],
                  ],
                ],
              ],
              'type' => 'menu',
              'icon' => 'fa-bars',
              'alignment' => 'text-right',
            ],
          ],
          'toolbar' => [
            [
              'entity' => 'RelationshipType',
              'action' => 'add',
              'target' => 'crm-popup',
              'style' => 'primary',
              'text' => 'Add Relationship Type',
              'icon' => 'fa-plus',
            ],
          ],
          'cssRules' => [
            ['disabled', 'is_active', '=', FALSE],
          ],
          'draggable' => 'weight',
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
