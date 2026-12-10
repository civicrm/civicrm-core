<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Option Groups'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/option/group',
  'permission' => [
    'administer CiviCRM data',
  ],
];
