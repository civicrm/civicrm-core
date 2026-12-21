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
    CRM.api4Manager.clearCache();
    spyOn(CRM, 'url').and.callFake((path) => '/' + path);
    spyOn(CRM.$, 'post').and.callFake(makeJqXHR);
  });

  afterEach(function() {
    requests.forEach((r) => {
      if (r.deferred.state() === 'pending') {
        r.promise.abort();
      }
    });
    CRM.api4Manager.clearCache();
    jasmine.clock().uninstall();
  });

  it('formats single-call responses as arrayObject', async function() {
    const promise = CRM.api4('Contact', 'get', {limit: 1});
    jasmine.clock().tick(15);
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
      jasmine.clock().tick(15);
      expect(requests[0].data.index).toBe(0);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await p1;

      const p2 = CRM.api4('Contact', 'get', {limit: 1}, ['display_name']);
      jasmine.clock().tick(15);
      expect(requests[1].data.index).toEqual(['display_name']);
      requests[1].deferred.resolve({values: ['Alice']});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {limit: 1}, {index: 'name'});
      jasmine.clock().tick(15);
      expect(requests[2].data.index).toBe('name');
      requests[2].deferred.resolve({values: []});
      await p3;

      expect(console.warn).not.toHaveBeenCalled();
    });

    it('warns and falls back to index when given a plain object with unrecognized keys', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {name: 'title'});
      jasmine.clock().tick(15);
      expect(console.warn).toHaveBeenCalledTimes(1);
      expect(requests[0].data.index).toEqual({name: 'title'});
      requests[0].deferred.resolve({values: []});
      await p;
    });

    it('warns on non-numeric priority values', async function() {
      spyOn(console, 'warn');

      const p = CRM.api4('Contact', 'get', {limit: 1}, {priority: 'urgent'});
      jasmine.clock().tick(15);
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
      const r1 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 1}]});
      await r1;

      const w = CRM.api4([
        ['Contact', 'get', {}],
        ['Contact', 'update', {values: {first_name: 'Bob'}}]
      ]);
      requests[1].deferred.resolve([{values: []}, {values: []}]);
      await w;

      const r2 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {maxBatchSize: 1});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 1}]});
      await r2;
    });
  });

  describe('in-flight deduplication and TTL caching', function() {
    it('deduplicates concurrent read-only calls and caches for defaultCacheTtl (5 min)', async function() {
      const p1 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {maxBatchSize: 1});
      const p2 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {maxBatchSize: 1});
      const p3 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {maxBatchSize: 1, cache: false});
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
      const p5 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {maxBatchSize: 1});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 5}]});
      await p5;
    });

    it('uses Math.min when deduplicating calls with different TTLs', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 20}, {maxBatchSize: 1, cache: 10000});
      const p2 = CRM.api4('Contact', 'get', {id: 20}, {maxBatchSize: 1, cache: 500});
      expect(requests.length).toBe(1);

      requests[0].deferred.resolve({values: [{id: 20}]});
      await Promise.all([p1, p2]);

      jasmine.clock().tick(400);
      await CRM.api4('Contact', 'get', {id: 20});
      expect(requests.length).toBe(1);

      jasmine.clock().tick(101);
      const p3 = CRM.api4('Contact', 'get', {id: 20}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 20}]});
      await p3;
    });

    it('caches get, getFields, getActions, and chains of those actions by default', async function() {
      const calls = [
        ['Contact', 'get', {id: 1}],
        ['Contact', 'getFields', {action: 'create'}],
        ['Contact', 'getActions', {}],
        ['Contact', 'get', {chain: {fields: ['Email', 'getFields', {}]}}],
      ];
      const promises = [];
      calls.forEach((call) => {
        promises.push(CRM.api4(call[0], call[1], call[2], {maxBatchSize: 1}));
        promises.push(CRM.api4(call[0], call[1], call[2], {maxBatchSize: 1}));
      });
      // Identical calls are deduplicated, and requests are limited to 2 at a time
      expect(requests.length).toBe(2);
      requests[0].deferred.resolve({values: []});
      requests[1].deferred.resolve({values: []});
      expect(requests.length).toBe(4);
      requests[2].deferred.resolve({values: []});
      requests[3].deferred.resolve({values: []});
      await Promise.all(promises);

      // All are now served from cache
      await Promise.all(calls.map((call) => CRM.api4(call[0], call[1], call[2])));
      expect(requests.length).toBe(4);
    });

    it('does not cache other read-only actions by default, nor treat them as writes', async function() {
      const cached = CRM.api4('Contact', 'get', {id: 30}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 30}]});
      await cached;

      const calls = [
        ['Contact', 'autocomplete', {input: 'al'}],
        ['Contact', 'checkAccess', {action: 'create'}],
        ['SearchDisplay', 'run', {savedSearch: 'S'}],
        ['Contact', 'getLinks', {values: {id: 1}}],
        ['Contact', 'getDuplicates', {values: {first_name: 'A'}}],
        ['Contact', 'get', {chain: {related: ['Contact', 'autocomplete', {input: 'al'}]}}],
      ];
      const promises = [];
      calls.forEach((call) => {
        promises.push(CRM.api4(call[0], call[1], call[2]));
        promises.push(CRM.api4(call[0], call[1], call[2]));
      });
      jasmine.clock().tick(15);
      // Read-only calls are batched together, but the 12 calls are not deduplicated
      expect(requests.length).toBe(3);
      expect(requests[1].url).toBe('/civicrm/ajax/api4');
      expect(JSON.parse(requests[1].data.calls).length).toBe(10);
      expect(JSON.parse(requests[2].data.calls).length).toBe(2);
      requests[1].deferred.resolve(new Array(10).fill({values: []}));
      requests[2].deferred.resolve(new Array(2).fill({values: []}));
      await Promise.all(promises);

      // Nothing was cached: a repeat call triggers a new request
      const repeat = CRM.api4('Contact', 'autocomplete', {input: 'al'}, {maxBatchSize: 1});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: []});
      await repeat;

      // None of them cleared the cache
      await CRM.api4('Contact', 'get', {id: 30});
      expect(requests.length).toBe(4);
    });

    it('caches and deduplicates other read-only actions when the cache option is set', async function() {
      const s1 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'}, {maxBatchSize: 1, cache: true});
      const s2 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'}, {maxBatchSize: 1, cache: true});
      expect(requests.length).toBe(1);
      requests[0].deferred.resolve({values: [{id: 1}]});
      await Promise.all([s1, s2]);
      const s3 = await CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'}, {cache: true});
      expect(s3[0]).toEqual({id: 1});
      expect(requests.length).toBe(1);
    });

    it('lets the readOnly option override whether a call is treated as a write', async function() {
      spyOn(console, 'warn');
      const cached = CRM.api4('Contact', 'get', {id: 40}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 40}]});
      await cached;

      // Declared read-only: batched with other reads, cacheable on request, and does not clear the cache
      const r1 = CRM.api4('Afform', 'convert', {layout: 'a'}, {readOnly: true, cache: true});
      const r2 = CRM.api4('Afform', 'convert', {layout: 'b'}, {readOnly: true});
      jasmine.clock().tick(15);
      expect(requests.length).toBe(2);
      expect(JSON.parse(requests[1].data.calls)).toEqual([
        ['Afform', 'convert', {layout: 'a'}],
        ['Afform', 'convert', {layout: 'b'}],
      ]);
      requests[1].deferred.resolve([{values: []}, {values: []}]);
      await Promise.all([r1, r2]);
      await CRM.api4('Contact', 'get', {id: 40});
      await CRM.api4('Afform', 'convert', {layout: 'a'}, {readOnly: true, cache: true});
      expect(requests.length).toBe(2);

      // Declared not read-only: sent immediately, not cached, and clears the cache
      const w = CRM.api4('Contact', 'getAndModify', {}, {readOnly: false, cache: true});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: []});
      await w;
      const refetch = CRM.api4('Contact', 'get', {id: 40}, {maxBatchSize: 1});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 40}]});
      await refetch;
      expect(console.warn).not.toHaveBeenCalled();
    });

    it('treats a call with cache enabled as read-only', async function() {
      const cached = CRM.api4('Contact', 'get', {id: 41}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 41}]});
      await cached;

      // Cached, and does not clear the cache
      const r1 = CRM.api4('Afform', 'convert', {layout: 'a'}, {cache: true, maxBatchSize: 1});
      requests[1].deferred.resolve({values: []});
      await r1;
      await CRM.api4('Afform', 'convert', {layout: 'a'}, {cache: true, maxBatchSize: 1});
      await CRM.api4('Contact', 'get', {id: 41}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);
    });

    it('does not treat a call with cache disabled as read-only', async function() {
      for (const cache of [false, 0, -1]) {
        const sent = requests.length;
        const w1 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}}, {cache});
        const w2 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}}, {cache});
        // Sent immediately and separately
        expect(requests.length).toBe(sent + 2);
        requests[sent].deferred.resolve({values: []});
        requests[sent + 1].deferred.resolve({values: []});
        await Promise.all([w1, w2]);
      }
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
      const p1 = CRM.api4('Contact', 'get', {id: 9}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 9}]});
      await p1;

      // Clear via event
      CRM.$(window).trigger('crmPopupFormSuccess');
      const p2 = CRM.api4('Contact', 'get', {id: 9}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);

      // Write starts before p2 resolves; p2 must not populate cache
      const w = CRM.api4('Contact', 'delete', {where: [['id', '=', 9]]});
      expect(requests.length).toBe(3);

      requests[1].deferred.resolve({values: [{id: 9, stale: true}]});
      await p2;

      // A read that starts while write is in-flight and returns before write completes must also not cache
      const pDuringWrite = CRM.api4('Contact', 'get', {id: 9}, {maxBatchSize: 1});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 9, duringWrite: true}]});
      await pDuringWrite;

      requests[2].deferred.resolve({values: []});
      await w;

      const p3 = CRM.api4('Contact', 'get', {id: 9}, {maxBatchSize: 1});
      expect(requests.length).toBe(5);
      requests[4].deferred.resolve({values: [{id: 9, fresh: true}]});
      const r3 = await p3;
      expect(r3[0]).toEqual({id: 9, fresh: true});
    });

    it('prunes expired TTL entries on subsequent CRM.api4 calls', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 30}, {maxBatchSize: 1, cache: 100});
      requests[0].deferred.resolve({values: [{id: 30}]});
      await p1;

      jasmine.clock().tick(150);
      // Calling a different endpoint prunes expired entries from responseCache
      const p2 = CRM.api4('Tag', 'get', {id: 1}, {maxBatchSize: 1});
      requests[1].deferred.resolve({values: [{id: 1}]});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {id: 30}, {maxBatchSize: 1, cache: 100});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 30}]});
      await p3;
    });

    it('honors a shorter TTL when reading an existing cache entry', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 40}, {maxBatchSize: 1, cache: 60000});
      requests[0].deferred.resolve({values: [{id: 40, v: 1}]});
      await p1;

      jasmine.clock().tick(5000);
      // Caller with 10s TTL gets the 5s-old entry from cache
      const hit = await CRM.api4('Contact', 'get', {id: 40}, {cache: 10000});
      expect(requests.length).toBe(1);
      expect(hit[0].v).toBe(1);

      // Caller with 2s TTL rejects the 5s-old entry and fetches fresh data
      const p2 = CRM.api4('Contact', 'get', {id: 40}, {maxBatchSize: 1, cache: 2000});
      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 40, v: 2}]});
      expect((await p2)[0].v).toBe(2);
    });

    it('invalidates cache before element-level form-success listeners issue refresh reads', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 50}, {maxBatchSize: 1});
      requests[0].deferred.resolve({values: [{id: 50, v: 1}]});
      await p1;

      const $form = CRM.$('<div>').appendTo(document.body);
      let refreshPromise;
      $form.on('crmPopupFormSuccess', () => {
        refreshPromise = CRM.api4('Contact', 'get', {id: 50}, {maxBatchSize: 1});
      });
      $form.trigger('crmPopupFormSuccess');
      $form.remove();

      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 50, v: 2}]});
      expect((await refreshPromise)[0].v).toBe(2);
    });

    it('snapshots mutable params and multi-call payloads at invocation time', async function() {
      const params = {limit: 1};
      const p1 = CRM.api4('Contact', 'get', params);
      params.limit = 99;

      jasmine.clock().tick(15);
      expect(requests.length).toBe(1);
      expect(JSON.parse(requests[0].data.params)).toEqual({limit: 1});
      requests[0].deferred.resolve({values: [{id: 1}]});
      await p1;

      // Calling with {limit: 99} should not hit the {limit: 1} cache entry
      const p2 = CRM.api4('Contact', 'get', {limit: 99}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 2}]});
      await p2;

      const calls = {c: ['Contact', 'get', {limit: 1}]};
      const m = CRM.api4(calls);
      calls.c[2].limit = 500;
      expect(JSON.parse(requests[2].data.calls).c[2].limit).toBe(1);
      requests[2].deferred.resolve({c: {values: []}});
      await m;

      const idx = ['display_name'];
      const p3 = CRM.api4('Contact', 'get', {limit: 2}, idx);
      idx.push('id');
      jasmine.clock().tick(15);
      expect(requests[3].data.index).toEqual(['display_name']);
      requests[3].deferred.resolve({values: ['Alice']});
      await p3;
    });
  });

  describe('priority queue, auto-batching, and concurrency', function() {
    it('auto-batches default calls over defaultDelay (15ms) and isolates per-item results/errors', async function() {
      const p1 = CRM.api4('Contact', 'get', {limit: 1}, {index: 'id'});
      const p2 = CRM.api4('Tag', 'get', {limit: 2});
      expect(requests.length).toBe(0);

      jasmine.clock().tick(14);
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
      expect(Array.isArray(err)).toBe(false);
      expect(err.error_code).toBe(500);
      expect(err.error_message).toBe('Boom');
    });

    it('rejects each batched call with its own plain-object error when every call fails, or undefined when responseJSON is missing', async function() {
      const b1 = CRM.api4('Contact', 'get', {q: 1});
      const b2 = CRM.api4('Contact', 'get', {q: 2});
      jasmine.clock().tick(15);
      expect(requests.length).toBe(1);

      requests[0].deferred.reject({
        responseJSON: [
          {error_code: 500, error_message: 'First failed'},
          {error_code: 403, error_message: 'Second denied'}
        ]
      });

      const [err1, err2] = await Promise.all([expectRejection(b1), expectRejection(b2)]);
      expect(Array.isArray(err1)).toBe(false);
      expect(err1.error_code).toBe(500);
      expect(err1.error_message).toBe('First failed');
      expect(Array.isArray(err2)).toBe(false);
      expect(err2.error_code).toBe(403);
      expect(err2.error_message).toBe('Second denied');

      const b3 = CRM.api4('Contact', 'get', {q: 3});
      const b4 = CRM.api4('Contact', 'get', {q: 4});
      jasmine.clock().tick(15);
      requests[1].deferred.reject({});
      const [err3, err4] = await Promise.all([expectRejection(b3), expectRejection(b4)]);
      expect(err3).toBeUndefined();
      expect(err4).toBeUndefined();
    });

    it('processes highest numeric priority first with FIFO tie-breaking', async function() {
      // Occupy both concurrency slots with immediate single calls
      const blocker1 = CRM.api4('Contact', 'get', {id: 1}, {maxBatchSize: 1});
      const blocker2 = CRM.api4('Contact', 'get', {id: 2}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);

      // Queue items with different priorities while slots are full
      const low = CRM.api4('Contact', 'get', {id: 'low'}, {priority: -10, maxBatchSize: 1});
      const med1 = CRM.api4('Contact', 'get', {id: 'med1'}, {priority: 0, maxBatchSize: 1});
      const high = CRM.api4('Contact', 'get', {id: 'high'}, {priority: 5, maxBatchSize: 1});
      const med2 = CRM.api4('Contact', 'get', {id: 'med2'}, {priority: 0, maxBatchSize: 1});

      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);
      expect(JSON.parse(requests[2].data.params)).toEqual({id: 'high'});

      requests[1].deferred.resolve({values: [{id: 2}]});
      expect(requests.length).toBe(4);
      expect(JSON.parse(requests[3].data.params)).toEqual({id: 'med1'});

      requests[2].deferred.resolve({values: [{id: 'high'}]});
      expect(requests.length).toBe(5);
      expect(JSON.parse(requests[4].data.params)).toEqual({id: 'med2'});

      requests[3].deferred.resolve({values: [{id: 'med1'}]});
      expect(requests.length).toBe(6);
      expect(JSON.parse(requests[5].data.params)).toEqual({id: 'low'});

      requests[4].deferred.resolve({values: [{id: 'med2'}]});
      requests[5].deferred.resolve({values: [{id: 'low'}]});
      await Promise.all([blocker1, blocker2, low, med1, high, med2]);
    });

    it('respects lowest maxBatchSize among added items and lets delayed items ride along when any item is ready', async function() {
      // Item 1 is ready immediately (delay: 0), maxBatchSize: 10
      const p1 = CRM.api4('Contact', 'get', {id: 1}, {delay: 0});
      // Actually since CRM.api4 pumps synchronously on delay: 0, fill both concurrency slots first
      expect(requests.length).toBe(1);
      const blocker = CRM.api4('Contact', 'get', {id: 2}, {maxBatchSize: 1});
      expect(requests.length).toBe(2);

      // Now queue a ready-in-10ms item, a delayed-800ms item (can ride along), a maxBatchSize:2 item, and a 4th item
      const a = CRM.api4('Contact', 'get', {q: 'a'}, {delay: 10, maxBatchSize: 10});
      const b = CRM.api4('Contact', 'get', {q: 'b'}, {delay: 800, priority: -5, maxBatchSize: 2});
      const c = CRM.api4('Contact', 'get', {q: 'c'}, {delay: 800, priority: -10, maxBatchSize: 10});
      const d = CRM.api4('Contact', 'get', {q: 'd'}, {delay: 0, priority: -10, maxBatchSize: 1});

      // Free both slots; at t=10ms, `d` is ready (delay:0, priority:-10, maxBatchSize:1) and runs before `a` (delay:10ms)
      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);
      expect(JSON.parse(requests[2].data.params)).toEqual({q: 'd'});

      requests[1].deferred.resolve({values: [{id: 2}]});
      requests[2].deferred.resolve({values: [{q: 'd'}]});

      // Now tick 10ms -> `a` meets its delay! `b` (delay 800, maxBatchSize 2) joins `a`, lowering batch limit to 2, so `c` waits
      jasmine.clock().tick(10);
      expect(requests.length).toBe(4);
      expect(JSON.parse(requests[3].data.calls)).toEqual([
        ['Contact', 'get', {q: 'a'}],
        ['Contact', 'get', {q: 'b'}]
      ]);
      requests[3].deferred.resolve([{values: [{q: 'a'}]}, {values: [{q: 'b'}]}]);

      // `c` runs after its 800ms delay (790ms more)
      jasmine.clock().tick(790);
      expect(requests.length).toBe(5);
      expect(JSON.parse(requests[4].data.params)).toEqual({q: 'c'});
      requests[4].deferred.resolve({values: [{q: 'c'}]});

      await Promise.all([p1, blocker, a, b, c, d]);
    });

    it('splits batches into chunks of defaultBatchSize (10) after deduplication', async function() {
      const calls = [];
      for (let i = 0; i < 12; i++) {
        calls.push(CRM.api4('Contact', 'get', {n: i}));
      }
      calls.push(CRM.api4('Contact', 'get', {n: 0}));

      jasmine.clock().tick(15);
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
      const p1 = CRM.api4('Contact', 'get', {id: 1}, {maxBatchSize: 1});
      const p2 = CRM.api4('Contact', 'get', {id: 2}, {maxBatchSize: 1});
      const p3 = CRM.api4('Contact', 'get', {id: 3}, {maxBatchSize: 1});
      const p4 = CRM.api4('Contact', 'get', {id: 4}, {maxBatchSize: 1});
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
      const p = CRM.api4('Contact', 'get', {q: 1}, {delay: 800, signal: controller.signal});

      controller.abort();
      const err = await expectRejection(p);
      expect(err.name).toBe('AbortError');

      jasmine.clock().tick(1000);
      expect(requests.length).toBe(0);
    });

    it('aborts standalone in-flight jqXHR, but preserves shared jqXHR when other subscribers remain', async function() {
      const c1 = new AbortController();
      const standalone = CRM.api4('Contact', 'get', {a: 1}, {maxBatchSize: 1, signal: c1.signal});
      c1.abort();
      const err1 = await expectRejection(standalone);
      expect(err1.name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(true);

      const c2 = new AbortController();
      const shared1 = CRM.api4('Contact', 'get', {s: 1}, {maxBatchSize: 1, signal: c2.signal});
      const shared2 = CRM.api4('Contact', 'get', {s: 1}, {maxBatchSize: 1});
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
      jasmine.clock().tick(15);
      expect(requests.length).toBe(1);

      c1.abort();
      expect((await expectRejection(b1)).name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(false);

      c2.abort();
      expect((await expectRejection(b2)).name).toBe('AbortError');
      expect(requests[0].promise.aborted).toBe(true);
    });
  });
});
