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

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */
class CRM_Utils_VersionCheck {

  /**
   * @var string
   */
  public $pingbackUrl = 'https://latest.civicrm.org/stable.php?format=summary';

  /**
   * Pingback params
   *
   * @var array
   */
  protected $stats = [];


  protected Client $client;

  public function __construct(?Client $client = NULL) {
    $this->client = ($client ?? \CRM_Utils_Http::getGuzzleClient());
  }

  /**
   * @return array|NULL
   *   message: string
   *   title: string
   *   severity: string
   *     Ex: 'info', 'notice', 'warning', 'critical'.
   */
  public static function getMessages(): ?array {
    return (new self())->getOrFetch();
  }

  public static function clearCache(): void {
    (new self())->clear();
  }

  public function clear(): void {
    $this->collectVersionInfo();
    $cacheKey = $this->getCacheKey();
    Civi::cache('long')->delete($cacheKey);
  }

  protected function getOrFetch(): ?array {
    $this->collectVersionInfo();
    $cacheKey = $this->getCacheKey();

    // see if we have cached messages
    $messages = Civi::cache('long')->get($cacheKey);

    if (!is_array($messages)) {
      $this->collectStats();

      try {
        $messages = $this->fetch();
      }
      catch (\Throwable $e) {
        \Civi::log()->error('Version check failure: ' . $e->getMessage());
        throw $e;
      }

      // cache for 12 hours keyed by version info hash
      \Civi::cache('long')->set($cacheKey, $messages, \DateInterval::createFromDateString('12 hours'));
    }

    return $messages;
  }

  private function getCacheKey(): string {
    $includedKeys = ['version', 'extensions', 'PHP', 'MySQL', 'Smarty'];
    $cacheKeyParams = array_intersect_key($this->stats, array_flip($includedKeys));
    return "versioncheck_" . md5(json_encode($cacheKeyParams));
  }

  /**
   * Collect info about the site to be sent as pingback data.
   */
  private function collectVersionInfo(): void {
    $localVersion = CRM_Utils_System::version();

    // Calorie-free pingback for alphas
    $this->stats['version'] = $localVersion;

    // Non-alpha versions get the full treatment
    if ($localVersion && !strpos($localVersion, 'alpha')) {
      $config = CRM_Core_Config::singleton();
      $this->stats += [
        'uf' => $config->userFramework,
        'ufv' => $config->userSystem->getVersion(),
        'PHP' => phpversion(),
        'MySQL' => CRM_Core_DAO::singleValueQuery('SELECT VERSION()'),
        'Smarty' => CRM_Core_Smarty::singleton()->getVersion(),
      ];

      $this->getExtensionVersions();
    }
  }

  /**
   * Collect the site statistics which are sent along with the version info.
   */
  private function collectStats() {
    $localVersion = CRM_Utils_System::version();

    // Alpha versions don't report stats
    if (strpos($localVersion, 'alpha')) {
      return;
    }

    $settings = Civi::settings();
    $this->stats += [
      'sid' => $settings->get('site_id'),
      'environment' => $settings->get('environment'),
      'lang' => $settings->get('lcMessages'),
      'co' => $settings->get('defaultContactCountry'),
      'communityMessagesUrl' => $settings->get('communityMessagesUrl'),
    ];

    $this->getDomainStats();
    $this->getPayProcStats();
    $this->getEntityStats();
  }

  /**
   * Get active payment processor types.
   */
  private function getPayProcStats() {
    $dao = new CRM_Financial_DAO_PaymentProcessor();
    $dao->is_active = 1;
    $dao->find();
    $ppTypes = [];

    // Get title for all processor types
    // FIXME: This should probably be getName, but it has always returned translated label so we stick with that for now as it would affect stats
    while ($dao->fetch()) {
      $ppTypes[] = CRM_Core_PseudoConstant::getLabel('CRM_Financial_BAO_PaymentProcessor', 'payment_processor_type_id', $dao->payment_processor_type_id);
    }
    // add the .-separated list of the processor types
    $this->stats['PPTypes'] = implode(',', array_unique($ppTypes));
  }

  /**
   * Fetch counts from entity tables.
   * Add info to the 'entities' array
   */
  private function getEntityStats() {
    // FIXME hardcoded list = bad
    $tables = [
      'CRM_Activity_DAO_Activity' => NULL,
      'CRM_Case_DAO_Case' => 'is_deleted = 0',
      'CRM_Contact_DAO_Contact' => 'is_deleted = 0',
      'CRM_Contact_DAO_Relationship' => NULL,
      'CRM_Campaign_DAO_Campaign' => NULL,
      'CRM_Contribute_DAO_Contribution' => 'is_test = 0',
      'CRM_Contribute_DAO_ContributionPage' => 'is_active = 1',
      'CRM_Contribute_DAO_ContributionProduct' => NULL,
      'CRM_Contribute_DAO_Widget' => 'is_active = 1',
      'CRM_Core_DAO_Discount' => NULL,
      'CRM_Price_DAO_PriceSetEntity' => NULL,
      'CRM_Core_DAO_UFGroup' => 'is_active = 1',
      'CRM_Event_DAO_Event' => 'is_active = 1',
      'CRM_Event_DAO_Participant' => 'is_test = 0',
      'CRM_Friend_DAO_Friend' => 'is_active = 1',
      'CRM_Grant_DAO_Grant' => NULL,
      'CRM_Mailing_DAO_Mailing' => 'is_completed = 1',
      'CRM_Member_DAO_Membership' => 'is_test = 0',
      'CRM_Member_DAO_MembershipBlock' => 'is_active = 1',
      'CRM_Pledge_DAO_Pledge' => 'is_test = 0',
      'CRM_Pledge_DAO_PledgeBlock' => NULL,
      'CRM_Mailing_Event_DAO_MailingEventDelivered' => NULL,
    ];
    // Provide continuity in wire format.
    $compat = ['MailingEventDelivered' => 'Delivered'];
    foreach ($tables as $daoName => $where) {
      if (class_exists($daoName)) {
        $short_name = substr($daoName, strrpos($daoName, '_') + 1);
        if (empty($where)) {
          $this->stats['entities'][] = [
            'name' => $compat[$short_name] ?? $short_name,
            'size' => CRM_Core_BAO_SchemaHandler::getRowCountForTable(CRM_Core_DAO_AllCoreTables::getTableForClass($daoName)),
          ];
        }
        else {
          /** @var \CRM_Core_DAO $dao */
          $dao = new $daoName();
          if ($where) {
            $dao->whereAdd($where);
          }
          $this->stats['entities'][] = [
            'name' => $compat[$short_name] ?? $short_name,
            'size' => $dao->count(),
          ];
        }
      }
    }
  }

  /**
   * Fetch stats about enabled components/extensions
   * Add info to the 'extensions' array
   */
  private function getExtensionVersions() {
    // Core components
    foreach (Civi::settings()->get('enable_components') as $comp) {
      $this->stats['extensions'][] = [
        'name' => 'org.civicrm.component.' . strtolower($comp),
        'enabled' => 1,
        'version' => $this->stats['version'],
      ];
    }
    // Contrib extensions
    $mapper = CRM_Extension_System::singleton()->getMapper();
    $dao = new CRM_Core_DAO_Extension();
    $dao->find();
    while ($dao->fetch()) {
      $info = $mapper->keyToInfo($dao->full_name);
      $this->stats['extensions'][] = [
        'name' => $dao->full_name,
        'enabled' => $dao->is_active,
        'version' => $info->version ?? NULL,
      ];
    }
  }

  /**
   * Fetch stats about domain and add to 'stats' array.
   */
  private function getDomainStats() {
    // Start with default value NULL, then check to see if there's a better
    // value to be had.
    $this->stats['domain_isoCode'] = NULL;
    $params = [
      'id' => CRM_Core_Config::domainID(),
    ];
    $domain_result = civicrm_api3('domain', 'getsingle', $params);
    if (!empty($domain_result['contact_id'])) {
      $address_params = [
        'contact_id' => $domain_result['contact_id'],
        'is_primary' => 1,
        'sequential' => 1,
      ];
      $address_result = civicrm_api3('address', 'get', $address_params);
      if ($address_result['count'] == 1 && !empty($address_result['values'][0]['country_id'])) {
        $country_params = [
          'id' => $address_result['values'][0]['country_id'],
        ];
        $country_result = civicrm_api3('country', 'getsingle', $country_params);
        if (!empty($country_result['iso_code'])) {
          $this->stats['domain_isoCode'] = $country_result['iso_code'];
        }
      }
    }
  }

  /**
   * Send the request to civicrm.org
   */
  private function fetch(): array {
    $request = new Request('POST', $this->pingbackUrl, [
      'Content-Type' => 'application/x-www-form-urlencoded',
    ], http_build_query($this->stats));
    $response = $this->client->send($request);

    if ($response->getStatusCode() >= 400) {
      throw new \CRM_Core_Exception("Error fetching version check from " . $this->pingbackUrl);
    }
    $body = $response->getBody()->getContents();

    $messages = json_decode($body, TRUE);

    if (!is_array($messages)) {
      throw new \CRM_Core_Exception("Error parsing version check response from " . $this->pingbackUrl);
    }

    return $messages;
  }

}
