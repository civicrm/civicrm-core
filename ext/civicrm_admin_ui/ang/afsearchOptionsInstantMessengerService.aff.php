<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Instant Messenger Services'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/instant_messenger_service',
  'permission' => [
    'administer CiviCRM data',
  ],
];
