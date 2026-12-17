 (function(angular, $) {
  "use strict";

  // Trait shared by any search display controllers which use tasks
  angular.module('crmSearchTasks').factory('searchDisplayTasksTrait', function($rootScope, $window, crmApi4, dialogService) {
    const ts = CRM.ts('org.civicrm.search_kit');

    // TaskManager object is responsible for fetching task metadata for a SearchDispaly
    // and handles the running of tasks.
    function TaskManager(displayCtrl, $element) {
      const mngr = this;
      let fetchedMetadata;
      this.tasks = null;
      this.entityInfo = null;
      this.entityInfoMap = null;

      this.getMetadata = function() {
        if (!fetchedMetadata) {
          fetchedMetadata = crmApi4('SearchDisplay', 'getSearchTasks', {
            savedSearch: displayCtrl.search,
            display: displayCtrl.display,
          }).then(function(result) {
            mngr.entityInfo = result.editable.entityInfo;
            mngr.entityInfoMap = result.editable.entityInfoMap || {};
            mngr.tasks = result;
          }, function(failure) {
            mngr.tasks = [];
            mngr.entityInfo = {};
            mngr.entityInfoMap = {};
          });
        }
        return fetchedMetadata;
      };

      this.resetMetadata = function() {
        fetchedMetadata = null;
        this.tasks = null;
        this.entityInfo = null;
        this.entityInfoMap = null;
      };

      this.getEntityInfo = function(entityName) {
        if (entityName && mngr.entityInfoMap && mngr.entityInfoMap[entityName]) {
          return mngr.entityInfoMap[entityName];
        }
        return mngr.entityInfo || {};
      };

      this.getIdsForTask = function(task, selectedRowKeys) {
        if (!selectedRowKeys || !selectedRowKeys.length || !task || typeof task.keyIndex !== 'number') {
          return selectedRowKeys || [];
        }
        const ids = [];
        selectedRowKeys.forEach((key) => {
          const raw = (typeof key === 'string' && key.includes(',')) ? key.split(',')[task.keyIndex] : (task.keyIndex === 0 ? key : undefined);
          if (raw !== undefined && raw !== null && raw !== '') {
            const num = Number(raw);
            ids.push(!Number.isNaN(num) && String(num) === String(raw) ? num : raw);
          }
        });
        return [...new Set(ids)];
      };

      this.getApiParams = function() {
        return displayCtrl.getApiParams();
      };
      this.getRowCount = function() {
        return displayCtrl.rowCount;
      };
      this.isDisplayReady = function() {
        return !displayCtrl.loading && displayCtrl.results && displayCtrl.results.length;
      };
      this.getTaskInfo = function(taskName) {
        return mngr.tasks.find((task) => task.name === taskName);
      };

      this.doTask = function(task, ids, isLink) {
        const entityName = task.entity || mngr.entityInfo.name;
        const data = {
          ids: ids,
          entity: entityName,
          search: displayCtrl.search,
          display: displayCtrl.display,
          displayCtrl: displayCtrl,
          taskManager: mngr,
          entityInfo: mngr.getEntityInfo(entityName),
          isLink: isLink,
          task: structuredClone(task),
        };
        // If task uses a crmPopup form
        if (task.crmPopup) {
          const mode = ('mode' in task.crmPopup) ? task.crmPopup.mode : 'back';
          const path = $rootScope.$eval(task.crmPopup.path, data),
            query = task.crmPopup.query && $rootScope.$eval(task.crmPopup.query, data);
          CRM.loadForm(CRM.url(path, query, mode), {post: task.crmPopup.data && $rootScope.$eval(task.crmPopup.data, data)})
            .on('crmFormSuccess', (e) => {
                // refreshAfterTask emits its own
                // crmPopupFormSuccess event
                e.stopPropagation();
                mngr.refreshAfterTask();
            });
        }
        else if (task.redirect) {
          const mode = ('mode' in task.redirect) ? task.redirect.mode : 'back';
          const redirectPath = $rootScope.$eval(task.redirect.path, data),
            redirectQuery = task.redirect.query && $rootScope.$eval(task.redirect.query, data) && $rootScope.$eval(task.redirect.data, data);
          $window.open(CRM.url(redirectPath, redirectQuery, mode), '_blank');
        }
        // If task uses dialogService
        else {
          const options = CRM.utils.adjustDialogDefaults({
            autoOpen: false,
            dialogClass: 'crm-search-task-dialog',
            title: task.title
          });
          dialogService.open('crmSearchTask', (task.uiDialog && task.uiDialog.templateUrl) || '~/crmSearchTasks/crmSearchTaskApiBatch.html', data, options)
            // Reload results on success, do nothing on cancel
            .then((result) => mngr.refreshAfterTask(result, isLink ? [isLink] : ids), () => {});
        }
      };

      this.refreshAfterTask = function(result, ids) {
        displayCtrl.selectedRows = [];
        displayCtrl.allRowsSelected = false;
        if (result && ids && result.action === 'inlineEdit' && ids.length === 1) {
          displayCtrl.refreshAfterEditing(result, ids[0]);
        }
        else {
          displayCtrl.rowCount = null;
          displayCtrl.getResultsPronto();
          // Trigger all other displays in the same form to update.
          // This display won't update twice because of the debounce in getResultsPronto()
          $element.trigger('crmPopupFormSuccess');
        }
      };
    }

    // Trait properties get mixed into display controller using angular.extend()
    return {

      // Use ajax to select all rows on every page
      selectAllPages: function() {
        this.cancelSelectAllPages();
        const signal = (this._selectAllAbortController = new window.AbortController()).signal;
        this.loadingAllRows = this.allRowsSelected = true;
        const params = this.getApiParams('id');
        // Not cached, to avoid acting on records which no longer match.
        // The user is waiting, so high priority & maxBatchSize: 1 to avoid being held up by slower requests.
        crmApi4('SearchDisplay', 'run', params, {priority: 10, maxBatchSize: 1, signal}).then((ids) => {
          if (!signal.aborted) {
            this.loadingAllRows = false;
            this.selectedRows = [...new Set(ids)];
          }
        }, () => {
          if (!signal.aborted) {
            this.loadingAllRows = this.allRowsSelected = false;
          }
        });
      },

      // Discard a pending selectAllPages() request, e.g. because the filters have changed
      cancelSelectAllPages: function() {
        this._selectAllAbortController?.abort();
        this.loadingAllRows = false;
      },

      // Select all rows on the current page
      selectPage: function() {
        this.allRowsSelected = (this.rowCount <= this.results.length);
        this.selectedRows = [...new Set(this.results.map((result) => result.key))];
      },

      // Clear any selected rows
      selectNone: function() {
        this.cancelSelectAllPages();
        this.allRowsSelected = false;
        this.selectedRows = this.selectedRows ?? [];
        this.selectedRows.length = 0;
      },

      // Toggle the "select all" checkbox
      toggleAllRows: function() {
        // Deselect all
        if (this.selectedRows && this.selectedRows.length) {
          this.selectNone();
        }
        // Select all
        else if (this.page === 1 && this.rowCount === this.results.length) {
          this.selectPage();
        }
        // If more than one page of results, use ajax to fetch all ids
        else {
          this.selectAllPages();
        }
      },

      // Toggle row selection
      toggleRow: function(row, event) {
        this.selectedRows = this.selectedRows || [];
        const ctrl = this,
          index = ctrl.selectedRows.indexOf(row.key);

        // See if any boxes are checked above/below this one
        function checkRange(allRows, checkboxPosition, dir) {
          for (let row = checkboxPosition; row >= 0 && row <= allRows.length; row += dir) {
            if (ctrl.selectedRows.indexOf(allRows[row]) > -1) {
              return row;
            }
          }
        }

        // Check a bunch of boxes
        function selectRange(allRows, start, end) {
          for (let row = start; row <= end; ++row) {
            ctrl.selectedRows.push(allRows[row]);
          }
        }

        if (index < 0) {
          // Shift-click - select range between clicked checkbox and the nearest selected row
          if (event.shiftKey && ctrl.selectedRows.length) {
            const allRows = ctrl.results.map((result) => result.key),
              checkboxPosition = allRows.indexOf(row.key);

            const nearestBefore = checkRange(allRows, checkboxPosition, -1),
              nearestAfter = checkRange(allRows, checkboxPosition, 1);

            // Select range between clicked box and the previous/next checked box
            // In the ambiguous situation where there are checked boxes both above AND below the clicked box,
            // choose the direction of the box which was most recently clicked.
            if (nearestAfter !== undefined && (nearestBefore === undefined || nearestAfter === allRows.indexOf(ctrl.selectedRows.at(-1)))) {
              selectRange(allRows, checkboxPosition + 1, nearestAfter - 1);
            } else if (nearestBefore !== undefined && (nearestAfter === undefined || nearestBefore === allRows.indexOf(ctrl.selectedRows.at(-1)))) {
              selectRange(allRows, nearestBefore + 1, checkboxPosition -1);
            }
          }
          ctrl.selectedRows = [...new Set(ctrl.selectedRows.concat([row.key]))];
          ctrl.allRowsSelected = (ctrl.rowCount === ctrl.selectedRows.length);
        } else {
          ctrl.allRowsSelected = false;
          ctrl.selectedRows.splice(index, 1);
        }
      },

      // @return bool
      isRowSelected: function(row) {
        return this.allRowsSelected || this.selectedRows.includes(row.key);
      },

      isPageSelected: function() {
        return (this.allRowsSelected && this.rowCount === this.results.length) ||
          (!this.allRowsSelected && this.selectedRows && this.selectedRows.length === this.results.length);
      },

      // If link is to a task rather than an ordinary href, run the task
      onClickLink: function(link, rowKey, event) {
        if (link.task) {
          const mngr = this.taskManager;
          event.preventDefault();
          mngr.getMetadata().then(function() {
            const task = mngr.getTaskInfo(link.task);
            if (task) {
              const ids = mngr.getIdsForTask(task, [rowKey]);
              mngr.doTask(Object.assign({title: link.title}, task), ids, rowKey);
            }
          });
        }
      },

      // onInitialize callback
      onInitialize: [function($scope, $element) {
        this.selectedRows = [];
        this.allRowsSelected = false;
        // Instantiate task manager object
        if (!this.taskManager) {
          this.taskManager = new TaskManager(this, $element);
        }
      }],

      // onChangeFilters callback
      onChangeFilters: [function() {
        // Reset selection when filters are changed
        this.cancelSelectAllPages();
        this.selectedRows = [];
        this.allRowsSelected = false;
      }],

      // onPostRun callback (gets merged with others via angular.extend)
      onPostRun: [function(apiResults, status, editedRow) {
        if (editedRow && status === 'success' && this.selectedRows) {
          // If edited row disappears (because edits cause it to not meet search criteria), deselect it
          const index = this.selectedRows.indexOf(editedRow.key);
          if (index > -1 && !apiResults.run.find((row) => row.key === editedRow.key)) {
            this.selectedRows.splice(index, 1);
          }
        }
        else if (status === 'success' && !editedRow && apiResults.run && apiResults.run[0]) {
          const mngr = this.taskManager;
          // If tasks are shown as buttons, they need to be loaded right away
          if (this.settings.actions_display_mode === 'buttons') {
            mngr.getMetadata();
            return;
          }
          // If results contain a link to a task, prefetch task info to prevent latency when clicking the link
          apiResults.run[0].columns.forEach((column) => {
            if ((column.link && column.link.task) || (column.links || []).some((link) => link.task)) {
              mngr.getMetadata();
            }
          });
        }
      }]

    };
  });

})(angular, CRM.$);
