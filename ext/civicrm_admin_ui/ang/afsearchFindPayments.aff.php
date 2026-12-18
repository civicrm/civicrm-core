<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Find Payments'),
  'icon' => 'fa-credit-card',
  'server_route' => 'civicrm/contribute/payments',
  // As the FinancialTrxn API needs for reading payments
  'permission' => ['access CiviContribute'],
  'navigation' => ['parent' => 'Contributions', 'label' => E::ts('Find Payments'), 'weight' => 6],
];
