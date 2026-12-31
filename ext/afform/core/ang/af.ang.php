<?php
// This file declares an Angular module which can be autoloaded
return [
  'js' => [
    'ang/af.js',
    'ang/af/*.js',
    'ang/af/*/*.js',
  ],
  // 'css' => ['ang/af.css'],
  'partials' => ['ang/af'],
  'requires' => ['crmUtil', 'crmUi', 'api4'],
  'settingsFactory' => ['\Civi\Afform\DuplicateContactCheck', 'getSettings'],
  'bundles' => ['sel'],
  'basePages' => [],
  'exports' => [
    'af-entity' => 'E',
    'af-fieldset' => 'A',
    'af-form' => 'E',
    'af-join' => 'A',
    'af-repeat' => 'A',
    'af-repeat-item' => 'A',
    'af-field' => 'E',
    'af-if' => 'A',
    'af-search-param-sets' => 'E',
    'af-tab' => 'E',
    'af-tabset' => 'E',
    'af-title' => 'A',
  ],
];
