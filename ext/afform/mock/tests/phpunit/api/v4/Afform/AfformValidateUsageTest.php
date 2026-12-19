<?php
namespace Civi\ext\afform\mock\tests\phpunit\api\v4\Afform;

use api\v4\Afform\AfformUsageTestCase;
use Civi\Afform\Event\AfformValidateEvent;
use Civi\Api4\Afform;
use Civi\Api4\Contact;
use Psr\Log\LogLevel;

/**
 * Test case for Afform with validation.
 *
 * @group headless
 */
class AfformValidateUsageTest extends AfformUsageTestCase {

  public function testSubmitWithRequiredOnlyFields(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" defn="{required: true}" />
    <af-field name="last_name" defn="{required: true}" />
    <af-field name="middle_name" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with empty first and last names. Should get 2 validation errors.
    $submission = [
      ['fields' => ['middle_name' => 'Person']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('First Name is a required field', $msg);
    $this->assertStringContainsString('Last Name is a required field', $msg);
  }

  public function testSubmitWithMaxLengthValidation(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" defn="{input_attrs: {maxlength: 5}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with first name exceeding maxlength. Should get validation error.
    $submission = [
      ['fields' => ['first_name' => 'TooLongName']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('First Name', $msg);
    $this->assertStringContainsString('length of 5', $msg);

    Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['first_name' => 'Short']]]])
      ->execute();
  }

  /**
   * A form cannot raise a field's maxlength above what its column holds - doing so used to
   * pass validation and then lose the whole custom data row at write time.
   */
  public function testSubmitCannotExceedCustomFieldLength(): void {
    $this->createTestRecord('CustomGroup', [
      'name' => 'LengthTest',
      'title' => 'Length Test',
      'extends' => 'Contact',
    ]);
    $this->saveTestRecords('CustomField', [
      'defaults' => ['custom_group_id.name' => 'LengthTest'],
      'records' => [
        [
          'name' => 'notes',
          'label' => 'Notes',
          'data_type' => 'String',
          'html_type' => 'Text',
          'text_length' => 20,
        ],
      ],
    ]);

    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="last_name" />
    <af-field name="LengthTest.notes" defn="{input_attrs: {maxlength: 100}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    $lastName = uniqid('LengthTest');

    // Under the form's 100 but over the field's 20.
    $tooLong = str_repeat('a', 50);
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['last_name' => $lastName, 'LengthTest.notes' => $tooLong]]]])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('Notes', $msg);
    $this->assertStringContainsString('length of 20', $msg);

    // Nothing was written, so a value that fits can still be submitted.
    Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['last_name' => $lastName, 'LengthTest.notes' => 'Short enough']]]])
      ->execute();

    $saved = \Civi\Api4\Contact::get(FALSE)
      ->addSelect('LengthTest.notes')
      ->addWhere('last_name', '=', $lastName)
      ->execute();
    $this->assertCount(1, $saved);
    $this->assertSame('Short enough', $saved->single()['LengthTest.notes']);
  }

  public function testSubmitWithMinLengthValidation(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" defn="{input_attrs: {minlength: 3}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with first name shorter than minlength. Should get validation error.
    $submission = [
      ['fields' => ['first_name' => 'Al']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('First Name', $msg);
    $this->assertStringContainsString('length of 3', $msg);

    Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['first_name' => 'Alice']]]])
      ->execute();
  }

  public function testSubmitWithMinMaxValidation(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true}" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="external_identifier" defn="{input_type: 'Number', input_attrs: {min: 10, max: 100}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with value below minimum. Should get validation error.
    $submission = [
      ['fields' => ['external_identifier' => 5]],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('External', $msg);
    $this->assertStringContainsString('to 10', $msg);

    // Submit with value above maximum. Should get validation error.
    $submission = [
      ['fields' => ['external_identifier' => 150]],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('External', $msg);
    $this->assertStringContainsString('to 100', $msg);

    // Submit with valid value. Should succeed.
    Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['external_identifier' => 50]]]])
      ->execute();
  }

  public function testSubmitWithMultiselectMinMaxValidation(): void {
    $contactId = $this->createTestRecord('Individual')['id'];
    $eventId = $this->createTestRecord('Event')['id'];
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity type="Participant" name="Participant1" label="Participant 1" actions="{create: true}" security="RBAC" data="{contact_id: $contactId, event_id: $eventId}" />
  <fieldset af-fieldset="Participant1" class="af-container" af-title="Participant 1">
    <af-field name="role_id" defn="{input_attrs: {min: 2, max: 3}}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with fewer selections than minimum. Should get validation error.
    $submission = [
      ['fields' => ['role_id' => [1]]],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Participant1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('Participant Role', $msg);
    $this->assertStringContainsString('at least 2', $msg);

    // Submit with more selections than maximum. Should get validation error.
    $submission = [
      ['fields' => ['role_id' => [1, 2, 3, 4]]],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Participant1' => $submission])
      ->execute();
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('Participant Role', $msg);
    $this->assertStringContainsString('at most 3', $msg);

    // Submit with valid number of selections. Should succeed.
    Afform::submit()
      ->setName($this->formName)
      ->setValues(['Participant1' => [['fields' => ['role_id' => [1, 2]]]]])
      ->execute();
    $participant = \Civi\Api4\Participant::get(FALSE)->addWhere('event_id', '=', $eventId)->execute()->single();
    $this->assertSame(['1', '2'], $participant['role_id']);
  }

  public function testValidateAction(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" defn="{required: true}" />
    <af-field name="last_name" defn="{required: true}" />
    <af-field name="middle_name" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Validate with empty first and last names. Should return 2 validation errors.
    $submission = [
      ['fields' => ['middle_name' => 'Person']],
    ];
    $result = Afform::validate()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->execute();

    $this->assertCount(1, $result);
    $this->assertCount(2, $result->first()['errors']);
    $msg = $this->getBlockingErrorMessages($result);
    $this->assertStringContainsString('First Name is a required field', $msg);
    $this->assertStringContainsString('Last Name is a required field', $msg);

    // Validate with valid values. Should return no errors.
    $validSubmission = [
      ['fields' => ['first_name' => 'John', 'last_name' => 'Doe']],
    ];
    $validResult = Afform::validate()
      ->setName($this->formName)
      ->setValues(['Individual1' => $validSubmission])
      ->execute();

    $this->assertCount(1, $validResult);
    $validResponse = $validResult->first();
    $this->assertEmpty($validResponse);
  }

  public function testNonBlockingErrorDoesNotStopSubmission(): void {
    $this->useValues([
      'layout' => self::$simpleLayout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);
    \Civi::dispatcher()->addListener('civi.afform.validate', function(AfformValidateEvent $event) {
      $event->getResult()->addError('Just a warning', FALSE, 'test_warning', '', LogLevel::WARNING);
    });
    $values = ['Individual1' => [['fields' => ['first_name' => 'Warned', 'last_name' => 'Person']]]];

    $response = Afform::validate()
      ->setName($this->formName)
      ->setValues($values)
      ->execute()->first();
    $this->assertFalse($response['is_blocking_error']);
    $this->assertSame(LogLevel::WARNING, $response['max_error_level']);
    $this->assertSame('Just a warning', $response['errors'][0]->getMessage());

    $response = Afform::submit()
      ->setName($this->formName)
      ->setValues($values)
      ->execute()->first();
    $this->assertFalse($response['is_blocking_error']);
    $this->assertSame(LogLevel::WARNING, $response['max_error_level']);
    $this->assertSame('Just a warning', $response['errors'][0]->getMessage());
    $this->assertCount(1, Contact::get(FALSE)->addWhere('first_name', '=', 'Warned')->execute());
  }

  public function testDeprecatedEventErrorMethods(): void {
    $this->useValues([
      'layout' => self::$simpleLayout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);
    $errorsSeen = NULL;
    \Civi::dispatcher()->addListener('civi.afform.validate', function(AfformValidateEvent $event) use (&$errorsSeen) {
      @$event->setErrors(['Old style error']);
      @$event->addError('Another old style error');
      $errorsSeen = @$event->getErrors();
    });

    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['first_name' => 'Blocked', 'last_name' => 'Person']]]])
      ->execute();
    $this->assertSame(['Old style error', 'Another old style error'], $errorsSeen);
    $this->assertSame("Old style error\nAnother old style error", $this->getBlockingErrorMessages($result));
    $this->assertCount(0, Contact::get(FALSE)->addWhere('first_name', '=', 'Blocked')->execute());
  }

  private static string $simpleLayout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

}
