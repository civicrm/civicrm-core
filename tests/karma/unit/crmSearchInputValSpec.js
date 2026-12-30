'use strict';

describe('crmSearchInputVal', function() {
  const options = [{id: 1, name: 'first', label: 'First One'}];
  // Metadata as returned by getFields for each kind of field with an option list
  const segment = {name: 'segment_Test', data_type: 'String', suffixes: ['label'], options};
  const gender = {name: 'gender_id', data_type: 'Integer', suffixes: ['name', 'label'], options};
  const country = {name: 'country_id', data_type: 'Integer', suffixes: ['label', 'abbr'], fk_entity: 'Country', options: true};
  const campaign = {name: 'campaign_id', data_type: 'Integer', suffixes: ['name', 'label'], fk_entity: 'Campaign', options: false};

  let $componentController;

  beforeEach(function() {
    module('crmSearchTasks', function($provide) {
      $provide.value('crmApi4', () => {});
      $provide.value('formatForSelect2', (input, key, label) => input.map((item) => ({id: item[key], text: item[label]})));
    });
    inject((_$componentController_) => $componentController = _$componentController_);
  });

  function getInput(field, optionKey) {
    const ctrl = $componentController('crmSearchInputVal', {$scope: {}}, {op: '='});
    ctrl.input = {field, optionKey};
    return ctrl;
  }

  it('shows an option list unless the field is better served by an autocomplete', function() {
    expect(getInput(segment).getTemplate()).toContain('/select.html');
    expect(getInput(gender).getTemplate()).toContain('/select.html');
    expect(getInput(country).getTemplate()).toContain('/entityRef.html');
    expect(getInput(campaign).getTemplate()).toContain('/entityRef.html');
  });

  it('shows a text input for a suffix an autocomplete cannot return', function() {
    expect(getInput(country, 'label').getTemplate()).toContain('/entityRef.html');
    expect(getInput(country, 'abbr').getTemplate()).toContain('/text.html');
  });

  it('stores the option property matching the field suffix', function() {
    expect(getInput(segment).getFieldOptions().results).toEqual([{id: 1, text: 'First One'}]);
    expect(getInput(segment, 'name').getFieldOptions().results).toEqual([{id: 'first', text: 'First One'}]);
    expect(getInput(segment, 'label').getFieldOptions().results).toEqual([{id: 'First One', text: 'First One'}]);
  });

  it('never asks an autocomplete for a label', function() {
    expect(getInput(country).getAutocompleteKey()).toBe(null);
    expect(getInput(country, 'id').getAutocompleteKey()).toBe('id');
    expect(getInput(country, 'label').getAutocompleteKey()).toBe('name');
  });
});
