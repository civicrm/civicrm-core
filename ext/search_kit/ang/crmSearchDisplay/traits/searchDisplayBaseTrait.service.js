(function(angular, $) {
  "use strict";

  // Trait provides base methods and properties common to all search display types
  angular.module('crmSearchDisplay').factory('searchDisplayBaseTrait', function($q, $timeout, $interval, $sce, crmApi4, crmStatus) {

    // Return a base trait shared by all search display controllers
    // Gets mixed in using angular.extend()
    return {
      page: 1,
      rowCount: null,
      requiredFiltersMissing: [],
      // Arrays may contain callback functions for various events
      onInitialize: [],
      onChangeFilters: [],
      onPreRun: [],
      onPostRun: [],
      _runCount: 0,
      isArray: Array.isArray,

      // Called by the controller's $onInit function
      initializeDisplay: function($scope, $element) {
        const ctrl = this;
        this.$element = $element;
        this.limit = this.settings.limit;
        this.sort = Array.isArray(this.settings.sort) ? structuredClone(this.settings.sort) : [];
        // Used to make dom ids unique, and as a seed for ORDER BY RAND() to stabilize random results
        this.uniqueId = Math.floor(Math.random() * 10e10);
        this.placeholders = [];
        const placeholderCount = 'placeholder' in this.settings ? this.settings.placeholder : 5;
        for (let p=0; p < placeholderCount; ++p) {
          this.placeholders.push({});
        }
        const isSubsearch = $element.closest('.crm-search-col-type-subsearch').length > 0;

        // Add keys used by crmSearchDisplayTable.toggleColumns
        const setColumnDefaults = (col) => {
          col.enabled = true;
          col.fetched = true;
        };

        // Useful for custom include columns; used by afAdmin/afListPlacementColumn.html
        $scope.crmUrl = CRM.url;

        // This will ony be true if running the search outside of an Afform.
        // Within an Afform, default columns will be set by AfformSearchMetadataInjector.
        if (this.settings.columnMode === 'auto' && (!this.settings.columns || !this.settings.columns.length)) {
          // start with no columns in case we run before
          // we've fetched the right ones
          this.columns = [];
          crmApi4('SearchDisplay', 'getDefault', {
            savedSearch: this.search,
            select: ['settings'],
          })
          .then((result) => this.columns = result[0].settings.columns)
          .then(() => this.columns.forEach(setColumnDefaults))
          .catch((error) => CRM.alert(ts('Error loading search columns')));
        }
        else {
          // Break reference so original settings are preserved
          this.columns = structuredClone(this.settings.columns);
          this.columns.forEach(setColumnDefaults);
        }

        ctrl.onInitialize.forEach(callback => callback.call(ctrl, $scope, $element));

        // Leading edge only: run the initial search immediately but prevent subsequent launches within 300ms
        this.getResultsPronto = CRM.utils.debounce(() => {
          this.getResultsSoon.cancel();
          this.runSearch();
        }, 300, {leading: true, trailing: false});
        // Trailing edge: schedule a search if nothing else happens for 600ms, useful for auto-searching on typing
        this.getResultsSoon = CRM.utils.debounce(() => {
          $scope.$apply(() => this.runSearch());
        }, 600);

        // Update totalCount variable if used.
        // Integrations can pass in `total-count="somevar" to keep track of the number of results returned
        // FIXME: Additional hack to directly update tabHeader for contact summary tab. It would be better to
        // decouple the contactTab code into a separate directive that checks totalCount.
        let contactTab = $element.closest('.crm-contact-page .ui-tabs-panel').attr('id');
        // Only the first display in a tab gets to control the count, and only if counts are not disabled
        if (contactTab && (!$element.is($('#' + contactTab + ' [search][display]').first()) || CRM.tabHeader?.hasCount?.(contactTab.replace('contact-', '#tab_')) === false)) {
          contactTab = null;
        }
        let hasCounter = !isSubsearch && (contactTab || ctrl.hasOwnProperty('totalCount'));
        if (hasCounter) {
          $scope.$watch('$ctrl.rowCount', function(rowCount) {
            // Update totalCount only if no user filters are set
            if (typeof rowCount === 'number' && angular.equals({}, ctrl.getAfformFilters())) {
              setTotalCount(rowCount);
            }
          });
        }

        function setTotalCount(rowCount) {
          if (ctrl.hasOwnProperty('totalCount')) {
            ctrl.totalCount = rowCount;
          }
          if (contactTab) {
            CRM.tabHeader.updateCount(contactTab.replace('contact-', '#tab_'), rowCount);
          }
        }

        // Popup forms in this display or surrounding Afform trigger a refresh
        const $closestForm = $element.closest('form');
        const onFormSuccess = () => {
          ctrl.rowCount = null;
          ctrl.getResultsPronto();
        };
        if (!isSubsearch) {
          $closestForm.on('crmPopupFormSuccess crmFormSuccess', onFormSuccess);
        }

        // When filters are changed, trigger callbacks and refresh search (if there's no search button)
        function onChangeFilters(newVal, oldVal) {
          if (newVal === oldVal) {
            return;
          }
          ctrl.page = 1;
          ctrl.rowCount = null;
          ctrl.onChangeFilters.forEach(callback => callback.call(ctrl));
          if (!ctrl.settings.button) {
            ctrl.getResultsSoon();
          }
        }

        function onChangePageSize() {
          ctrl.page = 1;
          // Only refresh if search has already been run
          if (ctrl.results) {
            ctrl.getResultsSoon();
          }
        }

        // Process toolbar after run
        if (this.settings.toolbar) {
          this.onPostRun.push(function (apiResults) {
            if (apiResults.run.toolbar) {
              ctrl.toolbar = apiResults.run.toolbar;
              // If there are no results on initial load, open an "autoOpen" toolbar link
              ctrl.toolbar.forEach((link) => {
                if (link.autoOpen && ctrl._runCount === 1 && !ctrl.results.length) {
                  CRM.loadForm(link.url)
                    .on('crmFormSuccess', (e, data) => {
                      ctrl.rowCount = null;
                      ctrl.getResultsPronto();
                    });
                }
              });
            }
          });
        }

        if (this.afFieldset) {
          // Add filter title to Afform
          this.onPostRun.push((apiResults) => {
            if (apiResults.run.labels && apiResults.run.labels.length && $scope.$parent.addTitle) {
              $scope.$parent.addTitle(apiResults.run.labels.join(' '));
              this.addedTitle = true;
            }
            else if (this.addedTitle) {
              $scope.$parent.addTitle('');
              this.addedTitle = false;
            }
          });
        }

        // Trigger an event when the searchDisplay has completely (re-)loaded
        this.onPostRun.push(() => $element[0].dispatchEvent(new Event('load')));

        // Set up watches to refresh search results on subsequent filter or limit changes.
        function setUpWatches() {
          if (ctrl.afFieldset && !isSubsearch) {
            $scope.$watch(ctrl.afFieldset.getFilterValues, onChangeFilters, true);
          }
          if (ctrl.settings.pager && ctrl.settings.pager.expose_limit) {
            $scope.$watch('$ctrl.limit', onChangePageSize);
          }
          $scope.$watch('$ctrl.filters', onChangeFilters, true);
        }

        let destroyed = false;
        function startDisplay() {
          const readyPromise = (ctrl.afFieldset && !isSubsearch) ? ctrl.afFieldset.whenReady() : $q.resolve();
          readyPromise.then(() => {
            if (destroyed) {
              return;
            }
            setUpWatches();
            if (!ctrl.settings.button) {
              ctrl.getResultsPronto();
            }
          });
        }

        // Before testing visibility, ensure the search display tag has a layout box.
        // Because `<crm-search-display-x>` is an unknown tag to browsers, some of them,
        // e.g. Safari, do not assign it a layout box, making visibility indeterminate.
        $element.css('display', 'block');

        // If the search display is visible, go ahead & run it
        let checkVisibility;
        if ($element.is(':visible')) {
          startDisplay();
        }
        // Wait until display is visible
        else {
          checkVisibility = $interval(() => {
            if ($element.is(':visible')) {
              $interval.cancel(checkVisibility);
              startDisplay();
            }
          }, 250);
        }

        // Manually fetch total count if:
        // - there is a counter (e.g. a contact summary tab)
        // - and the search is hidden or not set to auto-run
        // - or afform filters are present which would interfere with an accurate total
        // (wait a brief timeout to allow more important things to happen first)
        $timeout(() => {
          if (hasCounter && (!(this.loading || this.results) || !angular.equals({}, this.getAfformFilters()))) {
            const params = this.getApiParams('row_count');
            // Exclude afform filters
            params.filters = this.filters;
            crmApi4('SearchDisplay', 'run', params)
              .then((result) => setTotalCount(result.count));
          }
        }, 900);

        // Clean up the form handler, visibility poller and pending debounced
        // searches, which are not released by the $scope itself
        $scope.$on('$destroy', () => {
          destroyed = true;
          if (!isSubsearch) {
            $closestForm.off('crmPopupFormSuccess crmFormSuccess', onFormSuccess);
          }
          if (checkVisibility) {
            $interval.cancel(checkVisibility);
          }
          this.getResultsPronto.cancel();
          this.getResultsSoon.cancel();
          // Drop this display's filter labels from the Afform title (e.g. when an ng-if removes it)
          if (this.addedTitle) {
            $scope.$parent.addTitle('');
          }
        });
      },

      hasExtraFirstColumn: function() {
        return this.settings.actions || this.settings.draggable || this.settings.collapsible || this.settings.editableRow || (this.settings.tally && this.settings.tally.label);
      },

      getFilters: function() {
        return Object.assign({}, this.getAfformFilters(), this.filters);
      },

      getAfformFilters: function() {
        return this.afFieldset ? this.afFieldset.getFilterValues() : {};
      },

      // Splits an already-sorted flat result set into section groups wherever `groupField`'s
      // value changes between consecutive rows, returning an array of {value, rows} groups.
      // This is a client-side grouping, not a real SQL GROUP BY - it depends entirely on
      // the display's sort setting already ordering rows by groupField first. Used by any
      // display type that supports `settings.section_group_by`.
      groupRows: function(results, groupField) {
        const groups = [];
        let current = null;
        results.forEach(function(row) {
          const value = row.data[groupField];
          if (!current || current.value !== value) {
            current = {value: value, rows: []};
            groups.push(current);
          }
          current.rows.push(row);
        });
        return groups;
      },

      // Client-side mirror of the server's required-filter checks (AbstractRunAction::applyFilters),
      // used to disable the Search button & choose the empty-state message before a request is even sent.
      // The server remains authoritative; this is UX-only.
      hasMissingRequiredFilters: function() {
        const filters = this.getFilters();
        const isMissing = (val) => val === '' || val === null || val === undefined || (Array.isArray(val) && !val.length);
        if ((this.settings.requiredFilters || []).some((key) => isMissing(filters[key]))) {
          return true;
        }
        const fieldMeta = this.afFieldset?.getFieldMeta() ?? {};
        return Object.keys(fieldMeta).some((key) => {
          const minLength = fieldMeta[key]?.input_attrs?.minlength;
          if (!minLength) {
            return false;
          }
          const val = filters[key];
          return typeof val !== 'string' || val.length < minLength;
        });
      },

      // Message shown in place of results while `hasMissingRequiredFilters()` is true.
      // Reports the largest unmet minlength if that's the reason, else a generic prompt.
      getMissingFiltersMessage: function() {
        const filters = this.getFilters();
        const fieldMeta = this.afFieldset?.getFieldMeta() ?? {};
        let neededLength = 0;
        Object.keys(fieldMeta).forEach((key) => {
          const minLength = fieldMeta[key]?.input_attrs?.minlength;
          const val = filters[key];
          if (minLength && (typeof val !== 'string' || val.length < minLength)) {
            neededLength = Math.max(neededLength, minLength);
          }
        });
        return neededLength ?
          ts('Enter at least %1 characters to search.', {1: neededLength}) :
          ts('Enter a value to search.');
      },

      // WARNING: Only to be used with trusted/sanitized markup.
      // This is safe to use on html columns because `AbstractRunAction::formatColumn` already runs it through `CRM_Utils_String::purifyHTML()`.
      getRawHtml(html) {
        return $sce.trustAsHtml(html);
      },

      // Name of the Afform this display is embedded in, which lets SearchDisplay.run
      // apply the form's filters and permissions (including its secret-link token).
      // A display placed directly in a submission form has no afFieldset, so fall back to the afForm.
      getAfformName() {
        return this.afFieldset?.getFormName() ?? this.$element?.controller('afForm')?.getFormMeta().name ?? null;
      },

      getAfformFacets() {
        const facetFields = this.afFieldset?.getFacets();
        return (facetFields && facetFields.length) ? facetFields : null;
      },

      // Generate params for the SearchDisplay.run api
      getApiParams: function(mode) {
        const apiParams = {
          return: arguments.length ? mode : 'page:' + this.page,
          savedSearch: this.search,
          display: this.display,
          sort: this.sort,
          limit: this.limit,
          seed: this.uniqueId,
          filters: this.getFilters(),
          afform: this.getAfformName()
        };
        // Add toggleColumns if any columns are disabled
        const toggleColumns = this.columns.map((col, index) => col.enabled ? index : -1).filter((i) => i >= 0);
        if (toggleColumns.length < this.columns.length) {
          apiParams.toggleColumns = toggleColumns;
        }
        return apiParams;
      },

      onClickSearchButton: function() {
        this.rowCount = null;
        this.page = 1;
        // Clear selected rows
        this.selectNone?.();
        this.getResultsPronto();
      },

      // Call SearchDisplay.run and update ctrl.results and ctrl.rowCount
      runSearch: function(apiCalls, statusParams, editedRow) {
        const requestId = ++this._runCount;
        const apiParams = this.getApiParams();
        if (!statusParams) {
          this.loading = true;
        }
        apiCalls = apiCalls || {};
        apiCalls.run = ['SearchDisplay', 'run', apiParams];
        // Run all preRun callbacks
        this.onPreRun.forEach(callback => callback.call(this, apiCalls));

        // if there are facets clear existing counts - show blur
        this.afFieldset?.setFacetCounts(null);

        const apiRequest = crmApi4(apiCalls);
        apiRequest.then((apiResults) => {
          if (requestId < this._runCount) {
            return; // Another request started after this one
          }
          this.results = apiResults.run;
          this.loading = false;
          this.serverError = null;
          this.requiredFiltersMissing = apiResults.run.requiredFiltersMissing || [];
          // Update rowCount if running for the first time or during an update op
          if (!this.rowCount || editedRow) {
            // No need to fetch count if on page 1 and result count is under the limit
            if (!this.limit || (this.results.length < this.limit && this.page === 1)) {
              this.rowCount = this.results.length;
            }
            else if (this.settings.pager || this.settings.headerCount) {
              const params = this.getApiParams('row_count');
              crmApi4('SearchDisplay', 'run', params).then((result) => {
                if (requestId < this._runCount || !angular.equals(params.filters, this.getFilters())) {
                  return; // Another request started, or the filters changed, after this one
                }

                this.rowCount = result.count;
              });
            }
          }
          // Add any facet filter counts
          if (this.getAfformFacets()) {
            // If there are 0 rows and no afform filters, all facet counts are 0
            if (this.rowCount === 0 && angular.equals({}, this.getAfformFilters())) {
              this.afFieldset.setFacetCounts({});
            }
            else {
              const params = this.getApiParams('facet_counts');
              crmApi4('SearchDisplay', 'run', params)
                .then((result) => {
                  if (requestId < this._runCount || !angular.equals(params.filters, this.getFilters())) {
                    return; // Another request started, or the filters changed, after this one
                  }
                  this.afFieldset.setFacetCounts(result);
                })
                .catch(() => {
                  if (requestId < this._runCount) {
                    return; // not a problem if a superceded request fails
                  }
                  CRM.alert(ts('Error loading option counts'), null, 'warning');
                  this.afFieldset.setFacetCounts('?');
                });
            }
          }
          // Run all postRun callbacks on success
          this.onPostRun.forEach(callback => callback.call(this, apiResults, 'success', editedRow));
        }, (error) => {
          if (requestId < this._runCount) {
            return; // Another request started after this one
          }
          this.results = [];
          this.rowCount = null;
          this.loading = false;
          this.requiredFiltersMissing = [];
          this.afFieldset?.setFacetCounts('?');
          // Show error message if e.g. query timed out
          this.serverError = error?.run?.error_message ?? ts('Connection error');
          // Run all postRun callbacks on error
          this.onPostRun.forEach(callback => callback.call(this, error, 'error', editedRow));
        });
        if (statusParams) {
          crmStatus(statusParams, apiRequest);
        }
        return apiRequest;
      },

      getFieldClass: function(colIndex, colData) {
        return (colData.cssClass || '') + ' crm-search-col-type-' + this.columns[colIndex].type + (this.columns[colIndex].break ? '' : ' crm-inline-block');
      },

      // Returns an inline style string for a colored badge, using CRM.utils.colorContrast
      // to pick readable text color. Used by colType/field.html for the `colors` column option.
      getColorStyle: function(color) {
        return color ? 'background-color: ' + color + '; color: ' + CRM.utils.colorContrast(color) + ';' : '';
      },

      getFieldTemplate: function(colIndex, colData) {
        let colType = this.columns[colIndex].type;
        if (colType === 'include') {
          // Throw exception if path doesn't start with '~/'
          if (/^~\/.+/.test(this.columns[colIndex].path) === false) {
            throw 'Invalid path for include column: "' + this.columns[colIndex].path + '"';
          }
          return this.columns[colIndex].path;
        }
        if (colType === 'field') {
          if (colData.edit) {
            colType = 'editable';
          } else if (colData.links) {
            colType = 'link';
          }
        }
        return '~/crmSearchDisplay/colType/' + colType + '.html';
      },

      getSearchDisplayKey: function() {
        // note: if using the default search then this.display may be empty
        return this.display ? `${this.search}.${this.display}` : this.search;
      },

      onToggleDisclosure: function(col, event) {
        col.hasBeenOpened = true;
        const detailsElement = event.target.closest('details.crm-search-display-subsearch-dropdown');
        // If we are opening a dropdown, close any others in the same search display
        if (detailsElement && !detailsElement.open) {
          this.$element[0]
            .querySelectorAll('details.crm-search-display-subsearch-dropdown[open]')
            .forEach((details) => details.open = false);
        }
      }

    };
  });

})(angular, CRM.$);
