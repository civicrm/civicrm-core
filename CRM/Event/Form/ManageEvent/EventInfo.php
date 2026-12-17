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
 * @package CRM
 * @copyright CiviCRM LLC https://civicrm.org/licensing
 */

use Civi\Api4\Event;

/**
 * This class generates form components for processing Event.
 */
class CRM_Event_Form_ManageEvent_EventInfo extends CRM_Event_Form_ManageEvent {
  use CRM_Custom_Form_CustomDataTrait;

  /**
   * Event type.
   *
   * @var int
   *
   * @deprecated - never set.
   */
  protected $_eventType;

  /**
   * Set variables up before form is built.
   *
   * @throws \CRM_Core_Exception
   */
  public function preProcess(): void {
    parent::preProcess();
    $this->setSelectedChild('settings');

    $entityID = $this->getEventID() ?: $this->_templateId;
    $this->assign('eventID', $entityID);
    // when custom data is included in this page
    if (!empty($_POST['hidden_custom'])) {
      $this->set('type', 'Event');
      $this->set('subType', $_POST['event_type_id'] ?? '');
      $this->assign('customDataSubType', $_POST['event_type_id'] ?? '');
      $this->set('entityId', $entityID);
    }
  }

  /**
   * Set default values for the form.
   *
   * For edit/view mode the default values are retrieved from the database.
   *
   * @return array
   */
  public function setDefaultValues() {
    $defaults = parent::setDefaultValues();

    // in update mode, we need to set custom data subtype to tpl
    if (!empty($defaults['event_type_id'])) {
      $this->assign('customDataSubType', $defaults['event_type_id']);
    }

    $showHideBlocks = new CRM_Core_ShowHideBlocks();
    // Show waitlist features or event_full_text if max participants set
    if (!empty($defaults['max_participants'])) {
      $showHideBlocks->addShow('id-waitlist');
      if (!empty($defaults['has_waitlist'])) {
        $showHideBlocks->addShow('id-waitlist-text');
        $showHideBlocks->addHide('id-event_full');
      }
      else {
        $showHideBlocks->addHide('id-waitlist-text');
        $showHideBlocks->addShow('id-event_full');
      }
    }
    else {
      $showHideBlocks->addHide('id-event_full');
      $showHideBlocks->addHide('id-waitlist');
      $showHideBlocks->addHide('id-waitlist-text');
    }

    $showHideBlocks->addToTemplate();
    $this->assign('elemType', 'table-row');

    $this->assign('description', $defaults['description'] ?? '');

    // Provide suggested text for event full and waitlist messages if they're empty
    $defaults['event_full_text'] ??= ts('This event is currently full.');

    $defaults['waitlist_text'] ??= ts('This event is currently full. However you can register now and get added to a waiting list. You will be notified if spaces become available.');
    $defaults['template_id'] = $this->_templateId;

    $eventID = $this->getEventID() ?: $this->_templateId;
    if ($eventID) {
      $defaults['tag'] = implode(',', CRM_Core_BAO_EntityTag::getTag($eventID, 'civicrm_event'));
    }

    return $defaults;
  }

  /**
   * Build the form object.
   *
   * @throws \CRM_Core_Exception
   */
  public function buildQuickForm(): void {
    //need to assign custom data type and subtype to the template
    $this->assign('customDataType', 'Event');
    if ($this->_eventType) {
      $this->assign('customDataSubType', $this->_eventType);
    }

    $this->_first = TRUE;
    $this->applyFilter('__ALL__', 'trim');
    $attributes = CRM_Core_DAO::getAttribute('CRM_Event_DAO_Event');

    if ($this->_isTemplate) {
      $this->add('text', 'template_title', ts('Template Title'), $attributes['template_title'], TRUE);
    }

    if ($this->copyFromID) {
      $this->preventAjaxSubmit();
    }
    elseif ($this->_action & CRM_Core_Action::ADD) {
      $eventTemplates = Event::get(FALSE)
        ->addWhere('is_template', '=', TRUE)
        ->addWhere('is_active', '=', TRUE)
        ->execute()
        ->column('template_title', 'id');
      $eventTemplates = array_filter($eventTemplates, fn($templateID) => $this->canCreateFrom($templateID), ARRAY_FILTER_USE_KEY);
      if (CRM_Utils_System::isNull($eventTemplates) && !$this->_isTemplate) {
        $url = CRM_Utils_System::url('civicrm/admin/eventTemplate', ['reset' => 1]);
        CRM_Core_Session::setStatus(ts('If you find that you are creating multiple events with similar settings, you may want to use the <a href="%1">Event Templates</a> feature to streamline your workflow.', [1 => $url]), ts('Tip'), 'info');
      }
      if (!CRM_Utils_System::isNull($eventTemplates)) {
        $this->add('select', 'template_id', ts('From Template'), ['' => ts('- select -')] + $eventTemplates, FALSE, ['class' => 'crm-select2 huge']);
      }
      // Make sure this form redirects properly
      $this->preventAjaxSubmit();
    }

    // add event title, make required if this is not a template
    $this->add('text', 'title', ts('Event Title'), $attributes['event_title'], !$this->_isTemplate);

    $this->addSelect('event_type_id',
      ['onChange' => "CRM.buildCustomData( 'Event', this.value );"],
      TRUE
    );

    //CRM-7362 --add campaigns.
    $campaignId = NULL;
    if ($this->_id) {
      $campaignId = CRM_Core_DAO::getFieldValue('CRM_Event_DAO_Event', $this->_id, 'campaign_id');
    }
    CRM_Campaign_BAO_Campaign::addCampaign($this, $campaignId);

    $tags = CRM_Core_BAO_Tag::getColorTags('civicrm_event');
    // Only added when event tags exist, so the template needs it declared either way.
    $this->addOptionalQuickFormElement('tag');
    if (!empty($tags)) {
      $this->add('select2', 'tag', ts('Tags'), $tags, FALSE, [
        'class' => 'huge',
        'placeholder' => ts('- select -'),
        'multiple' => TRUE,
      ]);
    }
    $parentNames = CRM_Core_BAO_Tag::getTagSet('civicrm_event');
    $eventID = $this->getEventID();
    CRM_Core_Form_Tag::buildQuickForm($this, $parentNames, 'civicrm_event', $eventID ?: $this->_templateId, FALSE, !$eventID);

    $this->addSelect('default_role_id', [], TRUE);

    $this->addSelect('participant_listing_id', ['placeholder' => ts('Disabled'), 'option_url' => NULL]);

    $this->add('textarea', 'summary', ts('Event Summary'), $attributes['summary']);
    $this->add('wysiwyg', 'description', ts('Complete Description'), $attributes['event_description'] + ['preset' => 'civievent']);
    $this->addToggle('is_public', ts('Include in Upcoming Events'));
    $this->addToggle('is_share', ts('Social media sharing links'));
    $this->addToggle('is_show_calendar_links', ts('Calendar links'));

    $this->add('datepicker', 'start_date', ts('Start'), [], !$this->_isTemplate, ['time' => TRUE]);
    $this->add('datepicker', 'end_date', ts('End'), [], FALSE, ['time' => TRUE]);

    $this->add('number', 'max_participants', ts('Max Number of Participants'),
      ['onchange' => "if (this.value != '') {cj('#id-waitlist').show(); showHideByValue('has_waitlist','0','id-waitlist-text','table-row','checkbox',false); showHideByValue('has_waitlist','0','id-event_full','table-row','checkbox',true); return;} else {cj('#id-event_full, #id-waitlist, #id-waitlist-text').hide(); return;}"]
    );
    $this->addRule('max_participants', ts('Max participants should be a positive number'), 'positiveInteger');

    $participantStatuses = CRM_Event_PseudoConstant::participantStatus();
    $waitlist = 0;
    if (in_array('On waitlist', $participantStatuses) and in_array('Pending from waitlist', $participantStatuses)) {
      $this->addToggle('has_waitlist', ts('Offer a Waitlist'), ['onclick' => "showHideByValue('has_waitlist','0','id-event_full','table-row','checkbox',true); showHideByValue('has_waitlist','0','id-waitlist-text','table-row','checkbox',false);"]);
      $this->add('textarea', 'waitlist_text', ts('Waitlist Message'), $attributes['waitlist_text']);
      $waitlist = 1;
    }
    $this->assign('waitlist', $waitlist);

    $this->add('textarea', 'event_full_text', ts('Message if Event Is Full'), $attributes['event_full_text']);

    $this->addToggle('is_active', ts('Event is active'));

    $this->addFormRule(['CRM_Event_Form_ManageEvent_EventInfo', 'formRule']);
    if ($this->isSubmitted()) {
      // The custom data fields are added to the form by an ajax form.
      // However, if they are not present in the element index they will
      // not be available from `$this->getSubmittedValue()` in post process.
      // We do not have to set defaults or otherwise render - just add to the element index.
      $this->addCustomDataFieldsToForm('Event', array_filter([
        'id' => $this->getEventID(),
        'event_type_id' => $_POST['event_type_id'],
      ]));
    }

    parent::buildQuickForm();
  }

  /**
   * Global validation rules for the form.
   *
   * @param array $values
   *
   * @return array
   *   list of errors to be posted back to the form
   */
  public static function formRule($values) {
    $errors = [];

    // Validate start/end date inputs
    if ($values['is_template'] != 1) {
      $validateDates = \CRM_Utils_Date::validateStartEndDatepickerInputs('start_date', $values['start_date'], 'end_date', $values['end_date']);
      if ($validateDates !== TRUE) {
        $errors[$validateDates['key']] = $validateDates['message'];
      }
    }

    return $errors;
  }

  /**
   * Process the form submission.
   */
  public function postProcess() {
    $params = array_merge($this->controller->exportValues($this->_name), $this->_submitValues);

    //format params
    $params['start_date'] ??= NULL;
    $params['end_date'] ??= NULL;
    $params['has_waitlist'] ??= FALSE;
    $params['is_active'] ??= FALSE;
    $params['is_public'] ??= FALSE;
    $params['is_share'] ??= FALSE;
    $params['is_show_calendar_links'] ??= FALSE;
    $params['default_role_id'] ??= FALSE;
    $params['id'] = $this->getEventID();
    if ($this->copyFromID) {
      // Copy the event from the url, which preProcess checked, as a template: its other settings are copied too
      $params['template_id'] = $this->copyFromID;
    }
    elseif ($this->getEventID()) {
      // Only a new event is created from a template
      unset($params['template_id']);
    }
    elseif (!empty($params['template_id'])) {
      $params['template_id'] = (int) $params['template_id'];
      if (!$this->canCreateFrom($params['template_id'], TRUE)) {
        CRM_Core_Error::statusBounce(ts('You do not have permission to access this page.'));
      }
    }
    //merge params with defaults from templates
    if (!empty($params['template_id'])) {
      $params = array_merge(CRM_Event_BAO_Event::getTemplateDefaultValues($params['template_id']), $params);
    }

    $customValues = $this->getSubmittedValues();
    if (!$this->getEventID()) {
      // A new event's custom fields come filled in from the template or the event being copied, named
      // after its stored values (custom_N_ROWID). Save them as new values: otherwise a new file would
      // replace that event's file.
      foreach ($customValues as $key => $value) {
        if (preg_match('/^custom_(\d+)_\d+$/', (string) $key, $matches)) {
          unset($customValues[$key]);
          $customValues["custom_{$matches[1]}_-1"] = $value;
        }
      }
    }
    $params['custom'] = CRM_Core_BAO_CustomField::postProcess($customValues,
      $this->getEventID(),
      'Event'
    );

    // now that we have the event’s id, do some more template-based stuff
    if (!empty($params['template_id'])) {
      $event = CRM_Event_BAO_Event::copy($params['template_id'], $params);
    }
    else {
      $event = CRM_Event_BAO_Event::create($params);
    }

    $this->set('id', $event->id);
    //add event to tags
    if (isset($params['tag'])) {
      $params['tag'] = array_flip(explode(',', $params['tag']));
      CRM_Core_BAO_EntityTag::create($params['tag'], 'civicrm_event', $event->id);
    }
    if (isset($params['event_taglist']) && !empty($params['event_taglist'])) {
      CRM_Core_Form_Tag::postProcess($params['event_taglist'], $event->id, 'civicrm_event');
    }
    $this->postProcessHook();

    if ($this->_action & CRM_Core_Action::ADD) {
      $url = CRM_Utils_System::url('civicrm/event/manage/location', "action=update&reset=1&id={$event->id}");
      CRM_Utils_System::redirect($url);
    }

    parent::endPostProcess();
  }

  /**
   * Return a descriptive name for the page, used in wizard header.
   *
   * @return string
   */
  public function getTitle(): string {
    return ts('Event Information and Settings');
  }

}
