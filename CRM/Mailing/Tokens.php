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

use Civi\Api4\MailingGroup;
use Civi\Token\Event\TokenValueEvent;
use Civi\Token\TokenRow;

/**
 * Class CRM_Mailing_Tokens
 *
 * Generate "mailing.*" tokens.
 *
 * To activate these tokens, the TokenProcessor context must specify either
 * "mailingId" (int) or "mailing" (CRM_Mailing_BAO_Mailing).
 */
class CRM_Mailing_Tokens extends CRM_Core_EntityTokens {

  /**
   * Get the entity name for api v4 calls.
   *
   * @return string
   */
  protected function getApiEntityName(): string {
    return 'Mailing';
  }

  /**
   * Get bespoke mailing tokens.
   *
   * @return array
   */
  protected function getBespokeTokens(): array {
    return [
      'key' => ['title' => ts('Mailing Key'), 'name' => 'key', 'type' => 'calculated', 'audience' => 'user'],
      'group' => ['title' => ts('Mailing Group(s)'), 'name' => 'group', 'type' => 'calculated', 'audience' => 'user'],
      'viewUrl' => ['title' => ts('Mailing URL (View)'), 'name' => 'viewUrl', 'type' => 'calculated', 'audience' => 'user'],
      'editUrl' => ['title' => ts('Mailing URL (Edit)'), 'name' => 'editUrl', 'type' => 'calculated', 'audience' => 'user'],
      'scheduleUrl' => ['title' => ts('Mailing URL (Schedule)'), 'name' => 'scheduleUrl', 'type' => 'calculated', 'audience' => 'user'],
      'html' => ['title' => ts('Mailing HTML'), 'name' => 'html', 'type' => 'calculated', 'audience' => 'user'],
      'approveUrl' => ['title' => ts('Mailing Approval URL'), 'name' => 'approveUrl', 'type' => 'calculated', 'audience' => 'user'],
      'creator' => ['title' => ts('Mailing Creator (Name)'), 'name' => 'creator', 'type' => 'calculated', 'audience' => 'hidden'],
      'creatorEmail' => ['title' => ts('Mailing Creator (Email)'), 'name' => 'creatorEmail', 'type' => 'calculated', 'audience' => 'hidden'],
    ];
  }

  /**
   * These tokens still work but we don't advertise them.
   *
   * @return string[]
   *   Keys are deprecated tokens and values are their replacements.
   */
  protected function getDeprecatedTokens(): array {
    return [
      'approvalNote' => 'approval_note',
      'approvalStatus' => 'approval_status_id:label',
      'creator' => 'created_id.display_name',
      'creatorEmail' => 'created_id.email_primary.email',
    ];
  }

  /**
   * The `stats_*` fields are counts across the whole mailing, not values to merge into it, and have no title to list them by.
   *
   * @return string[]
   */
  protected function getSkippedFields(): array {
    $statsFields = array_filter(array_keys($this->getFieldMetadata()), fn($name) => str_starts_with($name, 'stats_'));
    return array_merge(parent::getSkippedFields(), $statsFields);
  }

  /**
   * Get fields which need to be returned to render another token.
   *
   * @return array
   */
  protected function getDependencies(): array {
    return $this->getDeprecatedTokens();
  }

  /**
   * @inheritDoc
   */
  public function checkActive(\Civi\Token\TokenProcessor $processor) {
    return !empty($processor->context['mailingId']) || !empty($processor->context['mailing'])
      || in_array('mailingId', $processor->context['schema']) || in_array('mailing', $processor->context['schema']);
  }

  /**
   * Prefetch tokens.
   *
   * @param \Civi\Token\Event\TokenValueEvent $e
   *
   * @return array|null
   * @throws \Exception
   */
  public function prefetch(TokenValueEvent $e): ?array {
    $processor = $e->getTokenProcessor();
    if (!isset($processor->context['mailingId']) && isset($processor->context['mailing'])) {
      $mailing = (array) $processor->context['mailing'];
      $processor->context['mailingId'] = $mailing['id'];
    }
    $prefetch = parent::prefetch($e) ?? [];
    return $prefetch;
  }

  /**
   * Get related tokens related to membership e.g. recurring contribution tokens
   */
  protected function getRelatedTokens(): array {
    $tokens = [];
    $tokens += $this->getRelatedTokensForEntity('Contact', 'created_id', ['display_name', 'email_primary.email'], [], ts('Creator:') . ' ');
    return $tokens;
  }

  /**
   * @inheritDoc
   */
  public function evaluateToken(TokenRow $row, $entity, $field, $prefetch = NULL): void {
    $bespokeTokens = array_keys($this->getBespokeTokens());
    if (!empty($this->getDeprecatedTokens()[$field])) {
      $realField = $this->getDeprecatedTokens()[$field];
      parent::evaluateToken($row, $entity, $realField, $prefetch);
      $row->format('text/plain')->tokens($entity, $field, (string) $row->tokens[$entity][$realField]);
    }
    elseif (in_array($field, $bespokeTokens, TRUE)) {
      $row->format('text/plain')->tokens($entity, $field,
        (string) $this->getMailingTokenReplacement($field, $this->getFieldValue($row, 'id')));
    }
    else {
      parent::evaluateToken($row, $entity, $field, $prefetch);
    }
  }

  /**
   * @param string $token
   * @param int|null $id
   *
   * @return string
   */
  private function getMailingTokenReplacement($token, ?int $id) {
    switch ($token) {

      // Key is the ID, or the hash when the hash URLs setting is enabled
      case 'key':
        $value = $id;
        if ($hash = CRM_Mailing_BAO_Mailing::getMailingHash($value)) {
          $value = $hash;
        }
        break;

      case 'group':
        $groups = $id ? ($this->getGroupNames($id) ?? []) : ['Mailing Groups'];
        $value = implode(', ', $groups);
        break;

      case 'viewUrl':
        $mailingKey = $id;
        if ($hash = CRM_Mailing_BAO_Mailing::getMailingHash($mailingKey)) {
          $mailingKey = $hash;
        }
        $value = CRM_Utils_System::url('civicrm/mailing/view',
          "reset=1&id={$mailingKey}",
          TRUE, NULL, FALSE, TRUE
        );
        break;

      case 'editUrl':
      case 'scheduleUrl':
        // Note: editUrl and scheduleUrl used to be different, but now there's
        // one screen which can adapt based on permissions (in workflow mode).
        $value = CRM_Utils_System::url('civicrm/mailing/send',
          "reset=1&mid={$id}&continue=true",
          TRUE, NULL, FALSE, TRUE
        );
        break;

      case 'html':
        $page = new CRM_Mailing_Page_View();
        $value = $page->run($id, NULL, FALSE, TRUE);
        break;

      case 'approveUrl':
        $value = CRM_Utils_System::url('civicrm/mailing/approve',
          "reset=1&mid={$id}",
          TRUE, NULL, FALSE, TRUE
        );
        break;

      default:
        break;
    }

    return $value;
  }

  /**
   * Return a list of group names for this mailing.  Does not work with
   * prior-mailing targets.
   *
   * @param int $id
   *
   * @return array
   *   Names of groups receiving this mailing
   * @throws \CRM_Core_Exception
   */
  private function getGroupNames(int $id): array {
    // This bypasses permissions to maintain compatibility with the SQL it replaced.
    $mailingGroups = MailingGroup::get(FALSE)
      ->addSelect('group.frontend_title')
      ->addJoin('Group AS group', 'LEFT', ['entity_id', '=', 'group.id'])
      ->addWhere('mailing_id', '=', $id)
      ->addWhere('entity_table', '=', 'civicrm_group')
      ->addWhere('group_type', '=', 'Include')
      ->execute();

    $groupNames = [];

    foreach ($mailingGroups as $group) {
      $name = $group['group.frontend_title'];
      if ($name) {
        $groupNames[] = $name;
      }
    }

    return $groupNames;
  }

}
