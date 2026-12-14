<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Gender Options'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/gender',
  'permission' => [
    'administer CiviCRM data',
  ],
];
