# CiviCRM core — AI contributor notes

Important: the name, use and role of the agent must be clearly declared in commits, PRs, etc.

## Security issues

Do not create a PR in the public queue for security issues. Submit it to security@civicrm.org instead.

## Writing PHPUnit tests

When adding new test methods, use APIv4 and the following test helpers rather than APIv3

- For creating fixtures, use 1 of these supported helpers (depending on which traits a test uses):
  - `\Civi\Test\EntityTrait::createTestEntity()` - requires a unique third-arg identifier when creating more than one record of the same entity type in a test, to avoid collisions in `$this->ids[...]` tracking.
  - `\Civi\Test\Api4TestTrait::createTestRecords()` - like createTestEntity but supplies dummy data for all required fields.
  - `\Civi\Test\Api4TestTrait::saveTestRecords()` - use instead of createTestRecords when creating > 1 fixture of the same entity type.
- For reads/updates, use APIv4 entity classes (e.g. `Membership::get(FALSE)`, `Relationship::update(FALSE)`) instead of `$this->callAPISuccess('Entity', 'get'/'update', [...])`.
- Cleanup belongs in `tearDown()`, not in the test method. EntityTrait and Api4TestTrait both support automated cleanup from tearDown() but tests must opt-in to it.

Only use callAPIv3Success when the point of the test is testing the v3 api.

When testing forms, use `Civi\Test\FormTrait::getTestForm($formName, $submittedValues, $urlParameters)` instead of hand-instantiating or mocking a QuickForm form.

Compare strictly. `assertEquals()` uses `==`, so `assertEquals(1, '1')` passes:

- When the expected value is a literal, use `assertSame()`, or `assertTrue()` / `assertFalse()` / `assertNull()`. Put the expected value first.
- Match the type the code returns: APIv4 returns typed values (ints, floats for money, booleans); APIv3 returns strings (`'1'`, `'100.00'`).
- In tests run under both APIv3 and APIv4 (`@dataProvider versionThreeAndFour`), give the APIv4 value to `$this->apiValue()`, e.g. `$this->assertSame($this->apiValue(TRUE), $result['is_active'])`.
- Cast SQL counts: `$this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) ...'))`.

Don't assume record ids. Seeded and test-created rows don't start at id 1 (see `Civi\Test\Schema::setAutoIncrement()`), so a hard-coded id may point at the wrong record, or at none:

- Use the id from the record the test created: `createTestEntity()` returns the record, and `getTestEntityID($entity, $identifier)` gets its id later.
- For seeded records, use names: `'financial_type_id:name' => 'Donation'` in APIv4, or the lookup helpers in `Civi\Test\LookupHelperTrait` (e.g. `$this->getFinancialTypeID('Donation')`, `$this->getLocationTypeID('Home')`) where a name isn't accepted.

Try to use methods and variable names to carry the meaning. Add comments if they genuinely add something. Don't use comments to explain the difference between WIP approaches that were tried along the way — comment the code as it stands.

To access private or protected object properties, use the Civi\Test\Invasive helper instead of PHP Reflection.

## JavaScript & AngularJS

- Angular code lives in `ang/` (core) or `<ext>/ang/`. Each module is declared by a sibling `*.ang.php` listing its `js`, `partials`, `css` and `requires` — a new file has to be added there, and caches flushed (`cv flush`), before it will load.
- Write arrow functions rather than `function () { return ...; }`, including in older files that contain none — `.jshintrc` sets `esversion: 11`. In a controller that means referencing `this` directly and dropping any `ctrl`/`self` alias; keep the alias only where a callback can't be an arrow because a third-party API binds its own `this`.
- Don't add new lodash (`_.`) usage — use native `Array`/`Object` methods. Note that `_.each`/`_.map`/`_.filter` also accept plain objects, where the native equivalent needs `Object.entries()`/`Object.values()`.
- Prefer `!arr.includes(x)` to `arr.indexOf(x) < 0`, and `k in obj` to `Object.keys(obj).includes(k)`.
- Use APIv4, not APIv3: the `crmApi4` service in Angular (add `api4` to the module's `requires`), `CRM.api4()` elsewhere. Don't add new `crmApi`/`CRM.api3` calls.
- Wrap user-facing strings in `ts()`, in JS and in partials — `{{:: ts('Save') }}` — and use one-time binding (`::`) for anything that doesn't change.
- Keep jQuery DOM manipulation out of controllers; it belongs in a directive.

## Karma/Jasmine tests

- Specs live in `tests/karma/unit/` and are picked up by glob — no registration needed.
- `karma.conf.js` shells out to `cv` to build the module list, so the suite only runs against an installed site with `cv` on `PATH`.
- `karma` is provided by buildkit, not by core (there is no `package.json`). Plain `karma start` runs in watch mode and never exits (`singleRun: false`); for a one-shot run use `karma start --single-run`.

## Translation

- Wrap every user-facing string in `ts()`. In an extension, including those under `ext/`, use `E::ts()` so the extension's own translations are searched before core's.
- Pass `ts()` a string literal. The string extractor only collects literals, so `ts($label)` never reaches translators. For a value only known at runtime, such as a label read from metadata, use `_ts()`.
- Use placeholders instead of concatenating: `ts('Contribution %1 refunded', [1 => $id])`. Word order differs between languages, so a sentence built from fragments can't be translated. civilint checks that every `%N` has a replacement and every replacement is used.
- For counts, pass `plural` and `count` rather than branching on the number: `ts('Record deleted', ['plural' => '%count records deleted', 'count' => $n])`. Some languages have more than two plural forms.
- Don't use `ts()` on data: contact names, option labels entered by users and other database content are translated through multilingual columns or `civicrm_translation`, not gettext.
- In Smarty, use `{ts 1=$name}Hello %1{/ts}`. Extension templates need `{crmScope extensionKey='<ext key>'}` around them (or `domain=` on each `{ts}`), or core's translations are used.
- In extension JS, get a domain-bound function with `const ts = CRM.ts('<ext key>')`; in an Angular controller, expose it as `$scope.ts` for partials.
- In Afform `*.aff.html`, leave static text plain in markup and attributes handled by `Civi\Afform\StringVisitor` (see `CRM_Utils_JS::getContentSelectors()`, `getAttributeSelectors()`, and `getDefnSelectors()` — including headings, `legend`, `p`, `div.af-markup`, `div.help`, `th`, `label`, `button`, `a`, `af-title`, `title`, and `af-field` `defn` labels/help/placeholders/options): Afform extracts and translates them at render time, with the providing extension's translations first. Use `{{:: ts('...') }}` (or `ts('...')` in Angular expression attributes such as `crm-title` or `af-api4-*-msg`) only where `StringVisitor` does not apply — blocks containing Angular `{{ ... }}` expressions, strings with `%1`/plural substitutions, or elements outside `getContentSelectors()` (e.g. plain `<div>`, `<span>`, `<li>`).
- SearchKit displays in `managed/*.mgd.php`: leave their texts bare (labels, descriptions, tooltips, empty values, button and link texts). `SearchDisplay.get` translates them on read with the managing extension's translations; `E::ts()` there runs when the record is reconciled and stores one locale's text in the database. Texts containing markup or Smarty, and the `rewrite` of an `html` column, aren't translated on read.

## Deprecated code

Code marked `@deprecated` is being phased out. Treat it all the same way, whatever the tag says replaces it (a method, APIv4, or a core extension such as `user_dashboard`):

- Don't add new callers, and don't extend, refactor or tidy it. Put the improvement in the replacement, or fix whatever stops callers from moving to it.
- Change deprecated code only to:
  - fix a security issue;
  - fix a critical bug, such as a fatal error or a PHP compatibility problem;
  - fix a regression introduced in the last few months of releases, where moving to the replacement isn't yet a workable fix for affected sites;
  - add deprecation notices or otherwise move it toward removal.

  Keep such changes minimal, and say in the PR why the fix can't go in the replacement.
- When deprecating something, name the replacement or the removal plan in the tag, e.g. `@deprecated will be replaced by core extension user_dashboard`, or `@deprecated since 6.22 will be removed around 6.28` followed by what to use instead.

We are working towards formally deprecating APIv3. Only fix APIv3 itself for a security issue, a regression in APIv3's own behaviour, or when there is a compelling reason why switching to APIv4 is not viable. Otherwise, fix a bug in code that uses APIv3 by switching that code to APIv4. Where APIv4 can't yet be used, prefer fixing what stops it over patching APIv3.

## Extension-facing surface

Extensions may only use core's public, supported surface:

- the API (APIv4);
- hooks and Symfony event listeners;
- documented endpoints such as `TokenProcessor`;
- functions deliberately marked `@api`.

Before calling a core function from an extension, open its definition and read the whole docblock for `@api`, `@internal` or `@deprecated`. Don't decide from a grep: docblocks can be long, and many functions return by reference (`function &executeQuery()`). Untagged means unsupported.

`@api` on a class or interface means extensions may extend or implement it; its methods are supported only where they are tagged `@api` themselves. A `protected` method or property tagged `@api` is supported for use from a subclass.

Don't assume a function is supported for extensions just because it is `public`. If a function looks like it is meant for external use, a PR adding `@api` to it may be considered. Never reach `private`, `protected` or `@internal` code with Reflection, `Civi\Test\Invasive` or `Closure::bind()`, and don't copy a core method's body to reproduce what it does. `Invasive` is for tests only.

To work with option values, such as a status id from its name, don't add new calls to `CRM_Core_PseudoConstant::getKey()`, `getLabel()` or `getName()`. In APIv4, use the `:name` and `:label` suffixes (`'contribution_status_id:name' => 'Completed'`) so no lookup is needed. Elsewhere, use `Civi::entity('Contribution')->getOptions('contribution_status_id')`, which returns each option's `id`, `name` and `label`.

Mark new functions in core `@internal`, whether public, protected or private (a private function can later be made public), unless there is a reason for extensions to use them. If there is, mark them `@api` and make the case below.

Before proposing new surface area (a new `@api` function, a newly public method, a hook or an event), establish why it makes sense for core to support it. Fitting your extension's use case is not enough on its own. In the PR:

- show, ideally in a test, that the existing supported surface can't do the job. Supported methods often work in more situations than their docblocks describe: `TokenProcessor::addMessage()` still works after `evaluate()`, so a `civi.token.render` listener can render a string of its own for the current row.
- say which supported calls you tried and why they weren't enough.
- make the case for core owning the new surface and maintaining it long term.

If a reviewer asks why an existing API doesn't already cover your case, try what they describe before you explain the gap again.

## Legacy search query objects

The `BAO_Query` classes (`CRM_Contact_BAO_Query` and the component `CRM_*_BAO_Query` classes) are being replaced by SearchKit. Address any issue with them, or with the legacy search forms built on them, by progressing the migration to SearchKit (for example, moving that search or listing to a SearchKit display) rather than patching the query objects. Security fixes and regression fixes are the exceptions.

## Commits

- When the commit fixes a GitLab work-item e.g. https://lab.civicrm.org/dev/core/-/work_items/NNNN, append e.g. `fixes dev/core#NNNN` to the commit message.
- Don't add a Claude-session-link trailer to commit messages.
- Use `git commit --amend` rather than a new commit when fixing a previous commit that hasn't been pushed yet.
