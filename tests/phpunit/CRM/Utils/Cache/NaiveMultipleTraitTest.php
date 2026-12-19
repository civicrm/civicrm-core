<?php

/**
 * setMultiple() and deleteMultiple() report TRUE only if every key succeeded (PSR-16).
 *
 * @group headless
 */
class CRM_Utils_Cache_NaiveMultipleTraitTest extends CiviUnitTestCase {

  /**
   * @dataProvider getKeyOrders
   */
  public function testPartialFailureIsReported(array $keys): void {
    $cache = $this->createCacheRejecting('bad');

    $this->assertFalse($cache->setMultiple(array_fill_keys($keys, 'value')), 'setMultiple() should report the failed key.');
    $this->assertSame('value', $cache->get('good1'));
    $this->assertSame('value', $cache->get('good2'), 'Keys after a failed one should still be written.');

    $this->assertFalse($cache->deleteMultiple($keys), 'deleteMultiple() should report the failed key.');
    $this->assertFalse($cache->has('good1'));
    $this->assertFalse($cache->has('good2'), 'Keys after a failed one should still be deleted.');
  }

  public static function getKeyOrders(): array {
    return [
      'failure first' => [['bad', 'good1', 'good2']],
      'failure between' => [['good1', 'bad', 'good2']],
      'failure last' => [['good1', 'good2', 'bad']],
    ];
  }

  public function testCompleteSuccessIsReported(): void {
    $cache = $this->createCacheRejecting('bad');

    $this->assertTrue($cache->setMultiple(['good1' => 'a', 'good2' => 'b']));
    $this->assertTrue($cache->deleteMultiple(['good1', 'good2', 'missing']));
    $this->assertTrue($cache->setMultiple([]));
    $this->assertTrue($cache->deleteMultiple([]));
  }

  private function createCacheRejecting(string $rejectedKey): CRM_Utils_Cache_Interface {
    $cache = new class([]) extends CRM_Utils_Cache_ArrayCache {

      public string $rejectedKey;

      public function set($key, $value, $ttl = NULL) {
        return $key === $this->rejectedKey ? FALSE : parent::set($key, $value, $ttl);
      }

      public function delete($key) {
        return $key === $this->rejectedKey ? FALSE : parent::delete($key);
      }

    };
    $cache->rejectedKey = $rejectedKey;
    return $cache;
  }

}
