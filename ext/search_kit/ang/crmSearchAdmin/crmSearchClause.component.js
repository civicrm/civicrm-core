(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchClause', {
    bindings: {
      fields: '<',
      clauses: '<',
      aliases: '<?',
      format: '@',
      op: '@',
      allowFunctions: '<',
      skip: '<',
      label: '@',
      help: '@',
      hideLabel: '@',
      placeholder: '<',
      deleteGroup: '&',
      savedSearch: '<?'
    },
    templateUrl: '~/crmSearchAdmin/crmSearchClause.html',
    controller: function ($scope, $element, searchMeta, crmUiHelp) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit'),
        ctrl = this,
        functionCache = {},
        optionIds = {},
        meta = {};
      this.conjunctions = {AND: ts('And'), OR: ts('Or'), NOT: ts('Not')};
      this.sortOptions = {
        axis: 'y',
        connectWith: '.api4-clause-group-sortable',
        containment: $element.closest('.api4-clause-fieldset'),
        over: onSortOver,
        start: onSort,
        stop: onSort
      };

      this.$onInit = function() {
        ctrl.hasParent = !!$element.attr('delete-group');
        $scope.hs = crmUiHelp({file: 'CRM/Search/Help/Compose'});
      };

      // Gets the first arg of type "field"
      function getFirstArgFromExpr(expr) {
        if (!(expr in meta)) {
          const args = searchMeta.parseExpr(expr, ctrl.savedSearch).args;
          meta[expr] = args.find((arg) => arg.type === 'field');
        }
        return meta[expr] || {};
      }

      this.getField = function(expr) {
        return getFirstArgFromExpr(expr).field;
      };

      this.getFieldOrFunction = function(expr) {
        // Search select clause for this alias (used for HAVING expressions which only include the alias)
        if (this.aliases) {
          let fullExpr = this.aliases.find(item => item.endsWith(' AS ' + expr));
          expr = fullExpr || expr;
        }
        if (expr in functionCache) {
          return functionCache[expr];
        }
        if (ctrl.hasFunction(expr)) {
          // This function has to return a reference to avoid angering angular
          // But we also can't alter the global `fn` variables returned by `parseExpr()`
          // So make a copy of the object and stash it locally to return by ref
          let parsed = structuredClone(searchMeta.parseExpr(expr, ctrl.savedSearch));
          // Pass-thru data_type of expression if fn doesn't have a data_type
          parsed.fn.data_type = parsed.fn.data_type || parsed.data_type;
          return (functionCache[expr] = parsed.fn);
        }
        return ctrl.getField(expr);
      };

      this.getOptionKey = function(expr) {
        const arg = getFirstArgFromExpr(expr);
        return arg.suffix ? arg.suffix.slice(1) : 'id';
      };

      this.hasFunction = function(expr) {
        return expr.indexOf('(') > -1;
      };

      // Option id for a stored field: `groups` and `groups:label` match the option `groups:name`.
      // The stored clause keeps its form until the user picks another field.
      const getOptionId = (expr) => {
        if (!(expr in optionIds)) {
          const data = typeof this.fields === 'function' ? this.fields() : this.fields;
          const ids = (data?.results || data || []).flatMap((item) => item.children ? item.children.map((child) => child.id) : [item.id]);
          const baseName = expr.split(':')[0];
          optionIds[expr] = ids.includes(expr) ? expr : (ids.find((id) => id.split(':')[0] === baseName) || expr);
        }
        return optionIds[expr];
      };

      this.getSetClauseField = (clause) => (...value) => {
        if (value.length) {
          clause[0] = value[0];
        }
        return getOptionId(clause[0]);
      };

      this.areFunctionsAllowed = function(expr) {
        return this.allowFunctions && ctrl.getField(expr).type !== 'Filter';
      };

      this.addGroup = function(op) {
        ctrl.clauses.push([op, []]);
      };

      function onSort(event, ui) {
        $($element).closest('.api4-clause-fieldset').toggleClass('api4-sorting', event.type === 'sortstart');
        $('.api4-input.form-inline').css('margin-left', '');
      }

      // Indent clause while dragging between nested groups
      function onSortOver(event, ui) {
        let offset = 0;
        if (ui.sender) {
          offset = $(ui.placeholder).offset().left - $(ui.sender).offset().left;
        }
        $('.api4-input.form-inline.ui-sortable-helper').css('margin-left', '' + offset + 'px');
      }

      this.addClause = function(value) {
        if (value) {
          ctrl.clauses.push([value, '=', '']);
        }
      };

      this.deleteRow = function(index) {
        ctrl.clauses.splice(index, 1);
      };

      // Remove empty values
      this.changeClauseField = function(clause, index) {
        if (clause[0] === '') {
          ctrl.deleteRow(index);
        }
      };

    }
  });

})(angular, CRM.$);
