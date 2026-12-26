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
namespace Civi\CCase;

/**
 * Interface CaseChangeListener
 *
 * @package Civi\CCase
 */
interface CaseChangeListener {

  /**
   * @return mixed
   */
  public function onCaseChange(\Civi\CCase\Event\CaseChangeEvent $event);

}
