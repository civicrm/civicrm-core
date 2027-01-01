(function(angular, $) {

  var TRANSLATED = ['msg_subject', 'msg_html', 'msg_text'];

  /**
   * Create an APIv4 request to replace a series of translations.
   *
   * @param id
   *   The ID of the translated entity.
   * @param lang
   *   The language of the translation ('fr_CA', 'en_GB').
   * @param status
   *   The status of the translation ('active', 'draft').
   * @param values
   *   Key-value pairs. ({msg_title: 'Cheerio'})
   * @returns []
   *   An API call which replaces the translations ([entity,action,params]).
   */
  function reqReplaceTranslations(id, lang, status, values) {
    if (!values._exists) {
      return reqDeleteTranslations(id, lang, status);
    }
    var records = [];
    angular.forEach(TRANSLATED, function(key) {
      records.push({"entity_field":key, "string":values[key]});
    });
    return ['Translation', 'replace', {
      records: records,
      where: [
        ["entity_table", "=", "civicrm_msg_template"],
        ["entity_id", "=", id],
        ["language", "=", lang],
        ["status_id:name", "=", status]
      ]
    }];
  }

  function reqDeleteTranslations(id, lang, status) {
    return ['Translation', 'delete', {
      where: [
        ["entity_table", "=", "civicrm_msg_template"],
        ["entity_id", "=", id],
        ["language", "=", lang],
        ["status_id:name", "=", status]
      ]
    }];
  }

  /**
   * Create an APIv4 request to read a series of translations.
   *
   * @param lang
   *   The language of the translation ('fr_CA', 'en_GB').
   * @param status
   *   The status of the translation ('active', 'draft').
   * @returns []
   *   An API call which replaces the translations ([entity,action,params]).
   */
  function reqChainTranslations(lang, status) {
    return ["Translation", "get", {
      "select": ['id', 'entity_field', 'string'],
      "where": [
        ['entity_table', '=', 'civicrm_msg_template'],
        ['entity_id', '=', '$id'],
        ['language', '=', lang],
        ['status_id:name', '=', status]
      ]
    }];
  }

  function respMergeTranslations(prefetch) {
    angular.forEach(prefetch, function(results, queryName) {
      var forceExists = (queryName === 'txActive');
      angular.forEach(results, function(result) {
        if (result.translations) {
          angular.forEach(result.translations, function(tx) {
            result[tx.entity_field] = tx.string;
          });
          result._exists = forceExists || (result.translations.length > 0);
        }
      });
    });
    return prefetch;
  }

  function pickFirsts(prefetch) {
    return Object.fromEntries(Object.entries(prefetch).map(([key, record]) => [key, record[0] || undefined]));
  }

  function copyTranslations(src, dest) {
    dest._exists = false; // Starting assumption - prove otherwise in a moment.
    TRANSLATED.forEach(function(fld) {
      if (src[fld] !== undefined) {
        dest._exists = true;
        dest[fld] = src[fld];
      }
      else {
        delete dest[fld];
      }
    });
  }

  /**
   * Resolve a template's token schema, then list its tokens in the format the token pickers use.
   */
  function fetchTokens(crmApi4, schemaParams) {
    return crmApi4('MessageTemplate', 'getTokenSchema', schemaParams)
      .then((schemaResult) => crmApi4('MessageTemplate', 'getTokens', {schema: schemaResult[0].schema}))
      .then((tokensResult) => tokensResult[0].tokens);
  }

  angular.module('crmMsgadm').config(function($routeProvider) {
      $routeProvider.when('/edit', {
        controller: 'MsgtpluiEdit',
        controllerAs: '$ctrl',
        templateUrl: '~/crmMsgadm/Edit.html',

        // If you need to look up data when opening the page, list it out
        // under "resolve".
        resolve: {
          prefetch: function(crmApi4, crmStatus, $location, $q) {
            var args = $location.search();
            // "Copy" opens this same route with no id of its own, pointing at the record to
            // clone - so the form loads that record's values but, with no id, Save creates a
            // brand-new one rather than updating the original.
            var sourceId = args.id || args.copyFrom;

            // A brand-new user-driven template (no id yet) has no workflow_name/translations to look up,
            // and crmApi4() with an empty request map errors server-side, so skip the API call entirely.
            // The three content fields default to '' rather than undefined - Monaco's setValue()
            // throws "Illegal argument" if ng-model ever resolves to undefined when it renders.
            if (!sourceId) {
              return $q.resolve({main: {msg_subject: '', msg_html: '', msg_text: ''}});
            }

            var requests = {};

            requests.main = ['MessageTemplate', 'get', {
              where: [['id', '=', sourceId]],
              chain: {
                tags: ['EntityTag', 'get', {
                  select: ['tag_id'],
                  where: [['entity_table', '=', 'civicrm_msg_template'], ['entity_id', '=', '$id']]
                }]
              }
            }];

            requests.original = ['MessageTemplate', 'get', {
              join: [["MessageTemplate AS other", "INNER", null, ["workflow_name", "=", "other.workflow_name"]]],
              where: [["other.id", "=", sourceId], ["is_reserved", "=", true]],
              limit: 25
            }];

            if (args.lang) {
              requests.txActive = ['MessageTemplate', 'get', {
                select: TRANSLATED,
                where: [['id', '=', args.id]],
                chain: {translations: reqChainTranslations(args.lang, 'active')}
              }];

              requests.txDraft = ['MessageTemplate', 'get', {
                select: TRANSLATED,
                where: [['id', '=', args.id]],
                chain: {translations: reqChainTranslations(args.lang, 'draft')}
              }];
            }

            return crmStatus({start: ts('Loading...'), success: ''}, crmApi4(requests).then(respMergeTranslations).then(pickFirsts).then(function(result) {
              if (args.copyFrom) {
                // Dropping the id is what turns the next Save into a create rather than an
                // update of the record being copied from.
                delete result.main.id;
                result.main.msg_title = ts('%1 (Copy)', {1: result.main.msg_title});
              }
              // A snapshot of the record as last loaded/saved, used as the "Show diff" baseline
              // for User-Driven templates, which have no reserved-default "Original" to diff
              // against - this lets them diff current unsaved edits vs. what's actually in the DB.
              result.savedMain = angular.copy(result.main);
              return result;
            }));
          },
          tokenList: (crmApi4, $location) => {
            const args = $location.search();
            return fetchTokens(crmApi4, {id: args.id || args.copyFrom});
          }
        }
      });
    }
  );

  angular.module('crmMsgadm').controller('MsgtpluiEdit', function($q, $scope, crmApi4, crmBlocker, crmStatus, crmUiAlert, crmUiHelp, $location, prefetch, tokenList, $rootScope, dialogService, crmMsgadmFlushRichText) {
    const block = $scope.block = crmBlocker();
    const ts = $scope.ts = CRM.ts('crmMsgadm');
    const hs = $scope.hs = crmUiHelp({file: 'CRM/MessageAdmin/Edit'}); // See: templates/CRM/MessageAdmin/Edit.hlp
    const $ctrl = this;
    const args = $location.search();

    $ctrl.locales = CRM.crmMsgadm.allLanguages;
    $ctrl.usageOptions = CRM.crmMsgadm.usageOptions;
    $ctrl.records = prefetch;
    $ctrl.tokenList = tokenList;
    $ctrl.tagIds = (($ctrl.records.main && $ctrl.records.main.tags) || []).map((tag) => tag.tag_id);

    // select2 reads the token pickers' data array on every search, so refill it in place rather than replacing it.
    let tokenRequest = 0;
    $scope.$watchCollection('$ctrl.records.main.usage', (usage, oldUsage) => {
      if (usage === oldUsage) {
        return;
      }
      const request = ++tokenRequest;
      fetchTokens(crmApi4, {id: $ctrl.records.main.id, usage: usage || []}).then((tokens) => {
        if (request === tokenRequest) {
          $ctrl.tokenList.splice(0, $ctrl.tokenList.length, ...tokens);
        }
      });
    });

    if (args.lang) {
      $ctrl.lang = args.lang;
      $ctrl.tab = (args.status === 'draft' && $ctrl.records.txDraft && $ctrl.records.txDraft._exists) ? 'txDraft' : 'txActive';
    }
    else {
      $ctrl.lang = null;
      $ctrl.tab = 'main';
    }

    const revisionTypes = [
      {name: 'original', label: ts('Original')},
      {name: 'main', label: ts('Standard')},
      {name: 'txActive', label: ts('%1 - Current translation', {1: $ctrl.locales[$ctrl.lang] || $ctrl.lang})},
      {name: 'txDraft', label: ts('%1 - Draft translation', {1: $ctrl.locales[$ctrl.lang] || $ctrl.lang})}
    ];

    function doSave() {
      // Flush any live rich-text editor before reading $ctrl.records.main - otherwise
      // this can save stale content if the editor hasn't updated the model yet.
      crmMsgadmFlushRichText();
      const requests = {};
      if ($ctrl.lang) {
        requests.txActive = reqReplaceTranslations($ctrl.records.main.id, $ctrl.lang, 'active', $ctrl.records.txActive);
        requests.txDraft = reqReplaceTranslations($ctrl.records.main.id, $ctrl.lang, 'draft', $ctrl.records.txDraft);
      }
      else {
        const isCreate = !$ctrl.records.main.id;
        const saveMain = isCreate ? crmApi4('MessageTemplate', 'create', {values: $ctrl.records.main})
          : crmApi4('MessageTemplate', 'update', {where: [['id', '=', $ctrl.records.main.id]], values: $ctrl.records.main});
        // The tag-sync call needs the record's id, which doesn't exist yet in the create case,
        // so this path is sequential rather than a single batched crmApi4(requests) call.
        return saveMain.then(function(result) {
          if (isCreate) {
            $ctrl.records.main.id = result[0].id;
          }
          const tagIds = $ctrl.tagIds || [];
          const where = [['entity_table', '=', 'civicrm_msg_template'], ['entity_id', '=', $ctrl.records.main.id]];
          // EntityTag.replace rejects an empty `records`, so removing every tag is a delete.
          const syncTags = tagIds.length ?
            crmApi4('EntityTag', 'replace', {where: where, records: tagIds.map((id) => ({tag_id: id})), match: ['tag_id']}) :
            crmApi4('EntityTag', 'delete', {where: where});
          return syncTags.then(function(entityTagResult) {
            // Re-baseline the "Show diff" snapshot to what was just saved.
            $ctrl.records.savedMain = angular.copy($ctrl.records.main);
            return entityTagResult;
          });
        });
      }
      return crmApi4(requests);
    }

    $ctrl.switchTab = function switchTab(tgt) {
      $ctrl.tab = tgt;
      // Experimenting with action buttons in the tab-bar. This makes the scroll unnecessary.
      // $('html, body').animate({scrollTop: $("a[name=crm-msgadm-tabs]").offset().top - $('#civicrm-menu').height()}, 200);
    };
    $ctrl.allowDraft = function allowDraft() {
      return !!$ctrl.lang;
    };
    $ctrl.hasDraft = function hasDraft() {
      return $ctrl.allowDraft() && $ctrl.records.txDraft && $ctrl.records.txDraft._exists;
    };
    $ctrl.hasRevType = function hasRevType(name) {
      switch (name) {
        case 'txDraft': return $ctrl.hasDraft();
        case 'txActive': return !!$ctrl.lang;
        // Core counts a workflow template as modified when its subject or body differs from
        // the reserved original, which is also the only case where showing that original helps.
        case 'original': return !!$ctrl.records.original &&
          TRANSLATED.some((fld) => $ctrl.records.main[fld] !== $ctrl.records.original[fld]);
        case 'main': return !$ctrl.lang; // !!$ctrl.records.main;
      }
    };
    $ctrl.createDraft = function createDraft(src) {
      copyTranslations(src, $ctrl.records.txDraft);
      $ctrl.switchTab('txDraft');
      crmStatus({start: ts('Saving...'), success: ts('Created draft.')}, doSave());
    };
    $ctrl.deleteDraft = function deleteDraft() {
      copyTranslations({}, $ctrl.records.txDraft);
      $ctrl.switchTab('txActive');
      crmStatus({start: ts('Saving...'), success: ts('Abandoned draft.')}, doSave());
    };
    $ctrl.activateDraft = function activateDraft() {
      copyTranslations($ctrl.records.txDraft, $ctrl.records.txActive);
      copyTranslations({}, $ctrl.records.txDraft);
      $ctrl.switchTab('txActive');
      crmStatus({start: ts('Saving...'), success: ts('Activated draft.')}, doSave());
    };
    $ctrl.save = function save() {
      return block(crmStatus({start: ts('Saving...'), success: ts('Saved')}, doSave()));
    };
    $ctrl.cancel = () => {
      // The listing is a tabset on an Afform, which reads its tab from the hash rather
      // than the query string, and each tab holds one of the two kinds of template.
      const tab = $ctrl.records.main.workflow_name ? 'workflow' : 'user';
      window.location = CRM.url('civicrm/admin/messageTemplates', {reset: 1}) + '#?selectedChild=' + tab;
    };
    $ctrl.delete = function() {
      var requests = {};
      if ($ctrl.lang) {
        requests.txActive = reqDeleteTranslations($ctrl.records.main.id, $ctrl.lang, 'active');
        requests.txDraft = reqDeleteTranslations($ctrl.records.main.id, $ctrl.lang, 'draft');
      }
      else {
        requests.main = ['MessageTemplate', 'delete', {where: [['id', '=', $ctrl.records.main.id]]}];
      }
      return block(crmStatus({start: ts('Deleting...'), success: ts('Deleted')}, crmApi4(requests)))
        .then($ctrl.cancel);
    };

    // Ex: $rootScope.$emit('previewMsgTpl', {revisionName: 'txDraft', formatName: 'msg_text'})
    function onPreview(event, args) {
      const defaults = {
        formatName: 'msg_html',
        formats: [
          {id: 0, name: 'msg_html', label: ts('HTML')},
          {id: 1, name: 'msg_html_raw', label: ts('HTML (Raw)')},
          {id: 2, name: 'msg_text', label: ts('Text')}
        ],
        revisionName: $ctrl.tab,
        revisions: revisionTypes.reduce((acc, revType) => {
          if ($ctrl.hasRevType(revType.name)) {
            acc.push(angular.extend({id: acc.length, rec: $ctrl.records[revType.name]}, revType));
          }
          return acc;
        }, []),
        filterData: function (data) {
          data.modelProps.locale = $ctrl.lang;
          return data;
        },
        title: $ctrl.lang ? ts('Preview - %1', {1: $ctrl.locales[$ctrl.lang] || $ctrl.lang}) : ts('Preview')
      };

      // User-driven templates have no workflow_name, so there's no curated example data to
      // require - fall back to the generic contact-only example (Civi\WorkflowMessage\GenericWorkflowMessage)
      // shipped by core, which is enough to preview plain contact tokens.
      const wf = $ctrl.records.main.workflow_name;
      const previewRequests = {
        examples: ['ExampleData', 'get', {
          language: $ctrl.lang,
          where: wf ? [["tags", "CONTAINS", "preview"], ["name", "LIKE", "workflow/" + wf + "/%"]]
            : [["name", "LIKE", "workflow/generic/%"]],
          select: ['name', 'title', 'data']
        }]
      };
      if (wf) {
        previewRequests.adhoc = ['WorkflowMessage', 'getTemplateFields', {
          workflow: wf,
          format: 'example'
        }];
      }

      crmApi4(previewRequests).then(function(resp) {
        if ((!resp.examples || resp.examples.length === 0) && resp.adhoc) {
          // In the future, if Preview dialog allows editing adhoc examples, then we can show the dialog. But for now, it won't work without explicit examples.
          crmUiAlert({
            title: ts('Preview unavailable'),
            text: ts('Generating a preview for this message requires example data. Please talk to a developer about adding example data for "%1".', {1: $ctrl.records.main.workflow_name}),
            type: 'error'
          });
          return;
        }
        defaults.exampleName = resp.examples.length > 0  ? (resp.examples)[0].name : null;
        var i = 0;
        angular.forEach(resp.examples, function(ex) {
          ex.id = i++;
          // The generic fallback example has no curated title, just a name.
          ex.title = ex.title || ex.name;
        });
        defaults.examples = resp.examples;

        const model = angular.extend({}, defaults, args);
        const options = CRM.utils.adjustDialogDefaults({
          dialogClass: 'crm-msgadm-dialog',
          autoOpen: false,
          height: '90%',
          width: '90%'
        });
        return dialogService.open('previewMsgDlg', '~/crmMsgadm/Preview.html', model, options)
          // Nothing to do but hide warnings. The field was edited live.
          .then(function(){}, function(){});
      }, function(failure) {
        // handle failure
      });

    }

    const unreg = $rootScope.$on('previewMsgTpl', onPreview);
    $scope.$on('$destroy', function (){
      unreg();
    });
  });

})(angular, CRM.$);
