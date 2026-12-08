<?php

return [
  'type' => 'search',
  'title' => ts('Contact Types'),
  'description' => ts('Administer contact types and sub-types'),
  'server_route' => 'civicrm/admin/options/subtype',
  'permission' => [
    'access CiviCRM',
    'administer CiviCRM system',
    'administer CiviCRM data',
  ],
];
