'use strict';

// An Afform's `{{:: ts() }}` reads the strings its Angular module was loaded with,
// which arrive in the bucket of the module's translation domain.
angular.module('afTsDomainTest', ['afCore', 'af'])
  .directive('afformTsDomainTest', (afCoreDirective) => afCoreDirective('afformTsDomainTest', {title: 'Test'}, {
    template: '<p class="form-text">{{:: ts("Example text") }}</p>' +
      '<div af-fieldset=""><p class="fieldset-text">{{:: ts("Example text") }}</p></div>',
  }, 'org.example.forms'))
  .directive('afformTsDomainLegacy', (afCoreDirective) => afCoreDirective('afformTsDomainLegacy', {title: 'Test'}, {
    template: '<p class="form-text">{{:: ts("Example text") }}</p>',
  }));

describe('Afform ts() domain', () => {

  beforeEach(module('afTsDomainTest'));

  const buckets = ['strings::org.example.forms', 'strings::org.civicrm.afform'];
  let originalBuckets;

  beforeEach(() => {
    originalBuckets = buckets.map((bucket) => CRM[bucket]);
    buckets.forEach((bucket) => {
      CRM[bucket] = Object.assign({}, CRM[bucket]);
    });
    CRM.addStrings('org.example.forms', {'Example text': 'Translated by the providing extension'});
    CRM.addStrings('org.civicrm.afform', {'Example text': 'Translated by afform'});
  });

  afterEach(() => {
    buckets.forEach((bucket, i) => {
      if (originalBuckets[i] === undefined) {
        delete CRM[bucket];
      }
      else {
        CRM[bucket] = originalBuckets[i];
      }
    });
  });

  function render(markup) {
    let element;
    inject(($compile, $rootScope) => {
      element = $compile(markup)($rootScope.$new());
      $rootScope.$digest();
    });
    return element;
  }

  it('translates form text with the domain of its module', () => {
    const element = render('<afform-ts-domain-test></afform-ts-domain-test>');

    expect(element.find('.form-text').text()).toBe('Translated by the providing extension');
  });

  it('keeps the form domain inside an af-fieldset', () => {
    const element = render('<afform-ts-domain-test></afform-ts-domain-test>');

    expect(element.find('.fieldset-text').text()).toBe('Translated by the providing extension');
  });

  it('falls back to the afform domain when no domain is given', () => {
    const element = render('<afform-ts-domain-legacy></afform-ts-domain-legacy>');

    expect(element.find('.form-text').text()).toBe('Translated by afform');
  });

});
