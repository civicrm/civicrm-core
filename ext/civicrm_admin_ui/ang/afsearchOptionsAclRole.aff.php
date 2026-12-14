<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('ACL Roles'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/acl_role',
  'permission' => [
    'administer CiviCRM',
  ],
];
