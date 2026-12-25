(function(angular, $) {
  // Example usage: <af-form><af-entity name="Person" type="Contact" /> ... <fieldset af-fieldset="Person> ... </fieldset></af-form>
  angular.module('af').directive('afFieldset', function() {
    return {
      restrict: 'A',
      require: ['afFieldset', '?^^afForm', '?afRepeat'],
      bindToController: {
        modelName: '@afFieldset',
        fieldData: '<',
        storeValues: '<'
      },
      link: function($scope, $el, $attr, ctrls) {
        const self = ctrls[0];
        self.afFormCtrl = ctrls[1];
        self.afRepeatCtrl = ctrls[2];
      },
      controller: function($scope, $element, $timeout, $q, crmApi4, afDuplicateContacts) {
        const ctrl = this;
        const localData = [];
        let duplicateCheckTimer;
        const fieldReadyPromises = [];
        const ts = CRM.ts('org.civicrm.afform');
        // Keep the form's own ts(): this directive shares the form's scope.
        $scope.ts = $scope.ts || ts;

        // A search fieldset (`af-fieldset=""`) holds its own filter values, even
        // when it sits inside an <af-form> alongside entity fieldsets.
        const isEntityFieldset = () => Boolean(this.afFormCtrl && this.modelName);

        this.getData = () => isEntityFieldset() ? this.afFormCtrl.getData(this.modelName) : localData;
        // Get name of afform entity or search display
        this.getName = () => {
          if (this.modelName) {
            return this.modelName;
          }
          // If there is no Afform entity, get the name of embedded search display
          const display = $element.find('[search-name]');
          if (display.length) {
            const displayName = display.attr('display-name');
            return display.attr('search-name') + (displayName ? '.' + displayName : '');
          }
        };
        this.getEntity = () => isEntityFieldset() ? this.afFormCtrl.getEntity(this.modelName) : null;
        this.getEntityType = () => this.getEntity()?.type ?? null;
        this.getFieldData = function() {
          const data = ctrl.getData();
          // afRepeat will handle adding items itself
          if (!data.length && !ctrl.afRepeatCtrl) {
            data.push({fields: {}});
          }
          return data[0]?.fields;
        };

        // Called by afRepeat
        this.addRepeatItem = () => {
          // Include a per-slot 'extras' bag alongside 'fields' so extra fields
          // (nameless af-fields) inside a repeating fieldset store per slot.
          // Mirrors afRepeat's copyItem; join repeats seed no extras (see
          // afRepeatItem.getExtrasData, which returns null for joins).
          this.getData().push({fields: {}, extras: {}});
        };

        this.getFormName = function() {
          if (ctrl.afFormCtrl) {
            return ctrl.afFormCtrl.getFormMeta().name;
          }
          if ($scope.meta) {
            return $scope.meta.name;
          }
          return $element.closest('form').attr('name');
        };

        this.getFieldMeta = () => {
          const meta = {};
          const fieldElements = $element[0].querySelectorAll('af-field');
          fieldElements.forEach((field) => {
            const name = field.getAttribute('name');
            // TODO: one day we might use regular JSON for defn
            // and then switch to JSON.parse
            const defn = $scope.$eval(field.getAttribute('defn'));
            meta[name] = defn;
          });
          return meta;
        };

        // If `storeValue` setting is enabled, field values are cached in localStorage
        function getCacheKey() {
          return 'afform:' + ctrl.getFormName() + ctrl.getName();
        }
        this.getStoredValue = function(fieldName) {
          if (!this.storeValues) {
            return;
          }
          if (!this.reloadedStoredValues) {
            this.reloadedStoredValues = CRM.cache.get(getCacheKey(), {});
          }
          return this.reloadedStoredValues[fieldName];
        };

        // Values to compare against existing contacts, or null when the check
        // does not apply: not a contact entity, or an existing record.
        const duplicateCheckValues = () => {
          const entity = ctrl.getEntity();
          if (!afDuplicateContacts.enabled() || !entity || entity.id || !entity.dupeCheckRule) {
            return null;
          }
          const item = ctrl.getData()[0] || {};
          const fields = item.fields || {};
          const email = (item.joins?.Email?.[0] || {}).email;
          const values = {};
          // Fields named by the rule that this form doesn't collect are simply skipped.
          (CRM.af.dedupeRuleFields[entity.dupeCheckRule] || []).forEach((name) => {
            if (name === 'email' && email) {
              values.email = email;
            }
            else if (fields[name]) {
              values[name] = fields[name];
            }
          });
          return {
            contactType: entity.type === 'Contact' ? (entity.data || {}).contact_type : entity.type,
            values: values
          };
        };

        this.$onInit = () => {
          if (typeof this.fieldData === 'object') {
            localData.push({
              fields: this.fieldData,
            });
          }

          $scope.$watch(this.getFieldData, (newVal, oldVal) => {
            $element[0].dispatchEvent(new Event('crmFormChangeFilters'));
            if (this.storeValues) {
              if (typeof newVal === 'object' && typeof oldVal === 'object' && Object.keys(newVal).length) {
                CRM.cache.set(getCacheKey(), newVal);
              }
            }
          }, true);

          $scope.$watch(this.getSearchParamSetId, () => this.fetchSearchParamSetValues());

          const checkDuplicates = afDuplicateContacts.createChecker();
          $scope.$watch(duplicateCheckValues, (check) => {
            if (!check) {
              return;
            }
            $timeout.cancel(duplicateCheckTimer);
            duplicateCheckTimer = $timeout(() => checkDuplicates(check.contactType, check.values), 500);
          }, true);
        };

        this.$onDestroy = () => {
          $timeout.cancel(duplicateCheckTimer);
        };

        /**
         * Get fieldset values to use for afform filters
         *
         * Filter out empty values (null, '', [], {}) at top level and one level
         * below for object values (fields with ranges/operators)
         *
         * @returns Object
         */
        this.getFilterValues = () => {
          // find null, '', [], {}
          const isEmpty = (v) => {
            if (v === null || v === '') {
              return true;
            }
            if (Array.isArray(v) && v.length === 0) {
              return true;
            }
            if (typeof v === 'object' && Object.keys(v).length === 0) {
              return true;
            }
          };

          // get a copy of the object
          const data = structuredClone(this.getFieldData());

          Object.keys(data).forEach((key) => {
            // first filter sub objects
            if (typeof data[key] === 'object' && data[key] !== null) {
              Object.keys(data[key]).forEach((subKey) => {
                if (isEmpty(data[key][subKey])) {
                  delete data[key][subKey];
                }
              });
            }
            // then filter top level
            if (isEmpty(data[key])) {
              delete data[key];
            }
          });

          return data;
        };

        /**
         * Get value for a given field based on currently applied SearchParamSet
         * Used by afField controller on load
         */
        this.getSearchParamSetFieldValue = (fieldName) => {
          if (this.selectedSearchParamSet && this.selectedSearchParamSet.filters && this.selectedSearchParamSet.filters.hasOwnProperty(fieldName)) {
            return this.selectedSearchParamSet.filters[fieldName];
          }
          return null;
        };

        /**
         * Share a pre-fetched list of SearchParamSet records (e.g. from afSearchParamSets)
         * to avoid a duplicate SearchParamSet.get request when _s is in the URL.
         */
        this.setSearchParamSetsPromise = (promise) => {
          this.searchParamSetsPromise = promise;
        };

        /**
         * Fetch values for a SearchParamSet from the server
         */
        this.fetchSearchParamSetValues = () => {
          const searchParamSetId = this.getSearchParamSetId();
          if (!searchParamSetId) {
            return;
          }
          const promise = this.searchParamSetsPromise || crmApi4('SearchParamSet', 'get', {
            where: [
              ['id', '=', searchParamSetId],
              // check the searchParamSet ID is relevant to the current afform
              // (in case multiple on the page)
              ['afform_name', '=', this.getFormName()]
            ],
            select: ['id', 'filters', 'columns'],
          });
          this.searchParamSetPromise = promise.then((result) => {
            // searchParamSetsPromise will return multiple results so filter by id
            this.selectedSearchParamSet = result?.find((set) => set.id == searchParamSetId) || {};
            // reset the form so af-fields read these
            // values into their controllers
            $scope.$broadcast('afFormReset');
            // Wait a digest so af-fields finish reacting to afFormReset
            return $timeout(() => {}, 0);
          // Swallow rejections so whenReady() still resolves and the search display doesn't hang
          }, () => {});
          return this.searchParamSetPromise;
        };

        /**
         * Get search param set ID from URL hash param
         */
        this.getSearchParamSetId = () => ($scope && $scope.routeParams) ? $scope.routeParams._s : null;

        /**
         * Get fields that are facets (ie have defn.show_counts)
         */
        this.getFacets = () => {
          const fieldMeta = this.getFieldMeta();
          return Object.keys(fieldMeta).filter((key) => fieldMeta[key].show_counts);
        };

        this.setFacetCounts = (counts) => this.facetCounts = counts;

        this.getFacetCount = (fieldName, optionId) => {
          if (this.facetCounts === '?') {
            return '?';
          }
          if (!this.facetCounts) {
            // displays blur whilst loading/unknown
            return null;
          }
          // indexes are json-encoded @see \Civi\Api4\Action\SearchDisplay\Run::processFacetCountResult
          const optionIndex = JSON.stringify(optionId);
          if (this.facetCounts[fieldName] && this.facetCounts[fieldName][optionIndex]) {
            return this.facetCounts[fieldName][optionIndex];
          }
          return 0;
        };

        /**
         * Register a child af-field's initialization promise so whenReady()
         * waits for all fields regardless of DOM or $timeout order.
         *
         * @param {Promise} promise
         */
        this.registerFieldReady = (promise) => {
          fieldReadyPromises.push(promise);
        };

        /**
         * Returns a promise that resolves once initial filter values
         * (including store-values, routeParams, and any SearchParamSet) are populated.
         *
         * @returns {Promise}
         */
        this.whenReady = () => {
          this.readyPromise = this.readyPromise || $timeout(() => $q.all(fieldReadyPromises).then(() => this.searchParamSetPromise), 0);
          return this.readyPromise;
        };
      }
    };
  });
})(angular, CRM.$);
