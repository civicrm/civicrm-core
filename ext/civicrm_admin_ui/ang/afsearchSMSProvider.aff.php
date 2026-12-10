<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('SMS Provider'),
  'server_route' => 'civicrm/admin/sms/provider',
  'permission' => [
    'administer CiviCRM system',
  ],
];
