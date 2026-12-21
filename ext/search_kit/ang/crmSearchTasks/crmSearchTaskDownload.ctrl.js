(function(angular, $) {
  "use strict";

  angular.module('crmSearchTasks').controller('crmSearchTaskDownload', function($scope, $http, searchTaskBaseTrait, $timeout, $interval) {
    const ts = $scope.ts = CRM.ts('org.civicrm.search_kit'),
      // Combine this controller with model properties (ids, entity, entityInfo) and searchTaskBaseTrait
      ctrl = angular.extend(this, $scope.model, searchTaskBaseTrait);

    this.entityTitle = this.getEntityTitle();
    this.format = 'csv';
    this.progress = null;

    // Columns without a key (buttons, menus, links) cannot be exported
    this.columns = (this.displayCtrl.columns || [])
      .map((col, index) => ({index, label: this.displayCtrl.getColumnToggleLabel(col), enabled: col.enabled !== false, exportable: !!col.key}))
      .filter((col) => col.exportable);
    // Start with the columns chosen in the display's column picker, if it has one
    if (!this.columns.some((col) => col.enabled)) {
      this.columns.forEach((col) => col.enabled = true);
    }

    this.getSelectedColumns = () => this.columns.filter((col) => col.enabled);

    this.getColumnsLabel = () => {
      const count = this.getSelectedColumns().length;
      if (count === this.columns.length) {
        return ts('All columns');
      }
      return ts('1 column', {plural: '%count columns', count});
    };

    this.download = function() {
      ctrl.progress = 0;
      // Hide dialog-titlebar buttons so the user doesn't close the dialog
      $('div.ui-dialog').last().find('.ui-dialog-titlebar .ui-button').hide();
      // Show the user something is happening (even though it doesn't accurately reflect progress)
      let incrementer = $interval(function() {
        if (ctrl.progress < 90) {
          ctrl.progress += 10;
        }
      }, 1000);
      const apiParams = ctrl.taskManager.getApiParams();
      delete apiParams.return;
      delete apiParams.limit;
      if (ctrl.ids && ctrl.ids.length && !ctrl.displayCtrl.allRowsSelected) {
        apiParams.rowKeys = ctrl.ids;
      }
      apiParams.format = ctrl.format;
      apiParams.toggleColumns = ctrl.getSelectedColumns().map((col) => col.index);
      // Use AJAX to fetch file with arrayBuffer
      const httpConfig = {
        responseType: 'arraybuffer',
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded'}
      };
      $http.post(CRM.url('civicrm/ajax/api4/SearchDisplay/download'), $.param({
        params: JSON.stringify(apiParams)
      }), httpConfig)
        .then(function(response) {
          $interval.cancel(incrementer);
          ctrl.progress = 100;
          // Convert arrayBuffer response to blob
          const blob = new Blob([response.data], {
            type: response.headers('Content-Type')
          }),
            a = document.createElement("a"),
            url = a.href = window.URL.createObjectURL(blob),
            fileName = getFileNameFromHeader(response.headers('Content-Disposition'));
          a.download = fileName;
          // Trigger file download
          a.click();
          // Free browser memory
          window.URL.revokeObjectURL(url);
          $timeout(function() {
            CRM.alert(ts('%1 has been downloaded to your computer.', {1: fileName}), ts('Download Complete'), 'success');
            // This action does not update data so don't trigger a refresh
            ctrl.cancel();
          }, 1000);
        });
    };

    // Parse and decode fileName from Content-Disposition header
    function getFileNameFromHeader(contentDisposition) {
      const utf8FilenameRegex = /filename\*=utf-8''([\w%\-\.]+)(?:; ?|$)/i,
        asciiFilenameRegex = /filename=(["']?)(.*?[^\\])\1(?:; ?|$)/;

      if (contentDisposition && contentDisposition.length) {
        if (utf8FilenameRegex.test(contentDisposition)) {
          return decodeURIComponent(utf8FilenameRegex.exec(contentDisposition)[1]);
        } else {
          const matches = asciiFilenameRegex.exec(contentDisposition);
          if (matches != null && matches[2]) {
            return matches[2];
          }
        }
      }
      // Fallback in case header could not be parsed
      return ctrl.entityTitle + '.' + ctrl.format;
    }

  });
})(angular, CRM.$);
