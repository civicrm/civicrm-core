<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Personal Campaign Pages'),
  'server_route' => 'civicrm/admin/pcp',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
