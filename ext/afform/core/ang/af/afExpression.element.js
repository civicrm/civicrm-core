(function (CRM, angular) {

   /**
    * usage:
    *  <af-expression expression="[Individual1.0.age]"></af-expression>
    *    render a single field value from the form
    *
    *  <af-expression expression="[: v['Individual1.0.age'] + 5 :]"></af-expression>
    *    render an expression using Symfony Expression Language, form values are
    *    made available in the `v` object
    *
    */
  class AfExpression extends HTMLElement {

    constructor() {
      super();

      // Bound once: the listener runs on afForm, so a bare
      // render loses `this`, and .bind() breaks removal.
      this.onFormChange = () => this.render();
    }

    connectedCallback() {
      this.afForm = this.closest('af-form');
      if (!this.afForm) {
        throw new Error('af-expression should be placed within an af-form');
      }

      this.render();
      this.registerListener();
    }

    disconnectedCallback() {
      this.removeListener();
    }

    render() {
      const tokenValues = this.getAfformTokenValues();
      const expression = CRM.expression.parseExpression(this.getAttribute('expression'));
      const raw = CRM.expression.evaluate(expression, tokenValues);
      this.innerText = CRM.expression.format(raw);
    }

    registerListener() {
      this.afForm?.addEventListener('change', this.onFormChange);
    }

    removeListener() {
      this.afForm?.removeEventListener('change', this.onFormChange);
    }

    getAfformTokenValues() {
      return angular.element(this.afForm).controller('afForm').getTokenValues();
    }
  }

  customElements.define('af-expression', AfExpression);

})(CRM, angular);