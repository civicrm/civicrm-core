<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_Administer_Tags',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Administer_Tags',
        'label' => E::ts('Administer Tags'),
        'api_entity' => 'Tag',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'label',
            'name',
            'description',
            'used_for:label',
            'used_for',
            'parent_id',
            'parent_id.label',
            'is_selectable',
            'is_reserved',
            'is_tagset',
            'color',
            'created_date',
            'created_id.display_name',
            'COUNT(Tag_EntityTag_tag_id_01.id) AS COUNT_Tag_EntityTag_tag_id_01_id',
          ],
          'orderBy' => ['label' => 'ASC'],
          'where' => [
            ['is_tagset', '=', FALSE],
            [
              'OR',
              [
                ['parent_id.is_tagset', 'IS NULL'],
                ['parent_id.is_tagset', '=', FALSE],
              ],
            ],
          ],
          'groupBy' => ['id'],
          'join' => [
            ['EntityTag AS Tag_EntityTag_tag_id_01', 'LEFT', ['id', '=', 'Tag_EntityTag_tag_id_01.tag_id']],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Administer_Tags_SearchDisplay_Tags_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Tags_Table',
        'label' => E::ts('Tags Table'),
        'saved_search_id.name' => 'Administer_Tags',
        'type' => 'table',
        'settings' => [
          // Bulk merge and update (e.g. of used_for) are the main reasons for this screen, so they stay on despite the hierarchy.
          'actions' => ['update', 'merge', 'delete'],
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
            ['label', 'ASC'],
          ],
          'cssRules' => [
            ['disabled', 'is_selectable', '=', FALSE],
          ],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'label',
              'label' => 'Tag',
              'sortable' => TRUE,
              'editable' => TRUE,
              'colors' => [
                ['field' => 'color'],
              ],
            ],
            [
              'type' => 'field',
              'key' => 'description',
              'label' => 'Description',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'used_for:label',
              'label' => 'Used For',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'is_selectable',
              'label' => 'Selectable',
              'sortable' => TRUE,
              'editable' => TRUE,
              'alignment' => 'text-center',
            ],
            [
              'type' => 'field',
              'key' => 'is_reserved',
              'label' => 'Reserved',
              'sortable' => TRUE,
              'editable' => TRUE,
              'alignment' => 'text-center',
            ],
            [
              'type' => 'field',
              'key' => 'color',
              'label' => 'Color',
              'sortable' => FALSE,
              'editable' => TRUE,
            ],
            [
              'type' => 'buttons',
              'label' => 'Usage',
              'size' => 'btn-xs',
              'alignment' => 'text-right',
              'links' => [
                [
                  'path' => 'civicrm/tag/usage?reset=1&tag_id=[id]',
                  'target' => 'crm-popup',
                  'text' => '[COUNT_Tag_EntityTag_tag_id_01_id]',
                  'style' => 'default',
                ],
              ],
            ],
            [
              'type' => 'menu',
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'alignment' => 'text-right',
              'links' => [
                [
                  'entity' => 'Tag',
                  'action' => 'update',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit',
                  'style' => 'default',
                ],
                [
                  'path' => 'civicrm/tag/edit?action=add&reset=1&parent_id=[id]',
                  'target' => 'crm-popup',
                  'icon' => 'fa-plus',
                  'text' => 'Add Child Tag',
                  'style' => 'default',
                ],
                [
                  'entity' => 'Tag',
                  'action' => 'delete',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete',
                  'style' => 'danger',
                ],
              ],
            ],
          ],
          'toolbar' => [
            [
              'entity' => 'Tag',
              'action' => 'add',
              'target' => 'crm-popup',
              'style' => 'primary',
              'text' => 'Add Tag',
              'icon' => 'fa-plus',
            ],
            [
              'path' => 'civicrm/tag/edit?action=add&reset=1&tagset=1',
              'target' => 'crm-popup',
              'style' => 'default',
              'text' => 'Add Tag Set',
              'icon' => 'fa-plus',
              'conditions' => [
                ['check user permission', '=', 'administer Tagsets'],
              ],
            ],
          ],
          'hierarchical' => TRUE,
          'collapsible' => 'closed',
        ],
      ],
      'match' => ['saved_search_id', 'name'],
    ],
  ],
];
