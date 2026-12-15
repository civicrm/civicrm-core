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

use Civi\Api4\UFJoin;
use Civi\Test\ContributionPageTestTrait;
use Civi\Test\EventTestTrait;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\Invasive;

/**
 * Browser autofill on profile and billing fields.
 *
 * @group headless
 */
class CRM_Core_Form_AutofillTest extends CiviUnitTestCase {

  use ContributionPageTestTrait;
  use EventTestTrait;
  use FormTrait;

  public function setUp(): void {
    parent::setUp();
    Civi::settings()->set('form_autofill', TRUE);
  }

  public function tearDown(): void {
    Civi::settings()->revert('form_autofill');
    Civi::settings()->revert('form_autofill_cards');
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Sites keep the forms they had until they turn autofill on.
   */
  public function testNoAutofillByDefault(): void {
    Civi::settings()->revert('form_autofill');
    $form = $this->buildProfileForm();
    $this->assertNull($this->getAutocomplete($form, 'first_name'));
    $this->assertNull($form->getElement('email-' . $this->getLocationTypeID('Home'))->getAttribute('inputmode'));
    $billingLocationID = CRM_Core_BAO_LocationType::getBilling();
    $metadata = $this->dummyProcessorCreate()->getBillingAddressFieldsMetadata();
    $this->assertSame('off', $metadata['billing_first_name']['attributes']['autocomplete']);
    $this->assertArrayNotHasKey('autocomplete', $metadata["billing_country_id-$billingLocationID"]['extra']);
  }

  /**
   * The registrant gets autofill, the guests they register don't.
   */
  public function testEventRegistrantButNotGuestsGetAutofill(): void {
    $this->eventCreateUnpaid(['is_multiple_registrations' => TRUE, 'max_additional_participants' => 1]);
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [
      'first_name' => 'Kim',
      'last_name' => 'Reality',
      'email-Primary' => 'kim@example.org',
      'additional_participants' => 1,
    ], ['id' => $this->getEventID()])
      ->addSubsequentForm('CRM_Event_Form_Registration_AdditionalParticipant', [
        'first_name' => 'Pat',
        'last_name' => 'Guest',
        'email-Primary' => 'pat@example.org',
      ])
      ->processForm();

    $registrant = Invasive::get([$form, 'form']);
    $this->assertSame('given-name', $registrant->getElement('first_name')->getAttribute('autocomplete'));
    $this->assertSame('email', $registrant->getElement('email-Primary')->getAttribute('autocomplete'));
    $this->assertSame('email', $registrant->getElement('email-Primary')->getAttribute('inputmode'));
    $guest = Invasive::get([$form, 'subsequentForms'])['Participant_1'];
    $this->assertNull($guest->getElement('first_name')->getAttribute('autocomplete'));
    $this->assertNull($guest->getElement('email-Primary')->getAttribute('autocomplete'));
  }

  /**
   * A browser holds one email, phone and address, so it fills only the first of each.
   */
  public function testOnlyFirstLocationOfEachDetailGetsAutofill(): void {
    $form = $this->buildProfileForm();
    $homeID = $this->getLocationTypeID('Home');
    $workID = $this->getLocationTypeID('Work');
    $phoneTypeID = CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Phone', 'phone_type_id', 'Phone');
    $faxTypeID = CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Phone', 'phone_type_id', 'Fax');

    $this->assertSame('given-name', $this->getAutocomplete($form, 'first_name'));
    $this->assertSame('email', $this->getAutocomplete($form, "email-$homeID"));
    $this->assertNull($this->getAutocomplete($form, "email-$workID"));
    $this->assertNull($this->getAutocomplete($form, "phone-Primary-$faxTypeID"));
    $this->assertSame('tel', $this->getAutocomplete($form, "phone-Primary-$phoneTypeID"));
    $this->assertSame('address-line1', $this->getAutocomplete($form, "street_address-$homeID"));
    $this->assertSame('country', $this->getAutocomplete($form, "country-$homeID"));
    $this->assertNull($this->getAutocomplete($form, "street_address-$workID"));
  }

  /**
   * Staff creating a contact from a contact reference field are typing in someone else's details.
   */
  public function testNewContactDialogHasNoAutofill(): void {
    $form = $this->buildProfileForm(['context' => 'dialog']);
    $this->assertNull($this->getAutocomplete($form, 'first_name'));
  }

  /**
   * A logged-in user registering someone new (cid=0) is typing in someone else's details.
   */
  public function testRegisteringSomeoneElseHasNoAutofill(): void {
    $this->createLoggedInUser();
    $this->eventCreateUnpaid();
    $form = $this->getTestForm('CRM_Event_Form_Registration_Register', [], ['id' => $this->getEventID(), 'cid' => 0])
      ->processForm(FormWrapper::BUILT);
    $this->assertNull($this->getAutocomplete(Invasive::get([$form, 'form']), 'first_name'));
  }

  public function testBillingFieldsHaveAutofillTokens(): void {
    $billingLocationID = CRM_Core_BAO_LocationType::getBilling();
    $metadata = $this->dummyProcessorCreate()->getBillingAddressFieldsMetadata();
    $this->assertSame('billing given-name', $metadata['billing_first_name']['attributes']['autocomplete']);
    $this->assertSame('billing postal-code', $metadata["billing_postal_code-$billingLocationID"]['attributes']['autocomplete']);
    $this->assertSame('billing country', $metadata["billing_country_id-$billingLocationID"]['extra']['autocomplete']);
  }

  /**
   * Staff taking a payment are typing in someone else's details.
   */
  public function testBackOfficeBillingFieldsHaveAutofillOff(): void {
    $processor = $this->dummyProcessorCreate();
    $processor->setBackOffice(TRUE);
    $billingLocationID = CRM_Core_BAO_LocationType::getBilling();
    $metadata = $processor->getBillingAddressFieldsMetadata();
    $this->assertSame('off', $metadata['billing_first_name']['attributes']['autocomplete']);
    $this->assertArrayNotHasKey('autocomplete', $metadata["billing_country_id-$billingLocationID"]['extra']);
  }

  /**
   * Card fields stay off unless card autofill is turned on as well.
   */
  public function testCardFieldsHaveAutofillOffByDefault(): void {
    $form = $this->buildContributionPageForm();
    $this->assertSame('off', $this->getAutocomplete($form, 'credit_card_number'));
    $this->assertSame('off', $this->getAutocomplete($form, 'cvv2'));
    $this->assertSame([NULL, NULL], $this->getExpiryAutocomplete($form));
  }

  public function testCardFieldsHaveAutofillTokens(): void {
    Civi::settings()->set('form_autofill_cards', TRUE);
    $form = $this->buildContributionPageForm();
    $this->assertSame('billing cc-number', $this->getAutocomplete($form, 'credit_card_number'));
    $this->assertSame('billing cc-csc', $this->getAutocomplete($form, 'cvv2'));
    $this->assertSame(['billing cc-exp-month', 'billing cc-exp-year'], $this->getExpiryAutocomplete($form));
  }

  /**
   * Card autofill does nothing while autofill of contact and billing details is off.
   */
  public function testCardAutofillNeedsAutofill(): void {
    Civi::settings()->revert('form_autofill');
    Civi::settings()->set('form_autofill_cards', TRUE);
    $form = $this->buildContributionPageForm();
    $this->assertSame('off', $this->getAutocomplete($form, 'credit_card_number'));
  }

  /**
   * Staff taking a payment are typing in someone else's card.
   */
  public function testBackOfficeCardFieldsHaveAutofillOff(): void {
    Civi::settings()->set('form_autofill_cards', TRUE);
    $processor = $this->dummyProcessorCreate();
    $processor->setBackOffice(TRUE);
    $metadata = $processor->getPaymentFormFieldsMetadata();
    $this->assertSame('off', $metadata['credit_card_number']['attributes']['autocomplete']);
    $this->assertSame([], $metadata['credit_card_exp_date']['part_attributes']);
  }

  /**
   * @return \CRM_Core_Form
   */
  private function buildContributionPageForm(): CRM_Core_Form {
    $this->contributionPageQuickConfigCreate(['is_pay_later' => FALSE]);
    $form = $this->getTestForm('CRM_Contribute_Form_Contribution_Main', [], ['id' => $this->getContributionPageID()])
      ->processForm(FormWrapper::BUILT);
    return Invasive::get([$form, 'form']);
  }

  /**
   * @param \CRM_Core_Form $form
   *
   * @return array
   *   The autocomplete attributes of the expiry month and year selects.
   */
  private function getExpiryAutocomplete(CRM_Core_Form $form): array {
    $parts = [];
    foreach ($form->getElement('credit_card_exp_date')->getElements() as $element) {
      $parts[] = $element->getAttribute('autocomplete');
    }
    return $parts;
  }

  /**
   * Builds a profile with a name, home and work emails and addresses, and a phone and a fax.
   *
   * @param array $urlParameters
   *
   * @return \CRM_Core_Form
   */
  private function buildProfileForm(array $urlParameters = []): CRM_Core_Form {
    $profileID = $this->createTestEntity('UFGroup', [
      'group_type' => 'Individual,Contact',
      'name' => 'autofill',
      'title' => 'Autofill',
    ])['id'];
    $homeID = $this->getLocationTypeID('Home');
    $workID = $this->getLocationTypeID('Work');
    $fields = [
      ['field_name' => 'first_name', 'field_type' => 'Individual'],
      ['field_name' => 'email', 'field_type' => 'Contact', 'location_type_id' => $homeID],
      ['field_name' => 'email', 'field_type' => 'Contact', 'location_type_id' => $workID],
      ['field_name' => 'phone', 'field_type' => 'Contact', 'phone_type_id' => CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Phone', 'phone_type_id', 'Fax')],
      ['field_name' => 'phone', 'field_type' => 'Contact', 'phone_type_id' => CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Phone', 'phone_type_id', 'Phone')],
      ['field_name' => 'street_address', 'field_type' => 'Contact', 'location_type_id' => $homeID],
      ['field_name' => 'country', 'field_type' => 'Contact', 'location_type_id' => $homeID],
      ['field_name' => 'street_address', 'field_type' => 'Contact', 'location_type_id' => $workID],
    ];
    foreach ($fields as $index => $field) {
      $this->createTestEntity('UFField', $field + ['uf_group_id' => $profileID, 'label' => $field['field_name'], 'weight' => $index + 1], "autofill_$index");
    }
    UFJoin::create(FALSE)->setValues(['module' => 'Profile', 'uf_group_id' => $profileID])->execute();
    $form = $this->getTestForm('CRM_Profile_Form_Edit', [], ['gid' => $profileID] + $urlParameters)
      ->processForm(FormWrapper::BUILT);
    return Invasive::get([$form, 'form']);
  }

  /**
   * @param \CRM_Core_Form $form
   * @param string $name
   *
   * @return string|null
   */
  private function getAutocomplete(CRM_Core_Form $form, string $name): ?string {
    return $form->getElement($name)->getAttribute('autocomplete');
  }

}
