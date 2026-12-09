<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Mobile Phone Providers'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/mobile_provider',
  'permission' => [
    'administer CiviCRM data',
  ],
];
