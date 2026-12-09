<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Financial Accounts'),
  'description' => E::ts('Administer Financial Accounts'),
  'server_route' => 'civicrm/admin/financial/financialAccount',
  'permission' => [
    'access CiviCRM',
    'administer CiviCRM system',
    'administer CiviCRM data',
    'access CiviContribute',
    'view all contacts',
  ],
];
