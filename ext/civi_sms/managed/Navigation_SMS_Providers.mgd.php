<?php
use CRM_SMS_ExtensionUtil as E;

return [
  [
    'name' => 'Navigation_SMS_Providers',
    'entity' => 'Navigation',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'label' => E::ts('SMS Providers'),
        'name' => 'SMS Providers',
        'url' => 'civicrm/admin/sms/provider?reset=1',
        'permission' => [
          'administer CiviCRM system',
        ],
        'permission_operator' => 'AND',
        'parent_id.name' => 'System Settings',
        // No weight, so an existing item keeps its position; a new one goes last, as in civicrm_navigation.tpl.
        // Must be declared: a managed entity keeps its stored value for any omitted field,
        // so without this the menu item stays hidden after the extension is disabled and re-enabled.
        'is_active' => TRUE,
      ],
      // Existing sites already have this item (it was in civicrm_navigation.tpl): adopt it.
      'match' => ['name', 'domain_id'],
    ],
  ],
];
