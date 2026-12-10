<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Encounter Medium'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/encounter_medium',
  'permission' => [
    'administer CiviCase',
    'administer CiviCRM data',
  ],
];
