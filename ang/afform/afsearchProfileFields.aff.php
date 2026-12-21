<?php

return [
  'type' => 'search',
  'title' => ts('Profile Fields'),
  'server_route' => 'civicrm/admin/uf/group/field',
  'permission' => ['administer CiviCRM data', 'manage event profiles'],
  'permission_operator' => 'OR',
];
