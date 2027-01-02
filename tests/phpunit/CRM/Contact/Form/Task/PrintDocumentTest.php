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
      '<w:instrText>PAGE</w:instrText>',
      '<w:delText>deleted</w:delText>',
      '<w:rt><w:r><w:t>ka</w:t></w:r></w:rt>',
      '<m:oMath xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math"><m:r><m:t>x</m:t></m:r></m:oMath>',
    ];
    foreach ($docxBoundaries as $boundary) {
      $xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p>'
        . '<w:r><w:t>{contact.</w:t></w:r><w:r>' . $boundary . '</w:r><w:r><w:t>first_name}</w:t></w:r>'
        . '</w:p></w:body></w:document>';
      $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'docx');
      $this->assertStringNotContainsString('{contact.first_name}', $result, $boundary);
      // Markup text, like a phonetic guide, must survive normalization.
      $this->assertStringContainsString(strip_tags($boundary), $result, $boundary);
    }

    $odtBoundaries = [
      '<draw:frame/>',
      '<text:tab/>',
      '<text:line-break/>',
      '<text:soft-page-break/>',
      '<office:annotation><dc:creator>Bob</dc:creator></office:annotation>',
      '<text:ruby><text:ruby-text>ka</text:ruby-text></text:ruby>',
      '<math:math xmlns:math="urn:oasis:names:experimental:mathml:1.0"><math:annotation>foo</math:annotation></math:math>',
    ];
    foreach ($odtBoundaries as $boundary) {
      $xml = '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
        . ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
        . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
        . ' xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0">'
        . '<office:body><office:text><text:p>{contact.' . $boundary . 'first_name}</text:p></office:text></office:body>'
        . '</office:document-content>';
      $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'odt');
      $this->assertStringNotContainsString('{contact.first_name}', $result, $boundary);
      // Markup text, like a comment author, must survive normalization.
      $this->assertStringContainsString(strip_tags($boundary), $result, $boundary);
    }
  }

  /**
   * Content of ODT comments is not part of the paragraph text.
   */
  public function testNormalizeOdtDocumentTokenRunsKeepsComments(): void {
    $xml = '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
      . ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"'
      . ' xmlns:dc="http://purl.org/dc/elements/1.1/">'
      . '<office:body><office:text><text:p>Hello {contact.'
      . '<office:annotation><dc:creator>Bob</dc:creator><text:p>check this</text:p></office:annotation>'
      . '<text:span>first</text:span>_name}, welcome.</text:p></office:text></office:body>'
      . '</office:document-content>';
    $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'odt');
    // The comment author and the nested comment paragraph are untouched.
    $this->assertStringContainsString('<dc:creator>Bob</dc:creator>', $result);
    $this->assertStringContainsString('<text:p>check this</text:p>', $result);
    // The token parts are not joined across the comment, so the comment does
    // not end up inside a moved token.
    $this->assertStringNotContainsString('{contact.first_name}', $result);
  }

  /**
   * Content of DOCX ruby phonetic guides is not part of the paragraph text.
   */
  public function testNormalizeDocxDocumentTokenRunsKeepsRuby(): void {
    $xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p>'
      . '<w:r><w:t>{contact.</w:t></w:r>'
      . '<w:ruby><w:rt><w:r><w:t>ka</w:t></w:r></w:rt>'
      . '<w:rubyBase><w:r><w:t>placeholder</w:t></w:r></w:rubyBase></w:ruby>'
      . '<w:r><w:t>first_name}</w:t></w:r></w:p></w:body></w:document>';
    $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'docx');
    $this->assertStringContainsString('>ka</w:t>', $result);
    $this->assertStringNotContainsString('{contact.first_name}', $result);
  }

  /**
   * Formatting properties do not interrupt a split token.
   */
  public function testNormalizeDocxDocumentTokenRunsIgnoresProperties(): void {
    $xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
      . ' xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml"><w:body><w:p>'
      . '<w:r><w:t>{contact.</w:t></w:r>'
      . '<w:r><w:rPr><w14:ligatures w14:val="none"/></w:rPr><w:t>first_name}</w:t></w:r>'
      . '</w:p></w:body></w:document>';
    $result = CRM_Utils_PDF_Document::normalizeDocumentTokenRuns($xml, 'docx');
    $this->assertStringContainsString('>{contact.first_name}</w:t>', $result);
    $this->assertStringContainsString('<w14:ligatures w14:val="none"/>', $result);
    $this->assertStringNotContainsString('>first_name}</w:t>', $result);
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
