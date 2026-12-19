<?php

/**
 * Redis key layout and flushing, as needed for a Redis user limited by an ACL key pattern
 * (e.g. `ACL SETUSER civi on >secret ~acme:* ...`).
 *
 * @group headless
 */
class CRM_Utils_Cache_RedisKeyPrefixTest extends CiviUnitTestCase {

  private const FAKE_REDIS_CONNECTION = 'connect:fake-redis.invalid:6379';

  private const SETTINGS = ['host' => 'fake-redis.invalid', 'port' => 6379, 'prefix' => 'acme:'];

  public function tearDown(): void {
    unset(Civi::$statics['CRM_Utils_Cache_Redis'][self::FAKE_REDIS_CONNECTION]);
    parent::tearDown();
  }

  public function testCacheKeysStartWithConfiguredPrefix(): void {
    $redis = $this->fakeRedis();

    $cache = new CRM_Utils_Cache_Redis(self::SETTINGS);
    $cache->set('foo', 'bar');

    $expected = defined('CIVICRM_DEPLOY_ID') ? 'acme:_' . CIVICRM_DEPLOY_ID . 'foo' : 'acme:foo';
    $this->assertSame([$expected], array_keys($redis->setex));
  }

  public function testPrevNextKeysStartWithConfiguredPrefix(): void {
    $redis = $this->fakeRedis(['acme:/prevnext/x']);

    (new CRM_Core_PrevNextCache_Redis(self::SETTINGS))->deleteItem();

    $this->assertSame(['acme:/prevnext/*'], $redis->keys);
    $this->assertSame([[['acme:/prevnext/x']]], $redis->del);
  }

  public function testFlushDeletesMatchingKeys(): void {
    $redis = $this->fakeRedis(['acme:a', 'acme:b']);

    $cache = new CRM_Utils_Cache_Redis(self::SETTINGS);
    $this->assertTrue($cache->flush());

    $prefix = defined('CIVICRM_DEPLOY_ID') ? 'acme:_' . CIVICRM_DEPLOY_ID : 'acme:';
    $this->assertSame([$prefix . '*'], $redis->keys);
    $this->assertSame([[['acme:a', 'acme:b']]], $redis->del);
  }

  /**
   * With an ACL key pattern, `del()` with no keys fails, so it must not be called.
   */
  public function testFlushWithNoMatchingKeysDoesNotCallDel(): void {
    foreach ([[], FALSE] as $found) {
      $redis = $this->fakeRedis($found);

      $this->assertTrue((new CRM_Utils_Cache_Redis(self::SETTINGS))->flush());
      (new CRM_Core_PrevNextCache_Redis(self::SETTINGS))->deleteItem();

      $this->assertCount(2, $redis->keys);
      $this->assertSame([], $redis->del, 'keys() returned ' . var_export($found, TRUE));
    }
  }

  /**
   * Registers a fake connection that records keys(), del() and setex() calls.
   *
   * @param array|false $keys
   *   What keys() returns.
   */
  private function fakeRedis($keys = []): object {
    $redis = new class($keys) {
      public array $keys = [];
      public array $del = [];
      public array $setex = [];
      private $found;

      public function __construct($found) {
        $this->found = $found;
      }

      public function keys($pattern) {
        $this->keys[] = $pattern;
        return $this->found;
      }

      public function del(...$keys) {
        $this->del[] = $keys;
        return count($keys);
      }

      public function setex($key, $ttl, $value): bool {
        $this->setex[$key] = $ttl;
        return TRUE;
      }

    };
    Civi::$statics['CRM_Utils_Cache_Redis'][self::FAKE_REDIS_CONNECTION] = $redis;
    return $redis;
  }

}
