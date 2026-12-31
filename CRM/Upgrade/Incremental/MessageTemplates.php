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

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_Upgrade_Incremental_MessageTemplates {

  /**
   * Version we are upgrading to.
   *
   * @var string
   */
  protected $upgradeVersion;

  /**
   * @return string
   */
  public function getUpgradeVersion() {
    return $this->upgradeVersion;
  }

  /**
   * @param string $upgradeVersion
   */
  public function setUpgradeVersion($upgradeVersion) {
    $this->upgradeVersion = $upgradeVersion;
  }

  /**
   * CRM_Upgrade_Incremental_MessageTemplates constructor.
   *
   * @param string $upgradeVersion
   */
  public function __construct($upgradeVersion) {
    $this->setUpgradeVersion($upgradeVersion);
  }

  /**
   * Get any templates that have been updated.
   *
   * @return array
   */
  protected function getTemplateUpdates() {
    return [
      [
        'version' => '5.53.alpha1',
        'upgrade_descriptor' => ts('Update to new smarty variables for line items, tax'),
        'templates' => [
          ['name' => 'contribution_offline_receipt', 'type' => 'text'],
          ['name' => 'contribution_offline_receipt', 'type' => 'html'],
        ],
      ],
      [
        'version' => '5.65.alpha1',
        'upgrade_descriptor' => ts('Update to use tokens'),
        'templates' => [
          ['name' => 'petition_sign', 'type' => 'text'],
          ['name' => 'petition_sign', 'type' => 'html'],
          ['name' => 'petition_sign', 'type' => 'subject'],
        ],
      ],
      [
        'version' => '5.68.alpha1',
        'upgrade_descriptor' => ts('Significant changes to the template and available variables. Text version is discontinued'),
        'templates' => [
          ['name' => 'event_offline_receipt', 'type' => 'text'],
          ['name' => 'event_offline_receipt', 'type' => 'html'],
          ['name' => 'event_offline_receipt', 'type' => 'subject'],
        ],
      ],
      [
        'version' => '5.69.alpha1',
        'upgrade_descriptor' => ts('Significant changes to the template and available variables. Text version is discontinued'),
        'templates' => [
          ['name' => 'membership_online_receipt', 'type' => 'text'],
          ['name' => 'membership_online_receipt', 'type' => 'html'],
          ['name' => 'membership_online_receipt', 'type' => 'subject'],
        ],
      ],
      [
        'version' => '5.74.alpha1',
        'upgrade_descriptor' => ts('Minor space issue in string'),
        'templates' => [
          ['name' => 'event_online_receipt', 'type' => 'text'],
          ['name' => 'event_online_receipt', 'type' => 'html'],
        ],
      ],
    ];
  }

  /**
   * Get any required template updates.
   *
   * @return array
   */
  public function getTemplatesToUpdate(): array {
    $templates = $this->getTemplateUpdates();
    $return = [];
    foreach ($templates as $templateArray) {
      if ($templateArray['version'] === $this->getUpgradeVersion()) {
        foreach ($templateArray['templates'] as $template) {
          $return[$template['name'] . '_' . $template['type']] = array_merge($template, $templateArray);
        }
      }
    }
    return $return;
  }

  /**
   * Replace a token with the new preferred option.
   */
  public function replaceTokenInTemplate(string $workflowName, string $old, string $new): void {
    $this->replaceStringInTemplate($workflowName, $this->wrapToken($old), $this->wrapToken($new));
  }

  /**
   * Replace a string in the workflow templates, without wrapping it in braces.
   *
   * @internal
   *
   * @param string $workflowName
   * @param string $old
   *   The string to replace, already escaped for SQL.
   * @param string $new
   *   The replacement, already escaped for SQL.
   */
  public function replaceStringInTemplate(string $workflowName, string $old, string $new): void {
    CRM_Core_DAO::executeQuery("UPDATE civicrm_msg_template
      SET
        msg_text = REPLACE(msg_text, '$old', '$new'),
        msg_subject = REPLACE(msg_subject, '$old', '$new'),
        msg_html = REPLACE(msg_html, '$old', '$new')
      WHERE workflow_name = '$workflowName'
    ");
    $this->replaceTokenInTranslations("workflow_name = '$workflowName'", $old, $new);
  }

  /**
   * Replace a token with the new preferred option in non-workflow templates.
   */
  public function replaceTokenInMessageTemplates(string $old, string $new): void {
    $oldToken = $this->wrapToken($old);
    $newToken = $this->wrapToken($new);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_msg_template
      SET
        msg_text = REPLACE(msg_text, '$oldToken', '$newToken'),
        msg_subject = REPLACE(msg_subject, '$oldToken', '$newToken'),
        msg_html = REPLACE(msg_html, '$oldToken', '$newToken')
      WHERE workflow_name IS NULL
    ");
    $this->replaceTokenInTranslations('workflow_name IS NULL', $oldToken, $newToken);
  }

  /**
   * Wrap a token, or other Smarty expression, in braces for replacement.
   *
   * An empty string stays empty, so the old token is removed. A value that is
   * already wrapped is left as it is.
   *
   * @internal
   *
   * @param string $token
   *
   * @return string
   */
  private function wrapToken(string $token): string {
    if ($token === '' || (str_starts_with($token, '{') && str_ends_with($token, '}'))) {
      return $token;
    }
    return '{' . $token . '}';
  }

  /**
   * Replace a token in the translations of the matching message templates.
   *
   * Active and draft translations are both updated.
   *
   * @internal
   *
   * @param string $templateWhere
   *   SQL condition on civicrm_msg_template selecting the templates.
   * @param string $oldToken
   * @param string $newToken
   */
  private function replaceTokenInTranslations(string $templateWhere, string $oldToken, string $newToken): void {
    CRM_Core_DAO::executeQuery("UPDATE civicrm_translation
      SET string = REPLACE(string, '$oldToken', '$newToken')
      WHERE entity_table = 'civicrm_msg_template'
        AND entity_field IN ('msg_text', 'msg_subject', 'msg_html')
        AND entity_id IN (SELECT id FROM civicrm_msg_template WHERE $templateWhere)
    ");
  }

  /**
   * Replace a token with the new preferred option.
   */
  public function replaceTokenInActionSchedule(string $old, string $new): void {
    $oldToken = $this->wrapToken($old);
    $newToken = $this->wrapToken($new);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_action_schedule
      SET
        body_text = REPLACE(body_text, '$oldToken', '$newToken'),
        subject = REPLACE(subject, '$oldToken', '$newToken'),
        body_html = REPLACE(body_html, '$oldToken', '$newToken')
    ");
  }

  /**
   * Replace a token with the new preferred option in a print label.
   */
  public function replaceTokenInPrintLabel(string $old, string $new): void {
    $oldToken = $this->wrapToken($old);
    $newToken = $this->wrapToken($new);
    CRM_Core_DAO::executeQuery("UPDATE civicrm_print_label
      SET
        data = REPLACE(data, '$oldToken', '$newToken')
    ");
  }

  /**
   * Replace a token with the new preferred option in a print label.
   *
   * @throws \CRM_Core_Exception
   */
  public function replaceTokenInGreetingOptions(string $old, string $new): void {
    $oldToken = $this->wrapToken($old);
    $newToken = $this->wrapToken($new);
    $options = (array) Civi\Api4\OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', 'IN', ['email_greeting', 'postal_greeting', 'addressee'])
      ->setSelect(['id'])->execute()->indexBy('id');
    CRM_Core_DAO::executeQuery("UPDATE civicrm_option_value
      SET
        label = REPLACE(label, '$oldToken', '$newToken'),
        name = REPLACE(name, '$oldToken', '$newToken')
      WHERE id IN (" . implode(',', array_keys($options)) . ')'
    );
  }

  /**
   * Get the upgrade messages.
   *
   * @fromVer version we are upgrading from
   */
  public function getUpgradeMessages($fromVer) {
    $updates = $this->getTemplatesToUpdate();

    $messages = [];
    $templateLabel = '';
    foreach ($updates as $key => $value) {
      try {
        $templateLabel = civicrm_api3('OptionValue', 'getvalue', [
          'return' => 'label',
          'name' => $value['name'],
          'options' => ['limit' => 1],
        ]);
      }
      catch (Exception $e) {
        if (!empty($value['label'])) {
          $templateLabel = $value['label'];
        }
      }
      $messages[$templateLabel] = $value['upgrade_descriptor'];
    }
    return $messages;
  }

  /**
   * Update message templates.
   */
  public function updateTemplates(): void {
    $templates = $this->getTemplatesToUpdate();
    foreach ($templates as $template) {
      $workFlowID = CRM_Core_DAO::singleValueQuery('SELECT MAX(id) as id FROM civicrm_option_value WHERE name = %1', [
        1 => [$template['name'], 'String'],
      ]);
      if ($template['type'] === 'text') {
        // We no longer ship text templates.
        $content = '';
      }
      else {
        $content = file_get_contents(\Civi::paths()
          ->getPath('[civicrm.root]/xml/templates/message_templates/' . $template['name'] . '_' . $template['type'] . '.tpl'));
      }
      $templatesToUpdate = [];
      if (!empty($workFlowID)) {
        // This could be empty if the template was deleted. It should not happen,
        // but has been seen in the wild (ex: marketing/civicrm-website#163).
        $id = CRM_Core_DAO::singleValueQuery("SELECT id FROM civicrm_msg_template WHERE workflow_id = $workFlowID AND is_reserved = 1");
        if ($id) {
          $templatesToUpdate[] = $id;
        }
        $defaultTemplateID = CRM_Core_DAO::singleValueQuery("
          SELECT default_template.id FROM civicrm_msg_template reserved
          LEFT JOIN civicrm_msg_template default_template
            ON reserved.workflow_id = default_template.workflow_id
          WHERE reserved.workflow_id = $workFlowID
          AND reserved.is_reserved = 1 AND default_template.is_default = 1 AND reserved.id <> default_template.id
          AND reserved.msg_{$template['type']} = default_template.msg_{$template['type']}
        ");
        if ($defaultTemplateID) {
          $templatesToUpdate[] = $defaultTemplateID;
        }

        if (!empty($templatesToUpdate)) {
          CRM_Core_DAO::executeQuery("
            UPDATE civicrm_msg_template SET msg_{$template['type']} = %1 WHERE id IN (" . implode(',', $templatesToUpdate) . ")", [
              1 => [$content, 'String'],
            ]
          );
        }
      }
    }
  }

  /**
   * Make sure *all* reserved ones get updated. Might be inefficient because we either already updated or
   * there were no changes to a given template, but there's only about 30.
   * This runs near the final steps of the upgrade, otherwise the earlier checks that run during the
   * individual revisions wouldn't accurately be checking against the right is_reserved version to see
   * if it had changed.
   * @todo - do we still need those earlier per-version runs? e.g. the token replacement functions should still work as-is?
   *
   * @param CRM_Queue_TaskContext $ctx
   * @return bool
   */
  public static function updateReservedAndMaybeDefaultTemplates(CRM_Queue_TaskContext $ctx): bool {
    // This has to come first otherwise it would be checking against is_reserved we already updated.
    $uneditedTemplates = self::getUneditedTemplates();

    $dao = CRM_Core_DAO::executeQuery('SELECT id, workflow_id, workflow_name FROM civicrm_msg_template WHERE is_reserved=1');
    while ($dao->fetch()) {
      $fileExists = [];
      foreach (['html', 'text', 'subject'] as $type) {
        $filePath = \Civi::paths()->getPath('[civicrm.root]/xml/templates/message_templates/' . $dao->workflow_name . '_' . $type . '.tpl');
        $fileExists[$type] = file_exists($filePath);
        $content = FALSE;

        if (!$fileExists[$type]) {
          // We could be here for two reasons:
          // 1. This may be a core template where the text field is no longer used and so we want to blank out the text field
          //    to make sure to remove old text versions. We make the reasonable assumption this is the situation if there is
          //    no text file but there is an html file.
          // 2. The query may have picked up some non-core templates that will not have files to find, and so we simply skip.
          if (($type == 'text') && (!empty($fileExists['html']))) {
            $content = '';
          }
          else {
            continue;
          }
        }
        else {
          $content = file_get_contents($filePath);
        }

        if ($content !== FALSE) {
          CRM_Core_DAO::executeQuery(
            "UPDATE civicrm_msg_template SET msg_{$type} = %1 WHERE id = %2", [
              1 => [$content, 'String'],
              2 => [$dao->id, 'Integer'],
            ]
          );

          // If the same workflow_id and type appears in our list of unedited templates, update it too.
          // There's probably a more efficient way to look this up but simple for now.
          foreach ($uneditedTemplates as $uneditedTemplate) {
            if ($uneditedTemplate['workflow_id'] === $dao->workflow_id && $uneditedTemplate['type'] === $type) {
              CRM_Core_DAO::executeQuery(
                "UPDATE civicrm_msg_template SET msg_{$type} = %1 WHERE id = %2", [
                  1 => [$content, 'String'],
                  2 => [$uneditedTemplate['id'], 'Integer'],
                ]
              );
              break;
            }
          }
        }
      }
    }
    return TRUE;
  }

  /**
   * Get all the is_default templates that are the unchanged from their is_reserved counterpart, which
   * at the time this runs was the version shipped with core when it was last changed.
   *
   * This cannot be used before 5.26, as workflow_name was only added in 5.26.
   *
   * @return array
   */
  public static function getUneditedTemplates(): array {
    $templates = [];
    foreach (['html', 'text', 'subject'] as $type) {
      $dao = CRM_Core_DAO::executeQuery("
        SELECT default_template.id, default_template.workflow_id, default_template.workflow_name FROM civicrm_msg_template reserved
        LEFT JOIN civicrm_msg_template default_template
          ON reserved.workflow_id = default_template.workflow_id
        WHERE reserved.is_reserved = 1 AND default_template.is_default = 1 AND reserved.id <> default_template.id
        AND reserved.msg_{$type} = default_template.msg_{$type}
      ");
      while ($dao->fetch()) {
        // Note the same id can appear multiple times, e.g. you might change the html but not the subject.
        $templates[$dao->workflow_name . '_' . $type] = [
          'id' => $dao->id,
          'type' => $type,
          'workflow_id' => $dao->workflow_id,
          'workflow_name' => $dao->workflow_name,
        ];
      }
    }
    return $templates;
  }

}
