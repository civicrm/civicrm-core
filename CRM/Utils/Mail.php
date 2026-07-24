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
class CRM_Utils_Mail {

  /**
   * Create a new mailer to send any mail from the application.
   *
   * Note: The mailer is opened in persistent mode.
   *
   * Note: You probably don't want to call this directly. Get a reference
   * to the mailer through the container.
   *
   * @return Mail
   *
   * @throws CRM_Core_Exception
   */
  public static function createMailer() {
    $mailingInfo = Civi::settings()->get('mailing_backend');

    /*@var Mail $mailer*/
    if ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_REDIRECT_TO_DB ||
      (defined('CIVICRM_MAILER_SPOOL') && CIVICRM_MAILER_SPOOL)
    ) {
      $mailer = self::_createMailer('CRM_Mailing_BAO_Spool', []);
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_SMTP) {
      if ($mailingInfo['smtpServer'] == '' || !$mailingInfo['smtpServer']) {
        Civi::log()->error(ts("There is no valid smtp server setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the SMTP Server.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
        throw new CRM_Core_Exception(ts("There is no valid smtp server setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the SMTP Server.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
      }

      $params['host'] = $mailingInfo['smtpServer'] ?: 'localhost';
      $params['port'] = $mailingInfo['smtpPort'] ?: 25;

      if ($mailingInfo['smtpAuth']) {
        $params['username'] = $mailingInfo['smtpUsername'];
        $params['password'] = \Civi::service('crypto.token')->decrypt($mailingInfo['smtpPassword']);
        $params['auth'] = TRUE;
      }
      else {
        $params['auth'] = FALSE;
      }

      /*
       * Set the localhost value, CRM-3153
       * Use the host name of the web server, falling back to the base URL
       * (eg when using the PHP CLI), and then falling back to localhost.
       */
      $params['localhost'] = $_SERVER['SERVER_NAME'] ?? parse_url(CIVICRM_UF_BASEURL)['host'] ?? 'localhost';

      // also set the timeout value, lets set it to 30 seconds
      // CRM-7510
      $params['timeout'] = 30;

      // CRM-9349
      $params['persist'] = TRUE;

      $mailer = self::_createMailer('smtp', $params);
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_SENDMAIL) {
      if ($mailingInfo['sendmail_path'] == '' ||
        !$mailingInfo['sendmail_path']
      ) {
        Civi::log()->error(ts("There is no valid sendmail path setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the sendmail server.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
        throw new CRM_Core_Exception(ts("There is no valid sendmail path setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the sendmail server.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
      }
      $params['sendmail_path'] = $mailingInfo['sendmail_path'];
      $params['sendmail_args'] = $mailingInfo['sendmail_args'];

      $mailer = self::_createMailer('sendmail', $params);
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_MAIL) {
      $mailer = self::_createMailer('mail', []);
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_MOCK) {
      $mailer = self::_createMailer('mock', $mailingInfo);
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_DISABLED) {
      Civi::log()->info(ts("Outbound mail has been disabled. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the OutBound Email.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
      throw new CRM_Core_Exception(ts("Outbound mail has been disabled. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the OutBound Email.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
    }
    else {
      Civi::log()->error(ts("There is no valid SMTP server Setting Or SendMail path setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the OutBound Email.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
      CRM_Core_Error::debug_var('mailing_info', $mailingInfo);
      throw new CRM_Core_Exception(ts("There is no valid SMTP server Setting Or sendMail path setting. Click <a href='%1'>Administer >> System Setting >> Outbound Email</a> to set the OutBound Email.", [1 => CRM_Utils_System::url('civicrm/admin/setting/smtp', 'reset=1')]));
    }
    return $mailer;
  }

  /**
   * Create a new instance of a PEAR Mail driver.
   *
   * @param string $driver
   *   'CRM_Mailing_BAO_Spool' or a name suitable for Mail::factory().
   * @param array $params
   * @return object
   *   More specifically, a class which implements the "send()" function
   */
  public static function _createMailer($driver, $params) {
    if ($driver == 'CRM_Mailing_BAO_Spool') {
      $mailer = new CRM_Mailing_BAO_Spool($params);
    }
    else {
      $mailer = Mail::factory($driver, $params);
    }

    // Previously, CiviCRM bundled patches to change the behavior of 3 specific drivers. Use wrapper/filters to avoid patching.
    $mailer = new CRM_Utils_Mail_FilteredPearMailer($driver, $params, $mailer);
    // CRM-1367: every message needs a Date header (RFC 5322 requires it; some
    // MTAs, e.g. qmail with local delivery, never add one themselves). Doing
    // it here, rather than relying on the pear/mail patch, means it applies
    // regardless of which code composed the headers.
    $mailer->addFilter('0100_date', function ($mailer, &$recipients, &$headers, &$body) {
      if (!array_key_exists('Date', $headers)) {
        $headers['Date'] = date('r');
      }
    });
    if ($driver === 'mail') {
      // CRM-5946: Mail_mail::send() never derives the sendmail -f (envelope
      // sender) argument from the message's own headers, so it falls back
      // to the server default regardless of Return-Path. Set it here,
      // rather than relying on the pear/mail patch.
      $mailer->addFilter('0150_envelope_sender', function ($mailer, &$recipients, &$headers, &$body) {
        $from = $headers['Return-Path'] ?? NULL;
        if (empty($from) && !empty($headers['From'])) {
          $from = CRM_Utils_Mail::pluckEmailFromHeader($headers['From']) ?: $headers['From'];
        }
        if (!empty($from)) {
          $mailer->getDelegate()->_params = '-f' . $from;
        }
      });
    }
    if ($driver === 'smtp') {
      // CRM-8744: Net_SMTP::parseResponse() raises a generic, unhelpful
      // 'Invalid response code received from server' error whenever the
      // server's response doesn't match what was expected, with no pointer
      // to how to fix it. Rewrite that specific message here, rather than
      // relying on the pear/net_smtp patch, so it applies wherever the
      // result surfaces (including FlexMailer's bulk-send bounce handling).
      $mailer->addResultFilter('0100_friendly_response_error', function ($mailer, $result, $recipients, $headers, $body) {
        if (is_a($result, 'PEAR_Error') && $result->getMessage() === 'Invalid response code received from server') {
          return PEAR::raiseError(
            'Invalid response code received from SMTP server while sending email.  This is often caused by a misconfiguration in Outbound Email settings. Please verify the settings at Administer CiviCRM >> Global Settings >> Outbound Email (SMTP).',
            $result->getCode(),
            PEAR_ERROR_RETURN
          );
        }
      });
    }
    if (in_array($driver, ['smtp', 'mail', 'sendmail'])) {
      $mailer->addFilter('2000_log', ['CRM_Utils_Mail_Logger', 'filter']);
      $mailer->addFilter('2100_validate', function ($mailer, &$recipients, &$headers, &$body) {
        if (!is_array($headers)) {
          return PEAR::raiseError('$headers must be an array');
        }
      });
    }
    CRM_Utils_Hook::alterMailer($mailer, $driver, $params);
    return $mailer;
  }

  /**
   * When creating a `Mail_mime` payload for use with a `Mail_*` transport,
   * they need to agree about the end-of-line character. (Otherwise, you
   * see mix of EOLs on header-lines -- esp re: header-wrapping.)
   *
   * Use pickDefaultsEol() to make a consistent choice.
   *
   * Aside: IMHO, the concept of a "default EOL" is fundamentally flawed.
   * If we swap-in external transports, or if we allow multiple outbound
   * routes, then this makes it hard to mix-and-match the payloads+transports.
   *
   * But for the moment, we need them to match, and we have a legacy of
   * system-configurations that depend on particular quirks in the drivers.
   *
   * @internal
   * @return string
   */
  public static function pickDefaultEol(): string {
    $mailer = \Civi::service('pear_mail');
    if ($mailer instanceof CRM_Utils_Mail_FilteredPearMailer) {
      $mailer = $mailer->getDelegate();
    }
    // In core, all mailers should have a "$sep". But in contrib, it hasn't been guaranteed.
    return property_exists($mailer, 'sep') ? $mailer->sep : "\r\n";
  }

  /**
   * Wrapper function to send mail in CiviCRM. Hooks are called from this function. The input parameter
   * is an associateive array which holds the values of field needed to send an email. Note that these
   * parameters are case-sensitive. The Parameters are:
   *
   * from    : complete from envelope
   * toName  : name of person to send email
   * toEmail : email address to send to
   * cc      : email addresses to cc
   * bcc     : email addresses to bcc
   * subject : subject of the email
   * text    : text of the message
   * html    : html version of the message
   * replyTo : reply-to header in the email
   * returnpath : email address for bounces to be sent to
   * messageId : Message ID for this email mesage
   * attachments: an associative array of
   *   fullPath : complete pathname to the file
   *   mime_type: mime type of the attachment
   *   cleanName: the user friendly name of the attachmment
   * contactId : contact id to send the email to (optional)
   *
   * @param array $params
   *   (by reference).
   * @param string|null $errorMessage
   *   Optional reference to capture error messages if sending fails.
   *
   * @return bool
   *   TRUE if a mail was sent, else FALSE.
   */
  public static function send(array &$params, &$errorMessage = NULL): bool {
    // first call the mail alter hook
    CRM_Utils_Hook::alterMailParams($params, 'singleEmail');

    // check if any module has aborted mail sending
    if (!empty($params['abortMailSend']) || empty($params['toEmail'])) {
      return FALSE;
    }

    [$headers, $message] = self::setEmailHeaders($params);

    $to = [$params['toEmail']];
    $mailer = \Civi::service('pear_mail');

    // CRM-3795, CRM-7355, CRM-7557, CRM-9058, CRM-9887, CRM-12883, CRM-19173 and others ...
    // The PEAR library requires different parameters based on the mailer used:
    // * Mail_mail requires the Cc/Bcc recipients listed ONLY in the $headers variable
    // * All other mailers require that all be recipients be listed in the $to array AND that
    //   the Bcc must not be present in $header as otherwise it will be shown to all recipients
    // ref: https://pear.php.net/bugs/bug.php?id=8047, full thread and answer [2011-04-19 20:48 UTC]
    // TODO: Refactor this quirk-handler as another filter in FilteredPearMailer. But that would merit review of impact on universe.
    $driver = ($mailer instanceof CRM_Utils_Mail_FilteredPearMailer) ? $mailer->getDriver() : NULL;
    $isPhpMail = (get_class($mailer) === "Mail_mail" || $driver === 'mail');
    $originalValues = [
      'html' => $params['html'] ?? NULL,
      'text' => $params['text'] ?? NULL,
      'attachments' => $params['attachments'] ?? [],
      // bcc comes in as a comma-separated string of email addresses in $params['bcc'] and is copied to $headers['Bcc']
      // Eg. testbcc@test.com,testanotherbcc@test.com
      'bcc' => $headers['Bcc'] ?? NULL,
    ];
    if (!$isPhpMail) {
      // get emails from headers, since these are
      // combination of name and email addresses.
      if (!empty($headers['Cc'])) {
        $to[] = $headers['Cc'] ?? NULL;
      }
      if (!empty($headers['Bcc'])) {
        $to[] = $headers['Bcc'] ?? NULL;
        unset($headers['Bcc']);
      }
    }

    if (is_object($mailer)) {
      try {
        // Note that we pass out `$originalValues` to make them available where the
        // mailer has been replaced byt an alternate library - eg.
        // https://github.com/eileenmcnaughton/symfony_mailer
        // Also see https://github.com/civicrm/civicrm-core/pull/31842
        $result = $mailer->send($to, $headers, $message ?? '', $originalValues);
      }
      catch (Exception $e) {
        $errorMessage = $e->getMessage();
        \Civi::log()->error('Mailing error: ' . $errorMessage);
        CRM_Core_Session::setStatus(ts('Unable to send email. Please report this message to the site administrator'), ts('Mailing Error'), 'error');
        return FALSE;
      }
      if ($result instanceof PEAR_Error) {
        $errorMessage = self::errorMessage($mailer, $result);
        // append error message in case multiple calls are being made to
        // this method in the course of sending a batch of messages.
        \Civi::log()->error('Mailing error: ' . $errorMessage);
        CRM_Core_Session::setStatus(ts('Unable to send email. Please report this message to the site administrator'), ts('Mailing Error'), 'error');
        return FALSE;
      }
      // CRM-10699
      CRM_Utils_Hook::postEmailSend($params);
      return TRUE;
    }
    return FALSE;
  }

  /**
   * Send a test email using the selected mailer.
   *
   * @param Mail $mailer
   * @param array $params
   *   Params by reference.
   *
   * @return bool
   *   TRUE if a mail was sent, else FALSE.
   */
  public static function sendTest($mailer, array &$params): bool {
    CRM_Utils_Hook::alterMailParams($params, 'testEmail');
    $to = $params['toEmail'];

    [$headers, $message] = self::setEmailHeaders($params);

    $from = self::pluckEmailFromHeader($headers['From']);

    $testMailStatusMsg = ts('Sending test email:') . '<br />'
      . ts('From: %1', [1 => $from]) . '<br />'
      . ts('To: %1', [1 => $to]) . '<br />';

    $mailerName = $mailer->getDriver() ?? '';

    try {
      $originalValues = [
        'html' => $params['html'] ?? NULL,
        'text' => $params['text'] ?? NULL,
        'attachments' => $params['attachments'] ?? [],
        // bcc comes in as a comma-separated string of email addresses in $params['bcc'] and is copied to $headers['Bcc']
        // Eg. testbcc@test.com,testanotherbcc@test.com
        'bcc' => $headers['Bcc'] ?? NULL,
      ];
      $mailer->send($to, $headers, $message, $originalValues);

      if (defined('CIVICRM_MAIL_LOG') && defined('CIVICRM_MAIL_LOG_AND_SEND')) {
        $testMailStatusMsg .= '<br />' . ts('You have defined CIVICRM_MAIL_LOG_AND_SEND - mail will be logged.') . '<br /><br />';
      }
      if (defined('CIVICRM_MAIL_LOG') && !defined('CIVICRM_MAIL_LOG_AND_SEND')) {
        CRM_Core_Session::setStatus($testMailStatusMsg . ts('You have defined CIVICRM_MAIL_LOG - no mail will be sent.  Your %1 settings have not been tested.', [1 => strtoupper($mailerName)]), ts("Mail not sent"), "warning");
      }
      else {
        CRM_Core_Session::setStatus($testMailStatusMsg . ts('Your %1 settings are correct. A test email has been sent to your email address.', [1 => strtoupper($mailerName)]), ts("Mail Sent"), "success");
      }
    }
    catch (Exception $e) {
      $result = $e;
      Civi::log()->error($e->getMessage());
      $errorMessage = CRM_Utils_Mail::errorMessage($mailer, $result);
      CRM_Core_Session::setStatus($testMailStatusMsg . ts('Oops. Your %1 settings are incorrect. No test mail has been sent.', [1 => strtoupper($mailerName)]) . $errorMessage, ts("Mail Not Sent"), "error");
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Set email headers
   *
   * @param array $params
   *
   * @return array
   *   An array of the Headers and Message.
   */
  public static function setEmailHeaders($params): array {
    $defaultReturnPath = CRM_Core_BAO_MailSettings::defaultReturnPath();
    $includeMessageId = CRM_Core_BAO_MailSettings::includeMessageId();
    $emailDomain = CRM_Core_BAO_MailSettings::defaultDomain();
    $from = $params['from'] ?? NULL;
    if (!$defaultReturnPath) {
      $defaultReturnPath = self::pluckEmailFromHeader($from);
    }

    $htmlMessage = $params['html'] ?? FALSE;
    $attachments = $params['attachments'] ?? NULL;
    if (!empty($params['text']) && trim($params['text'])) {
      $textMessage = $params['text'];
    }
    else {
      $textMessage = CRM_Utils_String::htmlToText($htmlMessage);
      // Render the &amp; entities in text mode, so that the links work.
      // This is copied from the Action Schedule send code.
      $textMessage = str_replace('&amp;', '&', $textMessage);
    }
    if (str_contains($textMessage, 'Undefined array key') || str_contains($htmlMessage, 'Undefined array key') || str_contains($htmlMessage, 'Undefined index')) {
      $logCount = \Civi::$statics[__CLASS__][__FUNCTION__]['count'] ?? 0;
      if ($logCount < 3) {
        // Only record the first 3 times since there might be different messages but after 3 chances are
        // it's just bulk run of the same..
        CRM_Core_Error::deprecatedWarning('email output affected by undefined php properties:' . (CRM_Utils_Constant::value('CIVICRM_UF') === 'UnitTests' ? CRM_Utils_String::purifyHTML($htmlMessage) . CRM_Utils_String::purifyHTML($textMessage) : ''));
        $logCount++;
        \Civi::$statics[__CLASS__][__FUNCTION__]['count'] = $logCount;
      }
    }

    $headers = [];
    // CRM-10699 support custom email headers
    if (!empty($params['headers'])) {
      $headers = array_merge($headers, $params['headers']);
    }
    // dev/core#5301: Allow From to be set directly.
    $headers['From'] = $params['From'] ?? $params['from'];
    $headers['To'] = self::formatRFC822Email(
      $params['toName'] ?? NULL,
      $params['toEmail'] ?? NULL,
      FALSE
    );

    // On some servers mail() fails when 'Cc' or 'Bcc' headers are defined but empty.
    foreach (['Cc', 'Bcc'] as $optionalHeader) {
      $headers[$optionalHeader] = $params[strtolower($optionalHeader)] ?? NULL;
      if (empty($headers[$optionalHeader])) {
        unset($headers[$optionalHeader]);
      }
    }

    $headers['Subject'] = $params['subject'] ?? NULL;
    $headers['Content-Type'] = $htmlMessage ? 'multipart/mixed; charset=utf-8' : 'text/plain; charset=utf-8';
    $headers['Content-Disposition'] = 'inline';
    $headers['Return-Path'] = $params['returnPath'] ?? $defaultReturnPath;

    // CRM-11295: Omit reply-to headers if empty; this avoids issues with overzealous mailservers
    $replyTo = $params['Reply-To'] ?? ($params['replyTo'] ?? NULL);

    if (!empty($replyTo)) {
      $headers['Reply-To'] = $replyTo;
    }

    $headers['Date'] = date('r');
    if ($includeMessageId) {
      $headers['Message-ID'] = $params['messageId'] ?? '<' . uniqid('civicrm_', TRUE) . "@$emailDomain>";
    }
    if (!empty($params['autoSubmitted'])) {
      $headers['Auto-Submitted'] = "Auto-Generated";
    }

    // make sure we has to have space, CRM-6977
    foreach (['From', 'To', 'Cc', 'Bcc', 'Reply-To', 'Return-Path'] as $fld) {
      if (isset($headers[$fld])) {
        $headers[$fld] = str_replace('"<', '" <', $headers[$fld]);
      }
    }

    // quote FROM, if comma is detected AND is not already quoted. CRM-7053
    if (str_contains($headers['From'], ',')) {
      $from = explode(' <', $headers['From']);
      $headers['From'] = self::formatRFC822Email(
        $from[0],
        substr(trim($from[1]), 0, -1),
        TRUE
      );
    }

    // dev/core#5301: Allow Reply-To to be set directly.
    if (empty($replyTo)) {
      $headers['Reply-To'] = $headers['From'];
    }

    $msg = new Mail_mime(static::pickDefaultEol());
    if ($textMessage) {
      $msg->setTxtBody($textMessage);
    }

    if ($htmlMessage) {
      $msg->setHTMLBody($htmlMessage);
    }

    if (!empty($attachments)) {
      foreach ($attachments as $attach) {
        $msg->addAttachment(
          $attach['fullPath'],
          $attach['mime_type'],
          $attach['cleanName'],
          TRUE,
          'base64',
          'attachment',
          ($attach['charset'] ?? ''),
          '',
          '',
          NULL,
          NULL,
          '',
          'utf-8'
        );
      }
    }

    $message = self::setMimeParams($msg);
    $headers = $msg->headers($headers);

    return [$headers, $message];
  }

  /**
   * @param $mailer
   * @param $result
   *
   * @return string
   */
  public static function errorMessage($mailer, $result) {
    $message = '<p>' . ts('An error occurred when CiviCRM attempted to send an email (via %1). If you received this error after submitting on online contribution or event registration - the transaction was completed, but we were unable to send the email receipt.', [
      1 => 'SMTP',
    ]) . '</p><p>' . ts('The mail library returned the following error message:') . '<br /><span class="font-red"><strong>' . $result->getMessage() . '</strong></span></p><p>' . ts('This is probably related to a problem in your Outbound Email Settings (Administer CiviCRM &raquo; System Settings &raquo; Outbound Email), OR the FROM email address specifically configured for your contribution page or event. Possible causes are:') . '</p>';

    if (is_a($mailer, 'Mail_smtp')) {
      $message .= '<ul><li>' . ts('Your SMTP Username or Password are incorrect.') . '</li><li>' . ts('Your SMTP Server (machine) name is incorrect.') . '</li><li>' . ts('You need to use a Port other than the default port 25 in your environment.') . '</li><li>' . ts('Your SMTP server is just not responding right now (it is down for some reason).') . '</li>';
    }
    else {
      $message .= '<ul><li>' . ts('Your Sendmail path is incorrect.') . '</li><li>' . ts('Your Sendmail argument is incorrect.') . '</li>';
    }

    $message .= '<li>' . ts('The Site From Email Address configured for this feature may not be a valid sender based on your email service provider rules.') . '</li></ul><p>' . ts('Check <a href="%1">this page</a> for more information.', [
      1 => CRM_Utils_System::docURL2('user/advanced-configuration/email-system-configuration', TRUE),
    ]) . '</p>';

    return $message;
  }

  /**
   * Get the email address itself from a formatted full name + address string
   *
   * Ugly but working.
   *
   * @param string $header
   *   The full name + email address string.
   *
   * @return string
   *   the plucked email address
   */
  public static function pluckEmailFromHeader($header) {
    preg_match('/<([^<]*)>$/', $header, $matches);

    if (isset($matches[1])) {
      return $matches[1];
    }
    return NULL;
  }

  /**
   * Get the Active outBound email.
   *
   * @return bool
   *   TRUE if valid outBound email configuration found, false otherwise.
   */
  public static function validOutBoundMail() {
    $mailingInfo = Civi::settings()->get('mailing_backend');
    if ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_MAIL) {
      return TRUE;
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_SMTP) {
      if (!isset($mailingInfo['smtpServer']) || $mailingInfo['smtpServer'] == '' ||
        $mailingInfo['smtpServer'] == 'YOUR SMTP SERVER' ||
        ($mailingInfo['smtpAuth'] && ($mailingInfo['smtpUsername'] == '' || $mailingInfo['smtpPassword'] == ''))
      ) {
        return FALSE;
      }
      return TRUE;
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_SENDMAIL) {
      if (!$mailingInfo['sendmail_path'] || !$mailingInfo['sendmail_args']) {
        return FALSE;
      }
      return TRUE;
    }
    elseif ($mailingInfo['outBound_option'] == CRM_Mailing_Config::OUTBOUND_OPTION_REDIRECT_TO_DB) {
      return TRUE;
    }
    return FALSE;
  }

  /**
   * @param Mail_mime $message
   * @param array $params
   *
   * @return mixed
   */
  public static function setMimeParams($message, $params = NULL) {
    if (!$params) {
      $encoding = self::getContentTransferEncoding();
      $params = [
        'text_encoding' => $encoding,
        'html_encoding' => $encoding,
        'head_charset' => 'utf-8',
        'text_charset' => 'utf-8',
        'html_charset' => 'utf-8',
      ];
    }
    // Quoted-printable keeps lines within 76 characters by itself.
    $html = $message->getHTMLBody();
    if (is_string($html) && $html !== '' && ($params['html_encoding'] ?? NULL) !== 'quoted-printable') {
      $message->setHTMLBody(self::wrapLongLines($html, TRUE));
    }
    $text = $message->getTXTBody();
    if (is_string($text) && $text !== '' && ($params['text_encoding'] ?? NULL) !== 'quoted-printable') {
      $message->setTXTBody(self::wrapLongLines($text));
    }
    return $message->get($params);
  }

  /**
   * Break the long lines of an email body at 750 characters, as wordwrap() does.
   *
   * SMTP limits a line to 998 characters (RFC 5321), so the body is wrapped
   * well below that (CRM-3133).
   *
   * In HTML, a line break inside a quoted attribute value, or inside a string
   * in a <style> block, becomes part of that value. For a CSS value such as
   * font-family: 'Open Sans', email clients then drop the whole style
   * (dev/core#6202). So, in HTML, spaces inside those quotes are not used as
   * break points. A line that would still be over 998 characters is wrapped
   * at any space, as before.
   *
   * @param string $body
   * @param bool $isHtml
   * @param int $width
   *
   * @return string
   */
  public static function wrapLongLines(string $body, bool $isHtml = FALSE, int $width = 750): string {
    $placeholder = "\x1A";
    if (!$isHtml || str_contains($body, $placeholder) || !preg_match('/[^\n]{' . ($width + 1) . '}/', $body)) {
      return wordwrap($body, $width);
    }
    $protected = self::protectQuotedSpaces($body, $placeholder);
    if ($protected === NULL) {
      return wordwrap($body, $width);
    }
    $lines = explode("\n", str_replace($placeholder, ' ', wordwrap($protected, $width)));
    foreach ($lines as &$line) {
      if (strlen(rtrim($line, "\r")) > 998) {
        $line = wordwrap($line, $width);
      }
    }
    unset($line);
    return implode("\n", $lines);
  }

  /**
   * Replace the spaces inside quoted attribute values and <style> strings.
   *
   * @param string $html
   * @param string $placeholder
   *
   * @return string|null
   *   NULL if the HTML could not be parsed.
   */
  private static function protectQuotedSpaces(string $html, string $placeholder): ?string {
    $protect = function (array $match) use ($placeholder): string {
      return str_replace(' ', $placeholder, $match[0]);
    };
    $html = preg_replace_callback('/<[a-zA-Z][^\s\/>]*(?:\s+[^\s=\/>]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?)*\s*\/?>/', function (array $tag) use ($protect): string {
      return preg_replace_callback('/=\s*(?:"[^"]*"|\'[^\']*\')/', $protect, $tag[0]);
    }, $html);
    if ($html === NULL) {
      return NULL;
    }
    return preg_replace_callback('/(<style\b[^>]*>)(.*?)(<\/style\s*>)/is', function (array $block) use ($protect): string {
      return $block[1] . preg_replace_callback('/"[^"\n]*"|\'[^\'\n]*\'/', $protect, $block[2]) . $block[3];
    }, $html);
  }

  /**
   * Content-Transfer-Encoding to use for outgoing mail bodies.
   *
   * Falls back to the historical default if the setting is unavailable (e.g.
   * during installation) or holds an unrecognised value.
   *
   * @internal
   *
   * @return string
   */
  public static function getContentTransferEncoding(): string {
    try {
      $encoding = (string) Civi::settings()->get('mail_content_transfer_encoding');
    }
    catch (\Throwable $e) {
      return '8bit';
    }
    return isset(self::getContentTransferEncodings()[$encoding]) ? $encoding : '8bit';
  }

  /**
   * Options for the `mail_content_transfer_encoding` setting.
   *
   * @internal
   *
   * @return array
   */
  public static function getContentTransferEncodings(): array {
    return [
      '8bit' => '8bit',
      'quoted-printable' => 'quoted-printable',
    ];
  }

  /**
   * @param string $name
   * @param string $email
   * @param bool $useQuote
   *
   * @return null|string
   */
  public static function formatRFC822Email($name, $email, $useQuote = FALSE) {
    if (empty($email)) {
      return NULL;
    }

    // Already formatted
    if (str_contains($email, '<')) {
      return $email;
    }

    // Split multiple emails
    if (str_contains($email, ',') || str_contains($email, ';')) {
      $emails = preg_split('/[,;]+/', $email);
      $formatted = [];
      foreach ($emails as $singleEmail) {
        $singleEmail = trim($singleEmail);
        if ($singleEmail !== '') {
          $formatted[] = self::formatRFC822Email($name, $singleEmail, $useQuote);
        }
      }
      return implode(', ', $formatted);
    }

    $email = trim($email);
    $name = trim($name ?? '');

    // strip out double quotes if present at the beginning AND end
    if (str_starts_with($name, '"') &&
      str_ends_with($name, '"')
    ) {
      $name = substr($name, 1, -1);
    }

    if (!empty($name)) {
      // escape the special characters
      $name = str_replace(
        ['<', '"', '>'],
        ['\<', '\"', '\>'],
        $name
      );
      if (str_contains($name, ',') ||
        $useQuote
      ) {
        // quote the string if it has a comma
        $name = '"' . $name . '"';
      }

      return "$name <{$email}>";
    }

    return "<{$email}>";
  }

  /**
   * Takes a string and checks to see if it needs to be escaped / double quoted
   * and if so does the needful and return the formatted name
   *
   * This code has been copied and adapted from ezc/Mail/src/tools.php
   *
   * @param string $name
   *
   * @return string
   */
  public static function formatRFC2822Name($name) {
    $name = trim($name);
    if (!empty($name)) {
      // remove the quotes around the name part if they are already there
      if (str_starts_with($name, '"') && str_ends_with($name, '"')) {
        $name = substr($name, 1, -1);
      }

      // add slashes to " and \ and surround the name part with quotes
      if (strpbrk($name, ",@<>:;'\"") !== FALSE) {
        $name = '"' . addcslashes($name, '\\"') . '"';
      }
    }

    return $name;
  }

  /**
   * @param string $fileName
   * @param string $html
   * @param string $format
   *
   * @return array
   */
  public static function appendPDF($fileName, $html, $format = NULL) {
    $pdf_filename = CRM_Core_Config::singleton()->templateCompileDir . CRM_Utils_File::makeFileName($fileName);

    // FIXME : CRM-7894
    // xmlns attribute is required in XHTML but it is invalid in HTML,
    // Also the namespace "xmlns=http://www.w3.org/1999/xhtml" is default,
    // and will be added to the <html> tag even if you do not include it.
    $html = preg_replace('/(<html)(.+?xmlns=["\'].[^\s]+["\'])(.+)?(>)/', '\1\3\4', $html);

    file_put_contents(
      $pdf_filename,
      CRM_Utils_PDF_Utils::html2pdf(
        $html,
        $fileName,
        TRUE,
        $format
      )
    );
    return [
      'fullPath' => $pdf_filename,
      'mime_type' => 'application/pdf',
      'cleanName' => $fileName,
    ];
  }

  /**
   * Format an email string from email fields.
   *
   * @param array $fields
   *   The email fields.
   * @return string
   *   The formatted email string.
   */
  public static function format($fields) {
    $formattedEmail = '';
    if (!empty($fields['email'])) {
      $formattedEmail = $fields['email'];
    }

    $formattedSuffix = [];
    if (!empty($fields['is_bulkmail'])) {
      $formattedSuffix[] = '(' . ts('Bulk') . ')';
    }
    if (!empty($fields['on_hold'])) {
      if ($fields['on_hold'] == 2) {
        $formattedSuffix[] = '(' . ts('On Hold - Opt Out') . ')';
      }
      else {
        $formattedSuffix[] = '(' . ts('On Hold') . ')';
      }
    }
    if (!empty($fields['signature_html']) || !empty($fields['signature_text'])) {
      $formattedSuffix[] = '(' . ts('Signature') . ')';
    }

    // Add suffixes on a new line, if there is any.
    if (!empty($formattedSuffix)) {
      $formattedEmail .= "\n" . implode(' ', $formattedSuffix);
    }

    return $formattedEmail;
  }

  /**
   * When passed a value, returns the value if it's non-numeric.
   * If it's numeric, look up the display name and email of the corresponding
   * email ID in RFC822 format.
   *
   * @param string|array $from
   *   civicrm_email.id or formatted "From address", eg. 12 or "Fred Bloggs" <fred@example.org>
   *   or array containing 'display_name' and 'email' keys.
   * @return string
   *   The RFC822-formatted email header (display name + address)
   */
  public static function formatFromAddress($from) {
    if (is_array($from)) {
      return "\"{$from['display_name']}\" <{$from['email']}>";
    }
    if (is_numeric($from)) {
      $result = \Civi\Api4\Email::get(FALSE)
        ->addSelect('contact_id.display_name', 'email')
        ->addWhere('id', '=', $from)
        ->execute()
        ->first();
      $from = '"' . $result['contact_id.display_name'] . '" <' . $result['email'] . '>';
    }
    return $from;
  }

}
