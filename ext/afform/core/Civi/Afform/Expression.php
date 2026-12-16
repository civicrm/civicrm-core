<?php

namespace Civi\Afform;

class Expression {

  public const TOKEN_IDENTIFY = '/^\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]$/';
  public const TOKEN_FIND_ALL = '/\[[a-zA-Z0-9_]+\.[0-9]+\.[^\]]+\]/m';

  public const SEL_IDENTIFY = '/^\[:.*?:\]$/';
  public const SEL_FIND_ALL = '/\[:.*?:\]/m';

  protected mixed $expression;

  public function __construct(mixed $parsedExpression) {
    $this->expression = $parsedExpression;
  }

  public function evaluate(array $tokenValues): mixed {
    $evaluator = new ExpressionEvaluator($tokenValues);
    return $evaluator->evaluate($this->expression);
  }

  /**
   * Get the canonical representation of an expression
   *
   * Handles backwards compatibility with angularjs-ish expressions
   *
   * @return \Civi\Afform\Expression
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
        return new self(self::replaceAngularTerms($parsed));
      }
      return new self(\json_decode($expression));
    }

    throw new \CRM_Core_Exception('Unexpected type passed to Expression::parse - expect Expression, array or string');
  }

  public function toArray(): array {
    if (is_array($this->expression)) {
      return $this->expression;
    }
    return [$this->expression];
  }

  public function and(Expression $additional): Expression {
    return new self(['AND', [$this->expression, $additional->expression]]);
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
   * @todo at some point in the distance future this could be removed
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
    $tokens = [];
    preg_match_all(self::TOKEN_FIND_ALL, $message, $tokens);
    $sel = [];
    preg_match_all(self::SEL_FIND_ALL, $message, $sel);
    return \array_values(\array_merge($tokens[0], $sel[0])) ?: NULL;
  }

  public static function replaceExpressions(string $message, array $tokenValues, string $format): string {
    // Token values are user input so we should encode them
    // a) for the correct output context
    // b) in a single pass, so tokens entered by the user are not
    // extracted
    $expressions = self::identifyExpressions($message);

    if (!$expressions) {
      return $message;
    }

    $values = array_map(function ($rawExpression) use ($tokenValues, $format) {
      $expression = Expression::parse($rawExpression);
      $raw = $expression->evaluate($tokenValues);
      return Expression::formatResult($raw, $format);
    }, $expressions);

    return str_replace($expressions, $values, $message);
  }

  /**
   * For Afform values, '' and NULL both represent [unanswered]
   *
   * Use NULL as the canonical value
   */
  public static function castUnanswered(mixed $value) {
    return ($value === '') ? NULL : $value;
  }

  public static function formatResult(mixed $raw, string $format = 'html'): string {
    if (is_null($raw)) {
      return '';
    }
    if (is_array($raw)) {
      return implode(', ', array_map(fn ($i) => self::formatResult($i, $format), $raw));
    }
    return $format === 'url' ? rawurlencode($raw) : htmlspecialchars($raw);
  }

}
