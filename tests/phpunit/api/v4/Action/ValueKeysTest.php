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
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class ValueKeysTest extends Api4TestBase implements TransactionalInterface {

  public function testValuesWithFieldNamesDoNotWarn(): void {
    $deprecations = $this->captureDeprecations(function () {
      $id = Contact::create(FALSE)->setValues(['first_name' => 'Bob', 'email_primary.email' => 'bob@example.org'])->execute()->single()['id'];
      Contact::update(FALSE)->addWhere('id', '=', $id)->setValues(['last_name' => 'Smith'])->execute();
      Contact::save(FALSE)->setDefaults(['contact_type' => 'Individual'])->addRecord(['first_name' => 'Al'])->execute();
    });
    $this->assertSame([], $deprecations);
  }

  public function testValuesWithoutFieldNamesWarn(): void {
    $calls = [
      'create' => fn() => Contact::create(FALSE)->setValues(['first_name', 'Bob', 'last_name' => 'Smith'])->execute(),
      'update' => fn() => Contact::update(FALSE)->addWhere('id', '=', $this->createTestRecord('Contact')['id'])->setValues(['first_name', '=', 'Bob'])->execute(),
      'save' => fn() => Contact::save(FALSE)->addRecord(['first_name' => 'Bob'], ['last_name', 'Smith'])->execute(),
      'save defaults' => fn() => Contact::save(FALSE)->setDefaults(['contact_type', 'Individual'])->addRecord(['first_name' => 'Bob'])->execute(),
    ];
    foreach ($calls as $name => $call) {
      $deprecations = $this->captureDeprecations($call);
      $this->assertCount(1, $deprecations, $name);
      $this->assertStringContainsString('ignores values that have no field name as key', $deprecations[0], $name);
    }
  }

  /**
   * @return string[]
   */
  private function captureDeprecations(callable $callback): array {
    $deprecations = [];
    set_error_handler(function (int $errno, string $errstr) use (&$deprecations) {
      $deprecations[] = $errstr;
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
