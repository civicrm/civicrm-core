<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Event Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/event_type',
  'permission' => [
    'access CiviEvent',
    'administer CiviCRM data',
  ],
];
