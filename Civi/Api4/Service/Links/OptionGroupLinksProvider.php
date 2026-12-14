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

namespace Civi\Api4\Service\Links;

use Civi\API\Event\RespondEvent;
use Civi\Core\Attribute\CiviEventListener;
use Civi\Core\Event\GenericHookEvent;

class OptionGroupLinksProvider {
  use LinksProviderTrait;

  /**
   * Add an "Edit Options" link to manage the values in an option group.
   *
   * @param \Civi\Core\Event\GenericHookEvent $e
   */
  #[CiviEventListener(event: 'civi.api4.getLinks')]
  public static function addOptionGroupValuesLink(GenericHookEvent $e): void {
    if ($e->entity === 'OptionGroup') {
      $e->links[] = [
        'ui_action' => 'values',
        'api_action' => 'get',
        'path' => 'civicrm/admin/option/group/values#?gid=[id]',
        'text' => ts('Edit Options'),
        'icon' => 'fa-list',
        'weight' => -10,
        'target' => '',
      ];
    }
  }

  /**
   * Point "Edit Options" to the group's own screen when it has one
   * (e.g. civicrm/admin/options/activity_type), not the generic values screen.
   *
   * @param \Civi\API\Event\RespondEvent $e
   */
  #[CiviEventListener(event: 'civi.api.respond')]
  public static function alterOptionGroupLinksResult(RespondEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] == 4 && $request->getEntityName() === 'OptionGroup' && is_a($request, '\Civi\Api4\Action\GetLinks')) {
      $links = (array) $e->getResponse();
      $valuesLinkIndex = self::getActionIndex($links, 'values');
      if (!isset($valuesLinkIndex)) {
        return;
      }
      $groupName = $request->getValue('name');
      $groupId = $request->getValue('id');
      if (!$groupName && $groupId) {
        $groupName = \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_OptionGroup', $groupId, 'name');
      }
      if ($groupName && in_array("civicrm/admin/options/$groupName", self::getOptionGroupPaths(), TRUE)) {
        $links[$valuesLinkIndex]['path'] = "civicrm/admin/options/$groupName?reset=1";
        $e->getResponse()->exchangeArray(array_values($links));
      }
    }
  }

  /**
   * Menu paths of the screens for specific option groups.
   *
   * Paths still served by the legacy generic page are left out, so those groups
   * use the generic values screen.
   *
   * @return string[]
   */
  private static function getOptionGroupPaths(): array {
    if (!isset(\Civi::$statics[__CLASS__]['paths'])) {
      \Civi::$statics[__CLASS__]['paths'] = \CRM_Core_DAO::executeQuery(
        "SELECT path FROM civicrm_menu WHERE domain_id = %1 AND path LIKE 'civicrm/admin/options/%'
          AND page_callback NOT LIKE '%\"CRM_Admin_Page_Options\"%'",
        [1 => [\CRM_Core_Config::domainID(), 'Integer']]
      )->fetchMap('path', 'path');
    }
    return array_values(\Civi::$statics[__CLASS__]['paths']);
  }

}
