<?php
use CRM_CivicrmAdminUi_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Survey Types'),
  'icon' => 'fa-list-alt',
  'server_route' => 'civicrm/admin/campaign/surveyType',
  'permission' => [
    'administer CiviCampaign',
    'administer CiviCRM data',
  ],
];
