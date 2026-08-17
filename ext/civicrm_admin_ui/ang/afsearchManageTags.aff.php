<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Manage Tags'),
  'description' => E::ts('Administer tags and tag sets'),
  'icon' => 'fa-tags',
  'server_route' => 'civicrm/tag',
  'permission' => ['administer CiviCRM', 'manage tags'],
  'permission_operator' => 'OR',
];
