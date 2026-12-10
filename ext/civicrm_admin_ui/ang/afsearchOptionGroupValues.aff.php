<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Options'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/option/group/values',
  'permission' => [
    'administer CiviCRM data',
  ],
];
