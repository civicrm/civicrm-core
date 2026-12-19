(function(angular, $) {
  "use strict";
  // Example usage: <af-form ctrl="afform">
  angular.module('af').component('afForm', {
    bindings: {
      ctrl: '@'
    },
    require: {
      ngForm: 'form'
    },
    controller: function($scope, $element, $timeout, crmApi4, crmApiErrors, crmStatus, $window, $location, $parse, FileUploader) {
      const
        ctrl = this,
        ts = CRM.ts('org.civicrm.afform');

      const saveDraftButtons = [];
      const schema = {};
      const data = {
        extra: {fields: {}},
      };

      let
        args,
        submissionResponse,
        // Default autosave function does nothing
        autoSave = () => {},
        draftStatus = 'pristine',
        cancelDraftWatcher,
        uploadingDraftFiles = false;

      this.$onInit = () => {
        // This component has no template. It makes its controller available within it by adding it to the parent scope.
        $scope.$parent[this.ctrl] = this;

        $timeout(() => {
          // render tokenised markup
          $element[0].querySelectorAll('.af-markup:not(af-markup)').forEach((el) => {
            const renderer = document.createElement('af-markup');
            renderer.markup = el.innerHTML;
            el.replaceChildren(renderer);
          });

          ctrl.loadData()
            .then(setupDraftWatcher);

          ctrl.showSubmitButton = displaySubmitButton(args);
        });
      };

      this.registerEntity = function registerEntity(entity) {
        schema[entity.modelName] = entity;
        data[entity.modelName] = [];
      };
      this.getEntity = function getEntity(name) {
        return schema[name];
      };
      // Returns field values for a given entity
      this.getData = function getData(name) {
        return data[name];
      };
      this.getSchema = function getSchema(name) {
        return schema[name];
      };
      // Returns the 'meta' record ('name', 'description', etc) of the active form.
      // @see afform_civicrm_buildAsset() for whitelist of form metadata
      this.getFormMeta = function getFormMeta() {
        return $scope.$parent.meta;
      };
      this.resetForm = function() {
        this.ngForm.$setPristine();
        $scope.$parent.$broadcast('afFormReset');
        this.loadData();
      };
      // With no arguments this will prefill the entire form based on url args
      // and also check if the form is open for submissions.
      // With selectedEntity, selectedIndex & selectedId provided this will prefill a single entity
      this.loadData = function(selectedEntity, selectedIndex, selectedId, selectedField, joinEntity, joinIndex) {
        let toLoad = true;
        const params = {name: ctrl.getFormMeta().name, args: {}};
        // Load single entity
        if (selectedEntity) {
          toLoad = !!selectedId;
          params.args[selectedEntity] = {};
          params.args[selectedEntity][selectedIndex] = {};
          if (joinEntity) {
            params.fillMode = 'join';
            params.args[selectedEntity][selectedIndex].joins = {};
            params.args[selectedEntity][selectedIndex].joins[joinEntity] = {};
            params.args[selectedEntity][selectedIndex].joins[joinEntity][joinIndex] = {};
            params.args[selectedEntity][selectedIndex].joins[joinEntity][joinIndex][selectedField] = selectedId;
          } else {
            params.fillMode = 'entity';
            params.args[selectedEntity][selectedIndex][selectedField] = selectedId;
          }
        }
        // Prefill entire form
        else {
          params.fillMode = 'form';
          args = Object.assign({}, $scope.$parent.routeParams || {}, $scope.$parent.options || {});
          Object.keys(schema).forEach((entityName) => {
            if (args[entityName] && typeof args[entityName] === 'string') {
              args[entityName] = args[entityName].split(',');
            }
          });
          params.args = args;
          ctrl.showSubmitButton = displaySubmitButton(args);
        }
        if (toLoad) {
          if (params.fillMode === 'form') {
            $element.block();
          }
          return crmApi4('Afform', 'prefill', params)
            .then((result) => {
              result.forEach((item) => {
                // The form-level "extra" entity holds no records, just {fields: {...}}
                if (!Array.isArray(data[item.name])) {
                  angular.merge(data[item.name], item.values);
                  return;
                }
                // Object.entries handles item.values whether an array or an object (if array keys are not sequential)
                Object.entries(item.values || {}).forEach(([index, values]) => {
                  objectifyPrefillRecord(values);
                  data[item.name][index] = data[item.name][index] || {};
                  data[item.name][index].joins = data[item.name][index].joins || {};
                  angular.merge(data[item.name][index], values, {fields: structuredClone(schema[item.name]?.data || {})});
                });
              });
              // Field data values have been updated, things like tokens may need to re-render
              $element[0].dispatchEvent(new Event('change'));
              $element.unblock();
            }, (error) => {
              disableForm(error.error_message);
              $element.unblock();
            });
        }
        // Clear existing join selection
        else if (joinEntity) {
          data[selectedEntity][selectedIndex].joins[joinEntity][joinIndex] = {};
        }
        // Clear existing entity selection
        else if (selectedEntity) {
          // Delete object keys without breaking object references
          Object.keys(data[selectedEntity][selectedIndex].fields).forEach((key) => delete data[selectedEntity][selectedIndex].fields[key]);
          // Fill pre-set values
          angular.merge(data[selectedEntity][selectedIndex].fields, structuredClone(schema[selectedEntity].data || {}));
          data[selectedEntity][selectedIndex].joins = {};
        }
      };

      // PHP encodes an empty associative array as JSON `[]`. A value set as a property of an
      // Array is left out by JSON.stringify, so a field typed into it would never be submitted.
      function objectifyPrefillRecord(record) {
        if (!record || typeof record !== 'object') {
          return;
        }
        ['fields', 'extras', 'joins'].forEach((key) => {
          if (Array.isArray(record[key])) {
            record[key] = {...record[key]};
          }
        });
        Object.values(record.joins || {}).forEach((joinRecords) => {
          Object.keys(joinRecords || {}).forEach((joinIndex) => {
            if (Array.isArray(joinRecords[joinIndex])) {
              joinRecords[joinIndex] = {...joinRecords[joinIndex]};
            }
          });
        });
      }

      function displaySubmitButton(args) {
        if (args.sid && args.sid.length > 0) {
          return false;
        }
        return true;
      }

      // Used when submitting file fields
      const token = new URLSearchParams(window.location.search).get('_aff');
      const headers = {'X-Requested-With': 'XMLHttpRequest'};
      if (token) {
        headers['X-Civi-Auth-Afform'] = token;
      }
      this.fileUploader = new FileUploader({
        url: CRM.url('civicrm/ajax/api4/Afform/submitFile'),
        headers: headers,
        onAfterAddingFile: (item) => {
          setDraftStatus('unsaved');
        },
        onSuccessItem: onFileUploadSuccess,
        onCompleteAll: onFileUploadsComplete,
        onBeforeUploadItem: (item) => {
          // Show unobtrusive status indicator.
          item._status = CRM.status({
            start: ts('Uploading %1', {1: item.file.name}),
            error: ts('Upload failed'),
            success: ts('Upload complete'),
          });
        },
        onCompleteItem: (item, response, status, headers) => {
          if (status === 200) {
            item._status.resolve();
          } else {
            item._status.reject();
          }
        }
      });

      function onFileUploadSuccess(item, response, status, headers) {
        if (response.values && response.values[0] && response.values[0].id) {
          const dataProvider = item.crmDataProvider;
          dataProvider.getFieldData()[item.crmFieldName] = response.values[0];
        }
      }

      function onFileUploadsComplete() {
        if (uploadingDraftFiles) {
          uploadingDraftFiles = false;
          setDraftStatus('saved');
          //
          if (draftStatus === 'unsaved') {
            autoSave();
          }
        } else {
          postProcess();
        }
      }

      // Set up background tasks for saving draft
      function setupDraftWatcher() {
        const buttons = getDraftButtons();
        const autoSaveEnabled = ctrl.getFormMeta().autosave_draft;

        if ((!autoSaveEnabled && !buttons.length) || !ctrl.showSubmitButton || (!CRM.config.cid && !token)) {
          // No watchers needed
          return;
        }

        // Store initial state of any save-draft buttons on the form
        $.each(buttons, function(index, button) {
          saveDraftButtons[index] = {
            text: $(button).text(),
            icon: $(button).attr('crm-icon'),
          };
        });

        // If autosave enabled, save every ten seconds if changes have been made
        if (autoSaveEnabled) {
          autoSave = CRM.utils.debounce(ctrl.submitDraft, 10000);
        }

        cancelDraftWatcher = $scope.$watch(() => data, function (newVal, oldVal) {
            if (oldVal) {
              if (draftStatus === 'pristine') {
                setDraftStatus('saved');
              } else {
                setDraftStatus('unsaved');
                autoSave();
              }
            }
          },
          true
        );
      }

      this.evaluateExpression = (expression) => {
        if (Array.isArray(expression)) {
          return this.evaluateBooleanExpression(expression);
        }
        throw new Error('Unsupported expression, expected boolean array');
      };

      // Handle the logic for conditional arrays
      this.evaluateBooleanExpression = (conditions) => {
        if (conditions.every(Array.isArray)) {
          // implicit AND => run as explicit AND
          return this.evaluateBooleanExpression(['AND', conditions]);
        }
        if (conditions[0] === 'AND') {
          return conditions[1].every((subcondition) => this.evaluateBooleanExpression(subcondition));
        }
        if (conditions[0] === 'OR') {
          return conditions[1].some((subcondition) => this.evaluateBooleanExpression(subcondition));
        }
        if (conditions[0] === 'NOT') {
          return conditions[1].every((subcondition) => !this.evaluateBooleanExpression(subcondition));
        }
        return checkAfformConditionalClause(conditions[0], conditions[1], conditions[2]);
      };

      /**
       * Clientside implementation of AbstractProcessor::checkAfformConditionalClause
       *
       * @see AbstractProcessor::checkAfformConditionalClause
       */
      const checkAfformConditionalClause = (value1, operator, value2) => {
        if (operator === '==') {
          operator = '=';
        }
        const submitted = this.getTokenRawValue(value1);
        const expected = castUnanswered(value2);

	// stricter comparison for null and false
        if ([submitted, expected].some((v) => v === false || v === null)) {
          switch (operator) {
            case '=':
              return submitted === expected;

            case '!=':
            case '<>':
              return submitted !== expected;
          }
        }

        return compareValues(submitted, operator, expected);
      };

      /**
       * Clientside implementation of ArrayQueryActionTrait::compareValues
       *
       * @see ArrayQueryActionTrait::compareValues
       */
      const compareValues = (value, op, expected) => {
        switch (op) {
          case '=':
            // Case-insensitive string comparisons
            if (typeof value === 'string') {
              value = value.toLowerCase();
            }
            if (typeof expected === 'string') {
              expected = expected.toLowerCase();
            }
            if (expected === 0 || expected === '0') {
              return (value === 0 || value === '0');
            }
            if (expected === '') {
              return (value === '');
            }
	    // JS would compare arrays by reference
	    // to match php we need to compare by value
            if (Array.isArray(value)) {
	      return JSON.stringify(value) === JSON.stringify(expected);
	    }
            return value == expected;

          case '!=':
            return !compareValues(value, '=', expected);

          case '>':
            return value > expected;

          case '<':
            return value < expected;

          case '>=':
            return value >= expected;

          case '<=':
            return value <= expected;

          case 'IS EMPTY':
            return !value;

          case 'IS NOT EMPTY':
            return !compareValues(value, 'IS EMPTY', expected);

          case 'IS NULL':
            return value === null;

          case 'IS NOT NULL':
            return !compareValues(value, 'IS NULL', expected);

          case 'CONTAINS':
            if (Array.isArray(value)) {
              return value.includes(expected);
            }
            else if (typeof value === 'string' && typeof expected === 'string') {
              return value.toLowerCase().includes(expected.toLowerCase());
            }
            return angular.equals(value, expected);

          case 'NOT CONTAINS':
            return !compareValues(value, 'CONTAINS', expected);

          case 'IN':
            if (Array.isArray(expected)) {
              return expected.includes(value);
            }
            return angular.equals(value, expected);

          case 'NOT IN':
            return !compareValues(value, 'IN', expected);

          case 'BETWEEN':
            if (Array.isArray(expected) && expected.length === 2) {
              return (value >= expected[0] && value <= expected[1]);
            }
            return false;

          case 'NOT BETWEEN':
            return !compareValues(value, 'BETWEEN', expected);

          case 'LIKE':
            if (typeof value === 'string' && typeof expected === 'string') {
              return likeCompare(value, expected);
            }
            return angular.equals(value, expected);

          case 'NOT LIKE':
            return !compareValues(value, 'LIKE', expected);
        }
      };

      const likeCompare = (str, pattern) => {
        // Escape regex special characters in the pattern, except for % and _
        const regexPattern = pattern
          .replace(/([.+?^=!:${}()|\[\]\/\\])/g, "\\$1")
          .replace(/%/g, '.*') // Convert % to .*
          .replace(/_/g, '.'); // Convert _ to .
        const regex = new RegExp(`^${regexPattern}$`, 'i');
        return regex.test(str);
      };

      // Called after form is submitted and files are uploaded
      function postProcess() {
        const metaData = ctrl.getFormMeta(),
          dialog = $element.closest('.ui-dialog-content');

        // reset form to clean
        ctrl.ngForm.$setPristine();

        $element.trigger('crmFormSuccess', {
          afform: metaData,
          data: data,
          submissionResponse: submissionResponse,
        });

        if (submissionResponse[0].redirect) {
          let url = submissionResponse[0].redirect;
          if (url.indexOf('civicrm/') === 0) {
            url = CRM.url(url);
          } else if (url.indexOf('/') === 0) {
            let port = $location.port();
            port = port ? `:${port}` : '';
            url = `${$location.protocol()}://${$location.host()}${port}${url}`;
          }
          $window.location.href = url;
          return;
        }

        if (submissionResponse[0].message) {
          $element.hide();
          const $confirmation = $('<div class="afform-confirmation" />');
          $confirmation.html(submissionResponse[0].message);
          $confirmation.insertAfter($element);
        }
        else if (dialog.length) {
          dialog.dialog('close');
        }
        else {
          $element.unblock();
        }
      }

      function validateFileFields() {
        let valid = true;
        $("af-form[ng-form=" + ctrl.getFormMeta().name + "] input[type='file']").each((index, fld) => {
          if ($(fld).attr('required') && $(fld).get(0).files.length == 0) {
            valid = false;
          }
        });
        return valid;
      }

      // Give a more specific error than "check all answers are valid" for common,
      // easily-identifiable failures (e.g. a minlength on a text field).
      function getInvalidInputMessage(input) {
        if (input.classList.contains('ng-invalid-required')) {
          return ts('Please fill all required fields.');
        }
        if (input.classList.contains('ng-invalid-minlength') && input.minLength > 0) {
          const label = input.id && document.querySelector('label[for="' + input.id + '"]');
          return label ?
            ts('%1 must be at least %2 characters.', {1: label.textContent.trim(), 2: input.minLength}) :
            ts('One or more fields must have at least %1 characters.', {1: input.minLength});
        }
        return ts('Please check all answers are valid.');
      }

      function disableForm(errorMsg) {
        $('af-form[ng-form="' + ctrl.getFormMeta().name + '"]')
          .addClass('disabled')
          .find('button[ng-click="afform.submit()"]').prop('disabled', true);
        CRM.alert(errorMsg, ts('Sorry'), 'error');
      }

      const handleError = (error) => {
        // see: CRM/Api4/Page/AJAX.php
        const message = crmApiErrors.normalizeError(error).message;
        if (error && error.error_code !== '1') {
          CRM.alert(message, ts('Please resolve these issues'), 'warning');
        }
        else {
          CRM.alert(message, ts('There is a problem'), 'error');
        }
      };

      // Resolves with the Afform.validate response, or a response of the same shape if the
      // form fails client-side validation. Rejects if the request fails.
      this.validate = () => {
        if (!ctrl.ngForm.$valid || !validateFileFields()) {
          return Promise.resolve({
            is_blocking_error: true,
            max_error_level: 'error',
            errors: [{message: ts('Please fill all required fields.'), level: 'error'}],
          });
        }
        return crmApi4('Afform', 'validate', {
          name: this.getFormMeta().name,
          args: args,
          values: data,
        }).then((response) => {
          if (response.errors?.length) {
            crmApiErrors.showErrors(response.errors, response.max_error_level);
          }
          return response;
        })
        .catch((error) => {
          $element.unblock();
          handleError(error);
          $element.trigger('crmFormError', {
            afform: ctrl.getFormMeta(),
            data: data,
            error: error
          });
          throw error;
        });
      };

      this.submit = function () {
        // validate required fields on the form
        if (!ctrl.ngForm.$valid || !validateFileFields()) {
          // check whether its missing required or just invalid
          const firstInvalidInput = $element[0].closest('af-form').querySelector('.ng-invalid');
          const message = getInvalidInputMessage(firstInvalidInput);

          // at this point we want the user to know to check the invalid fields
          //
          // the complication is the browser will natively trigger notifications
          // for invalid fields, and focus the first one of these
          //
          // on the backend CRM.alert complements this by adding a global popup
          // that does not block the user flow
          //
          // however on the frontend CRM.alert will trigger a popup (either our
          // homebrew or sweetalert) which *interrupts* the browser putting focus
          // on the invalid fields. in this case we are better off doing nothing
          // and just letting the browser alerts do their work
          //
          // NOTE: if you set sweetalert to Override Everywhere it will turn the
          // below alert into a popup on the backend too, which isn't great
          //
          // TODO: in the long run we should provide a way for callers of
          // CRM.alert to specify between interrupting vs non-interrupting alerts

          if (document.getElementById('crm-notification-container')) {
            CRM.alert(message, ts('Form Error'));
          }
          else {
            // catch case on the frontend where the invalid element is hidden
            // (and its native validation along with it)
            if (firstInvalidInput.classList.contains('select2-container')) {
              firstInvalidInput.scrollIntoView();
              firstInvalidInput.focus();
              CRM.alert(message, ts('Form Error'));
            }
          }
          return;
        }
        // Give elements (e.g. captcha widgets) a chance to write their
        // current value into `data` before it's read for the API call.
        $scope.$parent.$broadcast('afFormPreSubmit', data);
        $element.block();
        if (cancelDraftWatcher) {
          cancelDraftWatcher();
        }

        const submitApi = crmApi4('Afform', 'submit', {
          name: ctrl.getFormMeta().name,
          args: args,
          values: data,
        }).then((response) => {
          if (response.is_blocking_error) {
            this.handleSubmitError(response);
            return;
          }
          // Non-blocking errors (e.g. warnings) are shown, and the submission goes ahead.
          if (response.errors?.length) {
            crmApiErrors.showErrors(response.errors, response.max_error_level);
          }
          submissionResponse = response;
          if (ctrl.fileUploader.getNotUploadedItems().length) {
            ctrl.fileUploader.getNotUploadedItems().forEach((file) => {
              file.formData.push({
                params: JSON.stringify(Object.assign({
                  token: response[0].token,
                  name: ctrl.getFormMeta().name
                }, file.crmApiParams()))
              });
            });
            ctrl.fileUploader.uploadAll();
          }
          else {
            postProcess();
          }
        })
        .catch((error) => {
          $element.unblock();
          handleError(error);
          $element.trigger('crmFormError', {
            afform: ctrl.getFormMeta(),
            data: data,
            submissionResponse: submissionResponse,
            error: error
          });
        });
        // Show unobtrusive status indicator.
        crmStatus({
          // Defaults for `start` and `success` are 'Saving...' and 'Saved' .
          error: ts('Not Saved'),
        }, submitApi);
      };

      // Handles a graceful is_blocking_error response (a thrown exception goes through the .catch() above).
      this.handleSubmitError = function(response) {
        $element.unblock();

        crmApiErrors.showErrors(response.errors, response.max_error_level);

        $element.trigger('crmFormError', {
          afform: ctrl.getFormMeta(),
          data: data,
          submissionResponse: submissionResponse,
          error: crmApiErrors.normalizeErrors(response.errors)[0]
        });
      };

      this.submitDraft = function() {
        if (uploadingDraftFiles) {
          return;
        }
        setDraftStatus('saving');
        const submitDraft = crmApi4('Afform', 'submitDraft', {
          name: ctrl.getFormMeta().name,
          args: args,
          values: data,
        }).then((response) => {
          if (ctrl.fileUploader.getNotUploadedItems().length) {
            uploadingDraftFiles = true;
            ctrl.fileUploader.getNotUploadedItems().forEach((file) => {
              file.formData.push({
                params: JSON.stringify(Object.assign({
                  name: ctrl.getFormMeta().name
                }, file.crmApiParams()))
              });
            });
            ctrl.fileUploader.uploadAll();
          } else {
            setDraftStatus('saved');
          }
        })
        .catch((error) => {
          setDraftStatus('unsaved');
          handleError(error);
        });
        // Show unobtrusive status indicator.
        crmStatus({
          start: ts('Saving Draft'),
          success: ts('Draft Saved'),
          error: ts('Not Saved'),
        }, submitDraft);
      };

      function getDraftButtons() {
        return $element.find('button[ng-click="afform.submitDraft()"]');
      }

      function setDraftStatus(newStatus) {
        if (draftStatus === newStatus) {
          return;
        }
        if (draftStatus === 'unsaved' && newStatus === 'saved') {
          // If form was altered during a save operation, keep the 'unsaved' status
          return;
        }
        // Setting to 'unsaved' - restore buttons to initial state
        if (newStatus === 'unsaved' && !uploadingDraftFiles) {
          restoreDraftButtons();
        }
        // Change icon, text & disable button for 'saving' or 'saved' status
        else if (!uploadingDraftFiles) {
          const newText = newStatus === 'saving' ? ts('Saving Draft') : ts('Draft Saved');
          const newIcon = newStatus === 'saving' ? 'fa-spinner fa-spin' : 'fa-check';
          disableDraftButtons(newText, newIcon);
        }
        draftStatus = newStatus;
      }

      function disableDraftButtons(text, icon) {
        const buttons = getDraftButtons();
        $.each(buttons, function(index, button) {
          $(button).text(text).attr('disabled', true);
          $(button).prepend('<i class="crm-i ' + icon + '" role="img" aria-hidden="true"></i> ');
        });
      }

      function restoreDraftButtons() {
        const buttons = getDraftButtons();
        $.each(buttons, function(index, button) {
          const initialState = saveDraftButtons[index] || saveDraftButtons[0];
          $(button).text(initialState.text).attr('disabled', false);
          if (initialState.icon) {
            $(button).prepend('<i class="crm-i ' + saveDraftButtons[index].icon + '" role="img" aria-hidden="true"></i> ');
          }
        });
      }

      // Used by "extra" afFields that have no entity.
      this.getFieldData = () => {
        return data.extra.fields;
      };

      // these tokens matching/replacing functions should match
      // the serverside implementation in AbstractProcessor::replaceTokens
      // returns null if no tokens
      this.identifyTokens = (message) => {
        if (typeof message !== 'string') {
          return null;
        }
        const tokens = new Set(message.match(/\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]/g));
        return tokens.size ? tokens : null;
      };

      this.getTokenDisplayValues = (tokens) => {
        const values = {};
        tokens.forEach((token) => values[token] = this.getTokenDisplayValue(token));
        return values;
      };

      this.getTokenDisplayValue = (token) => {
        const raw = this.getTokenRawValue(token);
        if (raw === null) {
          return '';
        }
        if (Array.isArray(raw)){
          return raw.map((v) => String(v)).join(', ');
        }
        return String(raw);
      };

      const castUnanswered = (value) => (value === '' || value === undefined) ? null : value;

      this.getTokenRawValue = (token) => {
        const parts = token.slice(1, -1).split('.');
        const entity = parts[0];
        const index = parts[1];
        if (!data || !data[entity] || !data[entity][index]) {
          return null;
        }
        // remember: custom field fieldnames contain `.`
        const fieldName = parts.slice(2).join('.');

        if (data[entity][index].fields && (data[entity][index].fields[fieldName] !== undefined) ) {
          return castUnanswered(data[entity][index].fields[fieldName]);
        }

        const joinParts = fieldName.split('.');
        const joinEntity = joinParts[0];
        const joinIndex = joinParts[1];
        const joinFieldName = joinParts.slice(2).join('.');

        if (
          data[entity][index].joins &&
          data[entity][index].joins[joinEntity] &&
          data[entity][index].joins[joinEntity][joinIndex] &&
          (data[entity][index].joins[joinEntity][joinIndex][joinFieldName] !== undefined)
        ) {
          return castUnanswered(data[entity][index].joins[joinEntity][joinIndex][joinFieldName]);
        }

        return null;
      };

      this.replaceTokens = (message) => {
        const tokens = this.identifyTokens(message);
        if (tokens) {
          const tokenValues = this.getTokenDisplayValues(tokens);
          tokens.forEach((token) => message = message.replaceAll(token, tokenValues[token]));
        }
        return message;
      };
    }
  });
})(angular, CRM.$);
