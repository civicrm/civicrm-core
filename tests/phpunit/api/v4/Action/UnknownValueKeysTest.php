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

namespace api\v4\Action;

use api\v4\Api4TestBase;
use Civi\Api4\Contact;
use Civi\Api4\Membership;

/**
 * @group headless
 */
class UnknownValueKeysTest extends Api4TestBase {

  public function testKnownFieldsDoNotWarn(): void {
    $this->createTestRecord('CustomGroup', ['name' => 'UnknownKeysGroup', 'extends' => 'Individual']);
    $this->createTestRecord('CustomField', ['custom_group_id.name' => 'UnknownKeysGroup', 'name' => 'favourite', 'label' => 'Favourite', 'data_type' => 'String', 'html_type' => 'Text']);
    $employer = $this->createTestRecord('Contact', ['contact_type' => 'Organization', 'organization_name' => 'Employer', 'external_identifier' => 'unknown-keys-employer']);

    $deprecations = $this->captureDeprecations(function () {
      $contact = $this->createTestRecord('Contact', [
        'first_name' => 'Bob',
        'gender_id:name' => 'Male',
        'email_primary.email' => 'bob@example.org',
        'employer_id.external_identifier' => 'unknown-keys-employer',
        'UnknownKeysGroup.favourite' => 'tea',
      ]);
      Contact::update(FALSE)->addWhere('id', '=', $contact['id'])->setValues(['last_name' => 'Smith', 'UnknownKeysGroup.favourite' => 'coffee'])->execute();
      $created = $this->createTestRecord('Contact', ['first_name' => 'Ann', 'UnknownKeysGroup.favourite' => 'water']);
      Contact::update(FALSE)->setValues(['last_name' => 'Jones'] + $created)->execute();
    });

    $this->assertSame([], $deprecations);
    $saved = Contact::get(FALSE)->addSelect('employer_id', 'UnknownKeysGroup.favourite')->addWhere('first_name', '=', 'Bob')->addWhere('last_name', '=', 'Smith')->execute()->single();
    $this->assertSame($employer['id'], $saved['employer_id']);
    $this->assertSame('coffee', $saved['UnknownKeysGroup.favourite']);
  }

  public function testWriteOptionsDoNotWarn(): void {
    $contactID = $this->createTestRecord('Contact')['id'];
    $membershipTypeID = $this->createTestRecord('MembershipType')['id'];

    $deprecations = $this->captureDeprecations(function () use ($contactID, $membershipTypeID) {
      $this->createTestRecord('Contact', [
        'first_name' => 'SkipGreeting',
        'skip_greeting_processing' => TRUE,
      ]);
      $membership = $this->createTestRecord('Membership', [
        'contact_id' => $contactID,
        'membership_type_id' => $membershipTypeID,
        'num_terms' => 2,
        'skipRecentView' => TRUE,
      ]);
      Membership::update(FALSE)->addWhere('id', '=', $membership['id'])->setValues([
        'status_id:name' => 'Grace',
        'skipStatusCal' => TRUE,
      ])->execute();
    });

    $this->assertSame([], $deprecations);
    $this->assertNull(Contact::get(FALSE)->addSelect('email_greeting_display')->addWhere('first_name', '=', 'SkipGreeting')->execute()->single()['email_greeting_display']);
    $this->assertSame('Grace', Membership::get(FALSE)->addSelect('status_id:name')->addWhere('contact_id', '=', $contactID)->execute()->single()['status_id:name']);
  }

  public function testUnknownFieldsWarn(): void {
    $contactID = $this->createTestRecord('Contact')['id'];
    $calls = [
      'create' => fn() => $this->createTestRecord('Contact', ['frist_name' => 'Bob']),
      'update' => fn() => Contact::update(FALSE)->addWhere('id', '=', $contactID)->setValues(['last_name' => 'Smith', 'is_deceasedd' => TRUE])->execute(),
      'save defaults' => fn() => Contact::save(FALSE)->setDefaults(['contact_type' => 'Individual', 'sourse' => 'x'])->addRecord(['id' => $contactID])->execute(),
    ];
    $expected = [
      'create' => 'APIv4 Contact.save received unknown fields: frist_name.',
      'update' => 'APIv4 Contact.update received unknown fields: is_deceasedd.',
      'save defaults' => 'APIv4 Contact.save received unknown fields: sourse.',
    ];
    foreach ($calls as $name => $call) {
      $this->assertSame([$expected[$name]], $this->captureDeprecations($call), $name);
    }
  }

  /**
   * @return string[]
   */
  private function captureDeprecations(callable $callback): array {
    $deprecations = [];
    set_error_handler(function (int $errno, string $errstr) use (&$deprecations) {
      // deprecatedWarning() appends the caller.
      $deprecations[] = explode(' Caller: ', $errstr)[0];
      return TRUE;
    }, E_USER_DEPRECATED);
    try {
      $callback();
    }
    finally {
      restore_error_handler();
    }
    return $deprecations;
  }

}
