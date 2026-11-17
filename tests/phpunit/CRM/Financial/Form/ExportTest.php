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

use Civi\Api4\Batch;
use Civi\Test\FormTrait;

/**
 * @group headless
 */
class CRM_Financial_Form_ExportTest extends CiviUnitTestCase {

  use FormTrait;

  protected function tearDown(): void {
    $this->quickCleanup(['civicrm_batch', 'civicrm_contact']);
    parent::tearDown();
  }

  /**
   * The export form refuses a batch the user may not export.
   *
   * @dataProvider getRefusedExports
   */
  public function testExportRefusesBatch(bool $isOwnBatch, array $permissions): void {
    $this->assertSame('Open', $this->exportBatch($isOwnBatch, $permissions), 'The export form exported and closed a batch the user may not export.');
  }

  public static function getRefusedExports(): array {
    $clerk = ['access CiviCRM', 'access CiviContribute', 'create manual batch'];
    return [
      'no export permission' => [FALSE, $clerk],
      'own batch without export permission' => [TRUE, $clerk],
      'batch of another user' => [FALSE, array_merge($clerk, ['export own manual batches'])],
    ];
  }

  /**
   * Control: a user with export permission exports the batch.
   */
  public function testExportWithPermission(): void {
    $this->assertSame('Exported', $this->exportBatch(FALSE, ['access CiviCRM', 'access CiviContribute', 'create manual batch', 'export all manual batches']));
  }

  /**
   * Submit the export form for an open batch and return its status afterwards.
   */
  private function exportBatch(bool $isOwnBatch, array $permissions): string {
    $userID = $this->createLoggedInUser();
    $this->createTestEntity('Batch', [
      'title' => 'Accounting batch',
      'status_id:name' => 'Open',
      'created_id' => $isOwnBatch ? $userID : $this->individualCreate([], 'owner'),
    ]);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
    try {
      $this->getTestForm('CRM_Financial_Form_Export', ['export_format' => 'CSV'], ['id' => $this->ids['Batch']['default']])->processForm();
    }
    catch (CRM_Core_Exception $e) {
      // A refusal bounces or denies; the batch status covers both outcomes.
    }
    return Batch::get(FALSE)->addWhere('id', '=', $this->ids['Batch']['default'])->addSelect('status_id:name')->execute()->single()['status_id:name'];
  }

}
