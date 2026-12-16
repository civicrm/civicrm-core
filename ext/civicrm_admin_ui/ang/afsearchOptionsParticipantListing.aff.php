<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Participant Listing Options'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/participant_listing',
  'permission' => [
    'access CiviEvent',
    'administer CiviCRM data',
  ],
];
