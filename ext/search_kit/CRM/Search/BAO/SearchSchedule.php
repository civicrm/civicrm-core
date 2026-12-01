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

use CRM_Search_ExtensionUtil as E;

/**
 * Search Schedule BAO
 */
class CRM_Search_BAO_SearchSchedule extends CRM_Search_DAO_SearchSchedule implements \Civi\Core\HookInterface {

  /**
   * Event fired before creating or editing a SearchSchedule.
   *
   * @param \Civi\Core\Event\PreEvent $event
   */
  public static function self_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event): void {
    $params = &$event->params;

    if (in_array($event->action, ['create', 'edit'], TRUE)) {
      // If next_run is explicitly provided, preserve it
      if (array_key_exists('next_run', $params)) {
        return;
      }

      $schedule = $params;
      if ($event->action === 'edit' && $event->id) {
        $existing = \Civi\Api4\SearchSchedule::get(FALSE)
          ->addWhere('id', '=', $event->id)
          ->execute()
          ->first();
        if ($existing) {
          $timingChanged = array_key_exists('start_date', $params)
            || array_key_exists('frequency_unit', $params)
            || array_key_exists('frequency_interval', $params)
            || array_key_exists('is_active', $params);
          if (!$timingChanged && !empty($existing['next_run'])) {
            return;
          }
          $schedule = array_merge($existing, $params);
        }
      }

      // A real PHP null in $params is skipped by CRM_Core_DAO::copyValues
      // (it means "leave the column unchanged"); the 'null' sentinel is what
      // actually clears a datetime column. getNextRun() returns NULL when the
      // schedule is inactive or a listener has ended it, and in that case the
      // stale next_run must be cleared, not kept.
      $params['next_run'] = self::getNextRun($schedule) ?? 'null';
    }
  }

  /**
   * Determines the next run datetime for a schedule, giving extensions a
   * chance to override the calculation (e.g. to support cron expressions or
   * other custom frequencies that the built-in interval/unit model can't
   * express).
   *
   * Dispatches `civi.searchKit.nextRun` with:
   *  - schedule: the schedule record
   *  - after: the datetime the next run must fall after
   *  - nextRun: settable to a datetime string or DateTimeInterface
   *  - handled: settable to TRUE to take full control of the result
   *
   * A listener that sets `nextRun` to a datetime overrides the built-in math.
   * A listener that sets `handled` to TRUE and leaves `nextRun` NULL ends the
   * schedule (no further runs). If no listener responds, the built-in
   * interval/unit calculation is used.
   *
   * @param array $schedule
   * @param \DateTimeInterface|null $after
   * @return string|null
   *   Formatted 'Y-m-d H:i:s', or NULL when no next run applies.
   */
  public static function getNextRun(array $schedule, ?\DateTimeInterface $after = NULL): ?string {
    $event = \Civi\Core\Event\GenericHookEvent::create([
      'schedule' => $schedule,
      'after' => $after ? clone $after : new \DateTime(),
      'nextRun' => NULL,
      'handled' => FALSE,
    ]);
    \Civi::dispatcher()->dispatch('civi.searchKit.nextRun', $event);
    // A listener set an explicit next run, or claimed the schedule has ended
    // (handled with a NULL next run). Either way its answer is authoritative.
    if ($event->nextRun !== NULL) {
      // Normalize whatever the listener returned to a canonical datetime so an
      // invalid value fails loudly here rather than being written as garbage
      // (or 0000-00-00) into the next_run column.
      try {
        $nextRun = $event->nextRun instanceof \DateTimeInterface
          ? $event->nextRun
          : new \DateTime((string) $event->nextRun);
      }
      catch (\Exception $e) {
        throw new \CRM_Core_Exception('A civi.searchKit.nextRun listener returned an invalid next run value: ' . (string) $event->nextRun, 0, [], $e);
      }
      return $nextRun->format('Y-m-d H:i:s');
    }
    if ($event->handled) {
      return NULL;
    }
    return self::calculateNextRun($schedule, $after);
  }

  /**
   * Decides whether a due schedule should actually be sent on this run,
   * letting extensions veto an individual send (e.g. when the result set is
   * empty, or a business rule says the report is no longer needed this cycle).
   *
   * Dispatches `civi.searchKit.send` with:
   *  - schedule: the schedule record
   *  - skip: settable to TRUE to suppress this send
   *
   * When a send is skipped the schedule is not emailed, but its next_run still
   * advances so the schedule stays on its cadence rather than firing every run.
   *
   * @param array $schedule
   * @return bool
   *   TRUE to send, FALSE to skip this run.
   */
  public static function shouldSend(array $schedule): bool {
    $event = \Civi\Core\Event\GenericHookEvent::create([
      'schedule' => $schedule,
      'skip' => FALSE,
    ]);
    \Civi::dispatcher()->dispatch('civi.searchKit.send', $event);
    return !$event->skip;
  }

  /**
   * Calculates the next datetime a schedule should be sent.
   *
   * @param array $schedule
   *   Record array containing start_date, frequency_unit, frequency_interval, and optional is_active.
   * @param \DateTimeInterface|null $after
   *   The point in time the next run must fall strictly after (defaults to 'now').
   * @return string|null
   *   Formatted 'Y-m-d H:i:s' or NULL if schedule is inactive or missing timing fields.
   */
  public static function calculateNextRun(array $schedule, ?\DateTimeInterface $after = NULL): ?string {
    if (empty($schedule['start_date']) || empty($schedule['frequency_unit'])) {
      return NULL;
    }
    if (isset($schedule['is_active']) && !$schedule['is_active']) {
      return NULL;
    }

    $interval = max(1, (int) ($schedule['frequency_interval'] ?? 1));
    $unit = $schedule['frequency_unit'];
    $startDate = new \DateTime($schedule['start_date']);
    $afterDate = $after ? clone $after : new \DateTime();

    // If start_date hasn't occurred yet, that is the next run
    if ($startDate > $afterDate) {
      return $startDate->format('Y-m-d H:i:s');
    }

    $h = (int) $startDate->format('H');
    $m = (int) $startDate->format('i');
    $s = (int) $startDate->format('s');

    switch ($unit) {
      case 'day':
        $diffDays = (int) $startDate->diff($afterDate)->format('%r%a');
        $steps = (int) floor($diffDays / $interval);
        $candidate = (clone $startDate)->modify("+" . ($steps * $interval) . " days");
        while ($candidate <= $afterDate) {
          $candidate->modify("+$interval days");
        }
        return $candidate->format('Y-m-d H:i:s');

      case 'week':
        $daysPerStep = $interval * 7;
        $diffDays = (int) $startDate->diff($afterDate)->format('%r%a');
        $steps = (int) floor($diffDays / $daysPerStep);
        $candidate = (clone $startDate)->modify("+" . ($steps * $daysPerStep) . " days");
        while ($candidate <= $afterDate) {
          $candidate->modify("+$daysPerStep days");
        }
        return $candidate->format('Y-m-d H:i:s');

      case 'month':
        $targetDay = (int) $startDate->format('j');
        $yearsDiff = (int) $afterDate->format('Y') - (int) $startDate->format('Y');
        $monthsDiff = $yearsDiff * 12 + ((int) $afterDate->format('n') - (int) $startDate->format('n'));
        $steps = max(0, (int) floor($monthsDiff / $interval));

        $startYear = (int) $startDate->format('Y');
        $startMonth = (int) $startDate->format('n');

        do {
          $totalMonths = $steps * $interval;
          $monthOffset = $startMonth - 1 + $totalMonths;
          $year = $startYear + intdiv($monthOffset, 12);
          $month = ($monthOffset % 12) + 1;
          $daysInMonth = (int) (new \DateTime(sprintf('%04d-%02d-01', $year, $month)))->format('t');
          $day = min($targetDay, $daysInMonth);
          $candidate = (new \DateTime())->setDate($year, $month, $day)->setTime($h, $m, $s);
          $steps++;
        } while ($candidate <= $afterDate);

        return $candidate->format('Y-m-d H:i:s');

      case 'year':
        $targetMonth = (int) $startDate->format('n');
        $targetDay = (int) $startDate->format('j');
        $yearsDiff = (int) $afterDate->format('Y') - (int) $startDate->format('Y');
        $steps = max(0, (int) floor($yearsDiff / $interval));
        $startYear = (int) $startDate->format('Y');

        do {
          $year = $startYear + ($steps * $interval);
          $daysInMonth = (int) (new \DateTime(sprintf('%04d-%02d-01', $year, $targetMonth)))->format('t');
          $day = min($targetDay, $daysInMonth);
          $candidate = (new \DateTime())->setDate($year, $targetMonth, $day)->setTime($h, $m, $s);
          $steps++;
        } while ($candidate <= $afterDate);

        return $candidate->format('Y-m-d H:i:s');

      default:
        return NULL;
    }
  }

  /**
   * Pseudoconstant options for the `format` field.
   *
   * @return array
   */
  public static function getFormats(): array {
    return [
      'csv' => E::ts('CSV'),
      'xlsx' => E::ts('Excel'),
      'ods' => E::ts('OpenOffice'),
      'pdf' => E::ts('PDF'),
    ];
  }

  /**
   * Pseudoconstant options for the `frequency_unit` field.
   *
   * Labels are pluralized according to `frequency_interval` when available.
   *
   * @param string|null $fieldName
   * @param array $params
   * @return array
   */
  public static function getFrequencyUnits(?string $fieldName = NULL, array $params = []): array {
    $count = $params['values']['frequency_interval'] ?? 1;
    return array_intersect_key(
      CRM_Core_SelectValues::getRecurringFrequencyUnits($count),
      array_flip(['day', 'week', 'month', 'year'])
    );
  }

}
