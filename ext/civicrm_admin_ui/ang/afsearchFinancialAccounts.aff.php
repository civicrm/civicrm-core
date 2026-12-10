<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Financial Accounts'),
  'description' => E::ts('Administer Financial Accounts'),
  'server_route' => 'civicrm/admin/financial/financialAccount',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
