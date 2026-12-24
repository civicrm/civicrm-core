<?php

namespace Civi\Expression;

use Civi\Api4\Generic\BasicGetAction;
use Civi\Core\Service\AutoServiceInterface;
use Civi\Core\Service\AutoServiceTrait;
use Symfony\Component\ExpressionLanguage\ExpressionFunction;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * @service civi.expression.sel
 */
class Sel extends ExpressionLanguage implements AutoServiceInterface {

  use AutoServiceTrait;

  public function __construct() {
    parent::__construct(NULL, []);

    // override constant and enum functions to avoid disclosure
    // TODO: upgrade to v8.2 where this is the sensible default
    $this->register('constant', fn () => NULL, fn ($args, $str) => '');
    $this->register('enum', fn () => NULL, fn ($args, $str) => '');

    // register function used for field value comparisons
    $this->register('compareValues', fn () => NULL, fn ($args, $a, $op, $b) => $this->compareValues($a, $op, $b));

    // add functions provided by our JS implementation
    $fromStringProvider = ['strtolower', 'strtoupper', 'strlen', 'trim', 'ltrim', 'rtrim', 'ucfirst', 'lcfirst', 'ucwords', 'strrev', 'explode', 'str_replace', 'substr'];
    $fromArrayProvider = ['count', 'implode', 'array_keys', 'array_values', 'array_merge', 'array_reverse', 'array_unique', 'array_sum', 'in_array', 'array_intersect', 'array_slice'];

    foreach (array_merge($fromStringProvider, $fromArrayProvider) as $fnName) {
      $this->addFunction(ExpressionFunction::fromPhp($fnName));
    }
  }

  protected function compareValues(mixed $submitted, string $operator, mixed $expected) {
    // `==` is deprecated in favor of `=`
    if ($operator === '==') {
      $operator = '=';
    }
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
