<?php

use Civi\Api4\PCP;

/**
 * Only the owner of a Personal Campaign Page, or an administrator, may change it.
 *
 * @group headless
 */
class CRM_PCP_Form_CampaignTest extends CiviUnitTestCase {

  private const OWNER_EMAIL = 'pcp-owner@example.org';

  public function setUp(): void {
    parent::setUp();
    $pageID = $this->createTestEntity('ContributionPage', [
      'title' => 'Campaign',
      'financial_type_id:name' => 'Donation',
    ], 'campaign')['id'];
    $otherPageID = $this->createTestEntity('ContributionPage', [
      'title' => 'Other campaign',
      'financial_type_id:name' => 'Donation',
    ], 'other')['id'];
    $profileID = $this->createTestEntity('UFGroup', ['name' => 'pcp_supporter', 'title' => 'Supporter'])['id'];
    $this->createTestEntity('UFField', [
      'uf_group_id' => $profileID,
      'field_name' => 'email',
      'label' => 'Email',
      'is_active' => TRUE,
    ]);
    $blockID = $this->createTestEntity('PCPBlock', [
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $pageID,
      'target_entity_id' => $pageID,
      'supporter_profile_id' => $profileID,
      'is_active' => TRUE,
      'owner_notify_id:name' => 'owner_chooses',
    ])['id'];
    $this->createTestEntity('PCPBlock', [
      'entity_table' => 'civicrm_contribution_page',
      'entity_id' => $otherPageID,
      'target_entity_id' => $otherPageID,
      'supporter_profile_id' => $profileID,
      'is_active' => TRUE,
      'owner_notify_id:name' => 'owner_chooses',
    ], 'other');
    $this->individualCreate(['email' => self::OWNER_EMAIL], 'owner');
    $this->createTestEntity('PCP', [
      'contact_id' => $this->ids['Contact']['owner'],
      'pcp_block_id' => $blockID,
      'page_id' => $pageID,
      'page_type' => 'contribute',
      'title' => 'Original title',
      'intro_text' => 'Original intro',
      'goal_amount' => 100,
      'status_id:name' => 'Approved',
      'is_active' => TRUE,
    ]);
  }

  public function tearDown(): void {
    $this->quickCleanup(['civicrm_pcp', 'civicrm_pcp_block', 'civicrm_uf_field', 'civicrm_uf_join', 'civicrm_uf_group', 'civicrm_contribution_page', 'civicrm_email']);
    parent::tearDown();
  }

  public function testAnonymousCannotEditPage(): void {
    $this->setAnonymous();
    $this->assertTrue($this->submitCampaign('Changed by anonymous'), 'The request was not refused');
    $this->assertSame('Original title', $this->getPCP()['title'], "An anonymous visitor changed another contact's page");
  }

  public function testOtherContactCannotEditPage(): void {
    $this->createLoggedInUser();
    $this->setPermissions(['make online contributions']);
    $this->assertTrue($this->submitCampaign('Changed by other contact'), 'The request was not refused');
    $this->assertSame('Original title', $this->getPCP()['title'], "A logged-in contact changed another contact's page");
  }

  public function testOverlongIdIsRefused(): void {
    $this->setAnonymous();
    $this->assertTrue($this->submitCampaign('Changed by anonymous', '99999999999999999999'));
  }

  public function testAnonymousDoesNotSeeOwnerProfile(): void {
    $this->setAnonymous();
    $defaults = [];
    try {
      $defaults = $this->getTestForm('CRM_PCP_Form_PCPAccount', [], $this->getAccountUrlParameters())
        ->processForm(\Civi\Test\FormWrapper::BUILT)
        ->getDefaultValues();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
    }
    $this->assertNotContains(self::OWNER_EMAIL, $defaults, "The account step showed the owner's email to an anonymous visitor");
  }

  public function testOwnerCanEditOwnPage(): void {
    $this->loginOwner();
    $this->assertFalse($this->submitCampaign('Changed by owner'));
    $this->assertSame('Changed by owner', $this->getPCP()['title']);
  }

  public function testOwnerSeesOwnProfile(): void {
    $this->loginOwner();
    $defaults = $this->getTestForm('CRM_PCP_Form_PCPAccount', [], $this->getAccountUrlParameters())
      ->processForm(\Civi\Test\FormWrapper::BUILT)
      ->getDefaultValues();
    $this->assertContains(self::OWNER_EMAIL, $defaults);
  }

  public function testAdministratorCanEditPage(): void {
    $this->createLoggedInUser();
    $this->setPermissions(['make online contributions', 'administer CiviCRM']);
    $this->assertFalse($this->submitCampaign('Changed by administrator'));
    $this->assertSame('Changed by administrator', $this->getPCP()['title']);
  }

  /**
   * Editing a page keeps the campaign it belongs to, whatever the request names.
   */
  public function testOwnerCannotMovePageToAnotherCampaign(): void {
    $this->loginOwner();
    $this->getTestForm('CRM_PCP_Form_PCPAccount', ['email-Primary' => self::OWNER_EMAIL], [
      'action' => 'update',
      'id' => $this->ids['PCP']['default'],
      'pageId' => $this->ids['ContributionPage']['other'],
      'component' => 'contribute',
    ])
      ->addSubsequentForm('CRM_PCP_Form_Campaign', $this->getCampaignValues('Changed by owner'))
      ->processForm();
    $pcp = $this->getPCP();
    $this->assertSame('Changed by owner', $pcp['title']);
    $this->assertSame($this->ids['ContributionPage']['campaign'], $pcp['page_id'], 'Editing moved the page to another campaign');
  }

  public function testOwnerCannotChangePageType(): void {
    $this->loginOwner();
    $this->assertFalse($this->submitCampaign('Changed by owner', NULL, 'event'));
    $pcp = $this->getPCP();
    $this->assertSame('Changed by owner', $pcp['title']);
    $this->assertSame('contribute', $pcp['page_type'], 'Editing changed the page type');
  }

  public function testAnonymousCannotDisablePage(): void {
    $this->setAnonymous();
    $this->runPCPAction('disable');
    $this->assertTrue($this->getPCP()['is_active'], "An anonymous visitor disabled another contact's page");
  }

  public function testOwnerCanDisableOwnPage(): void {
    $this->loginOwner();
    $this->runPCPAction('disable');
    $this->assertFalse($this->getPCP()['is_active']);
  }

  /**
   * @return bool
   *   Whether the form refused the request before it was built.
   */
  private function submitCampaign(string $title, ?string $id = NULL, string $component = 'contribute'): bool {
    try {
      $this->getTestForm('CRM_PCP_Form_Campaign', $this->getCampaignValues($title), [
        'action' => 'update',
        'id' => $id ?? $this->ids['PCP']['default'],
        'component' => $component,
      ])->processForm();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      return TRUE;
    }
    return FALSE;
  }

  private function getCampaignValues(string $title): array {
    return [
      'pcp_title' => $title,
      'pcp_intro_text' => 'Changed intro',
      'donate_link_text' => 'Donate',
      'goal_amount' => 1,
      'is_active' => 1,
    ];
  }

  private function runPCPAction(string $action): void {
    try {
      $this->getTestForm('CRM_PCP_Form_PCP', [], ['action' => $action, 'id' => $this->ids['PCP']['default']])
        ->processForm(\Civi\Test\FormWrapper::PREPROCESSED);
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
    }
  }

  private function getAccountUrlParameters(): array {
    return ['action' => 'update', 'id' => $this->ids['PCP']['default'], 'component' => 'contribute'];
  }

  private function getPCP(): array {
    return PCP::get(FALSE)->addWhere('id', '=', $this->ids['PCP']['default'])->execute()->single();
  }

  private function setAnonymous(): void {
    CRM_Core_Session::singleton()->set('userID', NULL);
    $this->setPermissions(['make online contributions', 'profile create']);
  }

  private function loginOwner(): void {
    CRM_Core_Session::singleton()->set('userID', $this->ids['Contact']['owner']);
    $this->setPermissions(['make online contributions', 'profile create']);
  }

}
