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

/**
 * Class CiviReportTestCase
 */
class CiviReportTestCase extends CiviUnitTestCase {
  use CRMTraits_Financial_OrderTrait;

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_email', 'civicrm_contact', 'civicrm_address']);
    $this->quickCleanup($this->_tablesToTruncate);
    parent::tearDown();
  }

  /**
   * @param $reportClass
   * @param array $inputParams
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  public function getReportOutputAsCsv($reportClass, $inputParams) {

    $reportObj = $this->getReportObject($reportClass, $inputParams);
    $rows = $reportObj->getResultSet();
    $tmpFile = $this->createTempDir() . CRM_Utils_File::makeFileName('CiviReport.csv');
    $csvContent = CRM_Report_Utils_Report::makeCsv($reportObj, $rows);
    file_put_contents($tmpFile, $csvContent);
    return $tmpFile;
  }

  /**
   * @param string $reportClass
   * @param array $inputParams
   *
   * @return CRM_Report_Form
   * @throws \CRM_Core_Exception
   */
  public function getReportObject(string $reportClass, array $inputParams): CRM_Report_Form {
    $config = CRM_Core_Config::singleton();
    $config->keyDisable = TRUE;
    $controller = new CRM_Core_Controller_Simple($reportClass, ts('some title'));
    $tmpReportVal = explode('_', $reportClass);
    $reportName = array_pop($tmpReportVal);
    $reportObj =& $controller->_pages[$reportName];

    $tmpGlobals = [];
    $tmpGlobals['_REQUEST']['force'] = 1;
    $tmpGlobals['_GET'][$config->userFrameworkURLVar] = 'civicrm/placeholder';
    $tmpGlobals['_SERVER']['QUERY_STRING'] = '';
    if (!empty($inputParams['fields'])) {
      $fields = implode(',', $inputParams['fields']);
      $tmpGlobals['_GET']['fld'] = $fields;
      $tmpGlobals['_GET']['ufld'] = 1;
    }
    if (!empty($inputParams['filters'])) {
      foreach ($inputParams['filters'] as $key => $val) {
        $tmpGlobals['_GET'][$key] = $val;
      }
    }
    if (!empty($inputParams['group_bys'])) {
      $groupByFields = implode(' ', $inputParams['group_bys']);
      $tmpGlobals['_GET']['gby'] = $groupByFields;
    }

    CRM_Utils_GlobalStack::singleton()->push($tmpGlobals);

    try {
      $reportObj->storeResultSet();
      $reportObj->buildForm();
    }
    catch (CRM_Core_Exception $e) {
      // print_r($e->getCause()->getUserInfo());
      CRM_Utils_GlobalStack::singleton()->pop();
      throw $e;
    }
    CRM_Utils_GlobalStack::singleton()->pop();

    return $reportObj;
  }

  /**
   * @return array
   */
  public function getArrayFromCsv($csvFile) {
    $arrFile = [];
    if (($handle = fopen($csvFile, "r")) !== FALSE) {
      // php 8.x fgetcsv(): the $escape parameter must be provided as its default value will change.
      while (($data = fgetcsv($handle, 1000, ",", '"', '')) !== FALSE) {
        $arrFile[] = $data;
      }
      fclose($handle);
    }
    return $arrFile;
  }

  /**
   * @param array $expectedCsvArray
   *   Two-dimensional array representing a CSV table.
   * @param array $actualCsvArray
   *   Two-dimensional array representing a CSV table.
   */
  public function assertCsvArraysEqual($expectedCsvArray, $actualCsvArray) {
    // TODO provide better debug output

    $flatData = "\n===== EXPECTED DATA ====\n"
      . $this->flattenCsvArray($expectedCsvArray)
      . "\n===== ACTUAL DATA ====\n"
      . $this->flattenCsvArray($actualCsvArray);

    $this->assertCount(
      count($actualCsvArray), $expectedCsvArray, 'Arrays have different number of rows; data: ' . $flatData
    );

    foreach ($actualCsvArray as $intKey => $strVal) {
      $rowData = var_export([
        'expected' => $expectedCsvArray[$intKey],
        'actual' => $actualCsvArray[$intKey],
      ], TRUE);
      $this->assertNotNull($expectedCsvArray[$intKey]);
      $this->assertEquals(
        count($actualCsvArray[$intKey]),
        count($expectedCsvArray[$intKey]),
        'Arrays have different number of columns at row ' . $intKey . '; in line ' . __LINE__ . '; data: ' . $rowData
      );
      $this->assertEquals($expectedCsvArray[$intKey], $strVal);
    }
  }

  /**
   * Create the donors and contributions the contribution report tests expect.
   *
   * The expected report output is in CRM/Report/Form/Contribute/fixtures,
   * in report-ascii.csv and DetailPostalCodeTest-ascii.csv.
   */
  protected function createContributionReportData(): void {
    $donors = [
      'empowerment' => [['contact_type' => 'Organization', 'organization_name' => 'Empowerment Association', 'address_primary.postal_code' => 'B10 G56'], 50],
      'bachman' => [['first_name' => 'Lincoln', 'last_name' => 'Bachman', 'address_primary.postal_code' => 'B10 G56'], 175],
      'blackwell' => [['first_name' => 'Sanford', 'last_name' => 'Blackwell', 'email_primary.email' => 'st.blackwell3@testmail.co.pl'], 250],
      'chowski' => [['first_name' => 'Merrie', 'last_name' => 'Chowski', 'email_primary.email' => 'merrie@testmail.co.nz'], 125],
      'kenny_dimitrov' => [['first_name' => 'Kenny', 'last_name' => 'Dimitrov'], 50],
      'iris_dimitrov' => [['first_name' => 'Iris', 'last_name' => 'Dimitrov', 'email_primary.email' => 'irisdimitrov@infomail.co.pl'], 25],
      'grant' => [['first_name' => 'Megan', 'last_name' => 'Grant', 'email_primary.email' => 'grantm@fishmail.net', 'address_primary.postal_code' => 'B10 G56'], 500],
      'muller' => [['first_name' => 'Billy', 'last_name' => 'Muller', 'email_primary.email' => 'mller.billy30@example.org', 'address_primary.postal_code' => '444567'], 50],
      'reynolds' => [['first_name' => 'Brent', 'last_name' => 'Reynolds', 'address_primary.postal_code' => 'B10 G56'], 10],
      'smith' => [['first_name' => 'Errol', 'last_name' => 'Smith', 'email_primary.email' => 'errols@sample.com', 'address_primary.postal_code' => '54286'], 500],
    ];
    foreach ($donors as $identifier => [$contactValues, $amount]) {
      $contactID = $this->createTestEntity('Contact', $contactValues + ['contact_type' => 'Individual'], $identifier)['id'];
      $this->createPaidOrder(['contact_id' => $contactID, 'receive_date' => '2010-04-11'], $amount, [], $identifier);
    }
    // The report shows the primary email, not this one.
    $this->createTestEntity('Email', [
      'contact_id' => $this->ids['Contact']['muller'],
      'email' => 'mllerb@infomail.co.in',
      'location_type_id:name' => 'Work',
      'is_primary' => FALSE,
    ], 'muller_other');
    // The report leaves out template contributions.
    Order::create(FALSE)
      ->setContributionValues([
        'contact_id' => $this->ids['Contact']['grant'],
        'financial_type_id:name' => 'Donation',
        'receive_date' => '2009-07-01',
        'is_template' => TRUE,
      ])
      ->addLineItem(['line_total' => 500])
      ->execute();
  }

  /**
   * @param string[][] $rows
   */
  public function flattenCsvArray(array $rows): string {
    $result = '';
    foreach ($rows as $row) {
      $result .= implode(',', $row) . "\n";
    }
    return $result;
  }

}
