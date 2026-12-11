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

namespace Civi\Core;

/**
 * The ClassScanner is a helper for finding/loading classes based on their tagged interfaces.
 *
 * The implementation of scanning+caching are generally built on these assumptions:
 *
 * - Scanning the filesystem is expensive. One scan should serve many consumers.
 * - Consumers want to know about specific interfaces (`get(['interface' => 'CRM_Foo_BarInterface'])`.
 *
 * We reconcile these goals by performing a single scan and then storing an index.
 * (Indexes are stored per-interface and per-runtime. So `$cache->get(static::indexKey('CRM_Foo_BarInterface'))`
 * is a list of matching classes.)
 */
class ClassScanner {

  /**
   * We cache information about classes that support each interface or attribute. Which ones should we track?
   *
   * Matches:
   * - CiviCRM interfaces/attributes (`CRM_*` and `Civi\*`, including `CiviEventListener`).
   * - Symfony `EventSubscriberInterface` (used by some BAO classes without `HookInterface`).
   */
  const CIVI_INTERFACE_REGEX = ';^(CRM_|Civi\\\|Symfony\\\Component\\\EventDispatcher\\\EventSubscriberInterface$);';

  /**
   * We load PHP files to find classes. Which files should we load?
   */
  const CIVI_CLASS_FILE_REGEX = '/^([A-Z][A-Za-z0-9]*)\.php$/';

  const TTL = 3 * 24 * 60 * 60;

  /**
   * @var array
   */
  private static $caches;

  /**
   * Get a list of classes which match the $criteria.
   *
   * @param array $criteria
   *   Ex: ['interface' => 'Civi\Core\HookInterface']
   *   Ex: ['attribute' => 'Symfony\Component\EventDispatcher\Attribute\AsEventListener']
   * @return string[]
   *   List of matching classes.
   */
  public static function get(array $criteria): array {
    $target = $criteria['interface'] ?? $criteria['attribute'] ?? NULL;
    if (!$target) {
      throw new \RuntimeException("Malformed request: ClassScanner::get() must specify an interface or attribute filter");
    }

    $cache = static::cache('index');
    $targetId = static::indexKey($target);

    $knownInterfaces = $cache->get(static::indexKey('knownInterfaces'));
    if ($knownInterfaces === NULL) {
      $knownInterfaces = static::buildIndex($cache);
      $cache->set(static::indexKey('knownInterfaces'), $knownInterfaces, static::TTL);
    }
    if (!in_array($target, $knownInterfaces)) {
      return [];
    }

    $classes = $cache->get($targetId);
    if ($classes === NULL) {
      // Some cache backends don't guarantee the completeness of the set.
      //I suppose this one got purged early. We'll need to rebuild the whole set.
      $knownInterfaces = static::buildIndex($cache);
      $cache->set(static::indexKey('knownInterfaces'), $knownInterfaces, static::TTL);
      $classes = $cache->get($targetId);
    }

    return static::filterLiveClasses($classes ?: [], $criteria);
  }

  /**
   * The index-cache is similar to the extension-cache, except in the prefetch policy.
   * (We need the full list of extensions on every page-load, but we don't need the full list
   * of interfaces on every page-load.)
   *
   * One cache serves all runtimes (CLI, each vhost), so that a flush in any of them
   * clears every runtime's index. Runtimes still keep separate entries (indexKey()).
   *
   * @return \CRM_Utils_Cache_Interface
   */
  private static function createIndexCache(): \CRM_Utils_Cache_Interface {
    return \CRM_Utils_Cache::create([
      'name' => 'classes',
      'scope' => 'version',
      'type' => ['*memory*', 'SqlGroup', 'ArrayCache'],
      'withArray' => 'fast',
    ]);
  }

  /**
   * Key of an entry in the 'index' cache. Each runtime (CLI, each vhost) may see a different
   * set of classes, so it keeps its own entries.
   *
   * @param string $name
   * @return string
   */
  private static function indexKey(string $name): string {
    return md5(\CRM_Core_Config_Runtime::getId() . '/' . $name);
  }

  /**
   * Fill the 'index' cache with information about all available interfaces.
   *
   * Every extant interface will be stored as a separate cache-item.
   *
   * Example:
   *   assert $cache->get(static::indexKey(HookInterface::class)) == ['CRM_Foo_Bar', 'Civi\Whiz\Bang']
   *   assert $cache->get(static::indexKey(UserJob::class)) == ['CRM_Foo_Job1', 'Civi\Whiz\Job2']
   *
   * @return string[]
   *   List of PHP interfaces that were detected.
   *   Ex: ['\Civi\Core\HookInterface', '\Civi\UserJob\UserJobInterface']
   */
  private static function buildIndex(\CRM_Utils_Cache_Interface $cache): array {
    $allClasses = static::scanClasses();
    $byInterface = [];
    foreach ($allClasses as $class) {
      foreach (static::getRelevantInterfaces($class) as $interface) {
        $byInterface[$interface][] = $class;
      }
    }

    // No flush here: it would drop the other runtimes' indexes. Entries for interfaces
    // that no longer exist stay unreachable, because 'knownInterfaces' omits them.
    foreach ($byInterface as $interface => $classes) {
      $cache->set(static::indexKey($interface), $classes, static::TTL);
    }

    return array_keys($byInterface);
  }

  /**
   * Build a list of Civi-related classes (including core and extensions).
   *
   * @return array
   *   Ex: ['CRM_Foo_Bar', 'Civi\Whiz\Bang']
   */
  private static function scanClasses(): array {
    $classes = static::scanCoreClasses();
    \CRM_Utils_Hook::scanClasses($classes);
    return $classes;
  }

  /**
   * Build a list of Civi-related classes (core-only).
   *
   * @return array
   *   Ex: ['CRM_Foo_Bar', 'Civi\Whiz\Bang']
   */
  private static function scanCoreClasses(): array {
    $cache = static::cache('structure');
    $cacheKey = 'ClassScanner_core';
    $classes = $cache->get($cacheKey);
    if ($classes !== NULL) {
      return $classes;
    }

    $civicrmRoot = \Civi::paths()->getPath('[civicrm.root]/');

    // Scan all core classes that might implement an interface we're looking for.
    // Excludes internal and legacy classes, upgraders, pages & other classes that don't need to be scanned.
    $classes = [];
    static::scanFolders($classes, $civicrmRoot, 'Civi/Test/ExampleData', '\\');

    // We skip scanning for some files+folders from core, for a few reasons:
    // (1) Save time. Many older classes in `CRM_*` (esp `Page`, `Controller`, `DAO`) have lifecycles which don't need scanning.
    // (2) Avoid dead classes. In a couple cases (`Cxn`, `Dedupe_BAO`), it mitigates Joomla upgrade issue dev/core#5787.
    static::scanFolders($classes, $civicrmRoot, 'CRM', '_', ';(Upgrade|Utils|Exception|_DAO|_Page|_Form|_Controller|_StateMachine|_Selector|_CodeGen|_Cxn|_QuickForm|CRM_Dedupe_BAO_QueryBuilder);');
    static::scanFolders($classes, $civicrmRoot, 'Civi', '\\', ';\\\(Security|Test)\\\;');

    if (CIVICRM_UF === 'UnitTests') {
      static::scanFolders($classes, $civicrmRoot . 'tests/phpunit', 'Civi/Api4', '\\');
    }

    $cache->set($cacheKey, $classes, static::TTL);
    return $classes;
  }

  private static function filterLiveClasses(array $classes, array $criteria): array {
    return array_filter($classes, function($class) use ($criteria) {
      if (!class_exists($class)) {
        return FALSE;
      }
      $reflClass = new \ReflectionClass($class);
      return !$reflClass->isAbstract()
        && (!isset($criteria['interface']) || $reflClass->implementsInterface($criteria['interface']))
        && (!isset($criteria['attribute']) || static::findAttributes($reflClass, $criteria['attribute']))
        // Skip class aliases
        && $reflClass->getName() === $class;
    });
  }

  /**
   * Does `$class` have any interfaces or attributes that we care about?
   *
   * @param string $class
   *   Concrete class that we are examining.
   *   Ex: 'Civi\Myextension\Foo'
   * @return array
   *   List of implemented interfaces and attributes that we care about.
   *   Ex: ['Civi\Core\HookInterface', 'Civi\Core\Service\AutoServiceInterface']
   * @throws \ReflectionException
   */
  private static function getRelevantInterfaces(string $class): array {
    $reflClass = new \ReflectionClass($class);
    if ($reflClass->getName() !== $class) {
      // Skip class aliases
      return [];
    }
    $attributeNames = array_map(fn($found) => $found[0]->getName(), static::findAttributes($reflClass));
    return preg_grep(static::CIVI_INTERFACE_REGEX, array_unique(array_merge($reflClass->getInterfaceNames(), $attributeNames)));
  }

  /**
   * Find attributes declared on any public methods of a class.
   *
   * @param \ReflectionClass $class
   * @param string|null $name
   *   Only return attributes of this type (or its subclasses). NULL returns all attributes.
   * @return array
   *   List of [\ReflectionAttribute $attribute, \ReflectionMethod $method].
   * @internal
   */
  public static function findAttributes(\ReflectionClass $class, ?string $name = NULL): array {
    $found = [];
    $parentClass = $class->getParentClass();
    foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
      $declaringClass = $method->getDeclaringClass();
      if ($declaringClass->getName() !== $class->getName() && (!$parentClass || !$parentClass->isAbstract() || !$declaringClass->isAbstract())) {
        continue;
      }
      foreach ($method->getAttributes($name, $name ? \ReflectionAttribute::IS_INSTANCEOF : 0) as $attribute) {
        $found[] = [$attribute, $method];
      }
    }
    return $found;
  }

  /**
   * Search some $classRoot folder for a list of classes.
   *
   * Return any classes that implement a Civi-related interface, such as ExampleDataInterface
   * or HookInterface. (Specifically, interfaces matching CIVI_INTERFACE_REGEX.)
   *
   * @internal
   *   Currently reserved for use within civicrm-core. Signature may change.
   * @param string[] $classes
   *   Alterable list of extant classes.
   *   `scanFolders()` will add new classes to this list.
   * @param string $classRoot
   *   The base folder in which to search.
   *   Ex: The $civicrm_root or some extension's basedir.
   * @param string $classDir
   *   Folder to search (within the $classRoot).
   *   May use wildcards.
   *   Ex: "CRM" or "Civi"
   * @param string $classDelim
   *   Namespace separator, eg "_" (PEAR namespacing) or "\" (PHP namespacing).
   * @param string|null $excludeRegex
   *   A regular expression describing class-files that should be excluded.
   *   For example, if you have two versions of a class that are loaded in mutually-incompatible environments,
   *   then you may need to skip scanning.
   */
  public static function scanFolders(array &$classes, string $classRoot, string $classDir, string $classDelim, ?string $excludeRegex = NULL): void {
    $classRoot = \CRM_Utils_File::addTrailingSlash($classRoot, '/');

    $baseDirs = (array) glob($classRoot . $classDir);
    foreach ($baseDirs as $baseDir) {
      foreach (\CRM_Utils_File::findFiles($baseDir, '*.php') as $absFile) {
        if (!preg_match(static::CIVI_CLASS_FILE_REGEX, basename($absFile))) {
          continue;
        }
        $absFile = str_replace(DIRECTORY_SEPARATOR, '/', $absFile);
        $relFile = \CRM_Utils_File::relativize($absFile, $classRoot);
        $class = str_replace('/', $classDelim, substr($relFile, 0, -4));
        if ($excludeRegex !== NULL && preg_match($excludeRegex, $class)) {
          continue;
        }
        if (class_exists($class)) {
          $interfaces = static::getRelevantInterfaces($class);
          if ($interfaces) {
            $classes[] = $class;
          }
        }
        elseif (!interface_exists($class) && !trait_exists($class)) {
          // If you get this error, then perhaps (a) you need to fix the name of file/class/namespace or (b) you should disable class-scanning.
          // throw new \RuntimeException("Scanned file {$relFile} for class {$class}, but it was not found.");
          // We can't throw an exception since it breaks some test environments. We can't log because this happens too early and it leads to an infinite loop. error_log() works but is debatable if anyone will look there.
        }
      }
    }
  }

  /**
   * Lookup a cache-service used by ClassScanner.
   *
   * There are a couple of cache services (eg "index" and "structure") with different lifecycles.
   *
   * @param string $name
   *   - The 'index' cache describes the list of live classes that match an interface. It persists for the
   *     duration of the system-configuration (eg cleared by system-flush or enable/disable extension).
   *   - The 'structure' cache describes the class-structure within each extension. It persists for the
   *     duration of the current page-view and is essentially write-once. This minimizes extra scans during testing.
   *     (It could almost use Civi::$statics, except we want it to survive throughout testing.)
   *   - Note: Typical runtime usage should only hit the 'index' cache. The 'structure' cache should only
   *     be relevant following a system-flush.
   * @return \CRM_Utils_Cache_Interface
   * @internal
   */
  public static function cache(string $name): \CRM_Utils_Cache_Interface {
    // The class-scanner runs early (before the container is available), so we need to manage our own caches.

    if (!isset(static::$caches[$name])) {
      switch ($name) {
        case 'index':
          global $_DB_DATAOBJECT;
          if (empty($_DB_DATAOBJECT['CONFIG'])) {
            // Atypical example: You have a PHPUnit test with a @dataProvider that relies on ClassScanner. It runs before boot.
            return new \CRM_Utils_Cache_ArrayCache([]);
          }

          // Only static cache during installation, upgrades, and for tests.
          if (defined('CIVICRM_TEST') || CIVICRM_UF === 'UnitTests' || defined('CIVI_SETUP') || \CRM_Core_Config::isUpgradeMode()) {
            static::$caches[$name] = new \CRM_Utils_Cache_ArrayCache([]);
            break;
          }

          static::$caches[$name] = static::createIndexCache();
          break;

        case 'structure':
          static::$caches[$name] = new \CRM_Utils_Cache_ArrayCache([]);
          break;

      }
    }

    return static::$caches[$name];
  }

}
