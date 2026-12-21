<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_contribute extension.
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

// The campaign field only exists when CiviCampaign is enabled
$campaignSelect = $campaignColumns = [];
if (CRM_Core_Component::isEnabled('CiviCampaign')) {
  $campaignSelect[] = 'campaign_id:label';
  $campaignColumns[] = [
    'type' => 'field',
    'key' => 'campaign_id:label',
    'label' => 'Campaign',
    'sortable' => TRUE,
  ];
}

return [
  [
    'name' => 'SavedSearch_Contribution_Search',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Contribution_Search',
        'label' => E::ts('Find Contributions'),
        'api_entity' => 'Contribution',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'contact_id',
            'Contribution_Contact_contact_id_01.sort_name',
            'Contribution_Contact_contact_id_01.contact_type:icon',
            'total_amount',
            'currency',
            'GROUP_CONCAT(DISTINCT Contribution_LineItem_contribution_id_01.financial_type_id:label) AS GROUP_CONCAT_Contribution_LineItem_contribution_id_01_financial_type_id_label',
            'source',
            'receive_date',
            'thankyou_date',
            'contribution_status_id:label',
            'contribution_status_id:name',
            'is_pay_later',
            ...$campaignSelect,
            'ISNULL(thankyou_date) AS ISNULL_thankyou_date',
            'ISNULL(receipt_date) AS ISNULL_receipt_date',
            'ISNULL(contribution_recur_id) AS ISNULL_contribution_recur_id',
          ],
          'orderBy' => [],
          'where' => [
            ['is_template', '=', FALSE],
            ['Contribution_Contact_contact_id_01.is_deleted', '=', FALSE],
          ],
          'groupBy' => ['id'],
          'join' => [
            [
              'Contact AS Contribution_Contact_contact_id_01',
              'INNER',
              ['contact_id', '=', 'Contribution_Contact_contact_id_01.id'],
            ],
            // Financial type from the line items, which is right for contributions of mixed types (#33573)
            [
              'LineItem AS Contribution_LineItem_contribution_id_01',
              'LEFT',
              ['id', '=', 'Contribution_LineItem_contribution_id_01.contribution_id'],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Contribution_Search_SearchDisplay_Contribution_Search_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Contribution_Search_Table',
        'label' => E::ts('Find Contributions'),
        'saved_search_id.name' => 'Contribution_Search',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['receive_date', 'DESC'],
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
              'key' => 'Contribution_Contact_contact_id_01.sort_name',
              'label' => 'Contributor',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'Contribution_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
              'icons' => [
                ['field' => 'Contribution_Contact_contact_id_01.contact_type:icon', 'side' => 'left'],
              ],
            ],
            [
              'type' => 'field',
              'key' => 'total_amount',
              'label' => 'Amount',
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
              'key' => 'GROUP_CONCAT_Contribution_LineItem_contribution_id_01_financial_type_id_label',
              'label' => 'Financial Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'source',
              'label' => 'Source',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'receive_date',
              'label' => 'Contribution Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'thankyou_date',
              'label' => 'Thank-you Sent',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'contribution_status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
            ...$campaignColumns,
            [
              'type' => 'subsearch',
              'label' => 'Payments',
              'rewrite' => 'Show Payments',
              'alignment' => '',
              'subsearch' => [
                'search' => 'Contribution_Payments',
                'display' => 'Contribution_Payments_Subsearch',
                'subsearch_mode' => 'dropdown',
                'filters' => [
                  [
                    'subsearch_field' => 'FinancialTrxn_EntityFinancialTrxn_Contribution_01.id',
                    'parent_field' => 'id',
                  ],
                ],
              ],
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
                  'join' => '',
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
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit Contribution',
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
                  'icon' => 'fa-money',
                  'text' => 'Record Payment',
                  'style' => 'default',
                  'path' => 'civicrm/payment?reset=1&id=[id]&cid=[contact_id]&action=add&component=contribution',
                  'task' => '',
                  // As legacy: partially paid, or pending pay-later
                  'conditions' => [
                    [
                      'OR',
                      [
                        ['contribution_status_id:name', '=', 'Partially paid'],
                        ['AND', [['contribution_status_id:name', '=', 'Pending'], ['is_pay_later', '=', TRUE]]],
                      ],
                    ],
                    ['check user permission', '=', ['edit contributions']],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-undo',
                  'text' => 'Record Refund',
                  'style' => 'default',
                  'path' => 'civicrm/payment?reset=1&id=[id]&cid=[contact_id]&action=add&component=contribution',
                  'task' => '',
                  'conditions' => [
                    ['contribution_status_id:name', '=', 'Pending refund'],
                    ['check user permission', '=', ['refund contributions']],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => '',
                  'icon' => 'fa-envelope-o',
                  'text' => 'Send Receipt',
                  'style' => 'default',
                  'path' => 'civicrm/contribute/task?reset=1&task_item=receipt&id=[id]',
                  'task' => '',
                  'conditions' => [
                    ['contribution_status_id:name', '=', 'Completed'],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => '',
                  'icon' => 'fa-file-pdf-o',
                  'text' => 'Thank-you letter - print or email',
                  'style' => 'default',
                  'path' => 'civicrm/contribute/task?reset=1&task_item=letter&id=[id]',
                  'task' => '',
                  'conditions' => [
                    ['check user permission', '=', ['edit contributions']],
                  ],
                ],
                [
                  'entity' => 'Contribution',
                  'action' => 'delete',
                  'join' => '',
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
          // All tasks, as the legacy search: receipts, letters, export, updates ... (ContributionTasksProvider)
          'actions' => TRUE,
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
