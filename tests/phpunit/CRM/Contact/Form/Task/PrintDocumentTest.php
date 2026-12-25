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
  * Test class for CRM_Contact_Form_Task_PDF.
  * @group headless
  */
class CRM_Contact_Form_Task_PrintDocumentTest extends CiviUnitTestCase {

  protected $_docTypes = NULL;

  protected $_contactIds = NULL;

  protected function setUp(): void {
    parent::setUp();
    $this->_contactIds = [
      $this->individualCreate(['first_name' => 'Antonia', 'last_name' => 'D`souza']),
      $this->individualCreate(['first_name' => 'Anthony', 'last_name' => 'Collins']),
    ];
    $this->_docTypes = CRM_Core_SelectValues::documentApplicationType();
  }

  /**
   * Test the documents got token replaced rightfully.
   */
  public function testPrintDocument(): void {
    foreach (['docx', 'odt'] as $docType) {
      $formValues = [
        'document_file' => [
          'name' => __DIR__ . "/sample_documents/Template.$docType",
          'type' => $this->_docTypes[$docType],
        ],
      ];
      $returnContent = $this->renderDocument($formValues, $docType);
      $this->assertStringContainsString('Hello Antonia D`souza', $returnContent);
      $this->assertStringContainsString('Hello Anthony Collins', $returnContent);
      $this->assertStringNotContainsString('{contact.', $returnContent);
    }
  }

  /**
   * Tokens split across Word proofing/formatting runs are still replaced.
   */
  public function testPrintDocumentWithSplitTokenRuns(): void {
    $formValues = [
      'document_file' => [
        'name' => __DIR__ . '/sample_documents/TemplateSplitRuns.docx',
        'type' => $this->_docTypes['docx'],
      ],
    ];
    $returnContent = $this->renderDocument($formValues, 'docx');
    $this->assertStringContainsString('Hello Antonia D`souza,', $returnContent);
    $this->assertStringContainsString('Hello Anthony Collins,', $returnContent);
    $this->assertStringNotContainsString('{contact.', $returnContent);
  }

  /**
   * Split tokens do not span visible breaks or inline objects.
   */
  public function testNormalizeDocumentTokenRunsBoundaries(): void {
    $docxBoundaries = [
      '<w:tab/>',
      '<w:ptab w:relativeTo="margin" w:alignment="right" w:leader="none"/>',
      '<w:br/>',
      '<w:cr/>',
      '<w:footnoteReference w:id="1"/>',
    ];
    foreach ($docxBoundaries as $boundary) {
      $xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p>'
        . '<w:r><w:t>{contact.</w:t></w:r><w:r>' . $boundary . '</w:r><w:r><w:t>first_name}</w:t></w:r>'
        . '</w:p></w:body></w:document>';
      $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'docx');
      $this->assertStringNotContainsString('{contact.first_name}', $result, $boundary);
    }

    $odtBoundaries = [
      '<draw:frame/>',
      '<text:tab/>',
      '<text:line-break/>',
      '<text:soft-page-break/>',
    ];
    foreach ($odtBoundaries as $boundary) {
      $xml = '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
        . ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
        . ' xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0">'
        . '<office:body><office:text><text:p>{contact.' . $boundary . 'first_name}</text:p></office:text></office:body>'
        . '</office:document-content>';
      $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'odt');
      $this->assertStringNotContainsString('{contact.first_name}', $result, $boundary);
    }
  }

  /**
   * Multiple split tokens may share text nodes.
   */
  public function testNormalizeDocumentTokenRunsSharedNodes(): void {
    $xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p>'
      . '<w:r><w:t>{a.x} {b.</w:t></w:r><w:r><w:t>y}</w:t></w:r>'
      . '<w:r><w:t xml:space="preserve"> tail</w:t></w:r>'
      . '</w:p></w:body></w:document>';
    $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'docx');
    $this->assertStringContainsString('{a.x} {b.y}', $result);
    $this->assertStringContainsString('> tail</w:t>', $result);
  }

  /**
   * Render the document content.
   *
   * @param array $formValues
   * @param string $type
   *
   * @return string
   *   The final document content with tags stripped.
   *
   * @throws \CRM_Core_Exception
   */
  private function renderDocument(array $formValues, string $type): string {
    $html = [];
    /** @var CRM_Contact_Form_Task_PDF $form */
    $form = $this->getSearchFormObject('CRM_Contact_Form_Task_PDF', [], NULL, [
      'radio_ts' => 'ts_sel',
      'task' => CRM_Member_Task::PDF_LETTER,
    ]);
    [$formValues] = $form->processMessageTemplate($formValues);
    [$html_message, $zip] = CRM_Utils_PDF_Document::unzipDoc($formValues['document_file_path'], $formValues['document_type']);

    foreach ($this->_contactIds as $contactId) {
      $html[] = CRM_Core_BAO_MessageTemplate::renderTemplate(['messageTemplate' => ['msg_html' => $html_message], 'contactId' => $contactId, 'disableSmarty' => TRUE])['html'];
    }

    $fileName = pathinfo($formValues['document_file_path'], PATHINFO_FILENAME) . '.' . $type;
    $returnContent = CRM_Utils_PDF_Document::printDocuments($html, $fileName, $type, $zip, TRUE);
    return strip_tags($returnContent);
  }

}
