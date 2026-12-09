<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Participant Statuses'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/participant_status',
  'permission' => [
    'access CiviEvent',
    'administer CiviCRM data',
  ],
];
