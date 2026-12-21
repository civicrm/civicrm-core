'use strict';

// Minimal module stubs so the SearchDisplay traits can be unit-tested
// without loading every SearchDisplay extension registered via CRM.angRequires().
angular.module('crmSearchDisplay', ['api4', 'ngSanitize']);
angular.module('crmSearchTasks', ['api4']);
