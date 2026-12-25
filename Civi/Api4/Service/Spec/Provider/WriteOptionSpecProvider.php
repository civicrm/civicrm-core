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

namespace Civi\Api4\Service\Spec\Provider;

use Civi\Api4\Service\Spec\FieldSpec;
use Civi\Api4\Service\Spec\RequestSpec;

/**
 * Values a BAO reads when saving that are not columns of its table.
 *
 * @service
 * @internal
 */
class WriteOptionSpecProvider extends \Civi\Core\Service\AutoService implements Generic\SpecProviderInterface {

  /**
   * @return array<string, array{0: string, 1: string}>
   *   Option name => [data type, description].
   */
  private static function getOptions(string $entity): array {
    $skipRecentView = ['skipRecentView' => ['Boolean', ts('Do not add the record to the recently viewed items.')]];
    return match ($entity) {
      'Activity' => $skipRecentView,
      'Address' => [
        'add_relationship' => ['Boolean', ts('Relate the contact to the household or organization whose address it shares (default yes).')],
      ],
      'Contact' => [
        'skip_greeting_processing' => ['Boolean', ts('Skip updating cached greeting and addressee strings.')],
      ],
      'Contribution' => $skipRecentView + [
        'line_item' => ['Array', ts('Line items to save, keyed by price set ID.')],
        'skipLineItem' => ['Boolean', ts('Skip creating a default line item for the contribution.')],
        'batch_id' => ['Integer', ts('Accounting batch ID for the contribution financial transaction.')],
        'payment_processor' => ['Integer', ts('Payment processor ID for the contribution.')],
        'payment_processor_id' => ['Integer', ts('Payment processor ID for the financial transaction.')],
        'card_type_id' => ['Integer', ts('Card type ID for the financial transaction.')],
        'pan_truncation' => ['String', ts('Last four digits of the payment card for the financial transaction.')],
      ],
      'ContributionRecur' => [
        'processor_message' => ['String', ts('Message from the payment processor, recorded on the cancellation activity.')],
      ],
      'Event' => [
        'skipFinancialType' => ['Boolean', ts('Skip syncing the event financial type to its quick-config price set.')],
      ],
      'Membership' => $skipRecentView + [
        'skipStatusCal' => ['Boolean', ts('Keep the given status instead of calculating it from the dates.')],
        'num_terms' => ['Integer', ts('Number of membership terms to calculate the dates for.')],
        'membership_activity_status' => ['String', ts('Status of the sign-up or renewal activity, by name.')],
        'exclude_is_admin' => ['Boolean', ts('Exclude admin-only statuses when calculating membership status.')],
        'modified_id' => ['Integer', ts('Contact ID recorded on the membership log and activity.')],
      ],
      'Participant' => $skipRecentView + [
        'note' => ['String', ts('Note to attach to the participant record.')],
      ],
      'Pledge' => [
        'scheduled_date' => ['Date', ts('Date of the first scheduled payment.')],
      ],
      'Relationship' => $skipRecentView + [
        'is_current_employer' => ['Boolean', ts('Make the organization the current employer of the individual.')],
      ],
      default => [],
    };
  }

  public function modifySpec(RequestSpec $spec): void {
    foreach (self::getOptions($spec->getEntity()) as $name => [$dataType, $description]) {
      $spec->addFieldSpec((new FieldSpec($name, $spec->getEntity(), $dataType))->setDescription($description));
    }
  }

  public function applies($entity, $action): bool {
    return $action === 'create' && in_array($entity, ['Activity', 'Address', 'Contact', 'Contribution', 'ContributionRecur', 'Event', 'Membership', 'Participant', 'Pledge', 'Relationship'], TRUE);
  }

}
