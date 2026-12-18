<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Find Memberships'),
  'icon' => 'fa-id-badge',
  'server_route' => 'civicrm/member/find',
  // As the Membership API needs for reading memberships
  'permission' => ['access CiviMember'],
  // Placed next to the legacy "Find Memberships" by civicrm_admin_ui_civicrm_navigationMenu()
  'navigation' => ['parent' => 'Memberships', 'label' => E::ts('Find Memberships'), 'weight' => 4],
];
