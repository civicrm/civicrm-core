<?php
namespace Civi\Afform;

/**
 * Client-side settings for the "af" Angular module (CRM.af).
 */
class ModuleSettings {

  /**
   * @return array
   */
  public static function getSettings(): array {
    return DuplicateContactCheck::getSettings() + [
      // Conditional rules relative to "today" must use the server's date, which is what the submission is checked against.
      'timeZone' => date_default_timezone_get(),
    ];
  }

}
