'use strict';

describe('civi-search-display', function() {
  var container;

  beforeAll(function() {
    // The base class of Chart Kit's display is not registered on its own
    if (!window.customElements.get('test-civi-search-display')) {
      window.customElements.define('test-civi-search-display', class extends CRM.components.civi_search_display {});
    }
    if (!window.customElements.get('test-civi-search-display-uncounted')) {
      var Uncounted = class extends CRM.components.civi_search_display {};
      Uncounted.reportsRowCount = false;
      window.customElements.define('test-civi-search-display-uncounted', Uncounted);
    }
  });

  beforeEach(function() {
    jasmine.clock().install();
    CRM.api4Manager.clearCache();
    CRM.tabHeader = {
      updateCount: jasmine.createSpy('updateCount'),
      hasCount: (tab) => !CRM.$(tab).hasClass('crm-tab-hide-count'),
    };
    spyOn(CRM, 'url').and.returnValue('/civicrm/ajax/api4');
    spyOn(CRM.$, 'post').and.callFake(function(url, data) {
      var response = data.calls ? {run: {values: [{}, {}], count: 2}} :
        JSON.parse(data.params).return === 'row_count' ? {count: 7} : {values: [{}, {}], count: 2};
      return CRM.$.Deferred().resolve(response).promise();
    });
    container = document.createElement('div');
    document.body.appendChild(container);
  });

  afterEach(function() {
    delete CRM.tabHeader;
    container.remove();
    CRM.api4Manager.clearCache();
    jasmine.clock().uninstall();
  });

  // Lets the API promise callbacks run after the count timer and defaultDelay (15ms) fire
  async function tickPastCountFetch() {
    jasmine.clock().tick(15);
    await Promise.resolve();
    await Promise.resolve();
  }

  function getApiParams(data) {
    return data.params ? JSON.parse(data.params) : JSON.parse(data.calls).run[2];
  }

  function contactTab(html) {
    container.innerHTML = '<div class="crm-contact-page"><div class="ui-tabs-panel" id="contact-chart">' + html + '</div></div>';
    return container.querySelectorAll('test-civi-search-display');
  }

  var display = '<test-civi-search-display search="S" display="D"></test-civi-search-display>';

  it('updates the contact tab count from the first display in the tab', async function() {
    contactTab(display);
    await tickPastCountFetch();
    expect(CRM.tabHeader.updateCount).toHaveBeenCalledWith('#tab_chart', 7);
  });

  it('treats a display inside an Angular wrapper as the first display', async function() {
    contactTab('<crm-search-display-chart-kit search-name="S" display-name="D" search="S" display="D">' + display + '</crm-search-display-chart-kit>');
    await tickPastCountFetch();
    expect(CRM.tabHeader.updateCount).toHaveBeenCalledWith('#tab_chart', 7);
  });

  it('leaves the contact tab count to the first display', async function() {
    contactTab('<div search="S" display="First"></div>' + display);
    await tickPastCountFetch();
    expect(CRM.$.post).not.toHaveBeenCalled();
    expect(CRM.tabHeader.updateCount).not.toHaveBeenCalled();
  });

  it('leaves the contact tab count to the table holding it as a subsearch', async function() {
    contactTab('<div search="S" display="Table"><div class="crm-search-col-type-subsearch">' +
      '<crm-search-display-chart-kit search="S" display="D">' + display + '</crm-search-display-chart-kit></div></div>');
    await tickPastCountFetch();
    expect(CRM.$.post).not.toHaveBeenCalled();
    expect(CRM.tabHeader.updateCount).not.toHaveBeenCalled();
  });

  it('fetches the unfiltered count when afform filters narrow the loaded results', async function() {
    var element = contactTab('<test-civi-search-display search="S" display="D" filters="{&quot;contact_id&quot;:3}"></test-civi-search-display>')[0];
    element.results = [];
    spyOn(element, 'getAfformFilters').and.returnValue({status_id: 1});
    await tickPastCountFetch();
    expect(JSON.parse(CRM.$.post.calls.mostRecent().args[1].params).filters).toEqual({contact_id: 3});
    expect(CRM.tabHeader.updateCount).toHaveBeenCalledWith('#tab_chart', 7);
  });

  it('fetches no separate count when loaded results have no afform filter values', async function() {
    var element = contactTab(display)[0];
    element.results = [];
    spyOn(element, 'getAfformFilters').and.returnValue({status_id: undefined});
    await tickPastCountFetch();
    expect(CRM.$.post).not.toHaveBeenCalled();
  });

  it('fetches no count without a counter', async function() {
    container.innerHTML = display;
    await tickPastCountFetch();
    expect(CRM.$.post).not.toHaveBeenCalled();
  });

  it('fetches count when an onTotalCount callback is registered after connect', async function() {
    container.innerHTML = display;
    var element = container.querySelector('test-civi-search-display');
    var onTotalCount = jasmine.createSpy('onTotalCount');
    element.onTotalCount.push(onTotalCount);
    await tickPastCountFetch();
    expect(CRM.$.post).toHaveBeenCalledTimes(1);
    expect(onTotalCount).toHaveBeenCalledWith(7);
  });

  it('reports no count from a display that opts out', async function() {
    contactTab('<test-civi-search-display-uncounted search="S" display="D"></test-civi-search-display-uncounted>');
    var element = container.querySelector('test-civi-search-display-uncounted');
    var onTotalCount = jasmine.createSpy('onTotalCount');
    element.onTotalCount.push(onTotalCount);
    await tickPastCountFetch();
    await element.runSearch();
    expect(CRM.$.post).toHaveBeenCalledTimes(1);
    expect(onTotalCount).not.toHaveBeenCalled();
    expect(CRM.tabHeader.updateCount).not.toHaveBeenCalled();
  });

  it('reports the row count of a search run to onTotalCount callbacks', async function() {
    container.innerHTML = display;
    var element = container.querySelector('test-civi-search-display');
    var onTotalCount = jasmine.createSpy('onTotalCount');
    element.onTotalCount.push(onTotalCount);
    await element.runSearch();
    expect(onTotalCount).toHaveBeenCalledWith(2);
  });

  it('sends the name of the af-form it is placed directly in', async function() {
    var afForm = document.createElement('af-form');
    angular.element(afForm).data('$afFormController', {getFormMeta: () => ({name: 'submissionForm'})});
    afForm.innerHTML = display;
    container.appendChild(afForm);
    await afForm.querySelector('test-civi-search-display').runSearch();
    expect(getApiParams(CRM.$.post.calls.mostRecent().args[1]).afform).toBe('submissionForm');
  });

  it('sends no form name outside any Afform', async function() {
    container.innerHTML = display;
    await container.querySelector('test-civi-search-display').runSearch();
    expect(getApiParams(CRM.$.post.calls.mostRecent().args[1]).afform).toBe(null);
  });

  it('runs no search for a display that is not in the document', function() {
    var element = document.createElement('test-civi-search-display');
    element.setAttribute('filters', '{{ $ctrl.filters }}');
    jasmine.clock().tick(2000);
    expect(CRM.$.post).not.toHaveBeenCalled();
  });

  it('runs the search a filter change schedules once the display is in the document', function() {
    var element = document.createElement('test-civi-search-display');
    element.setAttribute('search', 'S');
    element.setAttribute('display', 'D');
    element.setAttribute('filters', '{}');
    container.appendChild(element);
    jasmine.clock().tick(2000);
    expect(getApiParams(CRM.$.post.calls.mostRecent().args[1]).savedSearch).toBe('S');
  });

  it('does not update the contact tab count if the tab hides count', async () => {
    container.innerHTML = '<div class="crm-contact-page"><ul role="tablist"><li id="tab_chart" class="crm-tab-hide-count"></li></ul><div class="ui-tabs-panel" id="contact-chart">' + display + '</div></div>';
    await tickPastCountFetch();
    expect(CRM.tabHeader.updateCount).not.toHaveBeenCalled();
  });

  it('does not report count if inside a subsearch', async () => {
    container.innerHTML = '<div class="crm-search-col-type-subsearch">' + display + '</div>';
    var element = container.querySelector('test-civi-search-display');
    var onTotalCount = jasmine.createSpy('onTotalCount');
    element.onTotalCount.push(onTotalCount);
    await tickPastCountFetch();
    expect(CRM.$.post).not.toHaveBeenCalled();
    var runPromise = element.runSearch();
    jasmine.clock().tick(CRM.api4Manager.defaultDelay);
    await runPromise;
    expect(onTotalCount).not.toHaveBeenCalled();
  });

  it('batches subsearch requests, shares a stable seed, and caches across recreated displays', async () => {
    container.innerHTML = '<div class="crm-search-col-type-subsearch">' +
      '<test-civi-search-display search="S" display="D" filters="{&quot;contact_id&quot;:1}"></test-civi-search-display>' +
      '<test-civi-search-display search="S" display="D" filters="{&quot;contact_id&quot;:2}"></test-civi-search-display>' +
      '</div>';
    var displays = container.querySelectorAll('test-civi-search-display');
    var p1 = displays[0].runSearch();
    var p2 = displays[1].runSearch();
    expect(CRM.$.post).not.toHaveBeenCalled();

    jasmine.clock().tick(CRM.api4Manager.defaultDelay);
    await Promise.all([p1, p2]);
    expect(CRM.$.post).toHaveBeenCalledTimes(1);
    var sentCalls = JSON.parse(CRM.$.post.calls.mostRecent().args[1].calls);
    expect(sentCalls.length).toBe(2);
    expect(typeof sentCalls[0][2].seed).toBe('number');
    expect(sentCalls[0][2].seed).toBe(sentCalls[1][2].seed);
    expect(sentCalls[0][2].filters).toEqual({contact_id: 1});
    expect(sentCalls[1][2].filters).toEqual({contact_id: 2});

    // Recreate the subsearch display (simulating parent page/sort) and verify cache hit
    container.innerHTML = '<div class="crm-search-col-type-subsearch">' +
      '<test-civi-search-display search="S" display="D" filters="{&quot;contact_id&quot;:1}"></test-civi-search-display>' +
      '</div>';
    await container.querySelector('test-civi-search-display').runSearch();
    expect(CRM.$.post).toHaveBeenCalledTimes(1);
  });

  it('aborts pending subsearch request when disconnected', async () => {
    container.innerHTML = '<div class="crm-search-col-type-subsearch">' + display + '</div>';
    var element = container.querySelector('test-civi-search-display');
    var onPostRun = jasmine.createSpy('onPostRun');
    element.onPostRun.push(onPostRun);
    var err;
    var p = element.runSearch().catch(function(e) {
      err = e;
    });
    element.remove();
    jasmine.clock().tick(10);
    await p;
    expect(CRM.$.post).not.toHaveBeenCalled();
    expect(err.name).toBe('AbortError');
    expect(onPostRun).not.toHaveBeenCalled();
  });

  it('aborts pending main display request when disconnected', async () => {
    container.innerHTML = display;
    var element = container.querySelector('test-civi-search-display');
    var onPostRun = jasmine.createSpy('onPostRun');
    element.onPostRun.push(onPostRun);
    await tickPastCountFetch();

    var deferred = CRM.$.Deferred();
    var abortSpy = jasmine.createSpy('abort').and.callFake(function() {
      deferred.reject({responseJSON: {error_message: 'aborted'}});
    });
    CRM.$.post.and.callFake(function() {
      var promise = deferred.promise();
      promise.abort = abortSpy;
      return promise;
    });

    var err;
    var p = element.runSearch().catch(function(e) {
      err = e;
    });
    element.remove();
    await p;
    expect(abortSpy).toHaveBeenCalledTimes(1);
    expect(err.name).toBe('AbortError');
    expect(onPostRun).not.toHaveBeenCalled();
  });

  describe('row_count AbortSignal', function() {
    var requests;

    function makePendingPost(url, data) {
      var deferred = CRM.$.Deferred();
      var promise = deferred.promise();
      promise.abort = jasmine.createSpy('abort').and.callFake(function() {
        deferred.reject({responseJSON: {error_message: 'aborted'}});
      });
      requests.push({url: url, data: data, params: JSON.parse(data.params), deferred: deferred, promise: promise});
      return promise;
    }

    beforeEach(function() {
      requests = [];
      CRM.$.post.and.callFake(makePendingPost);
    });

    afterEach(function() {
      requests.forEach(function(r) {
        if (r.deferred.state() === 'pending') {
          r.promise.abort();
        }
      });
    });

    it('aborts in-flight row_count when another runSearch starts', async () => {
      container.innerHTML = '<test-civi-search-display search="S" display="D" settings="{&quot;limit&quot;:1,&quot;pager&quot;:{}}"></test-civi-search-display>';
      var element = container.querySelector('test-civi-search-display');
      var p1 = element.runSearch();
      expect(requests.length).toBe(1);
      requests[0].deferred.resolve({values: [{}]});
      await p1;

      expect(requests.length).toBe(2);
      expect(requests[1].params.return).toBe('row_count');

      element.page = 2;
      var p2 = element.runSearch();
      expect(requests[1].promise.abort).toHaveBeenCalledTimes(1);
      expect(requests.length).toBe(3);
      requests[2].deferred.resolve({values: [{}]});
      await p2;

      expect(requests.length).toBe(4);
      requests[3].deferred.resolve({count: 12});
      await Promise.resolve();
      await Promise.resolve();
      expect(element.rowCount).toBe(12);
    });

    it('aborts in-flight row_count when filters change and when disconnected', async () => {
      container.innerHTML = '<test-civi-search-display search="S" display="D" settings="{&quot;limit&quot;:1,&quot;pager&quot;:{},&quot;button&quot;:&quot;Search&quot;}"></test-civi-search-display>';
      var element = container.querySelector('test-civi-search-display');

      var p1 = element.runSearch();
      requests[0].deferred.resolve({values: [{}]});
      await p1;
      expect(requests.length).toBe(2);

      // Filter change aborts in-flight row_count without aborting future searches
      element.setAttribute('filters', '{"contact_id":5}');
      expect(requests[1].promise.abort).toHaveBeenCalledTimes(1);
      await Promise.resolve();
      expect(element.rowCount).toBeNull();

      // Disconnect aborts in-flight row_count
      element.page = 2;
      var p2 = element.runSearch();
      requests[2].deferred.resolve({values: [{}]});
      await p2;
      expect(requests.length).toBe(4);
      element.remove();
      expect(requests[3].promise.abort).toHaveBeenCalledTimes(1);
      await Promise.resolve();
      expect(element.rowCount).toBeNull();
    });
  });

});
