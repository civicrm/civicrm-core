<?php

namespace Civi\Core;

/**
 * Tests for trigger reconciliation in Civi\Core\SqlTriggers.
 *
 * @group headless
 */
class SqlTriggersTest extends \CiviUnitTestCase {

  /**
   * Clean up any modified settings, tables, or triggers after each test.
   */
  public function tearDown(): void {
    \Civi::settings()->set('logging_no_trigger_permission', FALSE);
    \CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS test_external_trigger_tbl', [], TRUE, NULL, FALSE, FALSE);
    \CRM_Core_DAO::executeQuery('DROP TRIGGER IF EXISTS civicrm_note_before_delete', [], TRUE, NULL, FALSE, FALSE);
    \CRM_Core_DAO::executeQuery('DROP TRIGGER IF EXISTS civicrm_relationship_before_delete', [], TRUE, NULL, FALSE, FALSE);
    \Civi::settings()->set('logging', FALSE);
    (new \CRM_Logging_Schema())->dropAllLogTables();
    parent::tearDown();
    // Ensure standard triggers are intact after tests that drop individual triggers.
    \Civi::service('sql_triggers')->rebuild();
  }

  /**
   * Rebuilding when triggers already match the database executes no trigger DDLs.
   */
  public function testRebuildSkipsUnchangedTriggers(): void {
    \Civi::settings()->set('logging', TRUE);

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild();
    $this->assertSame([], $spy->recordedQueries);

    // Passing $force = TRUE refreshes column metadata but still skips unchanged triggers.
    $spy->rebuild(NULL, TRUE);
    $this->assertSame([], $spy->recordedQueries);
  }

  /**
   * Rebuilding after a single trigger definition changes only drops and recreates that trigger.
   */
  public function testRebuildRecreatesOnlyChangedTrigger(): void {
    \Civi::service('sql_triggers')->rebuild();

    $this->hookClass->setHook('civicrm_triggerInfo', function (&$info, $tableName): void {
      if ($tableName === NULL || $tableName === 'civicrm_email') {
        $info[] = [
          'table' => ['civicrm_email'],
          'when' => 'AFTER',
          'event' => ['INSERT'],
          'sql' => 'SET @civi_test_trigger_marker = 1;',
        ];
      }
    });

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild();

    $this->assertCount(2, $spy->recordedQueries);
    $this->assertSame('DROP TRIGGER IF EXISTS civicrm_email_after_insert', $spy->recordedQueries[0]);
    $this->assertStringStartsWith('CREATE TRIGGER civicrm_email_after_insert after insert ON civicrm_email ', $spy->recordedQueries[1]);
    $this->assertStringContainsString('SET @civi_test_trigger_marker = 1;', $spy->recordedQueries[1]);

    // Verify the updated trigger is in the database.
    $statement = \CRM_Core_DAO::singleValueQuery(
      "SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'civicrm_email_after_insert'",
      [],
      FALSE,
      FALSE
    );
    $this->assertStringContainsString('SET @civi_test_trigger_marker = 1;', $statement);

    // A subsequent rebuild with the same hook is a no-op.
    $spy->recordedQueries = [];
    $spy->rebuild();
    $this->assertSame([], $spy->recordedQueries);
  }

  /**
   * Rebuilding creates a missing trigger directly without issuing a redundant DROP TRIGGER.
   */
  public function testRebuildCreatesMissingTriggerWithoutDropping(): void {
    \Civi::service('sql_triggers')->rebuild();
    \CRM_Core_DAO::executeQuery('DROP TRIGGER IF EXISTS civicrm_contact_before_insert', [], TRUE, NULL, FALSE, FALSE);
    $this->assertFalse($this->triggerExists('civicrm_contact_before_insert'));

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild();

    $this->assertCount(1, $spy->recordedQueries);
    $this->assertStringStartsWith('CREATE TRIGGER civicrm_contact_before_insert before insert ON civicrm_contact ', $spy->recordedQueries[0]);
    $this->assertTrue($this->triggerExists('civicrm_contact_before_insert'));
  }

  /**
   * Rebuilding drops managed triggers that are no longer desired without touching others.
   */
  public function testRebuildDropsStaleTrigger(): void {
    \Civi::service('sql_triggers')->rebuild();
    \CRM_Core_DAO::executeQuery(
      "CREATE TRIGGER civicrm_note_before_delete before delete ON civicrm_note FOR EACH ROW BEGIN\nSET @civi_stale_trigger = 1;\nEND",
      [],
      TRUE,
      NULL,
      FALSE,
      FALSE
    );
    $this->assertTrue($this->triggerExists('civicrm_note_before_delete'));

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild();

    $this->assertSame(['DROP TRIGGER IF EXISTS civicrm_note_before_delete'], $spy->recordedQueries);
    $this->assertFalse($this->triggerExists('civicrm_note_before_delete'));
  }

  /**
   * Rebuilding leaves triggers on non-CiviCRM tables untouched.
   */
  public function testRebuildPreservesNonCiviCRMTriggers(): void {
    \Civi::service('sql_triggers')->rebuild();
    \CRM_Core_DAO::executeQuery(
      'CREATE TABLE test_external_trigger_tbl (id INT PRIMARY KEY)',
      [],
      TRUE,
      NULL,
      FALSE,
      FALSE
    );
    \CRM_Core_DAO::executeQuery(
      "CREATE TRIGGER test_external_trigger_tbl_after_insert after insert ON test_external_trigger_tbl FOR EACH ROW BEGIN\nSET @external_trigger = 1;\nEND",
      [],
      TRUE,
      NULL,
      FALSE,
      FALSE
    );

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild();

    $this->assertSame([], $spy->recordedQueries);
    $this->assertTrue($this->triggerExists('test_external_trigger_tbl_after_insert'));
  }

  /**
   * Single-table rebuild reconciles only the requested table.
   */
  public function testRebuildSingleTableScope(): void {
    \Civi::service('sql_triggers')->rebuild();

    \CRM_Core_DAO::executeQuery('DROP TRIGGER IF EXISTS civicrm_relationship_after_insert', [], TRUE, NULL, FALSE, FALSE);
    \CRM_Core_DAO::executeQuery('DROP TRIGGER IF EXISTS civicrm_contact_before_insert', [], TRUE, NULL, FALSE, FALSE);
    \CRM_Core_DAO::executeQuery(
      "CREATE TRIGGER civicrm_relationship_before_delete before delete ON civicrm_relationship FOR EACH ROW BEGIN\nSET @civi_stale_relationship = 1;\nEND",
      [],
      TRUE,
      NULL,
      FALSE,
      FALSE
    );

    $spy = $this->createSpySqlTriggers();
    $spy->rebuild('civicrm_relationship');

    $this->assertCount(2, $spy->recordedQueries);
    $this->assertSame('DROP TRIGGER IF EXISTS civicrm_relationship_before_delete', $spy->recordedQueries[0]);
    $this->assertStringStartsWith('CREATE TRIGGER civicrm_relationship_after_insert after insert ON civicrm_relationship ', $spy->recordedQueries[1]);
    $this->assertTrue($this->triggerExists('civicrm_relationship_after_insert'));
    $this->assertTrue($this->triggerExists('civicrm_relationship_after_update'));
    $this->assertFalse($this->triggerExists('civicrm_relationship_before_delete'));
    $this->assertFalse($this->triggerExists('civicrm_contact_before_insert'));
  }

  /**
   * Trigger comparison detects changes in table, timing, event, body, definer, or database collation.
   */
  public function testTriggerMatches(): void {
    $spy = $this->createSpySqlTriggers();
    $existing = [
      'name' => 'civicrm_contact_before_insert',
      'table' => 'civicrm_contact',
      'when' => 'BEFORE',
      'event' => 'INSERT',
      'statement' => "BEGIN\nSET NEW.created_date = CURRENT_TIMESTAMP;\nEND",
      'definer' => 'civi@%',
      'database_collation' => 'utf8mb4_unicode_ci',
      'current_db_user' => 'civi@%',
      'current_db_collation' => 'utf8mb4_unicode_ci',
    ];
    $desired = [
      'name' => 'civicrm_contact_before_insert',
      'table' => 'civicrm_contact',
      'when' => 'before',
      'event' => 'insert',
      'statement' => "BEGIN\nSET NEW.created_date = CURRENT_TIMESTAMP;\nEND",
    ];

    $this->assertTrue($spy->checkTriggerMatches($existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['table' => 'civicrm_other'] + $existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['when' => 'AFTER'] + $existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['event' => 'UPDATE'] + $existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['statement' => "BEGIN\nSET NEW.id = 1;\nEND"] + $existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['definer' => 'other@localhost'] + $existing, $desired));
    $this->assertFalse($spy->checkTriggerMatches(['database_collation' => 'utf8mb3_unicode_ci'] + $existing, $desired));
  }

  /**
   * Offline mode (logging_no_trigger_permission) still writes the full drop + create script.
   */
  public function testRebuildOfflineModeWritesFullScript(): void {
    \Civi::settings()->set('logging_no_trigger_permission', TRUE);
    $sqlTriggers = new SqlTriggers();
    $sqlTriggers->rebuild();

    $file = $sqlTriggers->getFile();
    $this->assertFileExists($file);
    $output = file_get_contents($file);
    $this->assertStringContainsString('DROP TRIGGER IF EXISTS civicrm_contact_before_insert //', $output);
    $this->assertStringContainsString('CREATE TRIGGER civicrm_contact_before_insert before insert ON civicrm_contact ', $output);
  }

  /**
   * Disabling logging removes all logging triggers while preserving non-logging triggers.
   */
  public function testDisableLoggingRemovesLoggingTriggersAndKeepsCoreTriggers(): void {
    \Civi::settings()->set('logging', TRUE);

    $loggingTriggerCount = (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND ACTION_STATEMENT LIKE '%INSERT INTO%log_civicrm_%'",
      [],
      FALSE,
      FALSE
    );
    $this->assertGreaterThan(0, $loggingTriggerCount);
    $this->assertTrue($this->triggerExists('civicrm_contact_after_insert'));

    $emailStatementWithLogging = \CRM_Core_DAO::singleValueQuery(
      "SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'civicrm_email_after_insert'",
      [],
      FALSE,
      FALSE
    );
    $this->assertStringContainsString('log_civicrm_email', $emailStatementWithLogging);
    $this->assertStringContainsString('UPDATE civicrm_contact SET modified_date', $emailStatementWithLogging);

    \Civi::settings()->set('logging', FALSE);

    $remainingLoggingTriggers = (int) \CRM_Core_DAO::singleValueQuery(
      "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND ACTION_STATEMENT LIKE '%INSERT INTO%log_civicrm_%'",
      [],
      FALSE,
      FALSE
    );
    $this->assertSame(0, $remainingLoggingTriggers);
    $this->assertFalse($this->triggerExists('civicrm_contact_after_insert'));

    // Non-logging triggers must remain intact, and combined triggers must retain their non-logging logic.
    $this->assertTrue($this->triggerExists('civicrm_contact_before_insert'));
    $this->assertTrue($this->triggerExists('civicrm_relationship_after_insert'));
    $emailStatementWithoutLogging = \CRM_Core_DAO::singleValueQuery(
      "SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'civicrm_email_after_insert'",
      [],
      FALSE,
      FALSE
    );
    $this->assertStringNotContainsString('log_civicrm_email', $emailStatementWithoutLogging);
    $this->assertStringContainsString('UPDATE civicrm_contact SET modified_date', $emailStatementWithoutLogging);
  }

  /**
   * Create a SqlTriggers subclass that records executed trigger queries.
   */
  private function createSpySqlTriggers(): SqlTriggers {
    return new class() extends SqlTriggers {

      /**
       * @var string[]
       */
      public array $recordedQueries = [];

      /**
       * {@inheritDoc}
       */
      public function enqueueQuery($triggerSQL, $params = []) {
        $this->recordedQueries[] = $triggerSQL;
        parent::enqueueQuery($triggerSQL, $params);
      }

      /**
       * Expose triggerMatches() for unit testing.
       */
      public function checkTriggerMatches(array $existing, array $desired): bool {
        return $this->triggerMatches($existing, $desired);
      }

    };
  }

  /**
   * Check whether a trigger exists in the current database.
   */
  private function triggerExists(string $triggerName): bool {
    return 1 === (int) \CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = %1',
      [1 => [$triggerName, 'String']],
      FALSE,
      FALSE
    );
  }

}
