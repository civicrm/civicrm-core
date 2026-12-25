(function(angular, $) {
  // Declare a list of dependencies.
  angular.module('afCore', CRM.angRequires('afCore'));

  // Use `afCoreDirective(string name, object meta, object directive, string tsDomain)` to generate
  // an AngularJS directive. `tsDomain` is the domain the module's translated strings are loaded into.
  angular.module('afCore').service('afCoreDirective', function($location, crmApi4, crmStatus, crmUiAlert) {
    return function(camelName, meta, d, tsDomain) {
      d.restrict = 'E';
      d.scope = {};
      d.scope.options = '=';
      d.link = {
        pre: function($scope, $el, $attr) {
          $scope.ts = CRM.ts(tsDomain || 'org.civicrm.afform');
          $scope.meta = meta;
          $scope.crmApi4 = crmApi4;
          $scope.crmStatus = crmStatus;
          $scope.crmUiAlert = crmUiAlert;
          $scope.crmUrl = CRM.url;

          $el.addClass('afform-directive');

          // Afforms do not use routing, but some forms get input from search params
          const dialog = $el.closest('.ui-dialog-content');
          if (!dialog.length) {
            // Full-screen mode: use search params in url
            $scope.routeParams = $location.search();
            // Full-screen mode: watch changes to search params in url
            $scope.$watch(() => $location.search(), params => $scope.routeParams = params);
          } else {
            // Popup dialog mode: use urlHash (injected by civi.crmSnippet::refresh() function)
            $scope.routeParams = {};
            if (typeof dialog.data('urlHash') === 'string' && dialog.data('urlHash').includes('?')) {
              const searchParams = new URLSearchParams(dialog.data('urlHash').split('?')[1]);
              searchParams.forEach((value, key) => $scope.routeParams[key] = value);
            }
          }

          $scope.$parent.afformTitle = meta.title;

          // Prepends a string to the afform title, or resets the title if the string is empty
          // Provides contextual titles to search Afforms in standalone mode
          $scope.addTitle = function(addition) {
            $scope.$parent.afformTitle = addition ? addition + ' ' + meta.title : meta.title;
          };

          $scope.checkLinkPerm = function(permissionName, createdId) {
            // Convert 'manage own [afform|search_kit]' to 'administer [afform|search_kit]' if created_id doesn't match current user
            if (permissionName.startsWith('manage own') && CRM.config.cid !== createdId) {
              permissionName = permissionName.replace('manage own', 'administer');
            }
            return CRM.checkPerm(permissionName);
          };

        }
      };
      return d;
    };
  });
})(angular, CRM.$);
