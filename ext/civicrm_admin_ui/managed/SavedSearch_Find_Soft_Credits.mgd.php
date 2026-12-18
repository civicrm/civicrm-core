<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_contribute extension.
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Find_Soft_Credits',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Soft_Credits',
        'label' => E::ts('Find Soft Credits'),
        'api_entity' => 'ContributionSoft',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'ContributionSoft_Contact_contact_id_01.sort_name',
            'soft_credit_type_id:label',
            'amount',
            'currency',
            'ContributionSoft_Contribution_contribution_id_01_Contribution_Contact_contact_id_01.sort_name',
            'ContributionSoft_Contribution_contribution_id_01.total_amount',
            'ContributionSoft_Contribution_contribution_id_01.currency',
            'ContributionSoft_Contribution_contribution_id_01.financial_type_id:label',
            'ContributionSoft_Contribution_contribution_id_01.receive_date',
            'ContributionSoft_Contribution_contribution_id_01.contribution_status_id:label',
            'pcp_id.title',
          ],
          'orderBy' => [],
          'where' => [
            ['ContributionSoft_Contribution_contribution_id_01.is_template', '=', FALSE],
            // As legacy: not soft credits to contacts in the trash
            ['ContributionSoft_Contact_contact_id_01.is_deleted', '=', FALSE],
          ],
          'groupBy' => [],
          'join' => [
            [
              'Contact AS ContributionSoft_Contact_contact_id_01',
              'INNER',
              [
                'contact_id',
                '=',
                'ContributionSoft_Contact_contact_id_01.id',
              ],
            ],
            [
              'Contribution AS ContributionSoft_Contribution_contribution_id_01',
              'INNER',
              [
                'contribution_id',
                '=',
                'ContributionSoft_Contribution_contribution_id_01.id',
              ],
            ],
            [
              'Contact AS ContributionSoft_Contribution_contribution_id_01_Contribution_Contact_contact_id_01',
              'INNER',
              [
                'ContributionSoft_Contribution_contribution_id_01.contact_id',
                '=',
                'ContributionSoft_Contribution_contribution_id_01_Contribution_Contact_contact_id_01.id',
              ],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Find_Soft_Credits_SearchDisplay_Find_Soft_Credits_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Soft_Credits_Table',
        'label' => E::ts('Find Soft Credits'),
        'saved_search_id.name' => 'Find_Soft_Credits',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['ContributionSoft_Contribution_contribution_id_01.receive_date', 'DESC'],
            ['id', 'DESC'],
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
              'key' => 'ContributionSoft_Contact_contact_id_01.sort_name',
              'label' => 'Soft Credit To',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'ContributionSoft_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
            ],
            [
              'type' => 'field',
              'key' => 'soft_credit_type_id:label',
              'label' => 'Soft Credit Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'amount',
              'label' => 'Soft Credit Amount',
              'sortable' => TRUE,
              'tally' => [
                'fn' => 'SUM',
              ],
            ],
            [
              'type' => 'field',
              'key' => 'currency',
              'label' => 'Currency',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'ContributionSoft_Contribution_contribution_id_01_Contribution_Contact_contact_id_01.sort_name',
              'label' => 'Contributor',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'ContributionSoft_Contribution_contribution_id_01_Contribution_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
            ],
            [
              'type' => 'field',
              'key' => 'ContributionSoft_Contribution_contribution_id_01.total_amount',
              'label' => 'Contribution Amount',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'ContributionSoft_Contribution_contribution_id_01.financial_type_id:label',
              'label' => 'Financial Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'ContributionSoft_Contribution_contribution_id_01.receive_date',
              'label' => 'Contribution Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'ContributionSoft_Contribution_contribution_id_01.contribution_status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'pcp_id.title',
              'label' => 'Personal Campaign Page',
              'sortable' => TRUE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'entity' => 'Contribution',
                  'action' => 'view',
                  'join' => 'ContributionSoft_Contribution_contribution_id_01',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View Contribution',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
                ],
                [
                  'entity' => 'Contribution',
                  'action' => 'update',
                  'join' => 'ContributionSoft_Contribution_contribution_id_01',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit Contribution',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
                ],
                [
                  'entity' => 'Contribution',
                  'action' => 'delete',
                  'join' => 'ContributionSoft_Contribution_contribution_id_01',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete Contribution',
                  'style' => 'danger',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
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
          'tally' => [
            'label' => 'Total',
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
