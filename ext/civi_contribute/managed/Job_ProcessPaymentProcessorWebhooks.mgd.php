<?php

return [
  [
    'name' => 'Process PaymentProcessor Webhooks',
    'entity' => 'Job',
    'cleanup' => 'always',
    'update' => 'unmodified',
    // Take over mjwshared's managed record for this job (same civicrm_job row), so the two
    // don't both manage it. The 6.23.alpha1 upgrade repoints the row's API call.
    'replaces' => ['module' => 'mjwshared', 'name' => 'ProcessPaymentProcessorWebhooks'],
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Process PaymentProcessor Webhooks',
        'description' => ts('Process incomplete payment processor webhooks'),
        'run_frequency' => 'Always',
        'api_entity' => 'PaymentprocessorWebhook',
        'api_action' => 'process',
        'parameters' => "version=4\ncheckPermissions=0\ndeleteOld=-3 month",
      ],
      'match' => [
        'name',
      ],
    ],
  ],
];
