<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Case Statuses'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/case_status',
  'permission' => [
    'administer CiviCase',
    'administer CiviCRM data',
  ],
];
