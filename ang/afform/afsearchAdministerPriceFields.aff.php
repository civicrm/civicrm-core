<?php

return [
  'type' => 'search',
  'title' => ts('Price Fields'),
  'description' => ts('Administer Price Fields'),
  'server_route' => 'civicrm/admin/price/field',
  'permission' => [
    'access CiviContribute',
    'access CiviEvent',
    'access CiviMember',
  ],
  'permission_operator' => 'OR',
];
