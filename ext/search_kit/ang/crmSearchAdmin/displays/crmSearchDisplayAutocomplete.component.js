(function(angular, $) {
  "use strict";

  // This isn't a real display type, it's only used for preview purposes on the Admin screen
  angular.module('crmSearchAdmin').component('crmSearchDisplayAutocomplete', {
    bindings: {
      apiEntity: '@',
      search: '<',
      display: '<',
    },
    templateUrl: '~/crmSearchAdmin/displays/searchDisplayAutocomplete.html',
    controller: function($scope, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.$onInit = () => {
        this.placeholder = ts('Select %1', {1: searchMeta.getEntity(this.apiEntity).title});
      };

    }
  });

})(angular, CRM.$);
