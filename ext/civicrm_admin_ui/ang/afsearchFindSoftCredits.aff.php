<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Find Soft Credits'),
  'icon' => 'fa-handshake-o',
  'server_route' => 'civicrm/contribute/softcredits',
  // As the ContributionSoft API needs for reading soft credits
  'permission' => ['access CiviContribute'],
  'navigation' => ['parent' => 'Contributions', 'label' => E::ts('Find Soft Credits'), 'weight' => 4],
];
