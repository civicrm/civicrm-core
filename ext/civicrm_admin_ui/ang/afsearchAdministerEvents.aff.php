<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Manage Events'),
  'server_route' => 'civicrm/event/browse',
  // As the Event API needs for reading events, plus the participants the counts come from
  'permission' => [
    'access CiviEvent',
    'view event info',
    'view event participants',
  ],
  // Straight after the legacy "Manage Events" (weight 7 on new sites); civicrm_admin_ui_civicrm_navigationMenu()
  // puts it there on sites whose menu differs
  'navigation' => [
    'parent' => 'Events',
    'label' => E::ts('Manage Events'),
    'weight' => 8,
  ],
];
