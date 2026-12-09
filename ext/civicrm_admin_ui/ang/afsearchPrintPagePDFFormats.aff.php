<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Print Page (PDF) Formats'),
  'server_route' => 'civicrm/admin/pdfFormats',
  'permission' => [
    'administer CiviCRM system',
    'administer CiviCRM data',
  ],
];
