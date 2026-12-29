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
 * This class captures the encoding practices of CRM-5667 in a reusable
 * fashion.  In this design, all submitted values are partially HTML-encoded
 * before saving to the database.  If a DB reader needs to output in
 * non-HTML medium, then it should undo the partial HTML encoding.
 *
 * This class should be short-lived -- 4.3 should introduce an alternative
 * escaping scheme and consequently remove HTMLInputCoder.
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_Utils_API_HTMLInputCoder extends CRM_Utils_API_AbstractFieldCoder {
  /**
   * @var string[]
   */
  private $skipFields = NULL;

  /**
   * @var CRM_Utils_API_HTMLInputCoder
   */
  private static $_singleton = NULL;

  /**
   * @return CRM_Utils_API_HTMLInputCoder
   */
  public static function singleton() {
    if (self::$_singleton === NULL) {
      self::$_singleton = new CRM_Utils_API_HTMLInputCoder();
    }
    return self::$_singleton;
  }

  /**
   * @return void
   */
  public function flushCache(): void {
    $this->skipFields = NULL;
  }

  /**
   * Get skipped fields.
   *
   * @return string[]
   *   list of field names
   */
  public function getSkipFields() {
    if (!isset($this->skipFields)) {
      $this->skipFields = [
        'widget_code',
        'html_message',
        'body_html',
        'msg_html',
        // MessageTemplate subject might contain the < character in a smarty tag
        'msg_subject',
        'description',
        'intro',
        'thankyou_text',
        'tf_thankyou_text',
        'intro_text',
        'page_text',
        'body_text',
        'footer_text',
        'thankyou_footer',
        'thankyou_footer_text',
        'new_text',
        'renewal_text',
        'help_pre',
        'help_post',
        'confirm_title',
        'confirm_text',
        'confirm_footer_text',
        'confirm_email_text',
        'event_full_text',
        'waitlist_text',
        'approval_req_text',
        'report_header',
        'report_footer',
        'cc_id',
        'bcc_id',
        'premiums_intro_text',
        'honor_block_text',
        'pay_later_text',
        'pay_later_receipt',
        // This is needed for FROM Email Address configuration. dgg
        // TODO: Maybe can be removed now with the migration to "SiteEmailAddress" entity... but who knows if any other entity has a label field that allows html?
        'label',
        // This is needed for navigation items urls
        'url',
        'details',
        // message templates’ text versions
        'msg_text',
        // (send an) email to contact’s and CiviMail’s text version
        'text_message',
        // data i/p of persistent table
        'data',
        // CRM-6673
        'sqlQuery',
        'pcp_title',
        'pcp_intro_text',
        // The 'new' text in word replacements
        'new',
        // e.g. '"Full Name" <user@example.org>'
        'replyto_email',
        'operator',
        // CRM-20468
        'content',
        // CiviCampaign Goal Details
        'goal_general',
        // https://lab.civicrm.org/dev/core/issues/1286
        'header',
        // https://lab.civicrm.org/dev/core/issues/1286
        'footer',
        // SavedSearch entity
        'api_params',
        // SearchDisplay entity
        'settings',
        // SearchSegment items
        'items',
        // Survey entity
        'instructions',
        // Standalone user fields
        'username',
        'password',
        'hashed_password',
        'password_reset_token',
        // Mailing entity
        'template_options',
        // CaseType.definition
        'definition',
        // Word Replacements
        'find_word',
        'replace_word',
        // SavedSearch, ReportInstance
        'form_values',
      ];
      foreach (CRM_Core_BAO_CustomGroup::getAll() as $customGroup) {
        foreach ($customGroup['fields'] as $customField) {
          if ($customField['data_type'] === 'Memo') {
            $this->skipFields[] = 'custom_' . $customField['id'];
            $this->skipFields[] = $customGroup['name'] . '.' . $customField['name'];
          }
        }
      }
    }
    return $this->skipFields;
  }

  /**
   * going to filter the
   * submitted values across XSS vulnerability.
   *
   * @param array|string $values
   * @param bool $castToString
   *   If TRUE, all scalars will be filtered (and therefore cast to strings).
   *    If FALSE, then non-string values will be preserved
   */
  public function encodeInput(&$values, $castToString = FALSE) {
    if (is_array($values)) {
      foreach ($values as &$value) {
        $this->encodeInput($value, TRUE);
      }
    }
    elseif ($castToString || is_string($values)) {
      $values = $this->encodeValue($values);
    }
  }

  public function encodeValue($value) {
    return str_replace(['<', '>'], ['&lt;', '&gt;'], ($value ?? ''));
  }

  /**
   * Perform in-place decode on strings (in a list of records).
   *
   * @param array $rows
   *   Ex in: $rows[0] = ['first_name' => 'A&W'].
   *   Ex out: $rows[0] = ['first_name' => 'A&amp;W'].
   */
  public function encodeRows(&$rows) {
    foreach ($rows as $rid => $row) {
      $this->encodeRow($rows[$rid]);
    }
  }

  /**
   * Perform in-place encode on strings (in a single record).
   *
   * @param array $row
   *   Ex in: ['first_name' => 'A&W'].
   *   Ex out: ['first_name' => 'A&amp;W'].
   */
  public function encodeRow(&$row) {
    foreach ($row as $k => $v) {
      if (is_string($v) && !$this->isSkippedField($k)) {
        $row[$k] = $this->encodeValue($v);
      }
    }
  }

  /**
   * @param array $values
   * @param bool $castToString
   */
  public function decodeOutput(&$values, $castToString = FALSE) {
    if (is_array($values)) {
      foreach ($values as &$value) {
        $this->decodeOutput($value, TRUE);
      }
    }
    elseif ($castToString || is_string($values)) {
      $values = $this->decodeValue($values);
    }
  }

  public function decodeValue($value) {
    return str_replace(['&lt;', '&gt;'], ['<', '>'], ($value ?? ''));
  }

  /**
   * Perform in-place decode on strings (in a list of records).
   *
   * @param array $rows
   *   Ex in: $rows[0] = ['first_name' => 'A&amp;W'].
   *   Ex out: $rows[0] = ['first_name' => 'A&W'].
   */
  public function decodeRows(&$rows) {
    foreach ($rows as $rid => $row) {
      $this->decodeRow($rows[$rid]);
    }
  }

  /**
   * Perform in-place decode on strings (in a single record).
   *
   * @param array $row
   *   Ex in: ['first_name' => 'A&amp;W'].
   *   Ex out: ['first_name' => 'A&W'].
   */
  public function decodeRow(&$row) {
    foreach ($row as $k => $v) {
      if (is_string($v) && !$this->isSkippedField($k)) {
        $row[$k] = $this->decodeValue($v);
      }
    }
  }

  /**
   * Convert a raw database value to the desired format.
   *
   * @param string $field
   *   Machine-name of the field.
   *   Ex: 'title' or 'frontend_title'
   * @param string|string[] $storedValue
   *   Raw value(s) from the database.
   * @param string $outputFormat
   *   Preferred encoding of the value.
   *   - 'plain' for plain text. (Ex: "Bill & Ted's >est Adventure")
   *   - 'html' for HTML entities. (Ex: "Bill &amp; Ted's &gt;est Adventure")
   *   - 'html-ish' for partial HTML entities (Ex: "Bill & Ted's &gt;est Adventure")
   * @return string|string[]
   * @throws \CRM_Core_Exception
   */
  public function transcode(string $field, $storedValue, string $outputFormat) {
    if ($storedValue === NULL || $storedValue === []) {
      return $storedValue;
    }
    $storageFormat = $this->isSkippedField($field) ? 'plain' : 'html-ish';
    if ($storageFormat === $outputFormat) {
      return $storedValue;
    }
    return $this->transcodeValue($storedValue, $storageFormat, $outputFormat);
  }

  /**
   * Convert a value whose storage format differs from the requested one.
   *
   * @param string|string[]|null $storedValue
   * @param string $storageFormat
   *   'plain' or 'html-ish'
   * @param string $outputFormat
   * @return string|string[]|null
   * @throws \CRM_Core_Exception
   */
  private function transcodeValue($storedValue, string $storageFormat, string $outputFormat) {
    if (is_array($storedValue)) {
      return array_map(fn($t) => $this->transcodeValue($t, $storageFormat, $outputFormat), $storedValue);
    }
    if ($storedValue === NULL) {
      return $storedValue;
    }

    return match($storageFormat . ' => ' . $outputFormat) {
      "plain => html-ish" => $this->encodeValue($storedValue),
      "plain => html" =>  htmlentities($storedValue),
      "html-ish => plain" => $this->decodeValue($storedValue),
      "html-ish => html" => htmlentities($this->decodeValue($storedValue)),
      default => throw new \CRM_Core_Exception("Invalid transcode operation ($storageFormat => $outputFormat)")
    };
  }

}
