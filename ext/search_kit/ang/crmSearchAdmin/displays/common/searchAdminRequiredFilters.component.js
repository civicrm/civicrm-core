(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminRequiredFilters', {
    bindings: {
      display: '<'
    },
    require: {
      crmSearchAdmin: '^crmSearchAdmin'
    },
    templateUrl: '~/crmSearchAdmin/displays/common/searchAdminRequiredFilters.html',
    controller: function($scope) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.$onInit = () => {
        this.display.settings.requiredFilters = this.display.settings.requiredFilters || [];
      };

      this.fields = () => ({
        results: this.crmSearchAdmin.getAllFields(this.crmSearchAdmin.savedSearch, ':name', ['Field', 'Custom', 'Extra'])
      });

    }
  });

})(angular, CRM.$);
