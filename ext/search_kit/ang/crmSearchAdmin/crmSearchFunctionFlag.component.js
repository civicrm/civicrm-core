(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchFunctionFlag', {
    bindings: {
      arg: '<',
      param: '<',
      flag: '@',
      writeExpr: '&'
    },
    templateUrl: '~/crmSearchAdmin/crmSearchFunctionFlag.html',
    controller: function($scope) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.getWidget = () => {
        if (!this.param || !this.param[this.flag]) {
          return null;
        } else if (Object.keys(this.param[this.flag]).length === 2 && '' in this.param[this.flag]) {
          return 'checkbox';
        } else {
          return 'select';
        }
      };
    }
  });

})(angular, CRM.$);
