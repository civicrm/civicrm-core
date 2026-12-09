<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Label Formats'),
  'server_route' => 'civicrm/admin/labelFormats',
  'permission' => [
    'administer CiviCRM system',
    'administer CiviCRM data',
  ],
];
