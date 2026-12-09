<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Event Templates'),
  'server_route' => 'civicrm/admin/eventTemplate',
  'permission' => [
    'administer CiviCRM',
    'access CiviEvent',
    'view event info',
  ],
];
