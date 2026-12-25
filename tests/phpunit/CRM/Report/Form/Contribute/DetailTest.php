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

use Civi\Api4\Order;
use Civi\Api4\Payment;

/**
 *  Test report outcome
 *
 * @package CiviCRM
 */
class CRM_Report_Form_Contribute_DetailTest extends CiviReportTestCase {
  protected $_tablesToTruncate = [
    'civicrm_contact',
    'civicrm_email',
    'civicrm_phone',
    'civicrm_address',
    'civicrm_contribution',
  ];

  /**
   * Skip validating financials as the financial data is not correct in the csvs.
   *
   * @var bool
   */
  protected $isValidateFinancialsOnPostAssert = FALSE;

  /**
   * @return array
   */
  public static function dataProvider(): array {
    return [
      [
        'CRM_Report_Form_Contribute_Detail',
        [
          'fields' => [
            'sort_name',
            'first_name',
            'email',
            'total_amount',
          ],
          'filters' => [
            'total_amount_op' => 'gte',
            'total_amount_value' => 50,
          ],
          // FIXME: add filters
        ],
        'fixtures/dataset-ascii.sql',
        'fixtures/report-ascii.csv',
      ],
    ];
  }

  /**
   * @dataProvider dataProvider
   * @param $reportClass
   * @param $inputParams
   * @param $dataSet
   * @param $expectedOutputCsvFile
   * @throws \Exception
   */
  public function testReportOutput($reportClass, $inputParams, $dataSet, $expectedOutputCsvFile): void {
    $config = CRM_Core_Config::singleton();
    CRM_Utils_File::sourceSQLFile($config->dsn, __DIR__ . "/{$dataSet}");

    $reportCsvFile = $this->getReportOutputAsCsv($reportClass, $inputParams);
    $reportCsvArray = $this->getArrayFromCsv($reportCsvFile);

    $expectedOutputCsvArray = $this->getArrayFromCsv(__DIR__ . "/{$expectedOutputCsvFile}");
    $this->assertCsvArraysEqual($expectedOutputCsvArray, $reportCsvArray);
  }

  /**
   * Test that the pagination widget is present.
   *
   * @dataProvider dataProvider
   * @param $reportClass
   * @param $inputParams
   * @throws \Exception
   */
  public function testPager($reportClass, $inputParams): void {
    $contactID = $this->individualCreate();
    for ($i = 1; $i <= 51; $i++) {
      $this->contributionCreate(['contact_id' => $contactID, 'total_amount' => 50 + $i]);
    }
    $reportObj = $this->getReportObject($reportClass, $inputParams);
    $pager = $reportObj::getTemplate()->getTemplateVars('pager');
    $this->assertSame(2, $pager->_response['numPages'], 'Pages in Pager');
  }

  /**
   * @return array
   */
  public static function postalCodeDataProvider(): array {
    return [
      [
        'CRM_Report_Form_Contribute_Detail',
        [
          'fields' => [
            'sort_name',
            'first_name',
            'email',
            'total_amount',
            'address_postal_code',
          ],
          'filters' => [
            'address_postal_code_value' => 'B10 G56',
            'address_postal_code_op' => 'has',
          ],
        ],
        'fixtures/dataset-ascii.sql',
        'fixtures/DetailPostalCodeTest-ascii.csv',
      ],
    ];
  }

  /**
   * @dataProvider postalCodeDataProvider
   *
   * @param string $reportClass
   * @param array $inputParams
   * @param string $dataSet
   * @param string $expectedOutputCsvFile
   *
   * @throws \CRM_Core_Exception
   */
  public function testPostalCodeSearchReportOutput(string $reportClass, array $inputParams, string $dataSet, string $expectedOutputCsvFile): void {
    $config = CRM_Core_Config::singleton();
    CRM_Utils_File::sourceSQLFile($config->dsn, __DIR__ . "/{$dataSet}");

    $reportCsvFile = $this->getReportOutputAsCsv($reportClass, $inputParams);
    $reportCsvArray = $this->getArrayFromCsv($reportCsvFile);

    $expectedOutputCsvArray = $this->getArrayFromCsv(__DIR__ . "/{$expectedOutputCsvFile}");
    $this->assertCsvArraysEqual($expectedOutputCsvArray, $reportCsvArray);
  }

  /**
   * Make sure the total amount of a contribution doesn't multiply by the number
   * of soft credits.
   */
  public function testMultipleSoftCredits(): void {
    $this->quickCleanup($this->_tablesToTruncate);
    // Truncating civicrm_contact removes the domain contacts, which the financial accounts point at.
    $this->createDomainContacts();

    $solParams = [
      'first_name' => 'Solicitor 1',
      'last_name' => 'User',
      'contact_type' => 'Individual',
    ];
    $solicitor1Id = $this->individualCreate($solParams);
    $solParams['first_name'] = 'Solicitor 2';
    $solicitor2Id = $this->individualCreate($solParams);
    $solParams['first_name'] = 'Donor';
    $donorId = $this->individualCreate($solParams);

    $contribId = $this->createCompletedContribution($donorId);

    // Add two soft credits on the same contribution.
    $softParams = [
      'contribution_id' => $contribId,
      'amount' => 150,
      'contact_id' => $solicitor1Id,
      'soft_credit_type_id' => 1,
    ];
    $this->callAPISuccess('ContributionSoft', 'create', $softParams);
    $softParams['contact_id'] = $solicitor2Id;
    $softParams['amount'] = 100;
    $this->callAPISuccess('ContributionSoft', 'create', $softParams);

    $input = [
      'contribution_or_soft_op' => 'eq',
      'contribution_or_soft_value' => 'contributions_only',
      'soft_credit_type_id_op' => 'nnll',
      'soft_credit_type_id_value' => [],
      'fields' => [
        'sort_name',
        'email',
        'phone',
        'financial_type_id',
        'receive_date',
        'total_amount',
        'soft_credits',
      ],
    ];
    $params = array_merge([
      'report_id' => 'contribute/detail',
    ], $input);
    $rows = $this->callAPISuccess('ReportTemplate', 'getrows', $params)['values'];
    $this->assertCount(1, $rows);
    $this->assertSame('$ 150.00', $rows[0]['civicrm_contribution_total_amount']);

    $statistics = $this->callAPISuccess('ReportTemplate', 'getstatistics', $params)['values'];
    $this->assertEquals([
      'counts' => [
        'rowCount' => [
          'title' => 'Row(s) Listed',
          'value' => 1,
          'type' => CRM_Utils_Type::T_INT,
        ],
        'amount' => [
          'title' => 'Total Amount (Contributions)',
          'value' => '$ 150.00 (1)',
          'type' => 2,
        ],
        'count' => [
          'title' => 'Total Contributions',
          'value' => 1,
        ],
        'fees' => [
          'title' => 'Fees',
          'value' => '$ 5.00',
          'type' => 2,
        ],
        'net' => [
          'title' => 'Net',
          'value' => '$ 145.00',
          'type' => 2,
        ],
        'avg' => [
          'title' => 'Average',
          'value' => '$ 150.00',
          'type' => 2,
        ],
      ],
      'groups' => [
        [
          'title' => 'Grouping(s)',
          'value' => 'Contribution',
        ],
      ],
      'filters' => [
        [
          'title' => 'Contribution OR Soft Credit?',
          'value' => 'Is equal to Contributions Only',
        ],
        [
          'title' => 'Contribution Status',
          'value' => 'Is Completed',
        ],
        [
          'title' => 'Soft Credit Type',
          'value' => 'Is not empty (Null)',
        ],
      ],
    ], $statistics);

  }

  /**
   * Make sure the civicrm_alterReportVar hook for contribute detail report
   * work well.
   *
   * @throws \Civi\Core\Exception\DBQueryException|\CRM_Core_Exception
   */
  public function testContributeDetailReportWithNewColumnFromCustomTable(): void {
    $this->quickCleanup($this->_tablesToTruncate);
    // Truncating civicrm_contact removes the domain contacts, which the financial accounts point at.
    $this->createDomainContacts();

    $solParams = [
      'first_name' => 'Solicitor 1',
      'last_name' => 'User ' . rand(),
      'contact_type' => 'Individual',
    ];
    $this->individualCreate($solParams);
    $solParams['first_name'] = 'Solicitor 2';
    $this->individualCreate($solParams);
    $solParams['first_name'] = 'Donor';
    $donorId = $this->individualCreate($solParams);

    $contribId = $this->createCompletedContribution($donorId);

    $config = CRM_Core_Config::singleton();
    CRM_Utils_File::sourceSQLFile($config->dsn, __DIR__ . '/fixtures/value_extension_tng55_table.sql');
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_value_extension_tng55 (`entity_id`, `title`) VALUES (%1, 'some_title')", [1 => [$contribId, 'Positive']]);

    CRM_Utils_Hook::singleton()->setHook('civicrm_alterReportVar', function ($varType, &$var) {
      if ($varType === 'columns') {
        $var['civicrm_value_extension_tng55'] = [
          'fields' => [
            'extension_tng55_title' => [
              'title' => ts('Extension Title'),
              'dbAlias' => 'civicrm_value_extension_tng55.title',
            ],
          ],
          'filters' => [
            'extension_tng55_title' => [
              'title' => ts('Extension Title'),
              'dbAlias' => 'civicrm_value_extension_tng55.title',
              'type' => CRM_Utils_Type::T_INT,
              'operatorType' => CRM_Report_Form::OP_MULTISELECT,
              'options' => [],
            ],
          ],
        ];
      }
      if ($varType === 'sql') {
        $from = $var->getVar('_from');
        $from .= '
            LEFT JOIN civicrm_value_extension_tng55
            ON (civicrm_value_extension_tng55.entity_id = contribution_civireport.id)
        ';
        $var->setVar('_from', $from);
      }
    });

    $input = [
      'extension_tng55_title_op' => 'nnll',
      'fields' => [
        'sort_name' => 1,
        'contribution_id' => 1,
        'total_amount' => 1,
        'extension_tng55_title' => 1,
      ],
    ];
    $params = array_merge([
      'report_id' => 'contribute/detail',
    ], $input);
    $rows = $this->callAPISuccess('ReportTemplate', 'getrows', $params)['values'];

    $this->assertCount(1, $rows);
    $this->assertSame('some_title', $rows[0]['civicrm_value_extension_tng55_extension_tng55_title']);

  }

  /**
   * Create a completed contribution of 150 with a fee of 5.
   *
   * @param int $contactID
   *
   * @return int
   */
  private function createCompletedContribution(int $contactID): int {
    $contributionID = Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $contactID,
        'financial_type_id:name' => 'Donation',
        'receive_date' => date('Y-m-d'),
        'source' => 'SSF',
      ])
      ->setLineItems([['line_total' => 150]])
      ->execute()->single()['id'];
    Payment::create(FALSE)
      ->addValue('contribution_id', $contributionID)
      ->addValue('total_amount', 150)
      ->addValue('fee_amount', 5)
      ->execute();
    return $contributionID;
  }

}
