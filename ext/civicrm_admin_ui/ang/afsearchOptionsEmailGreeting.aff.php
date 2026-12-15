<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Email Greeting Formats'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/email_greeting',
  'permission' => [
    'administer CiviCRM data',
  ],
];
