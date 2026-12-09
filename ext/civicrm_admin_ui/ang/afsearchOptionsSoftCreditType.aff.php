<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Soft Credit Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/soft_credit_type',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
