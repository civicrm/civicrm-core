<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Manage Report Templates'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/report/options/report_template',
  'permission' => [
    'administer Reports',
    'administer CiviCRM data',
  ],
];
