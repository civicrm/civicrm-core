<?php
namespace Civi\Standalone;

use Civi\Test\EndToEndInterface;
use Civi\Test\HttpTestTrait;

/**
 * An anonymous request for a page it may not see gets the login form, and
 * nothing from the page it asked for.
 *
 * @group e2e
 */
class PermissionDeniedTest extends \PHPUnit\Framework\TestCase implements EndToEndInterface {

  use HttpTestTrait;

  public function setUp(): void {
    parent::setUp();
    if (CIVICRM_UF !== 'Standalone') {
      $this->markTestSkipped('Test only applies on Standalone');
    }
  }

  public static function getProtectedPages(): array {
    return [
      'CiviMail settings on the Angular base page' => ['civicrm/a', '"headerfooterList"'],
      'SearchKit settings' => ['civicrm/admin/search', '"crmSearchTasks"'],
      'FormBuilder editor settings' => ['civicrm/admin/afform', '"afGuiEditor"'],
    ];
  }

  /**
   * @dataProvider getProtectedPages
   */
  public function testAnonymousGetsLoginWithoutPageSettings(string $path, string $pageSetting): void {
    $response = $this->createGuzzle(['http_errors' => FALSE])->get($path);
    $this->assertStatusCode(403, $response);
    $this->assertBodyRegexp('/crmLogin/', $response, 'The login form was not shown');
    $this->assertNotBodyRegexp('/' . preg_quote($pageSetting, '/') . '/', $response, "The login page for $path carries that page's Angular settings");
  }

}
