(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminCssRules', {
    bindings: {
      item: '<',
      default: '<',
      label: '@',
    },
    require: {
      crmSearchAdmin: '^crmSearchAdmin'
    },
    templateUrl: '~/crmSearchAdmin/displays/common/searchAdminCssRules.html',
    controller: function($scope, $element, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.getField = (fieldName) => {
        return searchMeta.getField(fieldName, this.crmSearchAdmin.savedSearch);
      };

      this.styles = Object.fromEntries(structuredClone(CRM.crmSearchAdmin.styles)
        .filter((style) => style.key !== 'default' && style.key !== 'secondary')
        .map((style) => ['bg-' + style.key, style.value]));
      this.styles.disabled = ts('Disabled');
      this.styles['font-bold'] = ts('Bold');
      this.styles['font-italic'] = ts('Italic');
      this.styles.strikethrough = ts('Strikethrough');

      this.getOptionKey = searchMeta.getOptionKey;

      this.fields = () => {
        let allFields = this.crmSearchAdmin.getAllFields(this.crmSearchAdmin.savedSearch, ':name', ['Field', 'Custom', 'Extra', 'Pseudo']);
        let selectFields = this.crmSearchAdmin.getSelectFields(this.crmSearchAdmin.savedSearch);
        // Use machine names not labels for option matching
        selectFields.forEach((field) => field.id = field.id.replace(':label', ':name'));
        return {
          results: selectFields.concat(allFields)
        };
      };

      this.$onInit = () => {
        $element.on('hidden.bs.dropdown', () => {
          $scope.$apply(() => {
            this.menuOpen = false;
          });
        });
      };

      this.onSelectField = (clause) => {
        if (clause[1]) {
          clause[2] = '=';
          clause.length = 3;
        } else {
          clause.length = 1;
        }
      };

      this.addClause = (style) => {
        const clause = [style];
        if (this.default && this.getField(this.default)) {
          clause.push(this.default, '=');
        }
        this.item.cssRules = this.item.cssRules || [];
        this.item.cssRules.push(clause);
      };

      this.showMore = () => {
        return !this.item.cssRules || !this.item.cssRules.length || this.item.cssRules.at(-1)[1];
      };

    }
  });

})(angular, CRM.$);
