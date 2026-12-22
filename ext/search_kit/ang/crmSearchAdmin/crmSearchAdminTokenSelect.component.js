(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchAdminTokenSelect', {
    bindings: {
      model: '<',
      field: '@',
      // If true, limit options to only what's in the select clause
      onlySelect: '<?',
      suffix: '@'
    },
    require: {
      admin: '^crmSearchAdmin'
    },
    templateUrl: '~/crmSearchAdmin/crmSearchAdminTokenSelect.html',
    controller: function ($scope, $element, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.$onInit = () => {
        // Because this widget is so small, some placeholder text is helpful once it's open
        $element.on('select2-open', () => {
          $('#select2-drop > .select2-search > input').attr('placeholder', ts('Insert Token'));
        });
      };

      this.insertToken = (key) => {
        this.model[this.field] = (this.model[this.field] || '') + '[' + key + ']';
      };

      this.getTokens = () => {
        let allFields = [];
        if (!this.onlySelect) {
          allFields = this.admin.getAllFields(this.admin.savedSearch, this.suffix || '', ['Field', 'Custom', 'Extra', 'Pseudo']);
        }
        return {
          results: this.admin.getSelectFields(this.admin.savedSearch).concat(allFields)
        };
      };

      this.tokenSelectSettings = {
        data: this.getTokens,
        // The crm-action-menu icon doesn't show without a placeholder
        placeholder: ' ',
      };

    }
  });

})(angular, CRM.$);
