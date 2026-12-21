<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_contribute extension.
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Contribution_Payments',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Contribution_Payments',
        'label' => E::ts('Contribution Payments'),
        'api_entity' => 'FinancialTrxn',
        'api_params' => [
          'version' => 4,
          'select' => [
            'total_amount',
            'payment_instrument_id:label',
            'check_number',
            'trxn_date',
            'trxn_id',
            'status_id:label',
            'FinancialTrxn_EntityFinancialTrxn_Contribution_01.id',
          ],
          'orderBy' => [],
          'where' => [
            ['is_payment', '=', TRUE],
          ],
          'groupBy' => [],
          'join' => [
            [
              'Contribution AS FinancialTrxn_EntityFinancialTrxn_Contribution_01',
              'INNER',
              'EntityFinancialTrxn',
              ['id', '=', 'FinancialTrxn_EntityFinancialTrxn_Contribution_01.financial_trxn_id'],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Contribution_Payments_SearchDisplay_Contribution_Payments_Subsearch',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Contribution_Payments_Subsearch',
        'label' => E::ts('Contribution Payments Subsearch'),
        'saved_search_id.name' => 'Contribution_Payments',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['trxn_date', 'ASC'],
            ['id', 'ASC'],
          ],
          'limit' => 20,
          'pager' => [
            'hide_single' => TRUE,
          ],
          'placeholder' => 2,
          'columns' => [
            [
              'type' => 'field',
              'key' => 'total_amount',
              'label' => 'Amount',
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
              'key' => 'check_number',
              'label' => 'Check Number',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'trxn_date',
              'label' => 'Date',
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
              'key' => 'status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
          ],
          'actions' => FALSE,
          'classes' => [
            'table',
            'table-striped',
          ],
          'noResultsText' => 'No payments found for this contribution',
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
