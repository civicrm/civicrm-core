'use strict';

/**
 * test evaluation of different kinds of expressions
 *
 * note: client and serverside should match, this should be
 * exactly synced with the serverside test
 * @see Civi\Expression\ExpressionsTest
 */
describe('CRM.expression', function() {

  const expectExpressionAnswer = (expression, tokenValues, answer) => expect(CRM.expression.parse(expression).evaluate(tokenValues)).toBe(answer);

  it('evaluates simple tokens', async function() {

    expectExpressionAnswer('[Individual1.0.first_name]', {"Individual1.0.first_name": "James"}, "James");

    expectExpressionAnswer('[Individual1.0.age]', {"Individual1.0.age": 20}, 20);

  });

  it('evaluates Symfony Expression Language', async function() {

    expectExpressionAnswer('[: 2 + 2 :]', {}, 4);
    expectExpressionAnswer('[: v["Individual1.0.age"] + 2 :]', {"Individual1.0.age": 18}, 20);
    expectExpressionAnswer('[: v["Individual1.0.age"] + 2 :]', {"Individual1.0.age": "18"}, 20);
    expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) :]', {"Individual1.0.first_name": "James"}, "james");
    expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) === "james" :]', {"Individual1.0.first_name": "James"}, true);
    expectExpressionAnswer('[: strtolower(v["Individual1.0.first_name"]) !== "james" :]', {"Individual1.0.first_name": "James"}, false);
  });

  it('evaluates field value comparisons used for Afform conditionals', async function() {

    expectExpressionAnswer('[["[Individual1.0.first_name]", "=", "James"]]', {"Individual1.0.first_name": "James"}, true);
    expectExpressionAnswer('[["[Individual1.0.first_name]", "=", "James"]]', {"Individual1.0.first_name": "Jim"}, false);
    expectExpressionAnswer('[["[Individual1.0.first_name]", "LIKE", "Jam%"]]', {"Individual1.0.first_name": "James"}, true);
    expectExpressionAnswer('[["[Individual1.0.first_name]", "LIKE", "Jam%"]]', {"Individual1.0.first_name": "Jim"}, false);
    expectExpressionAnswer('[["[Individual1.0.age]", ">", "18"]]', {"Individual1.0.age": 19}, true);
    expectExpressionAnswer('[["[Individual1.0.age]", ">", "18"]]', {"Individual1.0.age": 17}, false);

    expectExpressionAnswer('[["[Individual1.0.first_name]", "IN", ["Jim", "John"]]]', {"Individual1.0.first_name": "Jim"}, true);
    expectExpressionAnswer('[["[Individual1.0.first_name]", "IN", ["Jim", "John"]]]', {"Individual1.0.first_name": "Jake"}, false);
    expectExpressionAnswer('[["[Individual1.0.age]", "IN", [18, 19]]]', {"Individual1.0.age": 18}, true);
    expectExpressionAnswer('[["[Individual1.0.age]", "IN", [18, 19]]]', {"Individual1.0.age": 20}, false);

  });

});
