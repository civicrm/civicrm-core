<?php

return [
  'type' => 'search',
  'title' => ts('Price Field Options'),
  'description' => ts('Administer Price Field Options'),
  'icon' => 'fa-list-ol',
  'server_route' => 'civicrm/admin/price/field/option',
  'permission' => [
    'access CiviContribute',
    'access CiviEvent',
    'access CiviMember',
  ],
  'permission_operator' => 'OR',
];
