<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_contribute extension.
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Find_Recurring_Contributions',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Recurring_Contributions',
        'label' => E::ts('Find Recurring Contributions'),
        'api_entity' => 'ContributionRecur',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'contact_id',
            'ContributionRecur_Contact_contact_id_01.sort_name',
            'amount',
            'currency',
            'frequency_interval',
            'frequency_unit:label',
            'installments',
            'COUNT(DISTINCT ContributionRecur_Contribution_contribution_recur_id_01.id) AS COUNT_ContributionRecur_Contribution_contribution_recur_id_01_id',
            'start_date',
            'next_sched_contribution_date',
            'end_date',
            'contribution_status_id:label',
            'contribution_status_id:name',
            'payment_processor_id:label',
            'financial_type_id:label',
          ],
          'orderBy' => [],
          'where' => [
            ['ContributionRecur_Contact_contact_id_01.is_deleted', '=', FALSE],
          ],
          'groupBy' => ['id'],
          'join' => [
            [
              'Contact AS ContributionRecur_Contact_contact_id_01',
              'INNER',
              ['contact_id', '=', 'ContributionRecur_Contact_contact_id_01.id'],
            ],
            // Completed contributions, for the count
            [
              'Contribution AS ContributionRecur_Contribution_contribution_recur_id_01',
              'LEFT',
              ['id', '=', 'ContributionRecur_Contribution_contribution_recur_id_01.contribution_recur_id'],
              ['ContributionRecur_Contribution_contribution_recur_id_01.contribution_status_id:name', '=', '"Completed"'],
              ['ContributionRecur_Contribution_contribution_recur_id_01.is_template', '=', FALSE],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Find_Recurring_Contributions_SearchDisplay_Find_Recurring_Contributions_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Recurring_Contributions_Table',
        'label' => E::ts('Find Recurring Contributions'),
        'saved_search_id.name' => 'Find_Recurring_Contributions',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['start_date', 'DESC'],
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
              'key' => 'ContributionRecur_Contact_contact_id_01.sort_name',
              'label' => 'Contributor',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'ContributionRecur_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
            ],
            [
              'type' => 'field',
              'key' => 'amount',
              'label' => 'Amount',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'currency',
              'label' => 'Currency',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'frequency_unit:label',
              'label' => 'Frequency',
              // Sorting would be by the unit's name, ignoring the interval
              'sortable' => FALSE,
              'rewrite' => 'Every [frequency_interval] [frequency_unit:label]',
            ],
            [
              'type' => 'field',
              'key' => 'installments',
              'label' => 'Installments',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'COUNT_ContributionRecur_Contribution_contribution_recur_id_01_id',
              'label' => 'Completed Contributions',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'start_date',
              'label' => 'Start Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'next_sched_contribution_date',
              'label' => 'Next Scheduled',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'end_date',
              'label' => 'End Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'contribution_status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'payment_processor_id:label',
              'label' => 'Payment Processor',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'financial_type_id:label',
              'label' => 'Financial Type',
              'sortable' => TRUE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'entity' => 'ContributionRecur',
                  'action' => 'view',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View Recurring Contribution',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-ban',
                  'text' => 'Cancel Recurring Contribution',
                  'style' => 'danger',
                  'path' => 'civicrm/contribute/unsubscribe?reset=1&crid=[id]&cid=[contact_id]&context=contribution',
                  'task' => '',
                  // As legacy: only while it's still active
                  'conditions' => [
                    ['contribution_status_id:name', 'NOT IN', ['Cancelled', 'Failed', 'Completed']],
                    ['check user permission', '=', ['edit contributions']],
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
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
