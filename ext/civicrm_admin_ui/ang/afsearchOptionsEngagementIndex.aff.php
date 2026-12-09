<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Engagement Index'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/engagement_index',
  'permission' => [
    'administer CiviCampaign',
    'administer CiviCRM data',
  ],
];
