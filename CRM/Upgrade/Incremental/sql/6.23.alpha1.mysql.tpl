{* file to handle db changes in 6.23.alpha1 during upgrade *}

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

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/reltype%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system,administer payment processors,manage event profiles',
    `permission_operator` = 'OR'
WHERE `name` = 'Administer'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM,administer payment processors';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,manage event profiles',
    `permission_operator` = 'OR'
WHERE `name` = 'Customize Data and Screens'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/options/subtype%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/custom/group%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data,manage event profiles',
    `permission_operator` = 'OR'
WHERE `url` LIKE 'civicrm/admin/uf/group%'
  AND `permission` = 'administer CiviCRM';
