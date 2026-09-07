// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  angular.module('afGuiEditor').controller('AfGuiConditionalDialog', function ($scope, dialogService) {
    const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
    $scope.$ctrl = this;

    this.fieldSelector = [];
    this.fieldDefns = {};

    this.applicableRules = {
      'af-if': {
        title: ts('Visibility'),
        description: ts('Element will be shown if...')
      },
      'af-required': {
        title: ts('Required'),
        description: ts('Element will be required if...')
      },
      'af-disabled': {
        title: ts('Disabled'),
        description: ts('Element will be disabled if...')
      }
    };

    this.conditions = {};

    this.selectRule = (ruleName) => {
      this.activeRule = ruleName;
    };


    this.save = () => {
      Object.keys(this.applicableRules).forEach(ruleName => {
        if (!this.conditions[ruleName] || !this.conditions[ruleName].length) {
          delete this.node[ruleName];
        } else {
          // Don't have e.g. `required` and `af-required`
          const staticItem = ruleName.replace(/af-/, '');
          if (staticItem !== ruleName && this.node.defn) {
            delete this.node.defn[staticItem];
          }
          this.node[ruleName] = JSON.stringify(this.conditions[ruleName]);
        }
      });
      dialogService.close('afformGuiConditionalDialog');
    };

    this.parseConditions = (ruleName) => {

      if (!this.node[ruleName]) {
        return [];
      }

      if (Array.isArray(this.node[ruleName])) {
        return this.node[ruleName];
      }

      return CRM.expression.parseExpression(this.node[ruleName]);
    };

    this.$onInit = () => {
      this.node = $scope.model.node;
      this.editor = $scope.model.editor;

      if (this.node['#tag'] !== 'af-field' || $scope.model.isReadOnly) {
        delete this.applicableRules['af-required'];
        delete this.applicableRules['af-disabled'];
      }

      Object.keys(this.applicableRules).forEach(ruleName => {
        this.conditions[ruleName] = this.parseConditions(ruleName);
      });

      this.activeRule = $scope.model.rule in this.applicableRules ? $scope.model.rule : Object.keys(this.applicableRules)[0];

      this.editor.getEntities().forEach((entity) => {
        const entityFields = this.editor.getEntityFields(entity.name);

        const fieldOptions = entityFields.fields
          // Conditional in case field is missing (why would it be missing?)
          .filter(Boolean)
          .map((field) => {
            const key = `[${entity.name}.0.${field.name}]`;
            this.fieldDefns[key] = field;
            return {id: key, text: field.label || field.input_attrs.label};
          });

        const joinFieldOptions = entityFields.joins
          .filter((join) => join.fields.length)
          .map((join) => {
            const joinFields = join.fields.map((field) => {
              const key = `[${entity.name}.0.${join.entity}.${join.joinIndex}.${field.name}]`;
              this.fieldDefns[key] = field;
              return {id: key, text: field.label || field.input_attrs.label};
            });
            return {
              text: `${join.label} ${join.joinIndex + 1}`,
              children: joinFields,
            };
          });

        this.fieldSelector.push({
          text: entity.label,
          children: fieldOptions.concat(joinFieldOptions),
        });
      });

      this.fieldSelector.push({
        // add the brackets that signify a SEL expression
        id: '[:  :]',
        text: ts('Custom expression'),
      });
    };

  });

})(angular, CRM.$);
