<?php

use Civi\Test\FormTrait;

/**
 * Settings forms choose their settings group from the route that was authorised.
 *
 * @group headless
 */
class CRM_Admin_Form_SettingPageFilterTest extends CiviUnitTestCase {

  use FormTrait;

  protected function tearDown(): void {
    Civi::settings()->revert('show_events');
    Civi::settings()->revert('simple_mail_limit');
    parent::tearDown();
  }

  public function testSettingFormLoadsItsOwnGroup(): void {
    $defaults = $this->getSettingFormDefaults('CRM_Admin_Form_Setting_Mail', 'civicrm/admin/mail');
    $this->assertArrayHasKey('mailerBatchLimit', $defaults);
  }

  public function testSettingFormIgnoresExtraPathSegment(): void {
    $defaults = $this->getSettingFormDefaults('CRM_Admin_Form_Setting_Mail', 'civicrm/admin/mail/debug');
    $this->assertArrayNotHasKey('debug_enabled', $defaults);
    $this->assertArrayHasKey('mailerBatchLimit', $defaults);
  }

  public function testGenericFormLoadsItsOwnGroup(): void {
    $defaults = $this->getSettingFormDefaults('CRM_Admin_Form_Generic', 'civicrm/admin/setting/preferences/event');
    $this->assertArrayHasKey('show_events', $defaults);
  }

  public function testGenericFormIgnoresExtraPathSegment(): void {
    $defaults = $this->getSettingFormDefaults('CRM_Admin_Form_Generic', 'civicrm/admin/setting/preferences/event/debug');
    $this->assertArrayNotHasKey('backtrace', $defaults);
    $this->assertArrayHasKey('show_events', $defaults);
  }

  public function testExtraPathSegmentDoesNotSaveOtherGroup(): void {
    Civi::settings()->set('simple_mail_limit', 50);
    $this->getTestForm('CRM_Admin_Form_Generic', ['show_events' => 20, 'simple_mail_limit' => 77], ['q' => 'civicrm/admin/setting/preferences/event/smtp'])
      ->processForm();
    $this->assertEquals(50, Civi::settings()->get('simple_mail_limit'));
    $this->assertEquals(20, Civi::settings()->get('show_events'));
  }

  private function getSettingFormDefaults(string $formName, string $path): array {
    return $this->getTestForm($formName, [], ['q' => $path])
      ->processForm(\Civi\Test\FormWrapper::BUILT)
      ->getDefaultValues();
  }

}
