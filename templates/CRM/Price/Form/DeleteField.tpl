{*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
*}
{* this template is used for confirmation of delete for a Fields  *}
<div class="crm-block crm-form-block crm-price_field_delete-form-block">
  {if $usedBy}
    <div id="price_set_used_by" class="messages status no-popup">
      {icon icon="fa-info-circle"}{/icon}
      {ts 1=$title|purify}Unable to delete the '%1' Price Field - it is currently in use by one or more active events or contribution pages or contributions  or event templates.{/ts}
      {include file="CRM/Price/Page/table.tpl" action=8}
    </div>
  {else}
    <div class="messages status no-popup">
        {icon icon="fa-info-circle"}{/icon}
          {ts 1=$title|purify}WARNING: Deleting this price field will result in the loss of all '%1' data.{/ts} {ts}This action cannot be undone.{/ts} {ts}Do you want to continue?{/ts}
    </div>
  {/if}
    <div class="crm-submit-buttons">{include file="CRM/common/formButtons.tpl" location="bottom"}</div>
</div>
