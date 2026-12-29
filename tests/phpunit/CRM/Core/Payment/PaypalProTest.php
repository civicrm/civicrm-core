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
 * Class CRM_Core_Payment_PaypalPro
 * @group headless
 */
class CRM_Core_Payment_PaypalProTest extends CiviUnitTestCase {

  use CRM_Core_Payment_PaypalProTrait;

  /**
   * @throws \CRM_Core_Exception
   */
  public function setUp(): void {
    parent::setUp();
    $this->createPaypalProProcessor();

    $this->processor = Civi\Payment\System::singleton()->getById($this->ids['PaymentProcessor']['paypal_pro']);
  }

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    $this->quickCleanup(['civicrm_campaign']);
    parent::tearDown();
  }

  /**
   * Test doing a one-off payment.
   *
   * @throws \Civi\Payment\Exception\PaymentProcessorException
   * @throws \CRM_Core_Exception
   */
  public function testSinglePayment(): void {
    $this->setupMockHandler();
    $params = $this->getBillingParams();
    $params['amount'] = 5.24;
    $params['currency'] = 'USD';
    $params['invoiceID'] = 'xyz';
    $params['ip_address'] = '127.0.0.1';
    foreach ($params as $key => $value) {
      // Paypal is super special and requires this. Leaving out of the more generic
      // get billing params for now to make it more obvious.
      // When/if PropertyBag supports all the params paypal needs we can convert & simplify this.
      $params[str_replace('-' . $this->getLocationTypeID('Billing'), '', str_replace('billing_', '', $key))] = $value;
    }
    $params['state_province'] = 'IL';
    $params['country'] = 'US';
    $this->processor->doPayment($params);
    $this->assertEquals($this->getExpectedSinglePaymentRequests(), $this->getRequestBodies());
  }

  /**
   * Updating billing details sends the country code and postal code in the right fields.
   *
   * @throws \Civi\Payment\Exception\PaymentProcessorException
   */
  public function testUpdateSubscriptionBillingInfo(): void {
    $this->createMockHandler(['TIMESTAMP=2026%2d12%2d29T04%3a05%3a11Z&ACK=Success&VERSION=3&PROFILEID=I%2dABC123']);
    $this->setUpClientWithHistoryContainer();
    $this->processor->setGuzzleClient($this->getGuzzleClient());
    $message = '';
    $this->assertTrue($this->processor->updateSubscriptionBillingInfo($message, [
      'subscriptionId' => 'I-ABC123',
      'amount' => 10,
      'credit_card_type' => 'Visa',
      'credit_card_number' => '4444333322221111',
      'month' => 8,
      'year' => 2032,
      'cvv2' => '123',
      'first_name' => 'John',
      'last_name' => "O'Connor",
      'street_address' => '8 Hobbitton Road',
      'city' => 'The Shire',
      'state_province' => 'Illinois',
      'postal_code' => '5010',
      'country_id' => 1228,
      'country' => 'United States',
    ]));
    $request = [];
    parse_str($this->getRequestBodies()[0], $request);
    $this->assertSame('US', $request['COUNTRYCODE']);
    $this->assertSame('5010', $request['ZIP']);
  }

  /**
   * Get some basic billing parameters.
   *
   * These are what are entered by the form-filler.
   *
   * @return array
   */
  protected function getBillingParams(): array {
    $billingLocationTypeID = $this->getLocationTypeID('Billing');
    return [
      'billing_first_name' => 'John',
      'billing_middle_name' => '',
      'billing_last_name' => "O'Connor",
      "billing_street_address-$billingLocationTypeID" => '8 Hobbitton Road',
      "billing_city-$billingLocationTypeID" => 'The Shire',
      "billing_state_province_id-$billingLocationTypeID" => 1012,
      "billing_postal_code-$billingLocationTypeID" => 5010,
      "billing_country_id-$billingLocationTypeID" => 1228,
      'credit_card_number' => '4444333322221111',
      'cvv2' => '123',
      'credit_card_exp_date' => [
        'M' => 9,
        'Y' => 2025,
      ],
      'credit_card_type' => 'Visa',
      'year' => 2022,
      'month' => 10,
    ];
  }

}
