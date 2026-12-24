(function(angular, $) {
  "use strict";

  angular.module('afGuiEditor').component('afGuiClause', {
    bindings: {
      fields: '<',
      fieldDefns: '<',
      clauses: '<',
      skip: '<',
      op: '@',
      label: '@',
      hideLabel: '@',
      placeholder: '<',
      deleteGroup: '&'
    },
    templateUrl: '~/afGuiEditor/afGuiClause.html',
    controller: function ($scope, $element) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin'),
        ctrl = this;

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
      };

      this.getField = function(expr) {
        return ctrl.fieldDefns[expr];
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

      this.getClauseType = (clause) => {
        if (this.conjunctions[clause[0]]) {
          return 'conjunction';
        }
        if (clause[0]?.startsWith('[:')) {
          return 'sel';
        }
        return 'field_comparison';
      };

      this.getSetSelClause = (clause) => ((value) => {
        if (value !== undefined) {
          // substitute tokens for v[] notation
          const tokens = new Set(value.match(/\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]/g));
          tokens?.forEach((token) => value = value.replaceAll(token, `(v['${token.slice(1, -1)}'] ?? '')`));

          // add outer brackets
          clause[0] = `[: ${value} :]`;

          // remove extraneous extra array values
          clause.splice(1);
        }

        // remove outer brackets when display
        value = clause[0].slice(3, -3);
        return value;
      });

    }
  });

})(angular, CRM.$);
