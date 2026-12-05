(function(angular, $) {
  // Example usage: <div af-join="Email" min="1" max="3" add-label="Add email" ><div join-email-default /></div>
  angular.module('af')
    .directive('afJoin', function() {
      return {
        restrict: 'A',
        require: ['afJoin', '^^afFieldset', '?^^afRepeatItem'],
        bindToController: {
          entity: '@afJoin',
        },
        link: function($scope, $el, $attr, ctrls) {
          const self = ctrls[0];
          self.afFieldset = ctrls[1];
          self.repeatItem = ctrls[2];
          // Each fieldset item has its own sequence of blocks for a join entity.
          const owner = self.repeatItem || self.afFieldset;
          if (owner.joinOffsets === null || owner.joinOffsets === undefined) {
            owner.joinOffsets = {};
          }
          self.offset = owner.joinOffsets[$attr.afJoin] || 0;
          owner.joinOffsets[$attr.afJoin] = self.offset + 1;
        },
        controller: function($scope) {
          const self = this;
          this.getEntityType = function() {
            return this.entity;
          };
          this.getData = function() {
            let data, fieldsetData;
            if (self.repeatItem) {
              data = self.repeatItem.item;
            } else {
              fieldsetData = self.afFieldset.getData();
              if (!fieldsetData.length) {
                fieldsetData.push({fields: {}, joins: {}});
              }
              data = fieldsetData[0];
            }
            if (!data.joins) {
              data.joins = {};
            }
            if (!data.joins[self.entity]) {
              data.joins[self.entity] = [];
            }
            return data.joins[self.entity];
          };

          // Called by afRepeat
          this.addRepeatItem = () => {
            this.getData().push({});
          };

          this.getFieldData = function() {
            const data = this.getData();
            if (!data[this.offset] || (Array.isArray(data[this.offset]) && !data[this.offset].length)) {
              data[this.offset] = {};
            }
            return data[this.offset];
          };
        }
      };
    });
})(angular, CRM.$);
