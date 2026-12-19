<?php

return [
  'type' => 'search',
  'title' => ts('Custom Field Groups'),
  'description' => ts('Administer custom field groups list'),
  'server_route' => 'civicrm/admin/custom/group',
  'permission' => ['administer CiviCRM data', 'access all custom data'],
];
