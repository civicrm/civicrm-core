<?php

use Civi\Test\Invasive;

/**
 * Class CRM_Logging_SchmeaTest
 * @group headless
 */
class CRM_Logging_SchemaTest extends CiviUnitTestCase {

  protected $databaseVersion;

  public function setUp(): void {
    $this->databaseVersion = CRM_Utils_SQL::getDatabaseVersion();
    parent::setUp();
  }

  /**
   * Clean up after test.
   *
   * @throws \CRM_Core_Exception
   */
  public function tearDown(): void {
    $schema = new CRM_Logging_Schema();
    $schema->dropAllLogTables();
    Civi::settings()->set('logging', FALSE);
    $this->databaseVersion = NULL;
    parent::tearDown();
    $this->quickCleanup(['civicrm_contact'], TRUE);
    CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS civicrm_test_table');
    CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS civicrm_test_column_info');
    CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS civicrm_test_length_change');
    CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS civicrm_test_enum_change');
  }

  /**
   * Data provider for testing query re-writing.
   *
   * @return array
   */
  public static function queryExamples(): array {
    $examples = [];
    $examples[] = ["`modified_date` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'When the mailing (or closely related entity) was created or modified or deleted.'", "`modified_date` timestamp NULL  COMMENT 'When the mailing (or closely related entity) was created or modified or deleted.'"];
    $examples[] = ["`modified_date` timestamp NULL DEFAULT current_timestamp ON UPDATE current_timestamp COMMENT 'When the mailing (or closely related entity) was created or modified or deleted.'", "`modified_date` timestamp NULL  COMMENT 'When the mailing (or closely related entity) was created or modified or deleted.'"];
    return $examples;
  }

  /**
   * Tests the function fixTimeStampAndNotNullSQL in CRM_Logging_Schema
   *
   * @dataProvider queryExamples
   */
  public function testQueryRewrite($query, $expectedQuery) {
    $this->assertEquals($expectedQuery, CRM_Logging_Schema::fixTimeStampAndNotNullSQL($query));
  }

  /**
   * Test log tables are created as InnoDB by default
   */
  public function testLogEngine(): void {
    Civi::settings()->set('logging', TRUE);
    $log_table = CRM_Core_DAO::executeQuery('SHOW CREATE TABLE log_civicrm_acl');
    while ($log_table->fetch()) {
      $this->assertMatchesRegularExpression('/ENGINE=InnoDB/', $log_table->Create_Table);
    }
  }

  /**
   * Test that the log table engine can be changed via hook to e.g. MyISAM
   */
  public function testHookLogEngine(): void {
    $this->hookClass->setHook('civicrm_alterLogTables', [$this, 'alterLogTables']);
    Civi::settings()->set('logging', TRUE);
    $log_table = CRM_Core_DAO::executeQuery('SHOW CREATE TABLE log_civicrm_acl');
    while ($log_table->fetch()) {
      $this->assertMatchesRegularExpression('/ENGINE=MyISAM/', $log_table->Create_Table);
    }
  }

  public function testAlterSchemaAddFieldOnLoggingExcludedTable(): void {
    $this->hookClass->setHook('civicrm_alterLogTables', [$this, 'hookNoTimezoneLog']);
    Civi::settings()->set('logging', TRUE);
    $this->assertFalse(\Civi::schemaHelper()->tableExists('log_civicrm_timezone'));
    $this->assertTrue(\Civi::schemaHelper()->tableExists('log_civicrm_translation'));

    \Civi::schemaHelper()->dropSchemaField('Timezone', 'gmt');
    $this->assertFalse(\Civi::schemaHelper()->schemaFieldExists('Timezone', 'gmt'));
    $this->assertFalse(\Civi::schemaHelper()->tableExists('log_civicrm_timezone'));

    \Civi::schemaHelper()->alterSchemaField('Timezone', 'gmt', [
      'title' => ts('GMT Name of Timezone'),
      'sql_type' => 'varchar(64)',
      'input_type' => 'Text',
      'description' => ts('GMT name of the timezone'),
      'add' => '1.8',
    ]);
    $this->assertFalse(\Civi::schemaHelper()->tableExists('log_civicrm_timezone'));
  }

  /**
   * If a hook adds a table that does not exist we should skip rather than fail.
   *
   * @return void
   */
  public function testAlterSchemaEnableLoggingWithMadeUpTableInHook(): void {
    $this->hookClass->setHook('civicrm_alterLogTables', [$this, 'hookMadeUpTable']);
    Civi::settings()->set('logging', TRUE);
    $this->assertFalse(\Civi::schemaHelper()->tableExists('log_civicrm_fantasy'));
    $this->assertTrue(\Civi::schemaHelper()->tableExists('log_civicrm_translation'));
  }

  /**
   * Alter log spec to not log civicrm_timezone
   *
   * @param array $logTableSpec
   *
   * @return void
   */
  public function hookNoTimezoneLog(array &$logTableSpec): void {
    unset($logTableSpec['civicrm_timezone']);
  }

  /**
   * Alter log spec to not log civicrm_timzone
   *
   * @param array $logTableSpec
   *
   * @return void
   */
  public function hookMadeUpTable(array &$logTableSpec): void {
    $logTableSpec['civicrm_fantasy'] = [];
  }

  /**
   * Tests that choosing to ignore a custom table does not result in e-notices.
   */
  public function testIgnoreCustomTableByHook(): void {
    $group = $this->customGroupCreate();
    Civi::settings()->set('logging', TRUE);
    $this->hookClass->setHook('civicrm_alterLogTables', [$this, 'noCustomTables']);
    $this->customFieldCreate(['custom_group_id' => $group['id']]);
  }

  /**
   * Remove all custom tables from tables to be logged.
   *
   * @param array $logTableSpec
   */
  public function noCustomTables(&$logTableSpec): void {
    foreach (array_keys($logTableSpec) as $index) {
      if (str_starts_with($index, 'civicrm_value_')) {
        unset($logTableSpec[$index]);
      }
    }
  }

  /**
   * Test that existing log tables with ARCHIVE engine are converted to InnoDB
   *
   * @throws \Exception
   */
  public function testArchiveEngineConversion(): void {
    Civi::settings()->set('logging', TRUE);
    $schema = new CRM_Logging_Schema();
    // change table to ARCHIVE
    CRM_Core_DAO::executeQuery('ALTER TABLE log_civicrm_acl ENGINE ARCHIVE');
    $log_table = CRM_Core_DAO::executeQuery('SHOW CREATE TABLE log_civicrm_acl');
    while ($log_table->fetch()) {
      $this->assertMatchesRegularExpression('/ENGINE=ARCHIVE/', $log_table->Create_Table);
    }
    // engine should not change by default
    $schema->updateLogTableSchema(['updateChangedEngineConfig' => FALSE, 'forceEngineMigration' => FALSE]);
    $log_table = CRM_Core_DAO::executeQuery("SHOW CREATE TABLE log_civicrm_acl");
    while ($log_table->fetch()) {
      $this->assertMatchesRegularExpression('/ENGINE=ARCHIVE/', $log_table->Create_Table);
    }
    // update with forceEngineMigration should convert to InnoDB
    $schema->updateLogTableSchema(['updateChangedEngineConfig' => FALSE, 'forceEngineMigration' => TRUE]);
    $log_table = CRM_Core_DAO::executeQuery("SHOW CREATE TABLE log_civicrm_acl");
    while ($log_table->fetch()) {
      $this->assertMatchesRegularExpression('/ENGINE=InnoDB/', $log_table->Create_Table);
    }
  }

  /**
   * Alter the engine on the log tables.
   *
   * @param array[] $logTableSpec
   */
  public function alterLogTables(array &$logTableSpec): void {
    foreach (array_keys($logTableSpec) as $tableName) {
      $logTableSpec[$tableName]['engine'] = 'MyISAM';
    }
  }

  /**
   * Test correct creation of modified date triggers.
   *
   * Specifically we are testing that the contact table modified date and
   * ONLY the contact table modified date is updated when the custom field is updated.
   *
   * (At point of writing this the modification was leaking to the mailing table).
   */
  public function testTriggers(): void {
    $customGroup = $this->entityCustomGroupWithSingleFieldCreate('Contact', 'ContactTest....');
    Civi::service('sql_triggers')->rebuild();
    $log_table = CRM_Core_DAO::executeQuery("SHOW TRIGGERS WHERE `Trigger` LIKE 'civicrm_value_contact_{$customGroup['custom_group_id']}_after_insert%'");

    while ($log_table->fetch()) {
      $this->assertStringContainsString('UPDATE civicrm_contact SET modified_date = CURRENT_TIMESTAMP WHERE id = NEW.entity_id;', $log_table->Statement, "Contact modification update should be in the trigger :\n" . $log_table->Statement);
      $this->assertStringNotContainsString('civicrm_mailing', $log_table->Statement, 'Contact field should not update mailing table');
      $this->assertSame(1, substr_count($log_table->Statement, 'SET modified_date'), 'Modified date should only be updated on one table (here it is contact)');
    }
  }

  /**
   * Dropping one table's triggers removes exactly those and leaves other tables' triggers in place.
   */
  public function testDropTriggersForOneTable(): void {
    Civi::settings()->set('logging', TRUE);
    $this->assertNotEmpty($this->getTriggerNames('civicrm_activity'));
    $contactTriggers = $this->getTriggerNames('civicrm_contact');
    $this->assertNotEmpty($contactTriggers);

    (new CRM_Logging_Schema())->dropTriggers('civicrm_activity');

    $this->assertSame([], $this->getTriggerNames('civicrm_activity'));
    $this->assertSame($contactTriggers, $this->getTriggerNames('civicrm_contact'));
  }

  private function getTriggerNames(string $table): array {
    return array_keys(CRM_Core_DAO::executeQuery('SHOW TRIGGERS LIKE %1', [1 => [$table, 'String']])->fetchMap('Trigger', 'Trigger'));
  }

  /**
   * Test that autoincrement keys are handled sensibly in logging table reconciliation.
   */
  public function testAutoIncrementNonIdColumn(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table` (
      test_id  int(10) unsigned NOT NULL AUTO_INCREMENT,
      PRIMARY KEY (`test_id`)
    )  ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");

    Civi::settings()->set('logging', TRUE);
    $schema = new CRM_Logging_Schema();
    $diffs = $schema->columnsWithDiffSpecs("civicrm_test_table", "log_civicrm_test_table");
    // Test that just having a non id named column with Auto Increment doesn't create diffs
    $this->assertTrue(empty($diffs['MODIFY']));
    $this->assertTrue(empty($diffs['ADD']));
    $this->assertTrue(empty($diffs['OBSOLETE']));

    // Check we can add a primary key to the log table and it will not be treated as obsolete.
    CRM_Core_DAO::executeQuery('
      ALTER TABLE log_civicrm_test_table ADD COLUMN `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      ADD PRIMARY KEY (`log_id`)
   ');
    Civi::$statics['CRM_Logging_Schema']['columnSpecs'] = [];
    $diffs = $schema->columnsWithDiffSpecs('civicrm_test_table', "log_civicrm_test_table");
    $this->assertEmpty($diffs['OBSOLETE']);

    CRM_Core_DAO::executeQuery("ALTER TABLE civicrm_test_table ADD COLUMN test_varchar varchar(255) DEFAULT NULL");
    Civi::$statics['CRM_Logging_Schema']['columnSpecs'] = [];
    // Check that it still picks up new columns added.
    $diffs = $schema->columnsWithDiffSpecs("civicrm_test_table", "log_civicrm_test_table");
    $this->assertTrue(!empty($diffs['ADD']));
    $this->assertTrue(empty($diffs['MODIFY']));
    $this->assertTrue(empty($diffs['OBSOLETE']));
    unset(Civi::$statics['CRM_Logging_Schema']);
    $schema->fixSchemaDifferences();
    CRM_Core_DAO::executeQuery('ALTER TABLE civicrm_test_table CHANGE COLUMN test_varchar test_varchar varchar(400) DEFAULT NULL');
    // Check that it properly picks up modifications to columns.
    unset(Civi::$statics['CRM_Logging_Schema']);
    $diffs = $schema->columnsWithDiffSpecs("civicrm_test_table", "log_civicrm_test_table");
    $this->assertNotEmpty($diffs['MODIFY']);
    $this->assertEmpty($diffs['ADD']);
    $this->assertEmpty($diffs['OBSOLETE']);
    $schema->fixSchemaDifferences();
    CRM_Core_DAO::executeQuery('ALTER TABLE civicrm_test_table CHANGE COLUMN test_varchar test_varchar varchar(300) DEFAULT NULL');
    // Check that when we reduce the size of column that the log table doesn't shrink as well.
    Civi::$statics['CRM_Logging_Schema']['columnSpecs'] = [];
    $diffs = $schema->columnsWithDiffSpecs('civicrm_test_table', "log_civicrm_test_table");
    $this->assertTrue(empty($diffs['MODIFY']));
    $this->assertTrue(empty($diffs['ADD']));
    $this->assertTrue(empty($diffs['OBSOLETE']));
  }

  /**
   * Test logging trigger definition
   */
  public function testTriggerInfo(): void {
    $info = [];
    $schema = new CRM_Logging_Schema();
    Civi::settings()->set('logging', TRUE);
    $schema->triggerInfo($info, 'civicrm_group');
    // should have 3 triggers (insert/update/delete)
    $this->assertCount(3, $info);
    foreach ($info as $trigger) {
      // table for trigger should be civicrm_group
      $this->assertSame('civicrm_group', $trigger['table'][0]);
      if ($trigger['event'][0] == 'UPDATE') {
        // civicrm_group.cache_date should be an exception, i.e. not logged
        $this->assertStringNotContainsString(
          "IFNULL(OLD.`cache_date`,'') <> IFNULL(NEW.`cache_date`,'')",
          $trigger['sql']
        );
      }
    }
  }

  /**
   * An ON UPDATE CURRENT_TIMESTAMP column is not compared, whatever its name.
   */
  public function testTriggerInfoIgnoresAutoUpdatedTimestamp(): void {
    Civi::settings()->set('logging', TRUE);
    $info = [];
    (new CRM_Logging_Schema())->triggerInfo($info, 'civicrm_campaign');
    $updateSql = implode("\n", array_column(array_filter($info, fn($trigger) => $trigger['event'][0] === 'UPDATE'), 'sql'));
    $this->assertStringContainsString("IFNULL(OLD.`title`,'') <> IFNULL(NEW.`title`,'')", $updateSql);
    $this->assertStringNotContainsString("IFNULL(OLD.`last_modified_date`,'') <> IFNULL(NEW.`last_modified_date`,'')", $updateSql);
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public function testColumnInfo(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_column_info` (
      test_id  int(10) unsigned NOT NULL AUTO_INCREMENT,
      test_varchar varchar(42) NOT NULL,
      test_integer int(8) NULL,
      test_decimal decimal(20,2),
      test_enum enum('A','B','C'),
      test_integer_default int(8) DEFAULT 42,
      test_date date DEFAULT NULL,
      PRIMARY KEY (`test_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
    Civi::settings()->set('logging', TRUE);

    $schema = new CRM_Logging_Schema();
    $schema->updateLogTableSchema(['updateChangedEngineConfig' => FALSE, 'forceEngineMigration' => FALSE]);
    $ci = Civi::$statics['CRM_Logging_Schema']['columnSpecs']['civicrm_test_column_info'];

    $this->assertSame('test_id', $ci['test_id']['COLUMN_NAME']);
    $this->assertSame('int', $ci['test_id']['DATA_TYPE']);
    $this->assertSame('NO', $ci['test_id']['IS_NULLABLE']);
    $this->assertSame('auto_increment', $ci['test_id']['EXTRA']);
    if (!$this->isMySQL8()) {
      $this->assertSame('10', $ci['test_id']['LENGTH']);
    }

    $this->assertSame('varchar', $ci['test_varchar']['DATA_TYPE']);
    $this->assertSame('42', $ci['test_varchar']['LENGTH']);

    $this->assertSame('int', $ci['test_integer']['DATA_TYPE']);
    if (!$this->isMySQL8()) {
      $this->assertSame('8', $ci['test_integer']['LENGTH']);
    }
    $this->assertSame('YES', $ci['test_integer']['IS_NULLABLE']);

    $this->assertSame('decimal', $ci['test_decimal']['DATA_TYPE']);
    $this->assertSame('20,2', $ci['test_decimal']['LENGTH']);

    $this->assertSame('enum', $ci['test_enum']['DATA_TYPE']);
    $this->assertSame("'A','B','C'", $ci['test_enum']['ENUM_VALUES']);
    $this->assertArrayNotHasKey('LENGTH', $ci['test_enum']);

    $this->assertSame('42', $ci['test_integer_default']['COLUMN_DEFAULT']);

    $this->assertSame('date', $ci['test_date']['DATA_TYPE']);
  }

  public function testIndexes(): void {
    $schema = new CRM_Logging_Schema();
    $indexes = $schema->getIndexesForTable('civicrm_contact');
    $this->assertContains('PRIMARY', $indexes);
    $this->assertContains('UI_external_identifier', $indexes);
    $this->assertContains('FK_civicrm_contact_employer_id', $indexes);
    $this->assertContains('index_sort_name', $indexes);
  }

  public function testLengthChange(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_length_change` (
      test_id int(10) unsigned NOT NULL AUTO_INCREMENT,
      test_integer int(4) NULL,
      test_decimal decimal(20,2) NULL,
      PRIMARY KEY (`test_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
    Civi::settings()->set('logging', TRUE);
    $schema = new CRM_Logging_Schema();
    CRM_Core_DAO::executeQuery(
      "ALTER TABLE civicrm_test_length_change
      CHANGE COLUMN test_integer test_integer int(6) NULL,
      CHANGE COLUMN test_decimal test_decimal decimal(22,2) NULL"
    );
    $schema->fixSchemaDifferences();
    $ci = Invasive::call([$schema, 'columnSpecsOf'], ['log_civicrm_test_length_change']);
    // length should increase
    if (!$this->isMySQL8()) {
      $this->assertSame('6', $ci['test_integer']['LENGTH']);
    }
    $this->assertSame('22,2', $ci['test_decimal']['LENGTH']);
    CRM_Core_DAO::executeQuery(
      "ALTER TABLE civicrm_test_length_change
      CHANGE COLUMN test_integer test_integer int(4) NULL,
      CHANGE COLUMN test_decimal test_decimal decimal(20,2) NULL"
    );
    $schema->fixSchemaDifferences();
    $ci = Invasive::call([$schema, 'columnSpecsOf'], ['log_civicrm_test_length_change']);
    // length should not decrease
    if (!$this->isMySQL8()) {
      $this->assertSame('6', $ci['test_integer']['LENGTH']);
    }
    $this->assertSame('22,2', $ci['test_decimal']['LENGTH']);
  }

  /**
   * Test changing the enum.
   */
  public function testEnumChange(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_enum_change` (
      test_id int(10) unsigned NOT NULL AUTO_INCREMENT,
      test_enum enum('A','B','C') NULL,
      PRIMARY KEY (`test_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci");
    Civi::settings()->set('logging', TRUE);
    $schema = new CRM_Logging_Schema();
    CRM_Core_DAO::executeQuery("ALTER TABLE civicrm_test_enum_change CHANGE COLUMN test_enum test_enum enum('A','B','C','D') NULL");
    Civi::$statics['CRM_Logging_Schema']['columnSpecs'] = [];
    $schema->fixSchemaDifferences();
    $ci = Civi::$statics['CRM_Logging_Schema']['columnSpecs'];
    // new enum value should be included
    $this->assertSame("'A','B','C','D'", $ci['civicrm_test_enum_change']['test_enum']['ENUM_VALUES']);
  }

  /**
   * Test editing a custom field
   *
   * @throws \CRM_Core_Exception
   */
  public function testCustomFieldEdit(): void {
    Civi::settings()->set('logging', TRUE);
    $customGroup = $this->entityCustomGroupWithSingleFieldCreate('Contact', 'ContactTest.php');

    // get the custom group table name
    $params = ['id' => $customGroup['custom_group_id']];
    $custom_group = $this->callAPISuccess('custom_group', 'getsingle', $params);

    // get the field db column name
    $params = ['id' => $customGroup['custom_field_id']];
    $custom_field = $this->callAPISuccess('custom_field', 'getsingle', $params);

    // check it
    $dao = CRM_Core_DAO::executeQuery("SHOW CREATE TABLE `log_{$custom_group['table_name']}`");
    $dao->fetch();
    $this->assertStringContainsString("`{$custom_field['column_name']}` varchar(255)", $dao->Create_Table);

    // Edit the field
    $params = [
      'id' => $customGroup['custom_field_id'],
      'label' => 'Label changed',
      'text_length' => 768,
    ];
    $this->callAPISuccess('custom_field', 'create', $params);

    // update logging schema
    $schema = new CRM_Logging_Schema();
    $schema->fixSchemaDifferences();

    // verify
    $dao = CRM_Core_DAO::executeQuery("SHOW CREATE TABLE `log_{$custom_group['table_name']}`");
    $dao->fetch();
    $this->assertStringContainsString("`{$custom_field['column_name']}` varchar(768)", $dao->Create_Table);
  }

  /**
   * Test creating a table with SchemaHandler::createTable when logging
   * is enabled.
   */
  public function testCreateTableWithLogging(): void {
    Civi::settings()->set('logging', TRUE);

    CRM_Core_BAO_SchemaHandler::createTable([
      'name' => 'civicrm_test_table',
      'is_multiple' => FALSE,
      'attributes' => 'ENGINE=InnoDB',
      'fields' => [
        [
          'name' => 'id',
          'type' => 'int unsigned',
          'primary' => TRUE,
          'required' => TRUE,
          'attributes' => 'AUTO_INCREMENT',
          'comment' => 'Default MySQL primary key',
        ],
        [
          'name' => 'activity_id',
          'type' => 'int unsigned',
          'required' => TRUE,
          'comment' => 'FK to civicrm_activity',
          'fk_table_name' => 'civicrm_activity',
          'fk_field_name' => 'id',
          'fk_attributes' => 'ON DELETE CASCADE',
        ],
        [
          'name' => 'texty',
          'type' => 'varchar(255)',
          'required' => FALSE,
        ],
      ],
    ]);
    $dao = CRM_Core_DAO::executeQuery("SHOW CREATE TABLE civicrm_test_table");
    $dao->fetch();
    // using regex since not sure it's always int(10), so accept int(10), int(11), integer, etc...
    $this->assertMatchesRegularExpression('/`id` int(.*) unsigned NOT NULL AUTO_INCREMENT/', $dao->Create_Table);
    $this->assertMatchesRegularExpression('/`activity_id` int(.*) unsigned NOT NULL/', $dao->Create_Table);
    $this->assertStringContainsString('`texty` varchar(255)', $dao->Create_Table);
    $this->assertStringContainsString('ENGINE=InnoDB', $dao->Create_Table);
    $this->assertStringContainsString('FOREIGN KEY (`activity_id`) REFERENCES `civicrm_activity` (`id`) ON DELETE CASCADE', $dao->Create_Table);

    // Check log table.
    $dao = CRM_Core_DAO::executeQuery('SHOW CREATE TABLE log_civicrm_test_table');
    $dao->fetch();
    $this->assertStringNotContainsString('AUTO_INCREMENT', $dao->Create_Table);
    // This seems debatable whether `id` should lose its NOT NULL status
    $this->assertMatchesRegularExpression('/`id` int(.*) unsigned DEFAULT NULL/', $dao->Create_Table);
    $this->assertMatchesRegularExpression('/`activity_id` int(.*) unsigned DEFAULT NULL/', $dao->Create_Table);
    $this->assertStringContainsString('`texty` varchar(255)', $dao->Create_Table);
    $this->assertStringContainsString('ENGINE=InnoDB', $dao->Create_Table);
    $this->assertStringNotContainsString('FOREIGN KEY', $dao->Create_Table);
  }

  public function testGetLogTableNames(): void {
    Civi::settings()->set('logging', TRUE);
    $log_tables = (new CRM_Logging_Schema())->getLogTableNames();
    $this->assertIsArray($log_tables);
    $this->assertNotEmpty($log_tables);
  }

  /**
   * Verify fixSchemaDifferencesForAll() scans INFORMATION_SCHEMA.COLUMNS once
   * when no tables have diffs, and only reloads invalidated tables individually.
   */
  public function testFixSchemaDifferencesForAllQueryCount(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table` (
      id int(10) unsigned NOT NULL AUTO_INCREMENT,
      test_varchar varchar(64) DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Civi::settings()->set('logging', TRUE);

    $schema = new CRM_Logging_Schema();

    $infoSchemaQueries = [];
    $showCreateQueries = [];
    $listener = function ($e) use (&$infoSchemaQueries, &$showCreateQueries): void {
      if (stripos($e->query, 'INFORMATION_SCHEMA.COLUMNS') !== FALSE) {
        $infoSchemaQueries[] = $e->query;
      }
      elseif (stripos($e->query, 'SHOW CREATE TABLE') !== FALSE) {
        $showCreateQueries[] = $e->query;
      }
    };

    Civi::dispatcher()->addListener('civi.db.query', $listener);
    try {
      // No schema differences: one full INFORMATION_SCHEMA.COLUMNS scan and no SHOW CREATE TABLE queries.
      $schema->fixSchemaDifferencesForAll();
      $this->assertCount(1, $infoSchemaQueries);
      $this->assertCount(0, $showCreateQueries);

      // Alter one table: one full scan in fixSchemaDifferencesForAll(), one single-table
      // lookup for log_civicrm_test_table during ADD handling, and one SHOW CREATE TABLE.
      CRM_Core_DAO::executeQuery('ALTER TABLE civicrm_test_table ADD COLUMN test_added varchar(64) DEFAULT NULL');
      $infoSchemaQueries = [];
      $showCreateQueries = [];

      $schema->fixSchemaDifferencesForAll();
      $fullScans = array_filter($infoSchemaQueries, fn(string $q): bool => stripos($q, 'table_name =') === FALSE);
      $singleTableScans = array_filter($infoSchemaQueries, fn(string $q): bool => stripos($q, 'table_name =') !== FALSE);
      $this->assertCount(1, $fullScans);
      $this->assertCount(1, $singleTableScans);
      $this->assertCount(1, $showCreateQueries);

      // Direct single-table call with warm cache and $resetTableCache = TRUE
      // should not trigger a full-schema scan or SHOW CREATE TABLE when up to date.
      $infoSchemaQueries = [];
      $showCreateQueries = [];
      $schema->fixSchemaDifferencesFor('civicrm_test_table', [], TRUE);
      $fullScans = array_filter($infoSchemaQueries, fn(string $q): bool => stripos($q, 'table_name =') === FALSE);
      $this->assertCount(0, $fullScans);
      $this->assertCount(0, $showCreateQueries);
    }
    finally {
      Civi::dispatcher()->removeListener('civi.db.query', $listener);
    }

    $logSpecs = Invasive::call([$schema, 'columnSpecsOf'], ['log_civicrm_test_table']);
    $this->assertArrayHasKey('test_added', $logSpecs);
  }

  /**
   * Verify explicit single-table schema changes refresh cached source metadata
   * before logging triggers are rebuilt (both removing and adding ON UPDATE).
   */
  public function testTriggerInfoRefreshesSourceMetadataAfterExplicitSchemaChange(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table` (
      id int(10) unsigned NOT NULL AUTO_INCREMENT,
      label varchar(64) DEFAULT NULL,
      marker timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Civi::settings()->set('logging', TRUE);

    $schema = new CRM_Logging_Schema();
    // Warm columnSpecs cache while marker has ON UPDATE CURRENT_TIMESTAMP.
    $schema->columnsWithDiffSpecs('civicrm_test_table', 'log_civicrm_test_table');

    // Case 1: Remove ON UPDATE CURRENT_TIMESTAMP and reconcile with explicit MODIFY.
    CRM_Core_DAO::executeQuery('ALTER TABLE `civicrm_test_table` MODIFY `marker` timestamp NULL DEFAULT NULL');
    $schema->fixSchemaDifferencesFor('civicrm_test_table', ['MODIFY' => ['marker']]);

    $info = [];
    $schema->triggerInfo($info, 'civicrm_test_table');
    $updateSql = implode("\n", array_column(array_filter($info, fn($trigger) => $trigger['event'][0] === 'UPDATE'), 'sql'));
    $this->assertStringContainsString("IFNULL(OLD.`marker`,'') <> IFNULL(NEW.`marker`,'')", $updateSql);

    Civi::service('sql_triggers')->rebuild('civicrm_test_table', TRUE);
    CRM_Core_DAO::executeQuery("INSERT INTO `civicrm_test_table` (`label`, `marker`) VALUES ('a', '2024-01-01 00:00:00')");
    CRM_Core_DAO::executeQuery("UPDATE `civicrm_test_table` SET `marker` = '2025-01-01 00:00:00' WHERE `id` = 1");
    $logCount = (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM `log_civicrm_test_table`');
    $this->assertSame(2, $logCount, 'Updating a column that no longer has ON UPDATE CURRENT_TIMESTAMP should be logged.');

    // Case 2: Re-add ON UPDATE CURRENT_TIMESTAMP and reconcile with explicit MODIFY.
    $schema->columnsWithDiffSpecs('civicrm_test_table', 'log_civicrm_test_table');
    CRM_Core_DAO::executeQuery('ALTER TABLE `civicrm_test_table` MODIFY `marker` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP');
    $schema->fixSchemaDifferencesFor('civicrm_test_table', ['MODIFY' => ['marker']]);

    $info = [];
    $schema->triggerInfo($info, 'civicrm_test_table');
    $updateSql = implode("\n", array_column(array_filter($info, fn($trigger) => $trigger['event'][0] === 'UPDATE'), 'sql'));
    $this->assertStringNotContainsString("IFNULL(OLD.`marker`,'') <> IFNULL(NEW.`marker`,'')", $updateSql);

    // Case 3: Add a new ON UPDATE CURRENT_TIMESTAMP column and reconcile with explicit ADD.
    $schema->columnsWithDiffSpecs('civicrm_test_table', 'log_civicrm_test_table');
    CRM_Core_DAO::executeQuery('ALTER TABLE `civicrm_test_table` ADD COLUMN `marker_added` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP');
    $schema->fixSchemaDifferencesFor('civicrm_test_table', ['ADD' => ['marker_added']]);
    Civi::service('sql_triggers')->rebuild('civicrm_test_table', TRUE);

    $info = [];
    $schema->triggerInfo($info, 'civicrm_test_table');
    $updateSql = implode("\n", array_column(array_filter($info, fn($trigger) => $trigger['event'][0] === 'UPDATE'), 'sql'));
    $this->assertStringContainsString('`marker_added`', $updateSql);
    $this->assertStringNotContainsString("IFNULL(OLD.`marker_added`,'') <> IFNULL(NEW.`marker_added`,'')", $updateSql);
  }

  /**
   * Verify fixSchemaDifferencesFor() refreshes source-table metadata when
   * calculating differences after multiple tables are altered in one request.
   */
  public function testFixSchemaDifferencesForRefreshesSourceMetadataAcrossMultipleTables(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table_a` (
      id int(10) unsigned NOT NULL AUTO_INCREMENT,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table_b` (
      id int(10) unsigned NOT NULL AUTO_INCREMENT,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    try {
      $schema = new CRM_Logging_Schema();
      $schema->fixSchemaDifferencesFor('civicrm_test_table_a');
      $schema->fixSchemaDifferencesFor('civicrm_test_table_b');

      // Warm columnSpecs cache for both tables.
      $schema->columnsWithDiffSpecs('civicrm_test_table_a', 'log_civicrm_test_table_a');
      $schema->columnsWithDiffSpecs('civicrm_test_table_b', 'log_civicrm_test_table_b');

      // Alter both tables in the same request.
      CRM_Core_DAO::executeQuery('ALTER TABLE `civicrm_test_table_a` ADD COLUMN `newvalue` int DEFAULT NULL');
      CRM_Core_DAO::executeQuery('ALTER TABLE `civicrm_test_table_b` ADD COLUMN `newvalue` int DEFAULT NULL');

      // Sync the first with an explicit column list, then reconcile the second
      // without passing $resetTableCache = TRUE.
      $schema->fixSchemaDifferencesFor('civicrm_test_table_a', ['ADD' => ['newvalue']]);
      $schema->fixSchemaDifferencesFor('civicrm_test_table_b');

      $dao = CRM_Core_DAO::executeQuery('SHOW CREATE TABLE `log_civicrm_test_table_b`');
      $dao->fetch();
      $this->assertStringContainsString('`newvalue`', $dao->Create_Table, 'Second log table should receive the newly added column even when $resetTableCache is FALSE.');

      $logSpecs = Invasive::call([$schema, 'columnSpecsOf'], ['log_civicrm_test_table_b']);
      $this->assertArrayHasKey('newvalue', $logSpecs);
    }
    finally {
      CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS `log_civicrm_test_table_a`');
      CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS `log_civicrm_test_table_b`');
      CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS `civicrm_test_table_a`');
      CRM_Core_DAO::executeQuery('DROP TABLE IF EXISTS `civicrm_test_table_b`');
    }
  }

  /**
   * Verify checking schema differences before a log table exists does not
   * retain a stale empty cache entry after the log table is created.
   */
  public function testColumnSpecsDoesNotCacheMissingLogTable(): void {
    CRM_Core_DAO::executeQuery("CREATE TABLE `civicrm_test_table` (
      id int(10) unsigned NOT NULL AUTO_INCREMENT,
      val int DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $schema = new CRM_Logging_Schema();
    // Before log_civicrm_test_table exists, all source columns appear under ADD.
    $before = $schema->columnsWithDiffSpecs('civicrm_test_table', 'log_civicrm_test_table');
    $this->assertSame(['id', 'val'], array_values($before['ADD']));

    // Create the missing log table.
    $schema->fixSchemaDifferencesFor('civicrm_test_table');

    // Subsequent lookups must see the newly created log table columns.
    $after = $schema->columnsWithDiffSpecs('civicrm_test_table', 'log_civicrm_test_table');
    $this->assertSame([], array_values($after['ADD']));
    $this->assertSame([], array_values($after['MODIFY']));
    $this->assertSame([], array_values($after['OBSOLETE']));

    $logSpecs = Invasive::call([$schema, 'columnSpecsOf'], ['log_civicrm_test_table']);
    $this->assertArrayHasKey('log_conn_id', $logSpecs);
    $this->assertArrayHasKey('id', $logSpecs);
    $this->assertArrayHasKey('val', $logSpecs);

    // updateLogTableSchema() relies on log_conn_id being present in columnSpecsOf().
    $this->assertSame(0, $schema->updateLogTableSchema([
      'updateChangedEngineConfig' => FALSE,
      'forceEngineMigration' => FALSE,
    ]));
  }

  /**
   * Determine if we are running on MySQL 8 version 8.0.19 or later.
   *
   * @return bool
   */
  protected function isMySQL8(): bool {
    return (bool) (version_compare($this->databaseVersion, '8.0.19', '>=') && stripos($this->databaseVersion, 'mariadb') === FALSE);
  }

}
