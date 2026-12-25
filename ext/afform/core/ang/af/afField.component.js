(function(angular, $, _) {

  // A search-range value is an object like {'>=': 1}; a plain value may be a string, number, array or Date.
  function isPlainObject(value) {
    return value !== null && typeof value === 'object' &&
      (Object.getPrototypeOf(value) === Object.prototype || Object.getPrototypeOf(value) === null);
  }

  let afFieldId = 0;
  // Example usage: <div af-fieldset="myModel"><af-field name="do_not_email" /></div>
  angular.module('af').component('afField', {
    require: {
      afForm: '?^^afForm',
      afFieldset: '?^^afFieldset',
      afJoin: '?^^afJoin',
      afRepeatItem: '?^^afRepeatItem'
    },
    templateUrl: '~/af/afField.html',
    bindings: {
      fieldName: '@name',
      defn: '='
    },
    controller: function($scope, $element, crmApi4, $timeout) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform');
      const ctrl = this;
      // Prefix used for SearchKit explicit joins
      let namePrefix = '';
      // Either defn.options or chain select options loaded on-the-fly
      let fieldOptions = null;
      // "extra" fields do not belong to any entity.
      let isExtra = false;

      // Attributes for each of the low & high date fields when using search_range
      this.inputAttrs = [];

      this.$onInit = () => {
        // "extra" fields initially have no fieldName
        if (!this.fieldName) {
          isExtra = true;
          this.fieldName = this.defn.name;
          // Inside a repeating fieldset, bind to the repeat item's own per-slot
          // extras store so each slot's extra fields are independent. Join
          // repeats (getExtrasData() === null) and non-repeated extras fall
          // back to the single form-level extras object.
          const perSlotExtras = this.afRepeatItem && this.afRepeatItem.getExtrasData ? this.afRepeatItem.getExtrasData() : null;
          if (perSlotExtras !== null) {
            // Per-slot extras provider. An extra field inside a repeating
            // fieldset stores into this slot's own `extras` bag (a sibling of
            // `fields`/`joins` in the slot record) rather than the single
            // form-level extras object, so each slot's extra fields are
            // independent. We derive the provider from the real afRepeatItem so
            // it keeps the same shape the rest of afField expects from a repeat
            // provider (repeatIndex, afRepeat, outerRepeatItem, and
            // `'repeatIndex' in dataProvider` all resolve through the
            // prototype); only getFieldData is overridden, to target this
            // slot's extras instead of its entity fields.
            $scope.dataProvider = Object.create(this.afRepeatItem, {
              getFieldData: {value: () => this.afRepeatItem.getExtrasData()}
            });
          } else {
            $scope.dataProvider = this.afForm;
          }
        } else {
          const closestController = $($element).closest('[af-fieldset],[af-join],[af-repeat-item]');
          $scope.dataProvider = closestController.is('[af-repeat-item]') ? this.afRepeatItem : this.afJoin || this.afFieldset;
        }
        $scope.fieldId = CRM.utils.dashCase(this.fieldName) + '-' + afFieldId++;

        $element.addClass('af-field-type-' + CRM.utils.dashCase(this.defn.input_type));

        if (this.defn.input_attrs && this.defn.input_attrs.multiple) {
          $element.addClass('af-field-type-multiple');
        }

        this.fkEntity = this.defn.fk_entity || null;

        if (this.defn.name !== this.fieldName) {
          if (!this.defn.name) {
            console.error('Missing field definition for: ' + this.fieldName);
            return;
          }
          namePrefix = this.fieldName.substr(0, this.fieldName.length - this.defn.name.length);
        }

        if (this.defn.search_operator) {
          this.search_operator = this.defn.search_operator;
        }

        // Datepickers read these once when linking, so they must be set before the template renders
        if (this.defn.search_range && this.defn.is_date) {
          this.inputAttrs = [this.defn.input_attrs || {}];
          for (let i = 1; i <= 2; ++i) {
            const attrs = structuredClone(this.defn.input_attrs || {});
            attrs.placeholder = attrs['placeholder' + i];
            attrs.timePlaceholder = attrs['timePlaceholder' + i];
            this.inputAttrs.push(attrs);
          }
        }

        // get the field options
        fieldOptions = this.defn.options || null;

        // preparse if conditionals in options
        if (Array.isArray(fieldOptions)) {
          fieldOptions.forEach((option) => {
            if (option.if && typeof option.if === 'string') {
              option.if = CRM.afform.parseExpression(option.if);
            }
          });
        }

        // Ensure boolean options are truly boolean
        if (this.defn.data_type === 'Boolean') {
          if (Array.isArray(fieldOptions)) {
            fieldOptions.forEach((option) => option.id = !!option.id);
          } else {
            fieldOptions = [{id: true, label: ts('Yes')}, {id: false, label: ts('No')}];
          }
        }

        // is_primary field - watch others in this afRepeat block to ensure only one is selected
        if (this.fieldName === 'is_primary' && 'repeatIndex' in $scope.dataProvider) {
          fieldOptions = [{id: true, label: ''}];
          $scope.$watch('dataProvider.afRepeat.getEntityController().getData()', function (items, prev) {
            const index = $scope.dataProvider.repeatIndex;

            // Set first item to primary if there isn't a primary
            if (items && !index && !items.some((item) => item.is_primary)) {
              $scope.dataProvider.getFieldData().is_primary = true;
            }

            // Set this item to not primary if another has been selected
            if (items && prev &&
              items.length === prev.length &&
              items[index].is_primary &&
              prev[index].is_primary &&
              items.filter((item) => item.is_primary).length > 1
            ) {
              $scope.dataProvider.getFieldData().is_primary = false;
            }
          }, true);
        }

        // Watch conditional required attribute
        const afRequiredAttr = $element.attr('af-required');
        if (afRequiredAttr) {
          const expression = CRM.afform.parseExpression(afRequiredAttr);
          $scope.$watch(
            () => this.afForm.evaluateExpression(expression),
            (value) => ctrl.defn.required = value
          );
        }

        // Watch conditional disabled attribute
        const afDisabledAttr = $element.attr('af-disabled');
        if (afDisabledAttr) {
          const expression = CRM.afform.parseExpression(afDisabledAttr);
          $scope.$watch(
            () => this.afForm.evaluateExpression(expression),
            (value) => ctrl.defn.disabled = value
          );
        }

        // check for tokens in the default value
        let tokenDefault;
        const tokens = this.afForm?.identifyTokens(this.defn.afform_default);
        if (tokens && tokens.size) {
          const calculateValueWatcher = $scope.$watchCollection(() => Object.values(this.afForm.getTokenDisplayValues(tokens)), () => {
            if ($element[0].querySelector('.ng-touched')) {
              // user has touched this input, stop calculating
              calculateValueWatcher();
              return;
            }
            // A value the field got elsewhere, such as from a loaded record, is kept
            const value = $scope.getSetValue();
            if (tokenDefault !== undefined && value !== undefined && !angular.equals(value, tokenDefault)) {
              return;
            }
            setTokenDefault();
          });
        }


        // ChainSelect - watch control field & reload options as needed
        if (this.defn.input_type === 'ChainSelect' && this.defn.input_attrs.control_field) {
          const controlField = namePrefix + this.defn.input_attrs.control_field;
          let optionsRequestId = 0;
          $scope.$watch('dataProvider.getFieldData()["' + controlField + '"]', function(val) {
            const requestId = ++optionsRequestId;
            if (val && (typeof val === 'number' || val.length)) {
              $('input[crm-ui-select]', $element).addClass('loading').prop('disabled', true);
              // Keep this list of params in-sync with `PageTokenCredential::getAllowedApi4Calls`
              const params = {
                name: ctrl.afFieldset.getFormName(),
                modelName: ctrl.afFieldset.getName(),
                fieldName: ctrl.fieldName,
                joinEntity: ctrl.afJoin ? ctrl.afJoin.entity : null,
                values: $scope.dataProvider.getFieldData()
              };
              // Explicit maxBatchSize: permitted by `PageTokenCredential`, so safe to bundle even when auto-batching is disabled
              crmApi4('Afform', 'getOptions', params, {cache: true, priority: -10, maxBatchSize: 50})
                .then((data) => {
                  if (requestId !== optionsRequestId) {
                    return; // Control field has changed since this request
                  }
                  $('input[crm-ui-select]', $element)
                    .removeClass('loading')
                    .attr('placeholder', data.length ? ts('Select') : ts('None Found'))
                    .prop('disabled', !data.length);
                  fieldOptions = data;
                });
            } else {
              fieldOptions = null;
              // When control field is deselected, disable this field and set appropriate placeholder
              const ctrlFieldCtrl = $element.closest('[af-repeat-item], [af-join], [af-fieldset], form')
                .find(`af-field[name="${controlField}"]`).controller('afField');
              $('input[crm-ui-select]', $element)
                .attr('placeholder', ts('Choose %1 first', {1: ctrlFieldCtrl?.defn?.label}))
                .prop('disabled', true);
            }
          }, true);
        }

        // If the options are dynamic (chainselect, or conditional) then we need to watch them
        // and validate the selected value(s) in case of any option changes
        // Note: select2 sometimes fails to update when options are removed
        // from underneath it, so we manually update that too
        // @see https://lab.civicrm.org/dev/core/-/issues/5415
        if (this.defn.input_type === 'ChainSelect' || (Array.isArray(fieldOptions) && fieldOptions.some((o) => o && o.if && o.if.length))) {
          $scope.$watchCollection(() => this.getOptionIds(), () => this.validateValue());
        }

        // Dynamic foreign key
        if (this.defn.input_type === 'EntityRef' && this.defn.dfk_entities && this.defn.input_attrs.control_field) {
          const controlField = namePrefix + this.defn.input_attrs.control_field;
          $scope.$watch('dataProvider.getFieldData()["' + controlField + '"]', (val) => {
            if (val && val.length) {
              if (Array.isArray(val)) {
                this.fkEntity = this.defn.dfk_entities[val[0]];
              } else {
                this.fkEntity = this.defn.dfk_entities[val];
              }
            } else {
              this.fkEntity = null;
            }
          });
        }

        // Wait for parent controllers to initialize
        const readyPromise = $timeout(() => {
          initializeValue(true);
          $scope.$watch('$parent.routeParams', setValueFromRouteParams);
        });
        ctrl.afFieldset?.registerFieldReady?.(readyPromise);

        // Sets field value dynamically based on route parameters
        // Note: routeParams might come from the url, or they could be passed via a modal popup
        function setValueFromRouteParams(routeParams) {
          if (!routeParams) {
            return;
          }
          // Unique field name = entity_name index . join . field_name
          const entityName = ctrl.afFieldset?.getName();
          const joinEntity = ctrl.afJoin?.entity;
          let uniquePrefix = '';
          if (!isExtra && entityName) {
            const index = ctrl.getEntityIndex();
            uniquePrefix = entityName + (index ? index + 1 : '') + (joinEntity ? '.' + joinEntity : '') + '.';
          }
          // Set default value from url with uniquePrefix + fieldName
          if ((uniquePrefix + ctrl.fieldName) in routeParams) {
            setValue(routeParams[uniquePrefix + ctrl.fieldName]);
          }
          // Set default value from url with fieldName only
          else if (ctrl.fieldName in routeParams) {
            setValue(routeParams[ctrl.fieldName]);
          }
          else if (!isExtra && routeParams._s) {
            setValue(ctrl.afFieldset.getSearchParamSetFieldValue(ctrl.fieldName));
          }
        }

        function setTokenDefault() {
          setValue(ctrl.afForm.replaceTokens(ctrl.defn.afform_default));
          tokenDefault = angular.copy($scope.getSetValue());
        }

        // Value precedence, lowest first: afform_default, stored value (first load only),
        // SearchParamSet, route params. On first load the routeParams watch applies the last two.
        function initializeValue(firstLoad) {
          // Keep a value the field finds on load, e.g. prefilled before its af-if opened, or copied by af-repeat
          if (firstLoad && $scope.dataProvider.getFieldData()[ctrl.fieldName] !== undefined) {
            return;
          }
          if (firstLoad && ctrl.afFieldset?.getStoredValue(ctrl.fieldName) !== undefined) {
            setValue(ctrl.afFieldset.getStoredValue(ctrl.fieldName));
          }
          // Set default value based on field defn
          else if ('afform_default' in ctrl.defn) {
            if (ctrl.afForm?.identifyTokens(ctrl.defn.afform_default)) {
              setTokenDefault();
            }
            else {
              setValue(ctrl.defn.afform_default);
            }
          }

          if (ctrl.defn.search_range) {
            // Initialize value as object unless using relative date select
            const initialVal = $scope.dataProvider.getFieldData()[ctrl.fieldName];
            if (!Array.isArray($scope.dataProvider.getFieldData()[ctrl.fieldName]) &&
              (ctrl.defn.input_type !== 'Select' || !ctrl.defn.is_date || initialVal === '{}')
            ) {
              $scope.dataProvider.getFieldData()[ctrl.fieldName] = {};
            }
          }

          // Apply route/SearchParamSet values on first load, or on reset when a SearchParamSet is active
          if (firstLoad || ctrl.afFieldset?.selectedSearchParamSet?.filters) {
            setValueFromRouteParams($scope.$parent.routeParams);
          }
        }

        // Reinitialize value when resetting form
        $scope.$on('afFormReset', function() {
          delete $scope.dataProvider.getFieldData()[ctrl.fieldName];
          initializeValue(false);
        });
      };

      // When this field is removed by afIf, also remove its value from the data model.
      $scope.$on('afIfDestroy', function() {
        if (ctrl.defn.input_type !== 'DisplayOnly') {
          delete $scope.dataProvider.getFieldData()[ctrl.fieldName];
        }
      });

      // correct the type for the value, make sure numbers are numbers and not string
      function correctValueType(value, dataType) {
        // let's skip type correction for null values
        if (value === null) {
          return value;
        }

        // if value is a number than change it to number
        if (Array.isArray(value)) {
          return value.map((val) => correctValueType(val, dataType));
        } else if (dataType === 'Integer' || dataType === 'Float') {
          return Number(value);
        } else if (dataType === 'Boolean') {
          return (value == 1);
        }
        return value;
      }

      this.isMultiple = function() {
        return (
          (['Select', 'EntityRef', 'ChainSelect'].includes(ctrl.defn.input_type) && ctrl.defn.input_attrs.multiple) ||
          ((ctrl.defn.input_type === 'CheckBox' || ctrl.defn.input_type === 'Toggle') && ctrl.defn.data_type !== 'Boolean') ||
          ((ctrl.defn.input_type === 'Hidden' || ctrl.defn.input_type === 'DisplayOnly') && (ctrl.defn.serialize || ctrl.defn.data_type === 'Array'))
        );
      };

      // A range such as "5-10", "-5-10" or "5-": a leading minus is a sign, an empty or invalid bound is left out
      function parseNumberRange(text) {
        const separator = text.indexOf('-', 1);
        const bounds = separator < 0 ? [text, ''] : [text.slice(0, separator), text.slice(separator + 1)];
        const range = {};
        ['>=', '<='].forEach((op, index) => {
          const bound = Number(bounds[index]);
          if (bounds[index] !== '' && !isNaN(bound)) {
            range[op] = bound;
          }
        });
        return range;
      }

      // Set default value; ensure data type matches input type
      function setValue(value) {
        // For values passed from the url, split
        if (typeof value === 'string' && ctrl.isMultiple()) {
          value = value.split(',');
        }
        // When reloading values for fields with operators, the stored value is an object "operator"
        if (typeof value === 'object' && value !== null && !Array.isArray(value) && ctrl.search_operator) {
          // if the operator is a user select, load from the passed value
          // (we expect the value to be an Object with a single key)
          if (ctrl.defn.expose_operator) {
            ctrl.search_operator = Object.keys(value)[0];
          }
          value = value[ctrl.search_operator] ? value[ctrl.search_operator] : null;
        }
        // Support "Select Current User" default
        if (ctrl.defn.input_type === 'EntityRef' && ['Contact', 'Individual'].includes(ctrl.fkEntity)) {
          if (value === 'user_contact_id') {
            value = CRM.config.cid;
          } else if (Array.isArray(value)) {
            value = value.map((contactId) => contactId === 'user_contact_id' ? CRM.config.cid : contactId);
          }
        }
        const isNumberRange = ctrl.defn.input_type === 'Number' && ctrl.defn.search_range;
        // correct the value type
        if (ctrl.defn.input_type !== 'DisplayOnly' && !isNumberRange) {
          value = correctValueType(value, ctrl.defn.data_type);
        }

        if (ctrl.defn.input_type === 'Date' && typeof value === 'string' && value.startsWith('now')) {
          value = getRelativeDate(value, ctrl.defn.input_attrs.time);
        }
        if (isNumberRange) {
          if (!isPlainObject(value)) {
            value = parseNumberRange('' + value);
          }
        } else if (ctrl.defn.input_type === 'Number') {
          value = Number(value);
        }
        // Initialze search range unless the field also has options (as in a date search) and
        // the default value is a valid option.
        else if (ctrl.defn.search_range && !isPlainObject(value) &&
          !(ctrl.defn.options && ctrl.defn.options.some((option) => option.id === value))
        ) {
          value = {
            '>=': ('' + value).split('-')[0],
            '<=': ('' + value).split('-')[1] || '',
          };
        }
        $scope.getSetValue(value);
      }

      // Get the repeat index of the entity fieldset (not the join)
      ctrl.getEntityIndex = function() {
        // If already in a join repeat, look up the outer repeat
        if ('repeatIndex' in $scope.dataProvider && $scope.dataProvider.afRepeat.getRepeatType() === 'join') {
          return $scope.dataProvider.outerRepeatItem ? $scope.dataProvider.outerRepeatItem.repeatIndex : 0;
        } else {
          return ctrl.afRepeatItem ? ctrl.afRepeatItem.repeatIndex : 0;
        }
      };

      ctrl.isReadonly = function() {
        if (!isExtra && ctrl.defn.input_attrs && ctrl.defn.input_attrs.autofill && !ctrl.afJoin) {
          return ctrl.afFieldset.getEntity()?.actions?.[ctrl.defn.input_attrs.autofill] === false;
        }
        // TODO: Not actually used, but could be used if we wanted to render displayOnly
        // fields as more than just raw data. I think we probably ought to do so for entityRef fields
        // Since the ids are kind of meaningless. Making that change would require adding a function
        // to get the widget template rather than just concatenating the input_type into an ngInclude.
        return ctrl.defn.input_type === 'DisplayOnly';
      };

      this.isDisabled = (opt = null) => {
        if (this.defn.disabled) {
          return true;
        }
        if (this.defn.input_type === 'EntityRef' && !this.fkEntity) {
          return true;
        }
        if (this.isReadonly()) {
          return true;
        }
        if (opt && opt.disabled) {
          return true;
        }
        return false;
      };

      ctrl.getDisplayValue = function(value) {
        if (value === undefined || value === null || value === '' || (Array.isArray(value) && !value.length)) {
          return '';
        }
        if (Array.isArray(fieldOptions)) {
          let keys = Array.isArray(value) ? value : [value];
          let options = fieldOptions.filter((option) => keys.includes(option.id));
          return options.map((option) => option.label).join(', ');
        }
        if (ctrl.defn.data_type === 'Date' || ctrl.defn.data_type === 'Timestamp') {
          try {
            return CRM.utils.formatDate(value, null, ctrl.defn.data_type === 'Timestamp');
          } catch (e) {
            return '';
          }
        }
        if (ctrl.fkEntity) {
          // EntityRef fields: fetch label via API if not already present
          // This is async, so we return a placeholder and update later
          const ids = Array.isArray(value) ? value : [value];
          if (!ctrl._entityLabels) {
            ctrl._entityLabels = {};
          }
          // Call autocomplete api
          if (!(ids.join() in ctrl._entityLabels)) {
            ctrl._entityLabels[ids.join()] = null;
            const params = ctrl.getAutocompleteParams();
            params.ids = ids;
            // Explicit maxBatchSize: permitted by `PageTokenCredential`, so safe to bundle even when auto-batching is disabled
            crmApi4(ctrl.fkEntity, 'autocomplete', params, {cache: true, priority: -10, maxBatchSize: 50})
              .then((result) => {
                // Join all labels
                ctrl._entityLabels[ids.join()] = result.map((item) => item.label).join(', ');
              });
          }
          return ctrl._entityLabels[ids.join()] || ts('Loading...');
        }
        return value;
      };

      // ngChange callback from Existing entity field
      ctrl.onSelectEntity = function() {
        if (ctrl.afForm && ctrl.defn.input_attrs && ctrl.defn.input_attrs.autofill) {
          const val = $scope.getSetSelect();
          const entity = ctrl.afFieldset.modelName;
          const entityIndex = ctrl.getEntityIndex();
          const joinEntity = ctrl.afJoin ? ctrl.afJoin.entity : null;
          const joinIndex = ctrl.afJoin && $scope.dataProvider.repeatIndex || 0;
          ctrl.afFieldset.afFormCtrl.loadData(entity, entityIndex, val, ctrl.defn.name, joinEntity, joinIndex);
        }
      };

      // Params for the Afform.submitFile API when uploading a file field
      ctrl.getFileUploadParams = function() {
        return {
          modelName: ctrl.afFieldset.getName(),
          fieldName: ctrl.fieldName,
          joinEntity: ctrl.afJoin ? ctrl.afJoin.entity : null,
          entityIndex: ctrl.getEntityIndex(),
          joinIndex: ctrl.afJoin && $scope.dataProvider.repeatIndex || null
        };
      };

      ctrl.getAutocompleteParams = function() {
        let fieldName = isExtra ? 'extra' : ctrl.afFieldset.getName();
        // Append join name which will be unpacked by AfformAutocompleteSubscriber::processAfformAutocomplete
        if (!isExtra && ctrl.afJoin) {
          fieldName += '+' + ctrl.afJoin.entity;
        }
        fieldName += ':' + ctrl.fieldName;
        return {
          formName: 'afform:' + ctrl.afFieldset.getFormName(),
          fieldName: fieldName,
          values: $scope.dataProvider.getFieldData()
        };
      };

      $scope.getOptions = () => {
        // field options is sometimes set to null
        if (!Array.isArray(fieldOptions)) {
          return [];
        }

        if (this.defn.show_counts) {
          // update option counts and sort in place (so that order is preserved
          // until new counts are set)
          fieldOptions.forEach((opt) => opt.count = this.getFacetCount(opt.id));
          fieldOptions.sort((a, b) => b.count - a.count);

          // disable options with 0 count unless they are selected
          const current = $scope.dataProvider.getFieldData()[this.fieldName];
          fieldOptions.forEach((opt) => {
            const selected = ((Array.isArray(current) ? current : [current]).includes(opt.id));
            opt.disabled = !selected && (opt.count === 0);
          });
        }

        // check and evaluate any conditionals if present
        return fieldOptions.filter((opt) => {
          if (!opt.if || !opt.if.length) return true;
          try {
            return this.afForm.evaluateExpression(opt.if);
          } catch (e) {
            // Permissive: misconfigured rule => visible. Server-side checks
            // are still authoritative.
            console.warn('[afField] `if` evaluation failed for option', opt.id, e);
            return true;
          }
        });
      };

      this.getOptionIds = () => $scope.getOptions().map((o) => o.id);

      this.validateValue = () => {
        const current = $scope.dataProvider.getFieldData()[this.fieldName];
        const options = this.getOptionIds();

        if (Array.isArray(current)) {
          // Remove any invalid options from value array
          const valid = current.filter((v) => options.includes(v));
          // If any options were removed, update the model
          if (valid.length < current.length) {
            $scope.dataProvider.getFieldData()[this.fieldName] = valid;
          }
        } else {
          // Unset single value if invalid
          if (!options.includes(current)) {
            delete $scope.dataProvider.getFieldData()[this.fieldName];
          }
        }
        // Re-render Select2 with the current valid selection
        $element.find('input[crm-ui-select]').controller('ngModel')?.$render();
      };

      $scope.select2Options = () => ({
        // color/icon/description are what crmSelect2's default formatCrmSelect2 renderer
        // looks for on each result - carrying them through here is what lets e.g. a tags
        // filter show the same colored swatches as everywhere else tags are picked.
        results: $scope.getOptions().map((opt) => ({
          id: opt.id,
          text: this.defn.show_counts ? `${opt.label} (${opt.count ?? '?'})` : opt.label,
          color: opt.color,
          icon: opt.icon,
          description: opt.description,
          disabled: opt.disabled
        }))
      });

      this.onChangeOperator = function() {
        $scope.dataProvider.getFieldData()[ctrl.fieldName] = {};
      };

      // Getter/Setter function for most fields (except select & entityRef)
      $scope.getSetValue = function(val) {
        const currentVal = $scope.dataProvider.getFieldData()[ctrl.fieldName];
        // Setter
        if (arguments.length) {
          // A single Boolean CheckBox transitioning from checked (true) to unchecked in a
          // search filter context means "remove filter" (null), not "filter for false".
          const isUserUnchecking = val === false && currentVal === true;
          const isSingleBooleanCheckbox = ctrl.defn.input_type === 'CheckBox' && !ctrl.isMultiple();
          const isSearchFilterContext = !ctrl.afFieldset.afFormCtrl && !ctrl.search_operator;
          if (isUserUnchecking && isSingleBooleanCheckbox && isSearchFilterContext) {
            val = null;
          }
          if (ctrl.search_operator) {
            if (typeof currentVal !== 'object') {
              $scope.dataProvider.getFieldData()[ctrl.fieldName] = {};
            }
            return ($scope.dataProvider.getFieldData()[ctrl.fieldName][ctrl.search_operator] = val);
          }
          return ($scope.dataProvider.getFieldData()[ctrl.fieldName] = val);
        }
        // Getter
        if (ctrl.search_operator) {
          return (currentVal || {})[ctrl.search_operator];
        }
        return currentVal;
      };

      // Getter/Setter function for fields of type select or entityRef.
      $scope.getSetSelect = function(val) {
        const currentVal = $scope.dataProvider.getFieldData()[ctrl.fieldName];
        // Setter - transform raw string/array from Select2 into correct data type
        if (arguments.length) {
          if (ctrl.defn.is_date) {
            // The '{}' string is a placeholder for "choose date range"
            if (val === '{}') {
              val = !isPlainObject(currentVal) ? {} : currentVal;
            }
          }
          // If search_range, this select is the "low" value (the high value uses ng-model without a getterSetter fn)
          else if (ctrl.defn.search_range) {
            return ($scope.dataProvider.getFieldData()[ctrl.fieldName]['>='] = val);
          }
          else if (ctrl.search_operator) {
            if (typeof currentVal !== 'object') {
              $scope.dataProvider.getFieldData()[ctrl.fieldName] = {};
            }
            return ($scope.dataProvider.getFieldData()[ctrl.fieldName][ctrl.search_operator] = val);
          }
          if (ctrl.defn.data_type === 'Boolean') {
            return ($scope.dataProvider.getFieldData()[ctrl.fieldName] = (val === 'true'));
          }
          if (ctrl.defn.data_type === 'Integer' || ctrl.defn.data_type === 'Float') {
            if (typeof val === 'string') {
              return ($scope.dataProvider.getFieldData()[ctrl.fieldName] = val.length ? Number(val) : null);
            } else if (Array.isArray(val)) {
              return ($scope.dataProvider.getFieldData()[ctrl.fieldName] = val.map(Number));
            }
          }
          return ($scope.dataProvider.getFieldData()[ctrl.fieldName] = val);
        }
        // Getter - transform data into a simple string or array for Select2
        if (ctrl.defn.is_date) {
          return isPlainObject(currentVal) ? '{}' : currentVal;
        }
        // If search_range, this select is the "low" value (the high value uses ng-model without a getterSetter fn)
        else if (ctrl.defn.search_range) {
          return currentVal['>='];
        }
        else if (ctrl.search_operator) {
          return (currentVal || {})[ctrl.search_operator];
        }
        // Convert false to "false" and 0 to "0"
        else if (!ctrl.isMultiple() && (typeof currentVal === 'boolean' || typeof currentVal === 'number')) {
          return JSON.stringify(currentVal);
        }
        return currentVal;
      };

      function getRelativeDate(dateString, includeTime) {
        const parts = dateString.split(' ');
        const baseDate = new Date();
        let unit = parts[2] || 'day';
        let offset = parseInt(parts[1] || '0', 10);

        switch (unit) {
          case 'week':
            offset *= 7;
            break;

          case 'year':
            offset *= 365;
        }
        let newDate = new Date(baseDate.getTime() + offset * 24 * 60 * 60 * 1000);
        let localYear = newDate.getFullYear();
        let localMonth = String(newDate.getMonth() + 1).padStart(2, '0'); // Months are 0-indexed
        let localDay = String(newDate.getDate()).padStart(2, '0');
        let defaultDate = `${localYear}-${localMonth}-${localDay}`; // Format YYYY-MM-DD

        if (includeTime) {
          defaultDate += ' ' + newDate.toTimeString().slice(0,8);
        }
        return defaultDate;
      }

      this.getFacetCount = (optionId) => this.afFieldset?.getFacetCount(this.fieldName, optionId);

    }
  });
})(angular, CRM.$, CRM._);
