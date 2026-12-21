<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Find Contributions'),
  'icon' => 'fa-credit-card',
  'server_route' => 'civicrm/contribute/find',
  // As the Contribution API needs for reading contributions
  'permission' => ['access CiviContribute'],
  // Placed next to the legacy "Find Contributions" by civicrm_admin_ui_civicrm_navigationMenu()
  'navigation' => ['parent' => 'Contributions', 'label' => E::ts('Find Contributions'), 'weight' => 4],
];
