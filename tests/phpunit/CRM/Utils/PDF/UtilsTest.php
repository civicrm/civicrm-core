<?php

/**
 * Class CRM_Utils_PDF_UtilsTest
 * @group headless
 */
class CRM_Utils_PDF_UtilsTest extends CiviUnitTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->useTransaction();
  }

  /**
   * Test user-supplied settings for DOMPDF
   */
  public function testDOMPDFSettings(): void {
    $old_setting = \Civi::settings()->get('dompdf_log_output_file');

    $log_file = tempnam(sys_get_temp_dir(), 'pdf');
    \Civi::settings()->updateConstant('dompdf_log_output_file', $log_file);

    $pdf_output = CRM_Utils_PDF_Utils::html2pdf('<p>Some output</p>', 'civicrm.pdf', TRUE);
    // Not much of a test but this isn't the main thing we're testing.
    $this->assertSame('%PDF', substr($pdf_output, 0, 4));

    // If the setting worked, we should have some debug output in this file.
    // The exact contents might change between dompdf versions but it's likely
    // to contain a span tag.
    // If this is too brittle, it might be ok to just check it's not empty,
    // since if it's empty then our setting didn't work.
    $this->assertStringContainsString('<span', file_get_contents($log_file));
    unlink($log_file);

    \Civi::settings()->updateConstant('dompdf_log_output_file', $old_setting);
  }

  /**
   * Remote fetches time out, and still identify themselves as Dompdf.
   */
  public function testDompdfHttpContext(): void {
    $method = new ReflectionMethod(CRM_Utils_PDF_Utils::class, 'getDompdfOptions');
    $context = stream_context_get_options($method->invoke(NULL)->getHttpContext());
    $this->assertSame(30, $context['http']['timeout']);
    $this->assertStringStartsWith('Dompdf', $context['http']['user_agent']);
  }

}
