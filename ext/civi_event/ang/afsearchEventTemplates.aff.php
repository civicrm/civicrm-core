<?php
use CRM_Event_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Event Templates'),
  'server_route' => 'civicrm/admin/eventTemplate',
  'permission' => [
    'access CiviEvent',
    'view event info',
    'administer CiviCRM data',
  ],
];
