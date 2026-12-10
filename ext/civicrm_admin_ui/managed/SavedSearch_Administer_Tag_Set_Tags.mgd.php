<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_Administer_Tag_Set_Tags',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Administer_Tag_Set_Tags',
        'label' => E::ts('Administer Tag Set Tags'),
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
            'is_selectable',
            'is_reserved',
            'color',
            'created_date',
            'created_id.display_name',
            'COUNT(Tag_EntityTag_tag_id_01.id) AS COUNT_Tag_EntityTag_tag_id_01_id',
          ],
          'orderBy' => ['label' => 'ASC'],
          'where' => [
            ['is_tagset', '=', FALSE],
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
    'name' => 'SavedSearch_Administer_Tag_Set_Tags_SearchDisplay_Tag_Set_Tags_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Tag_Set_Tags_Table',
        'label' => E::ts('Tag Set Tags Table'),
        'saved_search_id.name' => 'Administer_Tag_Set_Tags',
        'type' => 'table',
        'settings' => [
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
          // The Afform filters this display by parent_id, so [parent_id] is the active tag set.
          'toolbar' => [
            [
              'path' => 'civicrm/tag/edit?action=add&reset=1&parent_id=[parent_id]',
              'target' => 'crm-popup',
              'style' => 'primary',
              'text' => 'Add Tag',
              'icon' => 'fa-plus',
            ],
            [
              'path' => 'civicrm/tag/edit?action=update&reset=1&id=[parent_id]',
              'target' => 'crm-popup',
              'style' => 'default',
              'text' => 'Edit Tag Set',
              'icon' => 'fa-pencil',
              'conditions' => [
                ['check user permission', '=', 'administer Tagsets'],
              ],
            ],
            [
              'path' => 'civicrm/tag/edit?action=delete&reset=1&id=[parent_id]',
              'target' => 'crm-popup',
              'style' => 'danger',
              'text' => 'Remove Tag Set',
              'icon' => 'fa-trash',
              'conditions' => [
                ['check user permission', '=', 'administer Tagsets'],
              ],
            ],
          ],
        ],
      ],
      'match' => ['saved_search_id', 'name'],
    ],
  ],
];
