<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Redaction Rules'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/redaction_rule',
  'permission' => [
    'administer CiviCase',
    'administer CiviCRM data',
  ],
];
