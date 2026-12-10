<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Manage Scheduled Jobs'),
  'server_route' => 'civicrm/admin/job',
  'permission' => ['administer CiviCRM system'],
];
