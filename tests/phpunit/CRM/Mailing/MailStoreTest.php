<?php

/**
 * @group headless
 */
class CRM_Mailing_MailStoreTest extends \CiviUnitTestCase {

  protected $workDir;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction(TRUE);
    $this->workDir = tempnam(sys_get_temp_dir(), 'mailstoretest');
    @unlink($this->workDir);
  }

  public function tearDown(): void {
    parent::tearDown();
    if (is_dir($this->workDir)) {
      CRM_Utils_File::cleanDir($this->workDir);
    }
  }

  /**
   * Create an example store (maildir) using default behaviors (no hooks).
   */
  public function testMaildirBasic(): void {
    $this->createMaildirSettings([
      'name' => __FUNCTION__,
    ]);
    $store = CRM_Mailing_MailStore::getStore(__FUNCTION__);
    $this->assertTrue($store instanceof CRM_Mailing_MailStore_Maildir);
  }

  /**
   * Create an example store (maildir) and change the driver via hook.
   */
  public function testMaildirHook(): void {
    // This hook swaps out the implementation used for 'Maildir' stores.
    Civi::dispatcher()
      ->addListener('hook_civicrm_alterMailStore', function ($e) {
        if ($e->params['protocol'] === 'Maildir') {
          $e->params['factory'] = function ($mailSettings) {
            $this->assertSame('testMaildirHook', $mailSettings['name']);
            // Make a fake object that technically meets the contract of 'MailStore'
            return new class extends CRM_Mailing_MailStore {

              public function frobnicate() {
                return 'totally';
              }

            };
          };
        }
      });

    $this->createMaildirSettings([
      'name' => __FUNCTION__,
    ]);
    $store = CRM_Mailing_MailStore::getStore(__FUNCTION__);

    // The hook gave us an unusual instance of MailStore.
    $this->assertTrue($store instanceof CRM_Mailing_MailStore);
    $this->assertFalse($store instanceof CRM_Mailing_MailStore_Maildir);
    $this->assertSame('totally', $store->frobnicate());
  }

  public function testFailedReplyIsIgnoredAndNextReplyIsProcessed(): void {
    $contactID = $this->individualCreate();
    $email = $this->createTestEntity('Email', ['contact_id' => $contactID, 'email' => 'sender@example.org']);
    $mailing = $this->createTestEntity('Mailing', [
      'name' => 'Forward replies',
      'subject' => 'Test',
      'forward_replies' => TRUE,
      'replyto_email' => 'forward@example.org',
      'override_verp' => FALSE,
    ]);
    $job = $this->createTestEntity('MailingJob', ['mailing_id' => $mailing['id'], 'status' => 'Complete']);
    $queue = $this->createTestEntity('MailingEventQueue', [
      'mailing_id' => $mailing['id'],
      'job_id' => $job['id'],
      'contact_id' => $contactID,
      'email_id' => $email['id'],
      'hash' => 'abcdef1234567890',
    ]);
    [$verp] = CRM_Mailing_BAO_Mailing::getVerpAndUrls($job['id'], $queue['id'], $queue['hash']);
    $inbox = [];
    foreach (['first', 'second'] as $key) {
      $set = new ezcMailVariableSet("From: sender@example.org\r\nTo: {$verp['reply']}\r\nSubject: $key\r\n\r\nReply");
      $inbox[$key] = (new ezcMailParser())->parseMail($set)[0];
    }

    $calls = [];
    $store = new CRM_Utils_FakeObject([
      'fetchNext' => function () use (&$inbox) {
        return array_splice($inbox, 0);
      },
      'markProcessed' => function ($key) use (&$calls) {
        $calls[] = "processed $key";
      },
      'markIgnored' => function ($key) use (&$calls) {
        $calls[] = "ignored $key";
      },
      'expunge' => function () {},
    ]);
    $this->hookClass->setHook('civicrm_alterMailStore', function (&$params) use ($store) {
      $params['factory'] = fn() => $store;
    });
    $this->hookClass->setHook('civicrm_emailProcessor', function () use (&$calls) {
      $calls[] = 'hook';
    });
    $mailer = $this->createMock(Mail::class);
    $mailer->expects($this->exactly(2))->method('send')->with('forward@example.org')
      ->willReturnOnConsecutiveCalls(PEAR::raiseError('Delivery failed', NULL, PEAR_ERROR_RETURN), TRUE);
    $this->hookClass->setHook('civicrm_alterMailer', function (&$transport) use ($mailer) {
      $transport = $mailer;
    });

    $this->expectOutputString("Failed to forward the mailing reply for queue ID {$queue['id']}.\n");
    CRM_Utils_Mail_EmailProcessor::processBounces(FALSE);
    $this->assertSame(['ignored first', 'hook', 'processed second'], $calls);
  }

  /**
   * Create a "MailSettings" record for maildir store.
   * @param array $values
   *   Some values to set
   * @return array
   */
  private function createMaildirSettings($values = []):array {
    mkdir($this->workDir);
    $defaults = [
      'protocol:name' => 'Maildir',
      'name' => NULL,
      'source' => $this->workDir,
      'domain' => 'maildir.example.com',
      'username' => 'pass-my-name',
      'password' => 'pass-my-pass',
    ];
    $mailSettings = \Civi\Api4\MailSettings::create(0)
      ->setValues(array_merge($defaults, $values))
      ->execute()
      ->single();
    return $mailSettings;
  }

}
