<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('CiviCRM Queues'),
  'server_route' => 'civicrm/admin/queue',
  'permission' => [
    'administer queues',
  ],
];
