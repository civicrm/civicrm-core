'use strict';

describe('crmMailing', function() {

  beforeEach(function() {
    module('crmUtil');
    module('crmMailing');
  });

  describe('ListMailingsCtrl', function() {
    var ctrl;
    var navigator;

    beforeEach(function() {
      navigator = jasmine.createSpyObj('crmNavigator', ['redirect']);
      module(function ($provide) {
        $provide.value('crmNavigator', navigator);
      });
      inject(['crmLegacy', function(crmLegacy) {
        crmLegacy.url({back: '/civicrm/crmajax-placeholder-url-path?civicrm-placeholder-url-query=1', front: '/civicrm/crmajax-placeholder-url-path?civicrm-placeholder-url-query=1'});
      }]);
      inject(['$controller', function($controller) {
        ctrl = $controller('ListMailingsCtrl', {});
      }]);
    });

    it('should redirect to unscheduled', function() {
      expect(navigator.redirect).toHaveBeenCalled();
    });
  });

  describe('crmMailingMgr', function() {
    var crmMailingMgr, crmMailingCache, $q, $rootScope, apiCalls, oldCrmMailing;

    // Each call to the mocked crmApi4 is recorded with a deferred, so a test decides when and how it returns.
    function lastCall(action) {
      return apiCalls.findLast((c) => c.action === action);
    }

    beforeEach(function() {
      oldCrmMailing = CRM.crmMailing;
      CRM.crmMailing = {fromAddress: [], headerfooterList: []};
      apiCalls = [];
      module(function($provide) {
        $provide.factory('crmApi4', ($q) => (entity, action, params, index) => {
          const call = {entity: entity, action: action, params: params, dfr: $q.defer()};
          apiCalls.push(call);
          return call.dfr.promise;
        });
        // APIv3, still used by submit and sendTest.
        $provide.factory('crmApi', ($q) => (entity, action, params) => {
          const call = {entity: entity, action: action, params: params, dfr: $q.defer()};
          apiCalls.push(call);
          return call.dfr.promise;
        });
      });
      inject(function(_crmMailingMgr_, _crmMailingCache_, _$q_, _$rootScope_) {
        crmMailingMgr = _crmMailingMgr_;
        crmMailingCache = _crmMailingCache_;
        $q = _$q_;
        $rootScope = _$rootScope_;
      });
      crmMailingCache.removeAll();
    });

    afterEach(function() {
      CRM.crmMailing = oldCrmMailing;
    });

    it('runs saves one at a time, each with the modified_date from the save before', function() {
      var mailing = {id: 5, modified_date: '2026-01-01 10:00:00', recipients: {}};
      crmMailingMgr.save(mailing);
      crmMailingMgr.save(mailing);
      $rootScope.$digest();
      expect(apiCalls.length).toBe(1);
      expect(apiCalls[0].params.records[0].modified_date).toBe('2026-01-01 10:00:00');

      apiCalls[0].dfr.resolve({id: 5, modified_date: '2026-01-01 10:00:07'});
      $rootScope.$digest();
      expect(apiCalls.length).toBe(2);
      expect(apiCalls[1].action).toBe('save');
      expect(apiCalls[1].params.records[0].modified_date).toBe('2026-01-01 10:00:07');
    });

    it('saves before calculating recipients, and refreshes smart groups only on the first count', function() {
      var mailing = {id: 6, recipients: {}};
      var counts = [];
      crmMailingMgr.calculateRecipients(mailing).then(function(count) {
        counts.push(count);
      });
      $rootScope.$digest();
      expect(apiCalls.map((c) => c.action)).toEqual(['save']);
      lastCall('save').dfr.resolve({id: 6});
      $rootScope.$digest();
      expect(lastCall('calculateRecipients').params).toEqual({id: 6, refreshGroups: true});
      lastCall('calculateRecipients').dfr.resolve({recipient_count: 3});
      $rootScope.$digest();
      expect(counts).toEqual([3]);

      crmMailingMgr.calculateRecipients(mailing);
      $rootScope.$digest();
      lastCall('save').dfr.resolve({id: 6});
      $rootScope.$digest();
      expect(lastCall('calculateRecipients').params).toEqual({id: 6, refreshGroups: false});
    });

    it('submits only after a pending count has rebuilt the recipient list', () => {
      const mailing = {id: 8, recipients: {}};
      crmMailingMgr.calculateRecipients(mailing);
      crmMailingMgr.submit(mailing);
      $rootScope.$digest();
      expect(apiCalls.map((c) => c.action)).toEqual(['save']);

      lastCall('save').dfr.resolve({id: 8});
      $rootScope.$digest();
      expect(apiCalls.map((c) => c.action)).toEqual(['save', 'calculateRecipients']);

      lastCall('calculateRecipients').dfr.resolve({recipient_count: 3});
      $rootScope.$digest();
      expect(apiCalls.map((c) => c.action)).toEqual(['save', 'calculateRecipients', 'submit']);
    });

    it('updates the mailing from submit before a save queued behind it runs', () => {
      const mailing = {id: 9, status: 'Draft', recipients: {}};
      crmMailingMgr.submit(mailing);
      crmMailingMgr.save(mailing);
      $rootScope.$digest();
      lastCall('submit').dfr.resolve({id: 9, values: {9: {id: 9, status: 'Scheduled', modified_date: '2026-01-01 10:00:09'}}});
      $rootScope.$digest();
      lastCall('get').dfr.resolve([{id: 1, mailing_id: 9}]);
      $rootScope.$digest();
      expect(lastCall('save').params.records[0].status).toBe('Scheduled');
      expect(lastCall('save').params.records[0].modified_date).toBe('2026-01-01 10:00:09');
    });

    it('loads a mailing so that saving it changes nothing, which would set off an autosave', () => {
      let mailing;
      crmMailingMgr.get(5).then((m) => {
        mailing = m;
      });
      $rootScope.$digest();
      lastCall('get').dfr.resolve([{id: 5, subject: 'Hi', campaign_id: null, location_type_id: null}]);
      $rootScope.$digest();
      apiCalls.filter((c) => c.action === 'get').forEach((c) => c.dfr.resolve([]));
      $rootScope.$digest();
      const loaded = angular.copy(mailing);

      crmMailingMgr.save(mailing);
      $rootScope.$digest();
      expect(mailing).toEqual(loaded);
    });

    it('does not keep a failed count, so the next request counts again', function() {
      var mailing = {id: 7, recipients: {}};
      crmMailingMgr.previewRecipientCount(mailing, crmMailingCache, false);
      $rootScope.$digest();
      lastCall('save').dfr.reject({error_message: 'Mailing has not been saved, Content maybe out of date'});
      $rootScope.$digest();
      expect(crmMailingCache.get('mailing-7-recipient-count')).toBeUndefined();

      const saves = apiCalls.filter((c) => c.action === 'save').length;
      crmMailingMgr.previewRecipientCount(mailing, crmMailingCache, false);
      $rootScope.$digest();
      expect(apiCalls.filter((c) => c.action === 'save').length).toBe(saves + 1);
    });
  });

  describe('EditRecipCtrl', function() {
    var $scope, crmMailingMgr, oldCrmMailing;

    function digestAndWait() {
      $scope.$digest();
      jasmine.clock().tick(200);
    }

    beforeEach(function() {
      oldCrmMailing = CRM.crmMailing;
      CRM.crmMailing = {fromAddress: [], headerfooterList: [], autoRecipientRebuild: true};
      jasmine.clock().install();
      crmMailingMgr = jasmine.createSpyObj('crmMailingMgr', ['previewRecipientCount']);
      inject(function($rootScope, $controller, $q) {
        crmMailingMgr.previewRecipientCount.and.returnValue($q.resolve(2));
        $scope = $rootScope.$new();
        $controller('EditRecipCtrl', {$scope: $scope, crmMailingMgr: crmMailingMgr, dialogService: {}, crmMetadata: {}, crmStatus: {}});
      });
    });

    afterEach(function() {
      jasmine.clock().uninstall();
      CRM.crmMailing = oldCrmMailing;
    });

    it('counts a draft once, until its recipients change', function() {
      $scope.mailing = {id: 8, status: 'Draft', recipients: {groups: {include: [1], exclude: []}, mailings: {include: [], exclude: []}}};
      digestAndWait();
      expect(crmMailingMgr.previewRecipientCount.calls.count()).toBe(1);

      // Saving turns empty fields from null to '', which isn't a change to the recipients.
      $scope.mailing.dedupe_email = '';
      $scope.mailing.location_type_id = '';
      digestAndWait();
      expect(crmMailingMgr.previewRecipientCount.calls.count()).toBe(1);

      $scope.mailing.recipients.groups.include.push(2);
      digestAndWait();
      expect(crmMailingMgr.previewRecipientCount.calls.count()).toBe(2);
    });

    it('counts again after a failed count, even if the recipients are unchanged', inject(($q) => {
      let calls = 0;
      crmMailingMgr.previewRecipientCount.and.callFake(() => (++calls === 1 ? $q.reject('504') : $q.resolve(2)));
      $scope.mailing = {id: 10, status: 'Draft', recipients: {groups: {include: [1], exclude: []}, mailings: {include: [], exclude: []}}};
      digestAndWait();
      $scope.mailing.dedupe_email = '';
      digestAndWait();
      expect(crmMailingMgr.previewRecipientCount.calls.count()).toBe(2);
    }));

    it('does not recount a submitted mailing', function() {
      $scope.mailing = {id: 9, status: 'Scheduled', jobs: {1: {}}, recipients: {groups: {include: [1], exclude: []}, mailings: {include: [], exclude: []}}};
      digestAndWait();
      expect(crmMailingMgr.previewRecipientCount).not.toHaveBeenCalled();
    });
  });
});
