<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Mailing Click-throughs'),
  'server_route' => 'civicrm/mailing/report/urltrack',
  'permission' => [
    'access CiviMail',
  ],
];
