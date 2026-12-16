<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Accepted Credit Cards'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/accept_creditcard',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
