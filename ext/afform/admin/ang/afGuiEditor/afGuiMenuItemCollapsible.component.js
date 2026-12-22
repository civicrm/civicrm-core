// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  // Menu item to control the border property of a node
  angular.module('afGuiEditor').component('afGuiMenuItemCollapsible', {
    templateUrl: '~/afGuiEditor/afGuiMenuItemCollapsible.html',
    bindings: {
      node: '='
    },
    controller: function($scope, afGui) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');

      this.isCollapsed = () => {
        return !('open' in this.node);
      };

      this.toggleCollapsed = () => {
        if (this.isCollapsed()) {
          this.node.open = '';
        } else {
          delete this.node.open;
        }
      };

    }
  });

})(angular, CRM.$);
