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

use Civi\Api4\Note;
use Civi\Api4\Relationship;
use Civi\Api4\RelationshipType;

/**
 * @group headless
 */
class CRM_Contact_Form_RelationshipTest extends CiviUnitTestCase {

  public function tearDown(): void {
    $this->quickCleanup(['civicrm_relationship', 'civicrm_note']);
    parent::tearDown();
  }

  public function testCreateRelationshipWithNote(): void {
    $contactID = $this->individualCreate([], 0);
    $relatedContactID = $this->individualCreate([], 1);
    $relationshipTypeID = RelationshipType::get(FALSE)->addWhere('name_a_b', '=', 'Child of')->execute()->single()['id'];

    $this->getTestForm('CRM_Contact_Form_Relationship', [
      'relationship_type_id' => $relationshipTypeID . '_a_b',
      'related_contact_id' => (string) $relatedContactID,
      'note' => 'Met at the summer camp',
    ], [
      'cid' => $contactID,
      'action' => CRM_Core_Action::ADD,
    ])->processForm();

    $relationship = Relationship::get(FALSE)
      ->addWhere('contact_id_a', '=', $contactID)
      ->execute()->single();
    $this->assertSame($relatedContactID, $relationship['contact_id_b']);
    $note = Note::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_relationship')
      ->addWhere('entity_id', '=', $relationship['id'])
      ->execute()->single();
    $this->assertSame('Met at the summer camp', $note['note']);
  }

}
