<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Price Fields'),
  'description' => E::ts('Administer Price Fields'),
  'server_route' => 'civicrm/admin/price/field',
  'permission' => [
    'access CiviContribute',
    'access CiviEvent',
    'access CiviMember',
  ],
  'permission_operator' => 'OR',
];
