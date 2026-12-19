<?php

return [
  'type' => 'search',
  'title' => ts('Profiles'),
  'server_route' => 'civicrm/admin/uf/group',
  'permission' => ['administer CiviCRM data', 'manage event profiles'],
  'permission_operator' => 'OR',
];
