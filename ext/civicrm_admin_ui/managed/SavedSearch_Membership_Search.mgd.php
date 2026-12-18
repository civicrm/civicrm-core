<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

// Temporary check can be removed when moving this file to the civi_member extension.
if (!CRM_Core_Component::isEnabled('CiviMember')) {
  return [];
}

return [
  [
    'name' => 'SavedSearch_Membership_Search',
    'entity' => 'SavedSearch',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Membership_Search',
        'label' => E::ts('Find Memberships'),
        'api_entity' => 'Membership',
        'api_params' => [
          'version' => 4,
          'select' => [
            'id',
            'contact_id',
            'Membership_Contact_contact_id_01.sort_name',
            'Membership_Contact_contact_id_01.contact_type:icon',
            'membership_type_id:label',
            'join_date',
            'start_date',
            'end_date',
            'source',
            'status_id:label',
            'status_id:name',
            'contribution_recur_id',
            'Membership_ContributionRecur_contribution_recur_id_01.contribution_status_id:label',
            'Membership_ContributionRecur_contribution_recur_id_01.contribution_status_id:name',
            'owner_membership_id',
            'Membership_Membership_owner_membership_id_01.id',
            'Membership_Membership_owner_membership_id_01.contact_id',
            'Membership_Membership_owner_membership_id_01.contact_id.sort_name',
          ],
          'orderBy' => [],
          'where' => [
            ['Membership_Contact_contact_id_01.is_deleted', '=', FALSE],
          ],
          'groupBy' => [],
          'join' => [
            [
              'Contact AS Membership_Contact_contact_id_01',
              'INNER',
              ['contact_id', '=', 'Membership_Contact_contact_id_01.id'],
            ],
            [
              'ContributionRecur AS Membership_ContributionRecur_contribution_recur_id_01',
              'LEFT',
              ['contribution_recur_id', '=', 'Membership_ContributionRecur_contribution_recur_id_01.id'],
            ],
            [
              'MembershipStatus AS Membership_MembershipStatus_status_id_01',
              'LEFT',
              ['status_id', '=', 'Membership_MembershipStatus_status_id_01.id'],
            ],
            // For related memberships: the primary member
            [
              'Membership AS Membership_Membership_owner_membership_id_01',
              'LEFT',
              ['owner_membership_id', '=', 'Membership_Membership_owner_membership_id_01.id'],
            ],
          ],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_Membership_Search_SearchDisplay_Membership_Search_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Membership_Search_Table',
        'label' => E::ts('Find Memberships'),
        'saved_search_id.name' => 'Membership_Search',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['join_date', 'DESC'],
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
              'key' => 'Membership_Contact_contact_id_01.sort_name',
              'label' => 'Member',
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'Membership_Contact_contact_id_01',
                'target' => '',
                'task' => '',
              ],
              'title' => 'View Contact',
              'icons' => [
                ['field' => 'Membership_Contact_contact_id_01.contact_type:icon', 'side' => 'left'],
              ],
            ],
            [
              'type' => 'field',
              'key' => 'membership_type_id:label',
              'label' => 'Membership Type',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'join_date',
              'label' => 'Member Since',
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
              'key' => 'end_date',
              'label' => 'End Date',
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
              'key' => 'status_id:label',
              'label' => 'Status',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'Membership_ContributionRecur_contribution_recur_id_01.contribution_status_id:label',
              'label' => 'Auto-renew',
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'Membership_Membership_owner_membership_id_01.contact_id.sort_name',
              'label' => 'Primary Member',
              'sortable' => TRUE,
            ],
            [
              'text' => '',
              'style' => 'default',
              'size' => 'btn-xs',
              'icon' => 'fa-bars',
              'links' => [
                [
                  'entity' => 'Membership',
                  'action' => 'view',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View Membership',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [],
                ],
                [
                  'entity' => 'Membership',
                  'action' => 'view',
                  'join' => 'Membership_Membership_owner_membership_id_01',
                  'target' => 'crm-popup',
                  'icon' => 'fa-external-link',
                  'text' => 'View Primary Member',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  // A joined link's conditions use the joined entity's fields: this is the primary membership's id
                  'conditions' => [
                    ['id', 'IS NOT EMPTY'],
                  ],
                ],
                [
                  'entity' => 'Membership',
                  'action' => 'update',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-pencil',
                  'text' => 'Edit Membership',
                  'style' => 'default',
                  'path' => '',
                  'task' => '',
                  'conditions' => [
                    // As legacy: related memberships are changed through the primary one
                    ['owner_membership_id', 'IS EMPTY'],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-refresh',
                  'text' => 'Renew',
                  'style' => 'default',
                  'path' => 'civicrm/contact/view/membership?reset=1&action=renew&id=[id]&cid=[contact_id]',
                  'task' => '',
                  'conditions' => [
                    ['owner_membership_id', 'IS EMPTY'],
                    ['status_id:name', '!=', 'Deceased'],
                    ['check user permission', '=', ['edit memberships']],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-credit-card',
                  'text' => 'Renew-Credit Card',
                  'style' => 'default',
                  'path' => 'civicrm/contact/view/membership?reset=1&action=renew&id=[id]&cid=[contact_id]&mode=live',
                  'task' => '',
                  'conditions' => [
                    ['owner_membership_id', 'IS EMPTY'],
                    ['status_id:name', '!=', 'Deceased'],
                    ['check user permission', '=', ['edit memberships']],
                    ['check user permission', '=', ['access CiviContribute']],
                  ],
                ],
                [
                  'entity' => '',
                  'action' => '',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-ban',
                  'text' => 'Cancel Auto-renewal',
                  'style' => 'default',
                  'path' => 'civicrm/contribute/unsubscribe?reset=1&mid=[id]&context=membership',
                  'task' => '',
                  'conditions' => [
                    ['owner_membership_id', 'IS EMPTY'],
                    ['contribution_recur_id', 'IS NOT EMPTY'],
                    ['Membership_ContributionRecur_contribution_recur_id_01.contribution_status_id:name', 'NOT IN', ['Cancelled', 'Failed', 'Completed']],
                    ['check user permission', '=', ['edit memberships']],
                  ],
                ],
                [
                  'entity' => 'Membership',
                  'action' => 'delete',
                  'join' => '',
                  'target' => 'crm-popup',
                  'icon' => 'fa-trash',
                  'text' => 'Delete Membership',
                  'style' => 'danger',
                  'path' => '',
                  'task' => '',
                  'conditions' => [
                    ['owner_membership_id', 'IS EMPTY'],
                  ],
                ],
              ],
              'type' => 'menu',
              'alignment' => 'text-right',
            ],
          ],
          // All tasks, as the legacy search (MembershipTasksProvider)
          'actions' => TRUE,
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
