'use strict';
/* global AbortController, DOMException */

describe('CRM.api4', function() {
  let requests;

  function makeJqXHR(url, data) {
    const deferred = CRM.$.Deferred();
    const promise = deferred.promise();
    promise.aborted = false;
    promise.abort = function() {
      promise.aborted = true;
      deferred.reject({responseJSON: {error_message: 'aborted'}});
    };
    requests.push({url, data, deferred, promise});
    return promise;
  }

  beforeEach(function() {
    requests = [];
    spyOn(CRM, 'url').and.callFake((path) => '/' + path);
    spyOn(CRM.$, 'post').and.callFake(makeJqXHR);
  });

  afterEach(function() {
    requests.forEach((r) => {
      if (r.deferred.state() === 'pending') {
        r.promise.abort();
      }
    });
  });

  it('formats single-call responses as arrayObject', async function() {
    const promise = CRM.api4('Contact', 'get', {limit: 1});
    expect(requests.length).toBe(1);
    expect(requests[0].url).toBe('/civicrm/ajax/api4/Contact/get');
    expect(JSON.parse(requests[0].data.params)).toEqual({limit: 1});

    requests[0].deferred.resolve({values: [{id: 10}], count: 42});
    const result = await promise;
    expect(Array.isArray(result)).toBe(true);
    expect(result.length).toBe(1);
    expect(result[0]).toEqual({id: 10});
    expect(result.count).toBe(42);
  });

  describe('config / index normalization', function() {
    it('accepts scalar, array, and config.index values without warning', async function() {
      spyOn(console, 'warn');

      const p1 = CRM.api4('Contact', 'get', {limit: 1}, 0);
      expect(requests[0].data.index).toBe(0);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await p1;

      const p2 = CRM.api4('Contact', 'get', {limit: 1}, ['display_name']);
      expect(requests[1].data.index).toEqual(['display_name']);
      requests[1].deferred.resolve({values: ['Alice']});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {limit: 1}, {index: 'name'});
      expect(requests[2].data.index).toBe('name');
      requests[2].deferred.resolve({values: []});
      await p3;

      expect(console.warn).not.toHaveBeenCalled();
    });

    it('warns and falls back to index when given a plain object with unrecognized keys', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {name: 'title'});
      expect(console.warn).toHaveBeenCalledTimes(1);
      expect(requests[0].data.index).toEqual({name: 'title'});
      requests[0].deferred.resolve({values: []});
      await p;
    });

    it('warns on out-of-bounds priority values', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {priority: 'urgent'});
      expect(console.warn).toHaveBeenCalledTimes(1);
      requests[0].deferred.resolve({values: []});
      await p;
    });
  });

  describe('multi-call mode', function() {
    it('sends calls bundle and formats each result', async function() {
      const p = CRM.api4({
        contacts: ['Contact', 'get', {limit: 1}],
        tags: ['Tag', 'get', {limit: 2}]
      });
      expect(requests.length).toBe(1);
      expect(requests[0].url).toBe('/civicrm/ajax/api4');
      requests[0].deferred.resolve({
        contacts: {values: [{id: 1}], count: 1},
        tags: {values: [{id: 2}, {id: 3}], count: 2}
      });

      const res = await p;
      expect(res.contacts.count).toBe(1);
      expect(res.tags.length).toBe(2);
    });
  });
});
