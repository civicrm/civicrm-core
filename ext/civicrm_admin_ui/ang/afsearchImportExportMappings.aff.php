<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Import/Export Mappings'),
  'server_route' => 'civicrm/admin/mapping',
  'permission' => [
    'administer CiviCRM',
  ],
];
