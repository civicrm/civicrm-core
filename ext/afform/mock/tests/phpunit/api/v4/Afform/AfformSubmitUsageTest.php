<?php
namespace Civi\ext\afform\mock\tests\phpunit\api\v4\Afform;

use api\v4\Afform\AfformUsageTestCase;
use Civi\Api4\Afform;
use Civi\Api4\AfformSubmission;
use Civi\Api4\Contact;
use Civi\Api4\Email;

/**
 * Test case for Afform with autocomplete.
 *
 * @group headless
 */
class AfformSubmitUsageTest extends AfformUsageTestCase {

  public function testSubmitWithDisplayOnlyFields(): void {

    $layout = <<<EOHTML
      <af-form ctrl="afform">
        <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
        <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
          <af-field name="first_name" defn="{input_type: 'DisplayOnly', required: true}" />
          <af-field name="last_name" />
        </fieldset>
        <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
        <af-field defn="{input_type: 'Text', name: 'test_field'}" />
      </af-form>
    EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    $cid = $this->saveTestRecords('Individual', [
      'records' => [
        ['first_name' => 'One', 'last_name' => 'Person'],
      ],
    ])->column('id');

    $prefill = Afform::prefill()
      ->setName($this->formName)
      ->setFillMode('form')
      ->setArgs(['Individual1' => $cid])
      ->execute()
      ->indexBy('name');
    $this->assertCount(1, $prefill['Individual1']['values']);
    $this->assertSame('One', $prefill['Individual1']['values'][0]['fields']['first_name']);
    $this->assertSame('Person', $prefill['Individual1']['values'][0]['fields']['last_name']);

    // Submit with empty first_name: should not hit a validation error because DisplayOnly fields cannot be required
    $submission = [
      ['fields' => ['last_name' => 'Person']],
    ];
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => $submission])
      ->setArgs(['Individual1' => $cid])
      ->execute();
    $this->assertSame($cid[0], $result[0]['Individual1'][0]['id']);
  }

  public function testSubmitWithTokensInConfirmationMessage(): void {
    $layout = <<<EOHTML
      <af-form ctrl="afform">
        <af-entity data="{source: 'Hello'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC"  />
        <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
          <af-field name="first_name" />
          <af-field name="last_name" />
          <div af-join="Email" actions="{update: true, delete: true}" data="{location_type_id: 1}">
            <div class="af-container af-layout-inline">
              <af-field name="email" />
            </div>
          </div>
          <div af-join="Email" actions="{update: true, delete: true}" data="{location_type_id: 2}">
            <div class="af-container af-layout-inline">
              <af-field name="email" />
            </div>
          </div>
        </fieldset>
        <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
      </af-form>
    EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
      'confirmation_type' => 'show_confirmation_message',
      'confirmation_message' => '
        <p>Thank you "[Individual1.0.first_name] [Individual1.0.last_name]".</p>
        <p>You are now registered as [Individual1.0.source] ID_[Individual1.0.id].</p>
        <p>Your home email is [Individual1.0.Email.0.email] (ID [Individual1.0.Email.0.id]).</p>
        <p>Your work email is [Individual1.0.Email.1.email] (ID [Individual1.0.Email.1.id]).</p>
      ',
    ]);

    // Submit with new contact
    $submission = [
      'Individual1' => [
        0 => [
          'fields' => [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
          ],
          'joins' => [
            'Email' => [
              0 => [
                'email' => 'jane@home.com',
              ],
              1 => [
                'email' => 'jane@work.com',
              ],
            ],
          ],
        ],
      ],
    ];

    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues($submission)
      ->execute();

    $contactId = $result[0]['Individual1'][0]['id'];
    $emails = \Civi\Api4\Email::get(FALSE)
      ->addWhere('contact_id', '=', $contactId)
      ->execute()
      ->indexBy('location_type_id');

    $expectedLines = [
      "<p>Thank you \"Jane Doe\".</p>",
      "<p>You are now registered as Hello ID_{$contactId}.</p>",
      "<p>Your home email is jane@home.com (ID {$emails[1]['id']}).</p>",
      "<p>Your work email is jane@work.com (ID {$emails[2]['id']}).</p>",
    ];
    foreach ($expectedLines as $line) {
      $this->assertStringContainsString($line, $result[0]['message']);
    }
  }

  public function testSubmitWithRecaptcha(): void {
    \Civi::settings()->set('recaptchaPrivateKey', 'test_private_key');
    \Civi::settings()->set('recaptchaPublicKey', 'test_public_key');

    $layout = <<<EOHTML
      <af-form ctrl="afform">
        <af-entity data="{source: 'Hello'}" type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC"  />
        <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
          <af-field name="first_name" />
          <af-field name="last_name" />
        </fieldset>
        <crm-recaptcha2 />
        <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
      </af-form>
    EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with recaptcha2 token in the extra entity (which replicates what FormBuilder does)
    $submission = [
      'Individual1' => [
        ['fields' => ['first_name' => 'Jane', 'last_name' => 'Doe']],
      ],
      'extra' => [
        'recaptcha2' => '',
      ],
    ];

    $this->expectException(\CRM_Core_Exception::class);
    $this->expectExceptionMessage('Please go back and complete the CAPTCHA');

    Afform::submit()
      ->setName($this->formName)
      ->setValues($submission)
      ->execute();
  }

  public function testSubmitWithRepeatMinZero(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" />
  </fieldset>
  <div af-join="Email" min="0" af-repeat="Add">
    <af-field name="email" defn="{required: true}" />
  </div>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // Submit with zero items for the Email block: should succeed.
    $submissionZeroItems = [
      'Individual1' => [
        [
          'fields' => ['first_name' => 'Jane', 'last_name' => 'Doe'],
          'joins' => [
            'Email' => [],
          ],
        ],
      ],
    ];

    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues($submissionZeroItems)
      ->execute();

    $this->assertNotEmpty($result[0]['Individual1'][0]['id']);

    // Submit with 1 empty item for the Email block: should trigger validation error.
    $submissionOneEmptyItem = [
      'Individual1' => [
        [
          'fields' => ['first_name' => 'Jane', 'last_name' => 'Doe'],
          'joins' => [
            'Email' => [[]],
          ],
        ],
      ],
    ];

    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues($submissionOneEmptyItem)
        ->execute();
      $this->fail('Should have thrown validation exception');
    }
    catch (\CRM_Core_Exception $e) {
    }
    $this->assertSame('Email is a required field.', $e->getMessage());
  }

  /**
   * A Hidden field's afform_default can be a relative date filter value (e.g. "this.day"
   * for Today); the entity's create action needs the absolute date it represents, not
   * the filter string itself.
   */
  public function testSubmitConvertsRelativeDateDefaultOnHiddenField(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" />
    <af-field name="birth_date" defn="{input_type: 'Hidden', afform_default: 'this.day'}" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    $lastName = uniqid('RelativeDate');
    $submission = [
      'Individual1' => [
        ['fields' => ['first_name' => 'Jane', 'last_name' => $lastName]],
      ],
    ];
    // Pin the DB session's clock so CURDATE() (what relativeToSql() resolves "this.day"
    // against) is deterministic, rather than racing a real midnight rollover.
    \CRM_Core_DAO::executeQuery('SET @@session.timestamp = %1', [1 => [strtotime('2020-08-01 01:00:00'), 'Integer']]);
    try {
      $result = Afform::submit()
        ->setName($this->formName)
        ->setValues($submission)
        ->execute();
    }
    finally {
      \CRM_Core_DAO::executeQuery('SET @@session.timestamp = DEFAULT');
    }

    $contactId = $result[0]['Individual1'][0]['id'];
    $birthDate = \Civi\Api4\Contact::get(FALSE)
      ->addWhere('id', '=', $contactId)
      ->addSelect('birth_date')
      ->execute()->single()['birth_date'];
    $this->assertSame('2020-08-01', $birthDate);
  }

  /**
   * A database error during entity save must fail the submission rather than be reported
   * as saved, while other errors stay silently ignored for optional entities left blank.
   *
   * Custom values are written by their own INSERT after the entity itself is saved, so a
   * rejection there used to leave the submitter with a confirmation message and an entity
   * whose custom fields were all empty.
   */
  public function testSubmitReportsDatabaseError(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC"  />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="last_name" />
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    // A database error means data was lost, so it must reach the user.
    $lastName = uniqid('DbError');
    try {
      $this->submitWhileFailing(new \Civi\Core\Exception\DBQueryException('Simulated database failure'), $lastName);
      $this->fail('Should have thrown exception');
    }
    catch (\Civi\Core\Exception\DBQueryException $e) {
      $this->assertSame('Simulated database failure', $e->getMessage());
    }
    $this->assertCount(0, \Civi\Api4\Contact::get(FALSE)->addWhere('last_name', '=', $lastName)->execute());

    // Anything else is still ignored, so an optional entity left blank does not break the form.
    $lastName = uniqid('Ignored');
    $this->submitWhileFailing(new \CRM_Core_Exception('Simulated non-database failure'), $lastName);
    $this->assertCount(0, \Civi\Api4\Contact::get(FALSE)->addWhere('last_name', '=', $lastName)->execute());
  }

  /**
   * Submit the form with the given exception thrown while the contact is being saved.
   */
  private function submitWhileFailing(\Throwable $failure, string $lastName): void {
    $listen = function ($event) use ($failure) {
      if ($event instanceof \Civi\Core\Event\PreEvent && $event->action === 'create') {
        throw $failure;
      }
    };
    try {
      \Civi::dispatcher()->addListener('hook_civicrm_pre', $listen);
      Afform::submit()
        ->setName($this->formName)
        ->setValues(['Individual1' => [['fields' => ['last_name' => $lastName]]]])
        ->execute();
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_pre', $listen);
    }
  }

  /**
   * Ensure saveJoins() does not allow ids of join entities that do not belong
   * to the parent entity.
   */
  public function testSaveJoinsDoesNotAllowForeignIds(): void {
    $layout = <<<EOHTML
<af-form ctrl="afform">
  <af-entity type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="FBAC" />
  <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
    <af-field name="first_name" />
    <af-field name="last_name" />
    <div af-join="Email" min="1" af-repeat="Add">
      <afblock-contact-email></afblock-contact-email>
    </div>
  </fieldset>
  <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
</af-form>
EOHTML;

    $this->useValues([
      'layout' => $layout,
      'is_public' => TRUE,
      'permission' => ['*always allow*'],
    ]);

    $contact = $this->createTestRecord('Individual', [
      'first_name' => 'Alice',
      'last_name' => 'Tester',
    ]);

    $email1 = $this->createTestRecord('Email', [
      'contact_id' => $contact['id'],
      'email' => 'alice1@example.com',
      'location_type_id' => 1,
      'is_primary' => TRUE,
    ]);

    $email2 = $this->createTestRecord('Email', [
      'contact_id' => $contact['id'],
      'email' => 'alice2@example.com',
      'location_type_id' => 2,
      'is_primary' => FALSE,
    ]);

    $otherContact = $this->createTestRecord('Individual', [
      'first_name' => 'Bob',
      'last_name' => 'Victim',
    ]);

    $otherEmail = $this->createTestRecord('Email', [
      'contact_id' => $otherContact['id'],
      'email' => 'bob@example.com',
      'location_type_id' => 1,
      'is_primary' => TRUE,
    ]);

    $submission = [
      'Individual1' => [
        [
          'fields' => [
            'id' => $contact['id'],
            'first_name' => 'Alice',
            'last_name' => 'Tester',
          ],
          'joins' => [
            'Email' => [
              ['email' => 'alice1@example.com', 'location_type_id' => 1],
              ['email' => 'alice2@example.com', 'location_type_id' => 2],
              ['id' => $otherEmail['id'], 'email' => 'hacked@example.com', 'location_type_id' => 1],
            ],
          ],
        ],
      ],
    ];

    try {
      Afform::submit()
        ->setName($this->formName)
        ->setValues($submission)
        ->execute();
    }
    catch (\CRM_Core_Exception $e) {
    }

    $victimEmail = Email::get(FALSE)
      ->addWhere('id', '=', $otherEmail['id'])
      ->execute()
      ->first();

    $this->assertSame('bob@example.com', $victimEmail['email']);
    $this->assertEquals($otherContact['id'], $victimEmail['contact_id']);
  }

  public function testDraftWithDisplayOnlyFields(): void {
    $layout = <<<EOHTML
      <af-form ctrl="afform">
        <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" url-autofill="1" security="RBAC" />
        <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
          <af-field name="first_name" defn="{input_type: 'DisplayOnly'}" />
          <af-field name="last_name" />
        </fieldset>
        <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
      </af-form>
    EOHTML;

    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);

    $loggedInUser = $this->createLoggedInUser();
    Contact::update(FALSE)
      ->addWhere('id', '=', $loggedInUser)
      ->addValue('first_name', 'InitialFirst')
      ->addValue('last_name', 'InitialLast')
      ->execute();

    // 1. Submit a draft with an empty (or stale) display-only field and an edited last_name
    Afform::submitDraft()
      ->setName($this->formName)
      ->setValues([
        'Individual1' => [
          [
            'fields' => [
              'first_name' => '',
              'last_name' => 'DraftModifiedLast',
            ],
          ],
        ],
      ])
      ->execute();

    // Verify Fix 1: Display-only field first_name is not stored in civicrm_afform_submission draft
    $savedDraft = AfformSubmission::get(FALSE)
      ->addWhere('contact_id', '=', $loggedInUser)
      ->addWhere('status_id:name', '=', 'Draft')
      ->addWhere('afform_name', '=', $this->formName)
      ->execute()
      ->first();

    $this->assertNotEmpty($savedDraft);
    $this->assertArrayNotHasKey('first_name', $savedDraft['data']['Individual1'][0]['fields']);
    $this->assertSame('DraftModifiedLast', $savedDraft['data']['Individual1'][0]['fields']['last_name']);

    // 2. An admin modifies the display-only field in the database
    Contact::update(FALSE)
      ->addWhere('id', '=', $loggedInUser)
      ->addValue('first_name', 'AdminUpdatedFirst')
      ->execute();

    // 3. User revisits form: prefill should merge draft while reflecting the updated display-only field
    $prefill = Afform::prefill()
      ->setName($this->formName)
      ->setFillMode('form')
      ->setArgs(['Individual1' => [$loggedInUser]])
      ->execute()
      ->indexBy('name');

    $this->assertSame('AdminUpdatedFirst', $prefill['Individual1']['values'][0]['fields']['first_name']);
    $this->assertSame('DraftModifiedLast', $prefill['Individual1']['values'][0]['fields']['last_name']);

    // 4. Verify Fix 2: Even if an existing draft in DB contains a display-only field (e.g. empty string),
    // prefill should ignore the display-only value from the draft.
    AfformSubmission::update(FALSE)
      ->addWhere('id', '=', $savedDraft['id'])
      ->addValue('data', [
        'Individual1' => [
          [
            'fields' => [
              'first_name' => '',
              'last_name' => 'LegacyDraftLast',
            ],
          ],
        ],
      ])
      ->execute();

    $prefillLegacy = Afform::prefill()
      ->setName($this->formName)
      ->setFillMode('form')
      ->setArgs(['Individual1' => [$loggedInUser]])
      ->execute()
      ->indexBy('name');

    $this->assertSame('AdminUpdatedFirst', $prefillLegacy['Individual1']['values'][0]['fields']['first_name']);
    $this->assertSame('LegacyDraftLast', $prefillLegacy['Individual1']['values'][0]['fields']['last_name']);
  }

  public function testDraftRestoresExtraFields(): void {
    $layout = <<<EOHTML
      <af-form ctrl="afform">
        <af-entity data="{contact_type: 'Individual'}" type="Contact" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
        <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
          <af-field name="first_name" />
          <af-field defn="{name: 'note', input_type: 'Text', label: 'Note'}" />
        </fieldset>
      </af-form>
    EOHTML;
    $this->useValues([
      'layout' => $layout,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
    ]);
    $this->createLoggedInUser();

    Afform::submitDraft()
      ->setName($this->formName)
      ->setValues([
        'Individual1' => [['fields' => ['first_name' => 'DraftFirst']]],
        'extra' => ['fields' => ['note' => 'DraftNote']],
      ])
      ->execute();

    $prefill = Afform::prefill()
      ->setName($this->formName)
      ->setFillMode('form')
      ->execute()
      ->indexBy('name');
    $this->assertSame('DraftFirst', $prefill['Individual1']['values'][0]['fields']['first_name']);
    $this->assertSame(['fields' => ['note' => 'DraftNote']], $prefill['extra']['values']);
  }

  /**
   * Submitted values are escaped when they replace tokens in the confirmation message.
   */
  public function testConfirmationMessageEscapesTokenValues(): void {
    $this->useValues([
      'layout' => self::NAME_FORM_LAYOUT,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
      'create_submission' => TRUE,
      'manual_processing' => TRUE,
      'confirmation_type' => 'show_confirmation_message',
      'confirmation_message' => '<p>Thanks [Individual1.0.first_name] [Individual1.0.last_name]!</p>',
    ]);
    $values = ['Individual1' => [['fields' => ['first_name' => '<b data-test="1">Jane</b>', 'last_name' => '[Individual1.0.id]']]]];

    $result = Afform::submit()->setName($this->formName)->setValues($values)->execute();
    $expected = '<p>Thanks &lt;b data-test=&quot;1&quot;&gt;Jane&lt;/b&gt; [Individual1.0.id]!</p>';
    $this->assertSame($expected, $result[0]['message']);

    // A reviewer processing the stored submission gets the same escaped message.
    $submission = AfformSubmission::get(FALSE)->addWhere('afform_name', '=', $this->formName)->execute()->single();
    $result = Afform::submit(FALSE)->setName($this->formName)->setArgs(['sid' => $submission['id']])->setValues($values)->execute();
    $this->assertStringStartsWith('<p>Thanks &lt;b data-test=&quot;1&quot;&gt;Jane&lt;/b&gt; ', $result[0]['message']);
    $this->assertStringNotContainsString('<b', $result[0]['message']);
  }

  /**
   * Submitted values are URL-encoded when they replace tokens in the redirect.
   */
  public function testRedirectEncodesTokenValues(): void {
    $this->useValues([
      'layout' => self::NAME_FORM_LAYOUT,
      'permission' => \CRM_Core_Permission::ALWAYS_ALLOW_PERMISSION,
      'confirmation_type' => 'redirect_to_url',
      'redirect' => 'civicrm/thanks?name=[Individual1.0.first_name]&cid=[Individual1.0.id]',
    ]);
    $result = Afform::submit()
      ->setName($this->formName)
      ->setValues(['Individual1' => [['fields' => ['first_name' => 'Jane&admin=1 #x', 'last_name' => 'Doe']]]])
      ->execute();
    $this->assertSame('civicrm/thanks?name=Jane%26admin%3D1%20%23x&cid=' . $result[0]['Individual1'][0]['id'], $result[0]['redirect']);
  }

  private const NAME_FORM_LAYOUT = <<<EOHTML
    <af-form ctrl="afform">
      <af-entity type="Individual" name="Individual1" label="Individual 1" actions="{create: true, update: true}" security="RBAC" />
      <fieldset af-fieldset="Individual1" class="af-container" af-title="Individual 1">
        <af-field name="first_name" />
        <af-field name="last_name" />
      </fieldset>
      <button class="af-button btn btn-primary" crm-icon="fa-check" ng-click="afform.submit()">Submit</button>
    </af-form>
  EOHTML;

}
