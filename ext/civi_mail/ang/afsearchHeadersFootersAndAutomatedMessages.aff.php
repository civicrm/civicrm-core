<?php
use CRM_Mailing_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Headers, Footers, and Automated Messages'),
  'server_route' => 'civicrm/admin/component',
  'permission' => [
    'access CiviMail',
    'administer CiviCRM data',
  ],
];
