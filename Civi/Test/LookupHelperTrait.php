<?php

namespace Civi\Test;

/**
 * Helpers to look up the ids of records such as types and statuses by name.
 *
 * Use these rather than hard-coding ids, which differ between installs (and
 * are deliberately offset in tests).
 *
 * Ex: $this->getFinancialTypeID('Donation')
 */
trait LookupHelperTrait {

  /**
   * Get the id of a financial type.
   *
   * @param string $name
   *   e.g. 'Donation'.
   */
  protected function getFinancialTypeID(string $name): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Contribute_DAO_Contribution', 'financial_type_id', $name);
  }

  /**
   * Get the id of a contact type.
   *
   * @param string $name
   *   e.g. 'Individual'.
   */
  protected function getContactTypeID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_ContactType', $name, 'id', 'name');
  }

  /**
   * Get the id of a dedupe rule group.
   *
   * @param string $name
   *   e.g. 'IndividualSupervised'.
   */
  protected function getDedupeRuleGroupID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Dedupe_DAO_DedupeRuleGroup', $name, 'id', 'name');
  }

  /**
   * Get the id of a financial account.
   *
   * @param string $name
   *   e.g. 'Deposit Bank Account'.
   */
  protected function getFinancialAccountID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Financial_DAO_FinancialAccount', $name, 'id', 'name');
  }

  /**
   * Get the id of a payment instrument.
   *
   * @param string $name
   *   e.g. 'Check'.
   */
  protected function getPaymentInstrumentID(string $name): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Contribute_BAO_Contribution', 'payment_instrument_id', $name);
  }

  /**
   * Get the id of a location type.
   *
   * @param string $name
   *   e.g. 'Home'.
   */
  protected function getLocationTypeID(string $name): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Address', 'location_type_id', $name);
  }

  /**
   * Get the id of a payment processor type.
   *
   * @param string $name
   *   e.g. 'Dummy'.
   */
  protected function getPaymentProcessorTypeID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Financial_DAO_PaymentProcessorType', $name, 'id', 'name');
  }

  /**
   * Get the id of a participant status.
   *
   * @param string $name
   *   e.g. 'Registered'.
   */
  protected function getParticipantStatusID(string $name): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Event_BAO_Participant', 'status_id', $name);
  }

  /**
   * Get the id of a membership status.
   *
   * @param string $name
   *   e.g. 'New'.
   */
  protected function getMembershipStatusID(string $name): int {
    return (int) \CRM_Core_PseudoConstant::getKey('CRM_Member_BAO_Membership', 'status_id', $name);
  }

  /**
   * Get the id of an option group.
   *
   * @param string $name
   *   e.g. 'activity_type'.
   */
  protected function getOptionGroupID(string $name): ?int {
    return \CRM_Core_BAO_OptionGroup::getIdByName($name);
  }

  /**
   * Get the id (not the value) of an option value.
   *
   * @param string $optionGroupName
   *   e.g. 'preferred_communication_method'.
   * @param string $name
   *   e.g. 'Phone'.
   */
  protected function getOptionValueID(string $optionGroupName, string $name): ?int {
    return (int) \CRM_Core_OptionGroup::getRowValues($optionGroupName, $name, 'name', 'String', FALSE)['id'] ?? NULL;
  }

  /**
   * Get the id of a relationship type.
   *
   * @param string $nameAB
   *   e.g. 'Employee of'.
   */
  protected function getRelationshipTypeID(string $nameAB): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Contact_DAO_RelationshipType', $nameAB, 'id', 'name_a_b');
  }

  /**
   * Get the id of a profile (UFGroup).
   *
   * @param string $name
   *   e.g. 'name_and_address'.
   */
  protected function getProfileID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_UFGroup', $name, 'id', 'name');
  }

  /**
   * Get the id of a tag.
   *
   * @param string $name
   *   e.g. 'Major_Donor'.
   */
  protected function getTagID(string $name): int {
    return (int) \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_Tag', $name, 'id', 'name');
  }

  /**
   * Get the id of the price field of the default contribution price set.
   */
  protected function getDefaultContributionPriceFieldID(): int {
    $priceSet = \CRM_Price_BAO_PriceSet::getDefaultPriceSet();
    return (int) reset($priceSet)['priceFieldID'];
  }

  /**
   * Get the id of the price field value of the default contribution price set.
   */
  protected function getDefaultContributionPriceFieldValueID(): int {
    $priceSet = \CRM_Price_BAO_PriceSet::getDefaultPriceSet();
    return (int) reset($priceSet)['priceFieldValueID'];
  }

}
