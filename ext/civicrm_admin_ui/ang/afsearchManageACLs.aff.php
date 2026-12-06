<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Manage ACLs'),
  'server_route' => 'civicrm/acl',
  'permission' => [
    'administer CiviCRM',
  ],
];
