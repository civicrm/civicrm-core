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
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

/**
 * Class CRM_Utils_PDF_Document.
 */
class CRM_Utils_PDF_Document {

  public static $ooxmlMap = [
    'docx' => [
      'dataFile' => 'word/document.xml',
      'startTag' => '<w:body>',
      'pageBreak' => '<w:p><w:pPr><w:pStyle w:val="Normal"/><w:rPr></w:rPr></w:pPr><w:r><w:rPr></w:rPr></w:r><w:r><w:br w:type="page"/></w:r></w:p>',
      'endTag' => '</w:body></w:document>',
    ],
    'odt' => [
      'dataFile' => 'content.xml',
      'startTag' => '<office:body>',
      'pageBreak' => '<text:p text:style-name="Standard"></text:p>',
      'endTag' => '</office:body></office:document-content>',
    ],
  ];

  /**
   * Convert html to a Doc file.
   *
   * @param array $pages
   *   List of HTML snippets.
   * @param string $fileName
   *   The logical filename to return to client.
   *   Ex: "HelloWorld.odt".
   * @param array|int $format
   */
  public static function html2doc($pages, $fileName, $format = []) {
    if (is_array($format)) {
      // PDF Page Format parameters passed in - merge with defaults
      $format += CRM_Core_BAO_PdfFormat::getDefaultValues();
    }
    else {
      // PDF Page Format ID passed in
      $format = CRM_Core_BAO_PdfFormat::getById($format);
    }
    $paperSize = CRM_Core_BAO_PaperSize::getByName($format['paper_size']);

    $metric = CRM_Core_BAO_PdfFormat::getValue('metric', $format);
    $pageStyle = [
      'orientation' => CRM_Core_BAO_PdfFormat::getValue('orientation', $format),
      'pageSizeW' => self::toTwip($paperSize['width'], $paperSize['metric']),
      'pageSizeH' => self::toTwip($paperSize['height'], $paperSize['metric']),
      'marginTop' => self::toTwip(CRM_Core_BAO_PdfFormat::getValue('margin_top', $format), $metric),
      'marginRight' => self::toTwip(CRM_Core_BAO_PdfFormat::getValue('margin_right', $format), $metric),
      'marginBottom' => self::toTwip(CRM_Core_BAO_PdfFormat::getValue('margin_bottom', $format), $metric),
      'marginLeft' => self::toTwip(CRM_Core_BAO_PdfFormat::getValue('margin_left', $format), $metric),
    ];
    if (CIVICRM_UF === 'UnitTests') {
      // Streaming content will 'die' in unit tests unless ob_start()
      // has been called.
      throw new CRM_Core_Exception_PrematureExitException('_html2doc called', [
        'html' => $pages,
        'fileName' => $fileName,
        'pageStyle' => $pageStyle,
      ]);
    }

    $ext = pathinfo($fileName, PATHINFO_EXTENSION);

    $phpWord = new \PhpOffice\PhpWord\PhpWord();

    $phpWord->getDocInfo()
      ->setCreator(CRM_Core_DAO::getFieldValue('CRM_Contact_BAO_Contact', CRM_Core_Session::getLoggedInContactID(), 'display_name'));

    foreach ((array) $pages as $page => $html) {
      $section = $phpWord->addSection($pageStyle + ['breakType' => 'nextPage']);
      \PhpOffice\PhpWord\Shared\Html::addHtml($section, str_replace(['{literal}', '{/literal}'], '', $html));
    }

    self::printDoc($phpWord, $ext, $fileName);
  }

  /**
   * @param object|string $phpWord
   * @param string $ext
   *   File extension/type.
   *   Ex: docx, odt, html.
   * @param string $fileName
   *   The logical filename to return to client.
   *   Ex: "HelloWorld.odt".
   *   Alternatively, a full path of a file to display. This seems sketchy.
   *   Ex: "/var/lib/data/HelloWorld.odt".
   */
  public static function printDoc($phpWord, $ext, $fileName) {
    $formats = [
      'docx' => 'Word2007',
      'odt' => 'ODText',
      'html' => 'HTML',
      // todo
      'pdf' => 'PDF',
    ];

    if (realpath($fileName)) {
      $phpWord = \PhpOffice\PhpWord\IOFactory::load($fileName, $formats[$ext]);
    }

    //CRM-20015
    \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(TRUE);
    $objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, $formats[$ext]);

    CRM_Utils_System::setHttpHeader('Content-Type', "application/$ext");
    CRM_Utils_System::setHttpHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"');
    $objWriter->save("php://output");
  }

  /**
   * @param int $value
   * @param string $metric
   * @return float
   */
  public static function toTwip($value, $metric) {
    $point = CRM_Utils_PDF_Utils::convertMetric($value, $metric, 'pt');
    return \PhpOffice\PhpWord\Shared\Converter::pointToTwip($point);
  }

  /**
   * @param array $path  docx/odt file path
   * @param string $type  File type
   *
   * @return array
   *   Return extracted content of document in HTML and document type
   */
  public static function docReader($path, $type) {
    $type = array_search($type, CRM_Core_SelectValues::documentApplicationType());
    $fileType = ($type == 'docx') ? 'Word2007' : 'ODText';

    $phpWord = \PhpOffice\PhpWord\IOFactory::load($path, $fileType);
    $phpWordHTML = new \PhpOffice\PhpWord\Writer\HTML($phpWord);

    // return the html content for tokenreplacment and eventually used for document download
    return [$phpWordHTML->getWriterPart('Body')->write(), $type];
  }

  /**
   * Extract content of docx/odt file
   *
   * @param string $filePath  Document file path
   * @param string $docType  File type of document
   *
   * @return array
   *   [string, ZipArchive]
   */
  public static function unzipDoc($filePath, $docType) {
    $dataFile = self::$ooxmlMap[$docType]['dataFile'];

    $tempFile = CRM_Utils_File::tempnam('civi_doc_');
    if (!copy($filePath, $tempFile)) {
      @unlink($tempFile);
      throw new CRM_Core_Exception(ts('Unable to read document template'));
    }

    $zip = new ZipArchive();
    if ($zip->open($tempFile) !== TRUE) {
      @unlink($tempFile);
      throw new CRM_Core_Exception(ts('Unable to open document archive'));
    }
    $content = $zip->getFromName($dataFile);
    if ($content === FALSE) {
      $zip->close();
      @unlink($tempFile);
      throw new CRM_Core_Exception(ts('Unable to read content from document archive'));
    }

    $content = self::normalizeDocumentTokenRuns($content, $docType);

    return [$content, $zip];
  }

  /**
   * Normalize tokens that are split across multiple text runs.
   *
   * Word may split a token such as `{contact.first_name}` into several
   * `<w:t>` elements, for example when proofing marks or formatting changes
   * interrupt a run. ODT does the same with `<text:span>`. Token replacement
   * operates on the raw XML, so a split token is not recognized. Move each
   * split token into the first text node it occupies, leaving the surrounding
   * text and run formatting intact.
   *
   * @param string $xml
   *   Contents of `word/document.xml` or `content.xml`.
   * @param string $docType
   *   Document type, `docx` or `odt`.
   *
   * @return string
   *   XML with split tokens normalized.
   * @internal This is public only so tests can call it. It is not recommended
   *   for extension use.
   */
  public static function normalizeDocumentTokenRuns(string $xml, string $docType): string {
    if (!in_array($docType, ['docx', 'odt'], TRUE) || !str_contains($xml, '{')) {
      return $xml;
    }

    $previousUseErrors = libxml_use_internal_errors(TRUE);
    try {
      $document = new DOMDocument();
      $document->preserveWhiteSpace = TRUE;
      $document->formatOutput = FALSE;
      if (!$document->loadXML($xml, LIBXML_NONET)) {
        return $xml;
      }

      $xpath = new DOMXPath($document);
      if ($docType === 'docx') {
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $paragraphs = $xpath->query('//w:p');
      }
      else {
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
        $paragraphs = $xpath->query('//text:p | //text:h');
      }
      $tokenProcessor = new \Civi\Token\TokenProcessor(\Civi::dispatcher(), []);
      foreach ($paragraphs as $paragraph) {
        self::normalizeDocumentParagraphTokenRuns($paragraph, $docType, $tokenProcessor);
      }

      $result = $document->saveXML();
      return $result === FALSE ? $xml : $result;
    }
    finally {
      libxml_clear_errors();
      libxml_use_internal_errors($previousUseErrors);
    }
  }

  /**
   * Normalize split tokens within a single paragraph element.
   *
   * @param \DOMElement $paragraph
   *   The paragraph element.
   * @param string $docType
   *   Document type, `docx` or `odt`.
   * @param \Civi\Token\TokenProcessor $tokenProcessor
   *   Shared processor used to find tokens in the paragraph text.
   */
  private static function normalizeDocumentParagraphTokenRuns(DOMElement $paragraph, string $docType, \Civi\Token\TokenProcessor $tokenProcessor): void {
    // Skip paragraphs that contain no '{' before building anything. Tokens
    // can only start in a text node, so a paragraph without braces cannot
    // contain a token, and this check does not allocate arrays.
    if (!str_contains($paragraph->textContent, '{')) {
      return;
    }

    $nodes = [];
    $lengths = [];
    $text = '';
    if ($docType === 'docx') {
      self::collectDocxParagraphText($paragraph, $nodes, $lengths, $text);
    }
    else {
      self::collectOdtParagraphText($paragraph, $nodes, $lengths, $text);
    }

    if (!str_contains($text, '{')) {
      return;
    }

    $spans = [];
    $cursor = 0;
    $tokenProcessor->visitTokens($text, function (?string $fullToken) use (&$spans, &$cursor, $text) {
      $offset = strpos($text, $fullToken, $cursor);
      if ($offset !== FALSE) {
        $spans[] = [$offset, $fullToken];
        $cursor = $offset + strlen($fullToken);
      }
      return $fullToken;
    });

    if (empty($spans)) {
      return;
    }

    // Replace from right to left so earlier byte offsets remain valid when a
    // token and its neighbors share text nodes.
    foreach (array_reverse($spans) as [$offset, $token]) {
      $start = self::findNodeAtTextOffset($nodes, $lengths, $offset);
      $end = self::findNodeAtTextOffset($nodes, $lengths, $offset + strlen($token) - 1);
      if ($start === NULL || $end === NULL || $start[0] === $end[0]) {
        continue;
      }

      [$startNodeIndex, $startNodeOffset] = $start;
      [$endNodeIndex, $endNodeOffset] = $end;
      $startNode = $nodes[$startNodeIndex];
      $endNode = $nodes[$endNodeIndex];

      self::setNodeText($startNode, substr(self::getNodeText($startNode), 0, $startNodeOffset) . $token);
      self::setNodeText($endNode, substr(self::getNodeText($endNode), $endNodeOffset + 1));
      for ($i = $startNodeIndex + 1; $i < $endNodeIndex; $i++) {
        self::setNodeText($nodes[$i], '');
      }
      self::preserveDocxTextWhitespace($startNode);
      self::preserveDocxTextWhitespace($endNode);
    }
  }

  /**
   * Collect the text nodes in a DOCX paragraph in document order.
   *
   * @param \DOMNode $node
   *   The node to inspect.
   * @param array $nodes
   *   Collected text nodes.
   * @param array $lengths
   *   Collected node lengths matching $nodes.
   * @param string $text
   *   Concatenated paragraph text.
   */
  private static function collectDocxParagraphText(DOMNode $node, array &$nodes, array &$lengths, string &$text): void {
    $wNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    // Text inside these wordprocessing elements is not part of the flowing
    // paragraph text: tokens must not be joined across them.
    $boundaries = ['tab', 'ptab', 'br', 'cr', 'drawing', 'pict', 'object', 'fldChar', 'sym', 'noBreakHyphen', 'softHyphen', 'footnoteReference', 'endnoteReference', 'commentReference', 'separator', 'continuationSeparator', 'instrText', 'delInstrText', 'delText', 'rt'];
    foreach ($node->childNodes as $child) {
      if (!$child instanceof DOMElement) {
        continue;
      }
      if ($child->namespaceURI !== $wNamespace) {
        // Everything outside the wordprocessing namespace, such as equations
        // in m:oMath, embedded drawings and foreign elements, must not
        // contribute or join paragraph text. Paragraphs inside such elements
        // are normalized separately.
        $nodes[] = NULL;
        $lengths[] = 1;
        $text .= "\x00";
        continue;
      }
      $name = $child->localName;
      // Properties are not content. They may hold extension elements such as
      // w14:ligatures, which must not be mistaken for a boundary.
      if (in_array($name, ['pPr', 'rPr', 'sdtPr'], TRUE)) {
        continue;
      }
      // Nested paragraphs (for example in text boxes) are normalized on
      // their own so their text is not joined with the parent paragraph.
      if ($name === 'p') {
        continue;
      }
      if ($name === 't') {
        self::appendNodeText($child, $child->textContent, $nodes, $lengths, $text);
        continue;
      }
      if (in_array($name, $boundaries, TRUE)) {
        // A visible break or non-text object must not allow a token to span
        // across it.
        $nodes[] = NULL;
        $lengths[] = 1;
        $text .= "\x00";
        continue;
      }
      self::collectDocxParagraphText($child, $nodes, $lengths, $text);
    }
  }

  /**
   * Collect the text nodes in an ODT paragraph in document order.
   *
   * @param \DOMNode $node
   *   The node to inspect.
   * @param array $nodes
   *   Collected text nodes.
   * @param array $lengths
   *   Collected node lengths matching $nodes.
   * @param string $text
   *   Concatenated paragraph text.
   */
  private static function collectOdtParagraphText(DOMNode $node, array &$nodes, array &$lengths, string &$text): void {
    $textNamespace = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    foreach ($node->childNodes as $child) {
      if ($child instanceof DOMText) {
        self::appendNodeText($child, $child->data, $nodes, $lengths, $text);
        continue;
      }
      if (!$child instanceof DOMElement) {
        continue;
      }
      if ($child->namespaceURI === $textNamespace) {
        $name = $child->localName;
        // Nested paragraphs are normalized on their own.
        if ($name === 'p' || $name === 'h') {
          continue;
        }
        // Phonetic guides must not join their annotation with the base text.
        if ($name === 'ruby-text') {
          $nodes[] = NULL;
          $lengths[] = 1;
          $text .= "\x00";
          continue;
        }
        if (in_array($name, ['s', 'tab', 'line-break', 'soft-page-break', 'note'], TRUE)) {
          $nodes[] = NULL;
          $lengths[] = 1;
          $text .= "\x00";
          continue;
        }
        self::collectOdtParagraphText($child, $nodes, $lengths, $text);
        continue;
      }
      // Everything outside the text namespace, such as comments in
      // office:annotation, embedded drawings and formulas, or foreign
      // elements, must not contribute or join paragraph text. Paragraphs
      // inside such elements are normalized separately.
      $nodes[] = NULL;
      $lengths[] = 1;
      $text .= "\x00";
    }
  }

  /**
   * Append a text node, its length and its text to the paragraph scan.
   *
   * @param \DOMNode $node
   *   The text element or text node.
   * @param string $value
   *   The node's text.
   * @param array $nodes
   *   Collected nodes, which may include NULL for non-text boundaries.
   * @param array $lengths
   *   Collected lengths, in paragraph-text bytes, matching $nodes. A boundary
   *   contributes a length of 1, for its NUL placeholder.
   * @param string $text
   *   Concatenated paragraph text.
   */
  private static function appendNodeText(DOMNode $node, string $value, array &$nodes, array &$lengths, string &$text): void {
    if ($value === '') {
      return;
    }
    $nodes[] = $node;
    $lengths[] = strlen($value);
    $text .= $value;
  }

  /**
   * Find the node that contains a byte offset of the concatenated paragraph text.
   *
   * @param array $nodes
   *   Collected nodes, which may include NULL for non-text boundaries.
   * @param array $lengths
   *   Collected, byte lengths matching $nodes.
   * @param int $offset
   *   Byte offset in the concatenated paragraph text.
   *
   * @return array|null
   *   [node index, offset within node], or NULL when the offset falls inside a
   *   non-text boundary or past the end of the paragraph text.
   */
  private static function findNodeAtTextOffset(array $nodes, array $lengths, int $offset): ?array {
    foreach ($nodes as $i => $node) {
      $length = $lengths[$i];
      if ($offset < $length) {
        return $node === NULL ? NULL : [$i, $offset];
      }
      $offset -= $length;
    }
    return NULL;
  }

  /**
   * Get the text represented by a DOM node.
   *
   * @param \DOMNode $node
   *   The node.
   *
   * @return string
   */
  private static function getNodeText(DOMNode $node): string {
    return $node instanceof DOMText ? $node->data : $node->textContent;
  }

  /**
   * Set the text represented by a DOM node.
   *
   * @param \DOMNode $node
   *   The node.
   * @param string $value
   *   The new text.
   */
  private static function setNodeText(DOMNode $node, string $value): void {
    if ($node instanceof DOMText) {
      $node->data = $value;
    }
    else {
      $node->textContent = $value;
    }
  }

  /**
   * Preserve leading and trailing whitespace on a normalized `w:t` node.
   *
   * @param \DOMNode $node
   *   The text element or text node.
   */
  private static function preserveDocxTextWhitespace(DOMNode $node): void {
    if ($node instanceof DOMElement && preg_match('/^\s|\s$/u', $node->textContent)) {
      $node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    }
  }

  /**
   * Modify contents of docx/odt file(s) and later merged into one final document
   *
   * @param array $contents
   *   Content of formatted/token-replaced document.
   *   List of HTML snippets.
   * @param string $fileName
   *   The logical filename to return to client.
   *   Ex: "HelloWorld.odt".
   * @param string $docType
   *   Document type e.g. odt/docx
   * @param ZipArchive $zip
   *   Zip archive
   * @param bool $returnFinalContent
   *   Return the content of file document as a string used in unit test
   *
   * @return string|void
   */
  public static function printDocuments($contents, $fileName, $docType, $zip, $returnFinalContent = FALSE) {
    $dataMap = self::$ooxmlMap[$docType];
    $tempFile = $zip->filename;

    $finalContent = $zip->getFromName($dataMap['dataFile']);
    if ($finalContent === FALSE) {
      $zip->close();
      @unlink($tempFile);
      throw new CRM_Core_Exception(ts('Unable to read content from document archive'));
    }

    // token-replaced document contents of each contact will be merged into final document
    foreach ($contents as $key => $content) {
      if ($key == 0) {
        $finalContent = $content;
        continue;
      }

      // 1. fetch the start position of document body
      // 2. later fetch only the body part starting from position $start
      // 3. replace closing body tag with pageBreak
      // 4. append the $content to the finalContent
      $start = strpos($content, $dataMap['startTag']);
      $content = substr($content, $start);
      $content = str_replace($dataMap['startTag'], $dataMap['pageBreak'], $content);
      $finalContent = str_replace($dataMap['endTag'], $content, $finalContent);
    }

    if ($returnFinalContent) {
      $zip->close();
      @unlink($tempFile);
      return $finalContent;
    }

    // Replace the loaded document file content with $finalContent and stream for download
    $zip->addFromString($dataMap['dataFile'], $finalContent);
    $zip->close();

    $mimeType = CRM_Core_SelectValues::documentApplicationType()[$docType] ?? 'application/octet-stream';
    CRM_Utils_System::setHttpHeader('Cache-Control', 'no-store');
    CRM_Utils_System::setHttpHeader('Content-Type', $mimeType);
    CRM_Utils_System::setHttpHeader('Content-Disposition', 'attachment; filename="' . basename($fileName) . '"');
    CRM_Utils_System::setHttpHeader('Content-Length', filesize($tempFile));
    // Stream in 8 KB chunks to avoid buffering the whole archive in PHP memory.
    $handle = fopen($tempFile, 'rb');
    if ($handle === FALSE) {
      @unlink($tempFile);
      throw new CRM_Core_Exception(ts('Unable to read generated document archive'));
    }
    try {
      while (!feof($handle)) {
        echo fread($handle, 8192);
      }
    }
    finally {
      fclose($handle);
      @unlink($tempFile);
    }
  }

}
