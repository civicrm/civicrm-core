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
use Civi\Api4\Email;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class ValueKeysTest extends Api4TestBase implements TransactionalInterface {

  public function testValuesWithFieldNamesSucceed(): void {
    $id = Contact::create(FALSE)->setValues(['first_name' => 'Bob', 'email_primary.email' => 'bob@example.org'])->execute()->single()['id'];
    Contact::update(FALSE)->addWhere('id', '=', $id)->setValues(['last_name' => 'Smith'])->execute();
    Contact::save(FALSE)->setDefaults(['contact_type' => 'Individual'])->addRecord(['first_name' => 'Al'])->execute();
    Email::replace(FALSE)->addWhere('contact_id', '=', $id)->setDefaults(['location_type_id:name' => 'Home'])->setRecords([['email' => 'al@example.org']])->execute();
    $this->assertNotEmpty($id);
  }

  public function testValuesWithoutFieldNamesThrow(): void {
    $id = $this->createTestRecord('Contact')['id'];
    $calls = [
      'create setValues' => fn() => Contact::create(FALSE)->setValues(['first_name', 'Bob', 'last_name' => 'Smith']),
      'update setValues' => fn() => Contact::update(FALSE)->addWhere('id', '=', $id)->setValues(['first_name', '=', 'Bob']),
      'save addRecord' => fn() => Contact::save(FALSE)->addRecord(['first_name' => 'Bob'], ['last_name', 'Smith']),
      'save setRecords' => fn() => Contact::save(FALSE)->setRecords([['first_name', 'Bob']]),
      'save setDefaults' => fn() => Contact::save(FALSE)->setDefaults(['contact_type', 'Individual']),
      'replace addRecord' => fn() => Email::replace(FALSE)->addRecord(['email', 'a@example.org']),
      'replace setRecords' => fn() => Email::replace(FALSE)->setRecords([['email', 'a@example.org']]),
      'replace setDefaults' => fn() => Email::replace(FALSE)->setDefaults(['location_type_id:name', 'Home']),
      'civicrm_api4 values' => fn() => civicrm_api4('Contact', 'create', ['checkPermissions' => FALSE, 'values' => ['first_name', 'Bob']]),
      'civicrm_api4 defaults' => fn() => civicrm_api4('Contact', 'save', ['checkPermissions' => FALSE, 'defaults' => ['contact_type', 'Individual'], 'records' => [['first_name' => 'Bob']]]),
      'civicrm_api4 records' => fn() => civicrm_api4('Contact', 'save', ['checkPermissions' => FALSE, 'records' => [['first_name', 'Bob']]]),
    ];
    foreach ($calls as $name => $call) {
      try {
        $call();
        $this->fail("Expected exception for $name");
      }
      catch (\CRM_Core_Exception $e) {
        $this->assertStringContainsString('must be keyed by field name', $e->getMessage(), $name);
      }
    }
  }

}
