<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Payment Methods'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/options/payment_instrument',
  'permission' => [
    'access CiviContribute',
    'administer CiviCRM data',
  ],
];
