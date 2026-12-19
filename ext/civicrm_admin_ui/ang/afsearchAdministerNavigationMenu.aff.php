<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Navigation Menu'),
  'server_route' => 'civicrm/admin/menu',
  'permission' => ['administer CiviCRM data'],
];
