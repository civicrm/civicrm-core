<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Individual Suffixes (Jr, Sr...)'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/individual_suffix',
  'permission' => [
    'administer CiviCRM data',
  ],
];
