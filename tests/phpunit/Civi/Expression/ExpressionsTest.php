<?php
/*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
 */

namespace Civi\Expression;

use Civi\Test\HeadlessInterface;
use PHPUnit\Framework\TestCase;

/**
 * Test Expression class
 * @group headless
 */
class ExpressionsTest extends TestCase implements HeadlessInterface {

  public function setUpHeadless() {
    return \Civi\Test::headless()->apply();
  }

  protected function expectExpressionAnswer($expression, $tokenValues, $answer): void {
    $this->assertSame(Expression::parse($expression)->evaluate($tokenValues), $answer);
  }

  public function testAnswers(): void {

    $this->expectExpressionAnswer('[Individual1.0.first_name]', ["Individual1.0.first_name" => "James"], "James");

    $this->expectExpressionAnswer('[Individual1.0.age]', ["Individual1.0.age" => 20], 20);

    $this->expectExpressionAnswer('[: 2 + 2 :]', [], 4);
    $this->expectExpressionAnswer('[: v["Individual1.0.age"] + 2 :]', ["Individual1.0.age" => 18], 20);
    $this->expectExpressionAnswer('[: v["Individual1.0.age"] + 2 :]', ["Individual1.0.age" => "18"], 20);
    $this->expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) :]', ["Individual1.0.first_name" => "James"], "james");
    $this->expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) === "james" :]', ["Individual1.0.first_name" => "James"], TRUE);
    $this->expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) !== "james" :]', ["Individual1.0.first_name" => "James"], FALSE);

    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "=", "James"]]', ["Individual1.0.first_name" => "James"], TRUE);
    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "=", "James"]]', ["Individual1.0.first_name" => "Jim"], FALSE);
    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "LIKE", "Jam%"]]', ["Individual1.0.first_name" => "James"], TRUE);
    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "LIKE", "Jam%"]]', ["Individual1.0.first_name" => "Jim"], FALSE);
    $this->expectExpressionAnswer('[["[Individual1.0.age]", ">", "18"]]', ["Individual1.0.age" => 19], TRUE);
    $this->expectExpressionAnswer('[["[Individual1.0.age]", ">", "18"]]', ["Individual1.0.age" => 17], FALSE);

    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "IN", ["Jim", "John"]]]', ["Individual1.0.first_name" => "Jim"], TRUE);
    $this->expectExpressionAnswer('[["[Individual1.0.first_name]", "IN", ["Jim", "John"]]]', ["Individual1.0.first_name" => "Jake"], FALSE);
    $this->expectExpressionAnswer('[["[Individual1.0.age]", "IN", [18, 19]]]', ["Individual1.0.age" => 18], TRUE);
    $this->expectExpressionAnswer('[["[Individual1.0.age]", "IN", [18, 19]]]', ["Individual1.0.age" => 20], FALSE);
  }

}
