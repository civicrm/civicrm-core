<?php

use Civi\Api4\Contact;
use Civi\Api4\File;

/**
 * Deleting through the file download route civicrm/file.
 *
 * @group headless
 */
class CRM_Core_Page_FileTest extends CiviUnitTestCase {

  private const KNOWN_FILE = 'known_file_244.png';

  private array $writtenFiles = [];

  public function setUp(): void {
    parent::setUp();
    $this->writeUpload(self::KNOWN_FILE, 'png');
    $this->createLoggedInUser();
    $this->setPermissions(['access CiviCRM', 'access uploaded files']);
  }

  public function tearDown(): void {
    $_GET = $_REQUEST = [];
    foreach ($this->writtenFiles as $path) {
      if (file_exists($path)) {
        unlink($path);
      }
    }
    $this->quickCleanup(['civicrm_entity_file', 'civicrm_file'], TRUE);
    parent::tearDown();
  }

  public function testKnownFileNameDoesNotDeleteAnUnattachedFile(): void {
    $targetId = $this->createStoredFile('unattached_244.txt');

    $this->runFilePage(['filename' => self::KNOWN_FILE, 'mime-type' => 'image/png', 'id' => $targetId, 'action' => 'delete', 'confirmed' => 1]);

    $this->assertTrue($this->fileRecordExists($targetId), 'A known file name deleted another, unattached file');
  }

  public function testKnownFileNameDoesNotDeleteACustomFieldFile(): void {
    [$contactId, $fieldName] = $this->createContactWithFileField();
    $targetId = $this->createStoredFile('custom_field_244.txt');
    Contact::update(FALSE)->addWhere('id', '=', $contactId)->addValue($fieldName, $targetId)->execute();

    $this->runFilePage(['filename' => self::KNOWN_FILE, 'mime-type' => 'image/png', 'id' => $targetId, 'action' => 'delete', 'confirmed' => 1]);

    $this->assertTrue($this->fileRecordExists($targetId), "A known file name deleted a file in another contact's custom field");
  }

  public function testDownloadLinkDoesNotDeleteItsFile(): void {
    $targetId = $this->createStoredFile('signed_244.txt');
    $downloadHash = CRM_Core_BAO_File::generateFileHash(NULL, $targetId);

    $this->runFilePage(['id' => $targetId, 'fcs' => $downloadHash, 'action' => 'delete', 'confirmed' => 1]);

    $this->assertTrue($this->fileRecordExists($targetId), 'A download link deleted its file');
  }

  /**
   * Control: the delete link of a custom field removes the file.
   */
  public function testDeleteLinkOfACustomFieldDeletesTheFile(): void {
    [$contactId, $fieldName, $fieldId] = $this->createContactWithFileField();
    $targetId = $this->createStoredFile('control_244.txt');
    Contact::update(FALSE)->addWhere('id', '=', $contactId)->addValue($fieldName, $targetId)->execute();

    $this->runFilePage(['id' => $targetId, 'fid' => $fieldId, 'fcs' => CRM_Core_BAO_File::generateFileDeleteHash($targetId), 'action' => 'delete', 'confirmed' => 1]);

    $this->assertFalse($this->fileRecordExists($targetId), 'The delete link of the custom field did not delete the file');
  }

  private function runFilePage(array $params): void {
    $_GET = $_REQUEST = $params;
    ob_start();
    try {
      (new CRM_Core_Page_File())->run();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // Download or redirect.
    }
    finally {
      ob_end_clean();
    }
  }

  private function writeUpload(string $name, string $content): void {
    $path = CRM_Core_Config::singleton()->customFileUploadDir . $name;
    file_put_contents($path, $content);
    $this->writtenFiles[] = $path;
  }

  private function createStoredFile(string $name): int {
    $file = $this->createTestEntity('File', ['file_name' => $name, 'mime_type' => 'text/plain', 'content' => 'content'], $name);
    $this->writtenFiles[] = CRM_Core_Config::singleton()->customFileUploadDir . CRM_Core_DAO_File::getDbVal('uri', $file['id']);
    return $file['id'];
  }

  private function createContactWithFileField(): array {
    $this->createTestEntity('CustomGroup', ['name' => 'Docs244', 'title' => 'Docs', 'extends' => 'Individual']);
    $fieldId = $this->createTestEntity('CustomField', ['custom_group_id.name' => 'Docs244', 'name' => 'doc', 'label' => 'Doc', 'data_type' => 'File', 'html_type' => 'File'])['id'];
    $contactId = $this->individualCreate([], 'fileOwner');
    return [$contactId, 'Docs244.doc', $fieldId];
  }

  private function fileRecordExists(int $fileId): bool {
    return File::get(FALSE)->addWhere('id', '=', $fileId)->execute()->count() === 1;
  }

}
