(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchAdminImport', {
    templateUrl: '~/crmSearchAdmin/crmSearchAdminImport.html',
    controller: function ($scope, dialogService, crmApi4, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.values = '';

      const checkInput = CRM.utils.debounce(() => {
        $scope.$apply(() => {
          if (!this.values) {
            this.checking = false;
            return;
          }
          try {
            const apiCalls = JSON.parse(this.values),
              allowedEntities = ['SavedSearch', 'SearchDisplay', 'Group'];
            if ('org.civicrm.afform' in CRM.crmSearchAdmin.modules) {
              allowedEntities.push('Afform');
            }
            // Get entity titles for use in status message
            const getCalls = {
              Entity: ['Entity', 'get', {
                select: ['title', 'title_plural'],
                where: [['name', 'IN', allowedEntities]]
              }, 'name']
            };
            // Get count of existing matches for each import entity
            (apiCalls || []).forEach((apiCall) => {
              const entity = apiCall[0];
              if (apiCall[1] !== 'save' || ('chain' in apiCall[2] && Object.keys(apiCall[2].chain).length)) {
                throw ts('Unsupported API action: only "save" is allowed.');
              }
              if (!allowedEntities.includes(entity)) {
                throw ts('Unsupported API entity "' + entity + '".');
              }
              if (entity in getCalls) {
                throw ts('Duplicate API entity "' + entity + '".');
              }
              const names = apiCall[2].records.map((record) => record.name),
                where = [['name', 'IN', names]];
              if (entity === 'SearchDisplay') {
                where.push(['saved_search_id.name', '=', apiCall[2].records[0]['saved_search_id.name']]);
              }
              if (names.length) {
                getCalls[entity] = [entity, 'get', {select: ['row_count'], where: where}];
              }
            });
            if (Object.keys(getCalls).length < 2) {
              throw ts('No records to import.');
            }
            crmApi4(getCalls)
              .then((results) => {
                this.checking = false;
                this.error = '';
                this.preview = '';
                allowedEntities.forEach((entity) => {
                  if (results[entity]) {
                    const info = results.Entity[entity],
                      count = getCalls[entity][2].where[0][2].length,
                      existing = results[entity].count,
                      saveCall = apiCalls.find((call) => call[0] === entity);
                    // Unless it's an afform, the api save params must include `match` or an update is not possible
                    if (existing && entity !== 'Afform' && (!saveCall[2].match || !saveCall[2].match.length)) {
                      this.error += ' ' + ts('Cannot create %1 %2 because an existing one with the same name already exists.', {
                        1: existing,
                        2: existing === 1 ? info.title : info.title_plural
                      });
                      this.error += ' ' + ts('To update existing records, include "match" in the API params.');
                    } else if (existing) {
                      this.preview += ' ' + ts('%1 existing %2 will be updated.', {
                        1: existing,
                        2: existing === 1 ? info.title : info.title_plural
                      });
                    }
                    if (existing < count) {
                      this.preview += ' ' + ts('%1 new %2 will be created.', {
                        1: count - existing,
                        2: (count - existing) === 1 ? info.title : info.title_plural
                      });
                    }
                  }
                });
              }, (error) => {
                this.running = false;
                this.error = error.error_message;
                this.checking = false;
              });
          } catch (e) {
            this.error = e;
            this.checking = false;
          }
        });
      }, 500);

      this.onChangeInput = () => {
        this.checking = true;
        this.error = '';
        this.preview = null;
        checkInput();
      };

      this.run = () => {
        this.running = true;
        this.preview = null;
        const apiCalls = JSON.parse(this.values);
        crmApi4(apiCalls)
          .then((result) => {
            CRM.alert(
              ts('1 record successfully imported.', {plural: '%count records successfully imported.', count: result.length}),
              ts('Saved'),
              'success'
            );
            // Refresh admin settings (if a db entity was saved the list of entities will be changed)
            searchMeta.refreshMetadata();
            dialogService.close('crmSearchAdminImport');
          }, (error) => {
            this.running = false;
            this.error = ts('Processing Error:') + ' ' + error.error_message;
          });
      };
    }
  });

})(angular, CRM.$);
