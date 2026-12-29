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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

/**
 * Convert the date string "YYYY-MM-DD" to "MM<long> DD, YYYY".
 *
 * @param string $dateString
 *   Date which needs to converted to human readable format.
 *
 * @param string|null $dateFormat
 *   A configured format name, a strftime-style format, or an ICU style or pattern.
 *   See \Civi\Core\Format::date().
 * @param bool $onlyTime
 *   Use the configured time format.
 *
 * @return string
 *   The formatted date. HTML entities in the format are decoded. An invalid format is logged and the date
 *   shown in the default format.
 */
function smarty_modifier_crmDate($dateString, ?string $dateFormat = NULL, bool $onlyTime = FALSE): string {
  if ($dateFormat !== NULL) {
    // A date format never contains HTML entities on purpose, but an HTML editor may have encoded ICU's quotes as '&#39;'.
    $dateFormat = html_entity_decode($dateFormat, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  }
  try {
    return Civi::format()->date($dateString, $onlyTime ? 'Time' : $dateFormat);
  }
  catch (CRM_Core_Exception $e) {
    // An invalid format shouldn't stop the template rendering.
    Civi::log()->warning('Invalid date format in template: {format}', ['format' => $dateFormat]);
    return Civi::format()->date($dateString);
  }
}
