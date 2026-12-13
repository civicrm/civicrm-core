(function(angular, $) {
  "use strict";

  // Copies over any keys the target hasn't got, leaving the ones it has alone
  function applyDefaults(target, source) {
    Object.entries(source).forEach(([key, value]) => {
      if (target[key] === undefined) {
        target[key] = value;
      }
    });
  }

  // Trait shared by any search display controllers which allow sorting
  angular.module('crmSearchDisplay').factory('searchDisplayEditableTrait', function(crmApi4, crmStatus, $timeout) {

    // Trait properties get mixed into display controller using angular.extend()
    return {

      editing: false,

      onPostRun: [function(apiResults) {
        this.cancelEditing();
      }],

      startEditing: function(row, colIndex, $clickEvent) {
        if (this.editing === false && row.columns[colIndex].edit) {
          this.editValues = {};
          this.editing = row.key;
          row.columns.forEach((col, index) => {
            col.editing = (index === colIndex || (this.settings.editableRow && this.settings.editableRow.full));
            col.focused = index === colIndex;
            if (col.editing) {
              col.widthBeforeEdit = $clickEvent.target.offsetWidth;
            }
          });
        }
      },

      startCreating: function() {
        this.editing = -1;
        this.editValues = {};
      },

      // Several rows can share a key (e.g. a contact with two addresses): only the one whose columns are being edited counts
      isEditingRow: function(row) {
        return this.editing === row.key && row.columns.some((col) => col && col.editing);
      },

      cancelEditing: function(row) {
        this.editing = false;
        this.editValues = {};
        if (row && row.columns) {
          row.columns.forEach((col) => col.editing = false);
        }
      },

      saveEditing: function(row, colKey) {
        const ctrl = this;
        const apiParams = this.getApiParams(null);
        // Edit mode (with no row given it's create mode)
        if (row) {
          if (colKey) {
            const colIndex = this.settings.columns.findIndex(column => column.key === colKey);
            row.columns[colIndex].loading = true;
          } else {
            row.columns.forEach((col) => col.loading = true);
          }
          apiParams.rowKey = row.key;
          if (row.editIds) {
            apiParams.rowIds = row.editIds;
          }
        }
        apiParams.values = this.editValues;
        this.cancelEditing(row);

        crmStatus({}, crmApi4('SearchDisplay', 'inlineEdit', apiParams))
          .then(function(result) {
            ctrl.refreshAfterEditing(result, row ? row.key : null);
          });
      },

      refreshAfterEditing: function(result, rowKey) {
        // Create mode
        if (!rowKey && result.length) {
          this.results.push(result[0]);
          this.rowCount++;
          return;
        }
        const rowIndex = this.results.findIndex(result => result.key === rowKey);
        // If the api returned a refreshed row, replace the current row with it,
        // unless other rows share its key and may show the same edited values
        const isKeyShared = this.results.filter(result => result.key === rowKey).length > 1;
        if (result.length && rowIndex >= 0 && !isKeyShared) {
          const row = this.results[rowIndex];
          // Preserve hierarchical info like _descendents and _depth which isn't returned by the refresh
          applyDefaults(result[0].data, row.data);
          // Ensure cssClass gets updated
          delete (row.cssClass);
          // Preserve top-leel items like collapsed
          applyDefaults(result[0], row);
          // Delete and re-insert the row.
          this.results.splice(rowIndex, 1);
          // Wait a tick to force Angular to update the DOM.
          // This prevents the one-time bindings in `field.html` from getting "stuck" with the old values.
          $timeout(() => this.results.splice(rowIndex, 0, result[0]));
        }
        // Or it's possible that the update caused this row to no longer match filters, in which case do a full refresh
        else {
          this.rowCount = null;
          this.getResultsPronto();
          // Trigger all other displays in the same form to update.
          // This display won't update twice because of the debounce in getResultsPronto()
          this.$element.trigger('crmPopupFormSuccess');
        }
      }

    };
  });

})(angular, CRM.$);
