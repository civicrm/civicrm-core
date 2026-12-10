<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Premium Products'),
  'server_route' => 'civicrm/admin/contribute/managePremiums',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
