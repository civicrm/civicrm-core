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

class OptionValueLinksProvider {
  use LinksProviderTrait;

  /**
   * Customize OptionValue activity links
   *
   * @param \Civi\API\Event\RespondEvent $e
   * @return void
   * @throws \CRM_Core_Exception
   */
  #[CiviEventListener(event: 'civi.api.respond', priority: -50)]
  public static function alterOptionValueLinksResult(RespondEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] == 4 && $request->getEntityName() === 'OptionValue' && is_a($request, '\Civi\Api4\Action\GetLinks')) {
      $optionValueId = $request->getValue('id');
      $optionGroupName = $request->getValue('option_group_id:name');
      if (!$optionGroupName) {
        $optionGroupId = self::lookupField('OptionValue', $optionValueId, 'option_group_id');
        $optionGroupName = self::lookupField('OptionGroup', $optionGroupId, 'name');
      }
      // Only existing values have links to change (not e.g. the "add" link)
      if (!$optionGroupName || !$optionValueId) {
        return;
      }
      $links = (array) $e->getResponse();
      $editLinkIndex = self::getActionIndex($links, 'update');
      $deleteLinkIndex = self::getActionIndex($links, 'delete');
      // Add link to manage OptionValue
      // /*$links[] = [
      //   'ui_action' => 'advanced',
      //   'api_action' => 'update',
      //   'api_values' => NULL,
      //   'entity' => 'OptionValue',
      //   'path' => "civicrm/contact/view/OptionValue?reset=1&id=$optionValueId&action=view",
      //   'text' => ts('Manage OptionValue'),
      //   'icon' => CoreUtil::getInfoItem('OptionValue', 'icon'),
      //   'weight' => 80,
      //   'target' => NULL,
      // ];*/
      $optionValue = self::lookupField('OptionValue', $optionValueId, 'value');
      // Change view/edit/delete links depending on the option group
      if (isset($links[$editLinkIndex]['path'])) {
        if ($optionGroupName == 'event_badge') {
          $links[$editLinkIndex]['path'] = "civicrm/admin/badgelayout/add?action=update&id=$optionValue&reset=1";
        }
      }
      $e->getResponse()->exchangeArray(array_values($links));
    }
  }

}
