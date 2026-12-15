<?php

return [
  'type' => 'search',
  'title' => ts('Assign Users to Roles'),
  'server_route' => 'civicrm/acl/entityrole',
  'permission' => [
    'administer CiviCRM',
    // Assignments to groups the user can't see are filtered out without it.
    'view all contacts',
  ],
];
