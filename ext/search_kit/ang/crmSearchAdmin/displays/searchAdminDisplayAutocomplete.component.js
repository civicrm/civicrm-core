(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminDisplayAutocomplete', {
    bindings: {
      display: '<',
      apiEntity: '<',
      apiParams: '<'
    },
    require: {
      parent: '^crmSearchAdminDisplay'
    },
    templateUrl: '~/crmSearchAdmin/displays/searchAdminDisplayAutocomplete.html',
    controller: function($scope, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.isAdmin = CRM.checkPerm('administer CiviCRM');

      this.$onInit = () => {
        if (!this.display.settings) {
          this.display.settings = {
            sort: this.parent.getDefaultSort(),
            columns: []
          };
          const searchFields = searchMeta.getEntity(this.apiEntity).search_fields || [];
          searchFields.push('description');
          searchFields.forEach((field) => {
            if (this.parent.savedSearch.api_params.select.includes(field)) {
              this.display.settings.columns.push(searchMeta.fieldToColumn(field, {}, this.parent.savedSearch));
            }
          });
        }
        this.parent.initColumns({});
        this.display.settings.searchFields = this.display.settings.searchFields || [];
        if (!this.display.settings.searchFields.length) {
          const baseEntity = searchMeta.getEntity(this.apiEntity);
          if (searchMeta.getField('id', this.apiEntity)) {
            this.display.settings.searchFields.push('id');
          }
          if (baseEntity.search_fields && baseEntity.search_fields.length) {
            this.display.settings.searchFields.push(...baseEntity.search_fields);
          }
        }
        // Ensure array is unique
        this.display.settings.searchFields = [...new Set(this.display.settings.searchFields)];
      };

    }
  });

})(angular, CRM.$);
