<?php

return [
  'type' => 'search',
  'title' => ts('Fields'),
  'description' => ts('Administer custom fields list'),
  'server_route' => 'civicrm/admin/custom/group/fields',
  'permission' => ['administer CiviCRM data', 'access all custom data'],
];
