(function(angular, $) {

  angular.module('api4').factory('crmApi4', function($q) {
    var crmApi4 = function(entity, action, params, config) {
      // JSON serialization in CRM.api4 is not aware of Angular metadata like $$hash, so use angular.toJson()
      var deferred = $q.defer();
      var p;
      var backend = crmApi4.backend || CRM.api4;
      if (angular.isObject(entity)) {
        p = backend(angular.fromJson(angular.toJson(entity)), action);
      } else {
        p = backend(entity, action, angular.fromJson(angular.toJson(params)), config);
      }
      p.then(
        function(result) {
          deferred.resolve(result);
        },
        function(error) {
          deferred.reject(error);
        }
      );
      return deferred.promise;
    };
    crmApi4.backend = null;
    crmApi4.val = function(value) {
      var d = $.Deferred();
      d.resolve(value);
      return d.promise();
    };
    return crmApi4;
  });

})(angular, CRM.$);
