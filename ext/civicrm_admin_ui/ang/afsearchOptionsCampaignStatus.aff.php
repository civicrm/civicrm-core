<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Campaign Status'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/campaign_status',
  'permission' => [
    'administer CiviCampaign',
    'administer CiviCRM data',
  ],
];
