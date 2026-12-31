(function (CRM) {

  const { ExpressionLanguage, ExpressionFunction, ConstantFunctionProvider } = window.typescriptExpressionLanguage;
  const { StringProvider, ArrayProvider } = window.typescriptExpressionLanguageProviders;

  CRM.sel = new ExpressionLanguage();

  CRM.sel.addFunction(ExpressionFunction.fromJs('constant', () => ''));
  CRM.sel.addFunction(ExpressionFunction.fromJs('enum', () => ''));

  CRM.sel.registerProvider(new StringProvider());
  CRM.sel.registerProvider(new ArrayProvider());

  CRM.sel.addFunction(ExpressionFunction.fromJs('compareValues', (submitted, operator, expected) => {
    if (operator === '==') {
      operator = '=';
    }
    console.log(expected);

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

    return basicCompare(submitted, operator, expected);
  }));

  const basicCompare = (value, op, expected) => {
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
        return !basicCompare(value, '=', expected);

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
        return !basicCompare(value, 'IS EMPTY', expected);

      case 'IS NULL':
        return value === null;

      case 'IS NOT NULL':
        return !basicCompare(value, 'IS NULL', expected);

      case 'CONTAINS':
        if (Array.isArray(value)) {
          return value.includes(expected);
        }
        else if (typeof value === 'string' && typeof expected === 'string') {
          return value.toLowerCase().includes(expected.toLowerCase());
        }
        return value == expected;

      case 'NOT CONTAINS':
        return !basicCompare(value, 'CONTAINS', expected);

      case 'IN':
        if (Array.isArray(expected)) {
          return expected.includes(value);
        }
        return value == expected;

      case 'NOT IN':
        return !basicCompare(value, 'IN', expected);

      case 'BETWEEN':
        if (Array.isArray(expected) && expected.length === 2) {
          return (value >= expected[0] && value <= expected[1]);
        }
        return false;

      case 'NOT BETWEEN':
        return !basicCompare(value, 'BETWEEN', expected);

      case 'LIKE':
        if (typeof value === 'string' && typeof expected === 'string') {
          return likeCompare(value, expected);
        }
        return value == expected;

      case 'NOT LIKE':
        return !basicCompare(value, 'LIKE', expected);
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

})(CRM);