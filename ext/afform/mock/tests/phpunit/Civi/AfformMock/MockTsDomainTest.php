<?php

namespace Civi\AfformMock;

use Civi\Test\Invasive;
use CRM_AfformMock_ExtensionUtil as E;

/**
 * Expressions such as `{{:: ts('...') }}` in a form an extension provides are
 * translated with that extension's catalogue first, then core's.
 *
 * @group headless
 * @group ang
 */
class MockTsDomainTest extends \PHPUnit\Framework\TestCase implements \Civi\Test\HeadlessInterface {

  const FORM = 'mockTsDomain';

  /**
   * @var array|null
   */
  private $originalPathVariables;

  /**
   * @var string|null
   */
  private $l10nDir;

  public function setUpHeadless() {
    return \Civi\Test::headless()->installMe(__DIR__)->apply();
  }

  public function tearDown(): void {
    \CRM_Core_I18n::singleton()->setLocale('en_US');
    unset(\Civi::$statics['CRM_Core_I18n']['singleton']['de_DE']);
    if ($this->originalPathVariables !== NULL) {
      Invasive::set([\Civi::paths(), 'variables'], $this->originalPathVariables);
    }
    if ($this->l10nDir) {
      \CRM_Utils_File::cleanDir($this->l10nDir, TRUE, FALSE);
    }
    parent::tearDown();
  }

  public function testFormModuleTranslatesWithTheProvidingExtension(): void {
    $this->assertSame(E::LONG_NAME, \Civi::service('angular')->getModule(self::FORM)['ext']);
  }

  public function testExpressionStringsUseTheExtensionCatalogueThenCore(): void {
    $this->l10nDir = sys_get_temp_dir() . '/afform-mock-l10n-' . uniqid();
    mkdir($this->l10nDir . '/de_DE/LC_MESSAGES', 0777, TRUE);
    $extensionDomain = \CRM_Extension_System::singleton()->getMapper()->keyToInfo(E::LONG_NAME)->file;
    $this->writeMoFile("$this->l10nDir/de_DE/LC_MESSAGES/$extensionDomain.mo", ['Text from the extension catalogue' => 'Text aus dem Erweiterungskatalog']);
    $this->writeMoFile("$this->l10nDir/de_DE/LC_MESSAGES/civicrm.mo", ['Text from the core catalogue' => 'Text aus dem Core-Katalog']);

    $this->originalPathVariables = Invasive::get([\Civi::paths(), 'variables']);
    Invasive::set([\Civi::paths(), 'variables'], ['civicrm.l10n' => ['path' => $this->l10nDir]] + $this->originalPathVariables);
    (new \Civi\Core\Locale(['nominal' => 'de_DE', 'ts' => 'de_DE', 'moneyFormat' => 'de_DE']))->apply();

    $strings = \Civi::service('angular')->getTranslatedStrings(self::FORM);
    $this->assertSame('Text aus dem Erweiterungskatalog', $strings['Text from the extension catalogue'] ?? NULL);
    $this->assertSame('Text aus dem Core-Katalog', $strings['Text from the core catalogue'] ?? NULL);
  }

  public function testFormDirectiveReadsTheStringsOfItsModuleDomain(): void {
    $script = \Civi::service('asset_builder')->render('afform.js', ['name' => self::FORM])['content'];
    $this->assertStringContainsString('}, "' . E::LONG_NAME . '");', $script);
  }

  /**
   * Write a gettext .mo file with the given translations.
   */
  private function writeMoFile(string $file, array $translations): void {
    $translations = ['' => "Content-Type: text/plain; charset=UTF-8\n"] + $translations;
    ksort($translations, SORT_STRING);
    $count = count($translations);
    $stringsOffset = 28 + 16 * $count;
    $originalsTable = $translationsTable = $strings = '';
    foreach (array_keys($translations) as $original) {
      $originalsTable .= pack('VV', strlen($original), $stringsOffset + strlen($strings));
      $strings .= $original . "\0";
    }
    foreach ($translations as $translation) {
      $translationsTable .= pack('VV', strlen($translation), $stringsOffset + strlen($strings));
      $strings .= $translation . "\0";
    }
    $header = pack('VVVVVVV', 0x950412de, 0, $count, 28, 28 + 8 * $count, 0, $stringsOffset);
    file_put_contents($file, $header . $originalsTable . $translationsTable . $strings);
  }

}
