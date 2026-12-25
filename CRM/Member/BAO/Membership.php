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

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Contribution;
use Civi\Api4\LineItem;
use Civi\Api4\Membership;
use Civi\Api4\MembershipType;
use Civi\Api4\PriceFieldValue;
use Civi\Core\Attribute\CiviEventListener;

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_Member_BAO_Membership extends CRM_Member_DAO_Membership {

  /**
   * Static field for all the membership information that we can potentially import.
   *
   * @var array
   */
  public static $_importableFields = NULL;

  public static $_renewalActType = NULL;

  public static $_signupActType = NULL;

  /**
   * Save a membership.
   *
   * @deprecated since 6.23 will be removed around 6.35. Use writeRecord() or APIv4 Membership.save.
   *
   * @param array $params
   *
   * @return CRM_Member_BAO_Membership
   * @throws \CRM_Core_Exception
   */
  public static function add(&$params) {
    CRM_Core_Error::deprecatedFunctionWarning('writeRecord');
    // Saves this membership alone: dates, line items and inherited memberships stay the caller's job.
    return self::writeRecord(['skipStatusCal' => TRUE, 'skipLineItem' => TRUE, 'skipRelatedMemberships' => TRUE, 'skipRecentView' => TRUE] + self::useFieldNames($params));
  }

  /**
   * Fetch the object and store the values in the values array.
   *
   * @param array $params
   *   Input parameters to find object.
   * @param array $values
   *   Output values of the object.
   * @param bool $active
   *   Return only memberships with an 'is_current_member' status.
   *
   * @return CRM_Member_BAO_Membership[]|null
   */
  public static function getValues($params, &$values, $active = FALSE) {
    if (empty($params)) {
      return NULL;
    }
    $membership = new CRM_Member_BAO_Membership();

    $membership->copyValues($params);
    $membership->find();
    $memberships = [];
    while ($membership->fetch()) {
      if ($active &&
        (!CRM_Core_DAO::getFieldValue('CRM_Member_DAO_MembershipStatus',
          $membership->status_id,
          'is_current_member'
        ))
      ) {
        continue;
      }

      CRM_Core_DAO::storeValues($membership, $values[$membership->id]);
      $memberships[$membership->id] = $membership;
    }

    return $memberships;
  }

  /**
   * Whether an update changes a date or the type the membership status follows from.
   *
   * @param array $params
   * @param array $stored
   *   The membership's stored type and dates.
   *
   * @return bool
   */
  private static function changesStatusBasis(array $params, array $stored): bool {
    if (!empty($params['membership_type_id']) && (int) $params['membership_type_id'] !== (int) $stored['membership_type_id']) {
      return TRUE;
    }
    foreach (['start_date', 'end_date', 'join_date'] as $dateField) {
      if (!array_key_exists($dateField, $params)) {
        continue;
      }
      $value = $params[$dateField];
      $given = empty($value) ? NULL : date('Ymd', CRM_Utils_Time::strtotime($value));
      $current = empty($stored[$dateField]) ? NULL : date('Ymd', CRM_Utils_Time::strtotime($stored[$dateField]));
      if ($given !== $current) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Save a membership.
   *
   * @deprecated since 6.23 will be removed around 6.35. Use writeRecord() or APIv4 Membership.save.
   *
   * @param array $params
   *
   * @return CRM_Member_BAO_Membership
   * @throws \CRM_Core_Exception
   */
  public static function create($params) {
    CRM_Core_Error::deprecatedFunctionWarning('writeRecord');
    return self::writeRecord(self::useFieldNames($params));
  }

  /**
   * Rename keys given as unique field names, which copyValues() accepted, to field names.
   *
   * @internal
   *
   * @param array $params
   *
   * @return array
   */
  public static function useFieldNames(array $params): array {
    foreach (self::fields() as $uniqueName => $field) {
      if ($uniqueName !== $field['name'] && array_key_exists($uniqueName, $params) && !array_key_exists($field['name'], $params)) {
        $params[$field['name']] = $params[$uniqueName];
      }
    }
    return $params;
  }

  /**
   * Prior status and type of memberships being edited: a stack per id, as a
   * hook may save the same membership again while it is being saved.
   *
   * @var array
   */
  private static $priorValues = [];

  /**
   * Fill in dates, status and max_related before a membership is saved.
   *
   * @param \Civi\Core\Event\PreEvent $event
   *
   * @throws \CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_pre::{self}')]
  public static function self_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event): void {
    if (!in_array($event->action, ['create', 'edit'], TRUE)) {
      return;
    }
    $params = &$event->params;
    // Status calculation is skipped with 'skipStatusCal', e.g. pay later
    // memberships and the status cron (CRM-3984).
    if (empty($params['skipStatusCal'])) {
      self::calculateDatesAndStatus($params);
    }

    // Data cleanup only: the number of related memberships is checked in
    // createRelatedMemberships() and CRM_Contact_BAO_Relationship::relatedMemberships().
    if (!empty($params['owner_membership_id'])) {
      unset($params['max_related']);
    }
    elseif (!array_key_exists('max_related', $params) && !empty($params['membership_type_id'])) {
      $membershipType = CRM_Member_BAO_MembershipType::getMembershipType($params['membership_type_id']);
      if (isset($membershipType['relationship_type_id'])) {
        $params['max_related'] = $membershipType['max_related'] ?? NULL;
      }
    }

    if (array_key_exists('is_override', $params) && !$params['is_override']) {
      $params['is_override'] = '';
    }
  }

  /**
   * Remember the status and type of a membership being edited, after other pre hooks have run.
   *
   * @param \Civi\Core\Event\PreEvent $event
   */
  #[CiviEventListener(event: 'hook_civicrm_pre', priority: -200)]
  public static function _on_hook_civicrm_pre(\Civi\Core\Event\PreEvent $event): void {
    $params = $event->params;
    if ($event->entity === 'Membership' && $event->action === 'edit' && !empty($params['id'])) {
      $prior = new CRM_Member_DAO_Membership();
      $prior->id = $params['id'];
      if ($prior->find(TRUE)) {
        self::$priorValues[$params['id']][] = [
          'status_id' => $prior->status_id,
          'membership_type_id' => $prior->membership_type_id,
        ];
      }
    }
  }

  /**
   * Calculate missing dates and the status of a membership being saved.
   *
   * @param array $params
   *
   * @throws \CRM_Core_Exception
   */
  private static function calculateDatesAndStatus(array &$params): void {
    $isLifeTime = FALSE;
    if (!empty($params['membership_type_id'])) {
      $isLifeTime = CRM_Member_BAO_MembershipType::getMembershipType($params['membership_type_id'])['duration_unit'] === 'lifetime';
    }
    $fieldsToLoad = [];
    foreach (['start_date', 'end_date', 'join_date'] as $dateField) {
      if (!empty($params[$dateField]) && !str_starts_with($params[$dateField], date('Ymd', CRM_Utils_Time::strtotime(trim($params[$dateField]))))) {
        $params[$dateField] = date('Ymd', CRM_Utils_Time::strtotime(trim($params[$dateField])));
      }
      // On edit an absent date keeps its stored value; an empty one clears it.
      if (!empty($params['id']) && !array_key_exists($dateField, $params) && !($isLifeTime && $dateField === 'end_date')) {
        $fieldsToLoad[] = $dateField;
      }
    }
    // Giving respect to is_override during import, CRM-4012.
    $isOverride = !empty($params['is_override']);
    $recalculateStatus = empty($params['id']) || array_key_exists('is_override', $params);
    if (!empty($params['id']) && (!$recalculateStatus || $fieldsToLoad)) {
      $stored = Membership::get(FALSE)
        ->addSelect('is_override', 'membership_type_id', 'start_date', 'end_date', 'join_date')
        ->addWhere('id', '=', $params['id'])
        ->execute()->single();
      if (!$recalculateStatus) {
        $isOverride = (bool) $stored['is_override'];
        $recalculateStatus = self::changesStatusBasis($params, $stored);
      }
      foreach ($fieldsToLoad as $fieldToLoad) {
        $params[$fieldToLoad] = $stored[$fieldToLoad] ?? '';
      }
    }
    $calcDates = [];
    if (empty($params['id'])
      && (empty($params['start_date']) || empty($params['join_date']) || (empty($params['end_date']) && !$isLifeTime))) {
      $calcDates = CRM_Member_BAO_MembershipType::getDatesForMembershipType(
        $params['membership_type_id'],
        $params['join_date'] ?? NULL,
        $params['start_date'] ?? NULL,
        $params['end_date'] ?? NULL,
        $params['num_terms'] ?? 1
      );
    }
    foreach (['start_date', 'end_date', 'join_date'] as $dateField) {
      if (empty($params[$dateField])) {
        $params[$dateField] = $calcDates[$dateField] ?? '';
      }
    }

    // Statuses with is_admin are excluded during import (CRM-3570) and
    // whenever is_override is not set (CRM-3724).
    $excludeIsAdmin = !empty($params['exclude_is_admin']) || !$isOverride;

    if (empty($params['status_id']) && !$isOverride && $recalculateStatus) {
      $calcStatus = CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate($params['start_date'], $params['end_date'], $params['join_date'],
        'now', $excludeIsAdmin, $params['membership_type_id'] ?? NULL, $params
      );
      if (empty($calcStatus)) {
        throw new CRM_Core_Exception(ts("The membership cannot be saved because the status cannot be calculated for start_date: %1, end_date: %2, join_date: %3. Current time is: %4.", [1 => $params['start_date'], 2 => $params['end_date'], 3 => $params['join_date'], 4 => CRM_Utils_Time::date('Y-m-d H:i:s')]));
      }
      $params['status_id'] = $calcStatus['id'];
    }
  }

  /**
   * Log and record activities after a membership is saved.
   *
   * @param \Civi\Core\Event\PostEvent $event
   *
   * @throws \CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_post::{self}')]
  public static function self_hook_civicrm_post(\Civi\Core\Event\PostEvent $event): void {
    if (!in_array($event->action, ['create', 'edit'], TRUE)) {
      return;
    }
    /** @var CRM_Member_BAO_Membership $membership */
    $membership = $event->object;
    $params = $event->params;
    // An entry left by a save that failed after the pre hook must not reach a new record.
    $prior = $event->action === 'edit' && !empty(self::$priorValues[$membership->id]) ? array_pop(self::$priorValues[$membership->id]) : NULL;

    if (empty($membership->contact_id) || empty($membership->status_id)) {
      // Later listeners expect all fields, also after a partial update, CRM-7784.
      $stored = new CRM_Member_DAO_Membership();
      $stored->id = $membership->id;
      $stored->find(TRUE);
      foreach (array_keys(self::getSupportedFields()) as $field) {
        $membership->$field = $stored->$field;
      }
    }

    // The log start date is set during renewal.
    $logStartDate = CRM_Utils_Date::isoToMysql(($params['log_start_date'] ?? NULL) ?: $membership->start_date);
    $membershipTypeID = (int) self::getStatusANDTypeValues($membership->id)[$membership->id]['membership_type_id'];
    $membershipLog = self::createMembershipLog($membership, $logStartDate, $membershipTypeID, $params['modified_id'] ?? NULL);

    // Smart groups might depend on memberships.
    CRM_Contact_BAO_GroupContactCache::opportunisticCacheFlush();

    self::recordActivities($membership, $params, $event->action === 'create', $prior, $membershipLog['modified_id']);
  }

  /**
   * Add the line item, related memberships and recent item after other post
   * hooks, and after the membership's own post-commit callback is queued.
   *
   * @param \Civi\Core\Event\PostEvent $event
   *
   * @throws \CRM_Core_Exception
   */
  #[CiviEventListener(event: 'hook_civicrm_post', priority: -2000)]
  public static function _on_hook_civicrm_post(\Civi\Core\Event\PostEvent $event): void {
    if ($event->entity !== 'Membership' || !in_array($event->action, ['create', 'edit'], TRUE)) {
      return;
    }
    $membership = $event->object;
    $params = $event->params;
    // Past relationships keep (and expire) inherited memberships on edit, see checkMembershipRelationship().
    $params['action'] ??= $event->action === 'edit' ? CRM_Core_Action::UPDATE : CRM_Core_Action::ADD;
    // APIv4 (which passes 'version' 4, see MembershipSaveTrait) expects callers
    // to handle line items themselves, e.g. through the Order API.
    if (($params['version'] ?? 0) !== 4 && CRM_Core_Component::isEnabled('CiviContribute')) {
      self::addDefaultLineItem($membership, $params);
    }

    if (empty($params['skipRelatedMemberships'])) {
      self::createRelatedMemberships($params, $membership);
    }

    if (empty($params['skipRecentView'])) {
      self::addToRecentItems($membership);
    }
  }

  /**
   * Record the signup, status change, type change and renewal activities.
   *
   * @param CRM_Member_BAO_Membership $membership
   * @param array $params
   * @param bool $isNew
   * @param array|null $prior
   *   Status and type before an edit.
   * @param int|null $modifiedID
   *
   * @throws \CRM_Core_Exception
   */
  private static function recordActivities($membership, array $params, bool $isNew, ?array $prior, $modifiedID): void {
    $allStatus = self::buildOptions('status_id', 'get');
    $activityStatus = $params['membership_activity_status'] ?? 'Completed';
    if (in_array($allStatus[$membership->status_id], ['Pending', 'Grace'])) {
      $activityStatus = 'Scheduled';
    }
    $activityParams = ['status_id' => CRM_Core_PseudoConstant::getKey('CRM_Activity_BAO_Activity', 'activity_status_id', $activityStatus)];

    $targetContactID = $membership->contact_id;
    if (!empty($params['is_for_organization'])) {
      // @todo - deprecate is_for_organization, require modified_id
      $targetContactID = $params['modified_id'] ?? NULL;
    }

    if ($isNew) {
      CRM_Activity_BAO_Activity::addActivity($membership, 'Membership Signup', $targetContactID, $activityParams);
      return;
    }
    if ($prior && $membership->status_id != $prior['status_id']) {
      self::createChangeMembershipStatusActivity($membership, $allStatus[$prior['status_id']], $allStatus[$membership->status_id], $modifiedID);
    }
    if ($prior && isset($membership->membership_type_id) && $membership->membership_type_id != $prior['membership_type_id']) {
      $membershipTypes = self::buildOptions('membership_type_id', 'get');
      CRM_Activity_BAO_Activity::addActivity($membership,
        'Change Membership Type',
        NULL,
        [
          'subject' => "Type changed from {$membershipTypes[$prior['membership_type_id']]} to {$membershipTypes[$membership->membership_type_id]}",
          'source_contact_id' => $modifiedID,
          'priority_id' => 'Normal',
        ]
      );
      // Keep the recurring template in sync with a manual type change.
      self::syncRecurringTemplateMembershipType((int) $membership->id, (int) $membership->membership_type_id, $params);
    }

    foreach (['Membership Signup', 'Membership Renewal'] as $activityType) {
      $activityParams['id'] = \Civi\Api4\Activity::get(FALSE)
        ->addSelect('id')
        ->addWhere('source_record_id', '=', $membership->id)
        ->addWhere('activity_type_id:name', '=', $activityType)
        ->addWhere('status_id:name', '=', 'Scheduled')
        ->execute()
        ->first()['id'] ?? NULL;
      // Complete a scheduled signup or renewal activity once a pending
      // membership is paid, or schedule a renewal that is paid later.
      if (!empty($params['membership_activity_status']) && (!empty($activityParams['id']) || $activityType === 'Membership Renewal')) {
        CRM_Activity_BAO_Activity::addActivity($membership, $activityType, $targetContactID, $activityParams);
        break;
      }
    }
  }

  /**
   * Add the default line item for a membership saved without one.
   *
   * Use APIv4 and the Order API instead; this serves APIv3 and direct BAO callers.
   *
   * @param CRM_Member_BAO_Membership $membership
   * @param array $params
   *
   * @throws \CRM_Core_Exception
   */
  private static function addDefaultLineItem($membership, array $params): void {
    $hasContributionLineItem = LineItem::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->addWhere('entity_id', '=', $membership->id)
      ->addWhere('contribution_id', 'IS NOT NULL')
      ->execute()->count();
    if ($hasContributionLineItem) {
      return;
    }
    if (empty($params['line_item']) && !empty($params['membership_type_id']) && empty($params['skipLineItem'])) {
      $lineItem = self::getDefaultLineItem((int) $params['membership_type_id'], (int) $membership->id);
      if ($lineItem) {
        LineItem::save(FALSE)->addRecord($lineItem)->execute();
      }
    }
    if (!empty($params['total_amount'])) {
      CRM_Core_Error::deprecatedWarning('total_amount is not respected when auto-creating a default line item for a membership with no price set - pass line_item instead');
    }
    if (!empty($params['contribution_status_id'])) {
      CRM_Core_Error::deprecatedWarning('creating a contribution via membership BAO is no longer possible');
    }
    if (!empty($params['contribution'])) {
      CRM_Core_Error::deprecatedWarning('passing contribution into Membership Create is non-functional and deprecated - use the Order api to get the line items right.');
    }
    if (!empty($params['lineItems'])) {
      CRM_Core_Error::deprecatedWarning('do not pass in lineItems');
    }
    if (!empty($params['line_item']) && empty($params['contribution_id'])) {
      CRM_Core_Error::deprecatedWarning('passing line_item into Membership Create is non-functional and deprecated - use the Order api to get the line items right.');
    }
  }

  /**
   * Get the single line item for a new membership created with no price
   * set or line items supplied (ie. not via the Order api).
   *
   * Built from the membership type's own entry in the
   * 'default_membership_type_amount' price set - see
   * CRM_Price_BAO_PriceSet::getDefaultPriceSet().
   *
   * @param int $membershipTypeID
   * @param int $membershipID
   *
   * @return array|null
   * @throws \CRM_Core_Exception
   */
  private static function getDefaultLineItem(int $membershipTypeID, int $membershipID): ?array {
    $priceFieldValue = PriceFieldValue::get(FALSE)
      ->addSelect('id', 'price_field_id', 'label', 'financial_type_id', 'amount')
      ->addWhere('membership_type_id', '=', $membershipTypeID)
      ->addWhere('price_field_id.price_set_id.name', '=', 'default_membership_type_amount')
      ->execute()->first();
    if (!$priceFieldValue) {
      return NULL;
    }
    $totalAmount = (float) $priceFieldValue['amount'];
    $financialTypeID = $priceFieldValue['financial_type_id'];
    $taxRate = CRM_Core_PseudoConstant::getTaxRates()[$financialTypeID] ?? 0;
    $taxAmount = ($taxRate / 100) * $totalAmount / (1 + ($taxRate / 100));
    return [
      'price_field_id' => $priceFieldValue['price_field_id'],
      'price_field_value_id' => $priceFieldValue['id'],
      'label' => $priceFieldValue['label'],
      'qty' => 1,
      'unit_price' => $totalAmount - $taxAmount,
      'line_total' => $totalAmount - $taxAmount,
      'financial_type_id' => $financialTypeID,
      'membership_type_id' => $membershipTypeID,
      'tax_amount' => $taxAmount,
      'entity_id' => $membershipID,
      'entity_table' => 'civicrm_membership',
    ];
  }

  /**
   * @param \CRM_Member_DAO_Membership $membership
   */
  private static function addToRecentItems($membership) {
    $url = CRM_Utils_System::url('civicrm/contact/view/membership',
      "action=view&reset=1&id={$membership->id}&cid={$membership->contact_id}&context=home"
    );
    if (empty($membership->membership_type_id)) {
      // ie in an update situation.
      $membership->find(TRUE);
    }
    $title = CRM_Contact_BAO_Contact::displayName($membership->contact_id) . ' - ' . ts('Membership Type:')
      . ' ' . CRM_Core_PseudoConstant::getLabel('CRM_Member_BAO_Membership', 'membership_type_id', $membership->membership_type_id);

    $recentOther = [];
    if (CRM_Core_Permission::checkActionPermission('CiviMember', CRM_Core_Action::UPDATE)) {
      $recentOther['editUrl'] = CRM_Utils_System::url('civicrm/contact/view/membership',
        "action=update&reset=1&id={$membership->id}&cid={$membership->contact_id}&context=home"
      );
    }
    if (CRM_Core_Permission::checkActionPermission('CiviMember', CRM_Core_Action::DELETE)) {
      $recentOther['deleteUrl'] = CRM_Utils_System::url('civicrm/contact/view/membership',
        "action=delete&reset=1&id={$membership->id}&cid={$membership->contact_id}&context=home"
      );
    }

    // add the recently created Membership
    CRM_Utils_Recent::add($title,
      $url,
      $membership->id,
      'Membership',
      $membership->contact_id,
      NULL,
      $recentOther
    );
  }

  /**
   * Check the membership extended through relationship.
   *
   * @param int $membershipTypeID
   *   Membership type id.
   * @param int $contactId
   *   Contact id.
   *
   * @param int $action
   *
   * @return array
   *   array of contact_id of all related contacts.
   *
   * @throws \CRM_Core_Exception
   */
  public static function checkMembershipRelationship($membershipTypeID, $contactId, $action = CRM_Core_Action::ADD) {
    return array_column(self::getQualifyingRelationships($membershipTypeID, $contactId, $action), 'status', 'contact_id');
  }

  /**
   * Contacts related through a relationship type of the membership type.
   *
   * @return array
   *   Keyed by contact ID: contact_id, status (CURRENT or PAST) and, for PAST,
   *   the latest end_date of the qualifying relationships. Sorted by contact ID.
   */
  private static function getQualifyingRelationships(int $membershipTypeID, int $contactId, ?int $action): array {
    $contacts = [];

    $membershipType = CRM_Member_BAO_MembershipType::getMembershipType($membershipTypeID);

    $relationships = [];
    if (isset($membershipType['relationship_type_id'])) {
      $relationships = CRM_Contact_BAO_Relationship::getRelationship($contactId,
        CRM_Contact_BAO_Relationship::CURRENT
      );
      if ($action & CRM_Core_Action::UPDATE) {
        $pastRelationships = CRM_Contact_BAO_Relationship::getRelationship($contactId,
          CRM_Contact_BAO_Relationship::PAST
        );
        $relationships = array_merge($relationships, $pastRelationships);
      }
    }

    if (!empty($relationships)) {
      // check for each contact relationships
      foreach ($relationships as $values) {
        //get details of the relationship type
        $relType = ['id' => $values['civicrm_relationship_type_id']];
        $relValues = [];
        CRM_Contact_BAO_RelationshipType::retrieve($relType, $relValues);
        // Check if contact's relationship type exists in membership type
        $relTypeDirs = [];
        $bidirectional = FALSE;
        foreach ($membershipType['relationship_type_id'] as $key => $value) {
          $relTypeDirs[] = $value . '_' . $membershipType['relationship_direction'][$key];
          if (in_array($value, $relType) &&
            $relValues['name_a_b'] == $relValues['name_b_a']
          ) {
            $bidirectional = TRUE;
            break;
          }
        }
        $relTypeDir = $values['civicrm_relationship_type_id'] . '_' . $values['rtype'];
        if ($bidirectional || in_array($relTypeDir, $relTypeDirs)) {
          // Current relationships come first: a past one with the same contact must not replace it.
          $contacts[$values['cid']] ??= ['contact_id' => $values['cid'], 'status' => $values['status'], 'end_date' => NULL];
          if ($contacts[$values['cid']]['status'] == CRM_Contact_BAO_Relationship::PAST) {
            $contacts[$values['cid']]['end_date'] = max($contacts[$values['cid']]['end_date'], $values['end_date']);
          }
        }
      }
    }

    // Sort by contact_id ascending
    ksort($contacts);
    return $contacts;
  }

  /**
   * Retrieve DB object based on input parameters.
   *
   * It also stores all the retrieved values in the default array.
   *
   * @param array $params
   *   (reference ) an assoc array of name/value pairs.
   * @param array $defaults
   *   (reference ) an assoc array to hold the name / value pairs.
   *                        in a hierarchical manner
   *
   * @return CRM_Member_BAO_Membership
   */
  public static function retrieve(&$params, &$defaults) {
    $membership = new CRM_Member_DAO_Membership();

    $membership->copyValues($params);

    if ($membership->find(TRUE)) {
      CRM_Core_DAO::storeValues($membership, $defaults);

      //get the membership status and type values.
      $statusANDType = self::getStatusANDTypeValues($membership->id);
      foreach (['status', 'membership_type'] as $fld) {
        $defaults[$fld] = $statusANDType[$membership->id][$fld] ?? NULL;
      }
      if (!empty($statusANDType[$membership->id]['is_current_member'])) {
        $defaults['active'] = TRUE;
      }

      return $membership;
    }

    return NULL;
  }

  /**
   * Get membership status and membership type values.
   *
   * @param int $membershipId
   *   Membership id of values to return.
   *
   * @return array
   *   Array of key value pairs
   */
  public static function getStatusANDTypeValues($membershipId) {
    $values = [];
    if (!$membershipId) {
      return $values;
    }
    $sql = '
    SELECT  membership.id as id,
            status.id as status_id,
            status.label as status,
            status.is_current_member as is_current_member,
            type.id as membership_type_id,
            type.name as membership_type,
            type.relationship_type_id as relationship_type_id
      FROM  civicrm_membership membership
INNER JOIN  civicrm_membership_status status ON ( status.id = membership.status_id )
INNER JOIN  civicrm_membership_type type ON ( type.id = membership.membership_type_id )
     WHERE  membership.id = %1';
    $dao = CRM_Core_DAO::executeQuery($sql, [1 => [$membershipId, 'Positive']]);
    $properties = [
      'status',
      'status_id',
      'membership_type',
      'membership_type_id',
      'is_current_member',
      'relationship_type_id',
    ];
    while ($dao->fetch()) {
      foreach ($properties as $property) {
        $values[$dao->id][$property] = $dao->$property;
      }
    }

    return $values;
  }

  /**
   * Delete membership.
   *
   * Wrapper for most delete calls. Use this unless you JUST want to delete related memberships w/o deleting the parent.
   *
   * @param int $membershipId
   *   Membership id that needs to be deleted.
   * @param bool $preserveContrib
   *
   * @return int
   *   Id of deleted Membership on success, false otherwise.
   */
  public static function del($membershipId, $preserveContrib = FALSE) {
    //delete related first and then delete parent.
    self::deleteRelatedMemberships($membershipId);
    return self::deleteMembership($membershipId, $preserveContrib);
  }

  /**
   * Delete membership.
   *
   * @param int $membershipId
   *   Membership id that needs to be deleted.
   * @param bool $preserveContrib
   *
   * @return int
   *   Id of deleted Membership on success, false otherwise.
   */
  public static function deleteMembership($membershipId, $preserveContrib = FALSE) {
    // CRM-12147, retrieve membership data before we delete it for hooks
    $params = ['id' => $membershipId];
    $memValues = [];
    $memberships = self::getValues($params, $memValues);

    $membership = $memberships[$membershipId];

    CRM_Utils_Hook::pre('delete', 'Membership', $membershipId, $memValues);

    $transaction = new CRM_Core_Transaction();

    //delete activity record
    $activityTypes = CRM_Core_PseudoConstant::activityType(TRUE, FALSE, FALSE, 'name');

    $params = [];
    $deleteActivity = FALSE;
    $membershipActivities = [
      'Membership Signup',
      'Membership Renewal',
      'Change Membership Status',
      'Change Membership Type',
      'Membership Renewal Reminder',
    ];
    foreach ($membershipActivities as $membershipActivity) {
      $activityId = array_search($membershipActivity, $activityTypes);
      if ($activityId) {
        $params['activity_type_id'][] = $activityId;
        $deleteActivity = TRUE;
      }
    }
    if ($deleteActivity) {
      $params['source_record_id'] = $membershipId;
      CRM_Activity_BAO_Activity::deleteActivity($params);
    }
    CRM_Member_BAO_MembershipPayment::deleteMembershipPayment($membershipId, $preserveContrib);
    CRM_Price_BAO_LineItem::deleteLineItems($membershipId, 'civicrm_membership');

    $results = $membership->delete();
    $transaction->commit();

    CRM_Utils_Hook::post('delete', 'Membership', $membership->id, $membership);

    return $results;
  }

  /**
   * Calculate join/start/end dates for a membership from num_terms.
   *
   * This replicates the date-calculation civicrm_api3_membership_create()
   * has always done itself before calling this BAO (see the 'Fixme: This
   * code belongs in the BAO' comments there, which this is finally
   * addressing) - centralised here so other callers building membership
   * params directly don't have to duplicate the same logic.
   *
   * Note this is deliberately separate from the date-filling this class's
   * own create() already does for brand-new memberships with no dates
   * supplied at all (see the empty($params['id']) block in create()) - that
   * covers a different case (no dates given) than this does (num_terms
   * given, to extend/renew regardless of whether dates were given).
   *
   * 'num_terms' itself is really an apiv3 pseudo-param - it isn't a real
   * civicrm_membership column, it only exists to trigger this calculation.
   * Worth reconsidering whether it should exist as a param at all, versus
   * this function (or its callers) just always being explicit about which
   * calculation they want.
   *
   * Intended to be merged onto existing params via array union, so any
   * date already explicitly set is left untouched:
   *   $params += CRM_Member_BAO_Membership::getCalculatedDates($params);
   *
   * @param array $params
   *   Must include 'membership_type_id'. May include 'id' (an existing
   *   membership - triggers renewal-date calculation instead of
   *   new-membership dates), 'num_terms', 'join_date', 'start_date',
   *   'end_date'.
   *
   * @return array
   *   Zero or more of 'join_date', 'start_date', 'end_date'.
   *
   * @throws \CRM_Core_Exception
   */
  public static function getCalculatedDates(array $params): array {
    if (!empty($params['id']) && empty($params['num_terms'])) {
      return [];
    }
    if (empty($params['id'])) {
      // This is a new membership - calculate the membership dates.
      $calculatedDates = CRM_Member_BAO_MembershipType::getDatesForMembershipType(
        $params['membership_type_id'],
        $params['join_date'] ?? NULL,
        $params['start_date'] ?? NULL,
        $params['end_date'] ?? NULL,
        $params['num_terms'] ?? 1
      );
    }
    else {
      // This is an existing membership - calculate the dates after renewal.
      $calculatedDates = CRM_Member_BAO_MembershipType::getRenewalDatesForMembershipType(
        $params['id'],
        NULL,
        $params['membership_type_id'] ?? NULL,
        $params['num_terms']
      );
    }
    return array_intersect_key($calculatedDates, array_flip(['join_date', 'start_date', 'end_date']));
  }

  /**
   * Delete related memberships.
   *
   * @param int $ownerMembershipId
   * @param int $contactId
   *
   * @return void
   */
  public static function deleteRelatedMemberships($ownerMembershipId, $contactId = NULL) {
    if (!$ownerMembershipId && !$contactId) {
      return;
    }

    $membership = new CRM_Member_DAO_Membership();
    $membership->owner_membership_id = $ownerMembershipId;

    if ($contactId) {
      $membership->contact_id = $contactId;
    }

    $membership->find();
    while ($membership->fetch()) {
      //delete related first and then delete parent.
      self::deleteRelatedMemberships($membership->id);
      self::deleteMembership($membership->id);
    }
  }

  /**
   * Obtain active/inactive memberships from the list of memberships passed to it.
   *
   * @param array $memberships
   *   Membership records.
   * @param string $status
   *   Active or inactive.
   *
   * @return array|null
   *   array of memberships based on status
   */
  public static function activeMembers($memberships, $status = 'active') {
    $actives = [];
    if ($status == 'active') {
      foreach ($memberships as $f => $v) {
        if (!empty($v['active'])) {
          $actives[$f] = $v;
        }
      }
      return $actives;
    }
    elseif ($status == 'inactive') {
      foreach ($memberships as $f => $v) {
        if (empty($v['active'])) {
          $actives[$f] = $v;
        }
      }
      return $actives;
    }
    return NULL;
  }

  /**
   * Return Membership Block info in Contribution Pages.
   *
   * @param int $pageID
   *   Contribution page id.
   *
   * @return array|null
   */
  public static function getMembershipBlock($pageID) {
    $membershipBlock = [];
    $dao = new CRM_Member_DAO_MembershipBlock();
    $dao->entity_table = 'civicrm_contribution_page';

    $dao->entity_id = $pageID;
    $dao->is_active = 1;
    if ($dao->find(TRUE)) {
      CRM_Core_DAO::storeValues($dao, $membershipBlock);
      if (!empty($membershipBlock['membership_types'])) {
        $membershipTypes = CRM_Utils_String::unserialize($membershipBlock['membership_types']);
        if (!is_array($membershipTypes)) {
          return $membershipBlock;
        }
        $memTypes = [];
        foreach ($membershipTypes as $key => $value) {
          $membershipBlock['auto_renew'][$key] = $value;
          $memTypes[$key] = $key;
        }
        $membershipBlock['membership_types'] = implode(',', $memTypes);
      }
    }
    else {
      return NULL;
    }

    return $membershipBlock;
  }

  /**
   * Return a current membership of given contact.
   *
   * NB: if more than one membership meets criteria, a randomly selected one is returned.
   *
   * @param int $contactID
   *   Contact id.
   * @param int $memType
   *   Membership type, null to retrieve all types.
   * @param int $isTest
   * @param int $membershipId
   *   If provided, then determine if it is current.
   * @param bool $onlySameParentOrg
   *   True if only Memberships with same parent org as the $memType wanted, false otherwise.
   *
   * @return array|bool
   * @throws \CRM_Core_Exception
   */
  public static function getContactMembership($contactID, $memType, $isTest, $membershipId = NULL, $onlySameParentOrg = FALSE) {
    // $contactID needs to be set.
    if (!$contactID) {
      return FALSE;
    }

    //check for owner membership id, if it exists update that membership instead: CRM-15992
    if ($membershipId) {
      CRM_Core_Error::deprecatedWarning('passing in membership ID is deprecated');
      $ownerMemberId = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_Membership',
        $membershipId,
        'owner_membership_id', 'id'
      );
      if ($ownerMemberId) {
        $membershipId = $ownerMemberId;
        $contactID = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_Membership',
          $membershipId,
          'contact_id', 'id'
        );
      }
    }

    $dao = new CRM_Member_DAO_Membership();
    if ($membershipId) {
      $dao->id = $membershipId;
    }
    $dao->contact_id = $contactID;
    $dao->membership_type_id = $memType;

    //fetch proper membership record.
    if ($isTest) {
      $dao->is_test = $isTest;
    }
    else {
      $dao->whereAdd('is_test = 0');
    }

    //avoid pending membership as current membership: CRM-3027
    $statusIds = [array_search('Pending', CRM_Member_PseudoConstant::membershipStatus())];
    if (!$membershipId) {
      // CRM-15475
      $statusIds[] = array_search(
        'Cancelled',
        CRM_Member_PseudoConstant::membershipStatus(
          NULL,
          " name = 'Cancelled' ",
          'name',
          FALSE,
          TRUE
        )
      );
    }
    $dao->whereAdd('status_id NOT IN ( ' . implode(',', $statusIds) . ')');

    // order by start date to find most recent membership first, CRM-4545
    $dao->orderBy('start_date DESC');

    // CRM-8141
    if ($onlySameParentOrg && $memType) {
      // require the same parent org as the $memType
      $membershipType = MembershipType::get(FALSE)
        ->addSelect('member_of_contact_id')
        ->addWhere('id', '=', $memType)
        ->execute()
        ->first();
      if (!empty($membershipType)) {
        $membershipTypesSameParentOrg = MembershipType::get(FALSE)
          ->addSelect('id')
          ->addWhere('member_of_contact_id', '=', $membershipType['member_of_contact_id'])
          ->execute()
          ->column('id', 'id');
        $memberTypesSameParentOrgList = implode(',', $membershipTypesSameParentOrg);
        $dao->whereAdd('membership_type_id IN (' . $memberTypesSameParentOrgList . ')');
      }
    }

    if ($dao->find(TRUE)) {
      $membership = [];
      CRM_Core_DAO::storeValues($dao, $membership);
      $membership['is_current_member'] = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_MembershipStatus',
        $membership['status_id'],
        'is_current_member', 'id'
      );
      $ownerMemberId = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_Membership',
        $membership['id'],
        'owner_membership_id', 'id'
      );
      if ($ownerMemberId) {
        $membership['id'] = $membership['membership_id'] = $ownerMemberId;
        $membership['membership_contact_id'] = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_Membership',
          $membership['id'],
          'contact_id', 'id'
        );
      }
      return $membership;
    }

    // CRM-8141
    if ($onlySameParentOrg && $memType) {
      // see if there is a membership that has same parent as $memType but different parent than $membershipID
      unset($dao->id);

      unset($dao->membership_type_id);
      if ($dao->find(TRUE)) {
        $membership = [];
        CRM_Core_DAO::storeValues($dao, $membership);
        $membership['is_current_member'] = CRM_Core_DAO::getFieldValue('CRM_Member_DAO_MembershipStatus',
          $membership['status_id'],
          'is_current_member', 'id'
        );
        return $membership;
      }
    }
    return FALSE;
  }

  /**
   * Get all exportable fields.
   *
   * @return array return array of all exportable fields
   */
  public static function &exportableFields() {
    $expFieldMembership = CRM_Member_DAO_Membership::export();

    $expFieldsMemType = CRM_Member_DAO_MembershipType::export();
    $fields = array_merge($expFieldMembership, $expFieldsMemType);
    $fields = array_merge($fields, $expFieldMembership);
    $membershipStatus = [
      'membership_status' => [
        'title' => ts('Membership Status'),
        'name' => 'membership_status',
        'type' => CRM_Utils_Type::T_STRING,
        'where' => 'civicrm_membership_status.name',
      ],
    ];
    //CRM-6161 fix for customdata export
    $fields = array_merge($fields, $membershipStatus, CRM_Core_BAO_CustomField::getFieldsForImport('Membership'));
    $fields['membership_status_id'] = $membershipStatus['membership_status'];
    return $fields;
  }

  /**
   * Get membership joins/renewals for a specified membership type.
   *
   * Specifically, retrieves a count of memberships whose "Membership
   * Signup" or "Membership Renewal" activity falls in the given date range.
   * Dates match the pattern "yyyy-mm-dd".
   *
   * @param int $membershipTypeId
   *   Membership type id.
   * @param int $startDate
   *   Date on which to start counting.
   * @param int $endDate
   *   Date on which to end counting.
   * @param bool|int $isTest if true, membership is for a test site
   * @param bool|int $isOwner if true, only retrieve membership records for owners //LCD
   *
   * @return int
   *   the number of members of type $membershipTypeId whose
   *   start_date is between $startDate and $endDate
   */
  public static function getMembershipStarts($membershipTypeId, $startDate, $endDate, $isTest = 0, $isOwner = 0) {
    // Ensure that the dates that are passed to the query are in the format of yyyy-mm-dd
    $dates = ['startDate', 'endDate'];
    foreach ($dates as $date) {
      if (strlen($$date) === 8) {
        $$date = date('Y-m-d', CRM_Utils_Time::strtotime($$date));
      }
    }

    $testClause = 'membership.is_test = 1';
    if (!$isTest) {
      $testClause = '( membership.is_test = 0 )';
    }

    if (!self::$_signupActType || !self::$_renewalActType) {
      self::_getActTypes();
    }

    if (!self::$_signupActType || !self::$_renewalActType) {
      return 0;
    }

    $query = "
    SELECT  COUNT(DISTINCT membership.id) as member_count
      FROM  civicrm_membership membership
INNER JOIN civicrm_activity activity ON (activity.source_record_id = membership.id AND activity.activity_type_id in (%1, %2))
INNER JOIN  civicrm_membership_status status ON ( membership.status_id = status.id AND status.is_current_member = 1 )
INNER JOIN  civicrm_contact contact ON ( contact.id = membership.contact_id AND contact.is_deleted = 0 )
     WHERE  membership.membership_type_id = %3
       AND  activity.activity_date_time >= '$startDate' AND activity.activity_date_time <= '$endDate 23:59:59'
       AND  {$testClause}";

    $query .= ($isOwner) ? ' AND owner_membership_id IS NULL' : '';

    $params = [
      1 => [self::$_signupActType, 'Integer'],
      2 => [self::$_renewalActType, 'Integer'],
      3 => [$membershipTypeId, 'Integer'],
    ];

    $memberCount = CRM_Core_DAO::singleValueQuery($query, $params);
    return (int) $memberCount;
  }

  /**
   * Get a count of membership for a specified membership type, optionally for a specified date.
   *
   * The date must have the form yyyy-mm-dd.
   *
   * If $date is omitted, this function counts as a member anyone whose
   * membership status_id indicates they're a current member.
   * If $date is given, this function counts as a member anyone who:
   *  -- Has a start_date before $date and end_date after $date, or
   *  -- Has a start_date before $date and is currently a member, as indicated
   *     by the the membership's status_id.
   * The second condition takes care of records that have no end_date.  These
   * are assumed to be lifetime memberships.
   *
   * @param int $membershipTypeId
   *   Membership type id.
   * @param string $date
   *   The date for which to retrieve the count.
   * @param bool|int $isTest if true, membership is for a test site
   * @param bool|int $isOwner if true, only retrieve membership records for owners //LCD
   *
   * @return int
   *   the number of members of type $membershipTypeId as of $date.
   */
  public static function getMembershipCount($membershipTypeId, $date = NULL, $isTest = 0, $isOwner = 0) {
    if (!CRM_Utils_Rule::date($date)) {
      throw new CRM_Core_Exception(ts('Invalid date "%1" (must have form yyyy-mm-dd).', [1 => $date]));
    }

    $params = [
      1 => [$membershipTypeId, 'Integer'],
      2 => [$isTest, 'Boolean'],
    ];
    $query = "SELECT  count(civicrm_membership.id ) as member_count
FROM   civicrm_membership left join civicrm_membership_status on ( civicrm_membership.status_id = civicrm_membership_status.id  )
WHERE  civicrm_membership.membership_type_id = %1
AND civicrm_membership.contact_id NOT IN (SELECT id FROM civicrm_contact WHERE is_deleted = 1)
AND civicrm_membership.is_test = %2";
    if (!$date) {
      $query .= " AND civicrm_membership_status.is_current_member = 1";
    }
    else {
      $query .= " AND civicrm_membership.start_date <= '$date' AND civicrm_membership_status.is_current_member = 1";
    }
    // LCD
    $query .= ($isOwner) ? ' AND owner_membership_id IS NULL' : '';
    $memberCount = CRM_Core_DAO::singleValueQuery($query, $params);
    return (int) $memberCount;
  }

  /**
   * Function check the status of the membership before adding membership for a contact.
   *
   * @return int
   */
  public static function statusAvailabilty() {
    $membership = new CRM_Member_DAO_MembershipStatus();
    $membership->whereAdd('is_active=1');
    return $membership->count();
  }

  /**
   * Method to fix membership status of stale membership.
   *
   * This method first checks if the membership is stale. If it is,
   * then status will be updated based on existing start and end
   * dates and log will be added for the status change.
   *
   * @param array $currentMembership
   *   Reference to the array.
   *   containing all values of
   *   the current membership
   * @param string|null $changeToday
   *   In case today needs
   *   to be customised, null otherwise
   *
   * @throws \CRM_Core_Exception
   */
  public static function fixMembershipStatusBeforeRenew(&$currentMembership, $changeToday = NULL) {
    $today = 'now';
    if ($changeToday) {
      $today = CRM_Utils_Date::processDate($changeToday, NULL, FALSE, 'Y-m-d');
    }

    $status = CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate(
      $currentMembership['start_date'] ?? NULL,
      $currentMembership['end_date'] ?? NULL,
      $currentMembership['join_date'] ?? NULL,
      $today,
      TRUE,
      $currentMembership['membership_type_id'],
      $currentMembership
    );

    if (empty($status) || empty($status['id'])) {
      throw new CRM_Core_Exception(ts('Oops, it looks like there is no valid membership status corresponding to the membership start and end dates for this membership. Contact the site administrator for assistance.'));
    }

    if ((int) $status['id'] !== (int) $currentMembership['status_id']) {
      $oldStatus = $currentMembership['status_id'];
      $memberDAO = new CRM_Member_DAO_Membership();
      $memberDAO->id = $currentMembership['id'];
      $memberDAO->find(TRUE);

      $memberDAO->status_id = $status['id'];
      $memberDAO->save();
      CRM_Core_DAO::storeValues($memberDAO, $currentMembership);

      $currentMembership['is_current_member'] = CRM_Core_DAO::getFieldValue(
        'CRM_Member_DAO_MembershipStatus',
        $currentMembership['status_id'],
        'is_current_member'
      );
      $format = '%Y%m%d';

      $logParams = [
        'membership_id' => $currentMembership['id'],
        'status_id' => $status['id'],
        'start_date' => CRM_Utils_Date::customFormat(
          $currentMembership['start_date'],
          $format
        ),
        'end_date' => CRM_Utils_Date::customFormat(
          $currentMembership['end_date'],
          $format
        ),
        'modified_date' => date('YmdHis', CRM_Utils_Time::strtotime($today)),
        'membership_type_id' => $currentMembership['membership_type_id'],
        'max_related' => $currentMembership['max_related'] ?? 0,
      ];

      $session = CRM_Core_Session::singleton();
      // If we have an authenticated session, set modified_id to that user's contact_id, else set to membership.contact_id
      if ($session->get('userID')) {
        $logParams['modified_id'] = $session->get('userID');
      }
      else {
        $logParams['modified_id'] = $currentMembership['contact_id'];
      }

      //Create activity for status change.
      $allStatus = CRM_Member_BAO_Membership::buildOptions('status_id', 'get');
      self::createChangeMembershipStatusActivity($memberDAO, $allStatus[$oldStatus], $allStatus[$status['id']], $logParams['modified_id']);

      CRM_Member_BAO_MembershipLog::writeRecord($logParams);
    }
  }

  /**
   * Get the contribution page id from the membership record.
   *
   * @param int $membershipID
   *
   * @return int
   *   contribution page id
   */
  public static function getContributionPageId(int $membershipID) {
    $query = "
SELECT c.contribution_page_id as pageID
  FROM civicrm_line_item line
   INNER JOIN civicrm_contribution c ON c.id = line.contribution_id
    AND entity_table = 'civicrm_membership'
 WHERE c.contribution_page_id IS NOT NULL
   AND line.entity_id = " . CRM_Utils_Type::escape($membershipID, 'Integer')
      . " ORDER BY line.id DESC";

    return CRM_Core_DAO::singleValueQuery($query);
  }

  /**
   * Updated related memberships.
   *
   * @param int $ownerMembershipId
   *   Owner Membership Id.
   * @param array $params
   *   Formatted array of key => value.
   * @deprecated since 6.20 will be removed around 6.26.
   */
  public static function updateRelatedMemberships($ownerMembershipId, $params) {
    CRM_Core_Error::deprecatedFunctionWarning('use the api');
    $membership = new CRM_Member_DAO_Membership();
    $membership->owner_membership_id = $ownerMembershipId;
    $membership->find();

    while ($membership->fetch()) {
      $relatedMembership = new CRM_Member_DAO_Membership();
      $relatedMembership->id = $membership->id;
      $relatedMembership->copyValues($params);
      $relatedMembership->save();
    }

  }

  /**
   * Get list of membership fields for profile.
   *
   * For now we only allow custom membership fields to be in
   * profile
   *
   * @param null $mode
   *   FIXME: This param is ignored
   *
   * @return array
   *   the list of membership fields
   */
  public static function getMembershipFields($mode = NULL) {
    $fields = CRM_Member_DAO_Membership::export();

    unset($fields['membership_contact_id']);
    $fields = array_merge($fields, CRM_Core_BAO_CustomField::getFieldsForImport('Membership'));

    $membershipType = CRM_Member_DAO_MembershipType::export();

    $membershipStatus = CRM_Member_DAO_MembershipStatus::export();

    $fields = array_merge($fields, $membershipType, $membershipStatus);

    return $fields;
  }

  /**
   * Get the sort name of a contact for a particular membership.
   *
   * @param int $id
   *   Id of the membership.
   *
   * @return null|string
   *   sort name of the contact if found
   */
  public static function sortName($id) {
    $id = CRM_Utils_Type::escape($id, 'Integer');

    $query = "
SELECT civicrm_contact.sort_name
FROM   civicrm_membership, civicrm_contact
WHERE  civicrm_membership.contact_id = civicrm_contact.id
  AND  civicrm_membership.id = {$id}
";
    return CRM_Core_DAO::singleValueQuery($query);
  }

  /**
   * Create memberships for related contacts, taking into account the maximum related memberships.
   *
   * @param array $params
   *   Array of key - value pairs.
   * @param CRM_Core_DAO $dao
   *   Membership object.
   *
   * @throws \CRM_Core_Exception
   */
  public static function createRelatedMemberships($params, $dao) {
    unset($params['membership_id']);
    $membership = new CRM_Member_DAO_Membership();
    $membership->id = $dao->id;

    // required since create method doesn't return all the
    // parameters in the returned membership object
    if (!$membership->find(TRUE)) {
      return;
    }
    $deceasedStatusId = array_search('Deceased', CRM_Member_PseudoConstant::membershipStatus());
    // FIXME : While updating/ renewing the
    // membership, if the relationship is PAST then
    // the membership of the related contact must be
    // expired.
    // For that, getting Membership Status for which
    // is_current_member is 0. It works for the
    // generated data as there is only one membership
    // status having is_current_member = 0.
    // But this wont work exactly if there will be
    // more than one status having is_current_member = 0.
    $membershipStatus = new CRM_Member_DAO_MembershipStatus();
    $membershipStatus->is_current_member = 0;
    if ($membershipStatus->find(TRUE)) {
      $expiredStatusId = $membershipStatus->id;
    }
    else {
      $expiredStatusId = array_search('Expired', CRM_Member_PseudoConstant::membershipStatus());
    }

    $relatedContacts = [];
    $allRelatedContacts = self::getQualifyingRelationships($membership->membership_type_id,
      $membership->contact_id,
      $params['action'] ?? NULL
    );

    // CRM-4213, CRM-19735 check for loops, using static variable to record contacts already processed.
    // Remove repeated related contacts, which already inherited membership of this type$relatedContactIds[$membership->contact_id][$membership->membership_type_id] = TRUE;
    foreach ($allRelatedContacts as $cid => $relationship) {
      // relatedContactIDs is always empty now - will remove next roud because of whitespace readability.
      if (empty($relatedContactIds[$cid]) || empty($relatedContactIds[$cid][$membership->membership_type_id])) {
        $relatedContactIds[$cid][$membership->membership_type_id] = TRUE;

        //don't create membership again for owner contact.
        $nestedRelationship = FALSE;
        if ($membership->owner_membership_id) {
          $nestedRelMembership = new CRM_Member_DAO_Membership();
          $nestedRelMembership->id = $membership->owner_membership_id;
          $nestedRelMembership->contact_id = $cid;
          $nestedRelationship = $nestedRelMembership->find(TRUE);
        }
        if (!$nestedRelationship) {
          $relatedContacts[$cid] = $relationship;
        }
      }
    }

    //lets cleanup related membership if any.
    if (empty($relatedContacts)) {
      self::deleteRelatedMemberships($membership->id);
    }
    else {
      // Edit the params array
      unset($params['id']);
      // Reminder should be sent only to the direct membership
      unset($params['reminder_date']);
      // unset the custom value ids
      if (isset($params['custom']) && is_array($params['custom'])) {
        foreach ($params['custom'] as $k => $values) {
          foreach ($values as $i => $value) {
            unset($params['custom'][$k][$i]['id']);
          }
        }
      }
      if (!isset($params['membership_type_id'])) {
        $params['membership_type_id'] = $membership->membership_type_id;
      }

      // max_related should be set in the parent membership
      unset($params['max_related']);
      $isUpdate = (bool) (($params['action'] ?? NULL) & CRM_Core_Action::UPDATE);
      unset($params['action']);
      // Number of inherited memberships available - NULL is interpreted as unlimited, '0' as none
      $numRelatedAvailable = ($membership->max_related == NULL ? PHP_INT_MAX : $membership->max_related);
      // will be used to queue potential memberships to be created.
      $queue = [];

      foreach ($relatedContacts as $contactId => $relationship) {
        //use existing membership record.
        $relMembership = new CRM_Member_DAO_Membership();
        $relMembership->contact_id = $contactId;
        $relMembership->owner_membership_id = $membership->id;

        if ($relMembership->find(TRUE)) {
          $params['id'] = $relMembership->id;
        }
        else {
          unset($params['id']);
        }

        $params['contact_id'] = $contactId;
        $params['owner_membership_id'] = $membership->id;

        // set status_id as it might have been changed for
        // past relationship
        $params['status_id'] = $membership->status_id;

        $isPast = $isUpdate && $relationship['status'] == CRM_Contact_BAO_Relationship::PAST;
        // A relationship that ended before the membership started passed nothing on.
        if ($isPast && empty($params['id']) && $membership->start_date && strtotime($relationship['end_date']) < strtotime($membership->start_date)) {
          continue;
        }
        if ($deceasedStatusId &&
          CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_Contact', $contactId, 'is_deceased')
        ) {
          $params['status_id'] = $deceasedStatusId;
        }
        elseif ($isPast) {
          $params['status_id'] = $expiredStatusId;
        }

        //don't calculate status again in create( );
        $params['skipStatusCal'] = TRUE;

        //CRM-20707 - include start/end date
        $params['start_date'] = $membership->start_date;
        $params['end_date'] = $membership->end_date;

        // we should not create contribution record for related contacts, CRM-3371
        unset($params['contribution_status_id']);

        //CRM-16857: Do not create multiple line-items for inherited membership through priceset.
        unset($params['lineItems']);
        unset($params['line_item']);

        // CRM-20966: Do not create membership_payment record for inherited membership.
        unset($params['relate_contribution_id']);

        if (($params['status_id'] == $deceasedStatusId) || ($params['status_id'] == $expiredStatusId)) {
          // related membership is not active so does not count towards maximum
          if (!self::hasExistingInheritedMembership($params)) {
            Membership::save(FALSE)->addRecord($params)->execute();
          }
        }
        else {
          // related membership already exists, so this is just an update
          if (isset($params['id'])) {
            if ($numRelatedAvailable > 0) {
              Membership::save(FALSE)->addRecord($params)->execute();
              $numRelatedAvailable--;
            }
            else {
              // we have run out of inherited memberships, so delete extras
              self::deleteMembership($params['id']);
            }
            // we need to first check if there will remain inherited memberships, so queue it up
          }
          else {
            $queue[] = $params;
          }
        }
      }
      // now go over the queue and create any available related memberships
      foreach ($queue as $params) {
        if ($numRelatedAvailable <= 0) {
          break;
        }
        if (!self::hasExistingInheritedMembership($params)) {
          Membership::save(FALSE)->addRecord($params)->execute();
        }
        $numRelatedAvailable--;
      }
    }
  }

  /**
   * Build an array of available membership types in the current context.
   *
   * While core does not do anything context specific extensions may filter
   * or alter amounts based on user details.
   *
   * @param CRM_Core_Form $form
   * @param array $membershipTypeID
   * @param bool $activeOnly
   *   Do we only want active ones?
   *   (probably this should default to TRUE but as a newly added parameter we are leaving default b
   *   behaviour unchanged).
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public static function buildMembershipTypeValues($form, $membershipTypeID = [], $activeOnly = FALSE) {
    $membershipTypeIDS = (array) $membershipTypeID;
    $membershipTypeValues = CRM_Member_BAO_MembershipType::getAllMembershipTypes();

    // MembershipTypes are already filtered by domain, filter as appropriate by is_active & a passed in list of ids.
    foreach ($membershipTypeValues as $id => $type) {
      if (($activeOnly && empty($type['is_active']))
        || (!empty($membershipTypeIDS) && !in_array($id, $membershipTypeIDS, FALSE))
      ) {
        unset($membershipTypeValues[$id]);
      }
    }

    CRM_Utils_Hook::membershipTypeValues($form, $membershipTypeValues);
    return $membershipTypeValues;
  }

  /**
   * Get membership record count for a Contact.
   *
   * @param int $contactID
   * @param bool $activeOnly
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  public static function getContactMembershipCount(int $contactID, $activeOnly = FALSE): int {
    try {
      $membershipTypes = MembershipType::get(TRUE)
        ->execute()
        ->column('name', 'id');
      $addWhere = " AND membership_type_id IN (0)";
      if (!empty($membershipTypes)) {
        $addWhere = " AND membership_type_id IN (" . implode(',', array_keys($membershipTypes)) . ")";
      }

      $select = "SELECT COUNT(*) FROM civicrm_membership ";
      $where = "WHERE civicrm_membership.contact_id = {$contactID} AND civicrm_membership.is_test = 0 ";

      // CRM-6627, all status below 3 (active, pending, grace) are considered active
      if ($activeOnly) {
        $select .= " INNER JOIN civicrm_membership_status ON civicrm_membership.status_id = civicrm_membership_status.id ";
        $where .= " and civicrm_membership_status.is_current_member = 1";
      }

      $query = $select . $where . $addWhere;
      return (int) CRM_Core_DAO::singleValueQuery($query);
    }
    catch (UnauthorizedException $e) {
      return 0;
    }
  }

  /**
   * Check whether payment processor supports cancellation of membership subscription.
   *
   * @param int $mid
   *   Membership id.
   *
   * @return bool
   */
  public static function isCancelSubscriptionSupported($mid): bool {
    $cacheKeyString = "$mid";
    $supportsCancel = &Civi::$statics[__CLASS__]['supportsCancel'];
    $supportsCancel ??= [];

    if (!array_key_exists($cacheKeyString, $supportsCancel)) {
      $supportsCancel[$cacheKeyString] = FALSE;
      // Always return false if CiviContribute is disabled
      $isCiviContributeEnabled = CRM_Extension_System::singleton()
        ->getManager()
        ->isEnabled('civi_contribute');
      if ($isCiviContributeEnabled) {
        $membership = Membership::get(FALSE)
          ->addSelect('contribution_recur_id')
          ->addWhere('id', '=', $mid)
          ->addWhere('contribution_recur_id.contribution_status_id:name', '!=', 'Cancelled')
          ->execute()->first();
        if (isset($membership['contribution_recur_id'])) {
          try {
            $paymentObject = CRM_Financial_BAO_PaymentProcessor::getPaymentProcessorForRecurringContribution($membership['contribution_recur_id']);
            $supportsCancel[$cacheKeyString] = $paymentObject->supports('cancelRecurring');
          }
          catch (CRM_Core_Exception $e) {
            // An error could be thrown because the payment processor id on the contribution recur can be NULL.
            // This happens with CiviSepa.
          }
        }
      }
    }
    return $supportsCancel[$cacheKeyString];
  }

  /**
   * Check whether subscription is already cancelled.
   *
   * @param int $membershipID
   *   Membership id.
   *
   * @return bool
   *   contribution status
   *
   * @throws \CRM_Core_Exception
   */
  public static function isSubscriptionCancelled(int $membershipID): bool {
    $isCiviContributeEnabled = CRM_Extension_System::singleton()
      ->getManager()
      ->isEnabled('civi_contribute');
    if ($isCiviContributeEnabled) {
      // Check permissions set to false 'in case' - ideally would check permissions are
      // correct & remove.
      return (bool) Membership::get(FALSE)
        ->addWhere('id', '=', $membershipID)
        ->addWhere('contribution_recur_id.contribution_status_id:name', '=', 'Cancelled')
        ->selectRowCount()->execute()->count();
    }
    return FALSE;
  }

  /**
   * Get membership joins for a specified membership type.
   *
   * Specifically, retrieves a count of still current memberships whose
   * join_date and start_date are within a specified date range.  Dates match
   * the pattern "yyyy-mm-dd".
   *
   * @param int $membershipTypeId
   *   Membership type id.
   * @param int $startDate
   *   Date on which to start counting.
   * @param int $endDate
   *   Date on which to end counting.
   * @param bool|int $isTest if true, membership is for a test site
   *
   * @return int
   *   the number of members of type $membershipTypeId
   *   whose join_date is between $startDate and $endDate and
   *   whose start_date is between $startDate and $endDate
   */
  public static function getMembershipJoins($membershipTypeId, $startDate, $endDate, $isTest = 0) {
    $testClause = 'membership.is_test = 1';
    if (!$isTest) {
      $testClause = '( membership.is_test = 0 )';
    }
    if (!self::$_signupActType) {
      self::_getActTypes();
    }

    if (!self::$_signupActType) {
      return 0;
    }

    $query = "
    SELECT  COUNT(DISTINCT membership.id) as member_count
      FROM  civicrm_membership membership
INNER JOIN civicrm_activity activity ON (activity.source_record_id = membership.id AND activity.activity_type_id = %1)
INNER JOIN  civicrm_membership_status status ON ( membership.status_id = status.id AND status.is_current_member = 1 )
INNER JOIN  civicrm_contact contact ON ( contact.id = membership.contact_id AND contact.is_deleted = 0 )
     WHERE  membership.membership_type_id = %2
       AND  activity.activity_date_time >= '$startDate' AND activity.activity_date_time <= '$endDate 23:59:59'
       AND  {$testClause}";

    $params = [
      1 => [self::$_signupActType, 'Integer'],
      2 => [$membershipTypeId, 'Integer'],
    ];

    $memberCount = CRM_Core_DAO::singleValueQuery($query, $params);

    return (int) $memberCount;
  }

  /**
   * Get membership renewals for a specified membership type.
   *
   * Specifically, retrieves a count of still current memberships
   * whose join_date is before and start_date is within a specified date
   * range.  Dates match the pattern "yyyy-mm-dd".
   *
   * @param int $membershipTypeId
   *   Membership type id.
   * @param int $startDate
   *   Date on which to start counting.
   * @param int $endDate
   *   Date on which to end counting.
   * @param bool|int $isTest if true, membership is for a test site
   *
   * @return int
   *   returns the number of members of type $membershipTypeId
   *   whose join_date is before $startDate and
   *   whose start_date is between $startDate and $endDate
   */
  public static function getMembershipRenewals($membershipTypeId, $startDate, $endDate, $isTest = 0) {
    $testClause = 'membership.is_test = 1';
    if (!$isTest) {
      $testClause = '( membership.is_test = 0 )';
    }
    if (!self::$_renewalActType) {
      self::_getActTypes();
    }

    if (!self::$_renewalActType) {
      return 0;
    }

    $query = "
    SELECT  COUNT(DISTINCT membership.id) as member_count
      FROM  civicrm_membership membership
INNER JOIN civicrm_activity activity ON (activity.source_record_id = membership.id AND activity.activity_type_id = %1)
INNER JOIN  civicrm_membership_status status ON ( membership.status_id = status.id AND status.is_current_member = 1 )
INNER JOIN  civicrm_contact contact ON ( contact.id = membership.contact_id AND contact.is_deleted = 0 )
     WHERE  membership.membership_type_id = %2
       AND  activity.activity_date_time >= '$startDate' AND activity.activity_date_time <= '$endDate 23:59:59'
       AND  {$testClause}";

    $params = [
      1 => [self::$_renewalActType, 'Integer'],
      2 => [$membershipTypeId, 'Integer'],
    ];
    $memberCount = CRM_Core_DAO::singleValueQuery($query, $params);

    return (int) $memberCount;
  }

  /**
   * Get membership dashboard summary counts for many membership types in two queries.
   *
   * Replaces a per-type/per-window loop in CRM_Member_Page_DashBoard (~16 calls per
   * membership type) with one grouped query over the signup/renewal activity join and
   * one over current memberships. Clause differences between the originals (activity-type
   * guard, deleted-contact exclusion) are preserved across the two queries.
   *
   * Result families:
   *   *_new   -> getMembershipJoins (signup activity in window)
   *   *_renew -> getMembershipRenewals (renewal activity in window)
   *   *_total -> getMembershipStarts (either activity)
   *   *_owner -> getMembershipStarts, owner_membership_id IS NULL
   *   current_total / total_total -> getMembershipCount
   *   current_owner / total_owner -> getMembershipCount, owner_membership_id IS NULL
   *
   * @param array $membershipTypeIds
   * @param string $preMonth     Previous month start, Y-m-d.
   * @param string $preMonthEnd  Previous month end, Y-m-d.
   * @param string $monthStart   Reported month start, Y-m-d.
   * @param string $yearStart    Reported year start, Y-m-d.
   * @param string $ymd          End date for month/year/total windows, Y-m-d.
   * @param string $current      "As of" date for current_total/current_owner, Y-m-d.
   * @param bool|int $isTest
   *
   * @return array
   *   [membershipTypeId => [family => int]], zero-filled for every requested type.
   *
   * @throws \CRM_Core_Exception
   */
  public static function getMembershipSummaryStats($membershipTypeIds, $preMonth, $preMonthEnd, $monthStart, $yearStart, $ymd, $current, $isTest = 0) {
    foreach ([$preMonth, $preMonthEnd, $monthStart, $yearStart, $ymd, $current] as $date) {
      if (!CRM_Utils_Rule::date($date)) {
        throw new CRM_Core_Exception(ts('Invalid date "%1" (must have form yyyy-mm-dd).', [1 => $date]));
      }
    }

    $activityFamilies = [
      'premonth_new', 'premonth_renew', 'premonth_total',
      'month_new', 'month_renew', 'month_total',
      'year_new', 'year_renew', 'year_total',
      'premonth_owner', 'month_owner', 'year_owner',
    ];
    $countFamilies = ['current_total', 'total_total', 'current_owner', 'total_owner'];

    // Pre-fill so callers can read every family without isset() guards; a GROUP BY
    // query would otherwise omit types that have no matching rows.
    $stats = [];
    $typeIds = [];
    foreach ($membershipTypeIds as $typeId) {
      $typeId = (int) $typeId;
      $typeIds[] = $typeId;
      $stats[$typeId] = array_fill_keys(array_merge($activityFamilies, $countFamilies), 0);
    }
    if (empty($typeIds)) {
      return $stats;
    }
    $typeIdList = implode(',', $typeIds);
    $isTest = $isTest ? 1 : 0;

    // Resolve activity type IDs once. Tests pre-set the statics to simulate a site
    // where signup/renewal activity types are not configured; the legacy "refresh if
    // either is falsy" check would overwrite that. Both NULL is the production
    // initial state, where _getActTypes() populates both.
    if (self::$_signupActType === NULL && self::$_renewalActType === NULL) {
      self::_getActTypes();
    }
    $signupActType = self::$_signupActType;
    $renewalActType = self::$_renewalActType;
    $hasSignup = !empty($signupActType);
    $hasRenewal = !empty($renewalActType);

    // Query 1: activity-based families. The scan bound on activity_date_time prunes
    // the activity table to the window union before the per-CASE filters run.
    if ($hasSignup || $hasRenewal) {
      $availableActTypes = [];
      if ($hasSignup) {
        $availableActTypes[] = (int) $signupActType;
      }
      if ($hasRenewal) {
        $availableActTypes[] = (int) $renewalActType;
      }
      $actTypeList = implode(',', $availableActTypes);

      $scanStart = min($preMonth, $monthStart, $yearStart);
      $scanEnd = max($preMonthEnd, $ymd) . ' 23:59:59';

      $preWindow = 'activity.activity_date_time >= %1 AND activity.activity_date_time <= %2';
      $monthWindow = 'activity.activity_date_time >= %3 AND activity.activity_date_time <= %4';
      $yearWindow = 'activity.activity_date_time >= %5 AND activity.activity_date_time <= %4';
      $isSignup = 'activity.activity_type_id = %6';
      $isRenewal = 'activity.activity_type_id = %7';
      $isOwner = 'membership.owner_membership_id IS NULL';

      $activityQuery = "
        SELECT membership.membership_type_id AS membership_type_id,
          COUNT(DISTINCT CASE WHEN $isSignup AND $preWindow THEN membership.id END) AS premonth_new,
          COUNT(DISTINCT CASE WHEN $isRenewal AND $preWindow THEN membership.id END) AS premonth_renew,
          COUNT(DISTINCT CASE WHEN $preWindow THEN membership.id END) AS premonth_total,
          COUNT(DISTINCT CASE WHEN $isSignup AND $monthWindow THEN membership.id END) AS month_new,
          COUNT(DISTINCT CASE WHEN $isRenewal AND $monthWindow THEN membership.id END) AS month_renew,
          COUNT(DISTINCT CASE WHEN $monthWindow THEN membership.id END) AS month_total,
          COUNT(DISTINCT CASE WHEN $isSignup AND $yearWindow THEN membership.id END) AS year_new,
          COUNT(DISTINCT CASE WHEN $isRenewal AND $yearWindow THEN membership.id END) AS year_renew,
          COUNT(DISTINCT CASE WHEN $yearWindow THEN membership.id END) AS year_total,
          COUNT(DISTINCT CASE WHEN $isOwner AND $preWindow THEN membership.id END) AS premonth_owner,
          COUNT(DISTINCT CASE WHEN $isOwner AND $monthWindow THEN membership.id END) AS month_owner,
          COUNT(DISTINCT CASE WHEN $isOwner AND $yearWindow THEN membership.id END) AS year_owner
        FROM civicrm_membership membership
        INNER JOIN civicrm_activity activity ON (activity.source_record_id = membership.id AND activity.activity_type_id IN ($actTypeList))
        INNER JOIN civicrm_membership_status status ON (membership.status_id = status.id AND status.is_current_member = 1)
        INNER JOIN civicrm_contact contact ON (contact.id = membership.contact_id AND contact.is_deleted = 0)
        WHERE membership.membership_type_id IN ($typeIdList)
          AND membership.is_test = $isTest
          AND activity.activity_date_time >= %8 AND activity.activity_date_time <= %9
        GROUP BY membership.membership_type_id
      ";
      $params = [
        1 => [$preMonth, 'String'],
        2 => [$preMonthEnd . ' 23:59:59', 'String'],
        3 => [$monthStart, 'String'],
        4 => [$ymd . ' 23:59:59', 'String'],
        5 => [$yearStart, 'String'],
        6 => [(int) $signupActType, 'Integer'],
        7 => [(int) $renewalActType, 'Integer'],
        8 => [$scanStart, 'String'],
        9 => [$scanEnd, 'String'],
      ];
      foreach (CRM_Core_DAO::executeQuery($activityQuery, $params)->fetchAll() as $row) {
        $typeId = (int) $row['membership_type_id'];
        foreach ($activityFamilies as $family) {
          $stats[$typeId][$family] = (int) $row[$family];
        }
      }

      // Per-function activity-type guard: joins needs signup, renewals needs renewal,
      // starts (the *_total and *_owner families) needs both. Zero out the families the
      // originals would return 0 for when a required type is missing.
      if (!$hasSignup || !$hasRenewal) {
        foreach ($stats as &$row) {
          if (!$hasSignup) {
            $row['premonth_new'] = $row['month_new'] = $row['year_new'] = 0;
          }
          if (!$hasRenewal) {
            $row['premonth_renew'] = $row['month_renew'] = $row['year_renew'] = 0;
          }
          $row['premonth_total'] = $row['month_total'] = $row['year_total'] = 0;
          $row['premonth_owner'] = $row['month_owner'] = $row['year_owner'] = 0;
        }
        unset($row);
      }
    }

    // Query 2: current-membership families. Deleted-contact exclusion uses a NOT IN
    // subquery (not an inner join) to match getMembershipCount exactly.
    $countQuery = "
      SELECT civicrm_membership.membership_type_id AS membership_type_id,
        COUNT(CASE WHEN civicrm_membership.start_date <= %1 THEN civicrm_membership.id END) AS current_total,
        COUNT(CASE WHEN civicrm_membership.start_date <= %2 THEN civicrm_membership.id END) AS total_total,
        COUNT(CASE WHEN civicrm_membership.owner_membership_id IS NULL AND civicrm_membership.start_date <= %1 THEN civicrm_membership.id END) AS current_owner,
        COUNT(CASE WHEN civicrm_membership.owner_membership_id IS NULL AND civicrm_membership.start_date <= %2 THEN civicrm_membership.id END) AS total_owner
      FROM civicrm_membership
      LEFT JOIN civicrm_membership_status ON (civicrm_membership.status_id = civicrm_membership_status.id)
      WHERE civicrm_membership.membership_type_id IN ($typeIdList)
        AND civicrm_membership.contact_id NOT IN (SELECT id FROM civicrm_contact WHERE is_deleted = 1)
        AND civicrm_membership.is_test = $isTest
        AND civicrm_membership_status.is_current_member = 1
      GROUP BY civicrm_membership.membership_type_id
    ";
    $countParams = [
      1 => [$current, 'String'],
      2 => [$ymd, 'String'],
    ];
    foreach (CRM_Core_DAO::executeQuery($countQuery, $countParams)->fetchAll() as $row) {
      $typeId = (int) $row['membership_type_id'];
      foreach ($countFamilies as $family) {
        $stats[$typeId][$family] = (int) $row[$family];
      }
    }

    return $stats;
  }

  /**
   * Get line items representing the default price set.
   *
   * @param int $membershipOrg
   * @param int $membershipTypeID
   * @param float $total_amount
   * @param int $priceSetId
   *
   * @return array
   */
  public static function setQuickConfigMembershipParameters($membershipOrg, $membershipTypeID, $total_amount, $priceSetId) {
    $priceSets = current(CRM_Price_BAO_PriceSet::getSetDetail($priceSetId));

    // The name of the price field corresponds to the membership_type organization contact.
    $params = [
      'price_set_id' => $priceSetId,
      'name' => $membershipOrg,
    ];
    $results = [];
    CRM_Price_BAO_PriceField::retrieve($params, $results);

    if (!empty($results)) {
      $fields[$results['id']] = $priceSets['fields'][$results['id']];
      $fid = $results['id'];
      $editedFieldParams = [
        'price_field_id' => $results['id'],
        'membership_type_id' => $membershipTypeID,
      ];
      $results = [];
      CRM_Price_BAO_PriceFieldValue::retrieve($editedFieldParams, $results);
      $fields[$fid]['options'][$results['id']] = $priceSets['fields'][$fid]['options'][$results['id']];
      if (!empty($total_amount)) {
        $fields[$fid]['options'][$results['id']]['amount'] = $total_amount;
      }
    }

    $fieldID = key($fields);
    $returnParams = [
      'price_set_id' => $priceSetId,
      'price_sets' => $priceSets,
      'fields' => $fields,
      'price_fields' => [
        'price_' . $fieldID => $results['id'] ?? NULL,
      ],
    ];
    return $returnParams;
  }

  /**
   * Update the status of all deceased members to deceased.
   *
   * @return int
   *   Count of updated contacts.
   *
   * @throws \CRM_Core_Exception
   */
  protected static function updateDeceasedMembersStatuses() {
    $deceasedStatusId = CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', 'Deceased');

    // 'create' context for buildOptions returns only if enabled.
    $allStatus = self::buildOptions('status_id', 'create');
    if (array_key_exists($deceasedStatusId, $allStatus) === FALSE) {
      // Deceased status is an admin status & is required. We want to fail early if
      // it is not present or active.
      // We could make the case 'some databases just don't use deceased so we will check
      // for the presence of a deceased contact in the DB before rejecting.
      if (CRM_Core_DAO::singleValueQuery('
        SELECT count(*) FROM civicrm_contact WHERE is_deceased = 0'
      )) {
        throw new CRM_Core_Exception(
          ts("Deceased Membership status is missing or not active. <a href='%1'>Click here to check</a>.",
            [1 => CRM_Utils_System::url('civicrm/admin/member/membershipStatus', 'reset=1')]
          ));
      }
    }

    return Membership::update(FALSE)
      ->addWhere('is_test', '=', FALSE)
      ->addWhere('contact_id.is_deceased', '=', TRUE)
      ->addWhere('membership_type_id.is_active', '=', TRUE)
      ->addWhere('status_id:name', '!=', 'Deceased')
      ->addValue('status_id:name', 'Deceased')
      ->addValue('is_override', TRUE)
      ->execute()->count();
  }

  /**
   * Does the existing membership match the required membership.
   *
   * Check before updating that the params are not a match - this is part of avoiding
   * a loop if we have already updated.
   *
   * https://issues.civicrm.org/jira/browse/CRM-4213
   * @param array $params
   *
   * @param array $membership
   *
   * @return bool
   */
  protected static function matchesRequiredMembership($params, $membership) {
    foreach (['start_date', 'end_date'] as $date) {
      if (CRM_Utils_Time::strtotime($params[$date]) !== CRM_Utils_Time::strtotime($membership[$date])) {
        return FALSE;
      }
      if ((int) $params['status_id'] !== (int) $membership['status_id']) {
        return FALSE;
      }
      if ((int) $params['membership_type_id'] !== (int) $membership['membership_type_id']) {
        return FALSE;
      }
    }
    return TRUE;
  }

  /**
   * Params of new membership.
   *
   * @param array $params
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  protected static function hasExistingInheritedMembership($params) {
    $membershipGet = Membership::get(FALSE)
      ->addJoin('MembershipStatus AS membership_status', 'LEFT')
      ->addWhere('membership_status.is_current_member', '=', TRUE)
      ->addWhere('contact_id', '=', $params['contact_id']);
    if (!empty($params['owner_membership_id'])) {
      $membershipGet->addWhere('owner_membership_id', '=', $params['owner_membership_id']);
    }
    $currentMemberships = $membershipGet->execute();
    foreach ($currentMemberships as $membership) {
      if (self::matchesRequiredMembership($params, $membership)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The function checks and updates the status of all membership records for a given domain using the
   * calc_membership_status and update_contact_membership APIs.
   *
   * IMPORTANT:
   * Sending renewal reminders has been migrated from this job to the Scheduled Reminders function as of 4.3.
   *
   * @param array $params
   *   only_active_membership_types, exclude_test_memberships, exclude_membership_status_ids
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public static function updateAllMembershipStatus($params = []) {
    // We want all of the statuses as id => name, even the disabled ones (cf.
    // CRM-15475), to identify which are Pending, Deceased, Cancelled, and
    // Expired.
    $allStatus = CRM_Member_BAO_Membership::buildOptions('status_id', 'validate');
    if (empty($params['exclude_membership_status_ids'])) {
      $params['exclude_membership_status_ids'] = [
        array_search('Pending', $allStatus),
        array_search('Cancelled', $allStatus),
        array_search('Expired', $allStatus) ?: 0,
        array_search('Deceased', $allStatus),
      ];
    }
    // Deceased is *always* excluded because it is has very specific processing below.
    elseif (!in_array(array_search('Deceased', $allStatus), $params['exclude_membership_status_ids'])) {
      $params['exclude_membership_status_ids'][] = array_search('Deceased', $allStatus);
    }

    for ($index = 0; $index < count($params['exclude_membership_status_ids']); $index++) {
      $queryParams[$index] = [$params['exclude_membership_status_ids'][$index], 'Integer'];
    }
    $membershipStatusClause = 'civicrm_membership.status_id NOT IN (%' . implode(', %', array_keys($queryParams)) . ')';

    // Tests for this function are in api_v3_JobTest. Please add tests for all updates.

    $updateCount = $processCount = self::updateDeceasedMembersStatuses();

    $whereClauses[] = 'civicrm_contact.is_deceased = 0';
    if ($params['exclude_test_memberships']) {
      $whereClauses[] = 'civicrm_membership.is_test = 0';
    }
    $whereClause = implode(' AND ', $whereClauses);
    $activeMembershipClause = '';
    if ($params['only_active_membership_types']) {
      $activeMembershipClause = ' AND civicrm_membership_type.is_active = 1';
    }

    // This query retrieves ALL memberships of active types.
    $baseQuery = "
SELECT     civicrm_membership.id                    as membership_id,
           civicrm_membership.id                    as id,
           civicrm_membership.is_test               as is_test,
           civicrm_membership.campaign_id           as campaign_id,
           civicrm_membership.is_override           as is_override,
           civicrm_membership.status_override_end_date  as status_override_end_date,
           civicrm_membership.membership_type_id    as membership_type_id,
           civicrm_membership.status_id             as status_id,
           civicrm_membership.join_date             as join_date,
           civicrm_membership.start_date            as start_date,
           civicrm_membership.end_date              as end_date,
           civicrm_membership.source                as source,
           civicrm_membership.max_related           as max_related,
           civicrm_contact.id                       as contact_id,
           civicrm_membership.owner_membership_id   as owner_membership_id,
           civicrm_membership.contribution_recur_id as recur_id
FROM       civicrm_membership
INNER JOIN civicrm_contact ON ( civicrm_membership.contact_id = civicrm_contact.id )
INNER JOIN civicrm_membership_type ON
  (civicrm_membership.membership_type_id = civicrm_membership_type.id {$activeMembershipClause})
WHERE {$whereClause}";

    $query = $baseQuery . " AND civicrm_membership.is_override IS NOT NULL AND civicrm_membership.status_override_end_date IS NOT NULL";
    $dao1 = CRM_Core_DAO::executeQuery($query);
    while ($dao1->fetch()) {
      self::processOverriddenUntilDateMembership($dao1);
    }

    $query = $baseQuery . " AND civicrm_membership.is_override = 0
     AND {$membershipStatusClause}
     AND civicrm_membership.owner_membership_id IS NULL ";

    $dao2 = CRM_Core_DAO::executeQuery($query, $queryParams);

    while ($dao2->fetch()) {
      $processCount++;

      // CRM-7248: exclude admin statuses, so that memberships are not moved to them.
      $newStatus = CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate(
        $dao2->start_date,
        $dao2->end_date,
        $dao2->join_date,
        'now',
        TRUE,
        $dao2->membership_type_id,
        // The membership as hook_civicrm_alterCalculatedMembershipStatus receives it from the MembershipStatus.calc API.
        [
          'membership_id' => $dao2->membership_id,
          'id' => $dao2->membership_id,
          'ignore_admin_only' => TRUE,
          'version' => 3,
        ]
      );
      $newStatusId = $newStatus['id'] ?? NULL;

      // process only when status change.
      if ($newStatusId &&
        $newStatusId != $dao2->status_id
      ) {
        // The post listeners log the change, record the activity and update related memberships.
        self::writeRecord([
          'id' => $dao2->membership_id,
          'status_id' => $newStatusId,
          // Keeps the stored dates out of the params passed on to related memberships.
          'skipStatusCal' => TRUE,
          'skipLineItem' => TRUE,
          'skipRecentView' => TRUE,
        ]);
        $updateCount++;
      }
    }
    $result['is_error'] = 0;
    $result['messages'] = ts('Processed %1 membership records. Updated %2 records.', [
      1 => $processCount,
      2 => $updateCount,
    ]);
    return $result;
  }

  /**
   * Set is_override for the 'overridden until date' membership to
   * False and clears the 'until date' field in case the 'until date'
   * is equal or after today date.
   *
   * @param CRM_Core_DAO $membership
   *   The membership to be processed
   *
   * @throws \CRM_Core_Exception
   */
  private static function processOverriddenUntilDateMembership($membership) {
    $isOverriddenUntilDate = !empty($membership->is_override) && !empty($membership->status_override_end_date);
    if (!$isOverriddenUntilDate) {
      return;
    }

    $todayDate = new DateTime();
    $todayDate->setTime(0, 0);

    $overrideEndDate = new DateTime($membership->status_override_end_date);
    $overrideEndDate->setTime(0, 0);

    $datesDifference = $todayDate->diff($overrideEndDate);
    $daysDifference = (int) $datesDifference->format('%R%a');
    if ($daysDifference <= 0) {
      Membership::update(FALSE)
        ->addWhere('id', '=', $membership->membership_id)
        ->addValue('is_override', FALSE)
        ->addValue('status_override_end_date', NULL)
        ->execute();
    }
  }

  /**
   * Returns the membership types for a contact, optionally filtering to lifetime memberships only.
   *
   * @param int $contactID
   * @param bool $isTest
   * @param bool $onlyLifeTime
   *
   * @return array
   */
  public static function getAllContactMembership($contactID, $isTest = FALSE, $onlyLifeTime = FALSE) : array {
    if (!\CRM_Core_Component::isEnabled('CiviMember')) {
      return [];
    }
    $contactMembershipType = [];
    if (!$contactID) {
      return $contactMembershipType;
    }

    $membershipQuery = Membership::get(FALSE)
      ->addWhere('contact_id', '=', $contactID)
      ->addWhere('status_id:name', '<>', 'Pending')
      ->addWhere('is_test', '=', $isTest)
      //CRM-4297
      ->addOrderBy('end_date', 'DESC');

    if ($onlyLifeTime) {
      // membership#14 - use duration_unit for calculating lifetime, not join/end date.
      $membershipQuery->addWhere('membership_type_id.duration_unit', '=', 'lifetime');
    }
    $memberships = $membershipQuery->execute();
    foreach ($memberships as $membership) {
      $contactMembershipType[$membership['membership_type_id']] = $membership;
    }
    return $contactMembershipType;
  }

  /**
   * Record contribution record associated with membership.
   * This will update an existing contribution if $params['contribution_id'] is passed in.
   * This will create a MembershipPayment to link the contribution and membership
   *
   * @param array $params
   *   Array of submitted params.
   *
   * @deprecated since 6.20 will be removed around 6.32 use Order api
   *
   * @return CRM_Contribute_BAO_Contribution
   * @throws \CRM_Core_Exception
   */
  public static function recordMembershipContribution($params) {
    CRM_Core_Error::deprecatedFunctionWarning('v4 order api');
    $contributionParams = [];
    $config = CRM_Core_Config::singleton();
    $contributionParams['currency'] = $config->defaultCurrency;
    $contributionParams['receipt_date'] = !empty($params['receipt_date']) ? $params['receipt_date'] : 'null';
    $contributionParams['source'] = $params['contribution_source'] ?? NULL;
    $contributionParams['non_deductible_amount'] = 'null';
    $contributionParams['skipCleanMoney'] = TRUE;
    $contributionParams['payment_processor'] = $params['payment_processor_id'] ?? NULL;
    $contributionSoftParams = $params['soft_credit'] ?? NULL;
    $recordContribution = [
      'contact_id',
      'fee_amount',
      'total_amount',
      'receive_date',
      'financial_type_id',
      'payment_instrument_id',
      'trxn_id',
      'invoice_id',
      'is_test',
      'contribution_status_id',
      'check_number',
      'campaign_id',
      'is_pay_later',
      'membership_id',
      'tax_amount',
      'skipLineItem',
      'contribution_recur_id',
      'pan_truncation',
      'card_type_id',
    ];
    foreach ($recordContribution as $f) {
      $contributionParams[$f] = $params[$f] ?? NULL;
    }
    if (!empty($contributionParams['skipLineItem'])) {
      CRM_Core_Error::deprecatedWarning('using skipLineItem is likely to create unreliable data');
    }

    if (!empty($params['contribution_id'])) {
      $contributionParams['id'] = $params['contribution_id'];
    }
    // make entry in batch entity batch table
    if (!empty($params['batch_id'])) {
      $contributionParams['batch_id'] = $params['batch_id'];
    }

    if (!empty($params['contribution_contact_id'])) {
      // deal with possibility of a different person paying for contribution
      $contributionParams['contact_id'] = $params['contribution_contact_id'];
    }

    if (!empty($params['processPriceSet']) &&
      !empty($params['lineItems'])
    ) {
      $contributionParams['line_item'] = $params['lineItems'] ?? NULL;
    }

    $contribution = CRM_Contribute_BAO_Contribution::create($contributionParams);

    //CRM-13981, create new soft-credit record as to record payment from different person for this membership
    if (!empty($contributionSoftParams)) {
      if (!empty($params['batch_id'])) {
        foreach ($contributionSoftParams as $contributionSoft) {
          $contributionSoft['contribution_id'] = $contribution->id;
          $contributionSoft['currency'] = $contribution->currency;
          CRM_Contribute_BAO_ContributionSoft::add($contributionSoft);
        }
      }
      else {
        $contributionSoftParams['contribution_id'] = $contribution->id;
        $contributionSoftParams['currency'] = $contribution->currency;
        $contributionSoftParams['amount'] = $contribution->total_amount;
        CRM_Contribute_BAO_ContributionSoft::add($contributionSoftParams);
      }
    }

    return $contribution;
  }

  /**
   * @todo document me - I seem a bit out of date....
   */
  public static function _getActTypes() {
    $activityTypes = CRM_Core_PseudoConstant::activityType(TRUE, FALSE, FALSE, 'name');
    self::$_renewalActType = CRM_Utils_Array::key('Membership Renewal', $activityTypes);
    self::$_signupActType = CRM_Utils_Array::key('Membership Signup', $activityTypes);
  }

  /**
   * @deprecated since 6.22 will be removed around 6.28
   *
   * @param int $contactID
   *   Contact id.
   * @param bool $isTest
   *   Mode of payment.
   *
   * @return array
   *   Array of membership type
   */
  public static function getContactsCancelledMembership($contactID, $isTest = FALSE) {
    CRM_Core_Error::deprecatedFunctionWarning();
    if (!$contactID) {
      return [];
    }
    $query = 'SELECT membership_type_id FROM civicrm_membership WHERE contact_id = %1 AND status_id = %2 AND is_test = %3';
    $queryParams = [
      1 => [$contactID, 'Integer'],
      2 => [
        // CRM-15475
        array_search(
          'Cancelled',
          CRM_Member_PseudoConstant::membershipStatus(
            NULL,
            " name = 'Cancelled' ",
            'name',
            FALSE,
            TRUE
          )
        ),
        'Integer',
      ],
      3 => [$isTest, 'Boolean'],
    ];

    $dao = CRM_Core_DAO::executeQuery($query, $queryParams);
    $cancelledMembershipIds = [];
    while ($dao->fetch()) {
      $cancelledMembershipIds[] = $dao->membership_type_id;
    }
    return $cancelledMembershipIds;
  }

  /**
   * Merges the memberships from otherContactID to mainContactID.
   *
   * General idea is to merge memberships in regards to their type. We
   * move the other contact’s contributions to the main contact’s
   * membership which has the same type (if any) and then we update
   * membership to avoid loosing `join_date`, `end_date`, and
   * `status_id`. In this function, we don’t touch the contributions
   * directly (CRM_Dedupe_Merger::moveContactBelongings() takes care
   * of it).
   *
   * This function adds new SQL queries to the $sqlQueries parameter.
   *
   * @param int $mainContactID
   *   Contact id of main contact record.
   * @param int $otherContactID
   *   Contact id of record which is going to merge.
   * @param array $sqlQueries
   *   (reference) array of SQL queries to be executed.
   * @param array $tables
   *   List of tables that have to be merged.
   * @param array $tableOperations
   *   Special options/params for some tables to be merged.
   *
   * @see CRM_Dedupe_Merger::cpTables()
   */
  public static function mergeMemberships($mainContactID, $otherContactID, &$sqlQueries, $tables, $tableOperations) {
    /*
     * If the user requests not to merge memberships but to add them,
     * just attribute the `civicrm_membership` to the
     * `$mainContactID`. We have to do this here since the general
     * merge process is bypassed by this function.
     */
    if (array_key_exists("civicrm_membership", $tableOperations) && $tableOperations['civicrm_membership']['add']) {
      $sqlQueries[] = "UPDATE IGNORE civicrm_membership SET contact_id = $mainContactID WHERE contact_id = $otherContactID";
      return;
    }

    /*
     * Retrieve all memberships that belongs to each contacts and
     * keep track of each membership type.
     */
    $mainContactMemberships = [];
    $otherContactMemberships = [];

    $sql = "SELECT id, membership_type_id FROM civicrm_membership membership WHERE contact_id = %1";
    $dao = CRM_Core_DAO::executeQuery($sql, [1 => [$mainContactID, "Integer"]]);
    while ($dao->fetch()) {
      $mainContactMemberships[$dao->id] = $dao->membership_type_id;
    }

    $dao = CRM_Core_DAO::executeQuery($sql, [1 => [$otherContactID, "Integer"]]);
    while ($dao->fetch()) {
      $otherContactMemberships[$dao->id] = $dao->membership_type_id;
    }

    /*
     * For each membership, move related contributions to the main
     * contact’s membership (by updating the line items and the legacy
     * membership payment records). Then,
     * update membership’s `join_date` (if the other membership’s
     * join_date is older) and `end_date` (if the other membership’s
     * `end_date` is newer) and `status_id` (if the newly calculated
     * status is different).
     *
     * FIXME: what should we do if we have multiple memberships with
     * the same type (currently we only take the first one)?
     */
    $newSql = [];
    foreach ($otherContactMemberships as $otherMembershipId => $otherMembershipTypeId) {
      if ($newMembershipId = array_search($otherMembershipTypeId, $mainContactMemberships)) {

        /*
         * Move other membership’s contributions to the main one only
         * if user requested to merge contributions.
         */
        if (!empty($tables) && in_array('civicrm_contribution', $tables)) {
          // civicrm_membership_payment is unique on (contribution_id, membership_id) so a
          // contribution that paid for both memberships would collide. Skip those rows and
          // clear them out - the link they represent already exists on the surviving membership.
          $newSql[] = "UPDATE IGNORE civicrm_membership_payment SET membership_id=$newMembershipId WHERE membership_id=$otherMembershipId";
          $newSql[] = "DELETE FROM civicrm_membership_payment WHERE membership_id=$otherMembershipId";
          $newSql[] = "UPDATE civicrm_line_item SET entity_id=$newMembershipId WHERE entity_table = 'civicrm_membership' AND entity_id=$otherMembershipId";
        }

        $sql = "SELECT * FROM civicrm_membership membership WHERE id = %1";

        $newMembership = CRM_Member_DAO_Membership::findById($newMembershipId);
        $otherMembership = CRM_Member_DAO_Membership::findById($otherMembershipId);

        $updates = [];
        if (new DateTime($otherMembership->join_date) < new DateTime($newMembership->join_date)) {
          $updates["join_date"] = $otherMembership->join_date;
        }

        if (new DateTime($otherMembership->end_date) > new DateTime($newMembership->end_date)) {
          $updates["end_date"] = $otherMembership->end_date;
        }

        if (count($updates)) {

          /*
           * Update status
           */
          $status = CRM_Member_BAO_MembershipStatus::getMembershipStatusByDate(
            $updates["start_date"] ?? $newMembership->start_date,
            $updates["end_date"] ?? $newMembership->end_date,
            $updates["join_date"] ?? $newMembership->join_date,
            'now',
            FALSE,
            $newMembershipId,
            (array) $newMembership
          );

          if (!empty($status['id']) and $status['id'] != $newMembership->status_id) {
            $updates['status_id'] = $status['id'];
          }

          $updates_sql = [];
          foreach ($updates as $k => $v) {
            $updates_sql[] = "$k = '{$v}'";
          }

          $newSql[] = sprintf("UPDATE civicrm_membership SET %s WHERE id=%s", implode(", ", $updates_sql), $newMembershipId);
        }

        // Everything of interest has been moved onto the surviving membership, so the
        // other one goes regardless of whether its dates contributed anything.
        $newSql[] = sprintf("DELETE FROM civicrm_membership WHERE id=%s", $otherMembershipId);
      }
      else {
        // The main contact holds no membership of this type for it to be merged into,
        // so move it across as it stands. Leaving it behind would lose it with the
        // contact it is attached to.
        $newSql[] = sprintf("UPDATE civicrm_membership SET contact_id=%s WHERE id=%s", $mainContactID, $otherMembershipId);
      }
    }

    $sqlQueries = array_merge($sqlQueries, $newSql);
  }

  /**
   * Update membership status to deceased.
   * function return the status message for updated membership.
   *
   * @param array $deceasedParams
   *  - contact id
   *  - is_deceased
   *  - deceased_date
   *
   * @return null|string
   *   $updateMembershipMsg string  status message for updated membership.
   */
  public static function updateMembershipStatus($deceasedParams) {
    $updateMembershipMsg = NULL;
    $contactId = $deceasedParams['contact_id'];
    $deceasedDate = $deceasedParams['deceased_date'];

    // process to set membership status to deceased for both active/inactive membership
    if ($contactId && !empty($deceasedParams['is_deceased'])) {
      $userId = CRM_Core_Session::getLoggedInContactID() ?: $contactId;

      // get deceased status id
      $allStatus = CRM_Member_PseudoConstant::membershipStatus();
      $deceasedStatusId = array_search('Deceased', $allStatus);
      if (!$deceasedStatusId) {
        return $updateMembershipMsg;
      }

      $today = CRM_Utils_Time::time();
      if ($deceasedDate && CRM_Utils_Time::strtotime($deceasedDate) > $today) {
        return $updateMembershipMsg;
      }

      // get non deceased membership
      $dao = new CRM_Member_DAO_Membership();
      $dao->contact_id = $contactId;
      $dao->whereAdd("status_id != $deceasedStatusId");
      $dao->find();
      $activityTypes = CRM_Core_PseudoConstant::activityType(TRUE, FALSE, FALSE, 'name');
      $allStatus = CRM_Member_PseudoConstant::membershipStatus();
      $memCount = 0;
      while ($dao->fetch()) {
        // update status to deceased (for both active/inactive membership )
        CRM_Core_DAO::setFieldValue('CRM_Member_DAO_Membership', $dao->id,
          'status_id', $deceasedStatusId
        );

        // add membership log
        $membershipLog = [
          'membership_id' => $dao->id,
          'status_id' => $deceasedStatusId,
          'start_date' => CRM_Utils_Date::isoToMysql($dao->start_date),
          'end_date' => CRM_Utils_Date::isoToMysql($dao->end_date),
          'modified_id' => $userId,
          'modified_date' => CRM_Utils_Time::date('YmdHis'),
          'membership_type_id' => $dao->membership_type_id,
          'max_related' => $dao->max_related,
        ];

        CRM_Member_BAO_MembershipLog::writeRecord($membershipLog);

        //create activity when membership status is changed
        $activityParam = [
          'subject' => "Status changed from {$allStatus[$dao->status_id]} to {$allStatus[$deceasedStatusId]}",
          'source_contact_id' => $userId,
          'target_contact_id' => $dao->contact_id,
          'source_record_id' => $dao->id,
          'activity_type_id' => array_search('Change Membership Status', $activityTypes),
          'status_id' => 2,
          'priority_id' => 2,
          'activity_date_time' => CRM_Utils_Time::date('Y-m-d H:i:s'),
          'is_auto' => 0,
          'is_deleted' => 0,
        ];
        civicrm_api3('activity', 'create', $activityParam);

        $memCount++;
      }

      // set status msg
      if ($memCount) {
        CRM_Core_Session::setStatus(ts("%1 Current membership(s) for this contact have been set to 'Deceased' status.",
          [1 => $memCount]
        ));
      }
    }
    return $updateMembershipMsg;
  }

  /**
   * Create the "Change Membership Status" activity.
   * This was embedded deep in the ::add() function and various other places.
   * Extracted here to it's own function so we have a single place to create it.
   *
   * @param \CRM_Core_DAO|\CRM_Member_DAO_Membership $membership
   * @param string $oldStatusLabel
   * @param string $newStatusLabel
   * @param int $changedByContactID
   *
   * @return void
   * @throws \CRM_Core_Exception
   *
   * @internal Signature may change
   */
  private static function createChangeMembershipStatusActivity($membership, string $oldStatusLabel, string $newStatusLabel, int $changedByContactID) {
    CRM_Activity_BAO_Activity::addActivity($membership,
      'Change Membership Status',
      NULL,
      [
        'subject' => "Status changed from {$oldStatusLabel} to {$newStatusLabel}",
        'source_contact_id' => $changedByContactID,
        'priority_id' => 'Normal',
      ]
    );
  }

  /**
   *  Create the MembershipLog record.
   *  This was embedded deep in the ::add() function.
   *  Extracted here to it's own function so we have a single place to create it.
   *
   * @param CRM_Core_DAO $membership
   * @param string $logStartDate
   * @param ?int $membershipTypeID
   * @param ?int $modifiedContactID
   *
   * @return array
   *
   * @internal Signature may change
   */
  private static function createMembershipLog($membership, string $logStartDate = '', ?int $membershipTypeID = NULL, ?int $modifiedContactID = NULL): array {
    if (empty($logStartDate)) {
      $logStartDate = CRM_Utils_Date::isoToMysql($membership->start_date);
    }
    $membershipLog = [
      'membership_id' => $membership->id,
      'status_id' => $membership->status_id,
      'start_date' => $logStartDate,
      'end_date' => CRM_Utils_Date::isoToMysql($membership->end_date),
      'modified_date' => CRM_Utils_Time::date('YmdHis'),
      'membership_type_id' => $membershipTypeID ?? $membership->membership_type_id,
      'max_related' => $membership->max_related,
    ];

    if (!empty($modifiedContactID)) {
      $membershipLog['modified_id'] = $modifiedContactID;
    }
    // If we have an authenticated session, set modified_id to that user's contact_id, else set to membership.contact_id
    elseif (CRM_Core_Session::getLoggedInContactID()) {
      $membershipLog['modified_id'] = CRM_Core_Session::getLoggedInContactID();
    }
    else {
      $membershipLog['modified_id'] = $membership->contact_id;
    }
    CRM_Member_BAO_MembershipLog::writeRecord($membershipLog);
    return $membershipLog;
  }

  /**
   * Keep the recurring contribution template in sync with a manual type change.
   *
   * When an auto-renew membership has its type changed outside of an order /
   * renewal (e.g. a back-office edit, an API call, or an import) we update the
   * membership line item on the recurring template contribution to point at the
   * PriceFieldValue for the new membership type. The renewal process
   * (OrderCompleteSubscriber) renews the type recorded against the line item,
   * so without this the next renewal would revert to the previous type.
   *
   * This is intentionally a no-op when the membership write is itself part of an
   * order / renewal - in that case the line items are managed by that flow and
   * we must not interfere.
   *
   * @param int $membershipID
   * @param int $newMembershipTypeID
   * @param array $params
   *   The params passed to ::add(). Used to detect order / renewal writes.
   *
   * @return void
   * @throws \CRM_Core_Exception
   */
  private static function syncRecurringTemplateMembershipType(int $membershipID, int $newMembershipTypeID, array $params): void {
    // If this write is part of an order / renewal the line items are handled by
    // that flow - do not touch them here.
    if (!empty($params['line_item']) || !empty($params['lineItems'])
      || !empty($params['contribution_id']) || !empty($params['relate_contribution_id'])
      || !empty($params['contribution'])
    ) {
      return;
    }

    // Only relevant for memberships tied to a recurring contribution.
    $recurID = (int) (Membership::get(FALSE)
      ->addSelect('contribution_recur_id')
      ->addWhere('id', '=', $membershipID)
      ->execute()
      ->first()['contribution_recur_id'] ?? 0);
    if (!$recurID) {
      return;
    }

    // Make sure a real template contribution exists so we are updating the
    // template the renewal reads from.
    $templateContributionID = CRM_Contribute_BAO_ContributionRecur::ensureTemplateContributionExists($recurID);
    if (empty($templateContributionID)) {
      // No contribution exists yet to base a template on - nothing to sync.
      return;
    }

    $templateFinancialTypeID = (int) (Contribution::get(FALSE)
      ->addSelect('financial_type_id')
      ->addWhere('id', '=', $templateContributionID)
      ->execute()
      ->first()['financial_type_id'] ?? 0);

    // Find the membership line item on the template contribution.
    // We match on the membership entity rather than membership_type_id so we can
    // find the line that is currently tracking the OLD type.
    $templateLine = LineItem::get(FALSE)
      ->addSelect('id', 'price_field_id', 'price_field_value_id', 'qty', 'price_field_value.membership_type_id')
      ->addJoin('PriceFieldValue AS price_field_value', 'LEFT')
      ->addWhere('contribution_id', '=', $templateContributionID)
      ->addWhere('entity_table', '=', 'civicrm_membership')
      ->addWhere('entity_id', '=', $membershipID)
      ->execute()
      ->first();
    if (empty($templateLine)) {
      return;
    }

    // Already pointing at the right type - nothing to do (and this guards against
    // re-entrancy / loops).
    if ((int) ($templateLine['price_field_value.membership_type_id'] ?? 0) === $newMembershipTypeID) {
      return;
    }

    // Resolve the PriceFieldValue for the new membership type. We prefer the
    // value within the SAME price field as the existing template line (the
    // normal quick-config case where one field offers each type as an option);
    // otherwise we fall back to any active value for the type (e.g. cross-org,
    // where the type lives in its own price set / field). We always pass an
    // explicit price_field_value_id to the Order so it costs the line via the
    // well-defined getPriceFieldValueDefaults() path.
    $newPriceFieldValue = PriceFieldValue::get(FALSE)
      ->addSelect('id', 'price_field_id', 'amount', 'financial_type_id', 'membership_num_terms', 'label')
      ->addWhere('price_field_id', '=', $templateLine['price_field_id'])
      ->addWhere('membership_type_id', '=', $newMembershipTypeID)
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->first();

    if (empty($newPriceFieldValue)) {
      // Cross-org / different price set: the type has no value in the existing
      // field, so take any active value for it.
      $newPriceFieldValue = PriceFieldValue::get(FALSE)
        ->addSelect('id', 'price_field_id', 'amount', 'financial_type_id', 'membership_num_terms', 'label')
        ->addWhere('membership_type_id', '=', $newMembershipTypeID)
        ->addWhere('is_active', '=', TRUE)
        ->addOrderBy('price_field_id', 'ASC')
        ->execute()
        ->first();
    }

    if (empty($newPriceFieldValue)) {
      \Civi::log()->info('Membership type changed for membership {membership_id} but no active PriceFieldValue exists for type {type_id}; recurring template not updated.', [
        'membership_id' => $membershipID,
        'type_id' => $newMembershipTypeID,
      ]);
      return;
    }

    // Build an Order from the template and re-cost it with the new membership
    // type. The Order class fills financial type, tax rate, tax amount, line
    // total, label & num_terms from the PriceFieldValue, so we inherit
    // exact tax / total behaviour rather than recomputing it here.
    $order = new CRM_Financial_BAO_Order();
    $order->setTemplateContributionID($templateContributionID);
    $order->setDefaultFinancialTypeID($templateFinancialTypeID);
    // Load the existing (old-type) lines.
    $lines = $order->getLineItems();

    // Locate the membership line we are replacing within the Order's line array
    // and swap in the new membership type. setLineItem() will recalculate the
    // financial values for the new type.
    $matchedIndex = NULL;
    foreach ($lines as $index => $line) {
      if (($line['entity_table'] ?? NULL) === 'civicrm_membership'
        && (int) ($line['entity_id'] ?? 0) === $membershipID
      ) {
        $qty = $line['qty'] ?? 1;
        $replacement = [
          'membership_type_id' => $newMembershipTypeID,
          'entity_table' => 'civicrm_membership',
          'entity_id' => $membershipID,
          'qty' => $qty,
          'price_field_id' => $newPriceFieldValue['price_field_id'],
          'price_field_value_id' => $newPriceFieldValue['id'],
          'unit_price' => $newPriceFieldValue['amount'],
          'line_total' => $newPriceFieldValue['amount'] * $qty,
        ];
        $order->setLineItem($replacement, $index);
        $matchedIndex = $index;
        break;
      }
    }
    if ($matchedIndex === NULL) {
      \Civi::log()->info('Membership type changed for membership {membership_id} but the corresponding line could not be located on the recurring template, so the renewal type was not updated automatically.', [
        'membership_id' => $membershipID,
      ]);
      return;
    }

    // The Order has now recalculated. Pull the recomputed membership line back
    // out so we can write it to the persisted template line item.
    $recalculatedLine = $order->getLineItem($matchedIndex);

    LineItem::update(FALSE)
      ->addWhere('id', '=', $templateLine['id'])
      ->setValues([
        'price_field_id' => $recalculatedLine['price_field_id'],
        'price_field_value_id' => $recalculatedLine['price_field_value_id'],
        'label' => $recalculatedLine['label'],
        'qty' => $recalculatedLine['qty'],
        'unit_price' => $recalculatedLine['unit_price'],
        'line_total' => $recalculatedLine['line_total'],
        'tax_amount' => $recalculatedLine['tax_amount'] ?? 0,
        'financial_type_id' => $recalculatedLine['financial_type_id'],
        'membership_num_terms' => $recalculatedLine['membership_num_terms'] ?? 1,
      ])
      ->execute();

    // Update the template contribution totals from the Order's calculation
    // (tax-inclusive total + tax). This triggers
    // ContributionRecur::updateOnTemplateUpdated() which keeps the recurring
    // contribution amount in sync.
    Contribution::update(FALSE)
      ->addWhere('id', '=', $templateContributionID)
      ->addValue('total_amount', $order->getTotalAmount())
      ->addValue('tax_amount', $order->getTotalTaxAmount())
      ->execute();
  }

}
