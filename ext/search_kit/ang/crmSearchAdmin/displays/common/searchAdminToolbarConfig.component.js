(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('searchAdminToolbarConfig', {
    bindings: {
      display: '<',
      apiEntity: '<',
      apiParams: '<'
    },
    require: {
      crmSearchAdmin: '^crmSearchAdmin'
    },
    templateUrl: '~/crmSearchAdmin/displays/common/searchAdminToolbarConfig.html',
    controller: function($scope, searchMeta) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.$onInit = () => {
        this.links = this.crmSearchAdmin.buildLinks(false);
        // Migrate legacy setting
        if (this.display.settings.addButton) {
          if (!this.display.settings.toolbar && this.display.settings.addButton.path) {
            this.display.settings.addButton.style = 'primary';
            this.display.settings.toolbar = [this.display.settings.addButton];
          }
          delete this.display.settings.addButton;
        }
      };

      this.toggleToolbar = () => {
        if (this.display.settings.toolbar) {
          delete this.display.settings.toolbar;
        } else {
          this.display.settings.toolbar = this.links.filter((link) => link.action === 'add' && !link.join);
        }
      };

    }
  });

})(angular, CRM.$);
