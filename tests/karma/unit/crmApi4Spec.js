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

    it('invalidates cached reads when a multi-call contains a write', async function() {
      const r1 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]});
      requests[0].deferred.resolve({values: [{id: 1}]});
      await r1;

      const w = CRM.api4([
        ['Contact', 'get', {}],
        ['Contact', 'update', {values: {first_name: 'Bob'}}]
      ]);
      requests[1].deferred.resolve([{values: []}, {values: []}]);
      await w;

      const r2 = CRM.api4('Contact', 'get', {where: [['id', '=', 1]]});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 1}]});
      await r2;
    });
  });

  describe('in-flight deduplication and TTL caching', function() {
    it('deduplicates concurrent read-only calls and caches for defaultCacheTtl (5 min)', async function() {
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

      // Within 5 minutes, served from memory cache with isolated clone
      jasmine.clock().tick(299999);
      const r4 = await CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      expect(requests.length).toBe(2);
      expect(r4).not.toBe(r2);
      expect(r4[0]).toEqual({id: 5});

      // After 5 minutes, expired entry triggers a fresh request
      jasmine.clock().tick(2);
      const p5 = CRM.api4('Contact', 'get', {where: [['id', '=', 5]]});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 5}]});
      await p5;
    });

    it('uses Math.min when deduplicating calls with different TTLs', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 20}, {cache: 10000});
      const p2 = CRM.api4('Contact', 'get', {id: 20}, {cache: 500});
      expect(requests.length).toBe(1);

      requests[0].deferred.resolve({values: [{id: 20}]});
      await Promise.all([p1, p2]);

      jasmine.clock().tick(400);
      await CRM.api4('Contact', 'get', {id: 20});
      expect(requests.length).toBe(1);

      jasmine.clock().tick(101);
      const p3 = CRM.api4('Contact', 'get', {id: 20});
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
        promises.push(CRM.api4(call[0], call[1], call[2]));
        promises.push(CRM.api4(call[0], call[1], call[2]));
      });
      // Identical calls are deduplicated
      expect(requests.length).toBe(4);
      requests.forEach((r) => r.deferred.resolve({values: []}));
      await Promise.all(promises);

      // All are now served from cache
      await Promise.all(calls.map((call) => CRM.api4(call[0], call[1], call[2])));
      expect(requests.length).toBe(4);
    });

    it('does not cache other read-only actions by default, nor treat them as writes', async function() {
      const cached = CRM.api4('Contact', 'get', {id: 30});
      requests[0].deferred.resolve({values: [{id: 30}]});
      await cached;

      const calls = [
        ['Contact', 'autocomplete', {input: 'al'}],
        ['Contact', 'checkAccess', {action: 'create'}],
        ['SearchDisplay', 'run', {savedSearch: 'S'}],
        ['Contact', 'getLinks', {values: {id: 1}}],
        ['Contact', 'get', {chain: {related: ['Contact', 'autocomplete', {input: 'al'}]}}],
      ];
      for (const call of calls) {
        const sent = requests.length;
        const promises = [CRM.api4(call[0], call[1], call[2]), CRM.api4(call[0], call[1], call[2])];
        expect(requests.length).toBe(sent + 2);
        requests.slice(sent).forEach((r) => r.deferred.resolve({values: []}));
        await Promise.all(promises);
      }

      // None of them cleared the cache
      const sent = requests.length;
      await CRM.api4('Contact', 'get', {id: 30});
      expect(requests.length).toBe(sent);
    });

    it('lets the readOnly option override whether a call is treated as a write', async function() {
      spyOn(console, 'warn');
      const cached = CRM.api4('Contact', 'get', {id: 40});
      requests[0].deferred.resolve({values: [{id: 40}]});
      await cached;

      // Declared read-only: does not clear the cache
      const r = CRM.api4('Afform', 'convert', {layout: 'a'}, {readOnly: true});
      requests[1].deferred.resolve({values: []});
      await r;
      await CRM.api4('Contact', 'get', {id: 40});
      expect(requests.length).toBe(2);

      // Declared not read-only: not cached, and clears the cache
      const w = CRM.api4('Contact', 'getAndModify', {}, {readOnly: false, cache: true});
      requests[2].deferred.resolve({values: []});
      await w;
      const refetch = CRM.api4('Contact', 'get', {id: 40});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 40}]});
      await refetch;
      expect(console.warn).not.toHaveBeenCalled();
    });

    it('treats a call with cache enabled as read-only', async function() {
      const cached = CRM.api4('Contact', 'get', {id: 41});
      requests[0].deferred.resolve({values: [{id: 41}]});
      await cached;

      // Cached, and does not clear the cache
      const r1 = CRM.api4('Afform', 'convert', {layout: 'a'}, {cache: true});
      requests[1].deferred.resolve({values: []});
      await r1;
      await CRM.api4('Afform', 'convert', {layout: 'a'}, {cache: true});
      await CRM.api4('Contact', 'get', {id: 41});
      expect(requests.length).toBe(2);
    });

    it('does not cache writes or get calls with non-get chained actions', async function() {
      const w1 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}});
      const w2 = CRM.api4('Contact', 'create', {values: {first_name: 'A'}});
      const ch1 = CRM.api4('Contact', 'get', {chain: {note: ['Note', 'create', {entity_id: '$id'}]}});
      const ch2 = CRM.api4('Contact', 'get', {chain: {note: ['Note', 'create', {entity_id: '$id'}]}});
      expect(requests.length).toBe(4);

      requests.forEach((r) => r.deferred.resolve({values: []}));
      await Promise.all([w1, w2, ch1, ch2]);
    });

    it('invalidates cache on write send and return, form success, and guards against stale reads during in-flight writes', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 9});
      requests[0].deferred.resolve({values: [{id: 9}]});
      await p1;

      // Clear via event
      CRM.$(window).trigger('crmPopupFormSuccess');
      const p2 = CRM.api4('Contact', 'get', {id: 9});
      expect(requests.length).toBe(2);

      // Write starts before p2 resolves; p2 must not populate cache either during write or after
      const w = CRM.api4('Contact', 'delete', {where: [['id', '=', 9]]});
      expect(requests.length).toBe(3);

      // Even if a read starts while write is in-flight and returns before write completes, it must not cache
      const pDuringWrite = CRM.api4('Contact', 'get', {id: 9});
      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({values: [{id: 9, duringWrite: true}]});
      await pDuringWrite;

      requests[1].deferred.resolve({values: [{id: 9, stale: true}]});
      requests[2].deferred.resolve({values: []});
      await Promise.all([p2, w]);

      const p3 = CRM.api4('Contact', 'get', {id: 9});
      expect(requests.length).toBe(5);
      requests[4].deferred.resolve({values: [{id: 9, fresh: true}]});
      const r3 = await p3;
      expect(r3[0]).toEqual({id: 9, fresh: true});
    });

    it('prunes expired TTL entries on subsequent CRM.api4 calls', async function() {
      const p1 = CRM.api4('Contact', 'get', {id: 30}, {cache: 100});
      requests[0].deferred.resolve({values: [{id: 30}]});
      await p1;

      jasmine.clock().tick(150);
      // Calling a different endpoint prunes expired entries from responseCache
      const p2 = CRM.api4('Tag', 'get', {id: 1});
      requests[1].deferred.resolve({values: [{id: 1}]});
      await p2;

      const p3 = CRM.api4('Contact', 'get', {id: 30}, {cache: 100});
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{id: 30}]});
      await p3;
    });
  });
});
