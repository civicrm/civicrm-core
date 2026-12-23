<?php

namespace Civi\Expression;

class Expression {

  public const TOKEN_IDENTIFY = '/^\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]$/';
  public const SEL_IDENTIFY = '/^\[:.*?:\]$/';
  public const EXPRESSIONS_EXTRACT = '/\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]|\[:.*?:\]/m';

  protected mixed $expression;
  protected string $compiled;

  public function __construct(mixed $parsedExpression) {
    $this->expression = $parsedExpression;
  }

  public function evaluate(array $tokenValues): mixed {
    $tokenValues = \array_map(fn ($v) => self::castFormValues($v), $tokenValues);
    $compiled = $this->compile();
    return \Civi::service('civi.expression.sel')->evaluate($compiled, ['v' => $tokenValues]);
  }

  public function compile(): string {
    if (!isset($this->compiled)) {
      $this->compiled = $this->compileClause($this->expression);
    }
    return $this->compiled;
  }

  protected function compileClause(mixed $clause): string {
    if (is_array($clause)) {
      return $this->compileBooleanArray($clause);
    }
    if (is_string($clause)) {
      if (\preg_match(Expression::TOKEN_IDENTIFY, $clause)) {
        $token = substr($clause, 1, -1);
        return "v['{$token}'] ?? NULL";
      }
      if (\preg_match(Expression::SEL_IDENTIFY, $clause)) {
        $sel = substr($clause, 2, -2);
        return $sel;
      }
    }
    throw new \CRM_Core_Exception('Unsupported expression, expected boolean array, token or SEL');
  }

  protected function compileBooleanArray(array $conditions) : mixed {
    if (is_string($conditions[0] ?? NULL)) {
      if ($conditions[0] === 'AND') {
        return implode(' && ', array_map(fn ($clause) => "({$this->compileClause($clause)})", $conditions[1]));
      }
      if ($conditions[0] === 'OR') {
        return implode(' || ', array_map(fn ($clause) => "({$this->compileClause($clause)})", $conditions[1]));
      }
      if ($conditions[0] === 'NOT') {
        return "!({$this->compileBooleanArray(["OR", $conditions[1]])})";
      }
      if (\preg_match(Expression::TOKEN_IDENTIFY, $conditions[0])) {
        $expected = \json_encode(self::castFormValues($conditions[2] ?? NULL));
        return "compareValues({$this->compileClause($conditions[0])}, '{$conditions[1]}', {$expected})";
      }
      if (\preg_match(Expression::SEL_IDENTIFY, $conditions[0])) {
        return $this->compileClause($conditions[0]);
      }
    }
    // implicit AND => explicit AND
    return $this->compileBooleanArray(['AND', $conditions]);
  }

  public function and(Expression $additional): Expression {
    return new self(['AND', [$this->expression, $additional->expression]]);
  }

  public function getBooleanArray() {
    if (is_array($this->expression)) {
      return $this->expression;
    }
    return [$this->expression];
  }

  /**
   * Get the canonical representation of an expression
   *
   * Handles backwards compatibility with angularjs-ish expressions
   *
   * @return \Civi\Expression\Expression
   */
  public static function parse(mixed $expression): Expression {
    if ($expression instanceof Expression) {
      // already parsed
      return $expression;
    }
    if (is_array($expression)) {
      // assume subconditions already parsed
      return new self($expression);
    }
    if (is_string($expression)) {
      $expression = \html_entity_decode($expression);

      if (\preg_match(self::SEL_IDENTIFY, $expression)) {
        return new self($expression);
      }
      if (\preg_match(self::TOKEN_IDENTIFY, $expression)) {
        return new self($expression);
      }
      if (\str_starts_with($expression, '(') && \str_ends_with($expression, ')')) {
        $expression = \trim($expression, '()');
        $parsed = \json_decode($expression);
        $deangularised = self::replaceAngularTerms($parsed);
        return new self($deangularised);
      }
      return new self(\json_decode($expression));
    }
    throw new \CRM_Core_Exception('Unexpected type passed to Expression::parse');
  }

  /**
   * Data references previously stored in quoteless javascript array notation
   * are converted to our token format:
   * - Individual1[0][fields][first_name] => [Individual1.0.first_name]
   * - Individual1[1][joins][Email][0][location_type_id] => [Individual1.0.Email.0.location_type_id:name]
   *
   * Strings that have been double JSON-encoded are extracted:
   * - '"John"' => 'John'
   *
   * Likewise, Arrays that have been double JSON-encoded:
   * - '["a","b"]' => ["a", "b"]
   *
   * Likewise, JS booleans:
   * - 'false' => false
   *
   * But *don't* overextract other JSON scalars:
   * - '123' =x=> 123
   *
   * @todo at some point in the distant future this could be removed
   */
  private static function replaceAngularTerms(mixed $expression) {
    if (is_array($expression)) {
      return array_map(fn ($item) => self::replaceAngularTerms($item), $expression);
    }
    if (is_string($expression)) {
      if (\str_contains($expression, '[joins]') || \str_contains($expression, '[fields]')) {
        $expression = \str_replace(']', '', $expression);
        $expression = \str_replace('[', '.', $expression);
        $expression = \str_replace('.fields.', '.', $expression);
        $expression = \str_replace('.joins.', '.', $expression);
        $expression = "[{$expression}]";
      }
      try {
        $parsed = \json_decode($expression);
        if (is_array($parsed) || \is_string($parsed) || \is_bool($parsed)) {
          $expression = $parsed;
        }
      }
      catch (\Throwable $e) {
        // not JSON, no worries
      }
    }
    return $expression;
  }

  /**
   * Identify expressions in a string and return set of them, or null if none present
   *
   * @param string $message
   * @return ?array
   */
  public static function identifyExpressions(string $message): ?array {
    $expressions = [];
    preg_match_all(self::EXPRESSIONS_EXTRACT, $message, $expressions);
    return array_unique($expressions[0]) ?: NULL;
  }

  public static function replaceExpressions(string $message, array $tokenValues, string $format): string {
    // Token values are user input so we should encode them
    // a) for the correct output context
    // b) in a single pass, so tokens entered by the user are not extracted
    $expressions = self::identifyExpressions($message);

    if (!$expressions) {
      return $message;
    }

    $expressionValues = [];

    foreach ($expressions as $rawExpression) {
      $expression = self::parse($rawExpression);
      $raw = $expression->evaluate($tokenValues);
      $expressionValues[$rawExpression] = self::formatResult($raw, $format);
    }

    return \preg_replace_callback(self::EXPRESSIONS_EXTRACT, fn ($match) => $expressionValues[$match[0]], $message);
  }

  /**
   * When dealing with form values:
   * - '' and NULL both represent [unanswered] => use NULL canonically
   * - cast integer strings "123" to 123
   * - cast float strings "0.5" to 0.5
   */
  public static function castFormValues(mixed $value) {
    if (\is_bool($value)) {
      return $value;
    }
    if (\is_numeric($value)) {
      return 0 + $value;
    }
    if ($value === '') {
      return NULL;
    }
    return $value;
  }

  public static function formatResult(mixed $raw, string $format = 'html'): string {
    if ($raw === TRUE) {
      return 'True';
    }
    if ($raw === FALSE) {
      return 'False';
    }
    if (is_null($raw)) {
      return '';
    }
    if (is_array($raw)) {
      return implode(', ', array_map(fn ($i) => self::formatResult($i, $format), $raw));
    }
    return $format === 'url' ? rawurlencode($raw) : htmlspecialchars($raw);
  }

}
