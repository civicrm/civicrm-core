<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_contribute extension.
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Find_Payments',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Payments',
        'label' => E::ts('Find Payments'),
        'api_entity' => 'FinancialTrxn',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.id',
            'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01.sort_name',
            'total_amount',
            'currency',
            'trxn_date',
            'payment_instrument_id:label',
            'status_id:label',
            'trxn_id',
            'check_number',
            'card_type_id:label',
            'payment_processor_id',
            'payment_processor_id:label',
            'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.financial_type_id:label',
            'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.contribution_status_id:label',
          ],
          'orderBy' => [],
          'where' => [
            ['is_payment', '=', TRUE],
            ['FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.is_template', '=', FALSE],
            ['FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01.is_deleted', '=', FALSE],
          ],
          'groupBy' => [],
          'join' => [
            [
              'EntityFinancialTrxn AS FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01',
              'INNER',
              ['id', '=', 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01.financial_trxn_id'],
              ['FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01.entity_table', '=', '"civicrm_contribution"'],
            ],
            [
              'Contribution AS FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01',
              'INNER',
              ['FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01.entity_id', '=', 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.id'],
            ],
            [
              'Contact AS FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01',
              'INNER',
              ['FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.contact_id', '=', 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01.id'],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Find_Payments_SearchDisplay_Find_Payments_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Find_Payments_Table',
        'label' => E::ts('Find Payments'),
        'saved_search_id.name' => 'Find_Payments',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['trxn_date', 'DESC'],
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
              'key' => 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01.sort_name',
              'label' => 'Contributor',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01_Contribution_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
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
              'key' => 'trxn_date',
              'label' => 'Payment Date',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'payment_instrument_id:label',
              'label' => 'Payment Method',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'status_id:label',
              'label' => 'Payment Status',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'trxn_id',
              'label' => 'Transaction ID',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'check_number',
              'label' => 'Check Number',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'card_type_id:label',
              'label' => 'Card Type',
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
              'key' => 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.financial_type_id:label',
              'label' => 'Financial Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.contribution_status_id:label',
              'label' => 'Contribution Status',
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
                  'join' => 'FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View Contribution',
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
                  'icon' => 'fa-pencil',
                  'text' => 'Edit Payment',
                  'style' => 'default',
                  'path' => 'civicrm/payment/edit?reset=1&id=[id]&contribution_id=[FinancialTrxn_EntityFinancialTrxn_financial_trxn_id_01_EntityFinancialTrxn_Contribution_entity_id_01.id]',
                  'task' => '',
                  // As legacy: only payments recorded without a payment processor
                  'conditions' => [
                    ['payment_processor_id', 'IS EMPTY'],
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
