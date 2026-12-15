<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Communication Style Options'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/communication_style',
  'permission' => [
    'administer CiviCRM data',
  ],
];
