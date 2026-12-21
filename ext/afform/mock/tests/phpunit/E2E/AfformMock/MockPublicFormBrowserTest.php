<?php

namespace E2E\AfformMock;

use Civi;

/**
 * Perform some tests against `mockPublicForm.aff.html`.
 *
 * This test uses Chrome and checks more high-level behaviors. For lower-level checks,
 * see MockPublicFormTest.
 *
 * @group e2e
 */
class MockPublicFormBrowserTest extends Civi\Test\MinkBase {

  protected $formName = 'mockPublicForm';

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->install(['org.civicrm.afform', 'org.civicrm.afform-mock'])
      ->apply();
  }

  /**
   * Create a contact with middle name "Donald". Use the custom form to change the middle
   * name to "Donny".
   *
   * @return void
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   * @throws \CRM_Core_Exception
   */
  public function testUpdateMiddleName() {
    $donny = $this->initializeTheodoreKerabatsos();
    $this->assertSame('Donald', $this->getContact($donny)['middle_name'], 'Middle name has original value');

    $session = $this->mink->getSession();
    $url = $this->renderToken('{form.mockPublicFormUrl}', $donny);
    $this->visit($url);

    $this->assertTrue($session->wait(10000, 'document.querySelector("input#middle-name-1")?.value === "Donald"'), 'Contact loaded');

    $middleName = $this->assertSession()->elementExists('css', 'input#middle-name-1');
    $this->assertSame('Donald', $middleName->getValue());
    $middleName->setValue('Donny');

    $submit = $this->assertSession()->elementExists('css', 'button.af-button.btn-primary');
    $submit->click();

    $this->assertTrue($session->wait(10000, '!!document.querySelector(".crm-status-box-outer.status-success")'), 'Form saved');

    $this->assertSame('Donny', $this->getContact($donny)['middle_name'], 'Middle name has been updated');
  }

  protected function renderToken(string $token, int $cid): string {
    $tp = new \Civi\Token\TokenProcessor(\Civi::dispatcher(), []);
    $tp->addRow()->context('contactId', $cid);
    $tp->addMessage('example', $token, 'text/plain');
    $tp->evaluate();
    return $tp->getRow(0)->render('example');
  }

  protected function initializeTheodoreKerabatsos(): int {
    $record = [
      'contact_type' => 'Individual',
      'first_name' => 'Theodore',
      'middle_name' => 'Donald',
      'last_name' => 'Kerabatsos',
      'external_identifier' => __CLASS__,
    ];
    $contact = \Civi\Api4\Contact::save(FALSE)
      ->setRecords([$record])
      ->setMatch(['external_identifier'])
      ->execute();
    return $contact[0]['id'];
  }

  /**
   * @param int $contactId
   * @return string
   * @throws \CRM_Core_Exception
   */
  protected function getContact(int $contactId): array {
    return Civi\Api4\Contact::get(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addSelect('id', 'first_name', 'middle_name', 'last_name')
      ->execute()
      ->single();
  }

}
