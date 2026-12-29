<?php

namespace Civi\Token;

/**
 * This class is a collection of token filter functions. For example, consider this message:
 *
 * "Hello {contact.first_name|upper}!"
 *
 * The "upper" filter corresponds to method `upper()`.
 *
 * All public methods should have the same signature (mixed $value, array $filter, string $format).
 */
class StandardFilters {

  /**
   * Convert to uppercase.
   *
   * @param mixed $value
   * @param array $filter
   *   The list of filter criteria, as requested in this template.
   * @param string $format
   *   The format of the active template ('text/plain' or 'text/html').
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   * @noinspection PhpUnusedParameterInspection
   */
  public static function upper($value, array $filter, string $format): string {
    switch ($format) {
      case 'text/plain':
        return mb_strtoupper($value);

      case 'text/html':
        return \CRM_Utils_XML::filterMarkupText((string) $value, 'mb_strtoupper');

      default:
        throw new \CRM_Core_Exception(sprintf('Filter %s does not support format %s', __FUNCTION__, $format));
    }
  }

  /**
   * Convert to lowercase.
   *
   * @param string $value
   * @param array $filter
   * @param string $format
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   * @noinspection PhpUnusedParameterInspection
   */
  public static function lower($value, array $filter, string $format): string {
    switch ($format) {
      case 'text/plain':
        return mb_strtolower($value);

      case 'text/html':
        return \CRM_Utils_XML::filterMarkupText((string) $value, 'mb_strtolower');

      default:
        throw new \CRM_Core_Exception(sprintf('Filter %s does not support format %s', __FUNCTION__, $format));
    }
  }

  /**
   * Convert to title case (each word is capitalized).
   *
   * The use of the verb 'capitalize' is to align with smarty
   * @see https://www.smarty.net/docsv2/en/language.modifiers.tpl#language.modifier.capitalize
   *
   * @param string $value
   * @param array $filter
   * @param string $format
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   * @noinspection PhpUnusedParameterInspection
   */
  public static function capitalize($value, array $filter, string $format): string {
    // Note that Smarty says capitalize equates to ucwords.
    // ucwords is not multibyte proof and this alternative messes a bit with
    // intentionally capitalization (DVD => Dvd) but the trade off seems OK.
    // https://gist.github.com/burakerdem/1007450
    switch ($format) {
      case 'text/plain':
        return mb_convert_case($value, MB_CASE_TITLE);

      case 'text/html':
        return \CRM_Utils_XML::filterMarkupText((string) $value, function($s) {
          return mb_convert_case($s, MB_CASE_TITLE);
        });

      default:
        throw new \CRM_Core_Exception(sprintf('Filter %s does not support format %s', __FUNCTION__, $format));
    }
  }

  /**
   * Convert to boolean.
   *
   * @param string $value
   * @param array $filter
   * @param string $format
   *
   * @return int
   * @noinspection PhpUnusedParameterInspection
   */
  public static function boolean($value, array $filter, string $format): int {
    return (int) ((bool) $value);
  }

  /**
   * Format a date.
   *
   * A date format never contains HTML entities on purpose, but an HTML editor may have encoded ICU's quotes
   * as `&#39;`, so the format is decoded first.
   * An invalid format is logged and the date shown in the default format, so one bad token doesn't stop a message.
   *
   * @param mixed $value
   * @param array $filter
   * @param string $format
   *
   * @return mixed
   */
  public static function crmDate($value, array $filter, string $format) {
    if ($value instanceof \DateTime) {
      $dateFormat = isset($filter[1]) ? html_entity_decode($filter[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : NULL;
      try {
        return \Civi::format()->date($value, $dateFormat);
      }
      catch (\CRM_Core_Exception $e) {
        \Civi::log()->warning('Invalid date format in token: {format}', ['format' => $dateFormat]);
        return \Civi::format()->date($value);
      }
    }
    if ($value === '') {
      return $value;
    }

    // I don't think this makes sense, but it matches the pre-refactor
    // behavior (where the old `switch()` block would fall-through to `case "default"`.
    return static::default($value, $filter, $format);
  }

  /**
   * Return value, falling back to default.
   *
   * @return mixed
   * @noinspection PhpUnusedParameterInspection
   */
  public static function default($value, array $filter, string $format) {
    if (!$value) {
      return $filter[1];
    }
    return $value;
  }

}
