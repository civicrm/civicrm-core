<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Activities'),
  // Disabled temporarily for https://lab.civicrm.org/dev/core/-/issues/4950
  // 'placement' => ['contact_summary_tab'],
  'placement_weight' => 70,
  'icon' => 'fa-tasks',
  'permission' => ['access CiviCRM'],
];
