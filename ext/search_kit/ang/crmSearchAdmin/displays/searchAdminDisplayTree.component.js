(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminDisplayTree', {
    bindings: {
      display: '<',
      apiEntity: '<',
      apiParams: '<'
    },
    require: {
      parent: '^crmSearchAdminDisplay'
    },
    templateUrl: '~/crmSearchAdmin/displays/searchAdminDisplayTree.html',
    controller: function($scope, searchMeta, crmUiHelp) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');
      $scope.hs = crmUiHelp({file: 'CRM/Search/Help/Display'});

      this.getColTypes = () => {
        return this.parent.colTypes;
      };

      this.$onInit = () => {
        // Tree can be draggable if the main entity is a SortableEntity.
        this.sortableEntity = this.parent.getMainEntity().type.includes('SortableEntity');
        this.hierarchicalEntity = this.parent.getMainEntity().type.includes('HierarchicalEntity');

        if (!this.display.settings) {
          this.display.settings = {
            parent_field: this.parent.getMainEntity().parent_field,
            collapsible: 'closed',
            sort: this.parent.getDefaultSort(),
          };
          if (this.sortableEntity) {
            this.parent.toggleDraggable();
          }
        }
        this.parent.initColumns({break: false});
      };

    }
  });

})(angular, CRM.$);
