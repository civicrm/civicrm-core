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

namespace Civi\Core;

use Civi;
use CiviUnitTestCase;

/**
 * Class MoneyTest
 *
 * @package Civi\Core
 * @group headless
 * @group locale
 */
class FormatTest extends CiviUnitTestCase {

  /**
   * Money Locale Format Cases
   */
  public static function localeMoneyTestCases(): array {
    $cases = [];
    $cases['en_US_USD'] = [
      [
        'amount' => '1234.56',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$1,234.56',
        'money_number' => '1,234.56',
        'money_number_long' => '1,234.56',
        'number' => '1,234.56',
        'money_long' => '$1,234.56',
      ],
    ];
    $cases['en_US_USD_long'] = [
      [
        'amount' => '1234.56700',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$1,234.57',
        'money_number' => '1,234.57',
        'money_number_long' => '1,234.567',
        'number' => '1,234.567',
        'money_long' => '$1,234.567',
      ],
    ];
    $cases['en_US_USD_pad'] = [
      [
        'amount' => '1234.50',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$1,234.50',
        'money_number' => '1,234.50',
        'money_number_long' => '1,234.50',
        'number' => '1,234.5',
        'money_long' => '$1,234.50',
      ],
    ];
    $cases['en_US_EUR'] = [
      [
        'amount' => '1234.56',
        'locale' => 'en_US',
        'currency' => 'EUR',
        'money' => '€1,234.56',
        'money_number' => '1,234.56',
        'number' => '1,234.56',
        'money_long' => '€1,234.56',
        'money_number_long' => '1,234.56',
      ],
    ];
    $cases['en_US_EUR_long'] = [
      [
        'amount' => '1234.56700',
        'locale' => 'en_US',
        'currency' => 'EUR',
        'money' => '€1,234.57',
        'money_number' => '1,234.57',
        'number' => '1,234.567',
        'money_long' => '€1,234.567',
        'money_number_long' => '1,234.567',
      ],
    ];
    $cases['en_US_EUR_pad'] = [
      [
        'amount' => '1234.5',
        'locale' => 'en_US',
        'currency' => 'EUR',
        'money' => '€1,234.50',
        'money_number' => '1,234.50',
        'number' => '1,234.5',
        'money_long' => '€1,234.50',
        'money_number_long' => '1,234.50',
      ],
    ];
    $cases['fr_FR_EUR'] = [
      [
        'amount' => '1234.56',
        'locale' => 'fr_FR',
        'currency' => 'EUR',
        'money' => '1 234,56 €',
        'money_number' => '1 234,56',
        'number' => '1 234,56',
        'money_long' => '1 234,56 €',
        'money_number_long' => '1 234,56',
      ],
    ];
    $cases['fr_FR_EUR_long'] = [
      [
        'amount' => '1234.56700',
        'locale' => 'fr_FR',
        'currency' => 'EUR',
        'money' => '1 234,57 €',
        'money_number' => '1 234,57',
        'number' => '1 234,567',
        'money_long' => '1 234,567 €',
        'money_number_long' => '1 234,567',
      ],
    ];
    $cases['fr_FR_EUR_pad'] = [
      [
        'amount' => '1234.50',
        'locale' => 'fr_FR',
        'currency' => 'EUR',
        'money' => '1 234,50 €',
        'money_number' => '1 234,50',
        'number' => '1 234,5',
        'money_long' => '1 234,50 €',
        'money_number_long' => '1 234,50',
      ],
    ];
    $cases['ar_EG_KWD'] = [
      [
        'amount' => '1234.56',
        'locale' => 'ar_EG',
        'currency' => 'KWD',
        'money' => '١٬٢٣٤٫٥٦٠ د.ك.‏',
        'money_number' => '١٬٢٣٤٫٥٦٠',
        'number' => '١٬٢٣٤٫٥٦',
        'money_long' => '١٬٢٣٤٫٥٦٠ د.ك.‏',
        'money_number_long' => '١٬٢٣٤٫٥٦٠',
      ],
    ];
    $cases['ar_EG_KWD_long'] = [
      [
        'amount' => '1234.56710',
        'locale' => 'ar_EG',
        'currency' => 'KWD',
        'money' => '١٬٢٣٤٫٥٦٧ د.ك.‏',
        'money_number' => '١٬٢٣٤٫٥٦٧',
        'number' => '١٬٢٣٤٫٥٦٧١',
        'money_long' => '١٬٢٣٤٫٥٦٧١ د.ك.‏',
        'money_number_long' => '١٬٢٣٤٫٥٦٧١',
      ],
    ];
    $cases['ar_EG_KWD_pad'] = [
      [
        'amount' => '1234.56',
        'locale' => 'ar_EG',
        'currency' => 'KWD',
        'money' => '١٬٢٣٤٫٥٦٠ د.ك.‏',
        'money_number' => '١٬٢٣٤٫٥٦٠',
        'number' => '١٬٢٣٤٫٥٦',
        'money_long' => '١٬٢٣٤٫٥٦٠ د.ك.‏',
        'money_number_long' => '١٬٢٣٤٫٥٦٠',
      ],
    ];
    $cases['en_US_KWD'] = [
      [
        'amount' => '1234.56',
        'locale' => 'fr_FR',
        'currency' => 'KWD',
        'money' => '1 234,560 KWD',
        'money_number' => '1 234,560',
        'number' => '1 234,56',
        'money_long' => '1 234,560 KWD',
        'money_number_long' => '1 234,560',
      ],
    ];
    $cases['fr_FR_KWD_long'] = [
      [
        'amount' => '1234.5678000',
        'locale' => 'fr_FR',
        'currency' => 'KWD',
        'money' => '1 234,568 KWD',
        'money_number' => '1 234,568',
        'number' => '1 234,5678',
        'money_long' => '1 234,5678 KWD',
        'money_number_long' => '1 234,5678',
      ],
    ];
    $cases['en_US_KWD_pad'] = [
      [
        'amount' => '1234.5',
        'locale' => 'fr_FR',
        'currency' => 'KWD',
        'money' => '1 234,500 KWD',
        'money_number' => '1 234,500',
        'number' => '1 234,5',
        'money_long' => '1 234,500 KWD',
        'money_number_long' => '1 234,500',
      ],
    ];
    $cases['en_US_USD_blank'] = [
      [
        'amount' => '',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '',
        'money_number' => '',
        'money_number_long' => '',
        'number' => '',
        'money_long' => '',
      ],
    ];
    $cases['en_US_USD_null'] = [
      [
        'amount' => NULL,
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '',
        'money_number' => '',
        'money_number_long' => '',
        'number' => '',
        'money_long' => '',
      ],
    ];
    $cases['en_US_USD_0_int'] = [
      [
        'amount' => 0,
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$0.00',
        'money_number' => '0.00',
        'money_number_long' => '0.00',
        'number' => '0',
        'money_long' => '$0.00',
      ],
    ];
    $cases['en_US_USD_0_float'] = [
      [
        'amount' => 0.0,
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$0.00',
        'money_number' => '0.00',
        'money_number_long' => '0.00',
        'number' => '0',
        'money_long' => '$0.00',
      ],
    ];
    $cases['en_US_USD_0_string'] = [
      [
        'amount' => '0',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$0.00',
        'money_number' => '0.00',
        'money_number_long' => '0.00',
        'number' => '0',
        'money_long' => '$0.00',
      ],
    ];
    $cases['en_US_USD_0_string2'] = [
      [
        'amount' => '0.00',
        'locale' => 'en_US',
        'currency' => 'USD',
        'money' => '$0.00',
        'money_number' => '0.00',
        'money_number_long' => '0.00',
        'number' => '0',
        'money_long' => '$0.00',
      ],
    ];
    $cases['en_US_ZMK'] = [
      [
        'amount' => '1234.56',
        'locale' => 'en_US',
        'currency' => 'ZMK',
        'money' => 'ZMK 1,234.56',
        'money_number' => '1,234.56',
        'money_number_long' => '1,234.56',
        'number' => '1,234.56',
        'money_long' => 'ZMK 1,234.56',
      ],
    ];
    return $cases;
  }

  /**
   * @dataProvider localeMoneyTestCases
   */
  public function testMoneyAndNumbers(array $testData): void {
    $this->assertL10nEquals($testData['money'], Civi::format()->money($testData['amount'], $testData['currency'], $testData['locale']));
    $this->assertL10nEquals($testData['money_number'], Civi::format()->moneyNumber($testData['amount'], $testData['currency'], $testData['locale']));
    $this->assertL10nEquals($testData['number'], Civi::format()->number($testData['amount'], $testData['locale']));
    $this->assertL10nEquals($testData['money_long'], Civi::format()->moneyLong($testData['amount'], $testData['currency'], $testData['locale']));
    $this->assertL10nEquals($testData['money_number_long'], Civi::format()->moneyNumberLong($testData['amount'], $testData['currency'], $testData['locale']));
  }

  private ?string $originalTimezone = NULL;

  public function tearDown(): void {
    if ($this->originalTimezone) {
      date_default_timezone_set($this->originalTimezone);
    }
    parent::tearDown();
  }

  private function setTimezone(string $timezone): void {
    $this->originalTimezone ??= date_default_timezone_get();
    date_default_timezone_set($timezone);
  }

  /**
   * Named and strftime formats keep their existing output.
   */
  public function testDateLegacyFormats(): void {
    $date = '2026-10-21 09:30:00';
    $this->assertSame('Wednesday 21st October 2026', Civi::format()->date($date, '%A %E%f %B %Y'));
    $this->assertSame(\CRM_Utils_Date::customFormat($date, Civi::settings()->get('dateformatFull')), Civi::format()->date($date, 'Full'));
    $this->assertSame(Civi::format()->date($date, 'Full'), Civi::format()->date($date, 'dateformatFull'));
    $this->assertSame(\CRM_Utils_Date::customFormat($date), Civi::format()->date($date));
    $this->assertSame(\CRM_Utils_Date::customFormat($date), Civi::format()->date($date, '0'));
    $this->assertSame((string) strtotime($date), Civi::format()->date($date, 'Timestamp'));
    $this->assertSame('Wednesday', Civi::format()->date(new \DateTime($date), '%A'));
    $this->assertSame('', Civi::format()->date('', 'Full'));
    $this->assertSame('', Civi::format()->date(NULL, 'EEEE'));
  }

  /**
   * A configured format can hold strftime-style codes or an ICU pattern.
   */
  public function testDateConfiguredFormats(): void {
    $cleanup = \CRM_Utils_AutoClean::swapSettings([
      'dateformatFull' => '%A %E %B',
      'dateformatPartial' => 'MMMM y',
    ]);
    $this->assertSame('Wednesday 21 October', Civi::format()->date('2026-10-21', 'Full'));
    $this->assertSame('Wednesday 21 October', Civi::format()->date('2026-10-21', 'dateformatFull'));
    $this->assertSame('October 2026', Civi::format()->date('2026-10-21', 'Partial'));
  }

  /**
   * The deprecated customFormat() goes through Civi::format()->date(), so ICU settings work for its callers too.
   */
  public function testCustomFormatUsesIcuSetting(): void {
    $cleanup = \CRM_Utils_AutoClean::swapSettings(['dateformatFull' => 'EEEE d MMMM y']);
    $this->assertSame('Wednesday 21 October 2026', \CRM_Utils_Date::customFormat('2026-10-21'));
    $this->assertSame('Wednesday 21 October 2026', \CRM_Utils_Date::customFormat('2026-10-21', Civi::settings()->get('dateformatFull')));
    $this->assertSame('Wednesday 21 October 2026', \CRM_Utils_Date::customFormat('20261021', NULL, ['d']));
    $this->assertSame('Wednesday 21 October 2026', \CRM_Utils_Date::formatDateOnlyLong('2026-10-21'));
  }

  public static function icuDateCases(): array {
    return [
      'en_US full' => ['en_US', 'full', 'Wednesday, October 21, 2026'],
      'en_US long' => ['en_US', 'long', 'October 21, 2026'],
      'en_US medium' => ['en_US', 'medium', 'Oct 21, 2026'],
      'en_US short' => ['en_US', 'short', '10/21/26'],
      'fr_FR full' => ['fr_FR', 'full', 'mercredi 21 octobre 2026'],
      'en_US pattern' => ['en_US', 'EEEE d MMMM y', 'Wednesday 21 October 2026'],
      'fr_FR pattern' => ['fr_FR', 'EEEE d MMMM y', 'mercredi 21 octobre 2026'],
      'pl_PL month in a date' => ['pl_PL', 'd MMMM y', '21 października 2026'],
      'quoted literal' => ['en_US', "EEEE 'at' HH:mm", 'Wednesday at 09:30'],
    ];
  }

  /**
   * @dataProvider icuDateCases
   */
  public function testDateIcu(string $locale, string $format, string $expected): void {
    $this->assertSame($expected, Civi::format()->date('2026-10-21 09:30:00', $format, $locale));
  }

  /**
   * ICU formats use the current locale by default.
   */
  public function testDateIcuCurrentLocale(): void {
    $useLocale = \CRM_Utils_AutoClean::swapLocale('fr_FR');
    $this->assertSame('mercredi 21 octobre 2026', Civi::format()->date('2026-10-21', 'EEEE d MMMM y'));
  }

  /**
   * Date strings and timestamps are shown in the default timezone, date objects in their own.
   */
  public function testDateIcuTimezone(): void {
    $this->setTimezone('America/Los_Angeles');
    $this->assertSame('Saturday 23:59', Civi::format()->date('2026-10-31 23:59:00', 'EEEE HH:mm', 'en_US'));
    $this->assertSame('Sunday 00:00', Civi::format()->date('20261101000000', 'EEEE HH:mm', 'en_US'));
    $this->assertSame('Wednesday', Civi::format()->date('20261021', 'EEEE', 'en_US'));
    $this->assertSame('Saturday 23:59', Civi::format()->date(mktime(23, 59, 0, 10, 31, 2026), 'EEEE HH:mm', 'en_US'));
    $auckland = new \DateTime('2026-10-21 23:30:00', new \DateTimeZone('Pacific/Auckland'));
    $this->assertSame('Wednesday 23:30', Civi::format()->date($auckland, 'EEEE HH:mm', 'en_US'));
  }

  /**
   * The Smarty modifier and the token filter both dispatch through Civi::format()->date().
   */
  public function testCrmDateIcuInSmartyAndTokens(): void {
    \CRM_Core_Smarty::singleton()->assign('date', '2026-10-21 09:30:00');
    $this->assertSame('Wednesday 21 October 2026', \CRM_Utils_String::parseOneOffStringThroughSmarty('{$date|crmDate:"EEEE d MMMM y"}'));

    \CRM_Utils_Time::setTime('2026-10-21 09:30:00');
    $resetTime = \CRM_Utils_AutoClean::with(['CRM_Utils_Time', 'resetTime']);
    $processor = new \Civi\Token\TokenProcessor(\Civi::dispatcher(), ['controller' => __CLASS__, 'smarty' => FALSE]);
    $processor->addMessage('text', '{domain.now|crmDate:"EEEE d MMMM y"} / {domain.now|crmDate:"%A"} / {domain.now|crmDate:"\'le\' d"}', 'text/plain');
    $processor->addRow([]);
    $processor->addRow(['locale' => 'fr_FR']);
    $rendered = [];
    foreach ($processor->evaluate()->getRows() as $row) {
      $rendered[] = $row->render('text');
    }
    $this->assertSame(['Wednesday 21 October 2026 / Wednesday / le 21', 'mercredi 21 octobre 2026 / mercredi / le 21'], $rendered);
  }

  /**
   * A pattern with a letter that is not an ICU date field, or an unclosed quote, is rejected.
   *
   * @dataProvider getInvalidIcuPatterns
   */
  public function testDateInvalidIcuPatternThrows(string $pattern): void {
    $this->expectException(\CRM_Core_Exception::class);
    Civi::format()->date('2026-10-21 09:30:00', $pattern);
  }

  public static function getInvalidIcuPatterns(): array {
    return [
      'unknown letter' => ['EEEE t'],
      'unclosed quote' => ["EEEE 'at HH:mm"],
    ];
  }

  /**
   * An HTML editor may save ICU's quotes as entities; crmDate decodes them.
   */
  public function testCrmDateDecodesHtmlEntities(): void {
    \CRM_Core_Smarty::singleton()->assign('date', '2026-10-21 09:30:00');
    $this->assertSame('Wednesday at 09:30', \CRM_Utils_String::parseOneOffStringThroughSmarty('{$date|crmDate:"EEEE &#39;at&#39; HH:mm"}'));

    $this->assertSame([
      '<p>Wednesday at 09:30</p>',
      '<p>Wednesday at 09:30</p>',
    ], $this->renderDomainNowTokens([
      '<p>{domain.now|crmDate:"EEEE &#39;at&#39; HH:mm"}</p>',
      '<p>{domain.now|crmDate:"EEEE &apos;at&apos; HH:mm"}</p>',
    ], 'text/html'));
  }

  /**
   * An invalid format in a template or token falls back to the default format rather than stopping the message.
   */
  public function testCrmDateInvalidFormatFallsBackToDefault(): void {
    $expected = Civi::format()->date('2026-10-21 09:30:00');
    \CRM_Core_Smarty::singleton()->assign('date', '2026-10-21 09:30:00');
    $this->assertSame($expected, \CRM_Utils_String::parseOneOffStringThroughSmarty('{$date|crmDate:"EEEE t"}'));
    $this->assertSame([$expected], $this->renderDomainNowTokens(['{domain.now|crmDate:"EEEE t"}'], 'text/plain'));
  }

  /**
   * Render each message with {domain.now} at 2026-10-21 09:30:00.
   *
   * @param string[] $messages
   * @param string $format
   *
   * @return string[]
   */
  private function renderDomainNowTokens(array $messages, string $format): array {
    \CRM_Utils_Time::setTime('2026-10-21 09:30:00');
    $resetTime = \CRM_Utils_AutoClean::with(['CRM_Utils_Time', 'resetTime']);
    $processor = new \Civi\Token\TokenProcessor(\Civi::dispatcher(), ['controller' => __CLASS__, 'smarty' => FALSE]);
    foreach ($messages as $key => $message) {
      $processor->addMessage('message_' . $key, $message, $format);
    }
    $processor->addRow([]);
    $processor->evaluate();
    $row = $processor->getRow(0);
    return array_map(fn($key) => $row->render('message_' . $key), array_keys($messages));
  }

  /**
   * Assert that the two strings are equivalent.
   *
   * Strings may differ using invisible control-characters. To improve debugging of failures, give a hex dump.
   *
   * Specifically, the RLM character may vary in ways that don't seem to affect functionality. So we accept
   * some variation.
   *
   * @return void
   */
  protected function assertL10nEquals(string $expected, string $actual): void {
    $message = sprintf("\nExpected hex: %s\n  Actual hex: %s\n", bin2hex($expected), bin2hex($actual));

    $rlm = "\xE2\x80\x8F";
    if (str_starts_with($actual, $rlm) && str_ends_with($actual, $rlm)) {
      // (dev/core#6274) Different versions of icu (php-intl) disagree on whether to put RLM
      // at the head and/or tail of $actual. Unclear why. My guess is that RLMs are placed
      // defensively (to guard against edge-cases with mixed content; more RLMs <=> more defensive).
      // But for a normal page (consistent RTL or consistent LTR), then it's not so important?
      // In any case, upstream libraries vary in how defensively they use RLM,
      // and we don't have clear control over that.
      $actual = substr($actual, strlen($rlm));
    }
    $this->assertEquals($expected, $actual, $message);
  }

}
