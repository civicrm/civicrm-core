// https://civicrm.org/licensing
(function(angular, $) {
  "use strict";

  function backfillEntityDefaults(entity) {
    // These fields did not exist in prior versions. In absence of explicit, these are the values inferred by runtime/server-side.
    // We cannot currently backfill schema in the upgrade, so this is the next best opportunity.
    if (entity.actions === undefined) entity.actions = {create: true, update: true};
    if (entity.security === undefined) entity.security = 'RBAC';
    return entity;
  }

  angular.module('afGuiEditor').component('afGuiEditor', {
    templateUrl: '~/afGuiEditor/afGuiEditor.html',
    bindings: {
      data: '<',
      entity: '<',
      mode: '@'
    },
    controllerAs: 'editor',
    controller: function($scope, $element, crmApi4, crmUiHelp, afGui, $parse, $timeout, $location, $route, $rootScope, crmEntityTagsCache) {
      const ts = $scope.ts = CRM.ts('org.civicrm.afform_admin');
      $scope.hs = crmUiHelp({file: 'CRM/AfformAdmin/afformBuilder'});

      this.isSuperAdmin = CRM.checkPerm('all CiviCRM permissions and ACLs');

      this.afform = null;
      $scope.saving = false;
      $scope.selectedEntityName = null;
      $scope.searchDisplayListFilter = {};
      this.meta = afGui.meta;
      const editor = this;
      let undoHistory = [];
      let undoPosition = 0;
      let undoAction = null;
      let lastSaved = {};
      const sortableOptions = {};
      // crm-entity-tags works in terms of real tag ids; Afform.tags is stored as tag names for
      // portability across sites (see AfformTags::getTagOptions). afformTagsList/afformTagIds
      // bridge the two - populated once the shared tag list loads, then kept in sync below.
      // afformTagsList stays the same array crmEntityTagsCache resolved, so a tag the widget
      // creates inline (which is pushed into that array in place) is visible here too.
      this.afformTagIds = [];
      let afformTagsList = [];
      function syncAfformTagIds() {
        editor.afformTagIds = afformTagsList
          .filter((tag) => (editor.afform.tags || []).includes(tag.name))
          .map((tag) => tag.id);
      }
      // Loads (once, cached) the full list of tags used_for Afform, then computes the
      // initial afformTagIds selection now that afformTagsList is populated.
      crmEntityTagsCache.get('Afform').then(function(tags) {
        afformTagsList = tags;
        syncAfformTagIds();
      });

      // The widget mutates afformTagIds directly (toggle/create); mirror that back into
      // editor.afform.tags (by name) so it's what actually gets saved & undo-tracked. The
      // equality check avoids re-triggering the undo-history watch below when the names
      // round-trip to the same set they started from.
      $scope.$watchCollection('editor.afformTagIds', function(newIds, oldIds) {
        if (newIds === oldIds) {
          return;
        }
        const names = afformTagsList
          .filter((tag) => newIds.includes(tag.id))
          .map((tag) => tag.name)
          .sort();
        if (!angular.equals(names, (editor.afform.tags || []).slice().sort())) {
          editor.afform.tags = names;
        }
      });

      // ngModelOptions to debounce input
      // Used to prevent cluttering the undo history with every keystroke
      this.debounceMode = {
        updateOn: 'default blur',
        debounce: {
          default: 2000,
          blur: 0
        }
      };

      this.securityModes = [
        {id: 'RBAC', icon: 'fa-user', text: ts('User-Based'), description: ts('Inherit permissions based on the current user or role')},
        {id: 'FBAC', icon: 'fa-file-text', text: ts('Form-Based'), description: ts('Allow access to any fields listed on the form')},
      ];

      // Above mode for use with getterSetter
      this.debounceWithGetterSetter = Object.assign({getterSetter: true}, this.debounceMode);

      this.$onInit = function() {
        // Load the current form plus blocks & fields
        afGui.resetMeta();
        afGui.addMeta(this.data);
        initializeForm();

        $timeout(fixEditorHeight);
        $timeout(editor.adjustTabWidths);
        $(window)
          .off('.afGuiEditor')
          .on('resize.afGuiEditor', fixEditorHeight)
          .on('resize.afGuiEditor', editor.adjustTabWidths)
          .on('keyup.afGuiEditor', editor.onKeyup);

        // Warn of unsaved changes
        window.onbeforeunload = function(e) {
          if (!editor.isSaved()) {
            e.returnValue = ts("Form has not been saved.");
            return e.returnValue;
          }
        };
      };

      this.$onDestroy = function() {
        $(window).off('.afGuiEditor');
        window.onbeforeunload = null;
      };

      function setEditorLayout() {
        editor.layout = {};
        if (editor.getFormType() === 'form') {
          editor.layout['#children'] = afGui.findRecursive(editor.afform.layout, {'#tag': 'af-form'})[0]['#children'];
        }
        else {
          editor.layout['#children'] = editor.afform.layout;
        }
      }

      // Initialize the current form
      function initializeForm() {
        editor.afform = editor.data.definition;
        if (!editor.afform) {
          alert('Error: unknown form');
        }
        if (editor.mode === 'clone') {
          delete editor.afform.name;
          delete editor.afform.server_route;
          delete editor.afform.navigation;
          editor.afform.title += ' ' + ts('(copy)');
        }
        editor.afform.icon = editor.afform.icon || 'fa-list-alt';
        editor.afform.placement = editor.afform.placement || [];
        // An empty object gets miscast by json_encode as [].
        // FIXME: Maybe the Afform.get api ought to return empty arrays as NULL to avoid this problem.
        if (!editor.afform.placement_filters || Array.isArray(editor.afform.placement_filters)) {
          editor.afform.placement_filters = {};
        }
        editor.canvasTab = 'layout';
        editor.layoutHtml = '';
        editor.markupEditMode = false;
        editor.markupEditBaseline = '';
        $scope.entities = {};
        setEditorLayout();
        setLastSaved();

        if (editor.afform.navigation) {
          loadNavigationMenu();
        }

        if (editor.getFormType() === 'form') {
          editor.allowEntityConfig = true;
          $scope.entities = afGui.findRecursive(editor.layout['#children'], {'#tag': 'af-entity'}, 'name');
          Object.values($scope.entities).forEach(backfillEntityDefaults);

          if (editor.mode === 'create') {
            editor.addEntity(editor.entity);
            editor.afform.submit_enabled = true;
            editor.afform.create_submission = true;
            editor.layout['#children'].push(afGui.meta.elements.submit.element);
          }
        }

        if (editor.getFormType() === 'block') {
          editor.blockEntity = editor.afform.join_entity || editor.afform.entity_type || '*';
          $scope.entities[editor.blockEntity] = backfillEntityDefaults({
            type: editor.blockEntity,
            name: editor.blockEntity,
            label: afGui.getEntity(editor.blockEntity).label
          });
        }

        else if (editor.getFormType() === 'search') {
          editor.searchDisplays = getSearchDisplaysOnForm();
        }

        editor.afform.permission_operator = editor.afform.permission_operator || 'AND';
        // set redirect to url as default if not set
        ['confirmation_type', 'verification_confirmation_type'].forEach((field) => {
          if (!editor.afform[field] && editor.meta.afform_fields[field].options.length > 0) {
            editor.afform[field] = editor.meta.afform_fields[field].options[0].id;
          }
        });

        // Initialize undo history
        undoAction = 'initialLoad';
        undoHistory = [{
          afform: structuredClone(editor.afform),
          saved: editor.mode === 'edit',
          selectedEntityName: null
        }];
        $scope.$watch('editor.afform', function(newValue, oldValue) {
          if (!undoAction && newValue && oldValue) {
            // Clear "redo" history
            if (undoPosition) {
              undoHistory.splice(0, undoPosition);
              undoPosition = 0;
            }
            undoHistory.unshift({
              afform: structuredClone(editor.afform),
              saved: false,
              selectedEntityName: $scope.selectedEntityName
            });
            // Trim to a total length of 20
            if (undoHistory.length > 20) {
              undoHistory.splice(20, undoHistory.length - 20);
            }
          }
          undoAction = null;
        }, true);
      }

      // Undo/redo keys (ctrl-z, ctrl-shift-z)
      this.onKeyup = function(e) {
        if (e.key === 'z' && e.ctrlKey && e.shiftKey) {
          editor.redo();
        }
        else if (e.key === 'z' && e.ctrlKey) {
          editor.undo();
        }
      };

      this.canUndo = function() {
        return !!undoHistory[undoPosition + 1];
      };

      this.canRedo = function() {
        return !!undoHistory[undoPosition - 1];
      };

      // Revert to a previous/next revision in the undo history
      function changeHistory(direction) {
        if (!undoHistory[undoPosition + direction]) {
          return;
        }
        undoPosition += direction;
        undoAction = 'change';
        editor.afform = structuredClone(undoHistory[undoPosition].afform);
        syncAfformTagIds();
        setEditorLayout();
        editor.canvasTab = 'layout';
        $scope.selectedEntityName = undoHistory[undoPosition].selectedEntityName;
      }

      this.undo = () => changeHistory(1);

      this.redo = () => changeHistory(-1);

      this.isSaved = function() {
        return undoHistory[undoPosition].saved;
      };

      this.getFormType = function() {
        return editor.afform.type;
      };

      this.getFormTypeLabel = () => {
        const options = this.meta.afform_fields.type.options;
        return options.find(option => option.id === editor.afform.type).label;
      };

      this.checkPerm = function(permissionName) {
        return CRM.checkPerm(permissionName);
      };

      $scope.updateLayoutHtml = function() {
        editor.layoutHtml = '...Loading...';
        crmApi4('Afform', 'convert', {layout: editor.afform.layout, from: 'deep', to: 'html', formatWhitespace: true})
          .then((r) => {
            editor.layoutHtml = r[0].layout || '(Error)';
          })
          .catch((r) => {
            editor.layoutHtml = '(Error)';
          });
      };

      // Minimal sanity check - not full schema validation, just guards against the markup
      // editor producing something obviously broken (e.g. a lost <af-form> wrapper).
      function isValidLayout(layout) {
        if (!Array.isArray(layout) || !layout.length) {
          return false;
        }
        if (editor.getFormType() === 'form') {
          return afGui.findRecursive(layout, {'#tag': 'af-form'}).length === 1;
        }
        return true;
      }

      // Converts the edited markup back into the layout tree and applies it to the working form.
      // Returns a promise resolving true on success, false if the markup couldn't be applied.
      function applyMarkupToLayout() {
        return crmApi4('Afform', 'convert', {layout: editor.layoutHtml, from: 'html', to: 'deep', formatWhitespace: true})
          .then((r) => {
            const newLayout = r[0].layout;
            if (!isValidLayout(newLayout)) {
              CRM.alert(ts('The markup could not be applied because it produced an invalid layout structure.'), ts('Invalid markup'), 'error');
              return false;
            }
            editor.afform.layout = newLayout;
            setEditorLayout();
            if (editor.getFormType() === 'form') {
              $scope.entities = afGui.findRecursive(editor.layout['#children'], {'#tag': 'af-entity'}, 'name');
              Object.values($scope.entities).forEach(backfillEntityDefaults);
            }
            else if (editor.getFormType() === 'search') {
              editor.searchDisplays = getSearchDisplaysOnForm();
            }
            editor.markupEditMode = false;
            return true;
          })
          .catch((error) => {
            const message = error?.error_message ? error.error_message : ts('Unknown error');
            CRM.alert(message, ts('Could not apply markup'), 'error');
            return false;
          });
      }

      $scope.hasUnappliedMarkupEdits = function() {
        return editor.markupEditMode && editor.layoutHtml !== editor.markupEditBaseline;
      };

      // Prompts to apply or discard pending markup edits (e.g. before leaving edit mode
      // or switching to the Layout tab). Does nothing if the user cancels.
      function resolvePendingMarkupEdits(onDiscard, onApply) {
        CRM.confirm({
          title: ts('Unsaved markup changes'),
          message: ts('You have made changes to the markup. Apply them to the layout, or discard them, before continuing.'),
          options: {
            cancel: ts('Cancel'),
            discard: ts('Discard changes'),
            apply: ts('Apply changes'),
          },
        })
          .on('crmConfirm:discard', function() {
            $scope.$apply(function() {
              editor.layoutHtml = editor.markupEditBaseline;
              editor.markupEditMode = false;
              onDiscard();
            });
          })
          .on('crmConfirm:apply', function() {
            applyMarkupToLayout().then((applied) => {
              if (applied) {
                onApply();
              }
              // else: stay put, still in edit mode, so the user can fix their HTML
            });
          });
      }

      $scope.toggleMarkupEdit = function() {
        if (!editor.markupEditMode) {
          editor.markupEditBaseline = editor.layoutHtml;
          editor.markupEditMode = true;
          return;
        }
        if (!$scope.hasUnappliedMarkupEdits()) {
          editor.markupEditMode = false;
          return;
        }
        resolvePendingMarkupEdits(angular.noop, angular.noop);
      };

      $scope.switchToLayoutTab = function() {
        if (!$scope.hasUnappliedMarkupEdits()) {
          editor.markupEditMode = false;
          editor.canvasTab = 'layout';
          return;
        }
        const goToLayout = () => { editor.canvasTab = 'layout'; };
        resolvePendingMarkupEdits(goToLayout, goToLayout);
      };

      this.addEntity = function(type, selectTab) {
        const meta = afGui.meta.entities[type];
        let num = 1;
        // Give this new entity a unique name
        while (!!$scope.entities[type + num]) {
          num++;
        }
        // $parse returns undefined for entities with no `defaults` metadata
        $scope.entities[type + num] = backfillEntityDefaults(Object.assign($parse(meta.defaults)(editor) || {}, {
          '#tag': 'af-entity',
          type: meta.entity,
          name: type + num,
          label: meta.label + ' ' + num,
          loading: true,
        }));

        function addToCanvas() {
          // Set default mode of behaviors
          if (afGui.meta.behaviors[meta.entity]) {
            afGui.meta.behaviors[meta.entity].forEach(behavior => {
              if (behavior.default_mode) {
                $scope.entities[type + num][behavior.key] = behavior.default_mode;
              }
            });
          }
          // Add this af-entity tag after the last existing one
          let pos = 1 + editor.layout['#children'].findLastIndex(afGui.matches({'#tag': 'af-entity'}));
          editor.layout['#children'].splice(pos, 0, $scope.entities[type + num]);
          // Create a new af-fieldset container for the entity
          if (meta.boilerplate !== false) {
            const fieldset = structuredClone(afGui.meta.elements.fieldset.element);
            fieldset['af-fieldset'] = type + num;
            fieldset['af-title'] = meta.label + ' ' + num;
            // Add boilerplate contents if any
            if (Array.isArray(meta.boilerplate) && meta.boilerplate.length) {
              fieldset['#children'].push(...structuredClone(meta.boilerplate));
            }
            // Attempt to place the new af-fieldset after the last one on the form
            pos = 1 + editor.layout['#children'].findLastIndex((item) => item && item['af-fieldset']);
            if (pos) {
              editor.layout['#children'].splice(pos, 0, fieldset);
            } else {
              editor.layout['#children'].push(fieldset);
            }
          }
          delete $scope.entities[type + num].loading;
          if (selectTab) {
            editor.selectEntity(type + num);
            $timeout(() => {
              editor.scrollToEntity(type + num);
            });
          }
          $timeout(editor.adjustTabWidths);
        }

        if (meta.fields) {
          addToCanvas();
        } else {
          $timeout(editor.adjustTabWidths);
          crmApi4('Afform', 'loadAdminData', {
            definition: {type: 'form'},
            entity: type
          }, 0).then((data) => {
            afGui.addMeta(data);
            addToCanvas();
          });
        }
      };

      this.removeEntity = function(entityName) {
        delete $scope.entities[entityName];
        afGui.removeRecursive(editor.layout['#children'], {'#tag': 'af-entity', name: entityName});
        afGui.removeRecursive(editor.layout['#children'], {'af-fieldset': entityName});
        this.selectEntity(null);
      };

      this.selectEntity = function(entityName) {
        $scope.selectedEntityName = entityName;
        $timeout(editor.adjustTabWidths);
      };

      this.getEntity = function(entityName) {
        return $scope.entities[entityName];
      };

      this.getSelectedEntityName = function() {
        return $scope.selectedEntityName;
      };

      this.getEntityDefn = function(entity) {
        return editor.meta.entities[entity.type];
      };

      // Scroll an entity's first fieldset into view of the canvas
      this.scrollToEntity = function(entityName) {
        const $canvas = $('#afGuiEditor-canvas-body');
        const $entity = $('.af-gui-container-type-fieldset[data-entity="' + entityName + '"]').first();
        let scrollValue;
        let maxScroll;
        if ($entity.length) {
          // Scrolltop value needed to place entity's fieldset at top of canvas
          scrollValue = $canvas.scrollTop() + ($entity.offset().top - $canvas.offset().top);
          // Maximum possible scrollTop (height minus contents height, adjusting for padding)
          maxScroll = $('#afGuiEditor-canvas-body > *').height() - $canvas.height() + 20;
          // Exceeding the maximum scrollTop breaks the animation so keep it under the limit
          $canvas.animate({scrollTop: scrollValue > maxScroll ? maxScroll : scrollValue}, 500);
        }
      };

      this.getAfform = function() {
        return editor.afform;
      };

      // Get all entities or a filtered list
      this.getEntities = function(filter) {
        const entities = Object.values($scope.entities);
        return filter ? entities.filter(afGui.matches(filter)) : entities;
      };

      const placementEntities = {};
      const allPlacementEntities = getPlacementEntitiesFromMeta(this.meta.afform_placement);

      // Converts metaPlacements array to `{contact_id: Contact, event_id: Event, etc.}`
      function getPlacementEntitiesFromMeta(metaPlacements) {
        const placements = {};
        metaPlacements.forEach((item) => {
          Object.assign(placements, editor.meta.placement_entities[item.id]);
        });
        return placements;
      }

      function getPlacementEntityLabel(entityName) {
        const entityLabel = (afGui.getEntity(entityName) || {}).label || entityName;
        return ts('%1 being Viewed', {1: entityLabel});
      }

      this.hasPlacementEntities = function() {
        if (editor.afform.placement.length > 0) {
          return editor.meta.afform_placement.some((item) => editor.afform.placement.includes(item.id) && item.grouping);
        }
        return false;
      };

      // Returns currently available placementEntities (as reference for compatibility with ng-repeat)
      this.getPlacementEntities = function() {
        // Return the placementEntities object after ensuring it is up-to-date
        if (editor.afform.placement.length > 0) {
          const placements = getPlacementEntitiesFromMeta(editor.meta.afform_placement.filter(item => editor.afform.placement.includes(item.id)));
          // Unset any unused keys e.g. if a placement has been deselected
          Object.keys(allPlacementEntities).forEach((key) => {
            if (!(key in placements)) {
              delete placementEntities[key];
            }
          });
          // Add items from current placements
          Object.keys(placements).forEach((key) => {
            if (!(key in placementEntities)) {
              placementEntities[key] = {
                key: key,
                entity: placements[key],
                label: getPlacementEntityLabel(placements[key]),
                filter: editor.meta.placement_filters[placements[key]],
              };
            }
          });
        } else {
          Object.keys(placementEntities).forEach((key) => delete placementEntities[key]);
        }
        return placementEntities;
      };

      // Name of the search field which restricts results to the entity of a placement, if there is one
      function getPlacementFilterField(searchDisplay, key) {
        const targetEntity = placementEntities[key].entity;
        const searchEntity = searchDisplay.settings['saved_search_id.api_entity'];
        // Filter on main entity id
        if (targetEntity === searchEntity) {
          return 'id';
        }
        // Filter on a reference e.g. Address.contact_id
        const referenceField = Object.values(afGui.getEntity(searchEntity).fields).find((field) => field.fk_entity === targetEntity);
        return referenceField && referenceField.name;
      }

      this.onChangePlacement = function() {
        if (!editor.searchDisplays) {
          return;
        }
        const placementEntities = this.getPlacementEntities();
        if (Object.keys(placementEntities).length) {
          editor.afform.placement_filters = editor.afform.placement_filters || {};
        } else {
          delete editor.afform.placement_filters;
        }
        Object.values(editor.searchDisplays).forEach((searchDisplay) => {
          const filterValues = [];
          const currentFilters = afGui.parseDisplayFilters(searchDisplay.element.filters);
          // Leave expressions the editor cannot represent untouched, but warn unless they are known to match the placement
          if (!currentFilters) {
            const expression = searchDisplay.element.filters;
            const knownFilters = (afGui.readDisplayFilters(expression) || {filters: []}).filters;
            const isMismatch = Object.keys(allPlacementEntities).some((key) => (key in placementEntities) ?
              getPlacementFilterField(searchDisplay, key) && !knownFilters.some((filter) => filter.mode === 'options' && filter.value === key) :
              new RegExp(`\\boptions\\W+${key}\\b`).test(expression));
            if (isMismatch) {
              CRM.alert(CRM.utils.escapeHtml(ts('The filters of "%1" are too complex to update automatically. Please check that they match the new placement.', {1: searchDisplay.settings.label})), ts('Check filters'), 'warning');
            }
            return;
          }
          // Remove any non-applicable filters
          const filters = currentFilters.filter((filter) => {
            if (filter.mode === 'options') {
              if (filter.value in allPlacementEntities && !(filter.value in placementEntities)) {
                return false;
              }
              filterValues.push(filter.value);
            }
            return true;
          });
          // Set default filters for newly-added placements
          Object.keys(placementEntities).forEach((key) => {
            if (!(key in filterValues)) {
              const name = getPlacementFilterField(searchDisplay, key);
              if (name) {
                filters.push({mode: 'options', name: name, value: key});
              }
            }
          });
          searchDisplay.element.filters = afGui.stringifyDisplayFilters(filters);
          if (!searchDisplay.element.filters) {
            delete searchDisplay.element.filters;
          }
        });
      };

      this.placementRequiresServerRoute = function() {
        let requiresServerRoute = false;
        editor.afform.placement.forEach((placement) => {
          const item = editor.meta.afform_placement.find(item => item.id === placement);
          if (item && item.filter) {
            requiresServerRoute = item.text;
          }
        });
        return requiresServerRoute;
      };

      // Gets complete field defn, merging values from the field with default values
      function fillFieldDefn(entityType, field) {
        const spec = structuredClone(afGui.getField(entityType, field.name));
        const defn = angular.merge(spec, field.defn || {});
        const suffix = field.name.split(':')[1];
        if (suffix) {
          // restore suffix in returned defn
          defn.name = field.name;
          // transform options so the correct suffix is in the id slot
          // (typically option names rather than values)
          defn.options = defn.options.map((o) => Object.assign({}, o, {id: o[suffix]}));
        }
        return defn;
      }

      // Get all fields on the form for a particular entity
      this.getEntityFields = function(entityName) {
        const fieldsets = afGui.findRecursive(editor.layout['#children'], {'af-fieldset': entityName});
        const entityType = editor.getEntity(entityName).type;
        const entityFields = {fields: [], joins: []};
        const isJoin = (item) => Boolean(item && item['af-join']);

        // track multiple joins
        const entityJoinCounts = {};

        fieldsets.forEach((fieldset) => {
          afGui.getFormElements(fieldset['#children'], {'#tag': 'af-field'}, isJoin).forEach((field) => {
            if (field.name) {
              entityFields.fields.push(fillFieldDefn(entityType, field));
            }
          });

          afGui.getFormElements(fieldset['#children'], isJoin).forEach((join) => {
            const entity = join['af-join'];
            const joinIndex = entityJoinCounts[entity] = (entity in entityJoinCounts) ? (entityJoinCounts[entity] + 1) : 0;

            const joinFields = afGui.getFormElements(join['#children'], {'#tag': 'af-field'})
              .filter((field) => field.name)
              .map((field) => fillFieldDefn(join['af-join'], field));

            entityFields.joins.push({
              entity: entity,
              joinIndex: joinIndex,
              label: afGui.getEntity(entity).label,
              fields: joinFields
            });
          });
        });
        return entityFields;
      };

      this.toggleNavigation = function() {
        if (editor.afform.navigation) {
          editor.afform.navigation = null;
        } else {
          loadNavigationMenu();
          editor.afform.navigation = {
            parent: null,
            label: editor.afform.title,
            weight: 0
          };
        }
      };

      this.toggleManualProcessing = function() {
        if (editor.afform.manual_processing) {
          editor.afform.manual_processing = null;
        } else {
          editor.afform.create_submission = true;
        }
      };

      this.toggleEmailVerification = function() {
        if (editor.afform.allow_verification_by_email) {
          editor.afform.allow_verification_by_email = null;
        } else {
          editor.afform.create_submission = true;
          editor.afform.manual_processing = true;
        }
      };

      function loadNavigationMenu() {
        if ('navigationMenu' in editor) {
          return;
        }
        editor.navigationMenu = null;
        const conditions = [
          ['domain_id', '=', 'current_domain'],
          ['name', '!=', 'Home']
        ];
        if (editor.afform.name) {
          conditions.push(['name', '!=', editor.afform.name]);
        }
        crmApi4('Navigation', 'get', {
          select: ['name', 'label', 'parent_id', 'icon'],
          where: conditions,
          orderBy: {weight: 'ASC'}
        }).then((items) => {
          editor.navigationMenu = buildTree(items, null);
        });
      }

      function buildTree(items, parentId) {
        return items.reduce((navigationMenu, item) => {
          if (parentId === item.parent_id) {
            const children = buildTree(items, item.id);
            const menuItem = {
              id: item.name,
              text: item.label,
              icon: item.icon
            };
            if (children.length) {
              menuItem.children = children;
            }
            navigationMenu.push(menuItem);
          }
          return navigationMenu;
        }, []);
      }

      // Collects all search displays currently on the form
      function getSearchDisplaysOnForm() {
        const searchFieldsets = afGui.findRecursive(editor.afform.layout, {'af-fieldset': ''});
        return searchFieldsets.reduce((searchDisplays, fieldset) => {
          const displayElement = afGui.findRecursive(fieldset['#children'], (item) => {
            return item['search-name'] && item['#tag'] && afGui.meta.searchDisplayTags.includes(item['#tag']);
          })[0];
          if (displayElement) {
            searchDisplays[displayElement['search-name'] + (displayElement['display-name'] ? '.' + displayElement['display-name'] : '')] = {
              element: displayElement,
              fieldset: fieldset,
              settings: afGui.getSearchDisplay(displayElement['search-name'], displayElement['display-name'])
            };
          }
          return searchDisplays;
        }, {});
      }

      // Load data for "Add search display" dropdown
      this.getSearchDisplaySelector = function() {
        // Reset search input in dropdown
        $scope.searchDisplayListFilter.label = '';
        // A value means it's alredy loaded. Null means it's loading.
        if (!editor.searchOptions && editor.searchOptions !== null) {
          editor.searchOptions = null;
          afGui.getAllSearchDisplays().then((links) => {
            editor.searchOptions = links;
          });
        }
      };

      this.addSearchDisplay = function(display) {
        const searchName = display.key.split('.')[0];
        const displayName = display.key.split('.')[1] || '';
        const fieldset = {
          '#tag': 'div',
          'af-fieldset': '',
          'af-title': display.label,
          '#children': [
            {
              '#tag': display.tag,
              'search-name': searchName,
              'display-name': displayName,
            }
          ]
        };
        const meta = {
          fieldset: fieldset,
          element: fieldset['#children'][0],
          settings: afGui.getSearchDisplay(searchName, displayName),
        };
        editor.searchDisplays[display.key] = meta;

        function addToCanvas() {
          editor.layout['#children'].push(fieldset);
          editor.selectEntity(display.key);
        }
        if (meta.settings) {
          addToCanvas();
        } else {
          $timeout(editor.adjustTabWidths);
          crmApi4('Afform', 'loadAdminData', {
            definition: {type: 'search'},
            entity: display.key
          }, 0).then((data) => {
            afGui.addMeta(data);
            meta.settings = afGui.getSearchDisplay(searchName, displayName);
            addToCanvas();
          });
        }
      };

      // Triggered by afGuiContainer.removeElement
      this.onRemoveElement = function() {
        // Keep this.searchDisplays in-sync when deleteing stuff from the form
        if (editor.getFormType() === 'search') {
          const current = getSearchDisplaysOnForm();
          Object.keys(editor.searchDisplays).forEach(key => {
            if (!(key in current)) {
              delete editor.searchDisplays[key];
              editor.selectEntity(null);
            }
          });
        }
      };

      this.getLink = function() {
        if (editor.afform.server_route) {
          return CRM.url(editor.afform.server_route, null, editor.afform.is_public ? 'front' : 'back');
        }
      };

      // Options for ui-sortable in field palette
      this.getSortableOptions = function(entityName) {
        if (!sortableOptions[entityName + '']) {
          sortableOptions[entityName + ''] = {
            appendTo: '#afGuiEditor-canvas-body > af-gui-container',
            containment: '#afGuiEditor-canvas-body',
            update: editor.onDrop,
            items: '> div:not(.disabled)',
            connectWith: '#afGuiEditor-canvas ' + (entityName ? '[data-entity="' + entityName + '"] > ' : '') + '[ui-sortable]',
            placeholder: 'af-gui-dropzone',
            scrollSpeed: 8,
            helper: function(e, $el) {
              // Prevent draggable item from being too large for the drop zones.
              return $el.clone().css({width: '50px', height: '20px'});
            }
          };
        }
        return sortableOptions[entityName + ''];
      };

      // Validates that a drag-n-drop action is allowed
      this.onDrop = function(event, ui) {
        const sort = ui.item.sortable;
        // Check if this is a callback for an item dropped into a different container
        // @see https://github.com/angular-ui/ui-sortable notes on canceling
        if (!sort.received && sort.source[0] !== sort.droptarget[0]) {
          const $source = $(sort.source[0]),
            $target = $(sort.droptarget[0]),
            $item = $(ui.item[0]);
          // Fields cannot be dropped outside their own entity
          if ($item.find('af-gui-field').length) {
            if ($source.closest('[data-entity]').attr('data-entity') !== $target.closest('[data-entity]').attr('data-entity')) {
              return sort.cancel();
            }
          }
          // Entity-fieldsets cannot be dropped into other entity-fieldsets
          if ((sort.model['af-fieldset'] || $item.find('.af-gui-fieldset').length) && $target.closest('.af-gui-fieldset').length) {
            return sort.cancel();
          }
        }
      };

      $scope.save = function() {
        if ($scope.hasUnappliedMarkupEdits()) {
          applyMarkupToLayout().then((applied) => {
            if (applied) {
              doSave();
            }
          });
          return;
        }
        doSave();
      };

      function doSave() {
        // save and close any open rich text elements
        $element[0].querySelectorAll('civi-rich-text-input[editing]').forEach((el) => el.saveAndCloseEditor());

        const afform = JSON.parse(angular.toJson(editor.afform));
        // This might be set to undefined by validation
        afform.server_route = afform.server_route || '';
        // create submission is required if email confirmation is selected.
        if (afform.manual_processing || afform.allow_verification_by_email) {
          afform.create_submission = true;
        }
        $scope.saving = true;
        crmApi4('Afform', 'save', {formatWhitespace: true, records: [afform]})
          .then((data) => {
            $scope.saving = false;
            // When saving a new form for the first time
            if (!editor.afform.name) {
              undoAction = 'save';
              editor.afform.name = data[0].name;
              // Update path to editing url
              changePathQuietly('/edit/' + data[0].name);
            }
            // Update undo history - mark current snapshot as "saved"
            undoHistory.forEach((snapshot, index) => {
              snapshot.saved = index === undoPosition;
              snapshot.afform.name = data[0].name;
            });
            if (!angular.equals(afform.navigation, lastSaved.navigation) ||
              (afform.server_route !== lastSaved.server_route && afform.navigation) ||
              (afform.icon !== lastSaved.icon && afform.navigation)
            ) {
              refreshMenubar();
            }
            setLastSaved();
          })
          .catch((error) => {
            const message = error?.error_message ? error.error_message : ts('Unknown error');
            CRM.alert(message, ts('Save failed'), 'error');
            $scope.saving = false;
          });
      }

      $scope.$watch('editor.afform.title', function(newTitle, oldTitle) {
        if (typeof oldTitle === 'string') {
          Object.values($scope.entities).forEach((entity) => {
            if (entity.data && 'source' in entity.data && (entity.data.source || '') === oldTitle) {
              entity.data.source = newTitle;
            }
          });
        }
      });

      // Sets last-saved form metadata (used to determine if the menubar needs refresh)
      function setLastSaved() {
        lastSaved = JSON.parse(angular.toJson(editor.afform));
        delete lastSaved.layout;
      }

      // Force-refresh the menubar to instantly display the afform menu item
      function refreshMenubar() {
        CRM.menubar.destroy();
        CRM.menubar.cacheCode = Math.random();
        CRM.menubar.initialize();
      }

      // Force editor panels to a fixed height, to avoid palette scrolling offscreen
      function fixEditorHeight() {
        const height = $(window).height() - $('#afGuiEditor').offset().top;
        $('#afGuiEditor').height(Math.floor(height));
      }

      // Compress tabs on small screens
      this.adjustTabWidths = function() {
        $('#afGuiEditor .panel-heading ul.nav-tabs li.active').css('max-width', '');
        $('#afGuiEditor .panel-heading ul.nav-tabs').each(function() {
          let remainingSpace = Math.floor($(this).width()) - 1,
            inactiveTabs = $(this).children('li.fluid-width-tab').not('.active');
          $(this).children('.active,:not(.fluid-width-tab)').each(function() {
            remainingSpace -= $(this).width();
          });
          if (inactiveTabs.length) {
            inactiveTabs.css('max-width', Math.floor(remainingSpace / inactiveTabs.length) + 'px');
          }
        });
      };

      // Change the URL path without triggering a route change
      function changePathQuietly(newPath) {
        const lastRoute = $route.current;
        // Intercept location change and restore current route
        const un = $rootScope.$on('$locationChangeSuccess', function() {
          $route.current = lastRoute;
          un();
        });
        return $location.path(newPath);
      }

      this.getTokens = (includeSubmissionTokens = false) => {
        const allTokens = [];
        this.getEntities().forEach((entity) => {
          const entityTokens = [];
          const entityMeta = this.meta.entities[entity.type];
          const entityLabel = entity.label || entityMeta.label;
          if (entityMeta.submissionTokens && includeSubmissionTokens) {
            // Explicitly defined submission tokens e.g. by FormProcessor extension
            entityMeta.submissionTokens.forEach((submissionToken) => {
              entityTokens.push({
                id: entity.name + '.0.' + submissionToken.token,
                text: submissionToken.label,
                description: submissionToken.description ?? '',
              });
            });
          } else if (!entityMeta.submissionTokens) {
            // Primary key token
            // FIXME: not all entities use `id` for primary key
            if (includeSubmissionTokens) {
              entityTokens.push({
                id: entity.name + '.0.id',
                text: ts('%1 ID', {1: entityMeta.label}),
              });
            }
            // Tokens from entity data values
            if (entity.data) {
              Object.keys(entity.data).forEach((key) => {
                if (entityMeta.fields[key]) {
                  entityTokens.push({
                    id: entity.name + '.0.' + key,
                    text: entityMeta.fields[key].label,
                  });
                }
              });
            }
            // Tokens from entity fields on the form
            // TODO: if we have fields with options on the form
            // the current token is gender_id or gender_id:name
            // when for messages we probably want gender_id:label
            // though that value won't be immediately available from
            // the form submission, so we'd need to ensure it was fetched
            const entityFields = this.getEntityFields(entity.name);

            entityFields.fields.forEach((field) => {
              entityTokens.push({
                // NOTE: the tags pick the first record from a repeating entity
                // though you can see and change that in the token, e.g.
                // change [Individual1.0.first_name] to [Individual1.4.first_name]
                id: `${entity.name}.0.${field.name}`,
                text: field.label,
              });
            });

            entityFields.joins.forEach((join) => {
              const joinFieldTokens = join.fields.filter(Boolean).map((field) => {
                // NOTE: the tags pick the first record from a repeating entity
                // though you can see and change that in the token, e.g.
                // change [Individual1.0.Email.0.email] to [Individual1.4.Email.2.email]
                return {
                  id: `${entity.name}.0.${join.entity}.${join.joinIndex}.${field.name}`,
                  text: field.label,
                };
              });
              if (includeSubmissionTokens) {
                joinFieldTokens.unshift({
                  id: `${entity.name}.0.${join.entity}.${join.joinIndex}.id`,
                  text: `${join.label} ID`,
                });
              }
              entityTokens.push({
                text: `${join.label} ${join.joinIndex + 1}`,
                children: joinFieldTokens
              });
            });
          }
          if (entityTokens.length) {
            allTokens.push({
              text: entityLabel,
              children: entityTokens,
            });
          }
        });
        if (includeSubmissionTokens) {
          allTokens.push({
            text: ts('Form'),
            children: [
              {id: 'token', text: ts('Submission JWT')},
            ],
          });
        }
        return allTokens;
      };

    }
  });

})(angular, CRM.$);
