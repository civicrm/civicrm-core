{*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
*}
<div class="crm-form-block">
  {if $action eq 8 and $usedBy}
    <div id="price_set_used_by" class="messages status no-popup">
      {icon icon="fa-info-circle"}{/icon}
      {ts 1=$usedPriceSetTitle|purify}Unable to delete the '%1' Price Field Option - it is currently in use by one or more active events  or contribution pages or contributions.{/ts}
      {if $usedBy.civicrm_event or $usedBy.civicrm_contribution_page}
        {include file="CRM/Price/Page/table.tpl"}
      {/if}
    </div>
  {elseif $action eq 8}
    <div class="messages status no-popup">
      {icon icon="fa-info-circle"}{/icon}
      {ts}WARNING: Deleting this option will result in the loss of all data.{/ts} {ts}This action cannot be undone.{/ts} {ts}Do you want to continue?{/ts}
    </div>
  {else}
    <table class="form-layout">
      {if $showMember}
        {capture assign='helpTitle'}{ts}Price Options{/ts}{/capture}
        <tr class="crm-price-option-form-block-membership_type_id">
          <td class="label">{$form.membership_type_id.label} {help id="member-price-options" file="CRM/Price/Page/Field.hlp" title=$helpTitle}</td>
          <td>{$form.membership_type_id.html}
            <br /> <span class="description">{ts}If a membership type is selected, a membership will be created or renewed when users select this option. Leave this blank if you are using this for non-membership options (e.g. magazine subscription).{/ts}</span>
          </td>
        </tr>
        <tr class="crm-price-option-form-block-membership_num_terms">
          <td class="label">{$form.membership_num_terms.label}</td>
          <td>{$form.membership_num_terms.html}
            <br /> <span class="description">{ts}You can set this to a number other than one to allow multiple membership terms.{/ts}</span></td>
        </tr>
      {/if}
      <tr class="crm-price-option-form-block-label">
        <td class="label">{$form.label.label|smarty:nodefaults|purify}</td>
        <td>{if $action == 2}{include file='CRM/Core/I18n/Dialog.tpl' table='civicrm_price_field_value' field='label' id=$optionId}{/if}{$form.label.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-amount">
        <td class="label">{$form.amount.label|smarty:nodefaults|purify}</td>
        <td>{$form.amount.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-non-deductible-amount">
        <td class="label">{$form.non_deductible_amount.label}</td>
        <td>{$form.non_deductible_amount.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-description">
        <td class="label">{$form.description.label}<br />{help id="description" file="CRM/Price/Page/Field.hlp"}</td>
        <td>{if $action == 2}{include file='CRM/Core/I18n/Dialog.tpl' table='civicrm_price_field_value' field='description' id=$optionId}{/if}{$form.description.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-help-pre">
        <td class="label">{$form.help_pre.label|smarty:nodefaults|purify}</td>
        <td>{if $action == 2}{include file='CRM/Core/I18n/Dialog.tpl' table='civicrm_price_field_value' field='help_pre' id=$optionId}{/if}{$form.help_pre.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-help-post">
        <td class="label">{$form.help_post.label|smarty:nodefaults|purify}</td>
        <td>{if $action == 2}{include file='CRM/Core/I18n/Dialog.tpl' table='civicrm_price_field_value' field='help_post' id=$optionId}{/if}{$form.help_post.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-financial-type">
        <td class="label">{$form.financial_type_id.label}</td>
        <td>
          {if !$financialType}
            {capture assign=ftUrl}{crmURL p='civicrm/admin/financial/financialType' q="reset=1"}{/capture}
            {ts 1=$ftUrl}There are no financial types configured with a linked 'Revenue Account of' account. <a href='%1'>Click here</a> if you want to configure financial types for your site.{/ts}
          {else}
            {$form.financial_type_id.html}
          {/if}
        </td>
      </tr>
      {* fix for CRM-10241 *}
      {if !empty($form.count.html)}
        <tr class="crm-price-option-form-block-count">
          <td class="label">{$form.count.label} {help id="count" file="CRM/Price/Page/Field.hlp"}</td>
          <td>{$form.count.html}</td>
        </tr>
        {* 2 line fix for CRM-10241 *}
      {/if}
      {if !empty($form.max_value.html)}
        <tr class="crm-price-option-form-block-max_value">
          <td class="label">{$form.max_value.label} {help id="max_value" file="CRM/Price/Page/Field.hlp"}</td>
          <td>{$form.max_value.html}</td>
        </tr>
        {* fix for CRM-10241 *}
      {/if}
      <tr class="crm-price-option-form-block-weight">
        <td class="label">{$form.weight.label}</td>
        <td>{$form.weight.html}</td>
      </tr>
      <tr class="crm-price-option-form-block-is_active">
        <td class="label">{$form.is_active.label}</td>
        <td>{$form.is_active.html}</td>
        {if !$hideDefaultOption}
      <tr class="crm-price-option-form-block-is_default">
        <td class="label">{$form.is_default.label}</td>
        <td>{$form.is_default.html}</td>
      </tr>
      {/if}
      <tr class="crm-price-field-form-block-visibility_id">
        <td class="label">{$form.visibility_id.label} {help id="visibility_id" file="CRM/Price/Page/Field.hlp"}</td>
        <td>&nbsp;{$form.visibility_id.html}</td>
      </tr>
    </table>

    {include file="CRM/common/customDataBlock.tpl" customDataType='PriceFieldValue' cid=''}

  {literal}
    <script type="text/javascript">
      function calculateRowValues() {
        var mtype = cj("#membership_type_id").val();
        if (!mtype) {
          cj("#amount").val('');
          cj("#label").val('');
          return;
        }

        CRM.api4('MembershipType', 'get', {
          select: ['name', 'minimum_fee'],
          where: [['id', '=', mtype]]
        }, 0).then((membershipType) => {
          cj("#amount").val(CRM.formatMoney(membershipType.minimum_fee ?? 0, true));
          cj("#label").val(membershipType.name || '');
        });
      }
    </script>
  {/literal}
  {/if}


  <div class="crm-submit-buttons">
    {include file="CRM/common/formButtons.tpl" location=''}
  </div>

</div>
