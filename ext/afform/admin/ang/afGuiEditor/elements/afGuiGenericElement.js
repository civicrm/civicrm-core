// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  // Generic element handler for element types supplied by 3rd-party extensions
  // If they have no configuration options they can use the generic template,
  // or they can supply their own `admin_tpl` path.
  angular.module('afGuiEditor').component('afGuiGenericElement', {
    template: '<div ng-include="$ctrl.getTemplate()"></div>',
    bindings: {
      node: '=',
      deleteThis: '&'
    },
    controller: function($scope, afGui) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
      let elementType = {};

      this.$onInit = () => {
        elementType = Object.values(afGui.meta.elements).find((element) => element.directive === this.node['#tag']);
      };

      this.getTemplate = () => {
        return elementType.admin_tpl || '~/afGuiEditor/elements/afGuiGenericElement.html';
      };

      this.getTitle = () => {
        return elementType.title;
      };
    }
  });

})(angular, CRM.$);
