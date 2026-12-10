'use strict';

describe('afFieldset.whenReady and searchDisplayBaseTrait startup', function() {

  describe('afFieldset.whenReady', function() {
    var $controller, $rootScope, $timeout, $q, afFieldsetDirective;

    beforeEach(function() {
      module('af');
      inject(function(_$controller_, _$rootScope_, _$timeout_, _$q_, _afFieldsetDirective_) {
        $controller = _$controller_;
        $rootScope = _$rootScope_;
        $timeout = _$timeout_;
        $q = _$q_;
        afFieldsetDirective = _afFieldsetDirective_;
      });
    });

    it('returns a cached promise that resolves after the initial digest when no SearchParamSet is set', function() {
      var $scope = $rootScope.$new();
      var ctrl = $controller(afFieldsetDirective[0].controller, {
        $scope: $scope,
        $element: angular.element('<div></div>'),
        crmApi4: jasmine.createSpy('crmApi4')
      });
      ctrl.$onInit();

      var p1 = ctrl.whenReady();
      var p2 = ctrl.whenReady();
      expect(p1).toBe(p2);

      var resolved = false;
      p1.then(() => { resolved = true; });
      $scope.$digest();
      expect(resolved).toBe(false);

      $timeout.flush();
      expect(resolved).toBe(true);
    });

    it('waits for registered af-fields even when whenReady() is called first', function() {
      var $scope = $rootScope.$new();
      var ctrl = $controller(afFieldsetDirective[0].controller, {
        $scope: $scope,
        $element: angular.element('<div></div>'),
        crmApi4: jasmine.createSpy('crmApi4')
      });
      ctrl.$onInit();

      var resolved = false;
      // Display initializes before sibling af-field registers its readiness promise
      ctrl.whenReady().then(() => { resolved = true; });

      var fieldDeferred = $q.defer();
      ctrl.registerFieldReady(fieldDeferred.promise);

      $timeout.flush();
      expect(resolved).toBe(false);

      fieldDeferred.resolve();
      $scope.$digest();
      expect(resolved).toBe(true);
    });

    it('waits for SearchParamSet.get and afFormReset digest when _s is set', function() {
      var $scope = $rootScope.$new();
      $scope.routeParams = {_s: '42'};
      var deferred = $q.defer();
      var crmApi4 = jasmine.createSpy('crmApi4').and.returnValue(deferred.promise);
      var resetCount = 0;
      $scope.$on('afFormReset', () => { resetCount++; });

      var ctrl = $controller(afFieldsetDirective[0].controller, {
        $scope: $scope,
        $element: angular.element('<form name="myForm"><div></div></form>').find('div'),
        crmApi4: crmApi4
      });
      ctrl.$onInit();

      var resolved = false;
      ctrl.whenReady().then(() => { resolved = true; });

      // First digest triggers $watch(getSearchParamSetId) -> fetchSearchParamSetValues()
      $scope.$digest();
      $timeout.flush();
      expect(crmApi4).toHaveBeenCalled();
      expect(resolved).toBe(false);

      // Resolve SearchParamSet.get -> broadcasts afFormReset, then waits 1 digest via $timeout
      deferred.resolve([{id: 42, filters: {first_name: 'Ada'}, columns: {}}]);
      $scope.$digest();
      expect(resetCount).toBe(1);
      expect(ctrl.selectedSearchParamSet.filters).toEqual({first_name: 'Ada'});
      expect(resolved).toBe(false);

      $timeout.flush();
      expect(resolved).toBe(true);
    });

    it('reuses a shared SearchParamSets promise instead of calling SearchParamSet.get again', function() {
      var $scope = $rootScope.$new();
      $scope.routeParams = {_s: '42'};
      var sharedDeferred = $q.defer();
      var crmApi4 = jasmine.createSpy('crmApi4');
      var resetCount = 0;
      $scope.$on('afFormReset', () => { resetCount++; });

      var ctrl = $controller(afFieldsetDirective[0].controller, {
        $scope: $scope,
        $element: angular.element('<form name="myForm"><div></div></form>').find('div'),
        crmApi4: crmApi4
      });
      ctrl.$onInit();
      ctrl.setSearchParamSetsPromise(sharedDeferred.promise);

      var resolved = false;
      ctrl.whenReady().then(() => { resolved = true; });

      $scope.$digest();
      $timeout.flush();
      expect(crmApi4).not.toHaveBeenCalled();
      expect(resolved).toBe(false);

      sharedDeferred.resolve([
        {id: 7, filters: {first_name: 'Grace'}, columns: {}},
        {id: 42, filters: {first_name: 'Ada'}, columns: {}}
      ]);
      $scope.$digest();
      expect(resetCount).toBe(1);
      expect(ctrl.selectedSearchParamSet.filters).toEqual({first_name: 'Ada'});

      $timeout.flush();
      expect(resolved).toBe(true);
    });
  });

  describe('searchDisplayBaseTrait', function() {
    var $rootScope, $q, searchDisplayBaseTrait, container;

    beforeEach(function() {
      module('crmSearchDisplay', function($provide) {
        $provide.value('crmStatus', angular.noop);
      });
      inject(function(_$rootScope_, _$q_, _searchDisplayBaseTrait_) {
        $rootScope = _$rootScope_;
        $q = _$q_;
        searchDisplayBaseTrait = _searchDisplayBaseTrait_;
      });
      container = angular.element('<div></div>').appendTo(document.body);
    });

    afterEach(function() {
      container.remove();
    });

    function createDisplay(options) {
      var $scope = $rootScope.$new();
      var $element = angular.element('<div></div>').appendTo(container);
      var ctrl = angular.extend({
        search: 'MySearch',
        display: 'MyDisplay',
        settings: Object.assign({columns: []}, options.settings),
        filters: options.filters || {},
        afFieldset: options.afFieldset || null
      }, CRM.utils.cloneDeep(searchDisplayBaseTrait));
      $scope.$ctrl = ctrl;
      spyOn(ctrl, 'runSearch');
      ctrl.initializeDisplay($scope, $element);
      return {$scope: $scope, ctrl: ctrl};
    }

    it('waits for afFieldset.whenReady(), runs once, and debounces subsequent filter changes', function() {
      jasmine.clock().install();
      try {
        var readyDeferred = $q.defer();
        var filterValues = {};
        var afFieldset = {
          getFilterValues: () => filterValues,
          getFormName: () => 'TestForm',
          whenReady: () => readyDeferred.promise
        };

        var display = createDisplay({afFieldset: afFieldset});
        display.$scope.$digest();
        expect(display.ctrl.runSearch).not.toHaveBeenCalled();

        // Populate filters before resolving whenReady()
        filterValues = {last_name: 'Lovelace'};
        readyDeferred.resolve();
        display.$scope.$digest();
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(1);

        // No duplicate debounced run 600ms later
        jasmine.clock().tick(700);
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(1);

        // Subsequent filter change debounces by 600ms
        filterValues = {last_name: 'Hopper'};
        display.$scope.$digest();
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(1);

        jasmine.clock().tick(600);
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(2);
      }
      finally {
        jasmine.clock().uninstall();
      }
    });

    it('cancels a pending getResultsSoon() when getResultsPronto() fires', function() {
      jasmine.clock().install();
      try {
        var display = createDisplay({});
        display.$scope.$digest();
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(1);

        // Move past the 300ms leading-edge cooldown on getResultsPronto
        jasmine.clock().tick(350);

        // Trigger a filter change (schedules getResultsSoon for 600ms)
        display.ctrl.filters = {status_id: 1};
        display.$scope.$digest();
        // Verify getResultsSoon actually runs after 600ms if not cancelled
        jasmine.clock().tick(600);
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(2);

        // Schedule another filter change, then cancel it via getResultsPronto
        display.ctrl.filters = {status_id: 2};
        display.$scope.$digest();

        // Trigger getResultsPronto before 600ms elapses
        display.ctrl.getResultsPronto();
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(3);

        // Pending getResultsSoon must have been cancelled
        jasmine.clock().tick(700);
        expect(display.ctrl.runSearch).toHaveBeenCalledTimes(3);
      }
      finally {
        jasmine.clock().uninstall();
      }
    });

    it('does not auto-run when settings.button is enabled', function() {
      var readyDeferred = $q.defer();
      var afFieldset = {
        getFilterValues: () => ({}),
        getFormName: () => 'TestForm',
        whenReady: () => readyDeferred.promise
      };

      var display = createDisplay({
        afFieldset: afFieldset,
        settings: {button: 'Search'}
      });
      readyDeferred.resolve();
      display.$scope.$digest();

      expect(display.ctrl.runSearch).not.toHaveBeenCalled();
    });

    it('does not run if $destroy fires before afFieldset.whenReady() resolves', function() {
      var readyDeferred = $q.defer();
      var afFieldset = {
        getFilterValues: () => ({}),
        getFormName: () => 'TestForm',
        whenReady: () => readyDeferred.promise
      };

      var display = createDisplay({afFieldset: afFieldset});
      display.$scope.$destroy();
      readyDeferred.resolve();
      $rootScope.$digest();

      expect(display.ctrl.runSearch).not.toHaveBeenCalled();
    });
  });

  describe('searchDisplayBaseTrait subsearch caching and batching', function() {
    var $rootScope, searchDisplayBaseTrait, container;

    beforeEach(function() {
      jasmine.clock().install();
      CRM.$(window).trigger('crmFormSuccess');
      spyOn(CRM, 'url').and.callFake((path) => '/' + path);
      spyOn(CRM.$, 'post').and.callFake(function(url, data) {
        var calls = data.calls && JSON.parse(data.calls);
        var response = Array.isArray(calls) ? calls.map(function(call) {
          return call[2].return === 'row_count' ? {count: 15} : {values: [{id: 1}], count: 15};
        }) : {values: [{id: 1}], count: 15};
        return CRM.$.Deferred().resolve(response).promise();
      });
      module('crmSearchDisplay', function($provide) {
        $provide.value('crmStatus', angular.noop);
      });
      inject(function(_$rootScope_, _searchDisplayBaseTrait_) {
        $rootScope = _$rootScope_;
        searchDisplayBaseTrait = _searchDisplayBaseTrait_;
      });
      container = angular.element('<div class="crm-search-col-type-subsearch"></div>').appendTo(document.body);
    });

    afterEach(function() {
      container.remove();
      CRM.$(window).trigger('crmFormSuccess');
      jasmine.clock().uninstall();
    });

    function createSubsearch(options) {
      var $scope = $rootScope.$new();
      var $element = angular.element('<div></div>').appendTo(container);
      var ctrl = angular.extend({
        search: 'SubSearch',
        display: 'SubDisplay',
        settings: Object.assign({columns: []}, options.settings),
        filters: options.filters || {},
        afFieldset: null
      }, CRM.utils.cloneDeep(searchDisplayBaseTrait));
      $scope.$ctrl = ctrl;
      ctrl.initializeDisplay($scope, $element);
      return {$scope: $scope, ctrl: ctrl};
    }

    async function flushMicrotasks() {
      await Promise.resolve();
      await Promise.resolve();
      $rootScope.$digest();
    }

    it('batches subsearches, shares a stable seed, and hits cache across recreated instances', async function() {
      var s1 = createSubsearch({filters: {contact_id: 10}, settings: {limit: 1, pager: {}}});
      var s2 = createSubsearch({filters: {contact_id: 20}, settings: {limit: 1, pager: {}}});
      $rootScope.$digest();
      expect(CRM.$.post).not.toHaveBeenCalled();

      // Primary SearchDisplay.run batch after the API default delay
      jasmine.clock().tick(CRM.api4Manager.defaultDelay);
      await flushMicrotasks();
      var primaryBatch = CRM.$.post.calls.allArgs()
        .map((args) => args[1].calls && JSON.parse(args[1].calls))
        .find((calls) => Array.isArray(calls) && calls.length === 2 && calls.every((call) =>
          call[0] === 'SearchDisplay' && call[1] === 'run' && call[2].return !== 'row_count'
        ));
      expect(primaryBatch).toBeDefined();
      if (primaryBatch) {
        expect(primaryBatch.map((call) => call[2].filters.contact_id).sort()).toEqual([10, 20]);
        expect(typeof primaryBatch[0][2].seed).toBe('number');
        expect(primaryBatch[0][2].seed).toBe(primaryBatch[1][2].seed);
      }

      // Secondary row_count requests are also batched
      jasmine.clock().tick(CRM.api4Manager.defaultDelay);
      await flushMicrotasks();
      expect(CRM.$.post).toHaveBeenCalledTimes(2);
      expect(JSON.parse(CRM.$.post.calls.mostRecent().args[1].calls).map((call) => call[2].return)).toEqual(['row_count', 'row_count']);
      expect(s1.ctrl.rowCount).toBe(15);
      expect(s2.ctrl.rowCount).toBe(15);

      // Destroy and recreate subsearch for contact_id: 10 (simulating parent page/sort)
      var requestCount = CRM.$.post.calls.count();
      s1.$scope.$destroy();
      var s1Reloaded = createSubsearch({filters: {contact_id: 10}, settings: {limit: 1, pager: {}}});
      $rootScope.$digest();
      await flushMicrotasks();
      expect(s1Reloaded.ctrl.results.length).toBe(1);
      await flushMicrotasks();
      expect(CRM.$.post.calls.count()).toBe(requestCount);
      expect(s1Reloaded.ctrl.rowCount).toBe(15);
    });

    it('aborts pending subsearch request on $destroy without setting serverError', async function() {
      var s = createSubsearch({filters: {contact_id: 30}});
      $rootScope.$digest();
      s.$scope.$destroy();

      jasmine.clock().tick(10);
      await flushMicrotasks();
      expect(CRM.$.post).not.toHaveBeenCalled();
      expect(s.ctrl.serverError).toBeUndefined();
    });
  });

  describe('searchDisplayBaseTrait row_count and facet_counts AbortSignal', function() {
    var $rootScope, searchDisplayBaseTrait, container, requests;

    function makePendingPost(url, data) {
      var deferred = CRM.$.Deferred();
      var promise = deferred.promise();
      promise.abort = jasmine.createSpy('abort').and.callFake(function() {
        deferred.reject({responseJSON: {error_message: 'aborted'}});
      });
      requests.push({url: url, data: data, params: JSON.parse(data.params), deferred: deferred, promise: promise});
      return promise;
    }

    beforeEach(function() {
      requests = [];
      jasmine.clock().install();
      CRM.api4Manager.clearCache();
      spyOn(CRM, 'url').and.callFake((path) => '/' + path);
      spyOn(CRM, 'alert');
      spyOn(CRM.$, 'post').and.callFake(makePendingPost);
      module('crmSearchDisplay', function($provide) {
        $provide.value('crmStatus', angular.noop);
      });
      inject(function(_$rootScope_, _searchDisplayBaseTrait_) {
        $rootScope = _$rootScope_;
        searchDisplayBaseTrait = _searchDisplayBaseTrait_;
      });
      container = angular.element('<div></div>').appendTo(document.body);
    });

    afterEach(function() {
      requests.forEach((r) => {
        if (r.deferred.state() === 'pending') {
          r.promise.abort();
        }
      });
      container.remove();
      CRM.api4Manager.clearCache();
      jasmine.clock().uninstall();
    });

    function createDisplay(options) {
      var $scope = $rootScope.$new();
      var $element = angular.element('<div></div>').appendTo(container);
      var ctrl = angular.extend({
        search: 'MySearch',
        display: 'MyDisplay',
        settings: Object.assign({columns: [], limit: 1, pager: {}}, options.settings),
        filters: options.filters || {},
        afFieldset: options.afFieldset || null
      }, CRM.utils.cloneDeep(searchDisplayBaseTrait));
      $scope.$ctrl = ctrl;
      ctrl.initializeDisplay($scope, $element);
      return {$scope: $scope, ctrl: ctrl};
    }

    async function flushMicrotasks() {
      await Promise.resolve();
      await Promise.resolve();
      $rootScope.$digest();
    }

    it('aborts in-flight row_count and facet_counts when another runSearch starts', async function() {
      var filterValues = {};
      var setFacetCounts = jasmine.createSpy('setFacetCounts');
      var afFieldset = {
        getFilterValues: () => filterValues,
        getFormName: () => 'TestForm',
        getFacets: () => ['status_id'],
        setFacetCounts: setFacetCounts,
        whenReady: () => Promise.resolve()
      };
      var display = createDisplay({afFieldset: afFieldset, settings: {button: 'Search'}});
      $rootScope.$digest();

      // Run 1
      display.ctrl.runSearch();
      expect(requests.length).toBe(1);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await flushMicrotasks();

      // row_count and facet_counts from Run 1 are now in-flight
      expect(requests.length).toBe(3);
      expect(requests[1].params.return).toBe('row_count');
      expect(requests[2].params.return).toBe('facet_counts');
      setFacetCounts.calls.reset();

      // Run 2 starts (e.g. next page) while Run 1's row_count & facet_counts are still in-flight
      display.ctrl.page = 2;
      display.ctrl.runSearch();
      expect(requests[1].promise.abort).toHaveBeenCalledTimes(1);
      expect(requests[2].promise.abort).toHaveBeenCalledTimes(1);
      await flushMicrotasks();
      expect(CRM.alert).not.toHaveBeenCalled();
      expect(setFacetCounts).not.toHaveBeenCalledWith('?');

      // Complete Run 2 and its secondary calls
      requests[3].deferred.resolve({values: [{id: 2}]});
      await flushMicrotasks();
      expect(requests.length).toBe(6);
      requests[4].deferred.resolve({count: 42});
      requests[5].deferred.resolve({status_id: {'1': 5}});
      await flushMicrotasks();
      expect(display.ctrl.rowCount).toBe(42);
      expect(setFacetCounts).toHaveBeenCalledWith(jasmine.objectContaining({status_id: {'1': 5}}));
    });

    it('aborts in-flight row_count and facet_counts on filter change without aborting primary run in button mode', async function() {
      var filterValues = {status_id: 1};
      var setFacetCounts = jasmine.createSpy('setFacetCounts');
      var afFieldset = {
        getFilterValues: () => filterValues,
        getFormName: () => 'TestForm',
        getFacets: () => ['status_id'],
        setFacetCounts: setFacetCounts,
        whenReady: () => Promise.resolve()
      };
      var display = createDisplay({afFieldset: afFieldset, settings: {button: 'Search'}});
      await flushMicrotasks();

      // Complete primary run, leaving row_count & facet_counts in-flight
      display.ctrl.runSearch();
      expect(requests.length).toBe(1);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await flushMicrotasks();
      expect(requests.length).toBe(3);
      setFacetCounts.calls.reset();

      // Change filters in button mode: secondary calls abort, no alert, rowCount stays null
      filterValues = {status_id: 2};
      $rootScope.$digest();
      expect(requests[1].promise.abort).toHaveBeenCalledTimes(1);
      expect(requests[2].promise.abort).toHaveBeenCalledTimes(1);
      await flushMicrotasks();
      expect(display.ctrl.rowCount).toBeNull();
      expect(CRM.alert).not.toHaveBeenCalled();
      expect(setFacetCounts).not.toHaveBeenCalled();

      // Now verify changing filters while primary run is in-flight does NOT abort primary run
      display.ctrl.runSearch();
      expect(requests.length).toBe(4);
      filterValues = {status_id: 3};
      $rootScope.$digest();
      expect(requests[3].promise.abort).not.toHaveBeenCalled();
      requests[3].deferred.resolve({values: [{id: 3}]});
      await flushMicrotasks();
      expect(display.ctrl.loading).toBe(false);
      // Secondary requests must not be dispatched since filters already changed during primary run
      expect(requests.length).toBe(4);
    });

    it('aborts facet_counts on $destroy without alerting, and alerts on real failures', async function() {
      var setFacetCounts = jasmine.createSpy('setFacetCounts');
      var afFieldset = {
        getFilterValues: () => ({}),
        getFormName: () => 'TestForm',
        getFacets: () => ['status_id'],
        setFacetCounts: setFacetCounts,
        whenReady: () => Promise.resolve()
      };
      var display = createDisplay({afFieldset: afFieldset, settings: {button: 'Search'}});
      await flushMicrotasks();

      // Real failure triggers CRM.alert and '?'
      display.ctrl.runSearch();
      requests[0].deferred.resolve({values: [{id: 1}]});
      await flushMicrotasks();
      requests[1].deferred.resolve({count: 10});
      requests[2].deferred.reject({responseJSON: {error_code: 500, error_message: 'Boom'}});
      await flushMicrotasks();
      expect(CRM.alert).toHaveBeenCalledTimes(1);
      expect(setFacetCounts).toHaveBeenCalledWith('?');

      // $destroy aborts in-flight facet_counts silently
      CRM.alert.calls.reset();
      setFacetCounts.calls.reset();
      display.ctrl.page = 2;
      display.ctrl.runSearch();
      requests[3].deferred.resolve({values: [{id: 2}]});
      await flushMicrotasks();
      expect(requests.length).toBe(5);
      expect(requests[4].params.return).toBe('facet_counts');
      setFacetCounts.calls.reset();
      display.$scope.$destroy();
      expect(requests[4].promise.abort).toHaveBeenCalledTimes(1);
      await flushMicrotasks();
      expect(CRM.alert).not.toHaveBeenCalled();
      expect(setFacetCounts).not.toHaveBeenCalled();
    });

    it('discards facet_counts if filters changed in the same digest before onChangeFilters watch runs', async function() {
      var filterValues = {status_id: 1};
      var setFacetCounts = jasmine.createSpy('setFacetCounts');
      var afFieldset = {
        getFilterValues: () => filterValues,
        getFormName: () => 'TestForm',
        getFacets: () => ['status_id'],
        setFacetCounts: setFacetCounts,
        whenReady: () => Promise.resolve()
      };
      var display = createDisplay({afFieldset: afFieldset, settings: {button: 'Search'}});
      await flushMicrotasks();

      display.ctrl.runSearch();
      requests[0].deferred.resolve({values: [{id: 1}]});
      await flushMicrotasks();
      setFacetCounts.calls.reset();

      // Resolve facet_counts and mutate filterValues before the $digest runs
      requests[2].deferred.resolve({status_id: {'1': 9}});
      await Promise.resolve();
      await Promise.resolve();
      filterValues = {status_id: 2};
      $rootScope.$digest();

      expect(setFacetCounts).not.toHaveBeenCalled();
    });
  });

});
