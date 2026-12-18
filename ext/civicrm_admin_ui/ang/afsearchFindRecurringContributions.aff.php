<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Find Recurring Contributions'),
  'icon' => 'fa-repeat',
  'server_route' => 'civicrm/contribute/recurring',
  // As the ContributionRecur API needs for reading recurring contributions
  'permission' => ['access CiviContribute'],
  'navigation' => ['parent' => 'Contributions', 'label' => E::ts('Find Recurring Contributions'), 'weight' => 5],
];
