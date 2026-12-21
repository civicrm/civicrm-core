// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  // Menu item to control the border property of a node
  angular.module('afGuiEditor').component('afGuiContainerMultiToggle', {
    templateUrl: '~/afGuiEditor/afGuiContainerMultiToggle.html',
    bindings: {
      entity: '<'
    },
    require: {
      container: '^^afGuiContainer'
    },
    controller: function($scope, afGui) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
      this.menuItems = [];
      this.uniqueFields = {};

      this.$onInit = () => {
        this.menuItems.push({
          key: 'repeat',
          label: ts('Multiple')
        });
        Object.values(afGui.getEntity(this.entity).unique_fields ?? {}).forEach((fieldName) => {
          const field = this.uniqueFields[fieldName] = afGui.getField(this.entity, fieldName);
          this.menuItems.push({});
          if (field.options) {
            field.options.forEach((option) => {
              this.menuItems.push({
                field: fieldName,
                key: option.id,
                label: option.label
              });
            });
          } else {
            this.menuItems.push({
              field: fieldName,
              key: true,
              label: field.label
            });
          }
        });
      };

      this.isMulti = () => {
        return 'af-repeat' in this.container.node;
      };

      this.isSelected = (item) => {
        if (!item.field && item.key === 'repeat') {
          return this.isMulti();
        }
        if (this.container.node.data) {
          const field = this.uniqueFields[item.field];
          if (field.options) {
            return this.container.node.data[item.field] === item.key;
          }
          return this.container.node.data[item.field];
        }
        return false;
      };

      this.selectOption = (item) => {
        if (!item.field && item.key === 'repeat') {
          return this.container.toggleRepeat();
        }
        if (this.isMulti()) {
          this.container.toggleRepeat();
        }
        const field = this.uniqueFields[item.field];
        this.container.node.data = this.container.node.data || {};
        if (field.options) {
          if (this.container.node.data[item.field] === item.key) {
            delete this.container.node.data[item.field];
          } else {
            this.container.node.data = {};
            this.container.node.data[item.field] = item.key;
            this.container.removeField(item.field);
          }
        } else if (this.container.node.data[item.field]) {
          delete this.container.node.data[item.field];
        } else {
          this.container.node.data = {};
          this.container.node.data[item.field] = true;
          this.container.removeField(item.field);
        }
        if (Object.keys(this.container.node.data).length === 0) {
          delete this.container.node.data;
        }
      };

      this.getButtonText = () => {
        if (this.isMulti()) {
          return ts('Multiple');
        }
        let output = ts('Single');
        Object.entries(this.container.node.data || {}).forEach(([fieldName, val]) => {
          if (val && (fieldName in this.uniqueFields)) {
            const field = this.uniqueFields[fieldName];
            if (field.options) {
              const foundOption = field.options.find((option) => option.id === val);
              output = foundOption ? foundOption.label : output;
            } else {
              output = field.label;
            }
            return false;
          }
        });
        return output;
      };

    }
  });

})(angular, CRM.$);
