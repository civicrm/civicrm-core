<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Phone Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/phone_type',
  'permission' => [
    'administer CiviCRM data',
  ],
];
