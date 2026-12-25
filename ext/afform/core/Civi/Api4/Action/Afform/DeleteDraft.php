<?php

namespace Civi\Api4\Action\Afform;

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\AfformSubmission;

/**
 * Delete the current user's saved draft of a form.
 *
 * @package Civi\Api4\Action\Afform
 */
class DeleteDraft extends AbstractProcessor {

  protected function processForm() {
    $cid = \CRM_Core_Session::getLoggedInContactID();
    if (!$cid) {
      throw new UnauthorizedException('Only authenticated users may delete a draft.');
    }
    return (array) AfformSubmission::delete(FALSE)
      ->addWhere('contact_id', '=', $cid)
      ->addWhere('status_id:name', '=', 'Draft')
      ->addWhere('afform_name', '=', $this->_afform['name'])
      ->execute();
  }

  protected function loadEntities() {
    // Not needed when deleting a draft
  }

}
