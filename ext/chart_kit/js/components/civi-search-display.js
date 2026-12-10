(function (api4, $) {

  CRM.components = CRM.components || {};
  // Shared across display instances so ORDER BY RAND() stays stable and cacheable across paging/sorting
  const randomSeed = Math.floor(Math.random() * 10e10);

  CRM.components.civi_search_display = class CiviSearchDisplay extends HTMLElement {

    /* jshint ignore:start */
    static observedAttributes = ['filters'];
    // Whether the row count is reported to a contact summary tab or `onTotalCount`
    static reportsRowCount = true;
    /* jshint ignore:end */

    constructor() {
      super();
      this.page = 1;
      this.rowCount = null;
      // Arrays may contain callback functions for various events
      this.onInitialize = [];
      this.onChangeFilters = [];
      this.onPreRun = [];
      this.onPostRun = [];
      this.onTotalCount = [];
      this._runCount = 0;
      // Bound once: the listener runs on afFieldset, so a bare
      // _onChangeFilters loses `this`, and .bind() breaks removal.
      this._onChangeFiltersListener = () => this._onChangeFilters();
    }

    connectedCallback() {
      this.initializeDisplay();
    }

    disconnectedCallback() {
      // Must match the element, handler and capture flag used in initializeDisplay.
      if (this.afFieldset) {
        this.afFieldset.removeEventListener('crmFormChangeFilters', this._onChangeFiltersListener, true);
      }
      clearTimeout(this._countTimer);
      this._countAbortController?.abort();
      this._runAbortController?.abort();
      this._postRunAbortController?.abort();
    }

    get isSubsearch() {
      return Boolean(this.closest('.crm-search-col-type-subsearch'));
    }

    get formContainer() {
      return this.closest('form');
    }

    get afFieldset() {
      return this.closest('[af-fieldset]');
    }

    get afFieldsetCtrl() {
      return this.afFieldset ? angular.element(this.afFieldset).controller('afFieldset') : null;
    }

    attributeChangedCallback(name, oldValue, newValue) {
      if (name === 'filters') {
        this._onChangeFilters();
      }
    }

    get apiEntity() {
      return this.getAttribute('api-entity');
    }

    get search() {
      return this.getJsonAttribute('search');
    }

    getJsonAttribute(attributeName, defaultValue = {}) {
      const value = this.getAttribute(attributeName);
      if (!value || value === '') {
        return defaultValue;
      }
      // catch runs before the angular digest
      if (value === `{{ $ctrl.${attributeName} }}`) {
        return defaultValue;
      }
      if (!value.includes('{')) {
        return value;
      }
      return JSON.parse(value);
    }

    get display() {
      return this.getJsonAttribute('display');
    }

    get apiParams() {
      return JSON.parse(this.getAttribute('api-params'));
    }

    get settings() {
      return this.getJsonAttribute('settings');
    }

    get filters() {
      return this.getJsonAttribute('filters');
    }

    getResultsPronto() {
      if (this.justRun) {
        // if just run, dont run again
        return;
      }
      this.runSearch();
      this.justRun = true;
      setTimeout(() => this.justRun = false, 300);
    }

    getResultsSoon() {
      clearTimeout(this.nextRun);
      // Angular keeps a detached copy of a compiled template, whose attribute changes schedule runs too
      this.nextRun = setTimeout(() => this.isConnected && this.runSearch(), 600);
    }

    // common functionality for the controller's $onInit function
    // TODO: move to connectedCallback and use super
    initializeDisplay() {
      this.limit = this.settings.limit;
      this.sort = this.settings.sort ? structuredClone(this.settings.sort) : [];
      this.uniqueId = Math.floor(Math.random() * 10e10);
      this.placeholders = [];
      const placeholderCount = 'placeholder' in this.settings ? this.settings.placeholder : 5;
      for (let p=0; p < placeholderCount; ++p) {
        this.placeholders.push({});
      }

      // Report the number of results if used.
      // Integrations can push a callback to `onTotalCount` to keep track of the number of results returned
      // FIXME: Additional hack to directly update tabHeader for contact summary tab. It would be better to
      // decouple the contactTab code into a separate directive that uses onTotalCount.
      const isSubsearch = this.isSubsearch;
      const tabPanel = this.closest('.crm-contact-page .ui-tabs-panel');
      const firstDisplay = tabPanel ? tabPanel.querySelector('[search][display]') : null;
      // Only the first display in a tab gets to control the count; its Angular wrapper element counts as this display
      const contactTab = firstDisplay && (firstDisplay === this || firstDisplay === this.parentElement) && (CRM.tabHeader?.hasCount?.(tabPanel.id.replace('contact-', '#tab_')) !== false) ? tabPanel.id : null;
      // Callbacks are added after the element connects, so this is checked when a count is due
      const hasCounter = () => !isSubsearch && this.constructor.reportsRowCount && (contactTab || this.onTotalCount.length);

      const setTotalCount = (rowCount) => {
        this.onTotalCount.forEach((callback) => callback(rowCount));
        if (contactTab) {
          CRM.tabHeader.updateCount(contactTab.replace('contact-', '#tab_'), rowCount);
        }
      };

      this.onPostRun.push((apiResults, status) => {
        // Update totalCount only if no user filters are set
        if (status === 'success' && hasCounter() && typeof this.rowCount === 'number' && !this.hasAfformFilters()) {
          setTotalCount(this.rowCount);
        }
      });


      // Popup forms in this display or surrounding Afform trigger a refresh
      $(this).closest('form').on('crmPopupFormSuccess crmFormSuccess', () => {
        this.rowCount = null;
        this.getResultsPronto();
      });


      // Process toolbar after run
      if (this.settings.toolbar) {
        this.onPostRun.push((apiResults) => {
          if (apiResults.run.toolbar) {
            this.toolbar = apiResults.run.toolbar;
            // If there are no results on initial load, open an "autoOpen" toolbar link
            this.toolbar.forEach((link) => {
              if (link.autoOpen && this._runCount === 1 && !this.results.length) {
                CRM.loadForm(link.url)
                  .on('crmFormSuccess', (e, data) => {
                    this.rowCount = null;
                    this.getResultsPronto();
                  });
              }
            });
          }
        });
      }

      // Trigger an event when the searchDisplay has completely (re-)loaded
      this.onPostRun.push(() => this.dispatchEvent(new Event('load')));

      // NOTE: @see searchDisplayBaseTrait setUpWatches
      // here we reimplement with events

      // When filters are changed, trigger callbacks and refresh search (if there's no search button)
      if (this.afFieldset) {
        this.afFieldset.addEventListener('crmFormChangeFilters', this._onChangeFiltersListener, true);
      }

      // TODO: implement pager reload? this could be moved to a trait - not relevant for some displays
      // const onChangePageSize = () => {
      //   this.page = 1;
      //   // Only refresh if search has already been run
      //   if (this.results) {
      //     this.getResultsSoon();
      //   }
      // }

      // // If the search display is visible, go ahead & run it
      // if ($element.is(':visible')) {
      //   setUpWatches();
      // }
      // // Wait until display is visible
      // else {
      //   let checkVisibility = $interval(() => {
      //     if ($element.is(':visible')) {
      //       $interval.cancel(checkVisibility);
      //       setUpWatches();
      //     }
      //   }, 250);
      // }

      // Manually fetch total count if:
      // - there is a counter (e.g. a contact summary tab)
      // - and the search is hidden or not set to auto-run
      // - or afform filters are present which would interfere with an accurate total
      // (scheduled after connect so `onTotalCount` callbacks registered immediately after connect are seen)
      this._countAbortController = new window.AbortController();
      this._countTimer = setTimeout(() => {
        if (hasCounter() && (!(this.loading || this.results) || this.hasAfformFilters())) {
          const params = this.getApiParams('row_count');
          // Exclude afform filters
          params.filters = this.filters;
          api4('SearchDisplay', 'run', params, {priority: -10, cache: true, signal: this._countAbortController.signal}).then(
            (result) => {
              if (!this.hasAfformFilters()) {
                this.rowCount = result.count;
              }
              setTotalCount(result.count);
            },
            () => {}
          );
        }
      }, 0);
      // Without afform filters, running the search gives the total count so a separate request isn't needed.
      this.onPreRun.push(() => {
        if (!this.hasAfformFilters()) {
          clearTimeout(this._countTimer);
          this._countAbortController.abort();
        }
      });
    }

    _onChangeFilters() {
      this._postRunAbortController?.abort();
      clearTimeout(this.filterChangeTimeout);

      this.filterChangeTimeout = setTimeout(() => {
        this.page = 1;
        this.rowCount = null;
        this.onChangeFilters.forEach((callback) => callback());
        if (!this.settings.button) {
          this.getResultsSoon();
        }
      }, 1000);
    }

    hasExtraFirstColumn() {
      return this.settings.actions || this.settings.draggable || this.settings.collapsible || this.settings.editableRow || (this.settings.tally && this.settings.tally.label);
    }

    getFilters() {
      return Object.assign({}, this.getAfformFilters(), this.filters);
    }

    getAfformFilters() {
      return this.afFieldsetCtrl ? this.afFieldsetCtrl.getFilterValues() : {};
    }

    // ngModel sets invalid input to undefined, which applies no filter
    hasAfformFilters() {
      return Object.values(this.getAfformFilters()).some((value) => value !== undefined);
    }

    // Name of the Afform this display is embedded in, which lets SearchDisplay.run
    // apply the form's filters and permissions (including its secret-link token).
    // A display placed directly in a submission form has no afFieldset, so fall back to the afForm.
    getAfformName() {
      return this.afFieldsetCtrl?.getFormName() ?? angular.element(this).controller('afForm')?.getFormMeta().name ?? null;
    }

    // Generate params for the SearchDisplay.run api
    getApiParams(mode) {
      return {
        return: arguments.length ? mode : 'page:' + this.page,
        savedSearch: this.search,
        display: this.display,
        sort: this.sort,
        limit: this.limit,
        seed: randomSeed,
        filters: this.getFilters(),
        afform: this.getAfformName()
      };
    }

    onClickSearchButton() {
      // The user explicitly asked for results, so fetch fresh data rather than serving it from cache
      CRM.api4Manager.clearCache();
      this.rowCount = null;
      this.page = 1;
      this.getResultsPronto();
    }

    // Call SearchDisplay.run and update this.results and this.rowCount
    runSearch(apiCalls, statusParams, editedRow) {
      // TODO: unwind use of ctrl
      const ctrl = this;
      const requestId = ++this._runCount;
      const apiParams = this.getApiParams();
      if (!statusParams) {
        this.loading = true;
      }
      apiCalls = apiCalls || {};
      apiCalls.run = ['SearchDisplay', 'run', apiParams];
      this.onPreRun.forEach((callback) => callback.call(this, apiCalls));
      this._runAbortController?.abort();
      this._postRunAbortController?.abort();
      this._runAbortController = new window.AbortController();
      const postRunSignal = (this._postRunAbortController = new window.AbortController()).signal;
      const apiConfig = {cache: true};
      if (!statusParams) {
        apiConfig.signal = this._runAbortController.signal;
      }
      // Run main display at high priority, subsearches at regular priority
      if (!this.isSubsearch) {
        apiConfig.priority = 10;
        apiConfig.maxBatchSize = 1;
      }
      // When no other apiCalls provided, run singly.
      const apiRequest = (Object.keys(apiCalls).length === 1) ?
        api4(apiCalls.run[0], apiCalls.run[1], apiCalls.run[2], apiConfig).then((run) => ({run})) :
        api4(apiCalls);
      apiRequest.then((apiResults) => {
        if (requestId < ctrl._runCount) {
          return; // Another request started after this one
        }
        ctrl.results = apiResults.run;
        ctrl.loading = false;
        // If on page 1 and result count is under the limit, simply assign rowCount directly
        if (!ctrl.limit || (ctrl.results.length < ctrl.limit && ctrl.page === 1)) {
          ctrl.rowCount = ctrl.results.length;
        }
        // Fetch rowCount if running for the first time or during an update op
        else if ((!ctrl.rowCount || editedRow) && (ctrl.settings.pager || ctrl.settings.headerCount)) {
          const params = ctrl.getApiParams('row_count');
          // Row counts can be time-consuming so send them singly, except in subsearches where there can be one per row
          const maxBatchSize = ctrl.isSubsearch ? undefined : 1;
          api4('SearchDisplay', apiCalls.run[1], params, {priority: -1, maxBatchSize, cache: apiCalls.run[1] === 'run', signal: postRunSignal}).then((result) => {
            ctrl.rowCount = result.count;
          }, () => {});
        }
        this.onPostRun.forEach((callback) => callback.call(ctrl, apiResults, 'success', editedRow));
      }, (error) => {
        if (error?.name === 'AbortError' || requestId < ctrl._runCount) {
          return; // Aborted on disconnect, or another request started after this one
        }
        ctrl.results = [];
        ctrl.loading = false;
        this.onPostRun.forEach((callback) => callback.call(this, error, 'error', editedRow));
      });
      if (statusParams) {
        CRM.status(statusParams, CRM.toJqPromise(apiRequest));
      }
      return apiRequest;
    }

    getFieldClass(colIndex, colData) {
      return (colData.cssClass || '') + ' crm-search-col-type-' + this.settings.columns[colIndex].type + (this.settings.columns[colIndex].break ? '' : ' crm-inline-block');
    }

    getFieldTemplate(colIndex, colData) {
      let colType = this.settings.columns[colIndex].type;
      if (colType === 'include') {
        return this.settings.columns[colIndex].path;
      }
      if (colType === 'field') {
        if (colData.edit) {
          colType = 'editable';
        } else if (colData.links) {
          colType = 'link';
        }
      }
      return '~/crmSearchDisplay/colType/' + colType + '.html';
    }
  };

})(CRM.api4, CRM.$);
