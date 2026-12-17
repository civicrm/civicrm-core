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

/**
 * Page for displaying Administer CiviCRM Control Panel.
 */
class CRM_Admin_Page_Admin extends CRM_Core_Page {

  /**
   * Extra admin panel items not defined via menu XML.
   */
  private static function getExtraItems(): array {
    $items = [
      'Customize Data and Screens' => [
        'CustomData' => [
          'title' => ts('Custom Fields'),
          'desc' => ts('Configure custom fields to collect and store custom data which is not included in the standard CiviCRM forms.'),
          'url' => 'civicrm/admin/custom/group',
        ],
        'Profiles' => [
          'title' => ts('Profiles'),
          'desc' => ts('Profiles allow you to aggregate groups of fields and include them in your site as input forms, contact display pages, and search and listings features.'),
          'url' => 'civicrm/admin/uf/group',
        ],
        'ContactTypes' => [
          'title' => ts('Contact Types'),
          'desc' => ts('Administer contact types and sub-types'),
          'url' => 'civicrm/admin/options/subtype',
        ],
        'DatePreferences' => [
          'title' => ts('Date Preferences'),
          'desc' => NULL,
          'url' => 'civicrm/admin/setting/preferences/date',
        ],
        'LocationTypes' => [
          'title' => ts('Location Types (Home, Work...)'),
          'desc' => ts('Options for categorizing contact addresses and phone numbers (e.g. Home, Work, Billing, etc.).'),
          'url' => 'civicrm/admin/locationType',
        ],
        'RelationshipTypes' => [
          'title' => ts('Relationship Types'),
          'desc' => ts('Contacts can be linked to each other through Relationships (e.g. Spouse, Employer, etc.). Define the types of relationships you want to record here.'),
          'url' => 'civicrm/admin/reltype',
        ],
        'PriceSets' => [
          'title' => ts('Price Sets'),
          'desc' => ts('Price sets allow you to offer multiple options with associated fees (e.g. pre-conference workshops, additional meals, etc.). Configure Price Sets for events which need more than a single set of fee levels.'),
          'url' => 'civicrm/admin/price',
        ],
      ],
      'System Settings' => [
        'Mappings' => [
          'title' => ts('Import/Export Mappings'),
          'desc' => ts('Import and Export mappings allow you to easily run the same job multiple times. This option allows you to rename or delete existing mappings.'),
          'url' => 'civicrm/admin/mapping',
        ],
        'PaymentProcessors' => [
          'title' => ts('Payment Processors'),
          'desc' => ts('Payment Processor setup for CiviCRM transactions'),
          'url' => 'civicrm/admin/paymentProcessor',
        ],
        'ScheduledJobs' => [
          'title' => ts('Scheduled Jobs'),
          'desc' => ts('Managing periodically running tasks.'),
          'url' => 'civicrm/admin/job',
        ],
      ],
      'CiviMail' => [
        'MailingComponents' => [
          'title' => ts('Headers, Footers, and Automated Messages'),
          'desc' => ts('Configure the header and footer used for mailings. Customize the content of automated Subscribe, Unsubscribe, Resubscribe and Opt-out messages.'),
          'url' => 'civicrm/admin/component',
        ],
        'MailAccounts' => [
          'title' => ts('Mail Accounts'),
          'desc' => ts('List email accounts.'),
          'url' => 'civicrm/admin/mailSettings',
        ],
      ],
      'CiviEvent' => [
        'EventTemplates' => [
          'title' => ts('Event Templates'),
          'desc' => ts('Administrators can create Event Templates - which are basically master event records pre-filled with default values'),
          'url' => 'civicrm/admin/eventTemplate',
        ],
        'BadgeLayouts' => [
          'title' => ts('Event Name Badge Layouts'),
          'desc' => ts('Configure name badge layouts for event participants, including logos and what data to include on the badge.'),
          'url' => 'civicrm/admin/badgelayout',
        ],
        'PersonalCampaignPages' => [
          'title' => ts('Personal Campaign Pages'),
          'desc' => ts('View and manage existing personal campaign pages.'),
          'url' => 'civicrm/admin/pcp',
        ],
      ],
      'CiviMember' => [
        'MembershipTypes' => [
          'title' => ts('Membership Types'),
          'desc' => ts("Define the types of memberships you want to offer. For each type, you can specify a 'name' (Gold Member, Honor Society Member...), a description, duration, and a minimum fee."),
          'url' => 'civicrm/admin/member/membershipType',
        ],
        'MembershipStatus' => [
          'title' => ts('Membership Status Rules'),
          'desc' => ts("Status 'rules' define the current status for a membership based on that membership's start and end dates. You can adjust the default status options and rules as needed to meet your needs."),
          'url' => 'civicrm/admin/member/membershipStatus',
        ],
      ],
      'CiviContribute' => [
        'ManagePremiums' => [
          'title' => ts('Manage Premiums'),
          'desc' => ts('CiviContribute allows you to configure any number of Premiums which can be offered to contributors as incentives / thank-you gifts. Define the premiums you want to offer here.'),
          'url' => 'civicrm/admin/contribute/managePremiums',
        ],
        'FinancialTypes' => [
          'title' => ts('Financial Types'),
          'desc' => ts('Financial types are used to categorize contributions for reporting and accounting purposes. These are also referred to as Funds.'),
          'url' => 'civicrm/admin/financial/financialType',
        ],
        'FinancialAccounts' => [
          'title' => ts('Financial Accounts'),
          'desc' => NULL,
          'url' => 'civicrm/admin/financial/financialAccount',
        ],
        'PersonalCampaignPages' => [
          'title' => ts('Personal Campaign Pages'),
          'desc' => ts('View and manage existing personal campaign pages.'),
          'url' => 'civicrm/admin/pcp',
        ],
      ],
    ];
    // The SMS Providers screen is in the civi_sms extension, which can be disabled.
    if (CRM_Extension_System::singleton()->getMapper()->isActiveModule('civi_sms')) {
      $items['System Settings']['SmsProviders'] = [
        'title' => ts('Sms Providers'),
        'desc' => ts('To configure a sms provider'),
        'url' => 'civicrm/admin/sms/provider',
      ];
    }
    foreach ($items as &$groupItems) {
      foreach ($groupItems as $id => &$item) {
        $item['url'] = CRM_Utils_System::url($item['url'], NULL, FALSE, NULL, TRUE, FALSE, TRUE);
        $item += [
          'id' => $id,
          'icon' => NULL,
          'extra' => NULL,
        ];
      }
    }
    return $items;
  }

  /**
   * Run page.
   *
   * @return string
   */
  public function run() {
    Civi::resources()->addStyleFile('civicrm', 'css/admin.css');

    $groups = [
      'Customize Data and Screens' => ts('Customize Data and Screens'),
      'Communications' => ts('Communications'),
      'Localization' => ts('Localization'),
      'Users and Permissions' => ts('Users and Permissions'),
      'System Settings' => ts('System Settings'),
    ];

    foreach (CRM_Core_Component::getEnabledComponents() as $comp) {
      $groups[$comp->info['name']] = $comp->info['translatedName'];
    }

    $values = CRM_Core_Menu::getAdminLinks();
    $extraItems = self::getExtraItems();

    foreach ($groups as $group => $title) {
      $groupId = str_replace(' ', '_', $group);
      $fields = array_merge($values[$group]['fields'] ?? [], $extraItems[$group] ?? []);
      $adminPanel[$groupId] = array_merge($values[$group] ?? [], ['title' => $title, 'fields' => $fields]);
    }

    CRM_Utils_Hook::alterAdminPanel($adminPanel);
    foreach ($adminPanel as $groupId => $group) {
      if (empty($group['fields'])) {
        // This is done here to give the hook a chance to edit the section.
        unset($adminPanel[$groupId]);
      }
    }
    $this->assign('adminPanel', $adminPanel);
    return parent::run();
  }

}
