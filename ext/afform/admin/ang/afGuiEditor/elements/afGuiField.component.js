// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";
  let afGuiFieldId = 0;
  angular.module('afGuiEditor').component('afGuiField', {
    templateUrl: '~/afGuiEditor/elements/afGuiField.html',
    bindings: {
      node: '=',
      deleteThis: '&'
    },
    require: {
      editor: '^^afGuiEditor',
      container: '^^afGuiContainer'
    },
    controller: function($scope, afGui, $timeout) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
      const ctrl = this;
      const singleElement = [''];
      // When search-by-range is enabled the second element gets a suffix for some properties like "placeholder2"
      const rangeElements = ['', '2'];
      const dateRangeElements = ['1', '2'];
      const yesNo = [
        {id: true, label: ts('Yes')},
        {id: false, label: ts('No')}
      ];

      let entityRefOptions = [];
      let searchJoins = null;

      $scope.editingOptions = false;
      $scope.fieldId = 'af-gui-field-' + afGuiFieldId++;

      this.$onInit = function() {
        ctrl.hasDefaultValue = !!getSet('afform_default');
        setFieldDefn();
        ctrl.inputTypes = structuredClone(afGui.meta.inputTypes);
        ctrl.inputTypes.forEach((type) => {
          type.enabled = inputTypeCanBe(type.name);
          // Change labels for EntityRef fields
          if (ctrl.getDefn().input_type === 'EntityRef') {
            const entity = ctrl.getFkEntity();
            if (entity && type.name === 'EntityRef') {
              type.label = ts('Autocomplete %1', {1: entity.label});
            }
            if (entity && type.name === 'Number') {
              type.label = ts('%1 ID', {1: entity.label});
            }
            if (entity && type.name === 'Select') {
              type.label = ts('Select Form %1', {1: entity.label});
            }
          }
        });
        // Quick-add links for autocompletes
        this.quickAddLinks = [];
        const allowedEntity = (ctrl.getFkEntity() || {}).entity;
        (CRM.config.quickAdd || []).forEach((link) => {
          // A reference to an entity (e.g. Contact) also accepts its facades (e.g. Individual)
          if (allowedEntity && [link.entity, afGui.resolveFacade(link.entity)].includes(allowedEntity)) {
            this.quickAddLinks.push({
              id: link.path,
              icon: link.icon,
              text: link.title,
            });
          }
        });
        this.searchOperators = CRM.afAdmin.search_operators;
        // If field has limited operators, set appropriately
        if (ctrl.fieldDefn.operators && ctrl.fieldDefn.operators.length) {
          this.searchOperators = Object.fromEntries(Object.entries(this.searchOperators).filter(([op]) => ctrl.fieldDefn.operators.includes(op)));
        }
        this.isMultiFieldFilter = ctrl.node.name?.includes(',');
      };

      this.getFkEntity = function() {
        const fkEntity = ctrl.getDefn().fk_entity;
        return ctrl.editor.meta.entities[fkEntity];
      };

      this.isSearch = () => this.editor.getFormType() === 'search';

      this.canBeRange = () => {
        // Range search only makes sense for search display forms
        return this.isSearch() &&
          // Hack for postal code which is not stored as a number but can act like one
          (ctrl.getFieldName().substr(-11) === 'postal_code' || (
            // Multiselects cannot use range search
            !ctrl.getDefn().input_attrs.multiple &&
            // DataType & inputType must make sense for a range
            ['Date', 'Timestamp', 'Integer', 'Float', 'Money'].includes(ctrl.getDefn().data_type) &&
            ['Date', 'Number', 'Select'].includes($scope.getProp('input_type'))
        ));
      };

      this.canBeFacet = () => this.isSearch() && !this.isMultiFieldFilter &&
        ['CheckBox', 'Radio', 'Select'].includes($scope.getProp('input_type')) &&
        !['Date', 'Timestamp'].includes(this.getDefn().data_type) &&
        !$scope.getProp('search_operator') &&
        !$scope.getProp('expose_operator') &&
        !$scope.getProp('search_range');

      const defaultStyles = [{value: '', label: ts('Default')}];
      const inputStylesByType = {};
      for (const s of (CRM.afAdmin.field_styles || [])) {
        if (!inputStylesByType[s.grouping]) {
          inputStylesByType[s.grouping] = [{value: '', label: ts('Default')}];
        }
        inputStylesByType[s.grouping].push({value: s.value, label: s.label});
      }

      this.getInputStyles = function() {
        return inputStylesByType[$scope.getProp('input_type')] || defaultStyles;
      };

      // This is a guard against an empty "other" selection.
      let userChoseOther = false;

      this.getSetStyleSelect = function(val) {
        if (arguments.length) {
          userChoseOther = (val === '_other_');
          if (!userChoseOther) {
            getSet('input_style', val);
          }
          return val;
        }
        const current = getSet('input_style');
        const styles = ctrl.getInputStyles();
        if (current && (!styles || !styles.some(s => s.value === current))) {
          return '_other_';
        }
        return userChoseOther ? '_other_' : current;
      };

      this.canBeMultiple = () => {
        if (!this.isSearch() ||
          ['Date', 'Timestamp'].includes(ctrl.getDefn().data_type) ||
          !(['Select', 'EntityRef', 'ChainSelect'].includes($scope.getProp('input_type')))
        ) {
          return false;
        }
        const op = $scope.getSetOperator();
        return (!op || ['_EXPOSE_', 'IN', 'NOT IN'].includes(op));
      };

      this.getRangeElements = function(type) {
        if (!$scope.getProp('search_range') || (type === 'Select' && ctrl.getDefn().input_type === 'Date')) {
          return singleElement;
        }
        return type === 'Date' ? dateRangeElements : rangeElements;
      };

      // Returns the original field definition from metadata
      this.getDefn = function() {
        const fieldName = ctrl.getFieldName();
        let defn;
        if (fieldName) {
          defn = afGui.getField(ctrl.container.getFieldEntityType(fieldName), fieldName);
          // Calc fields are specific to a search display, not part of the schema
          if (!defn && ctrl.container.getSearchDisplay()) {
            const searchDisplay = ctrl.container.getSearchDisplay();
            defn = searchDisplay.calc_fields.find((field) => field.name === fieldName);
          }
        } else if (ctrl.node.defn?.input_type) {
          // Extra (non-entity) field: seed from the inputType's extra_defn
          const inputType = afGui.meta.inputTypes.find((t) => t.name === ctrl.node.defn.input_type);
          if (inputType?.extra_defn) {
            defn = structuredClone(inputType.extra_defn);
          }
        }
        defn = defn || {
          label: ts('Untitled'),
          required: false
        };
        // Clone to prevent mutating shared metadata objects
        defn = structuredClone(defn);
        if (!defn.input_attrs || !Object.keys(defn.input_attrs).length) {
          defn.input_attrs = {};
        }
        const suffix = this.getSuffix();
        if (suffix) {
          if (!defn || !defn.options) {
            console.warn(`Invalid field with suffix but no options: ${fieldName}:${suffix}`);
            return;
          }
          defn.options = defn.options.map((opt) => {
            opt.id = opt[suffix];
            return opt;
          });
        }
        return defn;
      };

      // Search filters can contain multiple field names joined by a comma. Return the first as the primary.
      // Strip any suffix
      this.getFieldName = () => ctrl.node.name?.split(',')[0].split(':')[0];

      this.getSuffix = () => ctrl.node.name?.split(',')[0].split(':')[1];

      // Get the api entity this field belongs to
      this.getEntity = function() {
        const fieldName = ctrl.getFieldName();
        return fieldName ? afGui.getEntity(ctrl.container.getFieldEntityType(fieldName)) : null;
      };

      $scope.getOriginalLabel = function() {
        // Generic (non-entity) field
        if (!ctrl.node.name) {
          const genericField = afGui.meta.inputTypes.find((field) => field.name === ctrl.node.defn?.input_type);
          return genericField ? ts('Extra %1', {1: genericField.label}) : ts('Extra Field');
        }
        // Use afform entity if available (e.g. "Individual1")
        if (ctrl.container.getEntityName()) {
          return ctrl.editor.getEntity(ctrl.container.getEntityName()).label + ': ' + ctrl.getDefn().label;
        }
        // Use generic entity (e.g. "Contact")
        return ctrl.getEntity().label + ': ' + ctrl.getDefn().label;
      };

      $scope.hasOptions = function() {
        const inputType = $scope.getProp('input_type');
        if (inputType === 'Range' && ctrl.getOptions()) {
          return true;
        }
        return ['CheckBox', 'Toggle', 'Radio', 'Select'].includes(inputType) &&
          !(inputType === 'CheckBox' && ctrl.getDefn().data_type === 'Boolean');
      };

      this.getOptions = function() {
        if (ctrl.fieldDefn.options) {
          return ctrl.fieldDefn.options;
        }
        return this.getOriginalOptions();
      };

      this.getOriginalOptions = function () {
        if (ctrl.getDefn().input_type === 'EntityRef') {
          // Build a list of all entities in this form that can be referenced by this field.
          const fkEntity = ctrl.getDefn().fk_entity;
          const newOptions = ctrl.editor.getEntities()
            .filter((entity) => [entity.type, afGui.resolveFacade(entity.type)].includes(fkEntity))
            .map((entity) => ({id: entity.name, label: entity.label}));
          // Store it in a stable variable for the sake of ng-repeat
          if (!angular.equals(newOptions, entityRefOptions)) {
            entityRefOptions = newOptions;
          }
          return entityRefOptions;
        }
        if (['Date', 'Timestamp'].includes($scope.getProp('data_type'))) {
          ctrl.node.defn = ctrl.node.defn || {};
          return $scope.getProp('search_range') ? CRM.afGuiEditor.dateRanges : CRM.afGuiEditor.dateRanges.slice(1);
        }
        return ctrl.getDefn().options || (ctrl.getDefn().data_type === 'Boolean' ? yesNo : null);
      };

      this.getInputTypeTemplate = () => {
        const selectedType = $scope.getProp('input_type');
        const meta = this.inputTypes.find((type) => type.name === selectedType);

        if (!meta || !meta.admin_template) {
          return '~/afGuiEditor/inputType/Missing.html';
        }

        return meta.admin_template;
      };

      $scope.resetOptions = function() {
        delete ctrl.node.defn.options;
      };

      $scope.editOptions = function() {
        $scope.editingOptions = true;
        $('#afGuiEditor').addClass('af-gui-editing-content');
      };

      function inputTypeCanBe(type) {
        const defn = ctrl.getDefn();
        if (defn.input_type === type) {
          return true;
        }
        if (defn.readonly && !ctrl.isSearch()) {
          switch (type) {
            case 'DisplayOnly':
            case 'Hidden':
              return true;

            default:
              return false;
          }
        }
        switch (type) {
          case 'CheckBox':
          case 'Toggle':
          case 'Radio':
            return defn.options || defn.data_type === 'Boolean';

          case 'Select':
            return defn.options || defn.data_type === 'Boolean' || (defn.input_type === 'EntityRef' && !ctrl.isSearch()) || (defn.input_type === 'Date' && ctrl.isSearch());

          case 'Date':
            return defn.input_type === 'Date';

          case 'TextArea':
          case 'RichTextEditor':
            return (defn.data_type === 'Text' || defn.data_type === 'String');

          case 'Text':
            return !(defn.options || defn.input_type === 'Date' || defn.input_type === 'EntityRef' || defn.data_type === 'Boolean');

          case 'Number':
            return !(defn.options || defn.data_type === 'Boolean');

          case 'Range':
            return (defn.data_type === 'Integer' || defn.data_type === 'Float' || defn.data_type === 'Money');

          case 'DisplayOnly':
          case 'Hidden':
            return true;

          default:
            return false;
        }
      }

      // Returns a value from either the local field defn or the base defn
      $scope.getProp = function(propName, defaultValue) {
        const path = propName.split('.');
        const item = path.pop();
        const localDefn = drillDown(ctrl.node.defn || {}, path);
        if (typeof localDefn[item] !== 'undefined') {
          return localDefn[item];
        }
        const fieldDefn = drillDown(ctrl.getDefn(), path);
        if (typeof fieldDefn[item] !== 'undefined') {
          return fieldDefn[item];
        }
        return defaultValue;
      };

      // Checks for a value in either the local field defn or the base defn
      $scope.propIsset = function(propName) {
        const val = $scope.getProp(propName);
        return !(typeof val === 'undefined' || val === null);
      };

      $scope.getRangeProp = (prop) => {
        const options = this.getOptions();
        if (!options) {
          const val = $scope.getProp('input_attrs.' + prop);
          // Set these all explicitly if not set
          if (typeof val === 'undefined') {
            ctrl.node.defn = ctrl.node.defn || {};
            ctrl.node.defn.input_attrs = ctrl.node.defn.input_attrs || {};
            switch (prop) {
              case 'min':
                return (ctrl.node.defn.input_attrs.min = 0);
              case 'max':
                return (ctrl.node.defn.input_attrs.max = 99);
              case 'step':
                return (ctrl.node.defn.input_attrs.step = 1);
            }
          }
          return val;
        }
        // Calculate min, max and range based on options
        switch (prop) {
          case 'min':
            return Math.min(...options.map(opt => Number(opt.id)));
          case 'max':
            return Math.max(...options.map(opt => Number(opt.id)));
          case 'step':
            const values = options.map(opt => Number(opt.id)).sort((a, b) => a - b);
            // Return difference between first two values, or 1 if not enough values
            return values.length > 1 ? values[1] - values[0] : 1;
        }
      };

      $scope.toggleLabel = function() {
        ctrl.node.defn = ctrl.node.defn || {};
        if (ctrl.node.defn.label === false) {
          delete ctrl.node.defn.label;
        } else {
          ctrl.node.defn.label = false;
        }
      };

      $scope.toggleMultiple = function() {
        const newVal = getSet('input_attrs.multiple', !getSet('input_attrs.multiple'));
        if (newVal && getSet('search_range')) {
          getSet('search_range', false);
        }
      };

      $scope.toggleSearchRange = function() {
        const newVal = getSet('search_range', !getSet('search_range'));
        if (newVal && getSet('input_attrs.multiple')) {
          getSet('input_attrs.multiple', false);
        }
        if (ctrl.hasDefaultValue) {
          $scope.toggleDefaultValue();
        }
      };

      $scope.toggleAttr = function(attr) {
        getSet(attr, !getSet(attr));
      };

      $scope.deleteAttr = (name) => {
        delete ctrl.node[name];
      };

      $scope.isDisplayOnly = () => {
        return $scope.getProp('input_type') === 'DisplayOnly';
      };

      this.isReadOnly = () => {
        return !!ctrl.getDefn().readonly || $scope.getProp('input_type') === 'DisplayOnly';
      };
      $scope.isReadOnly = this.isReadOnly;

      $scope.toggleHelp = function(position) {
        getSet('help_' + position, $scope.propIsset('help_' + position) ? null : (ctrl.getDefn()['help_' + position] || ts('Enter text')));
      };

      this.isMultiSelect = () => {
        return ($scope.getProp('data_type') !== 'Boolean' &&
          ($scope.getProp('input_type') === 'CheckBox' || $scope.getProp('input_type') === 'Toggle' || $scope.getProp('input_attrs.multiple')));
      };

      function setFieldDefn() {
        const baseDefn = ctrl.getDefn();
        // Deeply merge defn to include nested settings e.g. `input_attrs.time`.
        ctrl.fieldDefn = angular.merge({}, baseDefn, ctrl.node.defn);
        // The most this field can store, if it declares a limit of its own.
        ctrl.maxlengthLimit = baseDefn?.input_attrs?.maxlength;
        // Undo deep merge of options array.
        if (ctrl.node.defn && ctrl.node.defn.options) {
          ctrl.fieldDefn.options = structuredClone(ctrl.node.defn.options);
        }
      }

      $scope.toggleDefaultValue = function() {
        if (ctrl.hasDefaultValue) {
          getSet('afform_default', undefined);
          ctrl.hasDefaultValue = false;
        } else {
          ctrl.hasDefaultValue = true;
          // Boolean default value should be set right away, as there are no options
          if (ctrl.getDefn().data_type === 'Boolean') {
            getSet('afform_default', true);
          }
        }
      };

      // Return `true` if field has a default value and it's not a boolean or relative date
      this.hasDefaultValueInput = function() {
        return ctrl.hasDefaultValue && ctrl.getDefn().data_type !== 'Boolean' && ctrl.defaultDateType() === 'fixed';
      };

      this.allowTokensInDefault = () => this.editor.getFormType() === 'form' && ['Text', 'TextArea', 'Hidden', 'DisplayOnly'].includes(this.fieldDefn.input_type);

      this.defaultDateType = function(newValue) {
        if (arguments.length) {
          if (newValue === 'relative') {
            getSet('afform_default', 'now +0 day');
          }
          if (newValue === 'now') {
            getSet('afform_default', 'now');
          }
          if (newValue === 'fixed') {
            getSet('afform_default', '');
          }
        }
        if (this.fieldDefn.input_type === 'Date') {
          const defaultVal = getSet('afform_default');
          if (defaultVal === 'now') {
            return 'now';
          }
          else if (typeof defaultVal === 'string' && defaultVal.startsWith('now')) {
            return 'relative';
          }
        }
        return 'fixed';
      };

      this.defaultDateOffset = function(newValue) {
        let defaultVals = getSet('afform_default').split(' ');
        if (arguments.length) {
          defaultVals[1] = newValue < 0 ? newValue : '+' + newValue;
          getSet('afform_default', defaultVals.join(' '));
        }
        return parseInt(defaultVals[1], 10);
      };

      this.defaultDateUnit = function(newValue) {
        let defaultVals = getSet('afform_default').split(' ');
        if (arguments.length) {
          defaultVals[2] = newValue;
          getSet('afform_default', defaultVals.join(' '));
        }
        return defaultVals[2];
      };

      this.defaultDatePlural = function() {
        return Math.abs(this.defaultDateOffset()) !== 1;
      };

      this.toggleMultiFieldFilter = () => {
        this.isMultiFieldFilter = !this.isMultiFieldFilter;
        if (!this.isMultiFieldFilter) {
          // reset name
          this.node.name = this.getFieldName();
        }
        this.validateDefn();
      };

      this.getSearchFilterFields = function() {
        return afGui.getSearchDisplayFields(ctrl.container.getSearchDisplay(), () => {}, [ctrl.getFieldName()]);
      };

      this.showLabel = () => {
        if (this.node.defn && this.node.defn.label === false) {
          return false;
        }
        // Single checkboxes don't get a separate label
        return !(getSet('input_type') === 'CheckBox' && this.getDefn().data_type === 'Boolean');
      };

      $scope.defaultValueContains = function(val) {
        const defaultVal = getSet('afform_default');
        return defaultVal === val || (Array.isArray(defaultVal) && defaultVal.includes(val));
      };

      $scope.toggleDefaultValueItem = function(val) {
        if (ctrl.isMultiSelect()) {
          if (!Array.isArray(getSet('afform_default'))) {
            ctrl.node.defn = ctrl.node.defn || {};
            ctrl.node.defn.afform_default = [];
          }
          if (ctrl.node.defn.afform_default.includes(val)) {
            const newVal = ctrl.node.defn.afform_default.filter((v) => v !== val);
            getSet('afform_default', newVal.length ? newVal : undefined);
            ctrl.hasDefaultValue = !!newVal.length;
          } else {
            ctrl.node.defn.afform_default.push(val);
            ctrl.hasDefaultValue = true;
          }
        } else if (getSet('afform_default') === val) {
          getSet('afform_default', undefined);
          ctrl.hasDefaultValue = false;
        } else {
          getSet('afform_default', val);
          ctrl.hasDefaultValue = true;
        }
      };

      // Getter/setter for search_operator and expose_operator combo-field
      // The expose_operator flag changes the behavior of the search_operator field
      // to either set the value on the backend, or set the default value for the user-select list on the form
      $scope.getSetOperator = function(val) {
        if (arguments.length) {
          // _EXPOSE_ is not a real option for search_operator, instead it sets the expose_operator boolean
          getSet('expose_operator', val === '_EXPOSE_');
          if (val === '_EXPOSE_') {
            getSet('search_operator', Object.keys(ctrl.searchOperators)[0]);
          } else {
            getSet('search_operator', val);
          }
          // Ensure multiselect is only used when compatible with operator
          if (['_EXPOSE_', 'IN', 'NOT IN'].includes(val) != getSet('input_attrs.multiple')) {
            $scope.toggleMultiple();
          }
          return val;
        }
        return getSet('expose_operator') ? '_EXPOSE_' : getSet('search_operator');
      };

      // A field's maxlength comes from its database column, so a form can ask for less but not more.
      // Applied when reading too, so a layout already asking for more shows the limit that applies.
      function capMaxlength(val) {
        return (ctrl.maxlengthLimit && val > ctrl.maxlengthLimit) ? ctrl.maxlengthLimit : val;
      }

      // Generic getter/setter for definition props
      // TODO: make this.getSet canonical
      $scope.getSet = (propName) => (...args) => getSet(propName, ...args);

      this.getSet = getSet;

      function getSet(propName, val) {
        if (arguments.length > 1) {
          const path = propName.split('.'),
            item = path.pop(),
            localDefn = drillDown(ctrl.node, ['defn'].concat(path)),
            fieldDefn = drillDown(ctrl.getDefn(), path);
          if (propName === 'input_attrs.maxlength') {
            val = capMaxlength(val);
          }
          // Set the value if different than the field defn, otherwise unset it
          if (typeof val !== 'undefined' && (val !== fieldDefn[item] && !(!val && !fieldDefn[item]))) {
            localDefn[item] = val;
          } else {
            delete localDefn[item];
            clearOut(ctrl.node, ['defn'].concat(path));
          }
          // run validation to ensure new defn is consistent
          validateDefn();
          setFieldDefn();

          // When changing the multiple property, force-reset the default value widget
          if (ctrl.hasDefaultValue && ['input_type', 'input_attrs.multiple'].includes(propName)) {
            ctrl.hasDefaultValue = false;
            if (!ctrl.isMultiSelect() && Array.isArray(getSet('afform_default'))) {
              ctrl.node.defn.afform_default = ctrl.node.defn.afform_default[0];
            } else if (ctrl.isMultiSelect() && typeof getSet('afform_default') === 'string' && ctrl.node.defn.afform_default.length) {
              ctrl.node.defn.afform_default = ctrl.node.defn.afform_default.split(',');
            }
            $timeout(() => {
              ctrl.hasDefaultValue = true;
            });
          }
          return val;
        }
        const value = $scope.getProp(propName) || '';
        return propName === 'input_attrs.maxlength' ? capMaxlength(value) : value;
      }

      /**
       * Ensure consistency of defn
       *
       * NOTE: this should be idempotent to avoid loops
       */
      const validateDefn = () => {
        if (!this.node.defn) {
          return;
        }
        if (this.node.defn.search_range && !this.canBeRange()) {
          delete this.node.defn.search_range;
          clearOut(this.node, ['defn']);
        }
        if (this.node.defn.show_counts && !this.canBeFacet()) {
          delete ctrl.node.defn.show_counts;
          clearOut(this.node, ['defn']);
        }
        if (this.node.defn.input_attrs && 'multiple' in this.node.defn.input_attrs && !this.canBeMultiple()) {
          delete this.node.defn.input_attrs.multiple;
          clearOut(this.node, ['defn', 'input_attrs']);
        }
        if (this.isSingleCheckboxOrToggle()) {
        // Boolean checkbox has no options
          delete this.node.defn.options;
        }
      };

      this.isSingleCheckboxOrToggle = () => ['CheckBox',  'Toggle'].includes($scope.getProp('input_type')) && this.getDefn().data_type === 'Boolean';

      this.setEditingOptions = function(val) {
        $scope.editingOptions = val;
      };

      this.getSearchJoins = function() {
        if (Array.isArray(searchJoins)) {
          return searchJoins;
        }
        searchJoins = [];
        const searchDisplay = ctrl.container.getSearchDisplay();
        if (searchDisplay) {
          Object.keys(searchDisplay['saved_search_id.form_values'].join).forEach((joinName) => {
            searchJoins.push({
              id: joinName,
              text: searchDisplay['saved_search_id.form_values'].join[joinName],
            });
          });
        }
        return searchJoins;
      };

      // When changing min, keep it greater than or equal to max.
      this.onChangeMin = () => {
        const max = $scope.getProp('input_attrs.max');
        if (typeof max !== 'undefined' && max < ctrl.node.defn.input_attrs.min) {
          ctrl.node.defn.input_attrs.min = ctrl.node.defn.input_attrs.max;
        }
      };

      // When changing max, keep it less than or equal to min.
      this.onChangeMax = () => {
        const min = $scope.getProp('input_attrs.min');
        if (typeof min !== 'undefined' && min > ctrl.node.defn.input_attrs.max) {
          ctrl.node.defn.input_attrs.max = ctrl.node.defn.input_attrs.min;
        }
      };

      // Returns a reference to a path n-levels deep within an object
      function drillDown(parent, path) {
        let container = parent;
        path.forEach((level) => {
          container[level] = container[level] || {};
          container = container[level];
        });
        return container;
      }

      // Returns true only if value is [], {}, '', null, or undefined.
      function isEmpty(val) {
        return val === null || val === undefined || val === '' ||
          (typeof val === 'object' && !Object.keys(val).length);
      }

      // Recursively clears out empty arrays and objects
      function clearOut(parent, path) {
        let item;
        while (path.length && Object.values(drillDown(parent, path)).every(isEmpty)) {
          item = path.pop();
          delete drillDown(parent, path)[item];
        }
      }
    }
  });

})(angular, CRM.$);
