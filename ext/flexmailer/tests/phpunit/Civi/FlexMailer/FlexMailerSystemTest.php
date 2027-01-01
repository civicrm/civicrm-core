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
namespace Civi\FlexMailer;

/**
 * Test that content produced by CiviMail looks the way it's expected.
 *
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 * @version $Id: Job.php 30879 2010-11-22 15:45:55Z shot $
 *
 */
use Civi\Core\Event\GenericHookEvent;

// For compat w/v4.6 phpunit
require_once 'tests/phpunit/CRM/Mailing/MailingSystemTestBase.php';

/**
 * Class FlexMailerSystemTest
 *
 * FlexMailerSystemTest checks that overall composition and delivery of
 * CiviMail blasts works. It extends CRM_Mailing_MailingSystemTestBase
 * which provides the general test scenarios -- but this variation
 * checks that certain internal events/hooks fire.
 *
 * @group headless
 * @group civimail
 */
class FlexMailerSystemTest extends \CRM_Mailing_MailingSystemTestBase {

  public $_apiversion = 4;

  private $counts;

  /**
   * Whether the test sends mail, so every FlexMailer event should fire.
   *
   * @var bool
   */
  private $expectDelivery = TRUE;

  public function setUp(): void {
    // Activate before transactions are setup.
    $manager = \CRM_Extension_System::singleton()->getManager();
    if ($manager->getStatus('org.civicrm.flexmailer') !== \CRM_Extension_Manager::STATUS_INSTALLED) {
      $manager->install(['org.civicrm.flexmailer']);
    }

    parent::setUp();

    $dispatcher = \Civi::service('dispatcher');
    foreach (FlexMailer::getEventTypes() as $event => $class) {
      $dispatcher->addListener($event, [$this, 'handleEvent']);
    }

    $hooks = \CRM_Utils_Hook::singleton();
    $hooks->setHook('civicrm_alterMailParams',
      [$this, 'hook_alterMailParams']);
    $this->counts = [];
  }

  public function handleEvent(GenericHookEvent $e) {
    // We keep track of the events that fire during mail delivery.
    // At the end, we'll ensure that the correct events fired.
    $clazz = get_class($e);
    if (!isset($this->counts[$clazz])) {
      $this->counts[$clazz] = 1;
    }
    else {
      $this->counts[$clazz]++;
    }
  }

  /**
   * @see CRM_Utils_Hook::alterMailParams
   */
  public function hook_alterMailParams(&$params, $context = NULL) {
    $this->counts["hook_alterMailParams::$context"] = 1;
  }

  public function tearDown(): void {
    parent::tearDown();
    $this->assertNotEmpty($this->counts['hook_alterMailParams::flexmailer']);
    $this->assertEmpty($this->counts['hook_alterMailParams::civimail'] ?? NULL);
    if (!$this->expectDelivery) {
      return;
    }
    foreach (FlexMailer::getEventTypes() as $event => $class) {
      $this->assertTrue(
        $this->counts[$class] > 0,
        "If FlexMailer is active, $event should fire at least once."
      );
    }
  }

  /**
   * A scheme typed in front of a URL token is not doubled in the preview.
   */
  public function testMailerPreviewExtraScheme(): void {
    // Preview only composes; nothing is walked or sent.
    $this->expectDelivery = FALSE;
    $contactID = $this->individualCreate();
    $displayName = $this->callAPISuccess('contact', 'get', ['id' => $contactID]);
    $displayName = $displayName['values'][$contactID]['display_name'];
    $this->assertNotEmpty($displayName);

    $params = $this->_params;
    /** @noinspection HttpUrlsUsage */
    $params['body_html'] = '<a href="http://{action.unsubscribeUrl}">Unsubscribe written in ckeditor</a>';
    $params['api.Mailing.preview'] = [
      'id' => '$value.id',
      'contact_id' => $contactID,
    ];
    $params['options']['force_rollback'] = 1;

    $result = $this->callApiV3Success('Mailing', 'create', $params);
    $previewResult = $result['values'][$result['id']]['api.Mailing.preview'];
    $this->assertMatchesRegularExpression('!>Unsubscribe written in ckeditor</a>!', $previewResult['values']['body_html']);
    $this->assertMatchesRegularExpression('!<a href="([^"]+)civicrm/mailing/unsubscribe&amp;reset=1&amp;jid=&amp;qid=&amp;h=\w*">!', $previewResult['values']['body_html']);
    $this->assertStringNotContainsString("http://http://", $previewResult['values']['body_html']);
  }

  /**
   * Test to check Activity being created on mailing Job.
   *
   */
  public function testMailingActivityCreate(): void {
    $subject = uniqid('testMailingActivityCreate');
    $this->runMailingSuccess([
      'subject' => $subject,
      'body_html' => 'Test Mailing Activity Create',
      'scheduled_id' => $this->individualCreate(),
    ]);

    $this->callAPISuccessGetCount('activity', [
      'activity_type_id:name' => 'Bulk Email',
      'status_id:name' => 'Completed',
      'subject' => $subject,
    ], 1);
  }

  /**
   * Test the auto-respond email, including token presence.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailingReplyAutoRespond(): void {
    // Because our parent class marks the _groupID as private, we can't use that :-(
    $group_1 = $this->groupCreate([
      'name' => 'Test Group Mailing Reply',
      'title' => 'Test Group Mailing Reply',
    ]);
    $this->createContactsInGroup(1, $group_1);
    $domainAddress = \Civi\Api4\Address::get(FALSE)
      ->addWhere('contact_id', '=', \CRM_Core_BAO_Domain::getDomain()->id)
      ->addOrderBy('is_primary', 'DESC')
      ->execute()->first();
    if ($domainAddress) {
      \Civi\Api4\Address::update(FALSE)
        ->setValues(['street_address' => 'Sesame Street'])
        ->addWhere('id', '=', $domainAddress['id'])
        ->execute();
    }
    else {
      $this->callAPISuccess('Address', 'create', ['street_address' => 'Sesame Street', 'contact_id' => 1, 'version' => 4]);
    }
    // Also _mut is private to the parent, so we have to make our own:
    $mut = new \CiviMailUtils($this, TRUE);

    $replyComponent = $this->callAPISuccess('MailingComponent', 'get', ['id' => \CRM_Mailing_PseudoConstant::defaultComponent('Reply', ''), 'sequential' => 1])['values'][0];
    $replyComponent['body_html'] .= ' {domain.address} ';
    $replyComponent['body_txt'] = ($replyComponent['body_txt'] ?? '') . ' {domain.address} ';
    $this->callAPISuccess('MailingComponent', 'create', $replyComponent);

    // Create initial mailing to the group.
    $mailingParams = [
      'name'           => 'Mailing Reply: mailing ',
      'subject'        => 'Mailing Reply: test',
      'created_id'     => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'groups'         => ['include' => [$group_1]],
      'scheduled_date' => 'now',
      'body_text'      => 'Please just {action.unsubscribeUrl}',
      'auto_responder' => 1,
      'reply_id'       => $replyComponent['id'],
    ];

    // The following code is exactly the same as runMailingSuccess() except that we store the ID of the mailing.
    $this->callAPIV3Success('Mailing', 'create', $mailingParams);
    $mut->assertRecipients([]);
    $this->callApiV3Success('Job', 'process_mailing', ['runInNonProductionEnvironment' => TRUE]);

    $allMessages = $mut->getAllMessages('ezc');
    $this->assertCount(1, $allMessages);

    // So far so good.
    $message = end($allMessages);
    $this->assertInstanceOf(\ezcMailText::class, $message->body);
    $this->assertSame('plain', $message->body->subType);
    $this->assertSame(1, preg_match(
      '@mailing/unsubscribe.*jid=(\d+)&qid=(\d+)&h=([0-9a-z]+)@',
      $message->body->text,
      $matches
    ));

    \CRM_Mailing_Event_BAO_MailingEventReply::reply(
      $matches[1],
      $matches[2],
      $matches[3]
    );
    $mut->checkMailLog([
      'Please Send Inquiries to Our Contact Email Address',
      'Sesame Street',
      'do-not-reply@chaos.org',
      'info@EXAMPLE.ORG',
      'mail1@nul.example.com',
    ], ['{domain.address}']);
  }

  /**
   * Test that a reply is forwarded to the mailing's replyto_email
   * when forward_replies is enabled.
   *
   * @throws \CRM_Core_Exception
   */
  public function testMailingReplyForward(): void {
    $group_1 = $this->groupCreate([
      'name' => 'Test Group Mailing Reply Forward',
      'title' => 'Test Group Mailing Reply Forward',
    ]);
    $this->createContactsInGroup(1, $group_1);
    // Also _mut is private to the parent, so we have to make our own:
    $mut = new \CiviMailUtils($this, TRUE);

    $mailingParams = [
      'name'            => 'Mailing Reply Forward: mailing',
      'subject'         => 'Mailing Reply Forward: test',
      'created_id'      => \CRM_Core_BAO_Domain::getDomain()->contact_id,
      'groups'          => ['include' => [$group_1]],
      'scheduled_date'  => 'now',
      'body_text'       => 'Please just {action.unsubscribeUrl}',
      'forward_replies' => 1,
      'replyto_email'   => 'forward-target@example.org',
    ];

    $this->callAPIV3Success('Mailing', 'create', $mailingParams);
    $mut->assertRecipients([]);
    $this->callApiV3Success('Job', 'process_mailing', ['runInNonProductionEnvironment' => TRUE]);

    $allMessages = $mut->getAllMessages('ezc');
    $this->assertCount(1, $allMessages);

    $message = end($allMessages);
    $this->assertSame(1, preg_match(
      '@mailing/unsubscribe.*jid=(\d+)&qid=(\d+)&h=([0-9a-z]+)@',
      $message->body->text,
      $matches
    ));

    $this->callAPIV3Success('Mailing', 'event_reply', [
      'event_queue_id' => $matches[2],
      'hash' => $matches[3],
      'bodyTxt' => 'This is my forwarded reply text.',
      'replyTo' => 'original-sender@example.org',
    ]);

    $mut->checkMailLog([
      'Re: Mailing Reply Forward: test',
      'forward-target@example.org',
      'Reply-To: original-sender@example.org',
      'This is my forwarded reply text.',
    ]);
  }

  /**
   * The mailing's Reply-To is sent even when it is the same as the From address.
   */
  public function testReplyToSameAsFrom(): void {
    // _mut is private to the parent.
    $mut = new \CiviMailUtils($this, TRUE);
    $this->runMailingSuccess([
      'subject' => 'Reply-To same as From',
      'body_text' => 'Please just {action.unsubscribeUrl}',
      'from_name' => 'Reply Test',
      'from_email' => 'reply-test@example.org',
      'replyto_email' => '"Reply Test" <reply-test@example.org>',
      'override_verp' => TRUE,
    ]);
    $mut->checkAllMailLog(['Reply-To: "Reply Test" <reply-test@example.org>']);
  }

  // ---- Boilerplate ----

  // The remainder of this class contains dummy stubs which make it easier to
  // work with the tests in an IDE.

  /**
   * Generate a fully-formatted mailing (with body_html content).
   *
   * @dataProvider urlTrackingExamples
   */
  public function testUrlTracking(
    $inputHtml,
    $htmlUrlRegex,
    $textUrlRegex,
    $params
  ): void {
    parent::testUrlTracking($inputHtml, $htmlUrlRegex, $textUrlRegex, $params);
  }

  public function testBasicHeaders(): void {
    parent::testBasicHeaders();
  }

  public function testText(): void {
    parent::testText();
  }

  public function testHtmlWithOpenTracking(): void {
    parent::testHtmlWithOpenTracking();
  }

  public function testHtmlWithOpenAndUrlTracking(): void {
    parent::testHtmlWithOpenAndUrlTracking();
  }

}
