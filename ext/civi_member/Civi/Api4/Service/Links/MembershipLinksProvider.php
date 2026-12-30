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

use Civi\Core\Attribute\CiviEventListener;
use Civi\API\Event\RespondEvent;
use Civi\Api4\Membership;
use Civi\Core\Event\GenericHookEvent;
use Civi\Payment\System;

class MembershipLinksProvider {
  use LinksProviderTrait;

  #[CiviEventListener(event: 'civi.api4.getLinks')]
  public static function alterMembershipLinks(GenericHookEvent $e): void {
    if ($e->entity == 'Membership') {
      $addTemplate = [
        'api_action' => 'update',
        'ui_action' => '',
        'entity' => 'Membership',
        'path' => '',
        'text' => '',
        'icon' => 'fa-external-link',
        'target' => 'crm-popup',
      ];
      self::addLinks($e->links, $addTemplate);
    }
  }

  #[CiviEventListener(event: 'civi.api.respond')]
  public static function alterMembershipLinksResult(RespondEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] == 4 && $request->getEntityName() === 'Membership' && is_a($request, '\Civi\Api4\Action\GetLinks')) {
      $links = (array) $e->getResponse();

      if (!\CRM_Core_Config::isEnabledBackOfficeCreditCardPayments()) {
        self::unsetLinks($links, ['followup']);
      }

      $membershipId = $request->getValue('id');
      $ownerMembershipId = $request->getValue('owner_membership_id');
      if ($ownerMembershipId) {
        self::unsetLinks($links, ['update', 'delete', 'renew', 'followup', 'cancelrecur', 'changebilling']);
      }
      elseif ($membershipId) {
        // Billing links require CiviContribute
        if (!\CRM_Extension_System::singleton()->getManager()->isEnabled('civi_contribute')) {
          self::unsetLinks($links, ['cancelrecur', 'changebilling']);
        }
        else {
          $membership = Membership::get(FALSE)
            ->addWhere('id', '=', $membershipId)
            ->addSelect('contribution_recur_id.payment_processor_id')
            ->addSelect('contribution_recur_id.contribution_status_id:name')
            ->addSelect('status_id:name')
            ->execute()->first();
          $paymentProcessorID = $membership['contribution_recur_id.payment_processor_id'] ?? NULL;
          if ($paymentProcessorID) {
            $paymentObject = System::singleton()->getById($paymentProcessorID);
            // The processor cannot be loaded if the extension providing it is disabled.
            if (!$paymentObject) {
              self::unsetLinks($links, ['cancelrecur', 'changebilling']);
            }
            else {
              if (!$paymentObject->supports('updateSubscriptionBillingInfo')) {
                self::unsetLinks($links, ['changebilling']);
              }
              if ($membership['contribution_recur_id.contribution_status_id:name'] !== 'Cancelled' && !$paymentObject->supports('cancelRecurring')) {
                self::unsetLinks($links, ['cancelrecur']);
              }
            }
          }
        }
      }

      // Unset renew and followup for deceased memberships.
      $membershipStatus = $request->getValue('status_id:name');
      if ($membershipStatus && $membershipStatus === 'Deceased') {
        self::unsetLinks($links, ['renew', 'followup']);
      }

      $membershipTypeId = $request->getValue('membership_type_id');
      if ($membershipTypeId && \CRM_Financial_BAO_FinancialType::isACLFinancialTypeStatus()) {
        $finType = \Civi\Api4\MembershipType::get(TRUE)
          ->addSelect('financial_type_id:name')
          ->addWhere('id', '=', $membershipTypeId)
          ->execute()
          ->first()['financial_type_id:name'] ?? NULL;
        if ($finType && !\CRM_Core_Permission::check('edit contributions of type ' . $finType)) {
          self::unsetLinks($links, ['update', 'renew', 'followup']);
        }
        if ($finType && !\CRM_Core_Permission::check('delete contributions of type ' . $finType)) {
          self::unsetLinks($links, ['delete']);
        }
      }

      $e->getResponse()->exchangeArray(array_values($links));
    }
  }

  private static function addLinks(array &$newLinks, array $addTemplate) {
    $actions = [
      'renew' => [
        'path' => 'civicrm/contact/view/membership?action=renew&reset=1&cid=[contact_id]&id=[id]&context=membership&selectedChild=member',
        'text' => ts('Renew Membership'),
      ],
      'followup' => [
        'path' => 'civicrm/contact/view/membership?action=renew&reset=1&cid=[contact_id]&id=[id]&context=membership&selectedChild=member&mode=live',
        'text' => ts('Renew-Credit Card Membership'),
      ],
      'cancelrecur' => [
        'path' => 'civicrm/contribute/unsubscribe?reset=1&cid=[contact_id]&mid=[id]&context=membership&selectedChild=member',
        'text' => ts('Cancel Auto-renewal'),
      ],
      'changebilling' => [
        'path' => 'civicrm/contribute/updatebilling?reset=1&cid=[contact_id]&mid=[id]&context=membership&selectedChild=member',
        'text' => ts('Change Billing Details'),
      ],
    ];
    foreach ($actions as $action => $values) {
      $addTemplate['ui_action'] = $action;
      $addTemplate['path'] = $values['path'];
      $addTemplate['text'] = $values['text'];
      $newLinks[] = $addTemplate;
    }
  }

  private static function unsetLinks(array &$links, array $actions) {
    foreach ($actions as $action) {
      $actionLinkIndex = self::getActionIndex($links, $action);
      if (isset($actionLinkIndex)) {
        unset($links[$actionLinkIndex]);
      }
    }
  }

}
