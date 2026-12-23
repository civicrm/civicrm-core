(function (CRM) {

  /* jshint ignore:start */

  /**
   * @class CiviExpression
   *
   * This is a JS implementation of the PHP class. See the PHP
   * for function comments
   * @see \Civi\Expression\Expression
   *
   * note: our jshint settings cant handle static/private properties
   * on ESM classes - normally I would avoid them but this is very
   * deliberately a parallel implementation of the PHP class */
  CRM.expression = class CiviExpression {

    static TOKEN_IDENTIFY = /^\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]$/;
    static SEL_IDENTIFY = /^\[:.*?:\]$/;
    static EXPRESSIONS_EXTRACT = /\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]|\[:.*?:\]/g;

    // limited but hopefully sufficient html decoding
    // matches _.unescape
    static #htmlDecode(message) {
      return message
       .replaceAll('&amp;', '&')
       .replaceAll('&lt;', '<')
       .replaceAll('&gt;', '>')
       .replaceAll('&quot;', '"')
       .replaceAll('&#39;', "'")
       .replaceAll('&#96;', '`');
    }

    #expression;
    #compiled;

    constructor(parsedExpression) {
      this.#expression = parsedExpression;
      this.#compiled = false;
    }

    evaluate(tokenValues) {
      Object.keys(tokenValues).forEach((key) => tokenValues[key] = CiviExpression.castFormValues(tokenValues[key]))
      const compiled = this.compile();
      return CRM.sel.evaluate(compiled, {v: tokenValues});
    }

    compile() {
      if (!this.#compiled) {
        this.#compiled = this.compileClause(this.#expression);
      }
      return this.#compiled;
    }

    compileClause(clause) {
      if (Array.isArray(clause)) {
        return this.compileBooleanArray(clause);
      }
      if (typeof clause === 'string') {
        if (CiviExpression.TOKEN_IDENTIFY.test(clause)) {
          const token = clause.slice(1, -1);
          return `v['${token}'] ?? null`;
        }
        if (CiviExpression.SEL_IDENTIFY.test(clause)) {
          return clause.slice(2, -2);
        }
      }
      throw new Error('Unsupported expression, expected boolean array, token or SEL');
    }

    compileBooleanArray(conditions) {
      if (typeof conditions[0] === 'string') {
        if (conditions[0] === 'AND') {
          return conditions[1].map((subclause) => `(${this.compileClause(subclause)})`).join(' && ');
        }
        if (conditions[0] === 'OR') {
          return conditions[1].map((subclause) => `(${this.compileClause(subclause)})`).join(' || ');
        }
        if (conditions[0] === 'NOT') {
          return `!( ${this.compileBooleanArray(['OR', conditions[1]])} )`;
        }
        if (CiviExpression.TOKEN_IDENTIFY.test(conditions[0])) {
          const expected = JSON.stringify(CiviExpression.castFormValues(conditions[2]));
          return `compareValues(${this.compileClause(conditions[0])}, '${conditions[1]}', ${expected})`;
        }
        if (CiviExpression.SEL_IDENTIFY.test(conditions[0])) {
          return this.compileClause(conditions[0]);
        }
      }
      return this.compileBooleanArray(['AND', conditions]);
    }

    and(additional) {
      return new CiviExpression(['AND', [this.#expression, additional.#expression]]);
    }

    getBooleanArray() {
      if (Array.isArray(this.#expression)) {
        return this.#expression;
      }
      return [this.#expression];
    }

    static parse(expression) {
      if (expression instanceof CiviExpression) {
        return expression;
      }
      if (Array.isArray(expression)) {
        return new CiviExpression(expression);
      }
      if (typeof expression === 'string') {
        expression = CiviExpression.#htmlDecode(expression);

        if (CiviExpression.SEL_IDENTIFY.test(expression)) {
          return new CiviExpression(expression);
        }
        if (CiviExpression.TOKEN_IDENTIFY.test(expression)) {
          return new CiviExpression(expression);
        }
        if (expression.startsWith('(') && expression.endsWith(')')) {
          expression = expression.slice(1, -1);
          const parsed = JSON.parse(expression);
          const deangularised = CiviExpression.#replaceAngularTerms(parsed);
          return new CiviExpression(deangularised);
        }
        return new CiviExpression(JSON.parse(expression));
      }

      throw new Error('Unexpected type passed to CiviExpression;:parse');
    }

    static #replaceAngularTerms(expression) {
      if (Array.isArray(expression)) {
        return expression.map((item) => CiviExpression.#replaceAngularTerms(item));
      }
      if (typeof expression === 'string') {
        if (expression.includes('[fields]') || expression.includes('[joins]')) {
          expression = expression
            .replaceAll('[', '.')
            .replaceAll(']', '')
            .replace('.joins.', '.')
            .replace('.fields.', '.');
          expression = `[${expression}]`;
        }
        try {
          const parsed = JSON.parse(expression);
          if (Array.isArray(parsed) || typeof parsed === 'string' || typeof parsed === 'boolean') {
            expression = parsed;
          }
        }
        catch (e) {
        }
      }
      return expression;
    }

    static identifyExpressions(message) {
      if (typeof message !== 'string') {
        return null;
      }
      const expressions = new Set(message.match(CiviExpression.EXPRESSIONS_EXTRACT));
      return expressions.size ? expressions : null;
    }

    static replaceExpressions(message, tokenValues) {
      const expressions = CiviExpression.identifyExpressions(message);

      if (!expressions) {
        return message;
      }

      const expressionValues = {};

      expressions.forEach((expression) => {
        const parsedExpression = CiviExpression.parse(expression);
        const rawResult = parsedExpression.evaluate(tokenValues);
        expressionValues[expression] = CiviExpression.formatResult(rawResult);
      });

      return message.replaceAll(CiviExpression.EXPRESSIONS_EXTRACT, (match) => expressionValues[match]);
    }

    static castFormValues(value) {
      if (value === true || value === false) {
        return value;
      }
      if (!isNaN(value)) {
        return +value;
      }
      if (value === '' || value === undefined) {
        return null;
      }
      return value;
    }

    static formatResult(rawValue) {
      if (rawValue === true) {
        return 'True';
      }
      if (rawValue === false) {
        return 'False';
      }
      if (rawValue === null || rawValue === undefined) {
        return '';
      }
      if (Array.isArray(rawValue)){
        return rawValue.map((v) => String(v)).join(', ');
      }
      return String(rawValue);
    }

  };
  /* jshint ignore:end */

})(CRM);
