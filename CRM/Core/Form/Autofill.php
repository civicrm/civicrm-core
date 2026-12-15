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
 * Tells browsers what contact and billing fields hold, so they can offer to fill them in.
 *
 * Uses the autocomplete tokens from
 * https://html.spec.whatwg.org/multipage/form-control-infrastructure.html#autofill
 */
class CRM_Core_Form_Autofill {

  /**
   * Profile fields by name, without the location or phone type suffix.
   */
  private const PROFILE_TOKENS = [
    'first_name' => 'given-name',
    'middle_name' => 'additional-name',
    'last_name' => 'family-name',
    'nick_name' => 'nickname',
    'organization_name' => 'organization',
    'job_title' => 'organization-title',
    'email' => 'email',
    'phone' => 'tel',
    'phone_ext' => 'tel-extension',
    'street_address' => 'address-line1',
    'supplemental_address_1' => 'address-line2',
    'supplemental_address_2' => 'address-line3',
    'city' => 'address-level2',
    'state_province' => 'address-level1',
    'postal_code' => 'postal-code',
    'country' => 'country',
  ];

  /**
   * The contact detail each field with a location belongs to.
   *
   * A browser holds one email, phone and address per person, so only the first
   * location of each on a form is filled. Otherwise a work email field would
   * get the home one.
   */
  private const DETAILS = [
    'email' => 'email',
    'phone' => 'phone',
    'phone_ext' => 'phone',
    'street_address' => 'address',
    'supplemental_address_1' => 'address',
    'supplemental_address_2' => 'address',
    'city' => 'address',
    'state_province' => 'address',
    'postal_code' => 'address',
    'country' => 'address',
  ];

  /**
   * The location of the first of each contact detail on a form.
   *
   * @var WeakMap|null
   */
  private static ?WeakMap $firstLocations = NULL;

  /**
   * @return bool
   */
  public static function isEnabled(): bool {
    return (bool) Civi::settings()->get('form_autofill');
  }

  /**
   * @return bool
   */
  public static function isCardsEnabled(): bool {
    return self::isEnabled() && Civi::settings()->get('form_autofill_cards');
  }

  /**
   * Whether the person filling in a form is giving their own details.
   *
   * Guests on an event registration and contacts created from a contact
   * reference field are someone else, and so is any contact other than the
   * logged-in user, e.g. staff editing someone's profile, or a contribution
   * page opened with cid=0 to give for someone new.
   *
   * @param CRM_Core_Form $form
   *
   * @return bool
   */
  public static function isForOwnDetails($form): bool {
    if ($form instanceof CRM_Event_Form_Registration_AdditionalParticipant
      || ($form instanceof CRM_Profile_Form && $form->isEntityReferenceContactCreateMode())
    ) {
      return FALSE;
    }
    $loggedInContactID = CRM_Core_Session::getLoggedInContactID();
    if (!$loggedInContactID) {
      return TRUE;
    }
    $formContactID = $form instanceof CRM_Profile_Form ? $form->get('id') : CRM_Utils_Request::retrieveValue('cid', 'Integer');
    return in_array($formContactID, [NULL, ''], TRUE) || (int) $formContactID === $loggedInContactID;
  }

  /**
   * The autocomplete token for a profile field, if browsers may fill it in.
   *
   * @param CRM_Core_Form $form
   * @param string $fieldName
   *   e.g. 'first_name', 'email-Primary', 'phone-Primary-1'
   *
   * @return string|null
   */
  public static function getProfileToken($form, string $fieldName): ?string {
    if (!self::isEnabled() || !self::isForOwnDetails($form)) {
      return NULL;
    }
    [$baseName, $location] = explode('-', $fieldName, 2) + [1 => ''];
    $token = self::PROFILE_TOKENS[$baseName] ?? NULL;
    $detail = self::DETAILS[$baseName] ?? NULL;
    if (!$token || !$detail) {
      return $token;
    }
    if ($detail === 'phone' && !self::isVoicePhone($location)) {
      return NULL;
    }
    self::$firstLocations ??= new WeakMap();
    $firstLocations = self::$firstLocations[$form] ?? [];
    $firstLocations[$detail] ??= $location;
    self::$firstLocations[$form] = $firstLocations;
    return $firstLocations[$detail] === $location ? $token : NULL;
  }

  /**
   * The autocomplete attribute for a text field of the billing address block.
   *
   * @param string $token
   *   e.g. 'given-name'
   * @param bool $isBackOffice
   *   Staff entering a payment are typing in someone else's details.
   *
   * @return string
   */
  public static function getBillingToken(string $token, bool $isBackOffice): string {
    return (self::isEnabled() && !$isBackOffice) ? "billing $token" : 'off';
  }

  /**
   * Attributes for a select of the billing address block, which has none otherwise.
   *
   * @param string $token
   *   e.g. 'country'
   * @param bool $isBackOffice
   *
   * @return array
   */
  public static function getBillingSelectAttributes(string $token, bool $isBackOffice): array {
    return (self::isEnabled() && !$isBackOffice) ? ['autocomplete' => "billing $token"] : [];
  }

  /**
   * The autocomplete attribute for a card field.
   *
   * Card fields go in the billing section. Otherwise browsers put them in a section with
   * the profile fields above them, and offer cards on the donor's own name.
   *
   * @param string $token
   *   e.g. 'cc-number'
   * @param bool $isBackOffice
   *   Staff entering a payment are typing in someone else's card.
   *
   * @return string
   */
  public static function getCardToken(string $token, bool $isBackOffice): string {
    return (self::isCardsEnabled() && !$isBackOffice) ? "billing $token" : 'off';
  }

  /**
   * Attributes for the month and year selects of a card's expiry date.
   *
   * @param bool $isBackOffice
   *
   * @return array
   *   Keyed by the part of the date, as named in the date format ('m Y' by default).
   */
  public static function getCardExpiryAttributes(bool $isBackOffice): array {
    if (!self::isCardsEnabled() || $isBackOffice) {
      return [];
    }
    $month = ['autocomplete' => 'billing cc-exp-month'];
    $year = ['autocomplete' => 'billing cc-exp-year'];
    return ['m' => $month, 'M' => $month, 'F' => $month, 'Y' => $year, 'y' => $year];
  }

  /**
   * Whether a phone field is for calls, rather than a fax or pager.
   *
   * @param string $location
   *   The rest of the field name, e.g. 'Primary-1': location, then phone type.
   *
   * @return bool
   */
  private static function isVoicePhone(string $location): bool {
    $parts = explode('-', $location);
    if (count($parts) < 2) {
      return TRUE;
    }
    $phoneType = CRM_Core_PseudoConstant::getName('CRM_Core_BAO_Phone', 'phone_type_id', end($parts));
    return in_array($phoneType, ['Phone', 'Mobile'], TRUE);
  }

}
