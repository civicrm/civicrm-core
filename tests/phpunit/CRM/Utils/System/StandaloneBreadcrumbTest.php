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
 * @group headless
 */
class CRM_Utils_System_StandaloneBreadcrumbTest extends CiviUnitTestCase {

  public function tearDown(): void {
    unset($_REQUEST['mid'], $_REQUEST['cid']);
    \Civi::$statics[CRM_Utils_System_Standalone::class]['breadcrumb'] = [];
    parent::tearDown();
  }

  public function testAppendBreadCrumbSubstitutesIdTokens(): void {
    $_REQUEST['mid'] = '2';
    $_REQUEST['cid'] = '3';
    $this->assertSame([
      '/civicrm/mailing/report?reset=1&amp;mid=2',
      '/civicrm/contact/view?reset=1&amp;cid=3',
    ], $this->appendBreadCrumbUrls([
      '/civicrm/mailing/report?reset=1&amp;mid=%%mid%%',
      '/civicrm/contact/view?reset=1&amp;cid=%%cid%%',
    ]));
  }

  public function testAppendBreadCrumbIgnoresNonPositiveIds(): void {
    $_REQUEST['mid'] = '2"><script>alert(1)</script>';
    $_REQUEST['cid'] = '0';
    $urls = [
      '/civicrm/mailing/report?reset=1&amp;mid=%%mid%%',
      '/civicrm/contact/view?reset=1&amp;cid=%%cid%%',
    ];
    $this->assertSame($urls, $this->appendBreadCrumbUrls($urls));
  }

  private function appendBreadCrumbUrls(array $urls): array {
    (new CRM_Utils_System_Standalone())->resetBreadCrumb();
    $crumbs = array_map(fn($url) => ['title' => 'Crumb', 'url' => $url], $urls);
    (new CRM_Utils_System_Standalone())->appendBreadCrumb($crumbs);
    return array_column(\Civi::$statics[CRM_Utils_System_Standalone::class]['breadcrumb'], 'url');
  }

}
