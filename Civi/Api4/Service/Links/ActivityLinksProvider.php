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
use Civi\Api4\Action\GetLinks;
use Civi\Api4\ActivityContact;
use Civi\Api4\OptionValue;
use Civi\Api4\Utils\CoreUtil;
use Civi\Core\Attribute\CiviEventListener;

class ActivityLinksProvider {
  use LinksProviderTrait;

  /**
   * Activity types which log something that happened to another record.
   *
   * The activity's `source_record_id` is the id of that record.
   */
  private const SOURCE_RECORD_ENTITIES = [
    'Contribution' => 'Contribution',
    'Event Registration' => 'Participant',
    'Change Registration' => 'Participant',
    'Payment' => 'Contribution',
    'Refund' => 'Contribution',
    'Membership Signup' => 'Membership',
    'Membership Renewal' => 'Membership',
    'Change Membership Status' => 'Membership',
    'Change Membership Type' => 'Membership',
  ];

  /**
   * Activity types which the system creates and which are only viewed.
   */
  private const SYSTEM_GENERATED_TYPES = ['Pledge Reminder', 'Pledge Acknowledgment'];

  #[CiviEventListener(event: 'civi.api.respond')]
  public static function alterActivityLinksResult(RespondEvent $e): void {
    $request = $e->getApiRequest();
    if ($request['version'] == 4 && $request->getEntityName() === 'Activity' && is_a($request, '\Civi\Api4\Action\GetLinks')) {
      $links = (array) $e->getResponse();
      $addLinkIndex = self::getActionIndex($links, 'add');
      // Expand the "add" link to multiple activity types if it exists (otherwise the WHERE clause excluded it and we should too)
      if ($request->getExpandMultiple() && isset($addLinkIndex)) {
        // Expanding the "add" link requires a value for target_contact.
        // This might come back from SearchKit in a couple different ways:
        // an implicit join on 'target_contact_id', an 'all_contact_id' filter, or as an explicit join.
        $targetContactId = $request->getValue('target_contact_id') ?: $request->getValue('all_contact_id');
        if (is_array($targetContactId)) {
          $targetContactId = count($targetContactId) === 1 ? reset($targetContactId) : NULL;
        }
        foreach ($request->getValues() as $valueKey => $value) {
          if (!$targetContactId && is_numeric($value) && preg_match('/^Activity_ActivityContact_Contact_\d\d\.id$/', $valueKey)) {
            $targetContactId = $value;
          }
        }
        if ($targetContactId && is_numeric($targetContactId)) {
          // Ensure links contain exactly the return values requested in the SELECT clause
          $addLinks = self::getActivityTypeAddLinks($targetContactId, $request->getCheckPermissions());
          foreach ($addLinks as &$addLink) {
            $addLink += $links[$addLinkIndex];
            $addLink = array_intersect_key($addLink, $links[$addLinkIndex]);
          }
          // Replace the one generic "add" link with multiple per-activity-type links
          array_splice($links, $addLinkIndex, 1, $addLinks);
        }
      }
      $links = self::alterLinksByActivityType($links, $request);
      $e->getResponse()->exchangeArray(array_values($links));
    }
  }

  /**
   * Point the view/edit/delete links at the right form for this type of activity,
   * and remove the ones which do not apply.
   *
   * NOTE: CiviCase also alters links, @see CaseLinksProvider
   */
  private static function alterLinksByActivityType(array $links, GetLinks $request): array {
    $viewLinkIndex = self::getActionIndex($links, 'view');
    $editLinkIndex = self::getActionIndex($links, 'update');
    $deleteLinkIndex = self::getActionIndex($links, 'delete');
    if (!isset($viewLinkIndex) && !isset($editLinkIndex) && !isset($deleteLinkIndex)) {
      return $links;
    }
    // The source record is not needed to decide about the edit link
    $activity = self::getActivityValues($request, isset($viewLinkIndex) || isset($deleteLinkIndex));
    $activityType = $activity['activity_type_id:name'];
    if (!$activityType) {
      return $links;
    }
    $activityId = $activity['id'];
    $canEdit = \CRM_Activity_BAO_Activity::isActionAllowedForType($activityType, 'edit');
    $canDelete = \CRM_Activity_BAO_Activity::isActionAllowedForType($activityType, 'delete');
    $viewPath = $editPath = NULL;

    if (isset(self::SOURCE_RECORD_ENTITIES[$activityType])) {
      // The other record is edited, not the activity which logs it
      $canEdit = FALSE;
      $entityName = self::SOURCE_RECORD_ENTITIES[$activityType];
      $sourceRecordId = $activity['source_record_id'];
      if (isset($viewLinkIndex)) {
        $viewPath = self::getSourceRecordViewPath($entityName, $sourceRecordId);
      }
      // If the other record has gone the activity is an orphan, which may be viewed and deleted as an activity
      if (isset($deleteLinkIndex) && ($viewPath || self::sourceRecordExists($entityName, $sourceRecordId))) {
        $canDelete = FALSE;
      }
    }
    elseif (in_array($activityType, self::SYSTEM_GENERATED_TYPES, TRUE)) {
      $canEdit = $canDelete = FALSE;
    }
    elseif (in_array($activityType, ['Email', 'Bulk Email'], TRUE)) {
      $viewPath = 'civicrm/activity/view?reset=1&action=view&id=' . ($activityId ?: '[id]');
    }
    elseif ($activityType === 'Print PDF Letter' && $activityId && isset($editLinkIndex)) {
      // The letter form re-creates the letter for one contact
      $targetContacts = ActivityContact::get(FALSE)
        ->addSelect('contact_id')
        ->addWhere('activity_id', '=', $activityId)
        ->addWhere('record_type_id:name', '=', 'Activity Targets')
        ->setLimit(2)
        ->execute()->column('contact_id');
      if (count($targetContacts) === 1) {
        $editPath = "civicrm/activity/pdf/add?reset=1&action=update&id=$activityId&cid=$targetContacts[0]";
      }
    }

    if (isset($viewLinkIndex) && $viewPath) {
      $links[$viewLinkIndex]['path'] = $viewPath;
    }
    if (isset($editLinkIndex) && $editPath) {
      $links[$editLinkIndex]['path'] = $editPath;
    }
    if (isset($editLinkIndex) && !$canEdit) {
      unset($links[$editLinkIndex]);
    }
    if (isset($deleteLinkIndex) && !$canDelete) {
      unset($links[$deleteLinkIndex]);
    }
    return array_values($links);
  }

  /**
   * Get the id, type and source record of the activity which links were requested for.
   *
   * @return array{id: ?int, 'activity_type_id:name': ?string, source_record_id: ?int}
   */
  private static function getActivityValues(GetLinks $request, bool $withSourceRecord): array {
    $activityId = $request->getValue('id');
    $values = [
      'id' => is_numeric($activityId) ? (int) $activityId : NULL,
      'activity_type_id:name' => $request->getValue('activity_type_id:name'),
      'source_record_id' => $request->getValue('source_record_id'),
    ];
    $needsSourceRecord = $withSourceRecord && isset(self::SOURCE_RECORD_ENTITIES[$values['activity_type_id:name'] ?? '']) && !$values['source_record_id'];
    // Lookup whatever the request did not supply
    if ($values['id'] && (!$values['activity_type_id:name'] || $needsSourceRecord)) {
      $record = \CRM_Core_DAO::executeQuery('SELECT activity_type_id, source_record_id FROM civicrm_activity WHERE id = %1', [
        1 => [$values['id'], 'Integer'],
      ])->fetchAll()[0] ?? NULL;
      if ($record) {
        $activityTypes = \Civi::entity('Activity')->getOptions('activity_type_id', [], TRUE);
        $values['activity_type_id:name'] = array_column($activityTypes, 'name', 'id')[$record['activity_type_id']] ?? NULL;
      }
      else {
        $values['activity_type_id:name'] = NULL;
      }
      $values['source_record_id'] = $record['source_record_id'] ?? NULL;
    }
    return $values;
  }

  /**
   * Get the path to view the record which an activity logs (e.g. the contribution, for a "Contribution" activity).
   *
   * @return string|null
   *   NULL if the record no longer exists or its component is disabled.
   */
  private static function getSourceRecordViewPath(string $entityName, $sourceRecordId): ?string {
    if (!$sourceRecordId || !CoreUtil::entityExists($entityName)) {
      return NULL;
    }
    $sourceRecord = civicrm_api4($entityName, 'get', [
      'checkPermissions' => FALSE,
      'select' => ['id', 'contact_id'],
      'where' => [['id', '=', $sourceRecordId]],
    ])->first();
    if (!$sourceRecord) {
      return NULL;
    }
    $viewLink = civicrm_api4($entityName, 'getLinks', [
      'checkPermissions' => FALSE,
      'values' => $sourceRecord,
      'where' => [['ui_action', '=', 'view']],
    ])->first();
    return $viewLink['path'] ?? NULL;
  }

  /**
   * Is the record which an activity logs still there?
   */
  private static function sourceRecordExists(string $entityName, $sourceRecordId): bool {
    if (!$sourceRecordId || !CoreUtil::entityExists($entityName)) {
      return FALSE;
    }
    $tableName = CoreUtil::getTableName($entityName);
    return (bool) \CRM_Core_DAO::singleValueQuery("SELECT 1 FROM `$tableName` WHERE id = %1", [
      1 => [$sourceRecordId, 'Integer'],
    ]);
  }

  private static function getActivityTypeAddLinks($contactId, $checkPermissions): array {
    $addLinks = [];
    $activityTypeQuery = OptionValue::get(FALSE)
      ->addSelect('name', 'label', 'icon', 'value', 'filter', 'component_id')
      ->addWhere('option_group_id:name', '=', 'activity_type')
      ->addWhere('is_active', '=', TRUE)
      ->addOrderBy('weight');

    // TODO: Code block was moved from CRM_Activity_Form_ActivityLinks and could use further cleanup
    $urlParams = "action=add&reset=1&cid={$contactId}&selectedChild=activity&atype=";
    foreach ($activityTypeQuery->execute() as $act) {
      $url = 'civicrm/activity/add';
      if ($act['name'] === 'Email') {
        if (!\CRM_Utils_Mail::validOutBoundMail()) {
          continue;
        }
        [, $email, $doNotEmail, , $isDeceased] = \CRM_Contact_BAO_Contact::getContactDetails($contactId);
        if (!$doNotEmail && $email && !$isDeceased) {
          $url = 'civicrm/activity/email/add';
          $act['label'] = ts('Send an Email');
        }
        else {
          continue;
        }
      }
      elseif ($act['name'] === 'SMS') {
        if (!\CRM_SMS_BAO_SmsProvider::activeProviderCount() ||
          ($checkPermissions && !\CRM_Core_Permission::check('send SMS'))
        ) {
          continue;
        }
        // Check for existence of a mobile phone and ! do not SMS privacy setting
        try {
          $phone = civicrm_api3('Phone', 'getsingle', [
            'contact_id' => $contactId,
            'phone_type_id' => \CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Phone', 'phone_type_id', 'Mobile'),
            'return' => ['phone', 'contact_id'],
            'options' => ['limit' => 1, 'sort' => "is_primary DESC"],
            'api.Contact.getsingle' => [
              'id' => '$value.contact_id',
              'return' => 'do_not_sms',
            ],
          ]);
        }
        catch (\CRM_Core_Exception $e) {
          continue;
        }
        if (!$phone['api.Contact.getsingle']['do_not_sms'] && $phone['phone']) {
          $url = 'civicrm/activity/sms/add';
        }
        else {
          continue;
        }
      }
      elseif ($act['name'] == 'Print PDF Letter') {
        $url = 'civicrm/activity/pdf/add';
      }
      elseif (!empty($act['filter']) || (!empty($act['component_id']) && $act['component_id'] != \CRM_Core_Component::getComponentID('CiviEvent'))) {
        continue;
      }

      $act['icon'] = $act['icon'] ?? 'fa-plus-square-o';
      $act['path'] = "$url?$urlParams{$act['value']}";
      $act['text'] = $act['label'];
      $addLinks[] = $act;
    }

    return $addLinks;
  }

}
