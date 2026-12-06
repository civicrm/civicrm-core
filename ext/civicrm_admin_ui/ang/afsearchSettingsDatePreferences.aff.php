<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Settings - Date Preferences'),
  'server_route' => 'civicrm/admin/setting/preferences/date',
  'permission' => [
    'administer CiviCRM',
  ],
];
