<?php
use Civi\Core\Attribute\CiviEventListener;

/*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
 */

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

/**
 * This class contains scheduled jobs related functions.
 */
class CRM_Core_BAO_Job extends CRM_Core_DAO_Job {

  /**
   * Show the environment and cron warnings on the Scheduled Jobs screen.
   *
   * @param \Civi\Core\Event\GenericHookEvent $e
   */
  #[CiviEventListener(event: 'hook_civicrm_pageRun')]
  public static function warnOnScheduledJobsScreen(\Civi\Core\Event\GenericHookEvent $e): void {
    if (!is_a($e->page, 'CRM_Afform_Page_AfformBase') || $e->page->urlPath !== ['civicrm', 'admin', 'job']) {
      return;
    }
    if (CRM_Core_Config::environment() != 'Production') {
      CRM_Core_Session::setStatus(ts('Execution of scheduled jobs has been turned off by default since this is a non-production environment. You can override this for particular jobs by adding runInNonProductionEnvironment=TRUE as a parameter. Note: this will send emails if your <a %1>outbound email</a> is enabled.', [1 => 'href="' . CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1') . '"']), ts('Non-production Environment'), 'warning', ['expires' => 0]);
    }
    else {
      $cronError = \Civi\Api4\System::check(FALSE)
        ->addWhere('name', '=', 'checkLastCron')
        ->addWhere('severity_id', '>', 1)
        ->setIncludeDisabled(TRUE)
        ->execute()
        ->first();
      if ($cronError) {
        CRM_Core_Session::setStatus($cronError['message'], $cronError['title'], 'alert', ['expires' => 0]);
      }
    }
  }

  /**
   * @deprecated
   * @return CRM_Core_DAO_Job
   */
  public static function create($params) {
    CRM_Core_Error::deprecatedFunctionWarning('writeRecord');
    return self::writeRecord($params);
  }

  /**
   * Function  to delete scheduled job.
   *
   * @param $jobID
   *
   * @return bool|null
   * @deprecated
   * @throws CRM_Core_Exception
   */
  public static function del($jobID) {
    CRM_Core_Error::deprecatedFunctionWarning('deleteRecord');
    self::deleteRecord(['id' => $jobID]);
    return TRUE;
  }

  /**
   * Trim job table on a regular basis to keep it at a good size.
   *
   * @see https://issues.civicrm.org/jira/browse/CRM-10513
   *
   * @param int $maxEntriesToKeep
   * @param int $minDaysToKeep
   */
  public static function cleanup($maxEntriesToKeep = 1000, $minDaysToKeep = 30) {
    // Prevent the job log from getting too big
    // For now, keep last minDays days and at least maxEntries records
    $query = 'SELECT COUNT(*) FROM civicrm_job_log';
    $count = (int) CRM_Core_DAO::singleValueQuery($query);

    if ($count <= $maxEntriesToKeep) {
      return;
    }

    $count = $count - (int) $maxEntriesToKeep;
    $minDaysToKeep = (int) $minDaysToKeep;
    $query = "DELETE FROM civicrm_job_log WHERE run_time < SUBDATE(NOW(), $minDaysToKeep) ORDER BY id LIMIT $count";
    CRM_Core_DAO::executeQuery($query);

    // Optimize the table to free up disk space (assuming innodb_file_per_table=1)
    CRM_Core_DAO::executeQuery('OPTIMIZE TABLE civicrm_job_log');
  }

  /**
   * Make a copy of a Job.
   *
   * @param int $id The job id to copy.
   * @param array $params
   * @return CRM_Core_DAO
   */
  public static function copy($id, $params = []) {
    $fieldsFix = [
      'suffix' => [
        'name' => ' - ' . ts('Copy'),
      ],
      'replace' => $params,
    ];
    $copy = CRM_Core_DAO::copyGeneric('CRM_Core_DAO_Job', ['id' => $id], NULL, $fieldsFix);
    $copy->save();
    CRM_Utils_Hook::copy('Job', $copy, $id);

    return $copy;
  }

  /**
   * Parse multi-line `$parameters` string into an array
   *
   * @param string|null $parameters
   * @return array
   * @throws CRM_Core_Exception
   */
  public static function parseParameters(?string $parameters): array {
    $parameters = trim($parameters ?? '');
    if (!empty($parameters) && $parameters[0] === '{') {
      try {
        return json_decode($parameters, TRUE, 512, JSON_THROW_ON_ERROR);
      }
      catch (JsonException $e) {
        throw new CRM_Core_Exception('Job parameters error: ' . $e->getMessage() . '. Parameters: ' . print_r($parameters, TRUE));
      }
    }
    $result = ['version' => 3];
    $lines = $parameters ? explode("\n", $parameters) : [];

    foreach ($lines as $line) {
      $pair = explode("=", $line);
      if ($pair === FALSE || count($pair) !== 2 || !trim($pair[0]) || trim($pair[1]) === '') {
        throw new CRM_Core_Exception('Malformed API parameters in scheduled job');
      }
      $result[trim($pair[0])] = trim($pair[1]);
    }
    return $result;
  }

}
