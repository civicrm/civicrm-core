<?php

namespace Civi\Core;

use Brick\Money\Money;
use Brick\Math\RoundingMode;
use Civi;
use CRM_Core_Config;
use CRM_Core_I18n;
use CRM_Utils_Constant;
use CRM_Utils_Money;
use IntlDateFormatter;
use NumberFormatter;
use Brick\Money\Context\AutoContext;

/**
 * Class Paths
 * @package Civi\Core
 * @service format
 *
 * This class provides standardised formatting
 */
class Format extends \Civi\Core\Service\AutoService {

  /**
   * Get formatted money
   *
   * @param string|int|float|BigDecimal $amount
   * @param string|null $currency
   *   Currency, defaults to site currency if not provided.
   * @param string|null $locale
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function money($amount, ?string $currency = NULL, ?string $locale = NULL): string {
    if (($amount = $this->checkAndConvertAmount($amount)) === '') {
      return '';
    }
    if (!$currency) {
      $currency = Civi::settings()->get('defaultCurrency');
    }
    $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
    // Casting to string for all possible types loses the precision advantages of brick/money. Do not copy this pattern.
    $money = Money::of((string) $amount, $currencyObject, NULL, RoundingMode::HALF_UP);
    $formatter = $this->getMoneyFormatter($currency, $locale);
    return $money->formatWith($formatter);
  }

  /**
   * Get a formatted number.
   *
   * @param string|int|float|Money $amount
   *   Amount in a machine money format.
   * @param string|null $locale
   * @param array $attributes
   *   Additional values supported by NumberFormatter
   *   https://www.php.net/manual/en/class.numberformatter.php
   *   By default this will set it to round to 8 places and not
   *   add any padding.
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  public function number($amount, ?string $locale = NULL, array $attributes = [
    NumberFormatter::MIN_FRACTION_DIGITS => 0,
    NumberFormatter::MAX_FRACTION_DIGITS => 8,
  ]): string {
    if (($amount = $this->checkAndConvertAmount($amount)) === '') {
      return '';
    }
    $formatter = $this->getMoneyFormatter(NULL, $locale, NumberFormatter::DECIMAL, $attributes);
    return $formatter->format($amount);
  }

  /**
   * Get a number formatted with rounding expectations derived from the currency.
   *
   * @param string|float|int $amount
   * @param string $currency
   * @param string|null $locale
   *
   * @return string
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function moneyNumber($amount, string $currency, $locale = NULL): string {
    if (($amount = $this->checkAndConvertAmount($amount)) === '') {
      return '';
    }
    $formatter = $this->getMoneyFormatter($currency, $locale, NumberFormatter::DECIMAL);
    $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
    // Casting to string for all possible types loses the precision advantages of brick/money. Do not copy this pattern.
    return Money::of((string) $amount, $currencyObject, NULL, RoundingMode::HALF_UP)->formatWith($formatter);
  }

  /**
   * Get a number formatted to a machine format with padded decimal places.
   *
   * This is intended to be a machine-friendly format that is also suitable
   * for sending out to other systems that might expect 2 digits after the
   * decimal point.
   *
   * Most currencies format to 2 decimal places so the default of 'USD' will
   * achieve that.
   *
   * For example an input of 1000.1 will return 1000.10.
   *
   * This will ensure that
   *
   * @param string|float|int $amount
   * @param string $currency
   *
   * @return string
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function machineMoney($amount, string $currency = 'USD'): string {
    $formatter = $this->getMoneyFormatter($currency, 'en_US', NumberFormatter::DECIMAL, [NumberFormatter::GROUPING_USED => FALSE]);
    $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
    // Casting to string for all possible types loses the precision advantages of brick/money. Do not copy this pattern.
    return Money::of((string) $amount, $currencyObject, NULL, RoundingMode::HALF_UP)->formatWith($formatter);
  }

  /**
   * Get a money value with formatting but not rounding.
   *
   * @param string|float|int $amount
   * @param string|null $currency
   * @param string|null $locale
   *
   * @return string
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function moneyLong($amount, ?string $currency, ?string $locale): string {
    if (($amount = $this->checkAndConvertAmount($amount)) === '') {
      return '';
    }
    $formatter = $this->getMoneyFormatter($currency, $locale, NumberFormatter::CURRENCY, [
      NumberFormatter::MAX_FRACTION_DIGITS => 9,
    ]);
    $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
    // Casting to string for all possible types loses the precision advantages of brick/money. Do not copy this pattern.
    $money = Money::of((string) $amount, $currencyObject, new AutoContext());
    return $money->formatWith($formatter);
  }

  /**
   * Get a number with minimum decimal places based on the currency but no rounding.
   *
   * @param string|float|int $amount
   * @param string|null $currency
   * @param string|null $locale
   *
   * @return string
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function moneyNumberLong($amount, ?string $currency, ?string $locale): string {
    if (($amount = $this->checkAndConvertAmount($amount)) === '') {
      return '';
    }
    $formatter = $this->getMoneyFormatter($currency, $locale, NumberFormatter::DECIMAL, [
      NumberFormatter::MAX_FRACTION_DIGITS => 9,
    ]);
    $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
    // Casting to string for all possible types loses the precision advantages of brick/money. Do not copy this pattern.
    $money = Money::of((string) $amount, $currencyObject, new AutoContext());
    return $money->formatWith($formatter);
  }

  /**
   * Should we use the configured thousand & decimal separators.
   *
   * Historically, separators were configured with system-settings, but this is problematic
   * when you have multiple locales with divergent separator rules (eg en_GB / fr_FR).
   * The goal is to transition to locale-based-separators instead of setting-based-separators;
   * but for now, we only switch if there's an opt-in flag.
   */
  protected function isUseSeparatorSettings(): bool {
    // If system enables `format_locale`, then abide the specified locale (regardless of old separator settings).
    // If system enables IGNORE_SEPARATOR_CONFIG, then abide the active locale's spec (regardless of old separator settings).
    // If system enables `partial_locales`, then abide active locale's spec (regardless of old separator settings).
    return !Civi::settings()->get('format_locale')
      && !CRM_Utils_Constant::value('IGNORE_SEPARATOR_CONFIG')
      && !Civi::settings()->get('partial_locales');
  }

  /**
   * Get the cached money formatter.
   *
   * @param string|null $currency
   * @param string|null $locale
   * @param int $style
   *   See https://www.php.net/manual/en/class.numberformatter.php#intl.numberformatter-constants
   * @param array $attributes
   *   See https://www.php.net/manual/en/class.numberformatter.php#intl.numberformatter-constants.unumberformatattribute
   *
   * @return \NumberFormatter
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  public function getMoneyFormatter(?string $currency = NULL, ?string $locale = NULL, int $style = NumberFormatter::CURRENCY, array $attributes = []): NumberFormatter {
    if (!$currency) {
      $currency = Civi::settings()->get('defaultCurrency');
    }
    if (!isset($locale)) {
      global $civicrmLocale;
      $locale = $civicrmLocale->moneyFormat ?? (Civi::settings()->get('format_locale') ?? CRM_Core_I18n::getLocale());
    }

    $cacheKey = __CLASS__ . $currency . '_' . $locale . '_' . $style . (!empty($attributes) ? md5(json_encode($attributes)) : '');
    if (!isset(\Civi::$statics[$cacheKey])) {
      $formatter = new NumberFormatter($locale, $style);

      $currencyObject = CRM_Utils_Money::getCurrencyObject($currency);
      if (!isset($attributes[NumberFormatter::MIN_FRACTION_DIGITS])) {
        $attributes[NumberFormatter::MIN_FRACTION_DIGITS] = $currencyObject->getDefaultFractionDigits();
      }
      if (!isset($attributes[NumberFormatter::MAX_FRACTION_DIGITS])) {
        $attributes[NumberFormatter::MAX_FRACTION_DIGITS] = $currencyObject->getDefaultFractionDigits();
      }

      foreach ($attributes as $attribute => $value) {
        $formatter->setAttribute($attribute, $value);
      }
      if ($locale === CRM_Core_I18n::getLocale() && $this->isUseSeparatorSettings()) {
        $formatter->setSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL, CRM_Core_Config::singleton()->monetaryThousandSeparator);
        $formatter->setSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL, CRM_Core_Config::singleton()->monetaryDecimalPoint);
      }
      \Civi::$statics[$cacheKey] = $formatter;
    }
    return \Civi::$statics[$cacheKey];
  }

  /**
   * Since the input can be various data types and values, we need to handle
   * them before passing on to the Brick libraries which would throw exceptions
   * for ones that we are ok just converting to the empty string.
   *
   * @param string|int|float|BigDecimal $amount
   * @return string
   *   Either the empty string if an empty-ish value, or the original amount as a string.
   * @throws \CRM_Core_Exception
   */
  private function checkAndConvertAmount($amount): string {
    // Empty value => empty string
    // FALSE should be an error but some smarty variables are filled with FALSE to avoid ENOTICES.
    if (is_null($amount) || $amount === '' || $amount === FALSE) {
      return '';
    }
    // Verify the amount is a number or numeric string/object.
    // We cast to string because it can be a BigDecimal object.
    if ($amount === TRUE || !is_numeric((string) $amount)) {
      throw new \CRM_Core_Exception('Invalid value for type money');
    }
    return (string) $amount;
  }

  /**
   * Format a date for display.
   *
   * The format can be:
   *  - NULL or '': a configured format chosen from the shape of the value (date, date and time, etc.);
   *  - the name of a configured format: 'Datetime', 'Full', 'Partial', 'Time', 'Year',
   *    'FinancialBatch' or 'shortdate', or its setting name, e.g. 'dateformatFull';
   *  - 'Timestamp': the unix timestamp;
   *  - a strftime-style format, i.e. one containing '%', e.g. '%B %E%f, %Y';
   *  - an ICU date style: 'full', 'long', 'medium' or 'short'. The locale decides the
   *    order and punctuation, e.g. 'Wednesday, October 21, 2026' or 'mercredi 21 octobre 2026';
   *  - anything else is an ICU pattern, e.g. 'EEEE d MMMM y'. See
   *    https://unicode-org.github.io/icu/userguide/format_parse/datetime/#datetime-format-syntax
   *
   * A configured format can itself hold strftime-style codes or an ICU style or pattern.
   *
   * Date strings and timestamps are shown in the default timezone. A DateTimeInterface
   * is shown in its own timezone.
   *
   * @api
   *
   * @param string|int|\DateTimeInterface|null $date
   *   e.g. '2026-10-21 09:30:00', '20261021093000', a unix timestamp, or a date object.
   * @param string|null $format
   * @param string|null $locale
   *   Used for ICU styles and patterns. Defaults to the current locale.
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   *   If the ICU pattern is invalid.
   */
  public function date($date, ?string $format = NULL, ?string $locale = NULL): string {
    if (!$date) {
      return '';
    }
    if ($format === 'Timestamp') {
      $dateTime = $this->toDateTime($date);
      return $dateTime ? (string) $dateTime->getTimestamp() : '';
    }
    $settingName = $this->getDateFormatSettingName($format);
    if ($settingName) {
      $format = Civi::settings()->get($settingName);
    }
    if (!$format) {
      $format = $this->getDefaultDateFormat($date);
    }
    if (!$format || str_contains($format, '%')) {
      return $this->strftimeDate($date, (string) $format);
    }
    return $this->icuDate($date, $format, $locale);
  }

  /**
   * @internal
   *
   * @param string|null $format
   *
   * @return string|null
   *   The setting holding the named format, if $format is the name of one.
   */
  private function getDateFormatSettingName(?string $format): ?string {
    $names = ['Datetime', 'Full', 'Partial', 'Time', 'Year', 'FinancialBatch', 'shortdate'];
    if (in_array($format, $names, TRUE)) {
      return 'dateformat' . $format;
    }
    if ($format && str_starts_with($format, 'dateformat') && in_array(substr($format, strlen('dateformat')), $names, TRUE)) {
      return $format;
    }
    return NULL;
  }

  /**
   * Get the configured format that best fits the value: date and time, date, month or year.
   *
   * @internal
   *
   * @param string|int|\DateTimeInterface $date
   *
   * @return string
   */
  private function getDefaultDateFormat($date): string {
    $dateString = $this->toDateString($date);
    if (str_contains($dateString, '-')) {
      $month = (int) substr($dateString, 5, 2);
      $day = (int) substr($dateString, 8, 2);
    }
    else {
      $month = (int) substr($dateString, 4, 2);
      $day = (int) substr($dateString, 6, 2);
    }
    if (strlen($dateString) > 10) {
      $settingName = 'dateformatDatetime';
    }
    elseif ($day > 0) {
      $settingName = 'dateformatFull';
    }
    elseif ($month > 0) {
      $settingName = 'dateformatPartial';
    }
    else {
      $settingName = 'dateformatYear';
    }
    return (string) Civi::settings()->get($settingName);
  }

  /**
   * Format a date using strftime-style codes.
   *
   * %A - full day name ('Sunday'..'Saturday')
   * %a - abbreviated day name ('Sun'..'Sat')
   * %b - abbreviated month name ('Jan'..'Dec')
   * %B - full month name ('January'..'December')
   * %d - day of the month, 0-padded ('01'..'31')
   * %e - day of the month, blank-padded (' 1'..'31')
   * %E - day of the month ('1'..'31')
   * %f - English ordinal suffix for the day of the month ('st', 'nd', 'rd', 'th')
   * %H - hour in 24-hour format, 0-padded ('00'..'23')
   * %h, %I - hour in 12-hour format, 0-padded ('01'..'12')
   * %k - hour in 24-hour format, blank-padded (' 0'..'23')
   * %l - hour in 12-hour format, blank-padded (' 1'..'12')
   * %m - month, 0-padded ('01'..'12')
   * %M, %i - minute, 0-padded ('00'..'59')
   * %p - lowercase ante/post meridiem ('am', 'pm')
   * %P - uppercase ante/post meridiem ('AM', 'PM')
   * %s, %S - second, 0-padded ('00'..'59')
   * %Y - year including the century ('2005')
   * %y - two-digit year ('05')
   * %Z - timezone abbreviation ('PST')
   * %D - same as '%m/%d/%y'
   *
   * @internal
   *
   * @param string|int|\DateTimeInterface $date
   * @param string $format
   *
   * @return string
   */
  private function strftimeDate($date, string $format): string {
    $dateString = $this->toDateString($date);
    if (\CRM_Utils_System::isNull($dateString)) {
      return '';
    }
    $format = str_replace('%D', '%m/%d/%y', $format);

    if (str_contains($dateString, '-')) {
      $year = (int) substr($dateString, 0, 4);
      $month = (int) substr($dateString, 5, 2);
      $day = (int) substr($dateString, 8, 2);
      $hour24 = (int) substr($dateString, 11, 2);
      $minute = (int) substr($dateString, 14, 2);
      $second = (int) substr($dateString, 17, 2);
    }
    else {
      $year = (int) substr($dateString, 0, 4);
      $month = (int) substr($dateString, 4, 2);
      $day = (int) substr($dateString, 6, 2);
      $hour24 = (int) substr($dateString, 8, 2);
      $minute = (int) substr($dateString, 10, 2);
      $second = (int) substr($dateString, 12, 2);
    }

    $dayInt = date('w', strtotime($dateString));

    if ($day % 10 == 1 && $day != 11) {
      $suffix = 'st';
    }
    elseif ($day % 10 == 2 && $day != 12) {
      $suffix = 'nd';
    }
    elseif ($day % 10 == 3 && $day != 13) {
      $suffix = 'rd';
    }
    else {
      $suffix = 'th';
    }

    if ($hour24 < 12) {
      $hour12 = $hour24 == 0 ? 12 : $hour24;
      $type = 'AM';
    }
    else {
      $hour12 = $hour24 == 12 ? 12 : $hour24 - 12;
      $type = 'PM';
    }

    return strtr($format, [
      '%A' => \CRM_Utils_Date::getFullWeekdayNames()[$dayInt] ?? NULL,
      '%a' => \CRM_Utils_Date::getAbbrWeekdayNames()[$dayInt] ?? NULL,
      '%b' => \CRM_Utils_Date::getAbbrMonthNames()[$month] ?? NULL,
      '%B' => \CRM_Utils_Date::getFullMonthNames()[$month] ?? NULL,
      '%d' => $day > 9 ? $day : '0' . $day,
      '%e' => $day > 9 ? $day : ' ' . $day,
      '%E' => $day,
      '%f' => $suffix,
      '%H' => $hour24 > 9 ? $hour24 : '0' . $hour24,
      '%h' => $hour12 > 9 ? $hour12 : '0' . $hour12,
      '%I' => $hour12 > 9 ? $hour12 : '0' . $hour12,
      '%k' => $hour24 > 9 ? $hour24 : ' ' . $hour24,
      '%l' => $hour12 > 9 ? $hour12 : ' ' . $hour12,
      '%m' => $month > 9 ? $month : '0' . $month,
      '%M' => $minute > 9 ? $minute : '0' . $minute,
      '%i' => $minute > 9 ? $minute : '0' . $minute,
      '%p' => strtolower($type),
      '%P' => $type,
      '%Y' => $year,
      '%y' => substr($year, 2),
      '%s' => str_pad($second, 2, 0, STR_PAD_LEFT),
      '%S' => str_pad($second, 2, 0, STR_PAD_LEFT),
      '%Z' => date('T', strtotime($dateString)),
    ]);
  }

  /**
   * @internal
   *
   * @param string|int|\DateTimeInterface $date
   *
   * @return string
   *   e.g. '2026-10-21 09:30:00', or the string as given.
   */
  private function toDateString($date): string {
    if ($date instanceof \DateTimeInterface) {
      return $date->format('Y-m-d H:i:s');
    }
    if (is_int($date)) {
      return date('Y-m-d H:i:s', $date);
    }
    return (string) $date;
  }

  /**
   * @internal
   *
   * @param string|int|\DateTimeInterface $date
   * @param string $format
   *   An ICU date style or pattern.
   * @param string|null $locale
   *
   * @return string
   *
   * @throws \CRM_Core_Exception
   */
  private function icuDate($date, string $format, ?string $locale): string {
    $dateTime = $this->toDateTime($date);
    if (!$dateTime) {
      return '';
    }
    $styles = [
      'full' => IntlDateFormatter::FULL,
      'long' => IntlDateFormatter::LONG,
      'medium' => IntlDateFormatter::MEDIUM,
      'short' => IntlDateFormatter::SHORT,
    ];
    if (!isset($styles[$format]) && !$this->isValidIcuPattern($format)) {
      throw new \CRM_Core_Exception('Invalid date format: ' . $format);
    }
    try {
      $formatter = new IntlDateFormatter(
        $locale ?: CRM_Core_I18n::getLocale(),
        $styles[$format] ?? IntlDateFormatter::NONE,
        IntlDateFormatter::NONE,
        $dateTime->getTimezone(),
        IntlDateFormatter::GREGORIAN,
        isset($styles[$format]) ? NULL : $format
      );
    }
    catch (\IntlException | \ValueError $e) {
      throw new \CRM_Core_Exception('Invalid date format: ' . $format);
    }
    $formatted = $formatter->format($dateTime);
    if ($formatted === FALSE) {
      throw new \CRM_Core_Exception('Invalid date format: ' . $format);
    }
    return $formatted;
  }

  /**
   * Is every letter in the pattern an ICU date field or quoted text?
   *
   * ICU versions differ on an unknown letter: some reject the pattern, others
   * leave the letter out of the output. So it is checked here.
   *
   * @internal
   *
   * @param string $pattern
   *
   * @return bool
   */
  private function isValidIcuPattern(string $pattern): bool {
    // Quoted text is output as it is; '' is a literal quote.
    $unquoted = preg_replace("/'[^']*'/", '', $pattern);
    if (str_contains($unquoted, "'")) {
      return FALSE;
    }
    $nonFieldLetters = preg_replace('/[GyYuUrQqMLlwWdDFgEecabBhHkKmsSAzZOvVXx]/', '', $unquoted);
    return !preg_match('/[A-Za-z]/', $nonFieldLetters);
  }

  /**
   * @internal
   *
   * @param string|int|\DateTimeInterface $date
   *
   * @return \DateTimeInterface|null
   *   NULL if the value can't be read as a date.
   */
  private function toDateTime($date): ?\DateTimeInterface {
    if ($date instanceof \DateTimeInterface) {
      return $date;
    }
    $timezone = new \DateTimeZone(date_default_timezone_get());
    if (is_int($date)) {
      return (new \DateTime('@' . $date))->setTimezone($timezone);
    }
    $compactFormats = [
      '/^\d{14}$/' => '!YmdHis',
      '/^\d{8}$/' => '!Ymd',
      '/^\d{4}$/' => '!Y',
    ];
    foreach ($compactFormats as $regex => $compactFormat) {
      if (preg_match($regex, $date)) {
        return \DateTime::createFromFormat($compactFormat, $date, $timezone) ?: NULL;
      }
    }
    try {
      return new \DateTime($date, $timezone);
    }
    catch (\Exception $e) {
      return NULL;
    }
  }

}
