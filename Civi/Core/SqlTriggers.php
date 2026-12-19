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
 * Class SqlTriggers
 * @package Civi\Core
 * @service sql_triggers
 *
 * This class manages creation and destruction of SQL triggers.
 */
class SqlTriggers extends \Civi\Core\Service\AutoService {

  /**
   * The name of the output file.
   *
   * @var string|null
   */
  private $file;

  /**
   * Queries written to file when the class is destructed.
   *
   * @var array
   */
  private $enqueuedQueries = [];

  /**
   * Build a list of triggers via hook and reconcile them with the database.
   *
   * @param string|null $tableName
   *   The specific table requiring a rebuild; or NULL to rebuild all tables.
   * @param bool $force
   *   Whether to bypass the static column cache when computing logging triggers.
   *
   * @see CRM-9716
   */
  public function rebuild($tableName = NULL, $force = FALSE) {
    $info = [];

    $logging = new \CRM_Logging_Schema();
    $logging->triggerInfo($info, $tableName, $force);

    \CRM_Core_I18n_Schema::triggerInfo($info, $tableName);
    \CRM_Contact_BAO_Contact::triggerInfo($info, $tableName);

    \CRM_Utils_Hook::triggerInfo($info, $tableName);

    if (\Civi::settings()->get('logging_no_trigger_permission')) {
      // Without TRIGGER privilege we cannot inspect existing triggers; emit the
      // full drop + create script for offline execution.
      $logging->dropTriggers($tableName);
      $this->createTriggers($info, $tableName);
    }
    else {
      $this->reconcileTriggers($info, $tableName, $logging);
    }
    $this->writeEnqueuedQueriesToFile();
  }

  /**
   * @param array $info
   *   per hook_civicrm_triggerInfo.
   * @param string|null $onlyTableName
   *   the specific table requiring a rebuild; or NULL to rebuild all tables.
   */
  public function createTriggers($info, $onlyTableName = NULL) {
    foreach ($this->buildTriggers($info, $onlyTableName) as $trigger) {
      $this->enqueueQuery("DROP TRIGGER IF EXISTS {$trigger['name']}");
      $this->enqueueQuery($trigger['sql']);
    }
  }

  /**
   * Reconcile database triggers against desired trigger definitions.
   *
   * Drops managed triggers that are no longer desired, creates missing triggers,
   * and drops and recreates only triggers whose definition, definer, or database
   * collation has changed.
   *
   * @param array $info
   *   Per hook_civicrm_triggerInfo.
   * @param string|null $onlyTableName
   *   The specific table requiring a rebuild; or NULL to rebuild all tables.
   * @param \CRM_Logging_Schema $logging
   *   Logging schema instance used to identify managed tables.
   */
  protected function reconcileTriggers($info, $onlyTableName, \CRM_Logging_Schema $logging): void {
    $onlyTableName = ($onlyTableName !== NULL && $onlyTableName !== '') ? $onlyTableName : NULL;
    $desired = $this->buildTriggers($info, $onlyTableName);
    $existing = $this->getExistingTriggers();
    $managedNames = $this->getManagedTriggerNames($onlyTableName, $logging);

    // Drop existing managed triggers that are no longer desired.
    foreach ($existing as $key => $current) {
      if (isset($desired[$key])) {
        continue;
      }
      $isManaged = isset($managedNames[$key])
        || ($onlyTableName === NULL && str_starts_with(strtolower($current['table']), 'civicrm_'));
      if ($isManaged) {
        $this->enqueueQuery("DROP TRIGGER IF EXISTS {$current['name']}");
      }
    }

    // Create missing triggers and replace only triggers that changed.
    foreach ($desired as $key => $trigger) {
      if (isset($existing[$key])) {
        if ($this->triggerMatches($existing[$key], $trigger)) {
          continue;
        }
        $this->enqueueQuery("DROP TRIGGER IF EXISTS {$existing[$key]['name']}");
      }
      $this->enqueueQuery($trigger['sql']);
    }
  }

  /**
   * Build normalized desired trigger definitions from hook_civicrm_triggerInfo data.
   *
   * @param array $info
   *   Per hook_civicrm_triggerInfo.
   * @param string|null $onlyTableName
   *   The specific table requiring a rebuild; or NULL to rebuild all tables.
   *
   * @return array<string, array{name: string, table: string, when: string, event: string, statement: string, sql: string}>
   *   Desired triggers keyed by lowercase trigger name.
   */
  protected function buildTriggers($info, $onlyTableName = NULL): array {
    // Validate info array, should probably raise errors?
    if (is_array($info) == FALSE) {
      return [];
    }

    $triggers = [];
    // without the "AS" sometimes the DAO field is TABLE_NAME, and then fetchmap fails because $dao->table_name doesn't exist because php is case-sensitive
    $query = "SELECT table_name AS table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'";
    $existingTables = \CRM_Core_DAO::executeQuery($query)->fetchMap('table_name', 'table_name');

    // now enumerate the tables and the events and collect the same set in a different format
    foreach ($info as $value) {

      // clean the incoming data, skip malformed entries
      // TODO: malformed entries should raise errors or get logged.
      if (isset($value['table']) == FALSE ||
        isset($value['event']) == FALSE ||
        isset($value['when']) == FALSE ||
        isset($value['sql']) == FALSE
      ) {
        \CRM_Core_Error::deprecatedWarning('malformed triggers are deprecated');
        continue;
      }

      if (is_string($value['table']) == TRUE) {
        $tables = [$value['table']];
      }
      else {
        $tables = $value['table'];
      }

      foreach ($tables as $table) {
        if (empty($existingTables[$table])) {
          \Civi::log()->warning('trigger on non-existent table ' . $table);
          continue 2;
        }
      }

      if (is_string($value['event']) == TRUE) {
        $events = [strtolower($value['event'])];
      }
      else {
        $events = array_map('strtolower', $value['event']);
      }

      $whenName = strtolower($value['when']);

      foreach ($tables as $tableName) {
        if (!isset($triggers[$tableName])) {
          $triggers[$tableName] = [];
        }

        foreach ($events as $eventName) {
          $template_params = ['{tableName}', '{eventName}'];
          $template_values = [$tableName, $eventName];

          $sql = str_replace($template_params,
            $template_values,
            $value['sql']
          );
          // @todo See https://github.com/civicrm/civicrm-core/pull/23926#discussion_r912298758. It's not clear 'variables' is used anywhere, and isn't documented or unit tested.
          $variables = str_replace($template_params,
            $template_values,
            $value['variables'] ?? ''
          );

          if (!isset($triggers[$tableName][$eventName])) {
            $triggers[$tableName][$eventName] = [];
          }

          if (!isset($triggers[$tableName][$eventName][$whenName])) {
            // We're leaving out cursors, conditions, and handlers for now
            // they are kind of dangerous in this context anyway
            // better off putting them in stored procedures
            $triggers[$tableName][$eventName][$whenName] = [
              'variables' => [],
              'sql' => [],
            ];
          }

          if ($variables) {
            $triggers[$tableName][$eventName][$whenName]['variables'][] = $variables;
          }

          $triggers[$tableName][$eventName][$whenName]['sql'][] = $sql;
        }
      }
    }

    // Sort tables alphabetically in order to output in a consistent order
    // for sites that like to diff this output over time
    // (ie. with the logging_no_trigger_permission setting in place).
    ksort($triggers);
    $result = [];
    foreach ($triggers as $tableName => $tables) {
      if ($onlyTableName != NULL && $onlyTableName != $tableName) {
        continue;
      }
      foreach ($tables as $eventName => $events) {
        foreach ($events as $whenName => $parts) {
          $validName = \CRM_Core_DAO::shortenSQLName($tableName, 48, TRUE);
          $triggerName = "{$validName}_{$whenName}_{$eventName}";
          $body = implode("\n", $parts['variables']) . "\n" . implode("\n", $parts['sql']);
          $body = trim($body);
          $statement = "BEGIN\n$body\nEND";
          $result[strtolower($triggerName)] = [
            'name' => $triggerName,
            'table' => $tableName,
            'when' => $whenName,
            'event' => $eventName,
            'statement' => $statement,
            'sql' => "CREATE TRIGGER $triggerName $whenName $eventName ON $tableName FOR EACH ROW $statement",
          ];
        }
      }
    }
    return $result;
  }

  /**
   * Fetch existing triggers in the current database from information_schema.TRIGGERS.
   *
   * @return array<string, array{name: string, table: string, when: string, event: string, statement: string, definer: string, database_collation: string, current_db_user: string, current_db_collation: string}>
   *   Existing triggers keyed by lowercase trigger name.
   */
  protected function getExistingTriggers(): array {
    $query = "
      SELECT
        TRIGGER_NAME AS trigger_name,
        EVENT_OBJECT_TABLE AS table_name,
        ACTION_TIMING AS action_timing,
        EVENT_MANIPULATION AS event_manipulation,
        ACTION_STATEMENT AS action_statement,
        DEFINER AS definer,
        DATABASE_COLLATION AS database_collation,
        CURRENT_USER() AS current_db_user,
        @@collation_database AS current_db_collation
      FROM information_schema.TRIGGERS
      WHERE TRIGGER_SCHEMA = DATABASE()
    ";
    $dao = \CRM_Core_DAO::executeQuery($query, [], TRUE, NULL, FALSE, FALSE);
    $existing = [];
    while ($dao->fetch()) {
      $existing[strtolower($dao->trigger_name)] = [
        'name' => $dao->trigger_name,
        'table' => $dao->table_name,
        'when' => $dao->action_timing,
        'event' => $dao->event_manipulation,
        'statement' => $dao->action_statement,
        'definer' => $dao->definer,
        'database_collation' => $dao->database_collation,
        'current_db_user' => $dao->current_db_user,
        'current_db_collation' => $dao->current_db_collation,
      ];
    }
    return $existing;
  }

  /**
   * Compute the set of standard CiviCRM trigger names managed for the given scope.
   *
   * @param string|null $tableName
   *   Specific table being rebuilt, or NULL for all loggable tables.
   * @param \CRM_Logging_Schema $logging
   *   Logging schema instance.
   *
   * @return array<string, bool>
   *   Map of lowercase trigger name => TRUE.
   */
  protected function getManagedTriggerNames(?string $tableName, \CRM_Logging_Schema $logging): array {
    $tableNames = $tableName !== NULL ? [$tableName] : array_keys($logging->getLogTableSpec());
    $managed = [];
    foreach ($tableNames as $table) {
      $validName = \CRM_Core_DAO::shortenSQLName($table, 48, TRUE);
      foreach (['before', 'after'] as $when) {
        foreach (['insert', 'update', 'delete'] as $event) {
          $managed[strtolower("{$validName}_{$when}_{$event}")] = TRUE;
        }
      }
    }
    return $managed;
  }

  /**
   * Check whether an existing database trigger matches the desired definition.
   *
   * @param array $existing
   *   Row from getExistingTriggers().
   * @param array $desired
   *   Entry from buildTriggers().
   *
   * @return bool
   */
  protected function triggerMatches(array $existing, array $desired): bool {
    return $existing['table'] === $desired['table']
      && strcasecmp($existing['when'], $desired['when']) === 0
      && strcasecmp($existing['event'], $desired['event']) === 0
      && $existing['statement'] === $desired['statement']
      && $existing['definer'] === $existing['current_db_user']
      && strcasecmp($existing['database_collation'], $existing['current_db_collation']) === 0;
  }

  /**
   * Wrapper function to drop triggers.
   *
   * @param string $tableName
   *   the specific table requiring a rebuild; or NULL to rebuild all tables.
   */
  public function dropTriggers($tableName = NULL) {
    $info = [];

    $logging = new \CRM_Logging_Schema();
    $logging->triggerInfo($info, $tableName);

    // drop all existing triggers on all tables
    $logging->dropTriggers($tableName);
  }

  /**
   * Enqueue a query which alters triggers.
   *
   * As this requires a high permission level we funnel the queries through here to
   * facilitate them being taken 'offline'.
   *
   * @param string $triggerSQL
   *   The sql to run to create or drop the triggers.
   * @param array $params
   *   Optional parameters to interpolate into the string.
   */
  public function enqueueQuery($triggerSQL, $params = []) {
    if (\Civi::settings()->get('logging_no_trigger_permission')) {

      if (!file_exists($this->getFile())) {
        // Ugh. Need to let user know somehow. This is the first change.
        \CRM_Core_Session::setStatus(ts('The mysql commands you need to run are stored in %1', [
          1 => htmlentities($this->getFile()),
        ]),
          '',
          'alert',
          ['expires' => 0],
          purify: FALSE
        );
      }
      $query = \CRM_Core_DAO::composeQuery($triggerSQL, $params);
      $this->enqueuedQueries[$query] = $query;
    }
    else {
      \CRM_Core_DAO::executeQuery($triggerSQL, $params, TRUE, NULL, FALSE, FALSE);
    }
  }

  /**
   * @return NULL|string
   */
  public function getFile() {
    if ($this->file === NULL) {
      $prefix = 'trigger' . \CRM_Utils_Request::id();
      $config = \CRM_Core_Config::singleton();
      $this->file = "{$config->configAndLogDir}CiviCRM." . $prefix . md5($config->dsn) . '.sql';
    }
    return $this->file;
  }

  /**
   * Write queries to file when the class is destructed.
   *
   * Note this is already written out for a full rebuild but it is
   * possible (at least in terms of what is public) to call drop & create
   * separately so this ensures they are output.
   */
  public function __destruct() {
    $this->writeEnqueuedQueriesToFile();
  }

  /**
   * Write queries queued for write-to-file.
   */
  protected function writeEnqueuedQueriesToFile(): void {
    if (!empty($this->enqueuedQueries) && $this->getFile()) {
      $buf = "DELIMITER //\n";
      foreach ($this->enqueuedQueries as $query) {
        if (str_starts_with($query, 'CREATE TRIGGER')) {
          // The create triggers are long so put spaces between them. For the drops
          // condensed is more readable.
          $buf .= "\n";
        }
        $buf .= $query . " //\n";
      }
      $buf .= "DELIMITER ;\n";
      file_put_contents($this->getFile(), $buf, FILE_APPEND);
      $this->enqueuedQueries = [];
    }
  }

}
