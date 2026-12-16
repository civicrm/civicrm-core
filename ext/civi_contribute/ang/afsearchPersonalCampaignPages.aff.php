<?php
use CRM_Contribute_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Personal Campaign Pages'),
  'server_route' => 'civicrm/admin/pcp',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
