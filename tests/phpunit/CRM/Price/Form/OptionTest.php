<?php

class CRM_Price_Form_OptionTest extends CiviUnitTestCase {
  use CRMTraits_Financial_PriceSetTrait;

  protected $priceFieldValues;

  protected $visibilityOptionsKeys;

  protected $publicValue;

  protected $adminValue;

  public function setUp(): void {
    parent::setUp();

    $this->visibilityOptionsKeys = CRM_Core_PseudoConstant::get('CRM_Price_BAO_PriceFieldValue', 'visibility_id', [
      'labelColumn' => 'name',
      'flip' => TRUE,
    ]);
  }

  public function tearDown(): void {
    $this->quickCleanUpFinancialEntities();
    parent::tearDown();
  }

  public function testChangingUniquePublicOptionOnPublicFieldIsNotAllowed(): void {
    $this->setUpPriceSet('public', [1 => 'public', 2 => 'admin']);

    $params = [
      'fieldId' => $this->publicValue['price_field_id'],
      'optionId' => $this->publicValue['id'],
      'visibility_id' => $this->visibilityOptionsKeys['admin'],
    ];

    $form = new CRM_Price_Form_Option();
    $form->_action = CRM_Core_Action::ADD;
    $files = [];

    $validationResult = $form->formRule($params, $files, $form);
    $this->assertIsArray($validationResult);
    $this->assertTrue(array_key_exists('visibility_id', $validationResult));
  }

  public function testAddingPublicOptionToAdminFieldIsNotAllowed(): void {
    $this->setUpPriceSet('admin', [1 => 'admin', 2 => 'admin']);

    $params = [
      'fieldId' => $this->adminValue['price_field_id'],
      'optionId' => $this->adminValue['id'],
      'visibility_id' => $this->visibilityOptionsKeys['public'],
    ];

    $form = new CRM_Price_Form_Option();
    $form->_action = CRM_Core_Action::ADD;
    $files = [];

    $validationResult = $form->formRule($params, $files, $form);
    $this->assertIsArray($validationResult);
    $this->assertTrue(array_key_exists('visibility_id', $validationResult));
  }

  /**
   * Set up a Select price field with an option for each visibility given.
   *
   * @param string $fieldVisibility
   *   'public' or 'admin'.
   * @param array $optionVisibilities
   *   'public' or 'admin' for each option, keyed by option key.
   */
  private function setUpPriceSet(string $fieldVisibility, array $optionVisibilities): void {
    $options = [];
    foreach ($optionVisibilities as $key => $visibility) {
      $options[$key] = [
        'label' => 'Price Field ' . $key,
        'name' => 'Price Field ' . $key,
        'amount' => 100 * $key,
        'visibility_id:name' => $visibility,
      ];
    }
    $this->priceFieldValues = $this->createPriceSet('price_set_test', [], [
      'html_type' => 'Select',
      'visibility_id:name' => $fieldVisibility,
    ], $options);
    foreach ($this->priceFieldValues as $key => $priceFieldValue) {
      if ($optionVisibilities[$key] === 'public') {
        $this->publicValue = $priceFieldValue;
      }
      else {
        $this->adminValue = $priceFieldValue;
      }
    }
  }

}
