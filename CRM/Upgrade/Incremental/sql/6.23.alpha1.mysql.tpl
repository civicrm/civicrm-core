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
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system,administer payment processors,manage event profiles,edit message templates,edit user-driven message templates,edit system workflow message templates,administer CiviCampaign,administer CiviCase,administer Reports',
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

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE (
  `url` LIKE 'civicrm/admin/options?%'
  OR `url` LIKE 'civicrm/admin/options&%'
  OR `url` = 'civicrm/admin/options'
  OR (`name` = 'Dropdown Options' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/options/activity_type%'
  OR `url` LIKE 'civicrm/admin/options/gender%'
  OR `url` LIKE 'civicrm/admin/options/individual_prefix%'
  OR `url` LIKE 'civicrm/admin/options/individual_suffix%'
  OR `url` LIKE 'civicrm/admin/options/website_type%'
  OR `url` LIKE 'civicrm/admin/options/instant_messenger_service%'
  OR `url` LIKE 'civicrm/admin/options/mobile_provider%'
  OR `url` LIKE 'civicrm/admin/options/phone_type%'
  OR `url` LIKE 'civicrm/admin/options/preferred_communication_method%'
  OR `url` LIKE 'civicrm/admin/options/communication_style%'
  OR `url` LIKE 'civicrm/admin/options/email_greeting%'
  OR `url` LIKE 'civicrm/admin/options/postal_greeting%'
  OR `url` LIKE 'civicrm/admin/options/addressee%'
  OR `url` LIKE 'civicrm/admin/options/languages%'
  OR `url` LIKE 'civicrm/admin/options/grant_type%'
)
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system,edit message templates,edit user-driven message templates,edit system workflow message templates',
    `permission_operator` = 'OR'
WHERE `name` = 'Communications'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system',
    `permission_operator` = 'OR'
WHERE `name` = 'Localization'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM,administer CiviCRM data,administer CiviCRM system,administer payment processors',
    `permission_operator` = 'OR'
WHERE `name` = 'System Settings'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCRM,administer payment processors';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/options/wordreplacements%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/locationType%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/setting/preferences/display%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/setting/search%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/setting/preferences/date%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/setting/preferences/address%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/menu%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/mapping%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/domain%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/scheduleReminders%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/labelFormats%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/pdfFormats%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'edit message templates,edit user-driven message templates,edit system workflow message templates',
    `permission_operator` = 'OR'
WHERE `url` LIKE 'civicrm/admin/messageTemplates%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE (
  `url` LIKE 'civicrm/admin/options/site_email_address%'
  OR `url` LIKE 'civicrm/admin/options/from_email%'
)
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/extensions%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/job%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/smtp%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/sms/provider%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/options/safe_file_extension%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/component%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/debug%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/path%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/url%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/uf%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/mapping%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/misc%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/preferences/multisite%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/localization%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCRM system'
WHERE `url` LIKE 'civicrm/admin/setting/date%'
  AND `permission` = 'administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer CiviCampaign',
    `permission_operator` = ''
WHERE `name` = 'CiviCampaign'
  AND `url` IS NULL
  AND `permission` = 'administer CiviCampaign,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data'
WHERE (
  (`name` = 'CiviContribute' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/contribute?%'
  OR `url` LIKE 'civicrm/admin/contribute&%'
  OR `url` LIKE 'civicrm/admin/contribute/add%'
  OR `url` LIKE 'civicrm/admin/contribute/managePremiums%'
  OR `url` LIKE 'civicrm/admin/financial/financialType%'
  OR `url` LIKE 'civicrm/admin/contribute/contributionType%'
  OR `url` LIKE 'civicrm/admin/financial/financialAccount%'
  OR `url` LIKE 'civicrm/admin/options/payment_instrument%'
  OR `url` LIKE 'civicrm/admin/options/accept_creditcard%'
  OR `url` LIKE 'civicrm/admin/options/soft_credit_type%'
  OR `url` LIKE 'civicrm/admin/pcp%'
)
  AND `permission` = 'access CiviContribute,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/pcp%'
  AND `permission` = 'access CiviEvent,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute,administer CiviCRM data',
    `permission_operator` = 'AND'
WHERE `url` LIKE 'civicrm/admin/setting/preferences/contribute%'
  AND `permission` IN ('administer CiviCRM', 'access CiviContribute,administer CiviCRM');

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,administer CiviCRM data'
WHERE (
  (`name` = 'CiviEvent' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/badgelayout%'
  OR `url` LIKE 'civicrm/admin/options/event_badge%'
  OR `url` LIKE 'civicrm/admin/participant_status%'
  OR `url` LIKE 'civicrm/admin/options/event_type%'
  OR `url` LIKE 'civicrm/admin/options/participant_role%'
  OR `url` LIKE 'civicrm/admin/options/participant_listing%'
  OR `url` LIKE 'civicrm/admin/options/conference_slot%'
  OR `url` LIKE 'civicrm/admin/setting/preferences/event%'
)
  AND `permission` = 'access CiviEvent,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM system'
WHERE (
  (`name` = 'CiviMail' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/mailSettings%'
  OR `url` LIKE 'civicrm/admin/mail?%'
  OR `url` LIKE 'civicrm/admin/mail&%'
  OR `url` = 'civicrm/admin/mail'
  OR `url` LIKE 'civicrm/admin/setting/preferences/mailing%'
)
  AND `permission` = 'access CiviMail,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMember,administer CiviCRM data'
WHERE (
  (`name` = 'CiviMember' AND `url` IS NULL)
  OR `url` LIKE 'civicrm/admin/member/membershipType%'
  OR `url` LIKE 'civicrm/admin/member/membershipStatus%'
  OR `url` LIKE 'civicrm/admin/setting/preferences/member%'
)
  AND `permission` = 'access CiviMember,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'administer Reports',
    `permission_operator` = ''
WHERE `name` = 'CiviReport'
  AND `url` IS NULL
  AND `permission` = 'access CiviReport,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviContribute',
    `permission_operator` = ''
WHERE `url` LIKE 'civicrm/admin/price%'
  AND `permission` = 'access CiviContribute,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent',
    `permission_operator` = ''
WHERE `url` LIKE 'civicrm/admin/price%'
  AND `permission` IN ('access CiviEvent,administer CiviCRM', 'access CiviEvent,edit all events');

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMember',
    `permission_operator` = ''
WHERE `url` LIKE 'civicrm/admin/price%'
  AND `permission` = 'access CiviMember,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviEvent,edit all events'
WHERE `url` LIKE 'civicrm/admin/eventTemplate%'
  AND `permission` = 'access CiviEvent,administer CiviCRM';

UPDATE `civicrm_navigation`
SET `permission` = 'access CiviMail,administer CiviCRM data'
WHERE `url` LIKE 'civicrm/admin/component%'
  AND `permission` = 'access CiviMail,administer CiviCRM';
