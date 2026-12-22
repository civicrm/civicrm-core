(function(angular, $) {
  "use strict";

  angular.module('crmSearchAdmin').component('crmSearchAdminLinkSelect', {
    bindings: {
      link: '<',
      apiEntity: '<',
      apiParams: '<',
      links: '<',
      onChange: '&'
    },
    templateUrl: '~/crmSearchAdmin/crmSearchAdminLinkSelect.html',
    controller: function ($scope, $element, $timeout) {
      const ts = $scope.ts = CRM.ts('org.civicrm.search_kit');

      this.$onInit = () => {
        $element.on('hidden.bs.dropdown', () => {
          $scope.$apply(() => {
            this.menuOpen = false;
          });
        });
      };

      this.setValue = (val) => {
        if (val.path) {
          $timeout(() => {
            $('input[type=text]', $element).focus();
          });
        }
        this.onChange({newLink: val});
      };

      this.getLink = () => {
        return this.links.find((link) => {
          if (this.link.task && link.task === this.link.task && link.entity === this.link.entity) {
            return true;
          } else if (this.link.action && link.action === this.link.action && link.entity === this.link.entity && link.join == this.link.join) {
            return true;
          }
          return false;
        });
      };

    }
  });

})(angular, CRM.$);
