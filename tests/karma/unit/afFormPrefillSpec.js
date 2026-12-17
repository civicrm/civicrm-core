'use strict';

// PHP encodes an empty associative array as JSON `[]`. When Afform.prefill
// returns such a record, the form must still hold its values in plain objects:
// JSON.stringify leaves out properties set on an Array, so values typed into
// that fieldset would never be submitted.
describe('afForm prefill', () => {

  beforeEach(module('af'));

  let ctrl, prefillResult, $rootScope;

  beforeEach(inject(($controller, _$rootScope_, $q, afFormDirective) => {
    $rootScope = _$rootScope_;
    // The controller builds its file-upload url on construction
    spyOn(CRM, 'url').and.returnValue('civicrm/ajax/api4/Afform/submitFile');
    const parentScope = $rootScope.$new();
    parentScope.meta = {name: 'afformTestPrefill'};
    const $element = angular.element('<div></div>');
    $element.block = $element.unblock = angular.noop;
    ctrl = $controller(afFormDirective[0].controller, {
      $scope: parentScope.$new(),
      $element: $element,
      crmApi4: () => $q.resolve(prefillResult),
      crmStatus: angular.noop,
      FileUploader: function() {},
    });
    ctrl.registerEntity({modelName: 'Individual1'});
  }));

  function loadPrefill(values) {
    prefillResult = [{name: 'Individual1', values: values}];
    ctrl.loadData();
    $rootScope.$digest();
    return ctrl.getData('Individual1');
  }

  function submittedData(data) {
    return JSON.parse(JSON.stringify(data));
  }

  it('submits values entered into a record prefilled with empty fields', () => {
    const data = loadPrefill([{fields: [], extras: [], joins: []}]);

    data[0].fields.first_name = 'Jo';
    data[0].extras.referral_note = 'Met at the conference';

    const submitted = submittedData(data);
    expect(submitted[0].fields).toEqual({first_name: 'Jo'});
    expect(submitted[0].extras).toEqual({referral_note: 'Met at the conference'});
  });

  it('submits values entered into a join record prefilled as empty', () => {
    const data = loadPrefill([{fields: {first_name: 'Jo'}, joins: {Email: [[]]}}]);

    data[0].joins.Email[0].email = 'jo@example.com';

    expect(submittedData(data)[0].joins.Email).toEqual([{email: 'jo@example.com'}]);
  });

  it('keeps prefilled values', () => {
    const data = loadPrefill([{fields: {first_name: 'Jo'}, joins: {Email: [{email: 'jo@example.com'}]}}]);

    expect(submittedData(data)[0]).toEqual({
      fields: {first_name: 'Jo'},
      joins: {Email: [{email: 'jo@example.com'}]},
    });
  });

  // The form-level "extra" entity is a single {fields: {...}} bag, not a list of records
  function loadExtraPrefill(values) {
    prefillResult = [{name: 'extra', values: values}];
    ctrl.loadData();
    $rootScope.$digest();
    return ctrl.getFieldData();
  }

  it('fills extra fields without adding record keys to them', () => {
    const extraFields = loadExtraPrefill({fields: {how_did_you_hear: 'Newsletter'}});

    expect(extraFields).toEqual({how_did_you_hear: 'Newsletter'});
  });

  it('submits values entered into extra fields prefilled as empty', () => {
    const extraFields = loadExtraPrefill({fields: []});

    extraFields.how_did_you_hear = 'Newsletter';

    expect(submittedData(extraFields)).toEqual({how_did_you_hear: 'Newsletter'});
  });

});
