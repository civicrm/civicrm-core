<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Assigned Financial Accounts'),
  'server_route' => 'civicrm/admin/financial/financialType/accounts/list',
  'permission' => [
    'access CiviCRM',
    'administer CiviCRM system',
    'administer CiviCRM data',
    'access CiviContribute',
    'view all contacts',
  ],
];
