<?php

use Civi\Test\Invasive;

/**
 * Class CRM_Core_Smarty_plugins_CrmScopeTest
 * @group headless
 */
class CRM_Core_Smarty_plugins_CrmScopeTest extends CiviUnitTestCase {

  /**
   * @var array|null
   */
  private $originalPathVariables;

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  public function tearDown(): void {
    CRM_Core_I18n::singleton()->setLocale('en_US');
    unset(Civi::$statics['CRM_Core_I18n']['singleton']['de_DE']);
    if ($this->originalPathVariables !== NULL) {
      Invasive::set([Civi::paths(), 'variables'], $this->originalPathVariables);
    }
    parent::tearDown();
  }

  /**
   * @return array
   */
  public static function scopeCases(): array {
    $cases = [];
    $cases[] = ['', '{crmScope}{/crmScope}'];
    $cases[] = ['', '{crmScope x=1}{/crmScope}'];
    $cases[] = ['x=0', 'x={$x}'];
    $cases[] = ['x=1', '{crmScope x=1}x={$x}{/crmScope}'];
    $cases[] = ['x=0 x=1 x=0', 'x={$x} {crmScope x=1}x={$x}{/crmScope} x={$x}'];
    $cases[] = ['x=1 x=2 x=1', '{crmScope x=1}x={$x} {crmScope x=2}x={$x}{/crmScope} x={$x}{/crmScope}'];
    $cases[] = [
      'x=1 x=2 x=3 x=2 x=1',
      '{crmScope x=1}x={$x} {crmScope x=2}x={$x} {crmScope x=3}x={$x}{/crmScope} x={$x}{/crmScope} x={$x}{/crmScope}',
    ];
    $cases[] = ['x=1,y=9', '{crmScope x=1 y=9}x={$x},y={$y}{/crmScope}'];
    $cases[] = [
      'x=1,y=9 x=1,y=8 x=1,y=9',
      '{crmScope x=1 y=9}x={$x},y={$y} {crmScope y=8}x={$x},y={$y}{/crmScope} x={$x},y={$y}{/crmScope}',
    ];
    $cases[] = ['x=0', 'x={$x}'];
    return $cases;
  }

  /**
   * @dataProvider scopeCases
   * @param $expected
   * @param $input
   */
  public function testBlank($expected, $input) {
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->assign('x', 0);
    $actual = $smarty->fetch('eval:' . $input);
    $this->assertEquals($expected, $actual, "Process input=[$input]");
  }

  /**
   * A {ts} block inside {crmScope extensionKey=...} uses the extension's translations.
   */
  public function testTsUsesScopedExtensionTranslations(): void {
    $extensionKey = 'org.civicrm.search_kit';
    $l10nDir = $this->createTempDir('l10n-');
    $domain = CRM_Extension_System::singleton()->getMapper()->keyToInfo($extensionKey)->file;
    mkdir($l10nDir . '/de_DE/LC_MESSAGES', 0777, TRUE);
    $this->writeMoFile("$l10nDir/de_DE/LC_MESSAGES/$domain.mo", ['Scoped string' => 'Erweiterungstext']);

    $this->originalPathVariables = Invasive::get([Civi::paths(), 'variables']);
    Invasive::set([Civi::paths(), 'variables'], ['civicrm.l10n' => ['path' => $l10nDir]] + $this->originalPathVariables);
    (new \Civi\Core\Locale(['nominal' => 'de_DE', 'ts' => 'de_DE', 'moneyFormat' => 'de_DE']))->apply();

    $actual = CRM_Core_Smarty::singleton()->fetch('eval:{crmScope extensionKey="' . $extensionKey . '"}{ts}Scoped string{/ts}{/crmScope} {ts}Scoped string{/ts}');
    $this->assertSame('Erweiterungstext Scoped string', $actual);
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
