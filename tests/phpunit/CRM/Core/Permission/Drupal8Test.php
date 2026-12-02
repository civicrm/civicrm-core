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
            'title' => new CRM_Core_Permission_Drupal8Test_Markup('Access <em>content</em>'),
            'description' => new CRM_Core_Permission_Drupal8Test_Markup('View published <strong>content</strong>.'),
            'provider' => 'node',
          ],
          'administer nodes' => [
            'title' => new CRM_Core_Permission_Drupal8Test_Markup('Administer <em>nodes</em>'),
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
    $this->assertIsString($permissions['Drupal:access content']['description']);
    $this->assertSame('View published content.', $permissions['Drupal:access content']['description']);
    $this->assertNull($permissions['Drupal:administer nodes']['description']);
  }

}

/**
 * Minimal stand-in for Drupal's TranslatableMarkup.
 *
 * Drupal returns permission titles and descriptions as markup objects. They are
 * both stringable and JSON-serializable, so json_encode() makes them look like
 * strings even though is_string() returns FALSE.
 */
class CRM_Core_Permission_Drupal8Test_Markup implements \JsonSerializable, \Stringable {

  public function __construct(private string $text) {
  }

  public function __toString(): string {
    return $this->text;
  }

  public function jsonSerialize(): string {
    return $this->text;
  }

}
