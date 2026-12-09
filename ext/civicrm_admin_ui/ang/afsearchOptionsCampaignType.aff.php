<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Campaign Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/campaign_type',
  'permission' => [
    'administer CiviCampaign',
    'administer CiviCRM data',
  ],
];
