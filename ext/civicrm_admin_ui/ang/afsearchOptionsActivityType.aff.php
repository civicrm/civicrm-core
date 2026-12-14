<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Activity Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/activity_type',
  'permission' => [
    'administer CiviCRM data',
  ],
];
