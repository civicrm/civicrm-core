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

use Civi\Api4\Contribution;
use Civi\Api4\ContributionRecur;
use Civi\Api4\Generic\Result;
use Civi\Api4\LineItem;
use Civi\Api4\OrderCompletionMetadata;
use Civi\Api4\PriceField;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;
use Civi\Order\Event\AlterTaxRateEvent;

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 *
 * Order class.
 *
 * This class is intended to become the object to manage orders, including via Order.api.
 *
 * As of writing it is in the process of having appropriate functions built up.
 * It should **NOT** be accessed directly outside of tested core methods as it
 * may change.
 *
 * @internal
 *
 */
class CRM_Financial_BAO_Order {

  /**
   * Price set id.
   *
   * @var int
   */
  protected $priceSetID;

  /**
   * Selected price items in the format we see in forms.
   *
   * ie.
   * [price_3 => 4, price_10 => 7]
   * is equivalent to 'option_value 4 for radio price field 3 and
   * a quantity of 7 for text price field 10.
   *
   * @var array
   */
  protected $priceSelection = [];

  /**
   * Price selections from multiple forms, keyed by an identifier for each form.
   *
   * This supports the case where a single Order needs to be built up from more than
   * one form's worth of submitted price selections (e.g. event registration, where
   * the primary participant and each additional participant submit their price
   * selections on separate pages/forms). Each entry is a full priceSelection array
   * (as would otherwise be stored on $priceSelection) for one of those forms.
   *
   * When this is set, calculateLineItems() will calculate line items separately for
   * each form's selection (so that identical price_field_value_id choices by different
   * forms don't collide) and tag each resulting line item with 'identifier' set to the
   * corresponding key from this array.
   *
   * @var array
   */
  protected $multiFormPriceSelection = [];

  /**
   * Override for financial type id.
   *
   * Used when the financial type id is to be overridden for all line items
   * (as can happen in backoffice forms)
   *
   * @var int
   */
  protected $overrideFinancialTypeID;

  /**
   * Overridable financial type id.
   *
   * When this is set only this financial type will be overridden.
   *
   * This is relevant to repeat transactions where we want to
   * override the type on the line items if it a different financial type has
   * been saved against the recurring contribution. However, it the line item
   * financial type differs from the contribution financial type then we
   * treat this as deliberately uncoupled and don't flow through changes
   * in financial type down to the line items.
   *
   * This is covered in testRepeatTransactionUpdatedFinancialTypeAndNotEquals.
   *
   * @var int
   */
  protected $overridableFinancialTypeID;

  private $isExcludeExpiredFields = FALSE;

  private array $contributionValues;

  private ?int $existingContributionID = NULL;

  /**
   * Values that should be used to create a ContributionRecur.
   * A ContributionRecur will be created if at least frequency_unit is set
   *
   * @var array
   */
  private array $contributionRecurValues;

  /**
   * The existing ContributionRecur ID if there is one
   * @var int|null
   */
  private ?int $existingContributionRecurID = NULL;

  /**
   * @param bool $isExcludeExpiredFields
   *
   * @return CRM_Financial_BAO_Order
   */
  public function setIsExcludeExpiredFields(bool $isExcludeExpiredFields): CRM_Financial_BAO_Order {
    $this->isExcludeExpiredFields = $isExcludeExpiredFields;
    return $this;
  }

  /**
   * Get overridable financial type id.
   *
   * If only one financial type id can be overridden at the line item level
   * then get it here, otherwise NULL.
   *
   * @return int|null
   */
  public function getOverridableFinancialTypeID(): ?int {
    return $this->overridableFinancialTypeID;
  }

  /**
   * Set overridable financial type id.
   *
   * If only one financial type id can be overridden at the line item level
   * then set it here.
   *
   * @param int|null $overridableFinancialTypeID
   */
  public function setOverridableFinancialTypeID(?int $overridableFinancialTypeID): void {
    $this->overridableFinancialTypeID = $overridableFinancialTypeID;
  }

  /**
   * Financial type id to use for any lines where is is not provided.
   *
   * @var int
   */
  protected $defaultFinancialTypeID;

  /**
   * Free-form metadata to save against the contribution once it is created,
   * to be consumed later when the order/payment completes.
   *
   * @var array|null
   */
  protected ?array $orderCompletionMetadata = NULL;

  /**
   * Set metadata to be saved against the contribution (not a specific line
   * item) once it is created, for later consumption when the order/payment
   * completes - eg. receipt/email overrides.
   *
   * Metadata for a specific line item is instead set via the line item's own
   * 'order_completion_metadata' key, passed to setLineItem().
   *
   * @param array $orderCompletionMetadata
   */
  public function setOrderCompletionMetadata(array $orderCompletionMetadata): void {
    $this->orderCompletionMetadata = $orderCompletionMetadata;
  }

  /**
   * The paying contact, when not set through the contribution values.
   *
   * Passed to tax listeners, see \Civi\Order\Event\AlterTaxRateEvent.
   *
   * @var int|null
   */
  protected ?int $contactID = NULL;

  /**
   * @param int|null $contactID
   *
   * @internal use in tested core code only.
   */
  public function setContactID(?int $contactID): void {
    $this->contactID = $contactID;
  }

  /**
   * Get the paying contact, if known.
   *
   * @return int|null
   */
  public function getContactID(): ?int {
    $contactID = $this->contributionValues['contact_id'] ?? $this->contactID;
    if (!is_numeric($contactID) && ($this->getExistingContributionID() || $this->getTemplateContributionID())) {
      // Ex: invoices and receipts, which load the order from the contribution.
      $contactID = CRM_Core_DAO::getFieldValue('CRM_Contribute_DAO_Contribution', $this->getExistingContributionID() ?: $this->getTemplateContributionID(), 'contact_id');
    }
    return is_numeric($contactID) ? (int) $contactID : NULL;
  }

  /**
   * ID of a contribution to be used as a template.
   *
   * @var int
   */
  protected $templateContributionID;

  /**
   * Should we permit the line item financial type to be overridden when there is more than one line.
   *
   * Historically the answer is 'yes' for v3 order api and 'no' for repeattransaction
   * and backoffice forms.
   *
   * @var bool
   */
  protected $isPermitOverrideFinancialTypeForMultipleLines = FALSE;

  /**
   * @return bool
   */
  public function isPermitOverrideFinancialTypeForMultipleLines(): bool {
    return $this->isPermitOverrideFinancialTypeForMultipleLines;
  }

  /**
   * @param bool $isPermitOverrideFinancialTypeForMultipleLines
   */
  public function setIsPermitOverrideFinancialTypeForMultipleLines(bool $isPermitOverrideFinancialTypeForMultipleLines): void {
    $this->isPermitOverrideFinancialTypeForMultipleLines = $isPermitOverrideFinancialTypeForMultipleLines;
  }

  /**
   * Number of line items.
   *
   * @var int
   */
  protected $lineItemCount;

  /**
   * @return int
   */
  public function getLineItemCount(): int {
    if (!isset($this->lineItemCount)) {
      $this->lineItemCount = count($this->getPriceOptions()) || count($this->lineItems);
    }
    return $this->lineItemCount;
  }

  /**
   * @param int $lineItemCount
   */
  public function setLineItemCount(int $lineItemCount): void {
    $this->lineItemCount = $lineItemCount;
  }

  /**
   * @return int|null
   */
  public function getTemplateContributionID(): ?int {
    return $this->templateContributionID;
  }

  /**
   * @param int $templateContributionID
   */
  public function setTemplateContributionID(int $templateContributionID): void {
    $this->templateContributionID = $templateContributionID;
  }

  /**
   * @return int
   */
  public function getDefaultFinancialTypeID(): int {
    return $this->defaultFinancialTypeID;
  }

  /**
   * Set the default financial type id to be used when the line has none.
   *
   * @param int|null $defaultFinancialTypeID
   */
  public function setDefaultFinancialTypeID(?int $defaultFinancialTypeID): void {
    $this->defaultFinancialTypeID = $defaultFinancialTypeID;
  }

  /**
   * Override for the total amount of the order.
   *
   * When there is a single line item the order total may be overriden.
   *
   * @var float
   */
  protected $overrideTotalAmount;

  /**
   * Override for the total amount of the order exclusive of tax.
   *
   * We set this when that is what is known by the form, in order to 'prefer'
   * the raw form when it comes to forwards / backwards calculations.
   *
   * When there is a single line item the order total may be overriden.
   *
   * @var float|null
   */
  protected ?float $overrideTotalAmountTaxExclusive = NULL;

  /**
   * Line items in the order.
   *
   * @var array
   */
  protected $lineItems = [];

  /**
   * Array of entities ordered.
   *
   * @var array
   */
  protected $entityParameters = [];

  /**
   * Default price sets for component.
   *
   * @var array
   */
  protected $defaultPriceSets = [];

  /**
   * Cache of the default price field.
   *
   * @var array
   */
  protected $defaultPriceField;

  /**
   * Cache of the default price field value ID.
   *
   * @var array
   */
  protected $defaultPriceFieldValueID;

  /**
   * Get parameters for the entities bought as part of this order.
   *
   * @return array
   *
   * @internal core tested code only.
   *
   */
  public function getEntitiesToCreate(): array {
    $entities = [];
    foreach ($this->entityParameters as $entityToCreate) {
      if (in_array($entityToCreate['entity'], ['participant', 'membership'], TRUE)) {
        $entities[] = $entityToCreate;
      }
    }
    return $entities;
  }

  /**
   * Set parameters for the entities bought as part of this order.
   *
   * @param array $entityParameters
   * @param int|string $key indexing reference
   *
   * @internal core tested code only.
   *
   */
  public function setEntityParameters(array $entityParameters, $key): void {
    $this->entityParameters[$key] = $entityParameters;
  }

  /**
   * Add a line item to an entity.
   *
   * The v3 api supports more than one line item being stored against a given
   * set of entity parameters. There is some doubt as to whether this is a
   * good thing that should be supported in v4 or something that 'seemed
   * like a good idea at the time' - but this allows the lines to be added from the
   * v3 api.
   *
   * @param string $lineIndex
   * @param string $entityKey
   */
  public function addLineItemToEntityParameters(string $lineIndex, string $entityKey): void {
    $this->entityParameters[$entityKey]['entity'] = $this->getLineItemEntity($lineIndex);
    $this->entityParameters[$entityKey]['line_references'][] = $lineIndex;
  }

  /**
   * Metadata for price fields.
   *
   * @var array
   */
  protected $priceFieldMetadata = [];

  /**
   * Metadata for price field values.
   *
   * @var array
   */
  protected $priceFieldValueMetadata = [];

  /**
   * Metadata for price sets.
   *
   * @var array
   */
  protected $priceSetMetadata = [];

  /**
   * Get form object.
   *
   * @internal use in tested core code only.
   *
   * @return \CRM_Core_Form|NULL
   */
  public function getForm(): ?CRM_Core_Form {
    return $this->form;
  }

  /**
   * Set form object.
   *
   * @internal use in tested core code only.
   *
   * @param \CRM_Core_Form|null $form
   */
  public function setForm(?CRM_Core_Form $form): void {
    $this->form = $form;
  }

  /**
   * The serialize & unserialize functions are to prevent the form being serialized & stored.
   *
   * The form could be potentially large & circular.
   *
   * We simply serialize the values needed to re-serialize the form.
   *
   * @return array
   */
  public function _serialize(): array {
    return [
      'OverrideTotalAmount' => $this->getOverrideTotalAmount(),
      'OverrideFinancialType' => $this->getOverrideFinancialTypeID(),
      'PriceSelection' => $this->getPriceSelection(),
      'OverrideTotalAmountTaxExclusive' => $this->getOverrideTotalAmountTaxExclusive(),
      'ContactID' => $this->contactID,
    ];
  }

  /**
   * Re-instantiate the the class with non-calculated variables.
   *
   * @param array $data
   */
  public function _unserialize(array $data): void {
    foreach ($data as $key => $value) {
      $fn = 'set' . $key;
      $this->$fn($value);
    }
  }

  /**
   * Form object - if present the buildAmount hook will be called.
   *
   * @var \CRM_Member_Form_Membership|\CRM_Member_Form_MembershipRenewal|\CRM_Contribute_Form_Contribution
   */
  protected $form;

  /**
   * Get Set override for total amount of the order.
   *
   * @internal use in tested core code only.
   *
   * @return float|false
   */
  public function getOverrideTotalAmount() {
    // The override amount is only valid for quick config price sets where more
    // than one field has not been selected.
    if ($this->overrideTotalAmount === NULL || $this->getLineItemCount() > 1) {
      return FALSE;
    }
    return $this->overrideTotalAmount;
  }

  /**
   * Is the line item financial type to be overridden.
   *
   * We have a tested scenario for repeatcontribution where the line item
   * does not match the top level financial type for the order. In this case
   * any financial type override has been determined to NOT apply to the line items.
   *
   * This is locked in via testRepeatTransactionUpdatedFinancialTypeAndNotEquals.
   *
   * @param int $financialTypeID
   *
   * @return bool
   */
  public function isOverrideLineItemFinancialType(int $financialTypeID) {
    if (!$this->getOverrideFinancialTypeID()) {
      return FALSE;
    }
    if (!$this->getOverridableFinancialTypeID()) {
      return TRUE;
    }
    return $this->getOverridableFinancialTypeID() === $financialTypeID;
  }

  /**
   * Set override for total amount.
   *
   * @internal use in tested core code only.
   *
   * @param float|null $overrideTotalAmount
   */
  public function setOverrideTotalAmount(?float $overrideTotalAmount): void {
    $this->overrideTotalAmount = $overrideTotalAmount;
  }

  public function setOverrideTotalAmountTaxExclusive(float $overrideTotalAmountTaxExclusive): void {
    $this->overrideTotalAmountTaxExclusive = $overrideTotalAmountTaxExclusive;
    if ($this->getOverrideFinancialTypeID()) {
      $taxRate = $this->getTaxRate($this->getOverrideFinancialTypeID());
      $this->setOverrideTotalAmount($overrideTotalAmountTaxExclusive + ($overrideTotalAmountTaxExclusive * $taxRate));
    }
  }

  public function getOverrideTotalAmountTaxExclusive(): ?float {
    return $this->overrideTotalAmountTaxExclusive;
  }

  /**
   * Get override for total amount.
   *
   * @internal use in tested core code only.
   *
   * @return int| FALSE
   */
  public function getOverrideFinancialTypeID() {
    // We don't permit overrides if there is more than one line.
    // The reason for this constraint may be more historical since
    // the case could be made that if it is set it should be used and
    // we have built out the tax calculations a lot now.
    if (!$this->isPermitOverrideFinancialTypeForMultipleLines() && $this->getLineItemCount() > 1) {
      return FALSE;
    }
    return $this->overrideFinancialTypeID ?? FALSE;
  }

  /**
   * Set override for financial type ID.
   *
   * @internal use in tested core code only.
   *
   * @param int|null $overrideFinancialTypeID
   */
  public function setOverrideFinancialTypeID(?int $overrideFinancialTypeID): void {
    $this->overrideFinancialTypeID = $overrideFinancialTypeID;
  }

  /**
   * Getter for price set id.
   *
   * @internal use in tested core code only.
   *
   * @return int
   *
   * @throws \CRM_Core_Exception
   */
  public function getPriceSetID(): int {
    if (!$this->priceSetID) {
      foreach ($this->getPriceOptions() as $fieldID => $valueID) {
        $this->setPriceSetIDFromSelectedField($fieldID);
      }
    }
    return $this->priceSetID;
  }

  /**
   * Setter for price set id.
   *
   * @internal use in tested core code only.
   *
   * @param int $priceSetID
   */
  public function setPriceSetID(int $priceSetID) {
    $this->priceSetID = $priceSetID;
  }

  /**
   * Set price set id to the default.
   *
   * @param string $component [membership|contribution]
   *
   * @throws \CRM_Core_Exception
   * @internal use in tested core code only.
   */
  public function setPriceSetToDefault(string $component): void {
    $this->priceSetID = $this->getDefaultPriceSetForComponent($component);
  }

  /**
   * Set price set ID based on the contribution page id.
   *
   * @internal use in tested core code only.
   *
   * @param int $contributionPageID
   *
   */
  public function setPriceSetIDByContributionPageID(int $contributionPageID): void {
    $this->setPriceSetIDByEntity('contribution_page', $contributionPageID);
  }

  /**
   * Set price set ID based on the event id.
   *
   * @internal use in tested core code only.
   *
   * @param int $eventID
   *
   * @throws \CRM_Core_Exception
   */
  public function setPriceSetIDByEventPageID(int $eventID): void {
    $this->setPriceSetIDByEntity('event', $eventID);
  }

  /**
   * Set the price set id based on looking up the entity.
   *
   * @internal use in tested core code only.
   *
   * @param string $entity
   * @param int $id
   *
   */
  protected function setPriceSetIDByEntity(string $entity, int $id): void {
    $tableName = CRM_Core_DAO_AllCoreTables::getTableForEntityName(CRM_Core_DAO_AllCoreTables::convertEntityNameToCamel($entity));
    $this->priceSetID = CRM_Price_BAO_PriceSet::getFor($tableName, $id);
  }

  /**
   * Getter for price selection.
   *
   * @internal use in tested core code only.
   *
   * @return array
   */
  public function getPriceSelection(): array {
    return $this->priceSelection;
  }

  /**
   * Setter for price selection.
   *
   * @internal use in tested core code only.
   *
   * @param array $priceSelection
   */
  public function setPriceSelection(array $priceSelection) {
    $this->priceSelection = $priceSelection;
  }

  /**
   * Price options the simplified price fields selections.
   *
   * ie. the 'price_' is stripped off the key name and the field ID
   * is cast to an integer.
   *
   * @internal use in tested core code only.
   *
   * @return array
   */
  public function getPriceOptions():array {
    $priceOptions = [];
    foreach ($this->getPriceSelection() as $fieldName => $value) {
      $fieldID = substr($fieldName, 6);
      $priceOptions[(int) $fieldID] = $value;
    }
    return $priceOptions;
  }

  /**
   * Get the metadata for the given field.
   *
   * @internal use in tested core code only.
   *
   * @param int $id
   *
   * @return array
   */
  public function getPriceFieldSpec(int $id) :array {
    return $this->getPriceFieldsMetadata()[$id] ?? $this->getPriceFieldMetadata($id);
  }

  /**
   * Get the metadata for the given field value.
   *
   * @internal use in tested core code only.
   *
   * @param int $id
   *
   * @return array
   */
  public function getPriceFieldValueSpec(int $id) :array {
    if (!isset($this->priceFieldValueMetadata[$id])) {
      $this->priceFieldValueMetadata[$id] = PriceFieldValue::get(FALSE)->addWhere('id', '=', $id)->execute()->first();
    }
    return $this->priceFieldValueMetadata[$id];
  }

  /**
   * Get the default values for line items using this price field value id.
   *
   * @param int $id
   *
   * @return array
   */
  public function getPriceFieldValueDefaults(int $id): array {
    $valueDefaults = array_intersect_key($this->getPriceFieldValueSpec($id), array_fill_keys([
      'financial_type_id',
      'non_deductible_amount',
      'membership_type_id',
      'membership_num_terms',
      'amount',
      'description',
      'price_field_id',
      'label',
    ], TRUE));
    $valueDefaults['qty'] = 1;
    $valueDefaults['unit_price'] = $valueDefaults['amount'];
    unset($valueDefaults['amount']);
    return $valueDefaults;
  }

  /**
   * Get the metadata for the fields in the price set.
   *
   * @internal use in tested core code only.
   *
   * @return array
   */
  public function getPriceFieldsMetadata(): array {
    if (empty($this->priceFieldMetadata)) {
      $this->getPriceSetMetadata();
    }
    return $this->priceFieldMetadata;
  }

  /**
   * Get the metadata for the given price field.
   *
   * Note this uses a different method to getPriceFieldMetadata.
   *
   * There is an assumption in the code currently that all purchases
   * are within a single price set. However, discussions have been around
   * the idea that when form-builder supports contributions price sets will
   * not be used as form-builder in itself is a configuration unit.
   *
   * Currently there are couple of unit tests that mix & match & rather than
   * updating the tests to avoid notices when orders are loaded for receipting,
   * the migration to this new method is starting....
   *
   * @param int $id
   *
   * @return array
   */
  public function getPriceFieldMetadata(int $id): array {
    return CRM_Price_BAO_PriceField::getPriceField($id);
  }

  /**
   * Set the metadata for the order.
   *
   * @param array $metadata
   */
  protected function setPriceFieldMetadata(array $metadata): void {
    foreach ($metadata as $index => $priceField) {
      $metadata[$index]['supports_auto_renew'] = FALSE;
      if ($this->isExcludeExpiredFields && !$priceField['is_active']) {
        unset($metadata[$index]);
        continue;
      }
      if ($this->isExcludeExpiredFields && !empty($priceField['active_on']) && time() < strtotime($priceField['active_on'])) {
        unset($metadata[$index]);
        continue;
      }
      elseif ($this->isExcludeExpiredFields && !empty($priceField['expire_on']) && strtotime($priceField['expire_on']) < time()) {
        unset($metadata[$index]);
        continue;
      }
      elseif (!empty($priceField['options'])) {
        foreach ($priceField['options'] as $optionID => $option) {
          if (!$option['is_active']) {
            unset($metadata[$index]['options'][$optionID]);
          }
          elseif (!empty($option['membership_type_id'])) {
            if (!CRM_Core_Component::isEnabled('CiviMember')) {
              throw new CRM_Core_Exception('Price set is configured for CiviMember but CiviMember is disabled. Please enable CiviMember to use it');
            }
            $membershipType = CRM_Member_BAO_MembershipType::getMembershipType((int) $option['membership_type_id']);
            $metadata[$index]['options'][$optionID]['membership_type_id.auto_renew'] = (int) $membershipType['auto_renew'];
            $metadata[$index]['supports_auto_renew'] = $metadata[$index]['supports_auto_renew'] ?? $membershipType['auto_renew'] ?: (bool) $membershipType['auto_renew'];
          }
          else {
            $metadata[$index]['options'][$optionID]['membership_type_id.auto_renew'] = NULL;
          }
        }
      }
    }
    $this->priceFieldMetadata = $metadata;
    $this->setTaxOnPriceFieldMetadata();

    if ($this->getForm()) {
      CRM_Utils_Hook::buildAmount($this->form->getFormContext(), $this->form, $this->priceFieldMetadata);
    }
  }

  /**
   * Set the tax for this order, e.g. for its contact and event, on the price options.
   *
   * @throws \CRM_Core_Exception
   */
  protected function setTaxOnPriceFieldMetadata(): void {
    foreach ($this->priceFieldMetadata as $fieldID => $priceField) {
      foreach ($priceField['options'] ?? [] as $optionID => $option) {
        if (empty($option['financial_type_id'])) {
          continue;
        }
        $taxRate = $this->getTaxForOrderLineItem([
          'financial_type_id' => $option['financial_type_id'],
          'price_field_id' => $fieldID,
          'price_field_value_id' => $optionID,
          'membership_type_id' => $option['membership_type_id'] ?? NULL,
          'qty' => 1,
          'unit_price' => $option['amount'],
          'line_total' => $option['amount'],
        ])['tax_rate'];
        $this->priceFieldMetadata[$fieldID]['options'][$optionID]['tax_rate'] = $taxRate;
        $this->priceFieldMetadata[$fieldID]['options'][$optionID]['tax_amount'] = (float) ($taxRate ? CRM_Contribute_BAO_Contribution_Utils::calculateTaxAmount($option['amount'], $taxRate)['tax_amount'] : 0);
      }
    }
  }

  /**
   * Get the metadata for the fields in the price set.
   *
   * @return array
   * @throws \CRM_Core_Exception
   * @internal use in tested core code only.
   *
   */
  public function getPriceSetMetadata(): array {
    if (empty($this->priceSetMetadata)) {
      $this->priceSetMetadata = CRM_Price_BAO_PriceSet::getCachedPriceSetDetail($this->getPriceSetID());
      $this->priceSetMetadata['id'] = $this->getPriceSetID();
      $this->setPriceFieldMetadata($this->priceSetMetadata['fields']);
      unset($this->priceSetMetadata['fields']);
    }
    return $this->priceSetMetadata;
  }

  public function isMembershipPriceSet(): bool {
    if (!CRM_Core_Component::isEnabled('CiviMember')) {
      return FALSE;
    }
    // Access the property if set, to avoid a potential loop when the hook is called.
    $priceSetMetadata = $this->priceSetMetadata ?: $this->getPriceSetMetadata();
    return in_array(CRM_Core_Component::getComponentID('CiviMember'), $priceSetMetadata['extends'], FALSE);
  }

  /**
   * Get the financial type id for the order.
   *
   * @internal use in tested core code only.
   *
   * This may differ to the line items....
   *
   * @return int
   */
  public function getFinancialTypeID(): int {
    return (int) $this->getOverrideFinancialTypeID() ?: $this->getPriceSetMetadata()['financial_type_id'];
  }

  /**
   * Set the price field selection from an array of params containing price
   * fields.
   *
   * This function takes the sort of 'anything & everything' parameters that
   * come in from the form layer and filters them before assigning them to the
   * priceSelection property.
   *
   * @param array $input
   *
   * @return self $this
   *
   * @throws \CRM_Core_Exception
   */
  public function setPriceSelectionFromUnfilteredInput(array $input): self {
    foreach ($input as $fieldName => $value) {
      if (str_starts_with($fieldName, 'price_')) {
        $fieldID = substr($fieldName, 6);
        if (is_numeric($fieldID)) {
          $this->priceSelection[$fieldName] = $value;
        }
      }
    }
    if (empty($this->priceSelection) && isset($input['total_amount'])
      && is_numeric($input['total_amount']) && !empty($input['financial_type_id'])) {
      $this->priceSelection['price_' . $this->getDefaultPriceFieldID()] = $input['total_amount'];
      $this->setOverrideFinancialTypeID($input['financial_type_id']);
    }
    return $this;
  }

  /**
   * Set the price field selections from multiple forms' worth of unfiltered input.
   *
   * Each entry in $formInputs is filtered the same way as
   * setPriceSelectionFromUnfilteredInput() and stored, keyed by whatever key it was
   * passed in under, in $multiFormPriceSelection. calculateLineItems() will then
   * calculate each form's line items separately (so identical price_field_value_id
   * choices across forms don't collide) and tag each resulting line item with
   * 'identifier' set to that same key.
   *
   * @param array $formInputs
   *   An array of unfiltered input arrays, keyed by an identifier for each form
   *   (e.g. a participant number).
   *
   * @return self $this
   *
   * @throws \CRM_Core_Exception
   */
  public function setPriceSelectionFromUnfilteredMultiFormInput(array $formInputs): self {
    foreach ($formInputs as $formKey => $input) {
      $this->priceSelection = [];
      $this->setPriceSelectionFromUnfilteredInput($input);
      $this->multiFormPriceSelection[$formKey] = $this->priceSelection;
    }
    $this->priceSelection = [];
    return $this;
  }

  /**
   * Get the id of the price field to use when just an amount is provided.
   *
   * @throws \CRM_Core_Exception
   *
   * @return int
   */
  public function getDefaultPriceFieldID():int {
    if (!$this->defaultPriceField) {
      $this->defaultPriceField = PriceField::get(FALSE)
        ->addWhere('name', '=', 'contribution_amount')
        ->addWhere('price_set_id.name', '=', 'default_contribution_amount')
        ->execute()->first();
    }
    return $this->defaultPriceField['id'];
  }

  /**
   * Get the id of the price field to use when just an amount is provided.
   *
   * @throws \CRM_Core_Exception
   *
   * @return int
   */
  public function getDefaultPriceFieldValueID():int {
    if (!$this->defaultPriceFieldValueID) {
      $this->defaultPriceFieldValueID = PriceFieldValue::get(FALSE)
        ->addWhere('name', '=', 'contribution_amount')
        ->addWhere('price_field_id.name', '=', 'contribution_amount')
        ->execute()->first()['id'];
    }
    return $this->defaultPriceFieldValueID;
  }

  /**
   * Get line items.
   *
   * return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getLineItems(): array {
    return array_map([$this, 'stripIdentifier'], $this->getRawLineItems());
  }

  /**
   * Get the line items without stripping the internal 'identifier' tag used
   * to track which form/participant each line item came from (see
   * setPriceSelectionFromUnfilteredMultiFormInput()).
   *
   * 'identifier' is not a real line item field - it must never reach code
   * that creates/compares actual line items. This is only for internal use
   * by code (getFilteredLineItems()) that needs to filter on it before
   * stripping it via stripIdentifier().
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  protected function getRawLineItems(): array {
    if (empty($this->lineItems)) {
      $this->lineItems = $this->calculateLineItems();
    }
    return $this->lineItems;
  }

  /**
   * @param array $lineItem
   *
   * @return array
   */
  private function stripIdentifier(array $lineItem): array {
    unset($lineItem['identifier']);
    return $lineItem;
  }

  /**
   * Is participant count being used.
   *
   * This would be true if at least one price field value
   * has a count value that is not 0 or NULL. In this case
   * the row value will be used for the participant.
   *
   * @return bool
   * @throws \CRM_Core_Exception
   */
  public function isUseParticipantCount(): bool {
    foreach ($this->getPriceFieldsMetadata() as $fieldMetadata) {
      foreach ($fieldMetadata['options'] as $option) {
        if (($option['count'] ?? 0) > 0) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * Recalculate the line items.
   *
   * @return void
   *
   * @throws \CRM_Core_Exception
   */
  public function recalculateLineItems(): void {
    $this->lineItems = $this->calculateLineItems();
  }

  /**
   * Get line items in a 'traditional' indexing format.
   *
   * This ensures the line items are indexed by
   * price field id - as required by the contribution BAO.
   *
   * @throws \CRM_Core_Exception
   */
  public function getPriceFieldIndexedLineItems(): array {
    $lines = [];
    foreach ($this->getLineItems() as $item) {
      $lines[$item['price_field_id']] = $item;
    }
    return $lines;
  }

  /**
   * Get line items that specifically relate to memberships.
   *
   * return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getMembershipLineItems():array {
    $lines = $this->getLineItems();
    foreach ($lines as $index => $line) {
      if (empty($line['membership_type_id'])) {
        unset($lines[$index]);
        continue;
      }
      if (empty($line['membership_num_terms'])) {
        $lines[$index]['membership_num_terms'] = 1;
      }
    }
    return $lines;
  }

  /**
   * Get line items that specifically relate to participants.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getParticipantLineItems():array {
    return $this->getFilteredLineItems(['entity_table' => 'civicrm_participant']);
  }

  /**
   * Get the line items submitted under a given form/participant identifier.
   *
   * Unlike getParticipantLineItems(), this is not restricted to
   * entity_table === 'civicrm_participant' - a price set can mix participant
   * and membership (or other) line items, and all of them belong to whichever
   * form/participant actually submitted them. Only meaningful once
   * setPriceSelectionFromUnfilteredMultiFormInput() has tagged line items with
   * an 'identifier'.
   *
   * @param int|string $identifier
   *   The key used for this form in setPriceSelectionFromUnfilteredMultiFormInput().
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getLineItemsForIdentifier($identifier): array {
    return $this->getFilteredLineItems(['identifier' => $identifier]);
  }

  /**
   * Get the identifiers (form/participant keys) passed to
   * setPriceSelectionFromUnfilteredMultiFormInput(), if it was used.
   *
   * @return array
   */
  public function getIdentifiers(): array {
    return array_keys($this->multiFormPriceSelection);
  }

  protected function getFilteredLineItems($filters):array {
    $filteredLineItems = [];
    foreach ($this->getRawLineItems() as $lineItem) {
      $matches = TRUE;
      foreach ($filters as $key => $filter) {
        if (($lineItem[$key] ?? NULL) !== $filter) {
          $matches = FALSE;
          break;
        }
      }
      if ($matches) {
        $filteredLineItems[] = $this->stripIdentifier($lineItem);
      }
    }
    return $filteredLineItems;
  }

  /**
   * Get an array of all membership types included in the order.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getMembershipTypes(): array {
    $types = [];
    foreach ($this->getMembershipLineItems() as $line) {
      $types[$line['membership_type_id']] = CRM_Member_BAO_MembershipType::getMembershipType((int) $line['membership_type_id']);
    }
    return $types;
  }

  /**
   * Get an array of all membership types included in the order.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  public function getRenewableMembershipTypes(): array {
    $types = [];
    foreach ($this->getMembershipTypes() as $id => $type) {
      if (!empty($type['auto_renew'])) {
        $types[$id] = $type;
      }
    }
    return $types;
  }

  /**
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  protected function calculateLineItems(): array {
    $lineItems = [];

    if ($this->getTemplateContributionID()) {
      $lineItems = $this->getLinesFromTemplateContribution();
      // Set the price set ID from the first line item (we need to set this here
      // to prevent a loop later when we retrieve the price field metadata to
      // set the 'title' (as accessed from workflow message templates).
      // Contributions *should* all have line items, but historically, imports did not create them.
      if ($lineItems) {
        $this->setPriceSetID($lineItems[0]['price_field_id.price_set_id']);
      }
    }
    elseif ($this->getExistingContributionID()) {
      $lineItems = $this->getLinesForContribution();
      // Set the price set ID from the first line item (we need to set this here
      // to prevent a loop later when we retrieve the price field metadata to
      // set the 'title' (as accessed from workflow message templates).
      // Contributions *should* all have line items, but historically, imports did not create them.
      if ($lineItems) {
        $firstItem = reset($lineItems);
        $this->setPriceSetID($firstItem['price_field_id.price_set_id']);
      }
    }
    elseif (!empty($this->multiFormPriceSelection)) {
      foreach ($this->multiFormPriceSelection as $formKey => $formSelection) {
        $this->priceSelection = $formSelection;
        foreach ($this->getPriceOptions() as $priceFieldID => $priceFieldValueID) {
          if ($priceFieldValueID !== '') {
            foreach ($this->getLine($priceFieldID) as $newLine) {
              $newLine['identifier'] = $formKey;
              // Push rather than key by price_field_value_id - the same price
              // option can legitimately be chosen by more than one form.
              $lineItems[] = $newLine;
            }
          }
        }
      }
      $this->priceSelection = [];
    }
    else {
      foreach ($this->getPriceOptions() as $priceFieldID => $priceFieldValueID) {
        if ($priceFieldValueID !== '') {
          $newLines = $this->getLine($priceFieldID);
          foreach ($newLines as $newLine) {
            $lineItems[$newLine['price_field_value_id']] = $newLine;
          }
        }
      }
    }
    // Set the line item count here because it is needed to determine whether
    // we can use overrides and would not be set yet if we have loaded them from
    // a template contribution.
    $this->setLineItemCount(count($lineItems));

    foreach ($lineItems as &$lineItem) {
      // Set the price set id if not set above. Note that the above
      // requires it for line retrieval but we want to fix that as it
      // should not be required at that point.
      $this->setPriceSetIDFromSelectedField($lineItem['price_field_id']);
      $storedTaxAmount = $lineItem['tax_amount'] ?? NULL;
      $storedTaxDetails = $lineItem['tax_details'] ?? NULL;
      unset($lineItem['tax_details']);
      // Set any pre-calculation to zero as we will calculate.
      $lineItem['tax_amount'] = 0;
      $isFinancialTypeOverridden = FALSE;
      if ($this->isOverrideLineItemFinancialType($lineItem['financial_type_id']) !== FALSE) {
        $isFinancialTypeOverridden = (int) $lineItem['financial_type_id'] !== (int) $this->getOverrideFinancialTypeID();
        $lineItem['financial_type_id'] = $this->getOverrideFinancialTypeID();
      }
      if ($storedTaxAmount !== NULL && !$isFinancialTypeOverridden
        && $this->getExistingContributionID() && !$this->getTemplateContributionID()
      ) {
        // Keep the tax already booked on existing line items.
        $tax = self::getTaxFromDetails($storedTaxDetails, (int) $lineItem['financial_type_id']);
      }
      else {
        $tax = $this->getTaxForOrderLineItem($lineItem);
      }
      $lineItem['tax_rate'] = $taxRate = $tax['tax_rate'];
      if ($this->getOverrideTotalAmount() !== FALSE) {
        $this->addTotalsToLineBasedOnOverrideTotal((int) $lineItem['financial_type_id'], $lineItem, $taxRate);
      }
      elseif ($taxRate) {
        $lineItem['tax_amount'] = ($taxRate / 100) * $lineItem['line_total'];
      }
      $lineItem['membership_type_id'] ??= NULL;
      if ($lineItem['membership_type_id']) {
        $lineItem['entity_table'] = 'civicrm_membership';
        $lineItem['membership_num_terms'] = $lineItem['membership_num_terms'] ?: 1;
      }
      $lineItem['title'] = $this->getLineItemTitle($lineItem);
      if ($this->getOverrideTotalAmount() !== FALSE) {
        $this->addTotalsToLineBasedOnOverrideTotal((int) $lineItem['financial_type_id'], $lineItem, $taxRate);
      }
      elseif ($this->getPriceFieldMetadata($lineItem['price_field_id'])['name'] === 'other_amount'
        // If we are loading an existing contribution then this switcheroo to treat the amount set
        // as being the inclusive amount has already been done, so skip.
        && !$this->getExistingContributionID() && !$this->getTemplateContributionID()
      ) {
        // Other amount is a front end user entered form. It is reasonable to think it would be tax inclusive.
        $lineItem['line_total_inclusive'] = $lineItem['line_total'];
        $lineItem['line_total'] = $lineItem['line_total_inclusive'] ? $lineItem['line_total_inclusive'] / (1 + ($lineItem['tax_rate'] / 100)) : 0;
        $lineItem['tax_amount'] = round($lineItem['line_total_inclusive'] - $lineItem['line_total'], 2);
        // Make sure they still add up to each other after the rounding.
        $lineItem['line_total'] = $lineItem['line_total_inclusive'] - $lineItem['tax_amount'];
        $lineItem['qty'] = 1;
        $lineItem['unit_price'] = $lineItem['line_total'];

      }
      elseif ($taxRate && $storedTaxAmount !== NULL && !$isFinancialTypeOverridden
        && $this->getExistingContributionID() && !$this->getTemplateContributionID()
      ) {
        // Keep the tax amount of existing line items, as it has already been
        // booked. Recalculating it from the rounded line total may differ by a
        // cent.
        $lineItem['tax_amount'] = (float) $storedTaxAmount;
      }
      elseif ($taxRate) {
        $lineItem['tax_amount'] = ($taxRate / 100) * $lineItem['line_total'];
      }
      $lineItem['line_total_inclusive'] = $lineItem['line_total_inclusive'] ?? ($lineItem['line_total'] + $lineItem['tax_amount']);
      $this->setTaxDetailsOnLineItem($lineItem, $tax['tax_details'] ?? []);
    }
    return $lineItems;
  }

  /**
   * Get the total amount for the order.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getTotalTaxAmount() :float {
    $amount = 0.0;
    foreach ($this->getLineItems() as $lineItem) {
      $amount += $lineItem['tax_amount'] ?? 0.0;
    }
    return $amount;
  }

  /**
   * Get the total amount for the order.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getTotalAmount() :float {
    $amount = 0.0;
    foreach ($this->getLineItems() as $lineItem) {
      $amount += ($lineItem['line_total'] ?? 0.0) + ($lineItem['tax_amount'] ?? 0.0);
    }
    return $amount;
  }

  /**
   * Get the non-deductible amount for the order, as configured on the
   * price field values selected.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getNonDeductibleAmount(): float {
    $amount = 0.0;
    foreach ($this->getLineItems() as $lineItem) {
      $amount += $lineItem['non_deductible_amount'] ?? 0.0;
    }
    return $amount;
  }

  /**
   * Get the total amount for the line items submitted under a given
   * form/participant identifier (see setPriceSelectionFromUnfilteredMultiFormInput()).
   *
   * @param int|string $identifier
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getTotalAmountForIdentifier($identifier): float {
    $amount = 0.0;
    foreach ($this->getLineItemsForIdentifier($identifier) as $lineItem) {
      $amount += ($lineItem['line_total'] ?? 0.0) + ($lineItem['tax_amount'] ?? 0.0);
    }
    return $amount;
  }

  /**
   * Get the total tax amount for the line items submitted under a given
   * form/participant identifier (see setPriceSelectionFromUnfilteredMultiFormInput()).
   *
   * @param int|string $identifier
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getTotalTaxAmountForIdentifier($identifier): float {
    $amount = 0.0;
    foreach ($this->getLineItemsForIdentifier($identifier) as $lineItem) {
      $amount += $lineItem['tax_amount'] ?? 0.0;
    }
    return $amount;
  }

  /**
   * Get Amount Level text.
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  public function getAmountLevel() : string {
    return $this->calculateAmountLevel($this->getLineItems());
  }

  /**
   * Get Amount Level text for the line items submitted under a given
   * form/participant identifier (see setPriceSelectionFromUnfilteredMultiFormInput()).
   *
   * @param int|string $identifier
   *
   * @return string
   * @throws \CRM_Core_Exception
   */
  public function getAmountLevelForIdentifier($identifier): string {
    return $this->calculateAmountLevel($this->getLineItemsForIdentifier($identifier));
  }

  /**
   * @param array $lineItems
   *
   * @return string
   */
  private function calculateAmountLevel(array $lineItems): string {
    $amount_level = [];
    $totalParticipant = 0;
    foreach ($lineItems as $lineItem) {
      if ($lineItem['label'] !== ts('Contribution Amount')) {
        $amount_level[] = $lineItem['label'] . ' - ' . (float) $lineItem['qty'];
      }
      $totalParticipant += (float) ($lineItem['participant_count'] ?? 0);
    }
    $displayParticipantCount = '';
    if ($totalParticipant > 0) {
      $displayParticipantCount = ' Participant Count -' . $totalParticipant;
    }
    if (!empty($amount_level)) {
      $amountString = CRM_Utils_Array::implodePadded($amount_level);
      if (!empty($displayParticipantCount)) {
        $amountString = CRM_Core_DAO::VALUE_SEPARATOR . implode(CRM_Core_DAO::VALUE_SEPARATOR, $amount_level) . $displayParticipantCount . CRM_Core_DAO::VALUE_SEPARATOR;
      }
    }
    return $amountString ?? '';
  }

  /**
   * Get the total amount relating to memberships for the order.
   *
   * @return float
   *
   * @throws \CRM_Core_Exception
   */
  public function getMembershipTotalAmount() :float {
    $amount = 0.0;
    foreach ($this->getMembershipLineItems() as $lineItem) {
      $amount += ($lineItem['line_total'] ?? 0.0) + ($lineItem['tax_amount'] ?? 0.0);
    }
    return $amount;
  }

  /**
   * Get the tax rate for the given financial type.
   *
   * @param int $financialTypeID
   * @param array $lineItem
   *   Line item the tax applies to, if any.
   *
   * @return float
   * @throws \CRM_Core_Exception
   */
  public function getTaxRate(int $financialTypeID, array $lineItem = []): float {
    return (float) $this->getTaxForOrderLineItem(['financial_type_id' => $financialTypeID] + $lineItem)['tax_rate'];
  }

  /**
   * Get the tax rate, and the tax details when provided, for a line of this order.
   *
   * @param array $lineItem
   *
   * @return array
   * @throws \CRM_Core_Exception
   *
   * @see self::getTaxForLineItem()
   */
  protected function getTaxForOrderLineItem(array $lineItem): array {
    if ($this->getExistingContributionID()) {
      $lineItem['contribution_id'] ??= $this->getExistingContributionID();
    }
    $contactID = $this->getContactID();
    if (!$contactID && is_numeric($lineItem['entity_id.contact_id'] ?? NULL)) {
      $contactID = (int) $lineItem['entity_id.contact_id'];
    }
    $form = $this->getForm();
    if (!$contactID && $form && is_numeric($form->getContactID())) {
      $contactID = (int) $form->getContactID();
    }
    $eventID = $form && method_exists($form, 'getEventID') ? $form->getEventID() : NULL;
    return self::getTaxForLineItem($lineItem, $contactID, $eventID ? (int) $eventID : NULL);
  }

  /**
   * Set the tax details on the line item, with their amounts, once its tax amount is known.
   *
   * The key is always set (empty for the financial type rate) so that the tax
   * calculated by the order is not recalculated when the line item is saved.
   *
   * @param array $lineItem
   * @param array $taxDetails
   */
  protected function setTaxDetailsOnLineItem(array &$lineItem, array $taxDetails): void {
    $lineItem['tax_details'] = $taxDetails ? self::allocateTaxAmount($taxDetails, (float) $lineItem['tax_amount']) : [];
  }

  /**
   * @param $fieldID
   *
   * @throws \CRM_Core_Exception
   */
  protected function setPriceSetIDFromSelectedField($fieldID): void {
    if (!isset($this->priceSetID)) {
      $this->setPriceSetID(PriceField::get(FALSE)
        ->addSelect('price_set_id')
        ->addWhere('id', '=', $fieldID)
        ->execute()
        ->first()['price_set_id']);
    }
  }

  /**
   * Set the line item.
   *
   * This function augments the line item where possible. The calling code
   * should not attempt to set taxes. This function allows minimal values
   * to be passed for the default price sets - ie if only membership_type_id is
   * specified the price_field_id and price_value_id will be determined.
   *
   * @param array $lineItem
   * @param int|string $index
   *
   * @throws \CRM_Core_Exception
   * @internal tested core code usage only.
   * @internal use in tested core code only.
   *
   */
  public function setLineItem(array $lineItem, $index): void {
    if (!isset($this->priceSetID)) {
      if (!empty($lineItem['price_field_id'])) {
        $this->setPriceSetIDFromSelectedField($lineItem['price_field_id']);
      }
      else {
        // we are using either the default membership or default contribution
        // If membership type is passed in we use the default price field.
        $component = !empty($lineItem['membership_type_id']) ? 'membership' : 'contribution';
        $this->setPriceSetToDefault($component);
      }
    }
    if (!isset($lineItem['financial_type_id'])) {
      if (!empty($lineItem['price_field_value_id'])
        && $lineItem['price_field_value_id'] !== $this->getDefaultPriceFieldValueID()) {
        // We have a price field value ID and this value is not the default one used for
        // 'generic' line items, so we can load the financial type ID from it.
        $lineItem['financial_type_id'] = $this->getPriceFieldValueSpec($lineItem['price_field_value_id'])['financial_type_id'];
      }
      else {
        $lineItem['financial_type_id'] = $this->getDefaultFinancialTypeID();
      }
    }
    if (!isset($lineItem['membership_type_id']) && !empty($lineItem['price_field_value_id'])) {
      $lineItem['membership_type_id'] = $this->getPriceFieldValueSpec($lineItem['price_field_value_id'])['membership_type_id'];
    }
    if (!isset($lineItem['membership_num_terms']) && !empty($lineItem['price_field_value_id'])) {
      $lineItem['membership_num_terms'] = $this->getPriceFieldValueSpec($lineItem['price_field_value_id'])['membership_num_terms'];
    }
    if (!empty($lineItem['membership_type_id']) && !isset($lineItem['membership_num_terms'])) {
      $lineItem['membership_num_terms'] = 1;
    }
    if ($this->getOverrideTotalAmount() !== FALSE) {
      $tax = $this->getTaxForOrderLineItem($lineItem);
      $this->addTotalsToLineBasedOnOverrideTotal((int) $lineItem['financial_type_id'], $lineItem, $tax['tax_rate']);
      $this->setTaxDetailsOnLineItem($lineItem, $tax['tax_details'] ?? []);
    }
    else {
      if (!empty($lineItem['price_field_value_id'])) {
        // Let's make sure it is an integer not '2' for sanity.
        $lineItem['price_field_value_id'] = (int) $lineItem['price_field_value_id'];
        $lineItem = array_merge($this->getPriceFieldValueDefaults($lineItem['price_field_value_id']), $lineItem);
      }
      $tax = $this->getTaxForOrderLineItem($lineItem);
      $lineItem['tax_rate'] = $tax['tax_rate'];
      if (isset($lineItem['line_total_inclusive'])) {
        $lineItem['line_total'] = $lineItem['line_total_inclusive'] / (1 + ($lineItem['tax_rate'] / 100));
        $lineItem['tax_amount'] = $lineItem['line_total_inclusive'] - $lineItem['line_total'];
        $lineItem['qty'] = 1;
        $lineItem['unit_price'] = $lineItem['line_total'];
      }
      else {
        if (!isset($lineItem['line_total'])) {
          $lineItem['line_total'] = $lineItem['qty'] * $lineItem['unit_price'];
        }
        $lineItem['tax_amount'] = ($lineItem['tax_rate'] / 100) * $lineItem['line_total'];
        $lineItem['line_total_inclusive'] = $lineItem['tax_amount'] + $lineItem['line_total'];
      }
      $this->setTaxDetailsOnLineItem($lineItem, $tax['tax_details'] ?? []);
    }
    if (!empty($lineItem['membership_type_id'])) {
      $lineItem['entity_table'] = 'civicrm_membership';
      if (empty($lineItem['price_field_id']) && empty($lineItem['price_field_value_id'])) {
        $lineItem = $this->fillMembershipLine($lineItem);
      }
    }
    if ($this->getPriceSetID() === $this->getDefaultPriceSetForComponent('contribution')) {
      $this->fillDefaultContributionLine($lineItem);
    }
    if (empty($lineItem['label'])) {
      $lineItem['label'] = PriceFieldValue::get(FALSE)->addWhere('id', '=', (int) $lineItem['price_field_value_id'])->addSelect('label')->execute()->first()['label'];
    }
    if (empty($lineItem['price_field_id']) && !empty($lineItem['membership_type_id'])) {
      // We have to 'guess' the price field since the calling code hasn't
      // passed it in (which it really should but ... history).
      foreach ($this->priceFieldMetadata as $pricefield) {
        foreach ($pricefield['options'] ?? [] as $option) {
          if ((int) $option['membership_type_id'] === $lineItem['membership_type_id']) {
            $lineItem['price_field_id'] = $pricefield['id'];
            $lineItem['price_field_value_id'] = $option['id'];
          }
        }
      }
    }
    if (empty($lineItem['title'])) {
      $lineItem['title'] = $this->getLineItemTitle($lineItem);
    }
    $this->lineItems[$index] = $lineItem;
  }

  /**
   * Set a value on a line item.
   *
   * @internal only use in core tested code.
   *
   * @param string $name
   * @param mixed $value
   * @param string|int $index
   */
  public function setLineItemValue(string $name, $value, $index): void {
    $this->lineItems[$index][$name] = $value;
  }

  /**
   * Set the line item array.
   *
   * This is mostly useful when they have been calculated & stored
   * on the form & we want to rebuild the line item object.
   *
   * @param array $lineItems
   */
  public function setLineItems(array $lineItems): void {
    $this->lineItems = $lineItems;
  }

  /**
   * @param int|string $index
   *
   * @return string
   */
  public function getLineItemEntity($index):string {
    // @todo - ensure entity_table is set in setLineItem, go back to enotices here.
    return \CRM_Core_DAO_AllCoreTables::convertEntityNameToLower(
      \CRM_Core_DAO_AllCoreTables::getEntityNameForTable($this->lineItems[$index]['entity_table'] ?? 'civicrm_contribution')
    );
  }

  /**
   * Get the ordered line item.
   *
   * @param string|int $index
   *
   * @return array
   */
  public function getLineItem($index): array {
    return $this->lineItems[$index];
  }

  /**
   * Fills in additional data for the membership line.
   *
   * The minimum requirement is the membership_type_id and that priceSetID is set.
   *
   * @param array $lineItem
   *
   * @return array
   */
  protected function fillMembershipLine(array $lineItem): array {
    $fields = $this->getPriceFieldsMetadata();
    foreach ($fields as $field) {
      if (!isset($lineItem['price_field_value_id'])) {
        foreach ($field['options'] as $option) {
          if ((int) $option['membership_type_id'] === (int) $lineItem['membership_type_id']) {
            $lineItem['price_field_id'] = $field['id'];
            $lineItem['price_field_id.label'] = $field['label'];
            $lineItem['price_field_value_id'] = $option['id'];
            $lineItem['qty'] = 1;
          }
        }
      }
      if (isset($lineItem['price_field_value_id'], $field['options'][$lineItem['price_field_value_id']])) {
        $option = $field['options'][$lineItem['price_field_value_id']];
      }
    }
    $lineItem['unit_price'] = $lineItem['line_total'] ?? $option['amount'];
    $lineItem['label'] ??= $option['label'];
    $lineItem['field_title'] ??= $option['label'];
    $lineItem['financial_type_id'] = $lineItem['financial_type_id'] ?: ($this->getDefaultFinancialTypeID() ?? $option['financial_type_id']);
    return $lineItem;
  }

  /**
   * Add total_amount and tax_amount to the line from the override total.
   *
   * @param int $financialTypeID
   * @param array $lineItem
   * @param float|null $taxRate
   *   Rate already determined for the line, if any.
   *
   * @return void
   */
  protected function addTotalsToLineBasedOnOverrideTotal(int $financialTypeID, array &$lineItem, ?float $taxRate = NULL): void {
    $lineItem['tax_rate'] = $taxRate = $taxRate ?? $this->getTaxRate($financialTypeID, $lineItem);
    if ($taxRate) {
      // Total is tax inclusive.
      $taxExclusiveAmount = $this->getOverrideTotalAmountTaxExclusive();
      if ($taxExclusiveAmount !== NULL) {
        $lineItem['line_total'] = $taxExclusiveAmount;
        $lineItem['tax_amount'] = ($taxRate / 100) * $taxExclusiveAmount;
        // Set to 1 for consistency with historical behaviour on the only form that calls this section.
        // There may be a case to set unit_price to 1 & qty to x
        $lineItem['qty'] = 1;
      }
      else {
        $lineItem['tax_amount'] = ($taxRate / 100) * $this->getOverrideTotalAmount() / (1 + ($taxRate / 100));
        $lineItem['line_total'] = $this->getOverrideTotalAmount() - $lineItem['tax_amount'];
      }
    }
    else {
      $lineItem['line_total'] = $this->getOverrideTotalAmountTaxExclusive() ?? $this->getOverrideTotalAmount();
      $lineItem['tax_amount'] = 0.0;
      $lineItem['line_total_inclusive'] = $lineItem['line_total'];
    }
    if ($this->getExistingContributionID() && $lineItem['unit_price'] === 1.0) {
      // Perhaps the existing contribution ID check can go...
      $lineItem['qty'] = $lineItem['line_total'];
    }
    if (!empty($lineItem['qty'])) {
      $lineItem['unit_price'] = $lineItem['line_total'] / $lineItem['qty'];
    }
    else {
      $lineItem['unit_price'] = $lineItem['line_total'];
    }
  }

  /**
   * Get the line items from a template.
   *
   * @return array
   *
   * @throws \CRM_Core_Exception
   */
  protected function getLinesFromTemplateContribution(): array {
    // Rekey the array to a 0 index with array_merge.
    $lines = array_merge($this->getLinesForContribution());
    foreach ($lines as &$line) {
      // The apiv4 insists on adding id - so let it get all the details
      // and we will filter out those that are not part of a template here.
      unset($line['id'], $line['contribution_id']);
    }
    return $lines;
  }

  /**
   * Get the constructed line items formatted for the v3 Order api.
   *
   * @return array
   *
   * @internal core tested code only.
   *
   * @throws \CRM_Core_Exception
   */
  public function getLineItemForV3OrderApi(): array {
    $lineItems = [];
    foreach ($this->getLineItems() as $key => $line) {
      $lineItems[] = [
        'line_item' => [$line['price_field_value_id'] => $line],
        'params' => $this->entityParameters[$key] ?? [],
      ];
    }
    return $lineItems;
  }

  /**
   * Get the constructed line items formatted for the v3 Order api.
   *
   * @return array
   *
   * @internal core tested code only.
   *
   * @throws \CRM_Core_Exception
   */
  public function getLineItemsForV4OrderApi(): array {
    $lineItems = [];
    foreach ($this->getLineItems() as $key => $line) {
      foreach ($this->entityParameters[$key] ?? [] as $fieldName => $entityParameter) {
        $line['entity_id.' . $fieldName] = $entityParameter;
      }
      $lineItems[] = $line;
    }
    return $lineItems;
  }

  /**
   * @return array
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  protected function getLinesForContribution(): array {
    return (array) LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $this->getExistingContributionID() ?: $this->getTemplateContributionID())
      ->setSelect([
        'contribution_id',
        'entity_id',
        'entity_table',
        'price_field_id',
        'price_field_id.label',
        'price_field_id.price_set_id',
        'price_field_value_id',
        'financial_type_id',
        'label',
        'qty',
        'unit_price',
        'line_total',
        'tax_amount',
        'tax_details',
        'non_deductible_amount',
        'participant_count',
        'membership_num_terms',
      ])
      ->execute()->indexBy('id');
  }

  /**
   * Get the default price set id for the given component.
   *
   * @param string $component
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  protected function getDefaultPriceSetForComponent(string $component): int {
    if (!isset($this->defaultPriceSets[$component])) {
      $this->defaultPriceSets[$component] = PriceSet::get(FALSE)
        ->addWhere('name', '=', ($component === 'membership' ? 'default_membership_type_amount' : 'default_contribution_amount'))
        ->execute()
        ->first()['id'];
    }
    return $this->defaultPriceSets[$component];
  }

  /**
   * Fill in values for a default contribution line item.
   *
   * @param array $lineItem
   *
   * @throws \CRM_Core_Exception
   */
  protected function fillDefaultContributionLine(array &$lineItem): void {
    $defaults = [
      'qty' => 1,
      'price_field_id' => $this->getDefaultPriceFieldID(),
      'price_field_id.label' => $this->defaultPriceField['label'],
      'price_field_value_id' => $this->getDefaultPriceFieldValueID(),
      'entity_table' => 'civicrm_contribution',
      'unit_price' => $lineItem['line_total'],
      'label' => ts('Contribution Amount'),
    ];
    $lineItem = array_merge($defaults, $lineItem);
  }

  /**
   * Get a 'title' for the line item.
   *
   * This descriptor is used in message templates. It could conceivably
   * by used elsewhere but if so determination would likely move to the api.
   *
   * @param array $lineItem
   *
   * @return string
   */
  private function getLineItemTitle(array $lineItem): string {
    // Title is used in output for workflow templates.
    $htmlType = $this->getPriceFieldSpec($lineItem['price_field_id'])['html_type'] ?? NULL;
    $lineItemTitle = (!$htmlType || $htmlType === 'Text') ? $lineItem['label'] : $this->getPriceFieldSpec($lineItem['price_field_id'])['label'] . ' - ' . $lineItem['label'];
    if (!empty($lineItem['price_field_value_id'])) {
      $description = $this->getPriceFieldValueSpec($lineItem['price_field_value_id'])['description'] ?? '';
      if ($description) {
        $lineItemTitle .= ' ' . CRM_Utils_String::ellipsify($description, 30);
      }
    }
    return $lineItemTitle ?? '';
  }

  /**
   * Set the values for the ContributionRecur
   *
   * @param array $contributionRecurValues
   *
   * @return void
   */
  public function setContributionRecurValues(array $contributionRecurValues) {
    $this->contributionRecurValues = $contributionRecurValues;
  }

  /**
   * @param array $contributionValues
   *
   * @return void
   */
  public function setContributionValues(array $contributionValues) {
    $this->contributionValues = $contributionValues;
  }

  /**
   *  Calculate additional/automatic/required parameters for ContributionRecur
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  private function calculateContributionRecurValues() {
    if (!$this->getExistingContributionRecurID()) {
      if (empty($this->contributionRecurValues)) {
        // We are not creating a ContributionRecur. That is ok.
        return;
      }
      if (empty($this->contributionRecurValues['frequency_unit'])) {
        throw new CRM_Core_Exception('Order Create: Cannot create a recurring contribution without specifying frequency_unit');
      }
      if (empty($this->contributionRecurValues['frequency_interval'])) {
        $this->contributionRecurValues['frequency_interval'] = 1;
      }

      // For a recur, the only mandatory (ie. no defaults) params are amount, contact_id
      $this->contributionRecurValues['contact_id'] = $this->contributionRecurValues['contact_id'] ?? $this->contributionValues['contact_id'] ?? 'user_contact_id';
      $this->contributionRecurValues['amount'] = $this->getTotalAmount();
      // We set financialType because Order API has code to set the default for a Contribution
      if (empty($this->contributionRecurValues['financial_type_id'])) {
        $this->contributionRecurValues['financial_type_id'] = $this->getDefaultFinancialTypeID();
      }
    }
  }

  /**
   * Calculate additional/automatic/required parameters for Contribution
   *
   * @return void
   * @throws \CRM_Core_Exception
   */
  private function calculateContributionValues(): void {
    $this->contributionValues['total_amount'] = $this->getTotalAmount();
    $this->contributionValues['tax_amount'] = $this->getTotalTaxAmount();
    $this->contributionValues['amount_level'] = $this->contributionValues['amount_level'] ?? $this->getAmountLevel();
    $this->contributionValues['contribution_status_id:name'] = 'Pending';
    if ($this->getExistingContributionRecurID()) {
      $this->contributionValues['contribution_recur_id'] = $this->getExistingContributionRecurID();
    }
    // If we specify a future start_date for recur, the Contribution should also use that date (unless overridden)
    // @todo: Maybe we should also make it a template contribution?
    if (isset($this->contributionRecurValues['start_date']) && !isset($this->contributionValues['receive_date'])) {
      $this->contributionValues['receive_date'] = $this->contributionRecurValues['start_date'];
    }
  }

  /**
   * Reconcile the params a Contribution and its ContributionRecur must agree on
   * ('currency', 'is_test'): copy a value supplied on only one side to the other,
   * and reject a pair that disagree.
   *
   * @throws \CRM_Core_Exception
   */
  private function calculateSharedValues(): void {
    if (empty($this->contributionRecurValues)) {
      // There is no ContributionRecur to reconcile with, and writing a shared value
      // into contributionRecurValues here would make calculateContributionRecurValues()
      // treat this as a request to create one.
      return;
    }
    foreach (['currency', 'is_test'] as $field) {
      $recurValue = $this->contributionRecurValues[$field] ?? NULL;
      $contributionValue = $this->contributionValues[$field] ?? NULL;

      if ($recurValue === NULL) {
        if ($contributionValue !== NULL) {
          $this->contributionRecurValues[$field] = $contributionValue;
        }
      }
      elseif ($contributionValue === NULL) {
        $this->contributionValues[$field] = $recurValue;
      }
      // Loose comparison because is_test reaches us as a bool, int or string
      // depending on the caller.
      elseif ($recurValue != $contributionValue) {
        throw new CRM_Core_Exception("Order Create: '$field' must match between the Contribution and the ContributionRecur");
      }
    }
  }

  /**
   * @return $this
   *
   * @internal Access through apiv4 Order api only. Signature subject to change.
   *
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function validate(): CRM_Financial_BAO_Order {
    // Reconcile the values the Contribution & ContributionRecur must share, before
    // either set of values is completed below.
    $this->calculateSharedValues();
    // Then we calculate remaining parameters for Contribution/ContributionRecur
    $this->calculateContributionRecurValues();
    $this->calculateContributionValues();
    // Then we get/calculate the lineitems - they won't have related entity IDs Membership/Participant etc. for new records.
    $this->getLineItems();
    return $this;
  }

  /**
   * @return array
   *
   * @internal Access through apiv4 Order api only. Signature subject to change.
   *
   * @throws \CRM_Core_Exception
   */
  public function save(): Result {
    // Now we must save/create a ContributionRecur before we create related entity IDs because ContributionRecurID is
    //   linked to some related entities, eg. Membership.
    $this->saveContributionRecur();

    // Lines sharing an 'identifier' belong to one entity (eg. two price
    // fields selected for one registration, belonging to one Participant).
    // The entity-creation fields (entity_id/entity_id.*) may be on any line
    // in the group, but at least one line in the group must declare the real
    // entity_table - it is not inferred, since nothing about an 'identifier'
    // itself says what kind of entity it is. Two passes, so the result does
    // not depend on which line in the array happens to carry which fields:
    // first group line indexes by identifier, then save one entity per
    // group (or per line, for lines with no identifier) and stamp the
    // resulting entity_table/entity_id onto every line in the group.
    $rawLineItems = $this->getRawLineItems();
    $indexesByIdentifier = [];
    foreach ($rawLineItems as $index => $lineItem) {
      $identifier = $lineItem['identifier'] ?? NULL;
      if ($identifier !== NULL) {
        $indexesByIdentifier[$identifier][] = $index;
      }
    }

    $processedIndexes = [];
    foreach ($indexesByIdentifier as $indexes) {
      $group = array_map(fn($i) => $rawLineItems[$i], $indexes);
      $entityTable = NULL;
      foreach ($group as $lineItem) {
        if (!empty($lineItem['entity_table']) && $lineItem['entity_table'] !== 'civicrm_contribution') {
          $entityTable = $lineItem['entity_table'];
        }
      }
      if (!$entityTable) {
        throw new CRM_Core_Exception('Line items sharing an identifier must declare entity_table on (at least) the line providing the entity_id/entity_id.* details.');
      }
      $group = array_map(fn($lineItem) => ['entity_table' => $entityTable] + $lineItem, $group);
      $entityID = $this->saveLineItemEntity($group);
      foreach ($indexes as $index) {
        $this->setLineItemValue('entity_table', $entityTable, $index);
        $this->setLineItemValue('entity_id', $entityID, $index);
        $processedIndexes[$index] = TRUE;
      }
    }

    foreach ($rawLineItems as $index => $lineItem) {
      // Save entities first, so we can get the Entity ID.
      if (!isset($processedIndexes[$index]) && ($lineItem['entity_table'] ?? 'civicrm_contribution') !== 'civicrm_contribution') {
        $this->setLineItemValue('entity_id', $this->saveLineItemEntity([$lineItem]), $index);
      }
    }
    $this->contributionValues['line_item'] = [$this->getLineItems()];

    $result = Contribution::create(FALSE)
      ->setValues($this->contributionValues)->execute();
    $contributionID = (int) $result->first()['id'];
    $this->saveOrderCompletionMetadata($contributionID);
    if ($this->contributionValues['total_amount'] == 0.0) {
      // The order is created Pending, but a $0 order has nothing to pay, so record
      // the payment of 0 that settles it. That completes the order through the same
      // path a paid order takes, activating its memberships and participants.
      CRM_Financial_BAO_Payment::create([
        'contribution_id' => $contributionID,
        'total_amount' => 0,
        'trxn_date' => CRM_Utils_Time::getTime('YmdHis'),
        'is_send_contribution_notification' => FALSE,
      ]);
    }
    return $result;
  }

  /**
   * Save any order completion metadata against the now-created contribution
   * and/or its line items.
   *
   * 'order_completion_metadata' on a line item is not a real LineItem field -
   * it rides through unused (and gets silently dropped at the DAO layer by
   * CRM_Price_BAO_LineItem::create()) until here, where we read it back off
   * $this->lineItems and save it properly now that the line items have real
   * ids.
   *
   * @param int $contributionID
   *
   * @throws \CRM_Core_Exception
   */
  private function saveOrderCompletionMetadata(int $contributionID): void {
    $lineItemMetadataByIndex = [];
    foreach ($this->getLineItems() as $index => $lineItem) {
      if (!empty($lineItem['order_completion_metadata'])) {
        $lineItemMetadataByIndex[$index] = $lineItem['order_completion_metadata'];
      }
    }
    if (!$this->orderCompletionMetadata && !$lineItemMetadataByIndex) {
      return;
    }
    if ($this->orderCompletionMetadata) {
      OrderCompletionMetadata::create(FALSE)
        ->setValues([
          'contribution_id' => $contributionID,
          'metadata' => $this->orderCompletionMetadata,
        ])
        ->execute();
    }
    if (!$lineItemMetadataByIndex) {
      return;
    }
    // Line items are saved in the same order they were submitted, so match
    // the ones with metadata to save against their real ids positionally.
    $savedLineItemIDs = LineItem::get(FALSE)
      ->addWhere('contribution_id', '=', $contributionID)
      ->addSelect('id')
      ->addOrderBy('id')
      ->execute()
      ->column('id');
    $submittedIndexes = array_keys($this->getLineItems());
    foreach ($lineItemMetadataByIndex as $index => $metadata) {
      $position = array_search($index, $submittedIndexes, TRUE);
      OrderCompletionMetadata::create(FALSE)
        ->setValues([
          'contribution_id' => $contributionID,
          'line_item_id' => $savedLineItemIDs[$position],
          'metadata' => $metadata,
        ])
        ->execute();
    }
  }

  /**
   * This will create a ContributionRecur if (at least) frequency_unit is set in $this->contributionRecurValues
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  private function saveContributionRecur(): void {
    if (!$this->getExistingContributionRecurID()) {
      if (empty($this->contributionRecurValues)) {
        // We are not creating a ContributionRecur. That is ok.
        return;
      }

      $contributionRecur = ContributionRecur::create(FALSE)
        ->setValues($this->contributionRecurValues)
        ->execute()
        ->single();
      $this->setExistingContributionRecurID($contributionRecur['id']);
    }
  }

  /**
   * Save the entity related to a group of line items.
   *
   * There is usually just one line item - the exception is lines tagged
   * with a shared 'identifier' (eg. two price fields selected for one
   * Participant), which are one entity split across several lines. The
   * entity-defining fields (entity_id/entity_id.*, to create or target an
   * existing record) may be on any line in the group.
   *
   * @param array $lineItems
   *
   * @return int
   * @throws \CRM_Core_Exception
   */
  private function saveLineItemEntity(array $lineItems): int {
    $firstLine = reset($lineItems);
    $entity = CRM_Core_DAO_AllCoreTables::getEntityNameForTable($firstLine['entity_table']);
    $entityValues = [];
    foreach ($lineItems as $lineItem) {
      if (!empty($lineItem['entity_id'])) {
        $entityValues['id'] = $lineItem['entity_id'];
      }
      foreach ($lineItem as $fieldName => $fieldValue) {
        if (str_starts_with($fieldName, 'entity_id.')) {
          $entityValues[substr($fieldName, 10)] = $fieldValue;
        }
      }
    }
    if (empty($entityValues['id'])) {
      // Not an update, include any relevant values (e.g. contact_id) from the contribution
      // entity values if not present already in EntityFields.
      $fields = (array) civicrm_api4($entity, 'getfields', ['checkPermissions' => FALSE])->indexBy('name');
      $carryOverFields = array_intersect_key($this->contributionValues, $fields);
      if ($entity === 'Participant') {
        $carryOverFields += array_filter([
          'fee_amount' => array_sum(array_column($lineItems, 'line_total')),
          'fee_level' => array_values(array_unique(array_column($lineItems, 'label'))),
        ]);
      }
      $entityValues += $carryOverFields;

      if ($entity === 'Membership') {
        // If we have a recurring contribution link it to the membership.
        if (empty($entityValues['contribution_recur_id']) && $this->getExistingContributionRecurID()) {
          $entityValues['contribution_recur_id'] = $this->getExistingContributionRecurID();
        }

        // We can pass in API4 pseudoconstant, eg. membership_type_id:name but that will be overridden if we
        //   also pass in membership_type_id on the lineItem.
        // membership_type_id is a special-case because it has it's own field on PriceFieldValue.
        // If a membership_type_id pseudoconstant was passed in use that, otherwise fall back to membership_type_id on lineitem if set.
        if (!empty($firstLine['membership_type_id'])) {
          $membershipTypeKeys = array_filter($entityValues, function($key) {
            return str_starts_with($key, 'membership_type_id');
          }, ARRAY_FILTER_USE_KEY);
          $membershipTypeKey = array_key_first($membershipTypeKeys);
          if (empty($membershipTypeKey)) {
            $entityValues['membership_type_id'] = $firstLine['membership_type_id'];
          }
        }

        if (empty($entityValues['join_date']) && !empty($this->contributionValues['receive_date'])) {
          // Prefer Membership.join_date, if not set use Contribution receive_date
          $entityValues['join_date'] = $this->contributionValues['receive_date'];
        }

        // We can pass in API4 pseudoconstant, eg. status_id:name but that will be overridden if we
        //   calculate and set status_id. Check if we already have a pseudoconstant-style status_id first.
        $statusIDKeys = array_filter($entityValues, function($key) {
          return str_starts_with($key, 'status_id');
        }, ARRAY_FILTER_USE_KEY);
        $statusIDKey = array_key_first($statusIDKeys);
        if (empty($statusIDKey) || empty($entityValues[$statusIDKey])) {
          // For the Membership entity, we didn't pass in a value for "status" so we are going to calculate membership status
          //   from membership dates and membership type.
          $entityValues['status_id:name'] = 'Pending';
        }
      }
    }
    if (array_keys($entityValues) === ['id']) {
      // Nothing to save.
      return $entityValues['id'];
    }
    return civicrm_api4($entity, 'save', [
      'records' => [$entityValues],
      'checkPermissions' => FALSE,
    ])->first()['id'];
  }

  /**
   * @return int|null
   */
  public function getExistingContributionID(): ?int {
    return $this->existingContributionID;
  }

  /**
   * @param int|null $existingContributionID
   *
   * @return void
   */
  public function setExistingContributionID(?int $existingContributionID): void {
    $this->existingContributionID = $existingContributionID;
  }

  /**
   * @return int|null
   */
  public function getExistingContributionRecurID(): ?int {
    return $this->existingContributionRecurID;
  }

  /**
   * @param int|null $existingContributionRecurID
   *
   * @return void
   */
  public function setExistingContributionRecurID(?int $existingContributionRecurID): void {
    $this->existingContributionRecurID = $existingContributionRecurID;
    // Also set the value on the Contribution
    $this->contributionValues['contribution_recur_id'] = $existingContributionRecurID;
  }

  /**
   * Get the relevant line item.
   *
   * @param int $priceFieldID
   *
   * @return array
   *
   * @todo: Copied from CRM_Price_BAO_PriceSet so we can refactor/simplify/remove
   */
  private function getLine(int $priceFieldID): array {
    $priceSelection = $this->getPriceSelection();
    $priceField = $this->getPriceFieldSpec($priceFieldID);

    switch ($priceField['html_type']) {
      case 'Text':
        // special case if the user entered a zero amount/qty - nothing was really selected.
        // Negative amounts are legitimate here (e.g. a refund/adjustment), unlike the
        // Select/Radio case below where a non-positive value can only mean "-none-".
        if ($priceSelection["price_{$priceFieldID}"] == 0) {
          break;
        }
        $firstOption = reset($priceField['options']);
        $params = [
          "price_{$priceFieldID}" => [$firstOption['id'] => $priceSelection["price_{$priceFieldID}"]],
        ];
        CRM_Price_BAO_LineItem::format($priceFieldID, $params, $priceField, $lineItem);
        $optionValueId = key($priceField['options']);
        if (!empty($priceField['options'][$optionValueId]['tax_rate'])) {
          $lineItem = self::setTaxOnLineItem($priceField, $lineItem, $optionValueId);
        }
        break;

      case 'Select':
      case 'Radio':
        // special case if user select -none-
        if ($priceSelection["price_{$priceFieldID}"] <= 0) {
          break;
        }

        // Sometimes the amount is overridden by the amount on the form.
        // This is notably the case with memberships and we need to put this amount
        // on the line item rather than the calculated amount.
        // This seems to only affect radio link items as that is the use case for the 'quick config'
        // set up (which allows a free form field).
        // Can only override if there is only one priceField
        if (is_array($priceSelection["price_{$priceFieldID}"]) && count($priceSelection["price_{$priceFieldID}"]) === 1) {
          $amountOverride = $this->getOverrideTotalAmount() !== FALSE ? $this->getOverrideTotalAmount() : NULL;
        }

        $params = [
          "price_{$priceFieldID}" => [$priceSelection["price_{$priceFieldID}"] => 1],
        ];
        CRM_Price_BAO_LineItem::format($priceFieldID, $params, $priceField, $lineItem, $amountOverride ?? NULL);
        $optionValueId = CRM_Utils_Array::key(1, $params["price_{$priceFieldID}"]);
        if (!empty($priceField['options'][$optionValueId]['tax_rate'])) {
          $lineItem = self::setTaxOnLineItem($priceField, $lineItem, $optionValueId);
        }
        break;

      case 'CheckBox':
        CRM_Price_BAO_LineItem::format($priceFieldID, $priceSelection, $priceField, $lineItem);
        foreach ($priceSelection["price_{$priceFieldID}"] as $optionValueId => $option) {
          if (!empty($priceField['options'][$optionValueId]['tax_rate'])) {
            $lineItem = self::setTaxOnLineItem($priceField, $lineItem, $optionValueId);
          }
        }
        break;
    }

    return $lineItem ?? [];
  }

  /**
   * Set the tax rate, and the tax details when provided, on a line item.
   *
   * Wraps getTaxForLineItem() so callers need a single call. The tax_details
   * key is only set when there is a breakdown, and is removed otherwise, so a
   * stale value can never be left on the line item.
   *
   * @param array $lineItem
   *   Line item to update. Must contain financial_type_id.
   * @param int|null $contactID
   *   The paying contact, if known.
   *
   * @throws \CRM_Core_Exception
   */
  public static function applyTaxToLineItem(array &$lineItem, ?int $contactID = NULL): void {
    $tax = self::getTaxForLineItem($lineItem, $contactID);
    $lineItem['tax_rate'] = $tax['tax_rate'];
    if (isset($tax['tax_details'])) {
      $lineItem['tax_details'] = $tax['tax_details'];
    }
    else {
      unset($lineItem['tax_details']);
    }
  }

  /**
   * Get the tax rate, and optionally the tax details, for a line item.
   *
   * This is the single place where the applicable tax is determined: the
   * rate of the financial type, which extensions can alter by listening to
   * 'civi.financial.alterTaxRate'.
   *
   * @param array $lineItem
   *   Must contain financial_type_id. line_total is used to compute detail amounts.
   * @param int|null $contactID
   *   The paying contact, if known.
   * @param int|null $eventID
   *   The event registered for, if any.
   *
   * @return array
   *   [
   *     'tax_rate' => float,
   *     'tax_details' => [['name' => string, 'rate' => float, 'amount' => float], ...] (optional)
   *   ]
   *   tax_details is only set when the taxes differ from the financial type rate.
   *
   * @throws \CRM_Core_Exception
   */
  public static function getTaxForLineItem(array $lineItem, ?int $contactID = NULL, ?int $eventID = NULL): array {
    $financialTypeID = (int) ($lineItem['financial_type_id'] ?? 0);
    if (!$financialTypeID) {
      throw new CRM_Core_Exception('Line item has no financial_type_id.');
    }
    $taxRates = CRM_Core_PseudoConstant::getTaxRates();
    if (!isset($taxRates[$financialTypeID])) {
      // No sales tax account to book the tax to.
      return ['tax_rate' => 0.0];
    }
    $defaultRate = (float) $taxRates[$financialTypeID];

    $event = new AlterTaxRateEvent($lineItem, $contactID, $defaultRate, $eventID);
    \Civi::dispatcher()->dispatch('civi.financial.alterTaxRate', $event);

    $result = ['tax_rate' => $event->getTaxRate()];
    $taxDetails = $event->getTaxDetails();
    if (!$taxDetails && $event->getTaxRate() !== $defaultRate) {
      // Single default entry, so the altered rate is kept with the line item.
      $taxDetails = [['name' => Civi::settings()->get('tax_term') ?: ts('Sales Tax'), 'rate' => $event->getTaxRate()]];
    }
    if ($taxDetails) {
      $lineTotal = (float) ($lineItem['line_total'] ?? 0);
      $result['tax_details'] = self::allocateTaxAmount($taxDetails, $result['tax_rate'] / 100 * $lineTotal);
    }
    return $result;
  }

  /**
   * Get the tax that was applied to a stored line item.
   *
   * Tax details are only stored when the taxes differed from the financial
   * type rate, so without details the financial type rate applies.
   *
   * @param array|null $taxDetails
   * @param int $financialTypeID
   *
   * @return array
   *   Same format as getTaxForLineItem().
   */
  public static function getTaxFromDetails(?array $taxDetails, int $financialTypeID): array {
    if ($taxDetails) {
      return [
        'tax_rate' => (float) array_sum(array_column($taxDetails, 'rate')),
        'tax_details' => array_values($taxDetails),
      ];
    }
    return ['tax_rate' => (float) (CRM_Core_PseudoConstant::getTaxRates()[$financialTypeID] ?? 0)];
  }

  /**
   * Split a tax amount between the taxes, prorata of their rates.
   *
   * Amounts are rounded to 2 decimals, any rounding difference is put on the
   * last tax so that they add up to the (rounded) tax amount.
   *
   * @param array $taxDetails
   * @param float $taxAmount
   *
   * @return array
   *   The taxes, with 'amount' set.
   */
  public static function allocateTaxAmount(array $taxDetails, float $taxAmount): array {
    $taxDetails = array_values($taxDetails);
    $totalRate = (float) array_sum(array_column($taxDetails, 'rate'));
    $remaining = round($taxAmount, 2);
    $lastIndex = array_key_last($taxDetails);
    foreach ($taxDetails as $index => $tax) {
      if ($index === $lastIndex) {
        $taxDetails[$index]['amount'] = round($remaining, 2);
        break;
      }
      $amount = $totalRate ? round($taxAmount * $tax['rate'] / $totalRate, 2) : 0.0;
      $taxDetails[$index]['amount'] = $amount;
      $remaining -= $amount;
    }
    return $taxDetails;
  }

  /**
   * Get the tax rates of the financial types that have a sales tax account.
   *
   * Equivalent of CRM_Core_PseudoConstant::getTaxRates(), altered by tax listeners.
   *
   * @param int|null $contactID
   *   The paying contact, if known.
   *
   * @return array
   *   Rates keyed by financial type ID.
   * @throws \CRM_Core_Exception
   */
  public static function getTaxRatesForContact(?int $contactID = NULL): array {
    $taxRates = [];
    foreach (array_keys(CRM_Core_PseudoConstant::getTaxRates()) as $financialTypeID) {
      $taxRates[$financialTypeID] = self::getTaxForLineItem(['financial_type_id' => $financialTypeID], $contactID)['tax_rate'];
    }
    return $taxRates;
  }

  /**
   * Function to set tax_amount and tax_rate in LineItem.
   *
   * @param array $priceField
   * @param array $lineItem
   * @param int $optionValueId
   *
   * @return array
   *
   * @todo: Copied from CRM_Price_BAO_PriceSet so we can refactor/simplify/remove
   */
  private static function setTaxOnLineItem(array $priceField, array $lineItem, int $optionValueId): array {
    // Here we round - i.e. after multiplying by quantity
    if ($priceField['html_type'] === 'Text') {
      $taxAmount = round($priceField['options'][$optionValueId]['tax_amount'] * $lineItem[$optionValueId]['qty'], 2);
    }
    else {
      $taxAmount = round($priceField['options'][$optionValueId]['tax_amount'], 2);
    }
    $taxRate = $priceField['options'][$optionValueId]['tax_rate'];
    $lineItem[$optionValueId]['tax_amount'] = $taxAmount;
    $lineItem[$optionValueId]['tax_rate'] = $taxRate;
    return $lineItem;
  }

}
