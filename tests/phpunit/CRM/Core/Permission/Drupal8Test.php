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

/**
 * Class CRM_Core_Permission_Drupal8Test
 *
 * @group headless
 */
class CRM_Core_Permission_Drupal8Test extends CiviUnitTestCase {

  /**
   * Drupal permission descriptions are included in the permission palette.
   */
  public function testGetAvailablePermissionsIncludesDescription(): void {
    $permissionClass = new class extends CRM_Core_Permission_Drupal8 {

      /**
       * {@inheritdoc}
       */
      protected function getDrupalPermissions(): array {
        return [
          'access content' => [
            'title' => 'Access <em>content</em>',
            'description' => 'View published <strong>content</strong>.',
            'provider' => 'node',
          ],
          'administer nodes' => [
            'title' => 'Administer <em>nodes</em>',
            'provider' => 'node',
          ],
        ];
      }

      /**
       * {@inheritdoc}
       */
      protected function getInstalledModules(): array {
        return ['node' => ['name' => 'Node']];
      }

    };

    $permissions = $permissionClass->getAvailablePermissions();

    $this->assertSame('Node: Access content', $permissions['Drupal:access content']['title']);
    $this->assertSame('View published <strong>content</strong>.', $permissions['Drupal:access content']['description']);
    $this->assertNull($permissions['Drupal:administer nodes']['description']);
  }

}
