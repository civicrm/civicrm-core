// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  angular.module('afGuiEditor').component('afGuiSearch', {
    templateUrl: '~/afGuiEditor/afGuiSearch.html',
    bindings: {
      display: '<'
    },
    require: {editor: '^^afGuiEditor'},
    controller: function ($scope, $timeout, afGui) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
      const ctrl = this;
      // Fields filtered by an expression which is edited as text
      let expressionFields = [];
      $scope.controls = {};
      $scope.fieldList = [];
      $scope.calcFieldList = [];
      $scope.calcFieldTitles = [];
      $scope.blockList = [];
      $scope.blockTitles = [];

      $scope.getField = afGui.getField;

      // Live results for the select2 of filter fields
      this.getFilterFields = function() {
        return afGui.getSearchDisplayFields(ctrl.display.settings, ctrl.fieldInUse);
      };

      this.buildPaletteLists = function() {
        const search = $scope.controls.fieldSearch ? $scope.controls.fieldSearch.toLowerCase() : null;
        buildCalcFieldList(search);
        buildFieldList(search);
        buildBlockList(search);
      };

      // Gets the name of the entity a field belongs to
      this.getFieldEntity = function(fieldName) {
        if (fieldName.indexOf('.') < 0) {
          return ctrl.display.settings['saved_search_id.api_entity'];
        }
        let alias = fieldName.split('.')[0],
          entity;
        (ctrl.display.settings['saved_search_id.api_params'].join || []).forEach((join) => {
          const joinInfo = join[0].split(' AS ');
          if (alias === joinInfo[1]) {
            entity = joinInfo[0];
          }
        });
        return entity || ctrl.display.settings['saved_search_id.api_entity'];
      };

      function fieldDefaults(field, prefix) {
        let name = prefix + field.name;
        // Use :name suffix if available (improves form portability), except for Boolean fields
        if (field.data_type !== 'Boolean' && field.options && Array.isArray(field.suffixes) && field.suffixes.includes('name')) {
          name += ':name';
        }
        const tag = {
          "#tag": "af-field",
          name: name
        };
        if (field.input_type === 'Select' || field.input_type === 'ChainSelect') {
          tag.defn = {input_attrs: {multiple: true}};
        } else if (field.input_type === 'Date') {
          tag.defn = {input_type: 'Select', search_range: true};
        } else if (field.options) {
          tag.defn = {input_type: 'Select', input_attrs: {multiple: true}};
        }
        return tag;
      }

      function buildCalcFieldList(search) {
        $scope.calcFieldList.length = 0;
        $scope.calcFieldTitles.length = 0;
        (structuredClone(ctrl.display.settings.calc_fields) || []).forEach((field) => {
          if (!search || field.label.toLowerCase().includes(search)) {
            $scope.calcFieldList.push(fieldDefaults(field, ''));
            $scope.calcFieldTitles.push(field.label);
          }
        });
      }

      function buildBlockList(search) {
        $scope.blockList.length = 0;
        $scope.blockTitles.length = 0;
        Object.entries(afGui.meta.blocks || {}).forEach(([directive, block]) => {
          if (!search ||
            directive.includes(search) ||
            block.name.toLowerCase().includes(search) ||
            block.title.toLowerCase().includes(search)
          ) {
            const item = {"#tag": directive};
            $scope.blockList.push(item);
            $scope.blockTitles.push(block.title);
          }
        });
      }

      function buildFieldList(search) {
        $scope.fieldList.length = 0;
        const entities = afGui.getSearchDisplayEntities(ctrl.display.settings);
        entities.forEach((entity) => {
          $scope.fieldList.push({
            entityType: entity.name,
            label: ts('%1 Fields', {1: entity.label}),
            fields: filterFields(entity.fields, entity.prefix)
          });
        });

        function filterFields(fields, prefix) {
          return Object.values(fields || {})
            .filter((field) => !search ||
              field.name.includes(search) ||
              field.label.toLowerCase().includes(search)
            )
            .map((field) => fieldDefaults(field, prefix));
        }
      }

      // This gets called from jquery-ui so we have to manually apply changes to scope
      $scope.buildPaletteLists = function() {
        $timeout(() => {
          $scope.$apply(() => {
            ctrl.buildPaletteLists();
          });
        });
      };

      // Checks if a field is on the form or set as a filter
      this.fieldInUse = function(fieldName) {
        if (ctrl.filters.some(filter => filter.name === fieldName) || expressionFields.includes(fieldName)) {
          return true;
        }
        return !!getElement(ctrl.display.fieldset['#children'], {'#tag': 'af-field', name: fieldName});
      };

      // Checks if fields in a block are already in use on the form.
      // Note that if a block contains no fields it can be used repeatedly, so this will always return false for those.
      $scope.blockInUse = function(block) {
        if (block['af-join']) {
          return !!getElement(ctrl.display.fieldset['#children'], {'af-join': block['af-join']});
        }
        const fieldsInBlock = afGui.findRecursive(afGui.meta.blocks[block['#tag']].layout, {'#tag': 'af-field'}).map((field) => field.name);
        return !!getElement(ctrl.display.fieldset['#children'], function(item) {
          return item['#tag'] === 'af-field' && fieldsInBlock.includes(item.name);
        });
      };

      // Return an item matching criteria
      // Recursively checks the form layout, including block directives
      function getElement(group, criteria, found) {
        if (!found) {
          found = {};
        }
        const match = (group || []).find(afGui.matches(criteria));
        if (match) {
          found.match = match;
          return match;
        }
        (group || []).forEach((item) => {
          if (found.match) {
            return;
          }
          if (afGui.isPlainObject(item)) {
            // Recurse through everything
            if (item['#children']) {
              getElement(item['#children'], criteria, found);
            }
            // Recurse into block directives
            else if (item['#tag'] && item['#tag'] in afGui.meta.blocks) {
              getElement(afGui.meta.blocks[item['#tag']].layout, criteria, found);
            }
          }
        });
        return found.match;
      }

      // Append a search filter
      this.addFilter = function(fieldName) {
        ctrl.filters.push({
          name: fieldName,
          value: fieldName,
          mode: 'routeParams'
        });
      };

      // Respond to changing a filter field name
      this.onChangeFilter = function(index) {
        const filter = ctrl.filters[index];
        // Clear filter
        if (!filter.name) {
          ctrl.filters.splice(index, 1);
        } else if (filter.mode === 'routeParams') {
          // Set default value for routeParams
          filter.value = filter.name;
        }
      };

      this.toggleStoreValues = function() {
        if (this.display.fieldset['store-values']) {
          delete this.display.fieldset['store-values'];
        } else {
          this.display.fieldset['store-values'] = '1';
        }
      };

      this.isList = Array.isArray;

      // Lists need a field with a multi-select; other objects have no widget
      function hasWidget(filter) {
        if (filter.value === null || typeof filter.value !== 'object') {
          return true;
        }
        const field = afGui.getField(ctrl.getFieldEntity(filter.name), filter.name);
        return Array.isArray(filter.value) && !!field && field.input_type !== 'Date' && field.data_type !== 'Boolean' &&
          !!(field.fk_entity || field.options);
      }

      // Update crm-search-display element filters
      function writeFilters() {
        const filterString = afGui.stringifyDisplayFilters(ctrl.filters);
        if (filterString) {
          ctrl.display.element.filters = filterString;
        } else {
          delete ctrl.display.element.filters;
        }
      }

      this.$onInit = function() {
        this.meta = afGui.meta;
        const filters = afGui.parseDisplayFilters(ctrl.display.element.filters);
        // An expression the editor cannot represent is edited as text
        this.hasFilterExpression = !filters || !filters.every(hasWidget);
        this.filters = this.hasFilterExpression ? [] : filters;
        if (this.hasFilterExpression) {
          $scope.$watch('$ctrl.display.element.filters', (expression) => {
            const result = afGui.readDisplayFilters(expression);
            expressionFields = result ? result.filters.map((filter) => filter.name) : [];
          });
        } else {
          $scope.$watch('$ctrl.filters', writeFilters, true);
        }
        // When a new block is saved, update the list
        $scope.$watchCollection('$ctrl.meta.blocks', function() {
          $scope.controls.fieldSearch = '';
          ctrl.buildPaletteLists();
        });
      };
    }
  });

})(angular, CRM.$);
