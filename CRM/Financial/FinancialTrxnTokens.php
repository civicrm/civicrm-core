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
 * Class CRM_Event_Tokens
 *
 * Generate "event.*" tokens.
 */
class CRM_Financial_FinancialTrxnTokens extends CRM_Core_EntityTokens {

  /**
   * Get the entity name for api v4 calls.
   */
  protected function getApiEntityName(): string {
    return 'FinancialTrxn';
  }

  public function getCurrencyFieldName(): array {
    return ['currency'];
  }

}
