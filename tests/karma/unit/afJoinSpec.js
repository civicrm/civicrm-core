'use strict';

describe('afform join offsets', function() {
  beforeEach(module('af', 'crmResource'));

  it('edits the prefilled join records belonging to each repeat item', inject(function($compile, $rootScope) {
    var scope = $rootScope.$new();
    var fieldset = $compile('<fieldset af-fieldset="Person" af-repeat="Add" af-repeat-default="0">' +
      '<div af-join="Email"></div><div af-join="Email"></div></fieldset>')(scope);
    scope.$digest();
    var records = fieldset.controller('afFieldset').getData();
    records.push(
      {fields: {}, joins: {Email: [{id: 1}, {id: 2}]}},
      {fields: {}, joins: {Email: [{id: 3}, {id: 4}]}}
    );
    scope.$digest();

    var joins = fieldset[0].querySelectorAll('[af-join]');
    expect(joins.length).toBe(4);
    angular.forEach(joins, function(element, index) {
      var record = angular.element(element).controller('afJoin').getFieldData();
      expect(record.id).toBe(index + 1);
      record.email = 'edit' + record.id + '@example.org';
    });
    expect(records[1].joins.Email).toEqual([
      {id: 3, email: 'edit3@example.org'},
      {id: 4, email: 'edit4@example.org'}
    ]);
    scope.$destroy();
  }));
});
