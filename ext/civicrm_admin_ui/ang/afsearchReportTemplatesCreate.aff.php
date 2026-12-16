<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Create New Report from Template'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/report/template/list',
  'permission' => [
    'access CiviCRM',
    'access CiviReport',
  ],
];
