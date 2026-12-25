<?php

namespace E2E\Core;

/**
 * Evaluate the security of the Smarty configuration.
 *
 * Run this as E2E to test the Smarty security policy with the supported Smarty version.
 *
 * @package E2E\Core
 * @group e2e
 */
class SmartyStringTest extends \CiviEndToEndTestCase {

  /**
   * Test smarty syntax that should be allowed by the security policy
   *
   * @param $template
   * @param $expectedResult
   * @param array $templateVars
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @dataProvider allowedSmartyCallsProvider
   */
  public function testAllowedSmartyCalls($template, $expectedResult, $templateVars = []): void {
    $this->assertEquals($expectedResult, \CRM_Utils_String::parseOneOffStringThroughSmarty($template, $templateVars));
  }

  /**
   * Test smarty syntax that should be blocked by the security policy
   *
   * @param $template
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @dataProvider disallowedSmartyCallProviders
   */
  public function testDisallowedSmartyCalls($template): void {
    $this->expectException(\Exception::class);
    \CRM_Utils_String::parseOneOffStringThroughSmarty($template);
  }

  public static function allowedSmartyCallsProvider(): array {
    return [
      [
        '{if count($numbers) == 2}yes{else}no{/if}',
        'yes',
        ['numbers' => [1, 2]],
      ],
      [
        '{$text|nl2br}',
        "foo<br />\nbar",
        ['text' => "foo\nbar"],
      ],
      [
        '{assign var="foo" value="bar"}{$foo|crmUpper}',
        'BAR',
      ],
    ];
  }

  public static function disallowedSmartyCallProviders(): array {
    return [
      [
        "{if call_user_func(array('CRM_Utils_String', 'isAscii'), 'foo')}yes{else}no{/if}",
      ],
      [
        '{CRM_Core_DAO::singleValueQuery("SELECT name FROM civicrm_domain WHERE id = 1")}',
      ],
      [
        '{pow(2, 4)}',
      ],
      [
        '{php}echo "hi"{/php}',
      ],
      [
        // constants may include credentials, e.g. CIVICRM_DSN
        '{$smarty.const.CIVICRM_UF}',
      ],
      [
        // super-globals provide access e.g. to session cookies
        '{$smarty.server.PHP_SELF}',
      ],
      [
        '{crmAPI var="result" entity="Domain" action="getvalue" return="name" id=1}{$result}',
      ],
    ];
  }

}
