<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_mail extension.
if (!CRM_Core_Component::isEnabled('CiviMail')) {
  return [];
}

// The oauth-client extension supplies the field which names the connected client.
$hasOAuth = CRM_Extension_System::singleton()->getManager()->getStatus('oauth-client') === CRM_Extension_Manager::STATUS_INSTALLED;
$oauthSelect = $hasOAuth ? ['oauth_client_id:label'] : [];
$oauthColumns = $hasOAuth ? [
  [
    'type' => 'field',
    'key' => 'oauth_client_id:label',
    'label' => 'Connection',
    'sortable' => TRUE,
    'empty_value' => 'Password',
  ],
] : [];

return [
  [
    'name' => 'SavedSearch_Mail_Accounts',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Mail_Accounts',
        'label' => E::ts('Mail Accounts'),
        'form_values' => NULL,
        'mapping_id' => NULL,
        'search_custom_id' => NULL,
        'api_entity' => 'MailSettings',
        'api_params' => [
          'version' => 4,
          'select' => array_merge([
            'name',
            'server',
            'username',
            'localpart',
            'domain',
            'return_path',
            'protocol:label',
            'source',
            'is_ssl',
            'is_default',
            'is_active',
          ], $oauthSelect),
          'orderBy' => [],
          'where' => [
            ['domain_id:name', '=', 'current_domain'],
          ],
          'groupBy' => [],
          'join' => [],
          'having' => [],
        ],
        'expires_date' => NULL,
        'description' => NULL,
      ],
      'match' => [
        'name',
      ],
    ],
  ],
  [
    'name' => 'SavedSearch_Mail_Accounts_SearchDisplay_Mail_Accounts_Table_1',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Mail_Accounts_Table_1',
        'label' => E::ts('Mail Accounts Table'),
        'saved_search_id.name' => 'Mail_Accounts',
        'type' => 'table',
        'settings' => [
          'actions' => TRUE,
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
              'key' => 'name',
              'label' => 'Name',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'server',
              'label' => 'Server',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'username',
              'label' => 'Username',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'localpart',
              'label' => 'Localpart',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'domain',
              'label' => 'Domain',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'return_path',
              'label' => 'Return-Path',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'protocol:label',
              'label' => 'Protocol',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'source',
              'label' => 'Mail Folder',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'is_ssl',
              'label' => 'Use SSL',
              'sortable' => TRUE,
              'editable' => TRUE,
            ],
            ...$oauthColumns,
            [
              'type' => 'html',
              'key' => 'is_default',
              'label' => 'Used For',
              'sortable' => TRUE,
              'editable' => TRUE,
              'rewrite' => '{if $is_default}{ts}Bounce Processing{/ts} <strong>{ts}(Default){/ts}</strong>{else}{ts}Email-to-Activity{/ts}{/if}',
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'entity' => 'MailSettings',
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
                  'entity' => 'MailSettings',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-on',
                  'text' => 'Enable',
                  'style' => 'default',
                  'conditions' => [],
                ],
                [
                  // is_active is ignored for the default (bounce processing) account.
                  'task' => 'disable',
                  'entity' => 'MailSettings',
                  'target' => 'crm-popup',
                  'icon' => 'fa-toggle-off',
                  'text' => 'Disable',
                  'style' => 'default',
                  'conditions' => [
                    ['is_default', '=', FALSE],
                  ],
                ],
                [
                  'entity' => 'MailSettings',
                  'action' => 'delete',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete',
                  'style' => 'danger',
                  'path' => '',
                  'conditions' => [
                    ['is_default', '=', FALSE],
                  ],
                ],
              ],
              'type' => 'menu',
              'alignment' => 'text-right',
            ],
          ],
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
          'toolbar' => [
            [
              'entity' => 'MailSettings',
              'action' => 'add',
              'target' => 'crm-popup',
              'style' => 'primary',
              'text' => 'Add Mail Account',
              'icon' => 'fa-plus',
            ],
          ],
          'cssRules' => [
            ['disabled', 'is_active', '=', FALSE],
          ],
        ],
        'acl_bypass' => FALSE,
      ],
      'match' => [
        'name',
        'saved_search_id',
      ],
    ],
  ],
];
