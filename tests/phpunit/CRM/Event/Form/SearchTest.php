<?php

use Civi\Api4\Order;

/**
 * @group headless
 */
class CRM_Event_Form_SearchTest extends CiviUnitTestCase {
  use CRMTraits_Financial_PriceSetTrait;

  public function setUp(): void {
    parent::setUp();
    $individualID = $this->individualCreate();
    $event = $this->eventCreatePaid();
    $this->createPriceSet('price_set_test', [], ['html_type' => 'Radio'], [
      1 => ['label' => 'Radio Label A (inc. GST)', 'name' => 'Radio Label A', 'amount' => 100],
      2 => ['label' => 'Radio Label B (inc. GST)', 'name' => 'Radio Label B', 'amount' => 200],
    ]);
    $this->addPriceSetToEntity('civicrm_event', $event['id'], $this->ids['PriceSet']['price_set_test']);

    Order::create()
      ->setContributionValues(['contact_id' => $individualID, 'financial_type_id:name' => 'Event Fee'])
      ->addLineItem([
        'entity_table' => 'civicrm_participant',
        'price_field_value_id' => $this->ids['PriceFieldValue']['price_set_test_1'],
        'entity_id.event_id'  => $event['id'],
        'entity_id.status_id.name' => 'Registered',
        'entity_id.register_date' => 'now',
      ]
    )->execute();
  }

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  /**
   * Test that search form returns correct number of rows for complex regex
   * filters.
   */
  public function testSearch(): void {
    $this->getTestForm('CRM_Event_Form_Search', [
      'participant_test' => 0,
      'participant_fee_id' => [$this->ids['PriceFieldValue']['price_set_test_1']],
      'radio_ts' => 'ts_all',
    ])->processForm();
    $rows = $this->getValueSetOnForm('rows');
    $this->assertCount(1, $rows, 'Exactly one row should be returned for given price field value.');
  }

  /**
   * Confirm that even tho we have changed the label for the price field value the query still works.
   */
  public function testSearchWithPriceLabelChange(): void {
    $this->callAPISuccess('PriceFieldValue', 'create', [
      'label' => 'Radio Label C',
      'id' => $this->ids['PriceFieldValue']['price_set_test_1'],
    ]);
    $this->getTestForm('CRM_Event_Form_Search', [
      'participant_test' => 0,
      'participant_fee_id' => [$this->ids['PriceFieldValue']['price_set_test_1']],
      'radio_ts' => 'ts_all',
    ])->processForm();
    $rows = $this->getValueSetOnForm('rows');
    $this->assertCount(1, $rows, 'Exactly one row should be returned for given price field value.');
  }

  /**
   * Test setDefaultValues with various status parameter formats.
   *
   * @dataProvider statusDefaultProvider
   */
  public function testSetDefaultValuesStatus($statusParam, $expectedDefaults): void {
    if ($expectedDefaults === 'counted') {
      $expectedDefaults = array_keys(CRM_Event_PseudoConstant::participantStatus(NULL, "is_counted = 1"));
    }
    elseif ($expectedDefaults === 'non-counted') {
      $expectedDefaults = array_keys(CRM_Event_PseudoConstant::participantStatus(NULL, "is_counted = 0"));
    }

    $formWrapper = $this->getTestForm('CRM_Event_Form_Search', [], ['status' => $statusParam]);
    $formWrapper->processForm(\Civi\Test\FormWrapper::BUILT);

    $form = \Civi\Test\Invasive::get([$formWrapper, 'form']);

    $this->assertEquals($expectedDefaults, $form->_defaults['participant_status_id'] ?? NULL);
  }

  public function statusDefaultProvider(): array {
    return [
      ['true', 'counted'],
      ['false', 'non-counted'],
      ['1', [1]],
      ['1,2', [1, 2]],
      [[1 => 1, 2 => 1], [1, 2]],
      ['bogus', NULL],
    ];
  }

}
