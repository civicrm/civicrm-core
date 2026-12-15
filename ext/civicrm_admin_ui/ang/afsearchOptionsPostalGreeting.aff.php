<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Postal Greeting Formats'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/postal_greeting',
  'permission' => [
    'administer CiviCRM data',
  ],
];
