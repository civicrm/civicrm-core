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

use Civi\Api4\PriceField;
use Civi\Api4\PriceFieldValue;
use Civi\Api4\PriceSet;
use Civi\Api4\PriceSetEntity;

/**
 * Trait PriceSetTrait
 *
 * Trait for working with Price Sets in tests
 */
trait CRMTraits_Financial_PriceSetTrait {

  /**
   * Get the created price set id.
   *
   * @param string $key
   *
   * @return int
   */
  protected function getPriceSetID(string $key = 'membership'):int {
    if (isset($this->ids['PriceSet'][$key])) {
      return $this->ids['PriceSet'][$key];
    }
    if (count($this->ids['PriceSet']) === 1) {
      return reset($this->ids['PriceSet']);
    }
    throw new \LogicException("Price set '$key' was not created");
  }

  /**
   * Get the appropriate price field label for the given contribution page.
   *
   * This works for quick config pages with only one option.
   *
   * @param int $contributionPageID
   *
   * @return string
   *
   * @noinspection PhpUnhandledExceptionInspection
   * @noinspection PhpDocMissingThrowsInspection
   */
  protected function getPriceFieldLabelForContributionPage(int $contributionPageID): string {
    $this->ids['PriceSet']['contribution_page' . $contributionPageID] = (int) PriceSetEntity::get(FALSE)
      ->addWhere('entity_id', '=', $contributionPageID)
      ->addWhere('entity_table', '=', 'civicrm_contribution_page')
      ->addSelect('price_set_id')->execute()->first()['price_set_id'];
    $priceFieldID = PriceField::get(FALSE)->addWhere('price_set_id', '=', $this->ids['PriceSet']['contribution_page' . $contributionPageID])
      ->addSelect('id')->execute()->first()['id'];
    return 'price_' . $priceFieldID;
  }

  /**
   * Get the created price field id.
   *
   * @param string $key
   *
   * @return int
   */
  protected function getPriceFieldID(string $key = 'membership'):int {
    return $this->ids['PriceField'][$key];
  }

  /**
   * Create a contribution with 2 line items.
   *
   * This also involves creating t
   *
   * @param $params
   * @param array $lineItemFinancialTypes
   *   Financial Types, if an override is intended.
   * @param string $identifier
   *   Name to identify price set.
   */
  protected function createContributionWithTwoLineItemsAgainstPriceSet($params, array $lineItemFinancialTypes = [], string $identifier = 'Donation'): void {
    $params = (array) array_merge([
      'total_amount' => 300,
      'financial_type_id' => 'Donation',
      'contribution_status_id' => 'Pending',
    ], $params);
    foreach ($this->createPriceSet($identifier) as $key => $priceField) {
      $financialTypeID = (!empty($lineItemFinancialTypes) ? array_shift($lineItemFinancialTypes) : $priceField['financial_type_id']);
      $params['line_items'][]['line_item'][$key] = [
        'price_field_id' => $priceField['price_field_id'],
        'price_field_value_id' => $priceField['id'],
        'label' => $priceField['label'],
        'field_title' => $priceField['label'],
        'qty' => 1,
        'unit_price' => $priceField['amount'],
        'line_total' => $priceField['amount'],
        'financial_type_id' => $financialTypeID,
        'entity_table' => 'civicrm_contribution',
      ];
    }
    $order = $this->callAPISuccess('Order', 'create', $params + ['version' => 3]);
    $this->callAPISuccess('Payment', 'create', [
      'contribution_id' => $order['id'],
      'total_amount' => $params['total_amount'],
      'version' => 3,
    ]);
  }

  /**
   * Create a non-quick-config price set with all memberships in it.
   *
   * The price field is of type checkbox and each price-option
   * corresponds to a membership type
   */
  protected function createMembershipPriceSet(): void {
    $this->ids['PriceSet']['membership'] = (int) $this->callAPISuccess('PriceSet', 'create', [
      'is_quick_config' => 0,
      'extends' => 'CiviMember',
      'financial_type_id' => $this->getFinancialTypeID('Donation'),
      'title' => 'my Page',
    ])['id'];

    $this->ids['PriceField']['membership'] = (int) $this->callAPISuccess('PriceField', 'create', [
      'price_set_id' => $this->getPriceSetID(),
      'label' => 'Memberships',
      'html_type' => 'Checkbox',
    ])['id'];

    // Add a few variants to assign.
    $labels = ['Shoe eating goat', 'Long Haired Goat', 'Pesky rabbit', 'Rabbits are goats too', 'Runaway rabbit'];
    $amounts = [10, 20, 259, 88, 133];
    $membershipNumTerms = [1, 1, 2, 1, 1, 1];
    foreach ($this->ids['MembershipType'] as $membershipKey => $membershipTypeID) {
      $this->ids['PriceFieldValue'][$membershipKey] = $this->callAPISuccess('price_field_value', 'create', [
        'price_set_id' => $this->ids['PriceSet'],
        'price_field_id' => $this->ids['PriceField']['membership'],
        'label' => array_shift($labels),
        'amount' => array_shift($amounts),
        'financial_type_id' => 'Member Dues',
        'membership_type_id' => $membershipTypeID,
        'membership_num_terms' => array_shift($membershipNumTerms),
      ])['id'];
    }
  }

  /**
   * Set up a membership block (quick config) price set.
   *
   * This creates a price set consistent with a contribution
   * page with non-quick config membership and an optional
   * additional contribution non-membership amount.
   *
   * @noinspection PhpDocMissingThrowsInspection
   * @noinspection PhpUnhandledExceptionInspection
   */
  protected function setUpMembershipBlockPriceSet(): void {
    $this->ids['PriceSet']['membership_block'] = PriceSet::create(FALSE)
      ->setValues([
        'is_quick_config' => TRUE,
        'extends' => 'CiviMember',
        'name' => 'Membership Block',
        'title' => 'Membership, not quick config',
      ])
      ->execute()->first()['id'];

    $priceField = $this->callAPISuccess('PriceField', 'create', [
      'price_set_id' => $this->ids['PriceSet']['membership_block'],
      'name' => 'membership_amount',
      'label' => 'Membership Amount',
      'html_type' => 'Radio',
      'sequential' => 1,
    ]);
    $this->ids['PriceField']['membership'] = $priceField['id'];

    foreach ($this->ids['MembershipType'] as $membershipTypeID) {
      $priceFieldValue = $this->callAPISuccess('price_field_value', 'create', [
        'name' => 'membership_amount',
        'label' => 'Membership Amount',
        'amount' => CRM_Member_BAO_MembershipType::getMembershipType($membershipTypeID)['minimum_fee'],
        'financial_type_id' => 'Donation',
        'format.only_id' => TRUE,
        'membership_type_id' => $membershipTypeID,
        'price_field_id' => $priceField['id'],
      ]);
      $key = 'membership_' . strtolower(CRM_Member_BAO_MembershipType::getMembershipType($membershipTypeID)['name']);
      $this->ids['PriceFieldValue'][$key] = $priceFieldValue;
    }
    if (!empty($this->ids['MembershipType']['org2'])) {
      $priceField = $this->callAPISuccess('price_field', 'create', [
        'price_set_id' => reset($this->ids['PriceSet']),
        'name' => 'membership_org2',
        'label' => 'Membership Org2',
        'html_type' => 'Checkbox',
        'sequential' => 1,
      ]);
      $this->ids['PriceField']['org2'] = $priceField['id'];

      $priceFieldValue = $this->callAPISuccess('price_field_value', 'create', [
        'name' => 'membership_org2',
        'label' => 'Membership org 2',
        'amount' => 55,
        'financial_type_id' => 'Member Dues',
        'format.only_id' => TRUE,
        'membership_type_id' => $this->ids['MembershipType']['org2'],
        'price_field_id' => $priceField['id'],
      ]);
      $this->ids['PriceFieldValue']['org2'] = $priceFieldValue;
    }
    $priceField = $this->callAPISuccess('price_field', 'create', [
      'price_set_id' => $this->ids['PriceSet']['membership_block'],
      'name' => 'Contribution',
      'label' => 'Contribution',
      'html_type' => 'Text',
      'sequential' => 1,
      'is_enter_qty' => 1,
    ]);
    $this->ids['PriceField']['contribution'] = $priceField['id'];
    $priceFieldValue = $this->callAPISuccess('price_field_value', 'create', [
      'name' => 'contribution',
      'label' => 'Give me money',
      'amount' => 88,
      'financial_type_id' => 'Donation',
      'format.only_id' => TRUE,
      'price_field_id' => $priceField['id'],
    ]);
    $this->ids['PriceFieldValue']['contribution'] = $priceFieldValue;
  }

  /**
   * Create a price set with one price field and its options.
   *
   * By default the price set extends CiviEvent with financial type Event Fee,
   * and the field is a CheckBox with two options, of 100 and 200.
   *
   * Each option takes the price set's financial type unless set (as
   * financial_type_id or financial_type_id:name).
   *
   * The ids are stored in $this->ids: the price set and field under
   * $identifier, and each option under "{$identifier}_{$optionKey}".
   *
   * @param string $identifier
   * @param array $priceSetValues
   *   Values for the price set, overriding the defaults.
   * @param array $priceFieldValues
   *   Values for the price field, overriding the defaults.
   * @param array|null $options
   *   PriceFieldValue values for each option, keyed by option key. Each
   *   option gets its key as weight unless set.
   *
   * @return array
   *   The created options, keyed by option key.
   */
  protected function createPriceSet(string $identifier = 'price_set_test', array $priceSetValues = [], array $priceFieldValues = [], ?array $options = NULL): array {
    $priceSetID = $this->createTestEntity('PriceSet', $this->withDefaultFinancialType(array_merge([
      'title' => 'Price Set ' . $identifier,
      'name' => $identifier,
      'is_active' => TRUE,
      'extends:name' => ['CiviEvent'],
    ], $priceSetValues), $this->getFinancialTypeID('Event Fee')), $identifier)['id'];
    $priceSetFinancialTypeID = PriceSet::get(FALSE)
      ->addWhere('id', '=', $priceSetID)
      ->addSelect('financial_type_id')
      ->execute()->single()['financial_type_id'];

    $priceFieldID = $this->createTestEntity('PriceField', array_merge([
      'label' => 'Price Field',
      'name' => 'Price_Field',
      'html_type' => 'CheckBox',
      'is_display_amounts' => TRUE,
      'weight' => 1,
      'options_per_line' => 1,
      'is_enter_qty' => TRUE,
    ], $priceFieldValues, ['price_set_id' => $priceSetID]), $identifier)['id'];

    $options ??= [
      1 => ['label' => 'Price Field 1', 'name' => 'Price Field 1', 'amount' => 100],
      2 => ['label' => 'Price Field 2', 'name' => 'Price Field 2', 'amount' => 200],
    ];
    $optionIDs = [];
    foreach ($options as $optionKey => $option) {
      $optionIDs[$optionKey] = $this->createTestEntity('PriceFieldValue', $this->withDefaultFinancialType(array_merge([
        'weight' => $optionKey,
      ], $option, ['price_field_id' => $priceFieldID]), $priceSetFinancialTypeID), $identifier . '_' . $optionKey)['id'];
    }
    $created = PriceFieldValue::get(FALSE)
      ->addWhere('id', 'IN', $optionIDs)
      ->execute()->indexBy('id');
    return array_map(fn($id) => $created[$id], $optionIDs);
  }

  /**
   * Add a financial type to api values that don't set one by id or name.
   *
   * @param array $values
   * @param int $financialTypeID
   *
   * @return array
   */
  private function withDefaultFinancialType(array $values, int $financialTypeID): array {
    if (!array_key_exists('financial_type_id:name', $values)) {
      $values += ['financial_type_id' => $financialTypeID];
    }
    return $values;
  }

  /**
   * Make a price set the one used by an entity, such as an event.
   *
   * Any price set already used by the entity is replaced.
   *
   * @param string $entityTable
   *   e.g. 'civicrm_event'.
   * @param int $entityID
   * @param int $priceSetID
   */
  protected function addPriceSetToEntity(string $entityTable, int $entityID, int $priceSetID): void {
    PriceSetEntity::save(FALSE)
      ->setMatch(['entity_table', 'entity_id'])
      ->addRecord([
        'entity_table' => $entityTable,
        'entity_id' => $entityID,
        'price_set_id' => $priceSetID,
      ])
      ->execute();
  }

  /**
   * Get the label for the form price field - eg price_6
   * @param string $key
   *
   * @return string
   */
  protected function getPriceFieldFormLabel(string $key): string {
    return 'price_' . $this->ids['PriceField'][$key];
  }

}
