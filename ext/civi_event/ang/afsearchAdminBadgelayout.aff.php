<?php
use CRM_Event_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Badge Layouts'),
  'description' => E::ts('Administer Badge Layouts list'),
  'server_route' => 'civicrm/admin/badgelayout',
  'permission' => [
    'access CiviEvent',
    'administer CiviCRM data',
  ],
];
