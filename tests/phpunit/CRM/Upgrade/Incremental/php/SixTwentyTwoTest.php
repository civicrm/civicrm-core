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
 * Tests for 6.22 upgrade logic.
 *
 * @group headless
 */
class CRM_Upgrade_Incremental_php_SixTwentyTwoTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  public function testSetPostUpgradeMessageWkhtmltopdfWarning(): void {
    $upgrader = new CRM_Upgrade_Incremental_php_SixTwentyTwo();

    // Neither setting set: no warning.
    $message = '';
    $upgrader->setPostUpgradeMessage($message, '6.22.alpha1');
    $this->assertSame('', $message);

    // wkhtmltopdfPath set in DB, weasyprint_path unset: warning shown.
    CRM_Core_DAO::executeQuery(
      "INSERT INTO civicrm_setting (name, value, domain_id, is_domain) VALUES ('wkhtmltopdfPath', %1, %2, 1)",
      [
        1 => [serialize('/usr/bin/wkhtmltopdf'), 'String'],
        2 => [CRM_Core_Config::domainID(), 'Integer'],
      ]
    );
    Civi::settings()->loadValues(TRUE);

    $message = '';
    $upgrader->setPostUpgradeMessage($message, '6.22.alpha1');
    $this->assertStringContainsString('wkhtmltopdf', $message);

    // Unrelated rev: no warning.
    $message = '';
    $upgrader->setPostUpgradeMessage($message, '6.22.0');
    $this->assertSame('', $message);

    // Both wkhtmltopdfPath and weasyprint_path set: no warning.
    $oldWeasyprint = Civi::settings()->get('weasyprint_path');
    Civi::settings()->updateConstant('weasyprint_path', '/usr/bin/weasyprint');
    try {
      $message = '';
      $upgrader->setPostUpgradeMessage($message, '6.22.alpha1');
      $this->assertSame('', $message);
    }
    finally {
      Civi::settings()->updateConstant('weasyprint_path', $oldWeasyprint);
    }
  }

}
