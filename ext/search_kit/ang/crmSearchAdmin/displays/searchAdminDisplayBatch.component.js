(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminDisplayBatch', {
    bindings: {
      display: '<',
      apiEntity: '<',
      apiParams: '<'
    },
    require: {
      parent: '^crmSearchAdminDisplay'
    },
    templateUrl: '~/crmSearchAdmin/displays/searchAdminDisplayBatch.html',
    controller: function($scope, searchMeta, crmUiHelp) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');
      const fieldSpecs = {};
      $scope.hs = crmUiHelp({file: 'CRM/Search/Help/Display'});

      // Guarded: the template calls this before settings.classes is necessarily set
      this.includes = (collection, item) => !!collection && collection.includes(item);

      // Add or remove an item from an array
      this.toggle = (collection, item) => {
        if (collection.includes(item)) {
          for (let pos = collection.indexOf(item); pos > -1; pos = collection.indexOf(item)) {
            collection.splice(pos, 1);
          }
        } else {
          collection.push(item);
        }
      };

      this.$onInit = () => {
        const isNew = !this.display.settings;
        if (isNew) {
          this.display.settings = {
            classes: ['table', 'table-striped', 'table-bordered', 'crm-sticky-header'],
            limit: CRM.crmSearchAdmin.defaultPagerSize,
            pager: {hide_single: true}
          };
        }
        this.parent.initColumns({label: true});
        if (isNew) {
          this.toggleTally();
        }
      };

      this.hasDefault = (col) => {
        return 'default' in col;
      };

      this.toggleDefault = (col) => {
        if ('default' in col) {
          delete col.default;
        } else {
          col.default = null;
        }
      };

      this.toggleTally = () => {
        if (this.display.settings.tally) {
          delete this.display.settings.tally;
          this.display.settings.columns.forEach((col) => delete col.tally);
        } else {
          this.display.settings.tally = {};
          this.display.settings.columns.forEach((col) => {
            if (col.key) {
              const arg = searchMeta.parseExpr(col.key, {api_entity: this.apiEntity, api_params: this.apiParams}).args[0];
              if (!arg || !arg.field || arg.field.fk_entity || arg.field.options) {
                return;
              }
              if (arg.field.data_type === 'Integer' || arg.field.data_type === 'Float' || arg.field.data_type === 'Money') {
                col.tally = {fn: 'SUM'};
              }
              if (arg.field.data_type === 'Boolean') {
                col.tally = {fn: 'COUNT'};
              }
            }
          });
        }
      };

      this.getField = (key) => {
        if (key in fieldSpecs) {
          return fieldSpecs[key];
        }
        return (fieldSpecs[key] = searchMeta.getField(key, {api_entity: this.apiEntity, api_params: this.apiParams}));
      };

      this.onChangeTallyFn = (col) => {
        if (col.tally.fn !== 'SUM') {
          delete col.tally.target;
        }
      };

    }
  });

})(angular, CRM.$);
