(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminDisplayGrid', {
    bindings: {
      display: '<',
      apiEntity: '<',
      apiParams: '<'
    },
    require: {
      parent: '^crmSearchAdminDisplay'
    },
    templateUrl: '~/crmSearchAdmin/displays/searchAdminDisplayGrid.html',
    controller: function($scope, searchMeta, crmUiHelp) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');
      $scope.hs = crmUiHelp({file: 'CRM/Search/Help/Display'});

      this.getColTypes = () => {
        return this.parent.colTypes;
      };

      // Grouping is a client-side operation over already-sorted rows, so the section_group_by
      // field must always be the primary sort key or the groups will be wrong.
      // Also incompatible with the pager - a group can straddle a page boundary,
      // which would show its header again partway through the same group.
      this.setSectionGroupBy = (field) => {
        this.display.settings.section_group_by = field;
        this.display.settings.sort = (this.display.settings.sort || []).filter(s => s[0] !== field);
        if (field) {
          this.display.settings.sort.unshift([field, 'ASC']);
          this.display.settings.pager = false;
          this.display.settings.header_tag = this.display.settings.header_tag || 'h4';
        }
      };

      this.$onInit = () => {
        if (!this.display.settings) {
          this.display.settings = {
            colno: '3',
            limit: this.parent.getDefaultLimit(),
            sort: this.parent.getDefaultSort(),
            pager: {}
          };
        }
        if (this.display.settings.section_group_by) {
          this.display.settings.header_tag = this.display.settings.header_tag || 'h4';
        }
        this.parent.initColumns({});
      };

    }
  });

})(angular, CRM.$);
