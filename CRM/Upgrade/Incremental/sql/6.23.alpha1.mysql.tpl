{* file to handle db changes in 6.23.alpha1 during upgrade *}

-- dev/core#6978 Replace discontinued IM providers with current ones.
-- Discontinued providers are only deleted when no IM record or saved mapping uses them.
SELECT @option_group_id_im := id FROM civicrm_option_group WHERE name = 'instant_messenger_service';

DELETE ov FROM civicrm_option_value ov
WHERE ov.option_group_id = @option_group_id_im
  AND ov.name IN ('Yahoo', 'Msn', 'Aim', 'Gtalk', 'Skype')
  AND NOT EXISTS (SELECT 1 FROM civicrm_im im WHERE im.provider_id = ov.value)
  AND NOT EXISTS (SELECT 1 FROM civicrm_mapping_field mf WHERE mf.im_provider_id = ov.value);

UPDATE civicrm_option_value
SET {localize field='label'}label = IF(label = 'Jabber', 'XMPP/Jabber', label){/localize}
WHERE option_group_id = @option_group_id_im AND name = 'Jabber';

SELECT @max_val := COALESCE(MAX(CAST(value AS UNSIGNED)), 0) FROM civicrm_option_value WHERE option_group_id = @option_group_id_im;
SELECT @max_wt := COALESCE(MAX(weight), 0) FROM civicrm_option_value WHERE option_group_id = @option_group_id_im;

INSERT INTO civicrm_option_value (option_group_id, {localize field='label'}label{/localize}, value, name, weight)
SELECT @option_group_id_im, {localize}provider.label{/localize}, @max_val + provider.position, provider.name, @max_wt + provider.position
FROM (
  SELECT 1 AS position, 'Signal' AS name, 'Signal' AS label
  UNION ALL SELECT 2, 'WhatsApp', 'WhatsApp'
  UNION ALL SELECT 3, 'Telegram', 'Telegram'
  UNION ALL SELECT 4, 'Matrix', 'Matrix'
  UNION ALL SELECT 5, 'Teams', 'Microsoft Teams'
  UNION ALL SELECT 6, 'Discord', 'Discord'
  UNION ALL SELECT 7, 'Other', '{ts escape="sql"}Other{/ts}'
) provider
WHERE NOT EXISTS (
  SELECT 1 FROM civicrm_option_value ov WHERE ov.option_group_id = @option_group_id_im AND ov.name = provider.name
);
