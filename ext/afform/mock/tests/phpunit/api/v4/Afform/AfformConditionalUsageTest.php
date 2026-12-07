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

  /**
   * Required field based on af-if conditional keyed on the entity's own id,
   * where the id is supplied via prefill/setArgs() rather than the submission itself.
   *
   * @see https://github.com/civicrm/civicrm-core/pull/35863
   */
  public function testConditionalRequiredFieldBasedOnPrefilledEntityId(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{source: 'TestConditionals'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <div af-if="([[&amp;quot;Individual1[0][fields][id]&amp;quot;,&amp;quot;IS EMPTY&amp;quot;]])">
      <af-field name="first_name" defn="{required: true, input_attrs: {}}" />
      <af-field name="last_name" defn="{required: true, input_attrs: {}}" />
    </div>
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()" ng-if="afform.showSubmitButton">Submit</button>
</af-form>
EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Conditional rule is that first_name/last_name are required only if Individual1.id is empty.

    // Existing contact, prefilled via setArgs (like current-user prefill).
    // first_name/last_name are omitted from the submission because the
    // container is hidden clientside (Individual1.id is not empty).
    $cid = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'Existing', 'last_name' => 'Person'],
      ],
    ])->column('id')[0];

    $submission = [
      ['fields' => []],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->setArgs(['Individual1' => $cid])
      ->execute();

    $this->assertEquals($cid, $result[0]['Individual1'][0]['id']);

    // New contact, no id supplied anywhere -> Individual1.id IS EMPTY ->
    // container visible -> first_name/last_name become required.
    $submission = [
      ['fields' => []],
    ];
    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => $submission])
        ->execute();
      $this->fail('Expected validation error for missing first_name when Individual1.id is empty.');
    }
    catch (\CRM_Core_Exception $e) {
      $this->assertStringContainsString('First Name is a required field.', $e->getMessage());
    }
  }

}
