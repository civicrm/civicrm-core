<?php

require_once 'civicrm_admin_ui.civix.php';
use CRM_CivicrmAdminUi_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function civicrm_admin_ui_civicrm_config(&$config) {
  _civicrm_admin_ui_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_pageRun().
 */
function civicrm_admin_ui_civicrm_pageRun(&$page) {
  $pageName = get_class($page);
  if ($pageName == 'CRM_Mailing_Page_Report') {
    $smarty = CRM_Core_Smarty::singleton();
    $report = $smarty->getTemplateVars()['report'];
    foreach ($report['click_through'] as $key => &$val) {
      if (preg_match('/mid=(\d+).*uid=(\d+)/', $val['link'], $matches)) {
        $val['link_unique'] = CRM_Utils_System::url('civicrm/mailing/report/urltrack#/?mid=' . $matches[1] . '&uid=' . $matches[2]);
      }
    }
    $smarty->assign('report', $report);
    $smarty->assign('is_adminui_enabled', TRUE);
  }
}

function civicrm_admin_ui_civicrm_alterMenu(&$menuItems) {
  // For SavedSearch_Mailings_Browse
  unset($menuItems['civicrm/mailing/browse/scheduled'], $menuItems['civicrm/mailing/browse/unscheduled'], $menuItems['civicrm/mailing/browse/archived']);
}

function civicrm_admin_ui_civicrm_navigationMenu(&$navigationItems) {
  // For SavedSearch_Mailings_Browse
  _civicrm_admin_ui_alter_mailing_navigation($navigationItems);
  // For afsearchOptionGroups
  _civicrm_admin_ui_alter_option_group_navigation($navigationItems);
}

/**
 * Point the "Option Groups" and "Dropdown Options" menu items to the new Option Groups screen.
 *
 * The screen has a new path (civicrm/admin/option/group), because an afform at
 * civicrm/admin/options would also take over the pages of every option group.
 */
function _civicrm_admin_ui_alter_option_group_navigation(&$navigationItems) {
  foreach ($navigationItems as &$navigationItem) {
    $url = $navigationItem['attributes']['url'] ?? '';
    if ($url && parse_url($url, PHP_URL_PATH) === 'civicrm/admin/options') {
      $navigationItem['attributes']['url'] = 'civicrm/admin/option/group?reset=1';
    }
    if (!empty($navigationItem['child'])) {
      _civicrm_admin_ui_alter_option_group_navigation($navigationItem['child']);
    }
  }
}

function _civicrm_admin_ui_alter_mailing_navigation(&$navigationItems) {
  foreach ($navigationItems as &$navigationItem) {
    if (!empty($navigationItem['attributes']['url'])) {
      if (str_starts_with($navigationItem['attributes']['url'], 'civicrm/mailing/browse/scheduled')) {
        $navigationItem['attributes']['url'] = 'civicrm/mailing#?is_archived=0&status=Scheduled,Running,Complete,Paused,Canceled';
      }
      if (str_starts_with($navigationItem['attributes']['url'], 'civicrm/mailing/browse/unscheduled')) {
        $navigationItem['attributes']['url'] = 'civicrm/mailing/draft';
      }
      if (str_starts_with($navigationItem['attributes']['url'], 'civicrm/mailing/browse/archived')) {
        $navigationItem['attributes']['url'] = 'civicrm/mailing#?is_archived=1';
      }
    }
    if (!empty($navigationItem['child'])) {
      _civicrm_admin_ui_alter_mailing_navigation($navigationItem['child']);
    }
  }
}
