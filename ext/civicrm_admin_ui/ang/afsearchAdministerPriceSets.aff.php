<?php

use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Price Sets'),
  'description' => E::ts('Administer Price Sets'),
  'server_route' => 'civicrm/admin/price',
  'permission' => [
    'access CiviContribute',
    'access CiviEvent',
    'access CiviMember',
  ],
  'permission_operator' => 'OR',
];
