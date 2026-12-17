<?php

// The Price Fields screen shows this panel on every site, but the search only works with CiviContribute
// enabled. Moving it to civi_contribute wouldn't help: a disabled extension's saved searches are kept.
// ('cleanup' => 'always' removes it again when the component is disabled.)
if (!CRM_Core_Component::isEnabled('CiviContribute')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Price_Set_Usage_Contribution_Pages',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Price_Set_Usage_Contribution_Pages',
        'label' => ts('Price Set Usage: Contribution Pages'),
        'api_entity' => 'PriceSetEntity',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'PriceSetEntity_ContributionPage_entity_id_01.title',
            'PriceSetEntity_ContributionPage_entity_id_01.financial_type_id:label',
            'PriceSetEntity_ContributionPage_entity_id_01.start_date',
            'PriceSetEntity_ContributionPage_entity_id_01.end_date',
          ],
          'orderBy' => [],
          'where' => [],
          'groupBy' => [],
          'join' => [
            [
              'ContributionPage AS PriceSetEntity_ContributionPage_entity_id_01',
              'INNER',
              [
                'entity_id',
                '=',
                'PriceSetEntity_ContributionPage_entity_id_01.id',
              ],
              [
                'entity_table',
                '=',
                '\'civicrm_contribution_page\'',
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
    'name' => 'SavedSearch_Price_Set_Usage_Contribution_Pages_SearchDisplay_Price_Set_Usage_Contribution_Pages',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'replaces' => ['module' => 'civicrm_admin_ui'],
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Price_Set_Usage_Contribution_Pages',
        'label' => ts('Price Set Usage: Contribution Pages'),
        'saved_search_id.name' => 'Price_Set_Usage_Contribution_Pages',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            [
              'PriceSetEntity_ContributionPage_entity_id_01.title',
              'ASC',
            ],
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
              'key' => 'PriceSetEntity_ContributionPage_entity_id_01.title',
              'label' => 'Contribution Page',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'ContributionPage',
                'action' => 'update',
                'join' => 'PriceSetEntity_ContributionPage_entity_id_01',
                'target' => 'crm-popup',
                'task' => '',
              ],
              'title' => 'Update Contribution Page',
            ],
            [
              'type' => 'field',
              'key' => 'PriceSetEntity_ContributionPage_entity_id_01.financial_type_id:label',
              'label' => 'Financial Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'PriceSetEntity_ContributionPage_entity_id_01.start_date',
              'label' => 'Dates',
              'sortable' => TRUE,
              'rewrite' => '{if "[PriceSetEntity_ContributionPage_entity_id_01.start_date][PriceSetEntity_ContributionPage_entity_id_01.end_date]"} 
[PriceSetEntity_ContributionPage_entity_id_01.start_date] - [PriceSetEntity_ContributionPage_entity_id_01.end_date]{/if}',
            ],
          ],
          'actions' => FALSE,
          'classes' => ['table', 'table-striped'],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
