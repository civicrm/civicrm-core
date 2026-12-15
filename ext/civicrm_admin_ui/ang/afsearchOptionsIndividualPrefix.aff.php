<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Individual Prefixes (Ms, Mr...)'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/individual_prefix',
  'permission' => [
    'administer CiviCRM data',
  ],
];
