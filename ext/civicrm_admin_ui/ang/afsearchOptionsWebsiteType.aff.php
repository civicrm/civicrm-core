<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Website Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/website_type',
  'permission' => [
    'administer CiviCRM data',
  ],
];
