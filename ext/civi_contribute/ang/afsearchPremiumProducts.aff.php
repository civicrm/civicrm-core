<?php
use CRM_Contribute_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Premium Products'),
  'server_route' => 'civicrm/admin/contribute/managePremiums',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
