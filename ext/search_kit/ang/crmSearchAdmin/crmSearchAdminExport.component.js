(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchAdminExport', {
    bindings: {
      savedSearch: '<'
    },
    templateUrl: '~/crmSearchAdmin/crmSearchAdminExport.html',
    controller: function ($scope, $element, crmApi4) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');
      this.afformEnabled = 'org.civicrm.afform' in CRM.crmSearchAdmin.modules;

      this.types = [
        {entity: 'SavedSearch', title: ts('Saved Search')},
        {entity: 'SearchDisplay', title: ts('1 Display'), plural: ts('%1 Displays')},
        {entity: 'Group', title: ts('Smart Group'), plural: ts('%1 Smart Groups')},
      ];

      this.$onInit = () => {
        this.apiExplorerLink = CRM.url('civicrm/api4#/explorer/SavedSearch/export?_format=php_ts&cleanup=always&id=' + this.savedSearch.id);
        this.simpleLink = CRM.url('civicrm/admin/search#/create/' + this.savedSearch.api_entity + '?params=' + encodeURI(angular.toJson(this.savedSearch.api_params)));

        const apiCalls = [
          ['SavedSearch', 'export', {id: this.savedSearch.id}],
        ];
        if (this.afformEnabled) {
          const findDisplays = [['search_displays', 'CONTAINS', this.savedSearch.name]];
          // On searchListing each row has an aggregated `display_name` array, but on the main crmSearchAdmin its an array of displays
          const displayNames = this.savedSearch.display_name || (this.savedSearch.displays || []).map(d => d.name).filter(Boolean);
          displayNames.forEach(displayName => {
            findDisplays.push(['search_displays', 'CONTAINS', `${this.savedSearch.name}.${displayName}`]);
          });
          apiCalls.push(['Afform', 'getFields', {action: 'create', select: ['name'], where: [['readonly', '=', false], ['type', '=', 'Field']]}, ['name']]);
          apiCalls.push(['Afform', 'get', {layoutFormat: 'html', where: [['type', '=', 'search'], ['OR', findDisplays]]}]);
        }
        crmApi4(apiCalls)
          .then((result) => {
            this.types.forEach(type => {
              const params = result[0]
                .filter(item => item.entity === type.entity)
                .map(item => item.params);
              type.values = params.map(param => param.values);
              type.match = params[0] && params[0].match;
              type.enabled = !!params.length;
            });
            // Afforms are not included in the export and are fetched separately
            if (this.afformEnabled) {
              const afformFields = result[1];
              // Filter out readonly and null fields
              const afforms = result[2].map(afform => {
                return afformFields.reduce((obj, key) => {
                  if (key in afform && afform[key] !== null) {
                    obj[key] = afform[key];
                  }
                  return obj;
                }, {});
              });
              this.types.push({entity: 'Afform', enabled: !!afforms.length, values: afforms, title: ts('1 Form'), plural: ts('%1 Forms')});
            }
            this.refreshOutput();
          });
      };

      this.refreshOutput = () => {
        const data = [];
        this.types.forEach((type) => {
          if (type.enabled) {
            const params = {records: type.values};
            if (type.match && type.match.length) {
              params.match = type.match;
            }
            data.push([type.entity, 'save', params]);
          }
        });
        this.output = JSON.stringify(data, null, 2);
        this.copied = false;
      };

      this.copyToClipboard = () => {
        const textElement = document.getElementById('crm-search-admin-export-output-code');

        const copyWithClipboardApi = () => {
          navigator.clipboard.writeText(textElement.value)
            .then(() => {
              $scope.$evalAsync(() => {
                this.copied = true;
              });
            })
            .catch(error => {
              $scope.$evalAsync(legacyCopy);
            });
        };

        const legacyCopy = () => {
          textElement.select();
          document.execCommand('copy');
          this.copied = true;
        };

        try {
          if (navigator.clipboard && window.isSecureContext) {
            copyWithClipboardApi();
          } else {
            legacyCopy();
          }
        } catch (error) {
          console.error('Failed to copy text: ', error);
          this.copied = false;
        }
      };
    }
  });

})(angular, CRM.$);
