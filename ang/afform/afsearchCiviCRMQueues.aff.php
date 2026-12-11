<?php

return [
  'type' => 'search',
  'title' => ts('CiviCRM Queues'),
  'server_route' => 'civicrm/admin/queue',
  'permission' => [
    'administer queues',
  ],
  'navigation' => [
    'parent' => 'System Settings',
    'label' => ts('Queues'),
    'weight' => 14,
  ],
];
