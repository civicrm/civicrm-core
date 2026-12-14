(function(angular) {
  "use strict";

  // Fetches the tag sets for the tab strip in afsearchManageTags, refetching whenever
  // a popup form in the enclosing Afform succeeds (adding or removing a tag set changes the list).
  angular.module('crmManageTagsExtras', ['crmUtil']).component('crmManageTagsetList', {
    bindings: {
      tagsets: '=',
      activeTagset: '=',
    },
    template: '',
    controller: function($scope, $element, crmApi4) {
      const fetchTagsets = () => {
        crmApi4('Tag', 'get', {
          select: ['id', 'label'],
          where: [['is_tagset', '=', true]],
          orderBy: {label: 'ASC'},
        }).then((result) => {
          this.tagsets = result;
          // Fall back to the overview tab if the active tag set was just removed.
          if (this.activeTagset && !result.some((tagset) => tagset.id === this.activeTagset.id)) {
            this.activeTagset = null;
          }
        });
      };
      this.$onInit = () => {
        fetchTagsets();
        const $closestForm = $element.closest('form');
        $closestForm.on('crmPopupFormSuccess crmFormSuccess', fetchTagsets);
        $scope.$on('$destroy', () => $closestForm.off('crmPopupFormSuccess crmFormSuccess', fetchTagsets));
      };
    },
  });

})(angular);
