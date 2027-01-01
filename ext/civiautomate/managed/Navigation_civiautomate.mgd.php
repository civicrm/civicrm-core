<?php
use CRM_Civiautomate_ExtensionUtil as E;

return [
  [
    'name' => 'Navigation_civiautomate',
    'entity' => 'Navigation',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'label' => E::ts('Automations'),
        'name' => 'civiautomate',
        'url' => 'civicrm/automate',
        'permission' => ['access CiviCRM'],
        'parent_id.name' => 'Mailings',
        'weight' => 100,
        'is_active' => TRUE,
        'domain_id' => 'current_domain',
      ],
      'match' => ['name', 'domain_id'],
    ],
  ],
];
