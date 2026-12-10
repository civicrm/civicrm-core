<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Mail Accounts'),
  'server_route' => 'civicrm/admin/mailSettings',
  'permission' => [
    'access CiviMail',
    'administer CiviCRM system',
  ],
];
