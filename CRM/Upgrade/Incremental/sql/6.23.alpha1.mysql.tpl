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

-- Mail Accounts: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM system'
WHERE (
  (`name` = 'CiviMail' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/mailSettings%'
)
  AND `permission` = 'access CiviMail,administer CiviCRM';

-- Event Templates: menu items use the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,view event info,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` = 'civicrm/admin/eventTemplate?reset=1'
  AND `permission` IN ('access CiviEvent,edit all events', 'access CiviEvent,administer CiviCRM');

-- Membership Types: menu item uses the same permissions as the screen (where not customised).
UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMember,administer CiviCRM data'
WHERE `url` = 'civicrm/admin/member/membershipType?reset=1'
  AND `permission` = 'access CiviMember,administer CiviCRM';
