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

  function flushPromises() {
    return Promise.resolve().then(() => Promise.resolve()).then(() => Promise.resolve());
  }

  async function expectRejection(promise) {
    let rejected = false;
    let error;
    try {
      await promise;
    }
    catch (err) {
      rejected = true;
      error = err;
    }
    expect(rejected).toBe(true);
    return error;
  }

  beforeEach(function() {
    requests = [];
    jasmine.clock().install();
    jasmine.clock().mockDate(new Date(1000000));
    CRM.apiManager.clearCache();
    spyOn(CRM, 'url').and.callFake((path) => '/' + path);
    spyOn(CRM.$, 'post').and.callFake(makeJqXHR);
  });

  afterEach(function() {
    requests.forEach((r) => {
      if (r.deferred.state() === 'pending') {
        r.promise.abort();
      }
    });
    CRM.apiManager.clearCache();
    jasmine.clock().uninstall();
  });

  it('formats single-call responses as arrayObject', async function() {
    const promise = CRM.api4('Contact', 'get', {limit: 1});
    jasmine.clock().tick(20);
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
      jasmine.clock().tick(20);
      expect(requests[0].data.index).toBe(0);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await p1;

      const p2 = CRM.api4('Contact', 'get', {limit: 1}, ['display_name']);
      jasmine.clock().tick(20);
      expect(requests[1].data.index).toEqual(['display_name']);
      requests[1].deferred.resolve({values: ['Alice']});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {limit: 1}, {index: 'name'});
      jasmine.clock().tick(20);
      expect(requests[2].data.index).toBe('name');
      requests[2].deferred.resolve({values: []});
      await p3;

      expect(console.warn).not.toHaveBeenCalled();
    });

    it('warns and falls back to index when given a plain object with unrecognized keys', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {name: 'title'});
      jasmine.clock().tick(20);
      expect(console.warn).toHaveBeenCalledTimes(1);
      expect(requests[0].data.index).toEqual({name: 'title'});
      requests[0].deferred.resolve({values: []});
      await p;
    });

    it('warns on out-of-bounds priority values', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {priority: 'urgent'});
      jasmine.clock().tick(20);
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

    it('invalidates cached reads when a multi-call contains a write', async function() {
      const r1 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {priority: 'high'});
      requests[0].deferred.resolve({values: [{id: 1}]});
      await r1;

      const w = CRM.api4([
        ['Contact', 'get', {}],
        ['Contact', 'update', {values: {first_name: 'Bob'}}]
      ]);
      requests[1].deferred.resolve([{values: []}, {values: []}]);
      await w;

      const r2 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {priority: 'high'});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 1}]});
      await r2;
    });
  });

  describe('in-flight deduplication and TTL caching', function() {
    it('deduplicates concurrent read-only calls and caches for defaultCacheTtl (5 min)', async function() {
      const p1 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {priority: 'high'});
      const p2 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {priority: 'high'});
      const p3 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {priority: 'high', cache: false});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve({values: [{id: 5}], count: 1});
      requests[1].deferred.resolve({values: [{id: 5, fresh: true}], count: 1});
      const [r1, r2, r3] = await Promise.all([p1, p2, p3]);
      expect(r1).not.toBe(r2);
      expect(r1[0]).not.toBe(r2[0]);
      expect(r1.count).toBe(1);
      expect(r2.count).toBe(1);
      r1[0].mutated = true;
      r1.count = 999;
      r1.push({id: 99});
      expect(r2[0]).toEqual({id: 5});
      expect(r2.count).toBe(1);
      expect(r2.length).toBe(1);
      expect(r3[0]).toEqual({id: 5, fresh: true});

      // Within 5 minutes, served from memory cache with isolated clone
      jasmine.clock().tick(299999);
      const r4 = await CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      expect(requests.length).toBe(2);
      expect(r4).not.toBe(r2);
      expect(r4[0]).toEqual({id: 5});

      // After 5 minutes, expired entry triggers a fresh request
      jasmine.clock().tick(2);
      const p5 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {priority: 'high'});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 5}]});
      await p5;
    });

    it('uses Math.min when deduplicating calls with different TTLs', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 20}, {priority: 'high', cache: 10000});
      const p2 = CRM.api4('Contact', 'get', {id: 20}, {priority: 'high', cache: 500});
      expect(requests.length).toBe(1);

      requests[0].deferred.resolve({values: [{id: 20}]});
      await Promise.all([p1, p2]);

      jasmine.clock().tick(400);
      await CRM.api4('Contact', 'get', {id: 20});
      expect(requests.length).toBe(1);

      jasmine.clock().tick(101);
      const p3 = CRM.api4('Contact', 'get', {id: 20}, {priority: 'high'});
      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 20}]});
      await p3;
    });

    it('treats autocomplete, checkAccess, SearchDisplay.run, and read-only chains as cacheable', async function() {
      const a1 = CRM.api4('Contact', 'autocomplete', {input: 'al'}, {priority: 'high'});
      const a2 = CRM.api4('Contact', 'autocomplete', {input: 'al'}, {priority: 'high'});
      const c1 = CRM.api4('Contact', 'checkAccess', {action: 'create'}, {priority: 'high'});
      const c2 = CRM.api4('Contact', 'checkAccess', {action: 'create'}, {priority: 'high'});
      const s1 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'}, {priority: 'high'});
      const s2 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'}, {priority: 'high'});
      const ch1 = CRM.api4('Contact', 'get', {chain: {emails: ['Email', 'get', {contact_id: '$id'}]}}, {priority: 'high'});
      const ch2 = CRM.api4('Contact', 'get', {chain: {emails: ['Email', 'get', {contact_id: '$id'}]}}, {priority: 'high'});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve({values: []});
      requests[1].deferred.resolve({values: []});
      expect(requests.length).toBe(4);

      requests[2].deferred.resolve({values: []});
      requests[3].deferred.resolve({values: []});
      await Promise.all([a1, a2, c1, c2, s1, s2, ch1, ch2]);
    });

    it('does not cache writes or get calls with non-get chained actions', async function() {
      const w1 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}});
      const w2 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}});
      const ch1 = CRM.api4('Contact', 'get', {chain: {note: ['Note', 'create', {entity_id: '$id'}]}});
      const ch2 = CRM.api4('Contact', 'get', {chain: {note: ['Note', 'create', {entity_id: '$id'}]}});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve({values: []});
      requests[1].deferred.resolve({values: []});
      expect(requests.length).toBe(4);

      requests[2].deferred.resolve({values: []});
      requests[3].deferred.resolve({values: []});
      await Promise.all([w1, w2, ch1, ch2]);
    });

    it('invalidates cache on write send and return, form success, and guards against stale reads during in-flight writes', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 9}, {priority: 'high'});
      requests[0].deferred.resolve({values: [{id: 9}]});
      await p1;

      // Clear via event
      CRM.$(window).trigger('crmPopupFormSuccess');
      const p2 = CRM.api4('Contact', 'get', {id: 9}, {priority: 'high'});
      expect(requests.length).toBe(2);

      // Write starts before p2 resolves; p2 must not populate cache
      const w = CRM.api4('Contact', 'delete', {where: [['id', '=', 9]]});
      expect(requests.length).toBe(3);

      requests[1].deferred.resolve({values: [{id: 9, stale: true}]});
      await p2;

      // A read that starts while write is in-flight and returns before write completes must also not cache
      const pDuringWrite = CRM.api4('Contact', 'get', {id: 9}, {priority: 'high'});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 9, duringWrite: true}]});
      await pDuringWrite;

      requests[2].deferred.resolve({values: []});
      await w;

      const p3 = CRM.api4('Contact', 'get', {id: 9}, {priority: 'high'});
      expect(requests.length).toBe(5);
      requests[4].deferred.resolve({values: [{id: 9, fresh: true}]});
      const r3 = await p3;
      expect(r3[0]).toEqual({id: 9, fresh: true});
    });

    it('prunes expired TTL entries on subsequent CRM.api4 calls', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 30}, {priority: 'high', cache: 100});
      requests[0].deferred.resolve({values: [{id: 30}]});
      await p1;

      jasmine.clock().tick(150);
      // Calling a different endpoint prunes expired entries from responseCache
      const p2 = CRM.api4('Tag', 'get', {id: 1}, {priority: 'high'});
      requests[1].deferred.resolve({values: [{id: 1}]});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {id: 30}, {priority: 'high', cache: 100});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 30}]});
      await p3;
    });
  });

  describe('priority queue, auto-batching, and concurrency', function() {
    it('auto-batches normal-priority calls over batchInterval and isolates per-item results/errors', async function() {
      const p1 = CRM.api4('Contact', 'get', {limit: 1}, {index: 'id'});
      const p2 = CRM.api4('Tag', 'get', {limit: 2});
      expect(requests.length).toBe(0);

      jasmine.clock().tick(19);
      expect(requests.length).toBe(0);

      jasmine.clock().tick(1);
      expect(requests.length).toBe(1);
      expect(requests[0].url).toBe('/civicrm/ajax/api4');
      expect(JSON.parse(requests[0].data.calls)).toEqual([
        ['Contact', 'get', {limit: 1}, 'id'],
        ['Tag', 'get', {limit: 2}]
      ]);

      requests[0].deferred.resolve([
        {values: [{id: 1}], count: 1},
        {error_code: 500, error_message: 'Boom'}
      ]);

      expect((await p1).count).toBe(1);
      const err = await expectRejection(p2);
      expect(err.error_code).toBe(500);
      expect(err.error_message).toBe('Boom');
    });

    it('rejects each batched call with its own error when every call fails, or undefined when responseJSON is missing', async function() {
      const b1 = CRM.api4('Contact', 'get', {q: 1});
      const b2 = CRM.api4('Contact', 'get', {q: 2});
      jasmine.clock().tick(20);
      expect(requests.length).toBe(1);

      requests[0].deferred.reject({
        responseJSON: [
          {error_code: 500, error_message: 'First failed'},
          {error_code: 403, error_message: 'Second denied'}
        ]
      });

      const [err1, err2] = await Promise.all([expectRejection(b1), expectRejection(b2)]);
      expect(err1.error_code).toBe(500);
      expect(err1.error_message).toBe('First failed');
      expect(err2.error_code).toBe(403);
      expect(err2.error_message).toBe('Second denied');

      const b3 = CRM.api4('Contact', 'get', {q: 3});
      const b4 = CRM.api4('Contact', 'get', {q: 4});
      jasmine.clock().tick(20);
      requests[1].deferred.reject({});
      const [err3, err4] = await Promise.all([expectRejection(b3), expectRejection(b4)]);
      expect(err3).toBeUndefined();
      expect(err4).toBeUndefined();
    });

    it('dispatches high-priority calls immediately without batching and prioritizes them ahead of normal/low', async function() {
      const low = CRM.api4('SearchDisplay', 'run', {display: 'low'}, {priority: 'low'});
      const h1 = CRM.api4('Contact', 'get', {id: 1}, {priority: 'high'});
      const h2 = CRM.api4('Contact', 'get', {id: 2}, {priority: 'high'});
      expect(requests.length).toBe(2);
      expect(requests[0].url).toBe('/civicrm/ajax/api4/Contact/get');
      expect(requests[1].url).toBe('/civicrm/ajax/api4/Contact/get');

      const h3 = CRM.api4('Contact', 'get', {id: 3}, {priority: 'high'});
      const n1 = CRM.api4('Tag', 'get', {id: 1});
      jasmine.clock().tick(20);
      expect(requests.length).toBe(2);

      // Slot opens -> h3 runs before n1
      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);
      expect(JSON.parse(requests[2].data.params)).toEqual({id: 3});

      // Next slot opens -> n1 runs; resolve h3 so a slot is free when low hits 800ms
      requests[1].deferred.resolve({values: [{id: 2}]});
      expect(requests.length).toBe(4);
      expect(requests[3].url).toBe('/civicrm/ajax/api4/Tag/get');

      requests[2].deferred.resolve({values: [{id: 3}]});
      jasmine.clock().tick(780);
      expect(requests.length).toBe(5);
      expect(requests[4].url).toBe('/civicrm/ajax/api4/SearchDisplay/run');

      requests[3].deferred.resolve({values: [{id: 1}]});
      requests[4].deferred.resolve({values: [], count: 9});

      await Promise.all([h1, h2, h3, n1]);
      expect((await low).count).toBe(9);
    });

    it('splits batches into chunks of maxBatchSize (10) after deduplication', async function() {
      const calls = [];
      for (let i = 0; i < 12; i++) {
        calls.push(CRM.api4('Contact', 'get', {n: i}));
      }
      calls.push(CRM.api4('Contact', 'get', {n: 0}));

      jasmine.clock().tick(20);
      expect(requests.length).toBe(2);
      expect(JSON.parse(requests[0].data.calls).length).toBe(10);
      expect(JSON.parse(requests[1].data.calls).length).toBe(2);

      requests[0].deferred.resolve(Array.from({length: 10}, (_, i) => ({values: [{n: i}]})));
      requests[1].deferred.resolve([{values: [{n: 10}]}, {values: [{n: 11}]}]);

      const results = await Promise.all(calls);
      expect(results[12][0]).toEqual({n: 0});
      expect(results[12]).not.toBe(results[0]);
      expect(results[11][0]).toEqual({n: 11});
    });

    it('caps concurrent HTTP requests at maxConcurrent (2)', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 1}, {priority: 'high'});
      const p2 = CRM.api4('Contact', 'get', {id: 2}, {priority: 'high'});
      const p3 = CRM.api4('Contact', 'get', {id: 3}, {priority: 'high'});
      const p4 = CRM.api4('Contact', 'get', {id: 4}, {priority: 'high'});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);

      requests[1].deferred.reject({responseJSON: {error_code: 500, error_message: 'Fail'}});
      expect(requests.length).toBe(4);

      requests[2].deferred.resolve({values: [{id: 3}]});
      requests[3].deferred.resolve({values: [{id: 4}]});

      expect((await p1)[0]).toEqual({id: 1});
      expect((await expectRejection(p2)).error_message).toBe('Fail');
      expect((await p3)[0]).toEqual({id: 3});
      expect((await p4)[0]).toEqual({id: 4});
    });
  });

  describe('AbortSignal', function() {
    it('rejects immediately if signal is already aborted', async function() {
      const controller = new AbortController();
      controller.abort();

      const err = await expectRejection(CRM.api4('Contact', 'get', {}, {signal: controller.signal}));
      expect(err instanceof DOMException).toBe(true);
      expect(err.name).toBe('AbortError');
      expect(requests.length).toBe(0);
    });

    it('removes aborted call from pendingQueue before send', async function() {
      const controller = new AbortController();
      const p = CRM.api4('Contact', 'get', {q: 1}, {priority: 'low', signal: controller.signal});

      controller.abort();
      const err = await expectRejection(p);
      expect(err.name).toBe('AbortError');

      jasmine.clock().tick(1000);
      expect(requests.length).toBe(0);
    });

    it('aborts standalone in-flight jqXHR, but preserves shared jqXHR when other subscribers remain', async function() {
      const c1 = new AbortController();
      const standalone = CRM.api4('Contact', 'get', {a: 1}, {priority: 'high', signal: c1.signal});
      c1.abort();
      const err1 = await expectRejection(standalone);
      expect(err1.name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(true);

      const c2 = new AbortController();
      const shared1 = CRM.api4('Contact', 'get', {s: 1}, {priority: 'high', signal: c2.signal});
      const shared2 = CRM.api4('Contact', 'get', {s: 1}, {priority: 'high'});
      c2.abort();
      const err2 = await expectRejection(shared1);
      expect(err2.name).toBe('AbortError');
      expect(requests[1].promise.aborted).toBe(false);

      requests[1].deferred.resolve({values: [{id: 99}]});
      await flushPromises();
      expect((await shared2)[0]).toEqual({id: 99});
    });

    it('aborts an in-flight batch jqXHR only when all items in the batch are aborted', async function() {
      const c1 = new AbortController();
      const c2 = new AbortController();
      const b1 = CRM.api4('Contact', 'get', {b: 1}, {signal: c1.signal});
      const b2 = CRM.api4('Contact', 'get', {b: 2}, {signal: c2.signal});
      jasmine.clock().tick(20);
      expect(requests.length).toBe(1);

      c1.abort();
      expect((await expectRejection(b1)).name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(false);

      c2.abort();
      expect((await expectRejection(b2)).name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(true);
    });
  });

  describe('function params', function() {
    it('evaluates function params at send time and rejects only the caller that throws', async function() {
      let dynamicLimit = 1;
      const b1 = CRM.api4('Contact', 'get', () => ({limit: dynamicLimit}), {priority: 'low'});
      const b2 = CRM.api4('Contact', 'get', () => {
        throw new Error('cancelled');
      }, {priority: 'low'});
      dynamicLimit = 5;

      jasmine.clock().tick(800);
      expect(requests.length).toBe(1);
      expect(requests[0].url).toBe('/civicrm/ajax/api4/Contact/get');
      expect(JSON.parse(requests[0].data.params)).toEqual({limit: 5});

      requests[0].deferred.resolve({values: [{id: 7}]});
      expect((await b1)[0]).toEqual({id: 7});
      const err = await expectRejection(b2);
      expect(err.message).toBe('cancelled');
    });

    it('supports function params and config passthrough in Angular crmApi4 wrapper', function() {
      module('api4');
      let crmApi4, $rootScope;
      inject(function(_crmApi4_, _$rootScope_) {
        crmApi4 = _crmApi4_;
        $rootScope = _$rootScope_;
      });

      const backendSpy = jasmine.createSpy('backend').and.callFake((entity, action, params, config) => {
        const resolved = typeof params === 'function' ? params() : params;
        expect(resolved).toEqual({where: [['id', '=', 1]]});
        expect(resolved.$$hashKey).toBeUndefined();
        expect(config).toEqual({priority: 'low'});
        return Promise.resolve([{id: 1}]);
      });
      crmApi4.backend = backendSpy;

      let result;
      crmApi4('Contact', 'get', () => ({where: [['id', '=', 1]], $$hashKey: 'object:1'}), {priority: 'low'})
        .then((res) => { result = res; });
      expect(backendSpy).toHaveBeenCalledTimes(1);
      $rootScope.$digest();
      return Promise.resolve().then(() => {
        $rootScope.$digest();
        expect(result).toEqual([{id: 1}]);
      });
    });
  });
});
