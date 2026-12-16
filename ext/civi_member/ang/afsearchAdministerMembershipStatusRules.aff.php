<?php
use CRM_Member_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Membership Status Rules'),
  'server_route' => 'civicrm/admin/member/membershipStatus',
  'permission' => [
    'access CiviMember',
    'administer CiviCRM data',
  ],
];
