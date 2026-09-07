(function (CRM) {

  // identify a simple tokens like [Individual1.0.first_name]
  const TOKEN_IDENTIFY = /^\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]$/;
  // identify a Symfony Expression Language expressions like [: v['Individual1.0.age'] < 18 :]
  const SEL_IDENTIFY = /^\[:.*?:\]$/;
  // extract all tokens/SEL expressions
  const EXPRESSIONS_EXTRACT = /\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]|\[:.*?:\]/g;

  // limited but hopefully sufficient html decoding
  // matches _.unescape
  const htmlDecode = (message) => message
    .replaceAll('&amp;', '&')
    .replaceAll('&lt;', '<')
    .replaceAll('&gt;', '>')
    .replaceAll('&quot;', '"')
    .replaceAll('&#39;', "'")
    .replaceAll('&#96;', '`');

  CRM.expression = CRM.expression || {};

  CRM.expression.castUnanswered = (value) => (value === '' || value === undefined) ? null : value;

  CRM.expression.evaluate = (expression, tokenValues) => {
    const evaluator = new CiviExpressionEvaluator(expression, tokenValues);
    return evaluator.run();
  };

  /**
   * Identify expressions in a string and return set of them, or null if none present
   *
   * @param {string} message
   * @returns ?Set
   */
  CRM.expression.identifyExpressions = (message) => {
    if (typeof message !== 'string') {
      return null;
    }
    const expressions = new Set(message.match(EXPRESSIONS_EXTRACT));
    return expressions.size ? expressions : null;
  };

  CRM.expression.replaceExpressions = (message, tokenValues) => {
    const expressions = CRM.expression.identifyExpressions(message);
    if (!expressions) {
      return message;
    }
    const expressionValues = {};

    expressions.forEach((expression) => {
      const parsedExpression = CRM.expression.parseExpression(expression);
      const rawResult = CRM.expression.evaluate(parsedExpression, tokenValues);
      expressionValues[expression] = CRM.expression.format(rawResult);
    });

    return message.replaceAll(EXPRESSIONS_EXTRACT, (match) => expressionValues[match]);
  };

  /**
   * Parse expressions used for conditionals/tokens
   *
   * Expressions should be strings or JSON-encoded arrays
   *
   * They may be:
   * - boolean arrays @see CRM.expression.evaluateBooleanArray
   * - simple field value tokens like [Individual1.0.first_name]
   * - Symfony Expression Language for bespoke logic
   *
   * Historically they may have been stored as angularjs-ish
   * expressions wrapped in () - these should be translated
   *
   * @param string expression
   * @returns {Array|string}
   */
  CRM.expression.parseExpression = (rawExpression) => {
    rawExpression = htmlDecode(rawExpression);

    if (SEL_IDENTIFY.test(rawExpression)) {
      return rawExpression;
    }
    if (TOKEN_IDENTIFY.test(rawExpression)) {
      return rawExpression;
    }
    if (rawExpression.startsWith('(') && rawExpression.endsWith(')')) {
      const angularJsishArray = JSON.parse(rawExpression.slice(1, -1));
      return replaceAngularTerms(angularJsishArray);
    }
    return JSON.parse(rawExpression);
  };

  /**
   * Backwards compatibility for angularjs-ish expressions
   *
   * @see FormDataModel::replaceAngularTerms
   */
  const replaceAngularTerms = (expression) => {
    if (Array.isArray(expression)) {
      return expression.map((item) => replaceAngularTerms(item));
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
      // extract double-encoded JSON sub-arrays/strings/booleans - but avoid overextracting
      // e.g. '123' =x=> 123
      try {
        const parsed = JSON.parse(expression);
        if (Array.isArray(parsed) || typeof parsed === 'string' || typeof parsed === 'boolean') {
          expression = parsed;
        }
        else {
          // numeric string or similar, leave as is
        }
      }
      catch (e) {
        // not JSON, no worries
      }
    }
    return expression;
  };

  class CiviExpressionEvaluator {

    constructor(expression, tokenValues) {
      this.expression = expression;
      this.tokenValues = tokenValues;
    }

    run() {
      return this.evaluate(this.expression);
    }

    evaluate(expression) {
      if (Array.isArray(expression)) {
        return this.evaluateBooleanArray(expression);
      }
      if (TOKEN_IDENTIFY.test(expression)) {
        return this.getTokenValue(expression);
      }
      if (SEL_IDENTIFY.test(expression)) {
        if (!CRM.sel || !CRM.sel.evaluate) {
          console.warn('Unable to evaluate SEL expression as CRM.sel not loaded');
          return null;
        }
        const unbracketed = expression.slice(2, -2);
        return CRM.sel.evaluate(unbracketed, {v: this.tokenValues});
      }
      throw new Error('Unsupported expression, expected boolean array, token or SEL');
    }

    // Handle the logic for conditional arrays
    evaluateBooleanArray(conditions) {
      if (conditions.every(Array.isArray)) {
        // implicit AND => run as explicit AND
        return this.evaluateBooleanArray(['AND', conditions]);
      }
      if (conditions[0] === 'AND') {
        return conditions[1].every((subcondition) => this.evaluate(subcondition));
      }
      if (conditions[0] === 'OR') {
        return conditions[1].some((subcondition) => this.evaluate(subcondition));
      }
      if (conditions[0] === 'NOT') {
        return conditions[1].every((subcondition) => !this.evaluate(subcondition));
      }
      if (TOKEN_IDENTIFY.test(conditions[0])) {
        return this.evaluateFieldComparison(conditions[0], conditions[1], conditions[2]);
      }
      if (SEL_IDENTIFY.test(conditions[0])) {
        return this.evaluate(conditions[0]);
      }
      throw new Error('Unexpected boolean array element');
    }

    getTokenValue(token) {
      return this.tokenValues[token.slice(1, -1)] ?? null;
    }

    evaluateFieldComparison(value1, operator, value2) {
      if (operator === '==') {
        operator = '=';
      }
      const submitted = this.getTokenValue(value1);
      const expected = CRM.expression.castUnanswered(value2);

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

      return CRM.expression.compareValues(submitted, operator, expected);
    }
  }

  CRM.expression.compareValues = (value, op, expected) => {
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
      case '<>':
        return !CRM.expression.compareValues(value, '=', expected);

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
        return !CRM.expression.compareValues(value, 'IS EMPTY', expected);

      case 'IS NULL':
        return value === null;

      case 'IS NOT NULL':
        return !CRM.expression.compareValues(value, 'IS NULL', expected);

      case 'CONTAINS':
        if (Array.isArray(value)) {
          return value.includes(expected);
        }
        else if (typeof value === 'string' && typeof expected === 'string') {
          return value.toLowerCase().includes(expected.toLowerCase());
        }
        return value == expected;

      case 'NOT CONTAINS':
        return !CRM.expression.compareValues(value, 'CONTAINS', expected);

      case 'IN':
        if (Array.isArray(expected)) {
          return expected.includes(value);
        }
        return value == expected;

      case 'NOT IN':
        return !CRM.expression.compareValues(value, 'IN', expected);

      case 'BETWEEN':
        if (Array.isArray(expected) && expected.length === 2) {
          return (value >= expected[0] && value <= expected[1]);
        }
        return false;

      case 'NOT BETWEEN':
        return !CRM.expression.compareValues(value, 'BETWEEN', expected);

      case 'LIKE':
        if (typeof value === 'string' && typeof expected === 'string') {
          return likeCompare(value, expected);
        }
        return value == expected;

      case 'NOT LIKE':
        return !CRM.expression.compareValues(value, 'LIKE', expected);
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

  CRM.expression.format = (rawValue) => {
    if (rawValue === null || rawValue === undefined) {
      return '';
    }
    if (Array.isArray(rawValue)){
      return rawValue.map((v) => String(v)).join(', ');
    }
    return String(rawValue);
  };

})(CRM);
