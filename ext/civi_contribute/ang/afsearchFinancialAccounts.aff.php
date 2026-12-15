<?php
use CRM_Contribute_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Financial Accounts'),
  'description' => E::ts('Administer Financial Accounts'),
  'server_route' => 'civicrm/admin/financial/financialAccount',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
    // Financial accounts are hidden by the owner contact's ACL without it (dev/core#6262).
    'view all contacts',
  ],
];
