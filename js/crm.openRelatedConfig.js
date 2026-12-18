// https://civicrm.org/licensing
CRM.$(function($) {
  /**
   * Set the href for the "Fields" button associated with a select field
   * or hide the button if there was no value selected.
   */
  function setRelatedConfigLink($select, path, key) {
    var val = $select.val();
    if (val) {
      // The SearchKit lists read the filter from the url fragment
      var url = CRM.url(path, {reset: 1}) + '#/?' + key + '=' + val;
      $select.siblings('.crm-button').attr('href', url).show();
    }
    else {
      $select.siblings('.crm-button').attr('href', '#').hide();
    }
  }

  $('body')
    // Let administrators to view the related configuration
    // for a Profile or a PriceSet
    .on('change', 'select.crm-form-select-profile', function() {
      setRelatedConfigLink($(this), 'civicrm/admin/uf/group/field', 'gid');
    })
    .on('change', 'select.crm-form-select-priceset', function() {
      setRelatedConfigLink($(this), 'civicrm/admin/price/field', 'sid');
    });

  // Initial state (and additional profiles, ex: for Events)
  $('body').on('crmLoad', function() {
    $('select.crm-form-select-profile', this).each(function() {
      setRelatedConfigLink($(this), 'civicrm/admin/uf/group/field', 'gid');
    });
    $('select.crm-form-select-priceset', this).each(function() {
      setRelatedConfigLink($(this), 'civicrm/admin/price/field', 'sid');
    });
  });
});
