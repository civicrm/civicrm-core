{*
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC. All rights reserved.                        |
 |                                                                    |
 | This work is published under the GNU AGPLv3 license with some      |
 | permitted exceptions and without any warranty. For full license    |
 | and copyright information, see https://civicrm.org/licensing       |
 +--------------------------------------------------------------------+
*}
<div class="help">
  {docURL page=""}
</div>
{include file="CRM/Admin/Form/Generic.tpl"}

{literal}
  <script type="text/javascript">
    CRM.$(function($) {
      // Show each section's settings only while its enable setting is on.
      function toggleSection(section, enableSetting) {
        var enabled = $('#' + enableSetting).prop('checked');
        $('.crm-setting-section-' + section + ' tr').not('.crm-setting-form-block-' + enableSetting).toggle(enabled);
        if (!enabled && section === 'invoice') {
          $('#invoice_is_email_pdf').prop('checked', false);
        }
      }

      $('#tax_enabled').on('change', function() {
        toggleSection('tax', 'tax_enabled');
      });
      $('#invoicing_enabled').on('change', function() {
        toggleSection('invoice', 'invoicing_enabled');
      });
      toggleSection('tax', 'tax_enabled');
      toggleSection('invoice', 'invoicing_enabled');
    });
  </script>
{/literal}
