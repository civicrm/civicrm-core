<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Safe File Extensions'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/safe_file_extension',
  'permission' => [
    'administer CiviCRM system',
    'administer CiviCRM data',
  ],
];
