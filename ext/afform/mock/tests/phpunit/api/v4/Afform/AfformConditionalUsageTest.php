<?php
namespace api\v4\Afform;

use Civi\Api4\Afform;
use Civi\Test\TransactionalInterface;

/**
 * Test case for Afform with autocomplete.
 *
 * @group headless
 */
class AfformConditionalUsageTest extends AfformUsageTestCase implements TransactionalInterface {

  /**
   * Required field based on text input
   */
  public function testConditionalRequiredFieldTextInput(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" af-if="([[&amp;quot;OR&amp;quot;,[[&amp;quot;Individual1[0][fields][first_name]&amp;quot;,&amp;quot;=&amp;quot;,&amp;quot;\&amp;quot;A\&amp;quot;&amp;quot;],[&amp;quot;Individual1[0][fields][first_name]&amp;quot;,&amp;quot;CONTAINS&amp;quot;,&amp;quot;\&amp;quot;BC\&amp;quot;&amp;quot;]]]])" defn="{required: true, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Conditional rule is that last_name is required
    // IF first_name = a (case-insensitive) OR first_name CONTAINS "bc" (case-insensitive)

    // Conditional field shown: this will fail validation
    $submission = [
      ['fields' => ['first_name' => 'a', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();

      $this->fail('Should error without required field');
    }
    catch (\CRM_Core_Exception $e) {
    }
    $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());

    // Conditional field shown: this will fail validation
    $submission = [
      ['fields' => ['first_name' => 'ebcd', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Should error without required field');
    }
    catch (\CRM_Core_Exception $e) {
    }
    $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());

    // Conditional field hidden: this will pass validation
    $submission = [
      ['fields' => ['first_name' => 'q', 'last_name' => '']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  /**
   * Required field based on boolean input
   */
  public function testConditionalRequiredFieldBoolInput(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" />
    <af-field name="do_not_email" />
    <div af-join="Email" data="{is_primary: true}" af-if="([[&amp;quot;Individual1[0][fields][do_not_email]&amp;quot;,&amp;quot;=&amp;quot;,&amp;quot;false&amp;quot;]])">
      <div class="af-container af-layout-inline">
        <af-field name="email" defn="{required: true, input_attrs: {}}" />
      </div>
    </div>
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Conditional rule is that email is required if no_not_email is FALSE

    // Conditional field shown: this will fail validation
    $submission = [
      [
        'fields' => ['first_name' => 'A', 'last_name' => 'A', 'do_not_email' => FALSE],
        'joins' => [
          'Email' => [
            ['email' => ''],
          ],
        ],
      ],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
    }
    catch (\CRM_Core_Exception $e) {
    }
    $this->assertStringContainsString('Email is a required field.', $e->getMessage());

    // Conditional field hidden: this will pass validation
    $submission = [
      [
        'fields' => ['first_name' => 'A', 'last_name' => 'A', 'do_not_email' => TRUE],
        'joins' => [
          'Email' => [
            ['email' => ''],
          ],
        ],
      ],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  /**
   * Required field based on af-required attribute directly on the field
   */
  public function testConditionalRequiredFieldViaAfRequiredDirect(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" af-required="([[&amp;quot;Individual1[0][fields][first_name]&amp;quot;,&amp;quot;=&amp;quot;,&amp;quot;\&amp;quot;A\&amp;quot;&amp;quot;]])" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Dynamic rule is that last_name is required if first_name = A

    // first_name = A, last_name = empty -> should fail
    $submission = [
      ['fields' => ['first_name' => 'A', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Expected validation error for missing last_name under af-required condition.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
    }

    // first_name = B, last_name = empty -> should pass
    $submission = [
      ['fields' => ['first_name' => 'B', 'last_name' => '']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  /**
   * Required field based on a Date field falling within a BETWEEN range
   */
  public function testConditionalRequiredFieldBetweenDates(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="birth_date" />
    <af-field name="last_name" af-required="([[&amp;quot;Individual1[0][fields][birth_date]&amp;quot;,&amp;quot;BETWEEN&amp;quot;,&amp;quot;[\&amp;quot;2026-01-01\&amp;quot;,\&amp;quot;2026-12-31\&amp;quot;]&amp;quot;]])" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Dynamic rule is that last_name is required if birth_date is between 2026-01-01 and 2026-12-31

    // birth_date within range, last_name empty -> should fail
    $submission = [
      ['fields' => ['first_name' => 'A', 'birth_date' => '2026-06-15', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Expected validation error for missing last_name under BETWEEN condition.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
    }

    // birth_date outside range, last_name empty -> should pass
    $submission = [
      ['fields' => ['first_name' => 'B', 'birth_date' => '2027-06-15', 'last_name' => '']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  /**
   * Required field based on a Date field falling before/after "today"
   */
  public function testConditionalRequiredFieldRelativeToToday(): void {
    \CRM_Utils_Time::setTime('2026-06-15 12:00:00');
    try {
      $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="birth_date" />
    <af-field name="last_name" af-required="[[&amp;quot;[Individual1.0.birth_date]&amp;quot;,&amp;quot;&amp;gt;&amp;quot;,&amp;quot;@now&amp;quot;]]" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
      $this->useValues([
        'layout' => $layout,
        'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
      ]);

      // Dynamic rule is that last_name is required if birth_date is after "today" (frozen at 2026-06-15)

      // birth_date after today, last_name empty -> should fail
      $submission = [
        ['fields' => ['first_name' => 'A', 'birth_date' => '2026-06-20', 'last_name' => '']],
      ];
      try {
        Afform::submit()
          ->setName($this->formName)
          ->setValues(['Individual1' => $submission])
          ->execute();
        $this->fail('Expected validation error for missing last_name under relative-date condition.');
      }
      catch (\CRM_Core_Exception $e) {
        $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
      }

      // birth_date before today, last_name empty -> should pass
      $submission = [
        ['fields' => ['first_name' => 'B', 'birth_date' => '2026-06-10', 'last_name' => '']],
      ];
      $result = Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();

      $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
    }
    finally {
      \CRM_Utils_Time::resetTime();
    }
  }

  /**
   * Required field based on a Date field falling within a range of offsets from "today"
   */
  public function testConditionalRequiredFieldBetweenRelativeDates(): void {
    \CRM_Utils_Time::setTime('2026-06-15 12:00:00');
    try {
      $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="birth_date" />
    <af-field name="last_name" af-required="[[&amp;quot;[Individual1.0.birth_date]&amp;quot;,&amp;quot;BETWEEN&amp;quot;,[&amp;quot;@now-7&amp;quot;,&amp;quot;@now+7&amp;quot;]]]" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
      $this->useValues([
        'layout' => $layout,
        'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
      ]);

      // Dynamic rule is that last_name is required if birth_date is within 7 days of "today" (frozen at 2026-06-15)

      // birth_date within the relative range, last_name empty -> should fail
      $submission = [
        ['fields' => ['first_name' => 'A', 'birth_date' => '2026-06-18', 'last_name' => '']],
      ];
      try {
        Afform::submit()
          ->setName($this->formName)
          ->setValues(['Individual1' => $submission])
          ->execute();
        $this->fail('Expected validation error for missing last_name under relative BETWEEN condition.');
      }
      catch (\CRM_Core_Exception $e) {
        $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
      }

      // birth_date outside the relative range, last_name empty -> should pass
      $submission = [
        ['fields' => ['first_name' => 'B', 'birth_date' => '2026-07-01', 'last_name' => '']],
      ];
      $result = Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();

      $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
    }
    finally {
      \CRM_Utils_Time::resetTime();
    }
  }

  /**
   * Required field based on a Date field falling within a range of offsets from another field
   */
  public function testConditionalRequiredFieldRelativeToAnotherField(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="deceased_date" />
    <af-field name="birth_date" />
    <af-field name="last_name" af-required="[[&amp;quot;[Individual1.0.birth_date]&amp;quot;,&amp;quot;BETWEEN&amp;quot;,[&amp;quot;@field:[Individual1.0.deceased_date]-30&amp;quot;,&amp;quot;@field:[Individual1.0.deceased_date]+30&amp;quot;]]]" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Dynamic rule is that last_name is required if birth_date is within 30 days of deceased_date

    // birth_date within range of deceased_date, last_name empty -> should fail
    $submission = [
      ['fields' => ['first_name' => 'A', 'deceased_date' => '2026-08-01', 'birth_date' => '2026-08-05', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Expected validation error for missing last_name under field-relative condition.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
    }

    // birth_date outside range of deceased_date, last_name empty -> should pass
    $submission = [
      ['fields' => ['first_name' => 'B', 'deceased_date' => '2026-08-01', 'birth_date' => '2026-12-25', 'last_name' => '']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  public static function unresolvableRelativeDateConditions(): array {
    return [
      'empty anchor field' => [['[Individual1.0.birth_date]', '>', '@field:[Individual1.0.deceased_date]']],
      'non-date anchor field' => [['[Individual1.0.birth_date]', '>', '@field:[Individual1.0.first_name]']],
      'no anchor field chosen' => [['[Individual1.0.birth_date]', '!=', '@field:+7']],
    ];
  }

  /**
   * A date relative to a field with no valid date can't be compared, so the clause is unmet (as on the client).
   *
   * @dataProvider unresolvableRelativeDateConditions
   */
  public function testConditionalRelativeToFieldWithoutDate(array $condition): void {
    $this->useLastNameRequiredIf([$condition]);

    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['first_name' => 'Smith', 'birth_date' => '2026-06-20', 'deceased_date' => '', 'last_name' => '']]]])
      ->execute();

    $this->assertGreaterThan(0, $result[0]['Individual1'][0]['id']);
  }

  /**
   * Relative dates are whole days, so a date-time value is compared by its date.
   */
  public function testConditionalRelativeDateComparesDateTimeByDate(): void {
    \CRM_Utils_Time::setTime('2026-06-15 12:00:00');
    try {
      $this->useLastNameRequiredIf([['[Individual1.0.birth_date]', '=', '@now']]);
      $this->expectExceptionMessage('Last Name is a required field.');
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => [['fields' => ['first_name' => 'A', 'birth_date' => '2026-06-15 14:00:00', 'last_name' => '']]]])
        ->execute();
    }
    finally {
      \CRM_Utils_Time::resetTime();
    }
  }

  /**
   * The editor doesn't offer relative dates with IN, but a hand-edited form may use one.
   */
  public function testConditionalRelativeDateWithInOperator(): void {
    \CRM_Utils_Time::setTime('2026-06-15 12:00:00');
    try {
      $this->useLastNameRequiredIf([['[Individual1.0.birth_date]', 'IN', '@now']]);
      $this->expectExceptionMessage('Last Name is a required field.');
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => [['fields' => ['first_name' => 'A', 'birth_date' => '2026-06-15', 'last_name' => '']]]])
        ->execute();
    }
    finally {
      \CRM_Utils_Time::resetTime();
    }
  }

  /**
   * Use a form whose last_name is required if $conditions are met.
   */
  private function useLastNameRequiredIf(array $conditions): void {
    // Attribute values in the stored layout are encoded twice
    $afRequired = htmlspecialchars(htmlspecialchars(json_encode($conditions, JSON_UNESCAPED_SLASHES)));
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="deceased_date" />
    <af-field name="birth_date" />
    <af-field name="last_name" af-required="$afRequired" defn="{required: false, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);
  }

  /**
   * Disabled field based on af-disabled attribute directly on the field
   */
  public function testConditionalDisabledField(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" af-disabled="([[&amp;quot;Individual1[0][fields][first_name]&amp;quot;,&amp;quot;=&amp;quot;,&amp;quot;\&amp;quot;A\&amp;quot;&amp;quot;]])" defn="{required: true, input_attrs: {}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Dynamic rule is that last_name is disabled if first_name = A.
    // If it is disabled, required validation for last_name should be skipped!

    // first_name = A, last_name = 'Smith' -> passes (because disabled), but last_name must NOT be saved!
    $submission = [
      ['fields' => ['first_name' => 'A', 'last_name' => 'Smith']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $contactId = $result[0]['Individual1'][0]['id'];
    $this->assertGreaterThan(0, $contactId);

    // Retrieve contact from DB to verify last_name is empty/not saved
    $contact = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('first_name', 'last_name')
      ->addWhere('id', '=', $contactId)
      ->execute()->first();
    $this->assertSame('A', $contact['first_name']);
    $this->assertEmpty($contact['last_name']);

    // first_name = B, last_name = 'Smith' -> passes (not disabled), last_name must be saved!
    $submission = [
      ['fields' => ['first_name' => 'B', 'last_name' => 'Smith']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $contactId = $result[0]['Individual1'][0]['id'];
    $this->assertGreaterThan(0, $contactId);

    // Retrieve contact from DB to verify last_name is 'Smith'
    $contact = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('first_name', 'last_name')
      ->addWhere('id', '=', $contactId)
      ->execute()->first();
    $this->assertSame('B', $contact['first_name']);
    $this->assertSame('Smith', $contact['last_name']);

    // first_name = B, last_name = empty -> should fail (not disabled, but required)
    $submission = [
      ['fields' => ['first_name' => 'B', 'last_name' => '']],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Expected validation error for missing last_name because it is not disabled.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('Last Name is a required field.', $e->getMessage());
    }
  }

}
