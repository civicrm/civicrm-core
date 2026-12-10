<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Preferred Language Options'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/languages',
  'permission' => [
    'administer CiviCRM data',
  ],
];
