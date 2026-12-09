<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Preferred Communication Methods'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/preferred_communication_method',
  'permission' => [
    'administer CiviCRM data',
  ],
];
