<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_mail extension.
if (!CRM_Core_Component::isEnabled('CiviMail')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Headers_Footers_and_Automated_Messages',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Headers_Footers_and_Automated_Messages',
        'label' => E::ts('Headers, Footers, and Automated Messages'),
        'api_entity' => 'MailingComponent',
        'api_params' => [
          'version' => 4,
          'select' => [
            'name',
            'component_type:label',
            'subject',
            'body_html',
            'body_text',
            'is_default',
            'is_active',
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
    'name' => 'SavedSearch_Headers_Footers_and_Automated_Messages_SearchDisplay_Headers_Footers_and_Automated_Messages_Table_1',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Headers_Footers_and_Automated_Messages_Table_1',
        'label' => E::ts('Headers, Footers, and Automated Messages'),
        'saved_search_id.name' => 'Headers_Footers_and_Automated_Messages',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['component_type', 'ASC'],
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
              'label' => 'Name',
              'sortable' => FALSE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'component_type:label',
              'label' => 'Type',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'subject',
              'label' => 'Subject',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'body_html',
              'label' => 'Body HTML',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'body_text',
              'label' => 'Body Text',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'is_default',
              'label' => 'Default',
              'sortable' => FALSE,
              'title' => NULL,
              'rewrite' => '[none]',
              'icons' => [
                [
                  'icon' => 'fa-check',
                  'side' => 'left',
                  'if' => ['is_default', '=', TRUE],
                ],
              ],
            ],
            [
              'links' => [
                [
                  'entity' => 'MailingComponent',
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
                  'task' => 'disable',
                  'entity' => 'MailingComponent',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-off',
                  'text' => 'Disable',
                  'style' => 'default',
                  'path' => '',
                  'action' => '',
                  'conditions' => [],
                ],
                [
                  'task' => 'enable',
                  'entity' => 'MailingComponent',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-on',
                  'text' => 'Enable',
                  'style' => 'default',
                  'path' => '',
                  'action' => '',
                  'conditions' => [],
                ],
              ],
              'type' => 'menu',
              'icon' => 'fa-bars',
              'size' => 'btn-xs',
              'alignment' => 'text-right',
            ],
          ],
          'actions' => ['update', 'enable', 'disable'],
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
          'toolbar' => [
            [
              'action' => 'add',
              'entity' => 'MailingComponent',
              'text' => 'Add Mailing Component',
              'icon' => 'fa-plus',
              'style' => 'primary',
              'target' => 'crm-popup',
              'join' => '',
              'path' => '',
              'task' => '',
              'conditions' => [
                [
                  'check user permission',
                  '=',
                  [
                    'access CiviMail',
                  ],
                ],
              ],
            ],
          ],
          'cssRules' => [
            ['disabled', 'is_active', '=', FALSE],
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
