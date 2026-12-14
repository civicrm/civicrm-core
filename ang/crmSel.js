(function(angular) {
  angular.module('crmSel', CRM.angRequires('crmSel'));

  CRM.sel = CRM.sel || {};

  const loadSel = () => {
    if (!window.typescriptExpressionLanguage) {
      setTimeout(loadSel, 500);
      return;
    }
    const { ExpressionLanguage } = window.typescriptExpressionLanguage;
    const { StringProvider, ArrayProvider } = window.typescriptExpressionLanguageProviders;

    CRM.sel = new ExpressionLanguage(null, [new StringProvider(), new ArrayProvider()]);

    // if forms were rendered before the SEL was ready, SEL evaluation is skipped
    // triggering a change triggers a re-render (TODO: this wont worrk where angular watchers are used...)
    document.querySelectorAll('af-form').forEach((afForm) => afForm.dispatchEvent(new Event('change')));
  };

  loadSel();

})(angular);