(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminIcons', {
    bindings: {
      item: '<'
    },
    require: {
      crmSearchAdmin: '^crmSearchAdmin'
    },
    templateUrl: '~/crmSearchAdmin/displays/common/searchAdminIcons.html',
    controller: function($scope, $element, $timeout, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.getField = (fieldName) => {
        return searchMeta.getField(fieldName, this.crmSearchAdmin.savedSearch);
      };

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
          $timeout(() => {
            this.menuOpen = false;
          });
        });
        const allFields = this.crmSearchAdmin.getAllFields(this.crmSearchAdmin.savedSearch, ':icon');
        let entityLabel = searchMeta.getEntity(this.crmSearchAdmin.savedSearch.api_entity).title;
        // Gather all fields with an icon
        function getIconFields(iconFields, group, i) {
          if (group.children) {
            // Use singular title for main entity
            entityLabel = i ? group.text : entityLabel;
            group.children.forEach((field) => {
              if (field.id && field.id.endsWith('icon')) {
                field.text = entityLabel + ' - ' + field.text;
                iconFields.push(field);
              }
            });
          }
        }
        this.iconFields = [];
        allFields.forEach((group, i) => getIconFields(this.iconFields, group, i));
        this.iconFieldMap = Object.fromEntries(this.iconFields.map((field) => [field.id, field]));
      };

      this.onSelectField = (clause) => {
        if (clause[0]) {
          clause[1] = '=';
          clause.length = 2;
        } else {
          clause.length = 0;
        }
      };

      this.addIcon = (field) => {
        this.item.icons = this.item.icons || [];
        if (field) {
          this.item.icons.push({field: field, side: 'left'});
        }
        else {
          searchMeta.pickIcon().then((icon) => {
            if (icon) {
              this.item.icons.push({icon: icon, side: 'left', if: []});
            }
          });
        }
      };

      this.pickIcon = (index) => {
        const item = this.item.icons[index];
        searchMeta.pickIcon().then((icon) => {
          if (icon) {
            item.icon = icon;
            delete item.field;
            item.if = item.if || [];
          }
        });
      };

      this.setIconField = (field, index) => {
        const item = this.item.icons[index];
        delete item.icon;
        delete item.if;
        item.field = field;
      };

    }
  });

})(angular, CRM.$);
