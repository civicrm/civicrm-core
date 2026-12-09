<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Addressee Formats'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/addressee',
  'permission' => [
    'administer CiviCRM data',
  ],
];
