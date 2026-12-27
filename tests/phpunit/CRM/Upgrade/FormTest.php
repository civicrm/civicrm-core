<?php

/**
 * Class CRM_Upgrade_FormTest
 * @group headless
 */
class CRM_Upgrade_FormTest extends CiviUnitTestCase {

  /**
   * "php" requirement (composer.json) should match
   * CRM_Upgrade_Incremental_General::MIN_INSTALL_PHP_VER.
   */
  public function testComposerRequirementMatch(): void {
    global $civicrm_root;
    $composerJsonPath = "{$civicrm_root}/composer.json";
    $this->assertFileExists($composerJsonPath);
    $composerJson = json_decode(file_get_contents($composerJsonPath), 1);
    $composerJsonRequirePhp = preg_replace(';[~^];', '', $composerJson['require']['php']);
    $actualMajorMinor = preg_replace(';^[\^]*(\d+\.\d+)\..*$;', '\1', $composerJsonRequirePhp);
    $expectMajorMinor = preg_replace(';^(\d+\.\d+)\..*$;', '\1', \CRM_Upgrade_Incremental_General::MIN_INSTALL_PHP_VER);
    $this->assertStringContainsString($expectMajorMinor, $actualMajorMinor, "The PHP version requirements in CRM_Upgrade_Form ($expectMajorMinor) and composer.json ($actualMajorMinor) should specify same major+minor versions.");
  }

  /**
   * Verify hasIncrementalRevisions() detects pending incremental revisions
   * and returns FALSE for point releases after the last incremental revision.
   */
  public function testHasIncrementalRevisions(): void {
    $stubForm = new class() extends CRM_Upgrade_Form {

      public array $revisions = [];

      public function __construct() {}

      public function getRevisionSequence() {
        return $this->revisions;
      }

    };

    // Typical minor series: only alpha1 and beta1 have incremental revisions.
    $stubForm->revisions = ['6.21.alpha1', '6.21.beta1'];
    $this->assertTrue($stubForm->hasIncrementalRevisions('6.20.3'));
    $this->assertTrue($stubForm->hasIncrementalRevisions('6.21.alpha1'));
    $this->assertFalse($stubForm->hasIncrementalRevisions('6.21.beta1'));
    $this->assertFalse($stubForm->hasIncrementalRevisions('6.21.0'));
    $this->assertFalse($stubForm->hasIncrementalRevisions('6.21.1'));

    // Point release that explicitly defines an incremental revision.
    $stubForm->revisions = ['6.21.alpha1', '6.21.beta1', '6.21.2'];
    $this->assertTrue($stubForm->hasIncrementalRevisions('6.21.1'));
    $this->assertFalse($stubForm->hasIncrementalRevisions('6.21.2'));
    $this->assertFalse($stubForm->hasIncrementalRevisions('6.21.3'));

    // Also verify against the real revision sequence on CRM_Upgrade_Form.
    $realForm = new CRM_Upgrade_Form();
    $revisions = $realForm->getRevisionSequence();
    $this->assertNotEmpty($revisions);
    $maxRev = end($revisions);
    $this->assertTrue($realForm->hasIncrementalRevisions('5.0.0'));
    $this->assertFalse($realForm->hasIncrementalRevisions($maxRev));
  }

}
