// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  // For configuring autofill by related contact
  angular.module('afGuiEditor').component('autofillRelationshipBehaviorForm', {
    templateUrl: '~/afGuiEditor/behaviors/autofillRelationshipBehaviorForm.html',
    bindings: {
      entity: '<',
      selectedType: '<',
      relTypes: '<'
    },
    controller: function($scope, afGui) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');

      this.getPlaceholder = () => {
        const selectedType = this.relTypes.find(relType => relType.name === this.selectedType)?.contact_type || 'Contact';
        return ts('Select %1', {1: afGui.getEntity(selectedType).label});
      };

      // Initialize or rebuild form field
      this.$onChanges = (changes) => {
        if (changes.selectedType) {
          let selectedType = this.relTypes.find((relType) => relType.name === this.selectedType);
          let contactType = selectedType.contact_type || 'Contact';
          if (!this.relatedContactField || this.relatedContactField.fk_entity !== contactType) {
            // Replacing the variable with a new object will trigger the afGuiFieldValue to refresh
            this.relatedContactField = {
              input_type: 'EntityRef',
              data_type: 'Integer',
              fk_entity: contactType,
            };
          }
        }
      };
    }
  });

})(angular, CRM.$);
