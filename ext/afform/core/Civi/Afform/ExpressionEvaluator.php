<?php

namespace Civi\Afform;

use Civi\Api4\Generic\BasicGetAction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

class ExpressionEvaluator {

  protected array $tokenValues = [];

  protected ExpressionLanguage $sel;

  public function __construct(array $tokenValues) {
    $this->tokenValues = $tokenValues;
    // TODO: globalise this
    $this->sel = new ExpressionLanguage(NULL, [StringP]);
    // override constant and enum functions to avoid disclosure
    // TODO: upgrade to v8.2 where this is the sensible default
    $this->sel->register('constant', fn ($str) => '', fn ($args, $str) => '');
    $this->sel->register('enum', fn ($str) => '', fn ($args, $str) => '');
  }

  public function evaluate(mixed $expression): mixed {
    if (is_array($expression)) {
      return $this->evaluateBooleanArray($expression);
    }
    if (is_string($expression)) {
      if (\preg_match(Expression::TOKEN_IDENTIFY, $expression)) {
        return $this->getTokenValue($expression);
      }
      if (\preg_match(Expression::SEL_IDENTIFY, $expression)) {
        $unbracketed = substr($expression, 2, -2);
        return $this->sel->evaluate($unbracketed, ['v' => $this->tokenValues]);
      }
    }
    throw new \CRM_Core_Exception('Unsupported expression, expected boolean array, token or SEL');
  }

  /**
   * PHP interpretation of the "af-if" directive to determine conditional status.
   * @return bool - Is this conditional true or not.
   */
  protected function evaluateBooleanArray(array $conditional) : mixed {
    if (array_all($conditional, fn ($clause) => \is_array($clause))) {
      // implicit AND => explicit AND
      return $this->evaluateBooleanArray(['AND', $conditional]);
    }
    if ($conditional[0] === 'AND') {
      return array_all($conditional[1], fn ($subcondition) => $this->evaluate($subcondition));
    }
    if ($conditional[0] === 'OR') {
      return array_any($conditional[1], fn ($subcondition) => $this->evaluate($subcondition));
    }
    if ($conditional[0] === 'NOT') {
      return array_all($conditional[1], fn ($subcondition) => !$this->evaluate($subcondition));
    }
    if (\preg_match(Expression::TOKEN_IDENTIFY, $conditional[0])) {
      return $this->evaluateFieldComparison($conditional[0], $conditional[1], $conditional[2] ?? '');
    }
    if (\preg_match(Expression::SEL_IDENTIFY, $conditional[0])) {
      return $this->evaluate($conditional[0]);
    }
    throw new \CRM_Core_Exception('Unexpected boolean array component');
  }

  private function getTokenValue(string $token): mixed {
    return $this->tokenValues[substr($token, 1, -1)] ?? NULL;
  }

  private function evaluateFieldComparison(string $value1, string $operator, mixed $value2) {
    // `==` is deprecated in favor of `=`
    if ($operator === '==') {
      $operator = '=';
    }
    // NOTE: currently we only support the first value
    // being a single token
    $submitted = $this->getTokenValue($value1);
    $expected = Expression::castUnanswered($value2);

    // BasicGetAction is too generous with NULL and FALSE in that it allows NULL == FALSE and NULL == 0
    // but in Afform context [unanswered] != [answered No] and [unanswered] != [answered 0]
    if (array_any([$submitted, $expected], fn ($v) => $v === FALSE || $v === NULL)) {
      switch ($operator) {
        case '=':
          return $submitted === $expected;

        case '!=':
        case '<>':
          return $submitted !== $expected;
      }
    }

    return BasicGetAction::compareValues($submitted, $operator, $expected);
  }

}
