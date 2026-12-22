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

function civicrm_admin_ui_civicrm_alterMenu(&$menuItems) {
  // For SavedSearch_Mailings_Browse
  unset($menuItems['civicrm/mailing/browse/scheduled'], $menuItems['civicrm/mailing/browse/unscheduled'], $menuItems['civicrm/mailing/browse/archived']);
}

function civicrm_admin_ui_civicrm_navigationMenu(&$navigationItems) {
  // For SavedSearch_Mailings_Browse
  _civicrm_admin_ui_alter_mailing_navigation($navigationItems);
  // For afsearchOptionGroups
  _civicrm_admin_ui_alter_option_group_navigation($navigationItems);
  // New screens offered alongside the legacy ones
  $legacyScreens = _civicrm_admin_ui_get_active_legacy_screens();
  if ($legacyScreens) {
    _civicrm_admin_ui_alter_legacy_screen_navigation($navigationItems, $legacyScreens);
  }
}

/**
 * Legacy screens that AdminUI offers a new version of, alongside the legacy one.
 *
 * Unlike the other AdminUI screens, these don't take over the legacy route: the new screen has
 * its own route and menu item, and the legacy menu items are labelled "(legacy)".
 *
 * @return array
 *   Legacy route => name of the afform replacing it, for afforms that still have a route
 *   (an admin can switch one off by removing its URL in FormBuilder).
 */
function _civicrm_admin_ui_get_active_legacy_screens(): array {
  $screens = [
    'civicrm/event/manage' => 'afsearchAdministerEvents',
    'civicrm/contribute/search' => 'afsearchContributionSearch',
    'civicrm/member/search' => 'afsearchMembershipSearch',
  ];
  $active = (array) \Civi\Api4\Afform::get(FALSE)
    ->addSelect('name')
    ->addWhere('name', 'IN', array_values($screens))
    ->addWhere('server_route', 'IS NOT EMPTY')
    ->execute()->column('name');
  return array_intersect($screens, $active);
}

/**
 * Label the legacy menu items "(legacy)" and put the new screen's menu item straight after them.
 *
 * @param array $navigationItems
 * @param array $legacyScreens
 *   Legacy route => afform name.
 */
function _civicrm_admin_ui_alter_legacy_screen_navigation(array &$navigationItems, array $legacyScreens): void {
  foreach (array_keys($navigationItems) as $key) {
    $url = $navigationItems[$key]['attributes']['url'] ?? '';
    $afformName = $url ? ($legacyScreens[parse_url($url, PHP_URL_PATH)] ?? NULL) : NULL;
    if ($afformName) {
      $legacy =& $navigationItems[$key]['attributes'];
      // Menu labels are translated later, so translate this one now: the combined label isn't in the catalog
      $legacy['label'] = E::ts('%1 (legacy)', [1 => _ts($legacy['label'], ['context' => 'menu'])]);
      foreach (array_keys($navigationItems) as $newKey) {
        if (($navigationItems[$newKey]['attributes']['name'] ?? NULL) !== $afformName) {
          continue;
        }
        // Weights are sorted as integers, so make room after the legacy item
        foreach (array_keys($navigationItems) as $otherKey) {
          if ($otherKey !== $key && isset($navigationItems[$otherKey]['attributes']['weight']) && $navigationItems[$otherKey]['attributes']['weight'] > $legacy['weight']) {
            $navigationItems[$otherKey]['attributes']['weight']++;
          }
        }
        $new =& $navigationItems[$newKey]['attributes'];
        $new['weight'] = $legacy['weight'] + 1;
        // A separator after the legacy item now goes after the new one
        if (($legacy['separator'] ?? NULL) == 1) {
          $new['separator'] = 1;
          $legacy['separator'] = NULL;
        }
        unset($new);
      }
      unset($legacy);
    }
    if (!empty($navigationItems[$key]['child'])) {
      _civicrm_admin_ui_alter_legacy_screen_navigation($navigationItems[$key]['child'], $legacyScreens);
    }
  }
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
