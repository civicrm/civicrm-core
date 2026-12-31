(function (CRM, angular) {


  class AfMarkup extends HTMLElement {

    /* jshint ignore:start */
    static observedAttributes = ['markup'];
    /* jshint ignore:end */

    connectedCallback() {
      this.afForm = this.closest('af-form');
      // setTimeout ensures child elements can access parent af-form during render
      setTimeout(() => this.render());
    }

    attributeChangedCallback() {
      this.render();
    }

    render() {
      let markup = this.markup;
      if (this.afForm) {
        // at time of writing, token replacement is only supported
        // inside af-form (*not* search forms)
        markup = this.replaceExpressionsWithElements(markup);
      }
      this.innerHTML = markup;
    }

    get markup() {
      return this.getAttribute('markup');
    }

    set markup(content) {
      this.setAttribute('markup', content);
    }

    replaceExpressionsWithElements(markup) {
      const expressions = CRM.expression.identifyExpressions(markup);

      if (!expressions) {
        return markup;
      }

      const expressionMarkup = {};

      expressions.forEach((expression) => {
        const el = document.createElement('af-expression');
        el.setAttribute('expression', expression);
        expressionMarkup[expression] = el.outerHTML;
      });

      return markup.replaceAll(CRM.expression.EXPRESSIONS_EXTRACT, (match) => expressionMarkup[match]);
    }
  }

  customElements.define('af-markup', AfMarkup);

})(CRM, angular);
