<?php

return [
  'type' => 'search',
  'title' => ts('Price Sets'),
  'description' => ts('Administer Price Sets'),
  'server_route' => 'civicrm/admin/price',
  'permission' => [
    'access CiviContribute',
    'access CiviEvent',
    'access CiviMember',
  ],
  'permission_operator' => 'OR',
];
