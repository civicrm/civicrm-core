<?php
declare(strict_types = 1);

use CRM_Civiautomate_ExtensionUtil as E;

/**
 * Hosts the CiviAutomate UI prototype; everything after page load runs in js/.
 */
class CRM_Civiautomate_Page_Automate extends CRM_Core_Page {

  public function run() {
    CRM_Utils_System::setTitle(E::ts('Automations'));
    Civi::resources()
      ->addStyleFile(E::LONG_NAME, 'lib/xyflow.css', ['weight' => 100])
      ->addStyleFile(E::LONG_NAME, 'css/civiautomate.css', ['weight' => 101])
      ->addModuleFile(E::LONG_NAME, 'js/main.js');
    parent::run();
  }

}
