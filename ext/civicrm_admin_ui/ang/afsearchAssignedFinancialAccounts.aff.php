<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Assigned Financial Accounts'),
  'server_route' => 'civicrm/admin/financial/financialType/accounts/list',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
