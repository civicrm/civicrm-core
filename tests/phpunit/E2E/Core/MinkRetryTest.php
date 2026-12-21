<?php

namespace E2E\Core;

use Civi\Test\MinkBase;
use PHPUnit\Framework\TestResult;

/**
 * Browser tests run again when they fail.
 *
 * @group e2e
 */
class MinkRetryTest extends \CiviEndToEndTestCase {

  public function testFlakyTestPassesOnThirdAttempt(): void {
    [$test, $result] = $this->runBrowserTest(fn(int $attempt) => $this->assertSame(3, $attempt, 'flaky'));

    $this->assertTrue($result->wasSuccessful());
    $this->assertSame(['setUp', 'test', 'tearDown', 'setUp', 'test', 'tearDown', 'setUp', 'test', 'tearDown'], $test->calls);
    $this->assertStringContainsString('Attempt 1 of 3 failed: ', $test->getActualOutput());
    $this->assertStringContainsString('Attempt 2 of 3 failed: ', $test->getActualOutput());
    $this->assertSame(2, substr_count($test->getActualOutput(), '--- Browser diagnostics ---'));
  }

  public function testBrokenTestFailsAfterThreeAttempts(): void {
    [$test, $result] = $this->runBrowserTest(fn(int $attempt) => $this->fail("broken in attempt $attempt"));

    $this->assertSame(1, $result->failureCount());
    $this->assertSame('broken in attempt 3', $result->failures()[0]->thrownException()->getMessage());
    $this->assertSame(['setUp', 'test', 'tearDown', 'setUp', 'test', 'tearDown', 'setUp', 'test', 'tearDown'], $test->calls);
    $this->assertSame(3, substr_count($test->getActualOutput(), '--- Browser diagnostics ---'));
  }

  public function testPassingTestRunsOnce(): void {
    [$test, $result] = $this->runBrowserTest(fn() => $this->assertTrue(TRUE));

    $this->assertTrue($result->wasSuccessful());
    $this->assertSame(['setUp', 'test', 'tearDown'], $test->calls);
    $this->assertSame('', $test->getActualOutput());
  }

  public function testSkippedTestRunsOnce(): void {
    [$test, $result] = $this->runBrowserTest(fn() => $this->markTestSkipped('not here'));

    $this->assertSame(1, $result->skippedCount());
    $this->assertSame(['setUp', 'test', 'tearDown'], $test->calls);
  }

  /**
   * Runs a browser test with the given body, which receives the number of the attempt.
   */
  private function runBrowserTest(\Closure $body): array {
    $test = new class('testBody') extends MinkBase {

      public array $calls = [];

      public ?\Closure $body = NULL;

      protected function setUp(): void {
        $this->calls[] = 'setUp';
        parent::setUp();
      }

      protected function tearDown(): void {
        $this->calls[] = 'tearDown';
        parent::tearDown();
      }

      public function testBody(): void {
        $this->calls[] = 'test';
        ($this->body)(count(array_keys($this->calls, 'test')));
      }

    };
    $test->body = $body;
    $result = new TestResult();
    $test->run($result);
    return [$test, $result];
  }

}
