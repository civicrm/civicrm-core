'use strict';

describe('searchDisplayTasksTrait selectAllPages', function() {
  let $rootScope, ctrl, requests;

  beforeEach(function() {
    requests = [];
    module('crmSearchTasks', function($provide) {
      $provide.value('dialogService', {});
      $provide.factory('crmApi4', ($q) => (entity, action, params, config) => {
        const deferred = $q.defer();
        requests.push({params, config, deferred});
        return deferred.promise;
      });
    });
    inject(function(_$rootScope_, searchDisplayTasksTrait) {
      $rootScope = _$rootScope_;
      ctrl = Object.assign({
        selectedRows: [],
        getApiParams: (mode) => ({return: mode})
      }, searchDisplayTasksTrait);
    });
  });

  function settle(method, value) {
    requests.at(-1).deferred[method](value);
    $rootScope.$digest();
  }

  it('selects every id, without sharing a batch or using the cache', function() {
    ctrl.selectAllPages();
    expect(ctrl.loadingAllRows).toBe(true);
    expect(requests[0].params.return).toBe('id');
    expect(requests[0].config.maxBatchSize).toBe(1);
    expect(requests[0].config.cache).toBeUndefined();
    settle('resolve', [1, 2, 2, 3]);
    expect(ctrl.selectedRows).toEqual([1, 2, 3]);
    expect(ctrl.allRowsSelected).toBe(true);
    expect(ctrl.loadingAllRows).toBe(false);
  });

  it('discards ids which arrive after the filters change', function() {
    ctrl.selectAllPages();
    ctrl.onChangeFilters.forEach((callback) => callback.call(ctrl));
    expect(requests[0].config.signal.aborted).toBe(true);
    settle('resolve', [1, 2, 3]);
    expect(ctrl.selectedRows).toEqual([]);
    expect(ctrl.allRowsSelected).toBe(false);
    expect(ctrl.loadingAllRows).toBe(false);
  });

  it('resets when the request fails', function() {
    ctrl.selectAllPages();
    settle('reject', {error_message: 'Timeout'});
    expect(ctrl.selectedRows).toEqual([]);
    expect(ctrl.allRowsSelected).toBe(false);
    expect(ctrl.loadingAllRows).toBe(false);
  });
});
