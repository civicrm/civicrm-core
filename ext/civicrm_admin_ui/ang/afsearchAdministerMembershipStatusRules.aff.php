<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Membership Status Rules'),
  'server_route' => 'civicrm/admin/member/membershipStatus',
  'permission' => [
    'administer CiviCRM system',
    'administer CiviCRM data',
    'access CiviMember',
  ],
];
