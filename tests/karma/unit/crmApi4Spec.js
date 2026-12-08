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

  // Flush microtasks queued by native Promises
  async function flushPromises() {
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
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
    CRM.$(window).trigger('crmFormSuccess');
    spyOn(CRM, 'url').and.callFake((path) => '/' + path);
    spyOn(CRM.$, 'post').and.callFake(makeJqXHR);
  });

  afterEach(function() {
    requests.forEach((r) => {
      if (r.deferred.state() === 'pending') {
        r.promise.abort();
      }
    });
    CRM.$(window).trigger('crmFormSuccess');
    jasmine.clock().uninstall();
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
    it('accepts scalar and array index values without warning', async function() {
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
      const r1 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {cache: true});
      requests[0].deferred.resolve({values: [{id: 1}]});
      await r1;

      const w = CRM.api4([
        ['Contact', 'get', {}],
        ['Contact', 'update', {values: {first_name: 'Bob'}}]
      ]);
      requests[1].deferred.resolve([{values: []}, {values: []}]);
      await w;

      const r2 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]}, {cache: true});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 1}]});
      await r2;
    });
  });

  describe('in-flight deduplication and TTL caching', function() {
    it('deduplicates concurrent read-only calls by default without retaining after completion', async function() {
      const p1 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      const p2 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      const p3 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]}, {cache: false});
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

      // Default cache: 0 does not retain after completion
      const p4 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 5}]});
      await p4;
    });

    it('treats autocomplete, checkAccess, SearchDisplay.run, and read-only chains as cacheable', async function() {
      const a1 = CRM.api4('Contact', 'autocomplete', {input: 'al'});
      const a2 = CRM.api4('Contact', 'autocomplete', {input: 'al'});
      const c1 = CRM.api4('Contact', 'checkAccess', {action: 'create'});
      const c2 = CRM.api4('Contact', 'checkAccess', {action: 'create'});
      const s1 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'});
      const s2 = CRM.api4('SearchDisplay', 'run', {savedSearch: 'S'});
      const ch1 = CRM.api4('Contact', 'get', {chain: {emails: ['Email', 'get', {contact_id: '$id'}]}});
      const ch2 = CRM.api4('Contact', 'get', {chain: {emails: ['Email', 'get', {contact_id: '$id'}]}});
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

    it('caches for 60000ms with cache: true and for custom ms with numeric cache', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 1}, {cache: true});
      requests[0].deferred.resolve({values: [{id: 1}], count: 1});
      await p1;

      jasmine.clock().tick(59999);
      const p2 = await CRM.api4('Contact', 'get', {id: 1}, {cache: true});
      expect(requests.length).toBe(1);
      expect(p2.count).toBe(1);

      jasmine.clock().tick(2);
      const p3 = CRM.api4('Contact', 'get', {id: 1}, {cache: true});
      expect(requests.length).toBe(2);
      requests[1].deferred.resolve({values: [{id: 1}]});
      await p3;

      const m1 = CRM.api4('Contact', 'get', {id: 2}, {cache: 500});
      requests[2].deferred.resolve({values: [{id: 2}]});
      await m1;

      jasmine.clock().tick(400);
      await CRM.api4('Contact', 'get', {id: 2}, {cache: 500});
      expect(requests.length).toBe(3);

      jasmine.clock().tick(200);
      const m2 = CRM.api4('Contact', 'get', {id: 2}, {cache: 500});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 2}]});
      await m2;
    });

    it('gives each TTL-cached hit an isolated copy so caller mutations do not leak', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 11}, {cache: true});
      requests[0].deferred.resolve({values: [{id: 11, name: 'Alice'}], count: 1});
      const r1 = await p1;
      r1[0].name = 'Mutated';
      r1.count = 999;
      r1.push({id: 99});

      const r2 = await CRM.api4('Contact', 'get', {id: 11}, {cache: true});
      expect(requests.length).toBe(1);
      expect(r2).not.toBe(r1);
      expect(r2.count).toBe(1);
      expect(r2.length).toBe(1);
      expect(r2[0]).toEqual({id: 11, name: 'Alice'});

      r2[0].name = 'AlsoMutated';
      const r3 = await CRM.api4('Contact', 'get', {id: 11}, {cache: true});
      expect(r3).not.toBe(r2);
      expect(r3[0]).toEqual({id: 11, name: 'Alice'});
    });

    it('invalidates cache on writes, form success events, and guards against stale in-flight writes', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 9}, {cache: true});
      requests[0].deferred.resolve({values: [{id: 9}]});
      await p1;

      // In-flight read started before crmPopupFormSuccess must not populate responseCache
      CRM.$(window).trigger('crmPopupFormSuccess');
      const p2 = CRM.api4('Contact', 'get', {id: 9}, {cache: true});
      expect(requests.length).toBe(2);

      const w = CRM.api4('Contact', 'delete', {where: [['id', '=', 9]]});
      expect(requests.length).toBe(3);

      requests[1].deferred.resolve({values: [{id: 9, stale: true}]});
      requests[2].deferred.resolve({values: []});
      await Promise.all([p2, w]);

      const p3 = CRM.api4('Contact', 'get', {id: 9}, {cache: true});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 9, fresh: true}]});
      const r3 = await p3;
      expect(r3[0]).toEqual({id: 9, fresh: true});
    });
  });

  describe('delayed batching', function() {
    it('batches calls with delay: true (800ms) and shortens timer for smaller numeric values', async function() {
      const b1 = CRM.api4('SearchDisplay', 'run', () => ({display: 'a'}), {delay: true, index: 'id'});
      const b2 = CRM.api4('SearchDisplay', 'run', () => ({display: 'b'}), {delay: 100});
      expect(requests.length).toBe(0);

      jasmine.clock().tick(99);
      expect(requests.length).toBe(0);

      jasmine.clock().tick(1);
      expect(requests.length).toBe(1);
      expect(requests[0].url).toBe('/civicrm/ajax/api4');
      expect(JSON.parse(requests[0].data.calls)).toEqual([
        ['SearchDisplay', 'run', {display: 'a'}, 'id'],
        ['SearchDisplay', 'run', {display: 'b'}]
      ]);

      requests[0].deferred.resolve([
        {values: [{id: 1}], count: 1},
        {error_code: 500, error_message: 'Boom'}
      ]);

      expect((await b1).count).toBe(1);
      const err = await expectRejection(b2);
      expect(err.error_code).toBe(500);
      expect(err.error_message).toBe('Boom');
    });

    it('rejects each delayed call with its own error when every call in the batch fails', async function() {
      const b1 = CRM.api4('Contact', 'get', {q: 1}, {delay: 50});
      const b2 = CRM.api4('Contact', 'get', {q: 2}, {delay: 50});

      jasmine.clock().tick(50);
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
    });

    it('rejects all delayed calls with undefined when responseJSON is undefined', async function() {
      const b1 = CRM.api4('Contact', 'get', {q: 1}, {delay: 50});
      const b2 = CRM.api4('Contact', 'get', {q: 2}, {delay: 50});

      jasmine.clock().tick(50);
      expect(requests.length).toBe(1);

      requests[0].deferred.reject({});

      const [err1, err2] = await Promise.all([expectRejection(b1), expectRejection(b2)]);
      expect(err1).toBeUndefined();
      expect(err2).toBeUndefined();
    });

    it('rejects only the caller whose lazy params function throws', async function() {
      const b1 = CRM.api4('Contact', 'get', () => ({limit: 1}), {delay: 50});
      const b2 = CRM.api4('Contact', 'get', () => {
        throw new Error('cancelled');
      }, {delay: 50});

      jasmine.clock().tick(50);
      expect(requests.length).toBe(1);
      expect(JSON.parse(requests[0].data.calls)).toEqual([['Contact', 'get', {limit: 1}]]);

      requests[0].deferred.resolve([{values: [{id: 7}]}]);
      expect((await b1)[0]).toEqual({id: 7});
      const err = await expectRejection(b2);
      expect(err.message).toBe('cancelled');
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

    it('removes aborted call from delayed queue before send', async function() {
      const controller = new AbortController();
      const p = CRM.api4('Contact', 'get', {q: 1}, {delay: 100, signal: controller.signal});

      controller.abort();
      const err = await expectRejection(p);
      expect(err instanceof DOMException).toBe(true);
      expect(err.name).toBe('AbortError');

      jasmine.clock().tick(200);
      expect(requests.length).toBe(0);
    });

    it('aborts standalone in-flight jqXHR, but preserves shared jqXHR when other subscribers remain', async function() {
      const c1 = new AbortController();
      const standalone = CRM.api4('Contact', 'get', {a: 1}, {signal: c1.signal});
      c1.abort();
      const err1 = await expectRejection(standalone);
      expect(err1 instanceof DOMException).toBe(true);
      expect(requests[0].promise.aborted).toBe(true);

      const c2 = new AbortController();
      const shared1 = CRM.api4('Contact', 'get', {s: 1}, {signal: c2.signal});
      const shared2 = CRM.api4('Contact', 'get', {s: 1});
      c2.abort();
      const err2 = await expectRejection(shared1);
      expect(err2 instanceof DOMException).toBe(true);
      expect(requests[1].promise.aborted).toBe(false);

      requests[1].deferred.resolve({values: [{id: 99}]});
      await flushPromises();
      expect((await shared2)[0]).toEqual({id: 99});
    });
  });

  describe('concurrency and batch limits', function() {
    it('limits concurrent in-flight HTTP requests to 2', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 1});
      const p2 = CRM.api4('Contact', 'get', {id: 2});
      const p3 = CRM.api4('Contact', 'get', {id: 3});
      const p4 = CRM.api4('Contact', 'get', {id: 4});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);

      requests[1].deferred.reject({responseJSON: {error_code: 500, error_message: 'Fail'}});
      expect(requests.length).toBe(4);

      requests[2].deferred.resolve({values: [{id: 3}]});
      requests[3].deferred.resolve({values: [{id: 4}]});

      expect((await p1)[0]).toEqual({id: 1});
      const err2 = await expectRejection(p2);
      expect(err2.error_message).toBe('Fail');
      expect((await p3)[0]).toEqual({id: 3});
      expect((await p4)[0]).toEqual({id: 4});
    });

    it('prioritizes immediate requests over queued delayed batch chunks', async function() {
      const delayed = [];
      for (let i = 0; i < 21; i++) {
        delayed.push(CRM.api4('Contact', 'get', {n: i}, {delay: 50}));
      }
      jasmine.clock().tick(50);
      // 21 calls split into 10, 10, 1; first 2 batches start immediately
      expect(requests.length).toBe(2);

      const fg = CRM.api4('Contact', 'get', {fg: true});
      expect(requests.length).toBe(2);

      requests[0].deferred.resolve(Array.from({length: 10}, (_, i) => ({values: [{n: i}]})));
      expect(requests.length).toBe(3);
      expect(requests[2].url).toBe('/civicrm/ajax/api4/Contact/get');

      requests[2].deferred.resolve({values: [{fg: true}]});
      expect(requests.length).toBe(4);
      expect(requests[3].url).toBe('/civicrm/ajax/api4');
      expect(JSON.parse(requests[3].data.calls).length).toBe(1);

      requests[1].deferred.resolve(Array.from({length: 10}, (_, i) => ({values: [{n: i + 10}]})));
      requests[3].deferred.resolve([{values: [{n: 20}]}]);

      expect((await fg)[0]).toEqual({fg: true});
      const results = await Promise.all(delayed);
      expect(results[0][0]).toEqual({n: 0});
      expect(results[20][0]).toEqual({n: 20});
    });

    it('splits delayed calls into batches of at most 10 after deduplication', async function() {
      const calls = [];
      for (let i = 0; i < 12; i++) {
        calls.push(CRM.api4('Contact', 'get', {n: i}, {delay: 50}));
      }
      // Duplicate of n: 0 should deduplicate into batch 1 rather than creating a 13th call
      calls.push(CRM.api4('Contact', 'get', {n: 0}, {delay: 50}));

      jasmine.clock().tick(50);
      expect(requests.length).toBe(2);
      expect(JSON.parse(requests[0].data.calls).length).toBe(10);
      expect(JSON.parse(requests[1].data.calls).length).toBe(2);

      requests[0].deferred.resolve(Array.from({length: 10}, (_, i) => ({values: [{n: i}]})));
      requests[1].deferred.resolve([{values: [{n: 10}]}, {values: [{n: 11}]}]);

      const results = await Promise.all(calls);
      expect(results[12][0]).toEqual({n: 0});
      expect(results[12]).not.toBe(results[0]);
      expect(results[12][0]).not.toBe(results[0][0]);
      results[0][0].mutated = true;
      expect(results[12][0].mutated).toBeUndefined();
      expect(results[11][0]).toEqual({n: 11});
    });

    it('handles AbortSignal for queued immediate calls and queued/in-flight batch chunks', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 1});
      const p2 = CRM.api4('Contact', 'get', {id: 2});
      const c3 = new AbortController();
      const p3 = CRM.api4('Contact', 'get', {id: 3}, {signal: c3.signal});
      expect(requests.length).toBe(2);

      c3.abort();
      const err3 = await expectRejection(p3);
      expect(err3.name).toBe('AbortError');

      // Resolving p1 should not send the aborted p3; p4 should take the slot and p3 should not be inFlightCached
      const p4 = CRM.api4('Contact', 'get', {id: 4});
      requests[0].deferred.resolve({values: [{id: 1}]});
      expect(requests.length).toBe(3);
      expect(JSON.parse(requests[2].data.params)).toEqual({id: 4});

      requests[1].deferred.resolve({values: [{id: 2}]});
      requests[2].deferred.resolve({values: [{id: 4}]});
      await Promise.all([p1, p2, p4]);

      // Batch chunk abort: 12 delayed calls -> chunk 1 (10) + chunk 2 (2), with 2 in-flight slots occupied
      const blocker1 = CRM.api4('Contact', 'get', {b: 1});
      const blocker2 = CRM.api4('Contact', 'get', {b: 2});
      const controllers = [];
      const delayed = [];
      for (let i = 0; i < 12; i++) {
        const c = new AbortController();
        controllers.push(c);
        delayed.push(CRM.api4('Contact', 'get', {batch: i}, {delay: 50, signal: c.signal}));
      }
      jasmine.clock().tick(50);
      expect(requests.length).toBe(5);

      // Abort all 2 items in chunk 2 while chunk 2 is still queued
      controllers[10].abort();
      controllers[11].abort();
      expect((await expectRejection(delayed[10])).name).toBe('AbortError');
      expect((await expectRejection(delayed[11])).name).toBe('AbortError');

      requests[3].deferred.resolve({values: [{b: 1}]});
      requests[4].deferred.resolve({values: [{b: 2}]});
      await Promise.all([blocker1, blocker2]);

      // Chunk 1 starts; chunk 2 had all items aborted so only 1 batch request is sent (requests[5])
      expect(requests.length).toBe(6);
      expect(JSON.parse(requests[5].data.calls).length).toBe(10);

      // Aborting all items in the in-flight chunk aborts its jqXHR
      for (let i = 0; i < 10; i++) {
        controllers[i].abort();
      }
      expect(requests[5].promise.aborted).toBe(true);
      await Promise.all(delayed.slice(0, 10).map((p) => expectRejection(p)));
    });
  });
});
