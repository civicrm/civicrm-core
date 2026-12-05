<?php

/**
 * Test the legacy txtFile handling in CRM_SMS_Controller_Send.
 *
 * @group headless
 */
class CRM_SMS_Controller_SendTest extends CiviUnitTestCase {

  /**
   * Name of the fixture file in the upload directory.
   *
   * @var string
   */
  private $txtFileName;

  public function setUp(): void {
    parent::setUp();
    $this->txtFileName = 'sms-controller-send-test-' . CRM_Utils_String::createRandom(8, CRM_Utils_String::ALPHANUMERIC) . '.txt';
    file_put_contents(CRM_Core_Config::singleton()->uploadDir . $this->txtFileName, 'hello');
  }

  public function tearDown(): void {
    $path = CRM_Core_Config::singleton()->uploadDir . $this->txtFileName;
    if (file_exists($path)) {
      unlink($path);
    }
    unset($_REQUEST['txtFile']);
    parent::tearDown();
  }

  public function testValidTxtFileIsAccepted(): void {
    $_REQUEST['txtFile'] = $this->txtFileName;

    $controller = new CRM_SMS_Controller_Send('New Mass SMS');

    $this->assertSame(
      CRM_Core_Config::singleton()->uploadDir . $this->txtFileName,
      $controller->get('textFilePath')
    );
  }

  public function testPathTraversalTxtFileIsRejected(): void {
    $_REQUEST['txtFile'] = '../' . $this->txtFileName;

    $controller = new CRM_SMS_Controller_Send('New Mass SMS');

    $this->assertNull($controller->get('textFilePath'));
  }

}
