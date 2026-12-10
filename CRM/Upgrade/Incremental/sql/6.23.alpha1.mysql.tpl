{* file to handle db changes in 6.23.alpha1 during upgrade *}

-- Ensure OptionValue boolean columns contain no NULLs before making them NOT NULL
UPDATE `civicrm_option_value` SET `is_default` = 0 WHERE `is_default` IS NULL;
UPDATE `civicrm_option_value` SET `is_optgroup` = 0 WHERE `is_optgroup` IS NULL;
UPDATE `civicrm_option_value` SET `is_reserved` = 0 WHERE `is_reserved` IS NULL;
UPDATE `civicrm_option_value` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_contribution_page` SET `is_partial_payment` = 0 WHERE `is_partial_payment` IS NULL;
UPDATE `civicrm_custom_field` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_extension` SET `is_active` = 0 WHERE `is_active` IS NULL;
UPDATE `civicrm_membership_type` SET `is_active` = 0 WHERE `is_active` IS NULL;

UPDATE `civicrm_navigation`
SET `permission` = 'administer payment processors'
WHERE `url` LIKE 'civicrm/admin/paymentProcessor%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer payment processors',
    `permission_operator` = 'OR'
WHERE `name` IN ('Administer', 'System Settings')
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM';

-- Headers, Footers, and Automated Messages: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/component?reset=1'
  AND `permission` = 'access CiviMail,administer CiviCRM';
