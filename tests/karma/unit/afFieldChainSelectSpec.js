'use strict';

describe('afField ChainSelect options', function() {
  let $scope, data, requests;

  beforeEach(function() {
    module('af');
    data = {};
    requests = {};
    inject(function($componentController, $rootScope, $q) {
      $scope = $rootScope.$new();
      const ctrl = $componentController('afField', {
        $scope: $scope,
        $element: angular.element('<div></div>'),
        crmApi4: (entity, action, params) => {
          const deferred = $q.defer();
          requests[params.values.country_id] = deferred;
          return deferred.promise;
        }
      }, {
        fieldName: 'state_province_id',
        defn: {name: 'state_province_id', input_type: 'ChainSelect', input_attrs: {control_field: 'country_id'}},
        afFieldset: {
          getFieldData: () => data,
          getFormName: () => 'testForm',
          getName: () => 'Address1'
        }
      });
      ctrl.$onInit();
    });
  });

  function selectCountry(id) {
    data.country_id = id;
    $scope.$digest();
  }

  function respond(id) {
    requests[id].resolve([{id: id * 10, label: 'State of ' + id}]);
    $scope.$digest();
  }

  const optionIds = () => $scope.getOptions().map((option) => option.id);

  it('ignores options which arrive after the control field has changed again', function() {
    selectCountry(1);
    selectCountry(2);
    selectCountry(1);
    respond(1);
    expect(optionIds()).toEqual([10]);
    respond(2);
    expect(optionIds()).toEqual([10]);
  });

  it('ignores options which arrive after the control field is cleared', function() {
    selectCountry(1);
    selectCountry(null);
    respond(1);
    expect(optionIds()).toEqual([]);
  });
});
