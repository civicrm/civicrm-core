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

namespace Civi\Api4\Action\SearchSchedule;

use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use Civi\Api4\SavedSearch;
use Civi\Api4\SearchDisplay;
use Civi\Api4\SearchSchedule;
use CRM_Search_BAO_SearchSchedule as BAO;

/**
 * Sends scheduled SearchKit reports that are currently due.
 */
class SendDue extends AbstractAction {

  /**
   * Optional ID of a specific schedule to send.
   *
   * @var int
   */
  protected $scheduleId;

  /**
   * If TRUE, process the schedule even if next_run is in the future.
   *
   * @var bool
   */
  protected $force = FALSE;

  /**
   * Criteria to filter schedules.
   *
   * @var array
   */
  protected $where = [];

  public function _run(Result $result) {
    $now = new \DateTime();
    $nowStr = $now->format('Y-m-d H:i:s');

    // Finding due schedules always runs as the system: this is an unattended
    // job and must see every due schedule regardless of who triggered it.
    // Access to invoke the action itself is governed by the action's own
    // checkPermissions.
    $query = SearchSchedule::get(FALSE);
    foreach ($this->where as $clause) {
      $query->addClause('where', $clause);
    }

    if ($this->scheduleId) {
      $query->addWhere('id', '=', $this->scheduleId);
      if (!$this->force) {
        $query->addWhere('is_active', '=', TRUE);
        $query->addWhere('next_run', '<=', $nowStr);
      }
    }
    else {
      $query->addWhere('is_active', '=', TRUE);
      $query->addWhere('next_run', '<=', $nowStr);
      $query->addWhere('next_run', 'IS NOT NULL');
    }

    $schedules = $query->execute();

    foreach ($schedules as $schedule) {
      try {
        // Give extensions a chance to veto this send (e.g. empty result set
        // or a rule-based condition). A skipped send still advances next_run
        // so the schedule keeps its cadence instead of firing every run.
        if (!BAO::shouldSend($schedule)) {
          $nextRun = BAO::getNextRun($schedule, $now);
          SearchSchedule::update(FALSE)
            ->addWhere('id', '=', $schedule['id'])
            ->addValue('next_run', $nextRun)
            ->execute();

          $result[] = [
            'id' => $schedule['id'],
            'label' => $schedule['label'],
            'status' => 'skipped',
            'reason' => 'listener',
            'next_run' => $nextRun,
          ];
          continue;
        }

        $sent = $this->sendSchedule($schedule);
        $nextRun = BAO::getNextRun($schedule, $now);
        $update = SearchSchedule::update(FALSE)
          ->addWhere('id', '=', $schedule['id'])
          ->addValue('next_run', $nextRun);
        // Only a real send advances last_run. A report skipped for having no
        // results leaves last_run untouched, so it still reflects the last
        // actual send.
        if ($sent) {
          $update->addValue('last_run', $nowStr);
        }
        $update->execute();

        $row = [
          'id' => $schedule['id'],
          'label' => $schedule['label'],
          'status' => $sent ? 'sent' : 'skipped',
          'next_run' => $nextRun,
        ];
        if (!$sent) {
          $row['reason'] = 'no_results';
        }
        $result[] = $row;
      }
      catch (\Throwable $e) {
        \Civi::log()->error('Error sending SearchSchedule #' . $schedule['id'] . ': ' . $e->getMessage(), ['exception' => $e]);

        // Advance next_run so a single failing schedule does not block the queue
        $nextRun = BAO::getNextRun($schedule, $now);
        SearchSchedule::update(FALSE)
          ->addWhere('id', '=', $schedule['id'])
          ->addValue('last_run', $nowStr)
          ->addValue('next_run', $nextRun)
          ->execute();

        $result[] = [
          'id' => $schedule['id'],
          'label' => $schedule['label'],
          'status' => 'error',
          'error' => $e->getMessage(),
          'next_run' => $nextRun,
        ];
      }
    }
  }

  /**
   * Sends a single schedule via SearchDisplay::emailReport.
   *
   * @param array $schedule
   * @return bool
   *   TRUE if the report was emailed, FALSE if it was skipped because the
   *   report had no results and the schedule is not set to send when empty.
   * @throws \CRM_Core_Exception
   */
  protected function sendSchedule(array $schedule): bool {
    $display = SearchDisplay::get(FALSE)
      ->addSelect('name', 'label', 'saved_search_id', 'saved_search_id.name')
      ->addWhere('id', '=', $schedule['search_display_id'])
      ->execute()
      ->first();

    if (!$display) {
      throw new \CRM_Core_Exception("SearchDisplay #{$schedule['search_display_id']} not found.");
    }

    $recipients = (array) ($schedule['recipients'] ?? []);
    if (empty($recipients)) {
      throw new \CRM_Core_Exception("No recipients specified for SearchSchedule #{$schedule['id']}.");
    }

    $displayName = $display['name'];
    // The schedule's filters are stored as search-clause arrays
    // ([field, op, value], with optional AND/OR groups) - the same shape as a
    // saved search's api_params['where']. The display run's setFilters() takes a
    // different shape (a flat field => value map keyed on select aliases), so
    // the clauses are merged into the search's WHERE instead. Passing the whole
    // saved search inline (keeping its real id) lets the display still resolve
    // by name, since the display is looked up by name and saved_search_id.
    $filters = !empty($schedule['filters']) ? (array) $schedule['filters'] : [];
    $savedSearch = $this->getSavedSearchWithFilters($display['saved_search_id'], $filters);
    $format = !empty($schedule['format']) ? $schedule['format'] : 'csv';
    $fileName = \CRM_Utils_String::munge($schedule['label']);

    $action = SearchDisplay::emailReport(FALSE)
      ->setSavedSearch($savedSearch)
      ->setDisplay($displayName)
      ->setContactID(implode(',', $recipients))
      ->setSubject($schedule['subject'])
      ->setReportName($schedule['label'])
      ->setFileName($fileName)
      ->setFormat($format);

    if (!empty($schedule['msg_template_id'])) {
      $action->setTemplateID($schedule['msg_template_id']);
    }

    $sendWhenEmpty = !empty($schedule['send_when_empty']);

    // Render and email the report as the schedule's owner, so it reflects that
    // contact's ACLs instead of whatever ambient permissions the unattended
    // cron process happens to run with. When the owner is unknown (e.g. a
    // schedule created from the CLI) fall back to the system with no ACLs.
    // The emptiness check runs inside the same context so it counts the same
    // rows the owner would see.
    $run = function () use ($action, $sendWhenEmpty, $savedSearch, $displayName) {
      if (!$sendWhenEmpty && $this->displayIsEmpty($savedSearch, $displayName)) {
        return FALSE;
      }
      $action->execute();
      return TRUE;
    };

    $ownerID = !empty($schedule['created_id']) ? (int) $schedule['created_id'] : NULL;
    return $ownerID === NULL ? $run() : $this->runAsContact($ownerID, $run);
  }

  /**
   * Loads a saved search by id and merges the schedule's filter clauses into
   * its WHERE, so the scheduled report is narrowed the same way the editor's
   * Filters section describes.
   *
   * @param int $savedSearchId
   * @param array $filters
   *   Search-clause arrays ([field, op, value], with optional AND/OR groups).
   * @return string|array
   *   The saved search name when there are no filters, or the full saved search
   *   record (with filters merged into api_params['where']) when there are.
   */
  protected function getSavedSearchWithFilters(int $savedSearchId, array $filters) {
    $savedSearch = SavedSearch::get(FALSE)
      ->addSelect('*')
      ->addWhere('id', '=', $savedSearchId)
      ->execute()
      ->single();
    if (!$filters) {
      return $savedSearch['name'];
    }
    $savedSearch['api_params']['where'] = array_merge(
      $savedSearch['api_params']['where'] ?? [],
      $filters
    );
    return $savedSearch;
  }

  /**
   * Whether the given display currently returns no rows.
   *
   * @param string|array $savedSearch
   *   Saved search name, or an inline saved search record.
   * @param string $displayName
   * @return bool
   */
  protected function displayIsEmpty($savedSearch, string $displayName): bool {
    $rows = SearchDisplay::run(FALSE)
      ->setSavedSearch($savedSearch)
      ->setDisplay($displayName)
      ->setReturn('row_count')
      ->execute();
    return count($rows) === 0;
  }

  /**
   * Runs a callback with the given contact set as the logged-in user, so ACL
   * and permission checks resolve for that contact, then restores the previous
   * user even if the callback throws.
   *
   * @param int $contactID
   * @param callable $callback
   * @return mixed
   *   Whatever the callback returns.
   */
  protected function runAsContact(int $contactID, callable $callback) {
    $session = \CRM_Core_Session::singleton();
    $previousID = $session->get('userID');
    $session->set('userID', $contactID);
    try {
      return $callback();
    }
    finally {
      $session->set('userID', $previousID);
    }
  }

}
