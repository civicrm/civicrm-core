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

});
