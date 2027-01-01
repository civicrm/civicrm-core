'use strict';

// Expected values match CRM_Utils_String::munge(), which uses the ICU Latin-ASCII transform.
describe('CRM.utils.munge', () => {

  const check = (cases) => cases.forEach(([input, expected]) => expect(CRM.utils.munge(input, '_', 64)).toBe(expected));

  it('keeps plain ASCII labels', () => {
    check([
      ['Simple label', 'Simple_label'],
      [' Trim me ', 'Trim_me'],
    ]);
  });

  it('folds Nordic letters', () => {
    check([
      ['Tietosuojaseloste hyv\u00e4ksytty', 'Tietosuojaseloste_hyvaksytty'],
      ['\u00c5sikt om f\u00f6rel\u00e4sningen', 'Asikt_om_forelasningen'],
      ['\u00c6r\u00f8 og \u00d8resund', 'AEro_og_Oresund'],
      ['Bl\u00e5b\u00e6rsyltet\u00f8y', 'Blabaersyltetoy'],
      ['\u00de\u00f3rsm\u00f6rk \u00d0a\u00f0', 'THorsmork_Dad'],
    ]);
  });

  it('folds other Latin letters', () => {
    check([
      ['Stra\u00dfe \u0141\u00f3d\u017a cr\u00e8me br\u00fbl\u00e9e', 'Strasse_Lodz_creme_brulee'],
      ['\u0132sselmeer \ufb01nal \uff21\uff22\uff23', 'IJsselmeer_final_ABC'],
      ['Ti\u1ebfng Vi\u1ec7t', 'Tieng_Viet'],
      ['hyva\u0308ksytty', 'hyvaksytty'],
    ]);
  });

  it('keeps digits but drops other scripts', () => {
    check([
      ['\u041f\u0440\u0438\u0432\u0435\u0442 \u043c\u0438\u0440 2', '_2'],
    ]);
  });

  it('falls back to a random name when nothing is left', () => {
    expect(CRM.utils.munge('\u041f\u0440\u0438\u0432\u0435\u0442')).toMatch(/^[a-zA-Z0-9]{63}$/);
  });

});
