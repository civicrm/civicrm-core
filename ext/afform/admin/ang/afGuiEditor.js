(function(angular, $) {
  "use strict";

  angular.module('afGuiEditor', CRM.angRequires('afGuiEditor'))

    .service('afGui', function(crmApi4, $parse, $q) {

      // Parse strings of javascript that php couldn't interpret
      // TODO: Figure out which attributes actually need to be evaluated, as a whitelist would be less error-prone than a blacklist
      const doNotEval = ['filters'];

      function evaluate(collection) {
        (collection || []).forEach((item) => {
          if (isPlainObject(item)) {
            evaluate(item['#children']);
            Object.entries(item).forEach(([key, prop]) => {
              if (typeof prop === 'string' && !doNotEval.includes(key)) {
                if (looksLikeJs(prop)) {
                  try {
                    item[key] = $parse(prop)({ts: CRM.ts('afform')});
                  } catch (e) {
                  }
                }
              }
            });
          }
        });
      }

      function looksLikeJs(str) {
        str = str.trim();
        let firstChar = str.charAt(0);
        let lastChar = str.slice(-1);
        return (firstChar === '{' && lastChar === '}') ||
          (firstChar === '[' && lastChar === ']') ||
          str.slice(0, 3) === 'ts(';
      }

      function getStyles(node) {
        // Return empty object if node has no style
        if (!node || !node.style) {
          return {};
        }

        // Parse styles into an object
        return node.style
          .split(';')
          .reduce((styles, style) => {
            // Skip empty styles
            if (!style.trim()) {
              return styles;
            }

            // Split into key-value pairs and trim whitespace
            const [key, value] = style.split(':').map(item => item.trim());

            // Only add valid styles (must have both key and value)
            if (value && value.length > 0) {
              styles[key] = value;
            }

            return styles;
          }, {});
      }

      function setStyle(node, name, val) {
        const styles = getStyles(node);
        styles[name] = val;
        if (!val) {
          delete styles[name];
        }
        if (Object.keys(styles).length === 0) {
          delete node.style;
        } else {
          node.style = Object.entries(styles)
            .map(([name, val]) => `${name}: ${val}`)
            .join('; ');
        }
      }

      // Turns a space-separated list (e.g. css classes) into an array
      function splitClass(str) {
        if (Array.isArray(str)) {
          return str;
        }
        return str ?
          [...new Set(str.trim().split(/\s+/g))] :
          [];
      }

      // Check if a node has class(es)
      function hasClass(node, className) {
        if (!node['class']) {
          return false;
        }
        const classes = splitClass(node['class']);
        const classNames = className.split(' ');

        // Check if all classNames exist in classes array
        return classNames.every(className => classes.includes(className));
      }

      function modifyClasses(node, toRemove, toAdd) {
        let classes = splitClass(node['class']);
        if (toRemove) {
          const removing = splitClass(toRemove);
          classes = classes.filter((c) => !removing.includes(c));
        }
        if (toAdd) {
          classes = [...new Set(classes.concat(splitClass(toAdd)))];
        }
        if (classes.length) {
          node['class'] = classes.join(' ');
        } else if ('class' in node) {
          delete node['class'];
        }
      }

      // Convert value to javascript notation
      function encode(value) {
        const encoded = JSON.stringify(value);
        const split = encoded.split('"');
        // Convert double-quotes to single-quotes if possible
        if (split.length === 3 && split[0] === '' && split[2] === '' && encoded.indexOf("'") < 0) {
          return "'" + split[1] + "'";
        }
        return encoded;
      }

      // A name usable bare in an AngularJS expression, as a key or after a dot
      function isIdentifier(text) {
        return /^[A-Za-z_$][\w$]*$/.test(text);
      }

      function getEntity(entityName) {
        return CRM.afGuiEditor.entities[entityName];
      }

      // Turn a search criteria into a predicate; criteria may already be a callback,
      // or an object of property values which must all match exactly.
      // Form definitions are arrays of nodes, where a node is either a string of text or an object describing an element.
      function isPlainObject(item) {
        return item !== null && typeof item === 'object' &&
          (Object.getPrototypeOf(item) === Object.prototype || Object.getPrototypeOf(item) === null);
      }

      function matches(criteria) {
        if (typeof criteria === 'function') {
          return criteria;
        }
        const keys = Object.keys(criteria);
        return (item) => item != null && keys.every((key) => item[key] === criteria[key]);
      }

      return {
        matches: matches,
        isPlainObject: isPlainObject,
        // Called when loading a new afform for editing - clears out stale metadata
        resetMeta: function() {
          Object.entries(CRM.afGuiEditor.entities || {}).forEach(([type, entity]) => {
            // Skip the "*" pseudo-entity which should always have an empty list of fields
            if (entity.fields && type !== '*') {
              delete entity.fields;
            }
          });
          CRM.afGuiEditor.blocks = {};
          CRM.afGuiEditor.searchDisplays = {};
        },

        // Takes the results from api.Afform.loadAdminData and processes the metadata
        // Note this runs once when loading a new afform for editing (just after this.resetMeta is called)
        // and it also runs when adding new entities or blocks to the form.
        addMeta: function(data) {
          evaluate(data.definition.layout);
          if (data.definition.type === 'block' && data.definition.name) {
            CRM.afGuiEditor.blocks[data.definition.directive_name] = data.definition;
          }
          // Add new or updated blocks
          (data.blocks || []).forEach((block) => {
            // Avoid overwriting complete block record with an incomplete one
            if (!CRM.afGuiEditor.blocks[block.directive_name] || block.layout) {
              if (block.layout) {
                evaluate(block.layout);
              }
              CRM.afGuiEditor.blocks[block.directive_name] = block;
            }
          });
          // Add behavior data
          CRM.afGuiEditor.behaviors = CRM.afGuiEditor.behaviors || {};
          Object.assign(CRM.afGuiEditor.behaviors, data.behaviors);
          // Add entities
          Object.entries(data.entities || {}).forEach(([entityName, entity]) => {
            if (!CRM.afGuiEditor.entities[entityName]) {
              CRM.afGuiEditor.entities[entityName] = entity;
            }
          });
          // Combine entities with fields
          Object.entries(data.fields || {}).forEach(([entityName, fields]) => {
            if (CRM.afGuiEditor.entities[entityName]) {
              CRM.afGuiEditor.entities[entityName].fields = fields;
            }
          });
          (data.search_displays || []).forEach((display) => {
            CRM.afGuiEditor.searchDisplays[display['saved_search_id.name'] + (display.name ? '.' + display.name : '')] = display;
          });
        },

        meta: Object.assign(CRM.afGuiEditor, CRM.afAdmin),

        getEntity: getEntity,

        // Get the parent of a facade entity (e.g. 'Contact' for 'Individual'), or the entity name if it is not a facade
        resolveFacade: (entityName) => getEntity(entityName)?.facade_of || entityName,

        getField: function(entityName, fieldName) {
          const fields = CRM.afGuiEditor.entities[entityName].fields;

          // remove any suffix before looking up meta
          if (fieldName.includes(':')) {
            fieldName = fieldName.split(':')[0];
          }
          return fields[fieldName] || fields[fieldName.substr(fieldName.indexOf('.') + 1)];
        },

        getSearchDisplay: function(searchName, displayName) {
          return CRM.afGuiEditor.searchDisplays[searchName + (displayName ? '.' + displayName : '')];
        },

        getAllSearchDisplays: function() {
          const links = [];
          const searchNames = [];
          const deferred = $q.defer();
          // Non-aggregated query will return the same search multiple times - once per display
          crmApi4('SavedSearch', 'get', {
            select: ['name', 'label', 'display.name', 'display.label', 'display.type:name', 'display.type:icon'],
            where: [['api_entity', 'IS NOT NULL'], ['api_params', 'IS NOT NULL'], ['is_template', '=', false]],
            join: [['SearchDisplay AS display', 'LEFT', ['id', '=', 'display.saved_search_id']]],
            orderBy: {'label':'ASC'}
          }).then((searches) => {
            searches.forEach((search) => {
              // Add default display for each search (track searchNames in a var to just add once per search)
              if (!searchNames.includes(search.name)) {
                searchNames.push(search.name);
                links.push({
                  key: search.name,
                  url: '#create/search/' + search.name,
                  label: search.label + ': ' + ts('Search results table'),
                  tag: 'crm-search-display-table',
                  icon: 'fa-table'
                });
              }
              // If the search has no displays (other than the default) this will be empty
              if (search['display.name']) {
                links.push({
                  key: search.name + '.' + search['display.name'],
                  url: '#create/search/' + search.name + '.' + search['display.name'],
                  label: search.label + ': ' + search['display.label'],
                  tag: search['display.type:name'],
                  icon: search['display.type:icon']
                });
              }
            });
            deferred.resolve(links);
          });
          return deferred.promise;
        },

        // Fetch all entities used in search (main entity + joins)
        getSearchDisplayEntities: function(display) {
          const mainEntity = getEntity(display['saved_search_id.api_entity']);
          const entities = [{
            name: mainEntity.entity,
            prefix: '',
            label: mainEntity.label,
            fields: mainEntity.fields
          }];

          (display['saved_search_id.api_params'].join || []).forEach((join) => {
            const joinInfo = join[0].split(' AS ');
            const entity = getEntity(joinInfo[0]);
            const bridgeEntity = getEntity(join[2]);
            // Form values contain join aliases; defaults are filled in by Civi\Api4\Action\Afform\LoadAdminData()
            const formValues = display['saved_search_id.form_values'];
            entities.push({
              name: entity.entity,
              prefix: joinInfo[1] + '.',
              label: formValues.join[joinInfo[1]],
              fields: entity.fields,
            });
            if (bridgeEntity) {
              entities.push({
                name: bridgeEntity.entity,
                prefix: joinInfo[1] + '.',
                label: formValues.join[joinInfo[1]] + ' ' + bridgeEntity.label,
                fields: Object.fromEntries(Object.entries(bridgeEntity.fields || {}).filter(([name]) => !(name in (entity.fields || {})))),
              });
            }
          });

          return entities;
        },

        // Get all search entity fields formatted for select2
        getSearchDisplayFields: function(display, disabledCallback, lockedFields) {
          const fieldGroups = [];
          const entities = this.getSearchDisplayEntities(display);
          disabledCallback = disabledCallback || function() { return false; };
          lockedFields = lockedFields || [];
          if (display.calc_fields && display.calc_fields.length) {
            fieldGroups.push({
              text: ts('Calculated Fields'),
              children: display.calc_fields.map(el => ({
                id: el.name,
                text: el.label,
                disabled: disabledCallback(el.name),
                locked: lockedFields.includes(el.name),
              }))
            });
          }
          entities.forEach((entity) => {
            fieldGroups.push({
              text: entity.label,
              children: Object.values(entity.fields).map(field => ({
                id: entity.prefix + field.name,
                text: entity.label + ' ' + field.label,
                disabled: disabledCallback(entity.prefix + field.name),
                locked: lockedFields.includes(entity.prefix + field.name),
              }))
            });
          });
          return {results: fieldGroups};
        },

        // Recursively searches a collection and its children
        // Returns an array of all matches, or an object if the indexBy param is used
        findRecursive: function findRecursive(collection, predicate, indexBy) {
          const items = (collection || []).filter(matches(predicate));
          (collection || []).forEach((item) => {
            if (isPlainObject(item) && item['#children']) {
              const childMatches = findRecursive(item['#children'], predicate);
              if (childMatches.length) {
                Array.prototype.push.apply(items, childMatches);
              }
            }
          });
          return indexBy ? Object.fromEntries(items.map((item) => [item[indexBy], item])) : items;
        },

        // Recursively searches part of a form and returns all elements matching predicate
        // Will recurse into block elements
        // Will stop recursing when it encounters an element matching 'exclude'
        getFormElements: function getFormElements(collection, predicate, exclude) {
          let childMatches = [];
          let items = (collection || []).filter(matches(predicate));
          const isExcluded = exclude ? matches(exclude) : () => false;

          (collection || []).filter((item) => !isExcluded(item)).forEach((item) => {
            if (isPlainObject(item) && item['#children']) {
              childMatches = getFormElements(item['#children'], predicate, exclude);
            } else if (item['#tag'] && item['#tag'] in CRM.afGuiEditor.blocks) {
              childMatches = getFormElements(CRM.afGuiEditor.blocks[item['#tag']].layout, predicate, exclude);
            }
            if (childMatches.length) {
              Array.prototype.push.apply(items, childMatches);
            }
          });
          return items;
        },

        // Removes every matching item from a collection and its children
        removeRecursive: function removeRecursive(collection, removeParams) {
          const isMatch = matches(removeParams);
          // Walk backwards so splicing doesn't shift items yet to be checked
          for (let i = (collection || []).length - 1; i >= 0; i--) {
            if (isMatch(collection[i])) {
              collection.splice(i, 1);
            }
          }
          (collection || []).forEach((item) => {
            if (isPlainObject(item) && item['#children']) {
              removeRecursive(item['#children'], removeParams);
            }
          });
        },

        splitClass: splitClass,
        hasClass: hasClass,
        modifyClasses: modifyClasses,
        getStyles: getStyles,
        setStyle: setStyle,

        // Convert search display filters to js notation
        stringifyDisplayFilters: function(filters) {
          if (!filters || !filters.length) {
            return null;
          }
          const output = filters.map((filter) => {
            const keyVal = [
              // Enclose the key in quotes unless AngularJS can read it bare
              isIdentifier(filter.name) ? filter.name : encode(filter.name),
            ];
            // Object dot notation
            if (filter.mode !== 'val' && isIdentifier(filter.value)) {
              keyVal.push(filter.mode + '.' + filter.value);
            }
            // Object bracket notation
            else if (filter.mode !== 'val') {
              keyVal.push(filter.mode + '[' + encode(filter.value) + ']');
            }
            // Literal value
            else {
              keyVal.push(encode(filter.value));
            }
            return keyVal.join(': ');
          });
          return '{' + output.join(', ') + '}';
        },

        // Read the filters of a search display as AngularJS does at runtime
        // Returns null unless the expression is an object literal.
        // `isComplete` is false if a value depends on more than a single `routeParams` or `options` reference.
        readDisplayFilters: function(filterString) {
          // Swap each reference that is a whole filter value for a unique placeholder string, skipping quoted text
          const references = new Map();
          const token = '@' + Math.random().toString(36).slice(2) + '@';
          const string = /'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*"/.source;
          const pattern = new RegExp(`([{,]\\s*(?:[\\w$]+|${string})\\s*:\\s*)(routeParams|options)(?:\\.([A-Za-z_$][\\w$]*)|\\[\\s*(${string})\\s*\\])(?=\\s*[,}])|${string}`, 'g');
          let expression, evaluated;
          try {
            expression = $parse((filterString || '{}').replace(pattern, (match, key, mode, name, quotedName) => {
              if (!mode) {
                return match;
              }
              const placeholder = token + references.size;
              references.set(placeholder, {mode, value: name || $parse(quotedName)()});
              return key + "'" + placeholder + "'";
            }));
            evaluated = expression.literal && expression({});
          } catch (e) {
            return null;
          }
          if (!isPlainObject(evaluated)) {
            return null;
          }
          const isSupported = (value) => value !== undefined &&
            (references.has(value) || !JSON.stringify(value).includes(token));
          return {
            isComplete: expression.constant && Object.values(evaluated).every(isSupported),
            filters: Object.entries(evaluated).map(([name, value]) => references.has(value) ?
              {name, ...references.get(value)} :
              {name, mode: 'val', value}
            )
          };
        },

        // Convert search display filter string to array
        // Returns null if the editor cannot represent the expression, e.g. `options.filters`
        parseDisplayFilters: function(filterString) {
          const result = this.readDisplayFilters(filterString);
          return result && result.isComplete ? result.filters : null;
        },

        pickIcon: function() {
          const deferred = $q.defer();
          $('#af-gui-icon-picker').off('change').siblings('.crm-icon-picker-button').click();
          $('#af-gui-icon-picker').on('change', function() {
            deferred.resolve($(this).val());
          });
          return deferred.promise;
        }
      };
    });

  $(() => {
    // Shoehorn in a non-angular widget for picking icons
    $('#crm-container').append('<div style="display:none"><input id="af-gui-icon-picker"></div>');
    CRM.loadScript(CRM.config.resourceBase + 'js/jquery/jquery.crmIconPicker.js').then(() => {
      $('#af-gui-icon-picker').crmIconPicker();
    });
    // Add css classes while dragging
    $(document)
      // When dragging an item over a container, add a class to highlight the target
      .on('sortover', function(e) {
        $('.af-gui-container').removeClass('af-gui-dragtarget');
        $(e.target).closest('.af-gui-container').addClass('af-gui-dragtarget');
      })
      // Un-highlight when dragging out of a container
      .on('sortout', '.af-gui-container', function() {
        $(this).removeClass('af-gui-dragtarget');
      })
      // Add body class which puts the entire UI into a "dragging" state
      .on('sortstart', '#afGuiEditor', function() {
        $('body').addClass('af-gui-dragging');
      })
      // Ensure dragging classes are removed when not sorting
      // Listening to multiple event types because sort* events are not 100% reliable
      .on('sortbeforestop mouseenter', function() {
        $('body').removeClass('af-gui-dragging');
        $('.af-gui-dragtarget').removeClass('af-gui-dragtarget');
      });
  });

  // Connect bootstrap dropdown.js with angular
  // Allows menu content to be conditionally rendered only if open
  // This gives a large performance boost for a page with lots of menus
  angular.module('afGuiEditor').directive('afGuiMenu', function() {
    return {
      restrict: 'A',
      link: function($scope, element, attrs) {
        $scope.menu = {};
        element
          .on('show.bs.dropdown', function() {
            $scope.$apply(() => {
              $scope.menu.open = true;
              element.closest('#afGuiEditor-canvas').addClass('af-gui-menu-open');
            });
          })
          .on('hidden.bs.dropdown', function() {
            $scope.$apply(() => {
              $scope.menu.open = false;
              element.closest('#afGuiEditor-canvas').removeClass('af-gui-menu-open');
            });
          });
      }
    };
  });

})(angular, CRM.$);
