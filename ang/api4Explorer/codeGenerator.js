/* global angular */
(function(angular) {
  'use strict';

  angular.module('api4Explorer').factory('api4ExplorerCode', function() {
    const isPlainObject = obj => Object.prototype.toString.call(obj) === '[object Object]';
    const objectParams = {orderBy: 'ASC', values: '', defaults: '', chain: ['Entity', '', '{}']};

    function ucfirst(str) {
      return str[0].toUpperCase() + str.slice(1);
    }

    function lcfirst(str) {
      return str[0].toLowerCase() + str.slice(1);
    }

    function pluralize(str) {
      const lastLetter = str[str.length - 1],
        lastTwo = str[str.length - 2] + lastLetter;
      if (lastLetter === 's' || lastLetter === 'x' || lastTwo === 'ch') {
        return str + 'es';
      }
      if (lastLetter === 'y' && !['ay', 'ey', 'iy', 'oy', 'uy'].includes(lastTwo)) {
        return str.slice(0, -1) + 'ies';
      }
      return str + 's';
    }

    const camelCase = str => (str[0].toLowerCase() + str.slice(1))
      .replace(/[^a-zA-Z0-9]+(.)/g, (match, chr) => chr.toUpperCase());

    function stringify(value, trim) {
      if (typeof value === 'undefined') {
        return '';
      }
      let str = JSON.stringify(value).replace(/,/g, ', ');
      if (trim) {
        str = str.slice(1, -1);
      }
      return str.trim();
    }

    // Url-encode suitable for use in a bash script
    function curlEscape(str) {
      return encodeURIComponent(str).
        replace(/['()*]/g, function(c) {
          return "%" + c.charCodeAt(0).toString(16);
        });
    }

    function getEntity(entityName, schema) {
      return (schema || []).find((e) => e && e.name === entityName);
    }

    function isSelectRowCount(params) {
      return params && params.select && params.select.indexOf('row_count') >= 0;
    }

    function writeCode({entity, action, params, index, format, schema}) {
      const code = {};
      let result = 'result';
      if (entity && action) {
        if (action.slice(0, 3) === 'get') {
          let args = getEntity(entity, schema).class_args || [];
          result = args[0] ? camelCase(args[0]) : entity;
          result = lcfirst(action.replace(/s$/, '').slice(3) || result);
        }
        const results = lcfirst((typeof index === 'number') ? result : pluralize(result));
        const paramCount = Object.keys(params).length;
        let i = 0;

        switch (format) {
          case 'js':
          case 'ang':
            // Write javascript single & multi calls
            let jsCall = "'" + entity + "', '" + action + "', {";
            Object.entries(params).forEach(([key, param]) => {
              jsCall += "\n  " + key + ': ' + stringify(param) +
                (++i < paramCount ? ',' : '');
              if (key === 'checkPermissions') {
                jsCall += ' // IGNORED: permissions are always enforced from client-side requests';
              }
            });
            jsCall += "\n}";
            if (index || index === 0) {
              jsCall += ', ' + JSON.stringify(index);
            }
            const jsCalls = `const apiCalls = {};

apiCalls.${results} = [${jsCall}];

`;
            const jsSingle = `(${jsCall}).then((${results}) => {
  // do something with ${results} array
}, (failure) => {
  // handle failure
});`;
            const jsMulti = `(apiCalls).then((apiResults) => {
  // do something with apiResults.${results} array
}, (failure) => {
  // handle failure
});`;
            code.js = `CRM.api4${jsSingle}`;
            code.js2 = `${jsCalls}CRM.api4${jsMulti}`;
            code.ang = `crmApi4${jsSingle}`;
            code.ang2 = `${jsCalls}crmApi4${jsMulti}`;
            break;

          case 'php':
            // Always shows implicit true permissions check for PHP
            params.checkPermissions = (params.checkPermissions !== false);
            // Write php code
            code.php = '$' + results + " = civicrm_api4('" + entity + "', '" + action + "', [";
            Object.entries(params).forEach(([key, param]) => {
              code.php += `\n  '${key}' => ${phpFormat(param, 4)},`;
            });
            code.php += "\n]";
            if (index || index === 0) {
              code.php += ', ' + phpFormat(index);
            }
            code.php += ");";

            // Write oop code
            code.oop = '$' + results + " = " + formatOOP(entity, action, params, 2, schema) + "\n  ->execute()";
            // Index: numeric input = itemAt()
            if (typeof index === 'number') {
              code.oop += !index ? '\n  ->first()' : (index === -1 ? '\n  ->last()' : '\n  ->itemAt(' + index + ')');
            }
            // Index: string input = indexBy()
            else if (typeof index === 'string' && index.length) {
              code.oop += "\n  ->indexBy(" + phpFormat(index) + ")";
            }
            // Index: array input = column() with 1 arg
            else if (Array.isArray(index)) {
              code.oop += "\n  ->column(" + phpFormat(index[0]) + ")";
            }
            // Index: object input = column() with 2 args
            else if (typeof index === 'object') {
              let indexKey = Object.keys(index)[0];
              code.oop += "\n  ->column(" + phpFormat(index[indexKey]) + ", " + phpFormat(indexKey) + ")";
            }
            code.oop += ";\n";
            if (typeof index !== 'number') {
              code.oop += "foreach ($" + results + ' as $' + ((typeof index === 'string' && index) ? index + ' => $' : '') + result + ') {\n  // do something\n}';
            }
            break;

          case 'cli':
            // Cli code using json input
            code.long = 'cv api4 ' + entity + '.' + action + ' ' + cliFormat(JSON.stringify(params));
            code.pipe = 'echo ' + cliFormat(JSON.stringify(params)) + ' | cv api4 ' + entity + '.' + action + ' --in=json';

            // Cli code using short syntax
            code.short = 'cv api4 ' + entity + '.' + action;
            let limitSet = false;
            Object.entries(params).forEach(([key, param]) => {
              switch (true) {
                case (key === 'select' && !param.join().includes(' ')):
                  code.short += ' +s ' + cliFormat(param.join(','));
                  break;
                case (key === 'where' && !param.find((clause) => ['AND', 'OR', 'NOT'].includes(clause[0]))):
                  param.forEach((clause) => {
                    code.short += ' +w ' + cliFormat(clause[0] + ' ' + clause[1] + (clause.length > 2 ? (' ' + JSON.stringify(clause[2])) : ''));
                  });
                  break;
                case (key === 'orderBy'):
                  Object.entries(param).forEach(([field, dir]) => {
                    code.short += ' +o ' + cliFormat(field + ' ' + dir);
                  });
                  break;
                case (key === 'values'):
                  Object.entries(param).forEach(([field, val]) => {
                    const isStructured = typeof val === 'object' && val !== null;
                    const formattedVal = isStructured ? JSON.stringify(val) : val;
                    code.short += ' +v ' + cliFormat(field + '=' + formattedVal, isStructured);
                  });
                  break;
                case (key === 'limit' || key === 'offset'):
                  // These 2 get combined
                  if (!limitSet) {
                    limitSet = true;
                    code.short += ' +l ' + (params.limit || '0') + (params.offset ? ('@' + params.offset) : '');
                  }
                  break;
                case (typeof param === 'boolean'):
                  code.short += ' ' + key + '=' + (param ? 1 : 0);
                  break;
                default:
                  code.short += ' ' + key + '=' + (typeof param === 'string' ? cliFormat(param) : cliFormat(JSON.stringify(param)));
              }
            });
            break;

          case 'rest':
            let restUrl = CRM.vars.api4.restUrl
              .replace('CRMAPI4ENTITY', entity)
              .replace('CRMAPI4ACTION', action);
            let cleanUrl;
            if (CRM.vars.api4.restUrl.endsWith('/CRMAPI4ENTITY/CRMAPI4ACTION')) {
              cleanUrl = CRM.vars.api4.restUrl.replace('/CRMAPI4ENTITY/CRMAPI4ACTION', '/');
            }
            let restCred = 'Bearer MY_API_KEY';

            // CURL
            code.curl =
              "CRM_URL='" + restUrl + "'\n" +
              "CRM_AUTH='X-Civi-Auth: " + restCred + "'\n\n" +
              'curl -X POST -H "$CRM_AUTH" "$CRM_URL" \\' + "\n" +
              "-d 'params=" + curlEscape(JSON.stringify(params));
            if (index || index === 0) {
              code.curl += '&index=' + curlEscape(JSON.stringify(index));
            }
            code.curl += "'";

            let queryParams = "['params' => json_encode($params)" +
              ((typeof index === 'number') ? ", 'index' => " + JSON.stringify(index) : '') +
              ((index && typeof index !== 'number') ? ", 'index' => json_encode(" + phpFormat(index) + ')' : '') +
              "]";

            // Guzzle
            code.guzzle =
              "$params = " + phpFormat(params, 2) + ";\n" +
              "$client = new \\GuzzleHttp\\Client([\n" +
              (cleanUrl ? "  'base_uri' => '" + cleanUrl + "',\n" : '') +
              "  'headers' => ['X-Civi-Auth' => " + phpFormat(restCred) + "],\n" +
              "]);\n" +
              "$response = $client->get('" + (cleanUrl ? entity + '/' + action : restUrl) + "', [\n" +
              "  'form_params' => " + queryParams + ",\n" +
              "]);\n" +
              '$' + results + " = json_decode((string) $response->getBody(), TRUE);";

            // PHP StdLib
            code.restphp =
              "$url = '" + restUrl + "';\n" +
              "$params = " + phpFormat(params, 2) + ";\n" +
              "$request = stream_context_create([\n" +
              "  'http' => [\n" +
              "    'method' => 'POST',\n" +
              "    'header' => [\n" +
              "      'Content-Type: application/x-www-form-urlencoded',\n" +
              "      " + phpFormat('X-Civi-Auth: ' + restCred) + ",\n" +
              "    ],\n" +
              "    'content' => http_build_query(" + queryParams + "),\n" +
              "  ]\n" +
              "]);\n" +
              '$' + results + " = json_decode(file_get_contents($url, FALSE, $request), TRUE);\n";
        }
      }
      return code;
    }

    // Format oop params
    function formatOOP(entity, action, params, indent, schema) {
      const info = getEntity(entity, schema),
        arrayParams = ['groupBy', 'records'],
        newLine = "\n" + ' '.repeat(indent),
        args = structuredClone(info.class_args || []);
      let code = '\\' + info.class + '::' + action + '(';
      // Always shows implicit true permissions check for PHP
      args.push(params.checkPermissions !== false);
      code += args.map(phpFormat).join(', ') + ')';
      Object.entries(params).forEach(([key, param]) => {
        let val = '';
        if (typeof objectParams[key] !== 'undefined' && key !== 'chain') {
          Object.entries(param).forEach(([index, item]) => {
            val = phpFormat(index) + ', ' + phpFormat(item, 2 + indent);
            code += newLine + "->add" + ucfirst(key).replace(/s$/, '') + '(' + val + ')';
          });
        } else if (arrayParams.includes(key)) {
          param.forEach((item) => {
            code += newLine + "->add" + ucfirst(key).replace(/s$/, '') + '(' + phpFormat(item, 2 + indent) + ')';
          });
        } else if (key === 'where') {
          param.forEach((clause) => {
            if (clause[0] === 'AND' || clause[0] === 'OR' || clause[0] === 'NOT') {
              code += newLine + "->addClause(" + phpFormat(clause[0]) + ", " + phpFormat(clause[1]).slice(1, -1) + ')';
            } else {
              code += newLine + "->addWhere(" + phpFormat(clause).slice(1, -1) + ")";
            }
          });
        } else if (key === 'select') {
          // selectRowCount() is a shortcut for addSelect('row_count')
          if (isSelectRowCount(params)) {
            code += newLine + '->selectRowCount()';
            param = param.filter((p) => p !== 'row_count');
          }
          // addSelect() is a variadic function & can take multiple arguments
          if (param.length) {
            code += newLine + '->addSelect(' + phpFormat(param).slice(1, -1) + ')';
          }
        } else if (key === 'chain') {
          Object.entries(param).forEach(([name, chain]) => {
            code += newLine + "->addChain('" + name + "', " + formatOOP(chain[0], chain[1], chain[2], 2 + indent, schema);
            code += (chain.length > 3 ? ',' : '') + (Object.keys(chain[2] || {}).length ? newLine : ' ') + (chain.length > 3 ? phpFormat(chain[3]) : '') + ')';
          });
        } else if (key === 'sets') {
          param.forEach((set) => {
            code += newLine + "->addSet(" + phpFormat(set[0]) + ', ' + formatOOP(set[1], set[2], set[3], 2 + indent, schema);
            code += newLine + ')';
          });
        } else if (key === 'join') {
          param.forEach((join) => {
            code += newLine + "->addJoin(" + phpFormat(join).slice(1, -1) + ')';
          });
        }
        else if (key !== 'checkPermissions') {
          code += newLine + "->set" + ucfirst(key) + '(' + phpFormat(param, 2 + indent) + ')';
        }
      });
      return code;
    }

    /**
     * Format value to look like php code
     */
    function phpFormat(val, indent, indentChildren, localizable, ignoreLocalization = []) {
      if (typeof val === 'undefined') {
        return '';
      }
      if (val === null || val === true || val === false) {
        return JSON.stringify(val).toUpperCase();
      }
      let indentChild = indentChildren ? indent + indentChildren : null;
      indent = (typeof indent === 'number') ? ' '.repeat(indent) : (indent || '');
      let ret = '',
        baseLine = indent ? indent.slice(0, -2) : '',
        newLine = indent ? '\n' : '',
        trailingComma = indent ? ',' : '';
      if (isPlainObject(val)) {
        if (Object.keys(val).length === 0) {
          return '[]';
        }
        Object.entries(val).forEach(([k, v]) => {
          const localizableChildren = ignoreLocalization && ignoreLocalization.includes(k) ? [] : localizable;
          const ts = localizable && localizable.includes(k) && typeof v === 'string' && v.length ? 'E::ts(' : '';
          const leadingComma = !ret ? '' : (newLine ? ',' : ', ');
          ret += leadingComma + newLine + indent + "'" + k + "' => " + ts + phpFormat(v, indentChild, indentChildren, localizableChildren, ignoreLocalization) + (ts ? ')' : '');
        });
        return '[' + ret + trailingComma + newLine + baseLine + ']';
      }
      if (Array.isArray(val)) {
        if (!val.length) {
          return '[]';
        }
        val.forEach((v) => {
          let leadingComma = !ret ? '' : (newLine ? ',' : ', ');
          ret += leadingComma + newLine + indent + phpFormat(v, indentChild, indentChildren, localizable, ignoreLocalization);
        });
        return '[' + ret + trailingComma + newLine + baseLine + ']';
      }
      if (typeof val === 'string' && !val.includes("'")) {
        return "'" + val + "'";
      }
      return JSON.stringify(val).replace(/\$/g, '\\$');
    }

    // Format string to be cli-input-safe
    function cliFormat(str, preserveBooleanWords) {
      if (!preserveBooleanWords) {
        str = str.replace(/\b(true|false)\b/g, match => match === "true" ? '1' : '0');
      }
      const safeCliPattern = /^[a-zA-Z0-9_\-\.\/]+$/;
      if (safeCliPattern.test(str)) {
        return str;
      }
      return "'" + str.replace(/'/g, "'\\''") + "'";
    }

    return {
      writeCode,
      phpFormat,
      cliFormat,
    };
  });
})(angular);
