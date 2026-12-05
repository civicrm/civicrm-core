'use strict';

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
