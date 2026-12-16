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
 * Test class for CRM_PCP_BAO_PCPTest BAO
 *
 * @package   CiviCRM
 * @group headless
 */
class CRM_PCP_BAO_PCPTest extends CiviUnitTestCase {

  use CRMTraits_PCP_PCPTestTrait;

  /**
   * Clean up after test.
   *
   * @throws \CRM_Core_Exception
   */
  public function tearDown(): void {
    CRM_PCP_BAO_PCP::$_pcpLinks = NULL;
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_campaign']);
    parent::tearDown();
  }

  public function testAddPCPBlock(): void {

    $params = $this->pcpBlockParams();
    $pcpBlock = CRM_PCP_BAO_PCPBlock::writeRecord($params);

    $this->assertInstanceOf('CRM_PCP_DAO_PCPBlock', $pcpBlock, 'Check for created object');
    $this->assertEquals($params['entity_table'], $pcpBlock->entity_table, 'Check for entity table.');
    $this->assertEquals($params['entity_id'], $pcpBlock->entity_id, 'Check for entity id.');
    $this->assertEquals($params['supporter_profile_id'], $pcpBlock->supporter_profile_id, 'Check for profile id .');
    $this->assertEquals($params['is_approval_needed'], $pcpBlock->is_approval_needed, 'Check for approval needed .');
    $this->assertEquals($params['is_tellfriend_enabled'], $pcpBlock->is_tellfriend_enabled, 'Check for tell friend on.');
    $this->assertEquals($params['tellfriend_limit'], $pcpBlock->tellfriend_limit, 'Check for tell friend limit .');
    $this->assertEquals($params['link_text'], $pcpBlock->link_text, 'Check for link text.');
    $this->assertEquals($params['is_active'], $pcpBlock->is_active, 'Check for is_active.');
  }

  /**
   * Basic create test.
   *
   * @throws \CRM_Core_Exception
   */
  public function testCreatePCP(): void {
    $params = $this->pcpParams();
    $pcpID = $this->createPCPBlock($params);
    $this->getAndCheck($params, $pcpID, 'Pcp');
  }

  public function testAddPCPNoStatus(): void {
    $blockParams = $this->pcpBlockParams();
    $pcpBlock = CRM_PCP_BAO_PCPBlock::writeRecord($blockParams);

    $params = $this->pcpParams();
    $params['pcp_block_id'] = $pcpBlock->id;
    unset($params['status_id']);

    $pcp = CRM_PCP_BAO_PCP::writeRecord($params);

    $this->assertInstanceOf('CRM_PCP_DAO_PCP', $pcp, 'Check for created object');
    $this->assertEquals($params['contact_id'], $pcp->contact_id, 'Check for entity table.');
    $this->assertSame(0, $pcp->status_id, 'Check for zero status when no status_id passed.');
    $this->assertEquals($params['title'], $pcp->title, 'Check for title.');
    $this->assertEquals($params['intro_text'], $pcp->intro_text, 'Check for intro_text.');
    $this->assertEquals($params['page_text'], $pcp->page_text, 'Check for page_text.');
    $this->assertEquals($params['donate_link_text'], $pcp->donate_link_text, 'Check for donate_link_text.');
    $this->assertEquals($params['is_thermometer'], $pcp->is_thermometer, 'Check for is_thermometer.');
    $this->assertEquals($params['is_honor_roll'], $pcp->is_honor_roll, 'Check for is_honor_roll.');
    $this->assertEquals($params['goal_amount'], $pcp->goal_amount, 'Check for goal_amount.');
    $this->assertEquals($params['is_active'], $pcp->is_active, 'Check for is_active.');
  }

  /**
   * Approving or rejecting a page (e.g. from the SearchKit tasks) emails the supporter.
   *
   * @throws \CRM_Core_Exception
   */
  public function testStatusChangeNotifiesSupporter(): void {
    $block = CRM_PCP_BAO_PCPBlock::writeRecord($this->pcpBlockParams());
    $pcpID = \Civi\Api4\PCP::create(FALSE)
      ->addValue('contact_id', $this->individualCreate())
      ->addValue('title', 'My PCP')
      ->addValue('page_id', $block->entity_id)
      ->addValue('pcp_block_id', $block->id)
      ->addValue('status_id:name', 'Waiting Review')
      ->execute()->first()['id'];
    // Status emails aren't sent while the site From address is the placeholder
    \Civi\Api4\SiteEmailAddress::update(FALSE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->addWhere('is_default', '=', TRUE)
      ->addValue('email', 'site@example.org')
      ->execute();
    // The status email includes a login link, which the UnitTests user system doesn't provide
    $userSystem = $this->getMockBuilder(CRM_Utils_System_UnitTests::class)
      ->onlyMethods(['getLoginURL'])
      ->getMock();
    $userSystem->method('getLoginURL')->willReturn('');
    CRM_Core_Config::singleton()->userSystem = $userSystem;
    $mut = new CiviMailUtils($this, TRUE);

    $update = fn(array $values) => \Civi\Api4\PCP::update(FALSE)->addWhere('id', '=', $pcpID)->setValues($values)->execute();

    $update(['status_id:name' => 'Approved']);
    $mut->checkMailLog(['has been approved and is now live']);
    $mut->clearMessages();

    // No email when the status doesn't change
    $update(['status_id:name' => 'Approved', 'title' => 'My PCP renamed']);
    $mut->assertMailLogEmpty();

    $update(['status_id:name' => 'Not Approved']);
    $mut->checkMailLog(['prevented us from approving the page']);
    $mut->stop();
  }

  public function testDeletePCP(): void {

    $pcp = CRM_Core_DAO::createTestObject('CRM_PCP_DAO_PCP');
    $pcpId = $pcp->id;
    CRM_PCP_BAO_PCP::deleteRecord(['id' => $pcpId]);
    $this->assertDBRowNotExist('CRM_PCP_DAO_PCP', $pcpId, 'Database check PCP deleted successfully.');
  }

  /**
   * Get getPCPDashboard info function.
   *
   * @throws \CRM_Core_Exception
   */
  public function testGetPcpDashboardInfo(): void {
    $block = CRM_PCP_BAO_PCPBlock::writeRecord($this->pcpBlockParams());
    $contactID = $this->individualCreate();
    $submitParams = [
      'id' => $block->entity_id,
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'start_date' => date('Y-m-d 00:00:00'),
      'end_date' => date('Y-m-d 00:00:00', strtotime('+8 weeks')),
    ];
    $this->callAPISuccess('ContributionPage', 'create', $submitParams);
    $contributionPage = $this->callAPISuccessGetSingle('ContributionPage', []);
    $pcpID = $this->callAPISuccess('Pcp', 'create', ['contact_id' => $contactID, 'title' => 'pcp', 'page_id' => $contributionPage['id'], 'pcp_block_id' => $block->id, 'is_active' => TRUE, 'status_id' => 'Approved'])['id'];
    $this->assertEquals([
      [],
      [
        [
          'pageTitle' => $contributionPage['title'],
          'action' => '<span><a href="/index.php?q=civicrm/pcp/info&amp;reset=1&amp;id=' . $pcpID . '&amp;component=contribute" class="action-item crm-hover-button" title=\'Copy this link to share directly with your network!\' >URL for this Page</a><a href="/index.php?q=civicrm/pcp/info&amp;action=update&amp;reset=1&amp;id=' . $pcpID . '&amp;component=contribute" class="action-item crm-hover-button" title=\'Change the content and appearance of your page\' >Edit Your Page</a></span><span class=\'btn-slide crm-hover-button\'>more<ul class=\'panel\'><li><a href="/index.php?q=civicrm/pcp/info&amp;action=browse&amp;reset=1&amp;id=' . $pcpID . '&amp;component=contribute" class="action-item crm-hover-button" title=\'Update your personal contact information\' >Update Contact Information</a></li><li><a href="/index.php?q=civicrm/pcp&amp;action=disable&amp;reset=1&amp;id=' . $pcpID . '&amp;component=contribute" class="action-item crm-hover-button" title=\'De-activate the page (you can re-activate it later)\' >Disable</a></li></ul></span>',
          'pcpId' => (string) $pcpID,
          'pcpTitle' => 'pcp',
          'pcpStatus' => 'Approved',
          'class' => '',
          'end_date' => date('Y-m-d 00:00:00', strtotime('+8 weeks')),
        ],
      ],
    ], CRM_PCP_BAO_PCP::getPcpDashboardInfo($contactID));
  }

  /**
   * Test that hook_civicrm_links is called.
   */
  public function testPcpInfoLinksHook(): void {
    Civi::dispatcher()->addListener('hook_civicrm_links', [$this, 'hookLinks']);

    // Reset the cache otherwise our hook will not be called
    CRM_PCP_BAO_PCP::$_pcpLinks = NULL;

    $block = CRM_PCP_BAO_PCPBlock::writeRecord($this->pcpBlockParams());
    $contactID = $this->individualCreate();
    $contributionPage = $this->callAPISuccessGetSingle('ContributionPage', []);
    $pcp = $this->callAPISuccess('Pcp', 'create', ['contact_id' => $contactID, 'title' => 'pcp', 'page_id' => $contributionPage['id'], 'pcp_block_id' => $block->id, 'is_active' => TRUE, 'status_id' => 'Approved']);

    $links = CRM_PCP_BAO_PCP::pcplinks($pcp['id']);

    foreach ($links['all'] as $link) {
      if ($link['name'] == 'URL for this Page') {
        $found = TRUE;
        $this->assertSame('https://civicrm.org/mih', $link['url']);
      }
    }

    $this->assertTrue($found);
  }

  /**
   * This is the listener for hook_civicrm_links
   *
   * Replaces the "URL for this Page" link by a hardcoded link.
   * This is the listener for hook_civicrm_alterReportVar
   *
   * @param \Civi\Core\Event\GenericHookEvent $e
   *   Should contain 'op', 'links', and other members corresponding
   *   to the hook parameters.
   */
  public function hookLinks(\Civi\Core\Event\GenericHookEvent $e) {
    if ($e->op == 'pcp.user.actions') {
      foreach ($e->links['all'] as $key => &$link) {
        if ($link['name'] == 'URL for this Page') {
          $e->links['all'][$key]['url'] = 'https://civicrm.org/mih';
        }
      }
    }
  }

  /**
   * Test that CRM_Contribute_BAO_Contribution::_gatherMessageValues() works
   * with PCP.
   */
  public function testGatherMessageValuesForPCP(): void {
    // set up a pcp page
    $block = CRM_PCP_BAO_PCPBlock::writeRecord($this->pcpBlockParams());
    // The owner of the pcp, who gets the soft credit
    $contact_owner = $this->individualCreate([], 0, TRUE);
    $contributionPage = $this->callAPISuccessGetSingle('ContributionPage', []);
    $pcp = $this->callAPISuccess('Pcp', 'create', [
      'contact_id' => $contact_owner,
      'title' => 'pcp',
      'page_id' => $contributionPage['id'],
      'pcp_block_id' => $block->id,
      'is_active' => TRUE,
      'status_id' => 'Approved',
    ]);

    // set up a payment processor
    $payment_processor_type = $this->callAPISuccess('PaymentProcessorType', 'get', ['name' => 'Dummy']);
    $payment_processor = $this->callAPISuccess('PaymentProcessor', 'create', [
      'name' => 'Dummy PP',
      'payment_processor_type_id' => $payment_processor_type['id'],
      'class_name' => $payment_processor_type['values'][$payment_processor_type['id']]['class_name'],
    ]);

    // create a contribution with the pcp soft credit
    $contact_contributor = $this->individualCreate([], 1, TRUE);
    $address = $this->callAPISuccess('address', 'create', [
      'address_name' => "Giver {$contact_contributor}",
      'street_address' => '123 Main St.',
      'location_type_id' => 'Billing',
      'is_billing' => 1,
      'contact_id' => $contact_contributor,
    ]);
    $contribution = $this->callAPISuccess('Contribution', 'create', [
      'contact_id' => $contact_contributor,
      'address_id' => $address['id'],
      'total_amount' => 10,
      'receive_date' => date('YmdHis'),
      'financial_type_id' => 'Donation',
      'payment_processor' => $payment_processor['id'],
      'payment_instrument_id' => 'Credit Card',
    ]);
    $contribution_soft = $this->callAPISuccess('ContributionSoft', 'create', [
      'contribution_id' => $contribution['id'],
      'amount' => 10,
      'contact_id' => $contact_owner,
      'pcp_id' => $pcp['id'],
      'pcp_display_in_roll' => 1,
      'pcp_roll_nickname' => "Giver {$contact_contributor}",
      'soft_credit_type_id' => 'pcp',
    ]);

    // Retrieve it using BAO so we can call gatherMessageValues
    $contribution_bao = new CRM_Contribute_BAO_Contribution();
    $contribution_bao->id = $contribution['id'];
    $contribution_bao->find(TRUE);

    $contribution_bao->_component = 'contribute';

    // call and check result. $values has to be defined since it's pass-by-ref.
    $values = [
      'receipt_from_name' => 'CiviCRM Fundraising Dept.',
      'receipt_from_email' => 'donationFake@civicrm.org',
      'contribution_status' => 'Completed',
    ];
    $gathered_values = $contribution_bao->_gatherMessageValues($values, NULL, NULL);

    $this->assertEquals([
      'receipt_from_name' => 'CiviCRM Fundraising Dept.',
      'receipt_from_email' => 'donationFake@civicrm.org',
      'contribution_status' => 'Completed',
      'title' => 'Contribution',
    ], $gathered_values);
  }

}
