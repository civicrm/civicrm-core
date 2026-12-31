# CiviCRM Admin UI Extension

*`civicrm_admin_ui` serves as an incubator for new CiviCRM administration and listing UI screens.*

Key CiviCRM interfaces are being rewritten as configurable SearchKit displays and FormBuilder (Afform) pages. Enabling this extension lets sites start using and testing these updated screens now, before they are graduated into CiviCRM core and permanently replace the legacy pages in a future version.

---

## Style Guide and Code Conventions

Screens in this extension should look and feel consistent, and follow these conventions:

**Afform (`ang/afsearch*.aff.php` + `.aff.html`)**
- Metadata is a `.aff.php` file with keys in this order: `type`, `title`, `description` (optional), `icon`, `server_route`, `permission`. Omit keys that only restate a default (`placement => []`, `permission_operator => 'AND'`, ...).
- Markup is one `<div af-fieldset="">` containing, in order: help text (`<div class="af-markup"><div class="help">…</div></div>`), filters (`<div class="af-container af-layout-inline">`), then the display. Documentation links use `<a href="…" target="_blank" class="crm-doc-link no-popup">Learn more...</a>`.
- Filter for `is_active` is `{input_type: 'Radio', label: 'Enabled', afform_default: true}`.
- Buttons live in the display's `toolbar`, not in hand-written markup.

**SearchKit displays (`managed/*.mgd.php`)**
- Full-page lists use `limit` 50, classes `table`, `table-striped`, `crm-sticky-header`, pager `show_count`/`expose_limit`/`hide_single`, and `placeholder` 5.
- Contact summary tabs use `limit` 20, classes `table`, `table-striped`, `crm-sticky-header`, pager `show_count`/`expose_limit`/`hide_single`, and `placeholder` 5.
- If the entity has an `is_active` field, it should be represented by the conditional css class `disabled` (defined in display settings `cssRules`), not shown in a table column, and `Enable` and `Disable` tasks should be placed in the actions links.
- Row actions are a right-aligned `menu` column (`btn-xs`, `fa-bars`) with `Edit`, `Enable`, `Disable`, `Delete` (style `danger`); copy is `Copy` (`fa-clone`).
- Toolbar: a primary `Add <Thing>` button with `fa-plus`; secondary buttons use style `default`.
- Bulk `actions` are on for lists with row-level tasks (limited to the tasks the screen supports); off for tree, hierarchical, read-only and contact-summary lists.
- Use `conditions` (not the legacy `condition`) on links, and `E::ts()` only for record labels — settings strings stay bare (see below).

---

## Developer Guide for Migrating Screens from `civicrm_admin_ui` to Core

When a screen in `civicrm_admin_ui` is ready to replace its legacy counterpart in core, follow these steps:

### 0. Feature-Parity Review (before migrating)

A migration deletes the legacy page, so anything the SearchKit screen doesn't do is lost. Before starting, read the legacy `Page`/`Form` class, its template(s), any AJAX callback and the BAO helpers it calls. Then check each of the points below. Fix any gaps in `civicrm_admin_ui` first, or list them as intentional changes in the PR description.

**Columns and filters**
- Every legacy column is present, or deliberately dropped. Check for conditional columns too (e.g. the Organization column that only appeared on multisite installs).
- Every legacy search filter has an equivalent Afform filter (e.g. "Created By", smart vs regular group, "View Results As" on Manage Groups).
- Filter semantics match: AND vs OR on multi-value fields, and the default status filter (enabled only, disabled only, or both).
- Query-string parameters the legacy page honoured still work, or are no longer needed (e.g. `?oid=`, `?component_mode=`, `?action=add` on the browse URL).

**Row actions**
- Map out exactly when each legacy action appeared. Legacy pages build an action mask from flags such as `is_reserved`, `is_active`, `parent_id` and permissions. Check that the new link `conditions` match. For example, don't swap an `is_reserved` check for a `parent_id` check.
- A plain `path` link is **not** permission-checked by SearchKit. Use `entity` + `action` (backed by the entity's `paths`) wherever possible, so that `checkLinkAccess()` runs `checkAccessRecord()` for each row. Task links (`enable`, `disable`, `delete`, …) are already checked.
- Check that the entity's `authorizeRecord` listener enforces the rules the legacy mask enforced. The UI should not be the only thing protecting reserved or system records.
- Check where each link goes. A legacy page sometimes sent a link to a different URL depending on the record (e.g. custom-search smart groups linking to `civicrm/contact/search/custom`).
- Find every route served by the legacy Page class, not just the list URL. Some `/edit`, `/add` or `copy` routes, and `?action=…` values handled in `run()`, use the Page class too (e.g. `civicrm/admin/labelFormats/edit`, PCP `action=renew`). If a display link or a core redirect still uses one, keep a slimmed Page class or point the route at the Form class. Note that while `civicrm_admin_ui` is enabled, the Afform already takes over the list URL, so `?action=` links to it are probably broken there today.

**Bulk actions**
- No bulk action is lost unless the PR says so and the reviewer agrees. List every task the legacy page or search offered (its `addTaskMenu()` call or `CRM_*_Task::permissionedTaskTitles()`) and compare it with what the new display offers (`SearchDisplay::getSearchTasks`).
- SearchKit only offers a legacy `CRM_*_Task` task if it has a standalone `url` (see the task providers, e.g. `ContributionTasksProvider`, and the contact tasks in `GetSearchTasks`). Only Contact, Contribution and Membership tasks are wrapped this way. Tasks without a `url`, such as "Record payments for contributions" or "Group - create smart group", and every task of other entities (e.g. participants, activities), simply don't appear. Give the task a `url` (standalone mode, plus a provider for other entities) or add a SearchKit task (API batch or dialog) before migrating.
- When rows become a different entity (e.g. soft credits instead of contributions), the old entity's tasks no longer apply. Check whether users relied on them.
- Tasks that SearchKit adds itself (update, delete, enable, disable) must not let users do more than the legacy actions did. Limit `actions` to the tasks the screen supports if they would.

**Page-level features**
- Buttons and links outside the table (e.g. "Update Smart Group Counts", "Done") either have an equivalent (toolbar, bulk action) or are deliberately dropped.
- Status messages and warnings set in the legacy `run()` or `browse()` (e.g. "smart group counts not calculated") are moved to core as described in step 3, or deliberately dropped.
- Help text and `{help}` popups are kept or carried into the Afform markup.

**Access and visibility**
- Compare the route permission exactly. The legacy `<access_arguments>` (including any inherited from a parent path) may be an AND list such as `administer CiviCRM system,administer CiviCRM data,access CiviCRM`. That is not the same as the synthetic `administer CiviCRM` in the Afform's `permission`.
- Check that the legacy `WHERE`/ACL clauses (e.g. `getPermissionClause()`, `hook_civicrm_aclGroup`) are replaced by the BAO's `addSelectWhereClause()`. Also check edge cases such as a user who can see a child record but not its parent.

**Extension compatibility** (list any breaks in the PR description for the release notes)
- `hook_civicrm_links` ops used by the legacy page (e.g. `group.selector.row`, `contactType.manage.action`) are no longer fired. Hard-coded display links can't be changed through `civi.api4.getLinks` either.
- `hook_civicrm_pageRun` / `buildForm` / `alterTemplateFile` code keyed on the legacy class or template name (e.g. `CRM_Group_Page_Group`) stops running, because the page is now `CRM_Afform_Page_AfformBase`.
- Public or static methods and AJAX routes removed in step 5. Search the extension universe (e.g. with GitHub code search) for callers, and consider deprecating them for a release rather than deleting them straight away.

**PR description**
List the differences found above under a "Differences from the legacy screen" heading, split into *intentional* and *follow-up*, so reviewers don't have to rediscover them.

### 1. Migrate Managed Entities (`SavedSearch` & `SearchDisplay`)

1. Move the managed file from `ext/civicrm_admin_ui/managed/` to an appropriate subdirectory under `managed/` (e.g. `managed/administer/SavedSearch_*.mgd.php`). Keep the same file name and record `name` keys.
2. Remove `use CRM_CivicrmAdminUi_ExtensionUtil as E;`.
3. Update each managed record array (`SavedSearch` and `SearchDisplay`):
   - Change `'cleanup' => 'always'` to `'cleanup' => 'unused'`.
   - Add `'replaces' => ['module' => 'civicrm_admin_ui'],` so `CRM_Core_ManagedEntities` seamlessly transfers ownership from `civicrm_admin_ui` to `civicrm` on existing sites.
   - Change `E::ts('...')` to `ts('...')`.
   - Leave display `settings` strings (column labels, action link texts, toolbar button labels, etc.) as bare strings without `ts()` — `SearchDisplay.get` translates them dynamically on read.
4. Check all action links and row paths in `SearchDisplay` `settings`:
   - Verify whether any target routes still point to legacy forms (e.g. `civicrm/group/edit`, `civicrm/admin/uf/group/update`) that must remain in `CRM/Core/xml/Menu/`.
   - If a legacy action needed CSRF protection or form adjustments after removing the old page (for example, adding `'csrf' => 'qfKey'` on `UFGroup::copy`), verify it works without `civicrm_admin_ui`.

### 2. Migrate the Afform Definition

1. Move `ext/civicrm_admin_ui/ang/afsearch*.aff.php` and `.aff.html` to `ang/afform/`.
2. In the `.aff.php` file:
   - Remove `use CRM_CivicrmAdminUi_ExtensionUtil as E;`.
   - Replace `E::ts('...')` with `ts('...')`.
   - Confirm `server_route` and `permission` match the intended core route and access control.
3. In the `.aff.html` file:
   - Remove `{{:: ts('...') }}` from static markup and attributes handled by `Civi\Afform\StringVisitor` (headings, `<p>`, `<div class="af-markup">`, `<div class="help">`, `<a>`, `<label>`, `<button>`, `af-title`, etc.). Only keep `{{:: ts('...') }}` where `StringVisitor` does not apply (blocks containing Angular `{{ ... }}` expressions, `%1`/plural substitutions, or plain `<div>`/`<span>`/`<li>`).

### 3. Move Hooks and Glue Code from `ext/civicrm_admin_ui/civicrm_admin_ui.php`

Inspect `ext/civicrm_admin_ui/civicrm_admin_ui.php` for any hooks tied to the migrated screen and move their behavior into core:

- `hook_civicrm_pageRun()`: Move any status messages or page-specific setup into the appropriate core handler or Afform event, and remove the check from `civicrm_admin_ui.php`.
- `hook_civicrm_postProcess()`: If `civicrm_admin_ui` was redirecting legacy create/edit forms to the new Afform route, move that redirect logic into the core form and delete the `switch` case from `civicrm_admin_ui.php`.
- `hook_civicrm_alterMenu()` / `hook_civicrm_navigationMenu()`: If `civicrm_admin_ui` was unsetting legacy menu routes or rewriting navigation URLs, apply those changes directly in core (`CRM/Core/xml/Menu/*.xml`, `xml/templates/civicrm_navigation.tpl`, and an incremental upgrade step if existing sites' `civicrm_navigation` rows need updating) and remove the workaround from `civicrm_admin_ui.php`.

### 4. Remove Obsolete Routes from Menu XML

Search `CRM/Core/xml/Menu/` (and `ext/`) for the screen's `server_route` and any legacy AJAX routes it used (e.g. `civicrm/ajax/grouplist`).

#### Cascading `<access_arguments>` to Child Routes

`CRM_Core_Menu::fillMenuValues()` cascades `access_callback`, `access_arguments`, `page_callback`, `page_arguments`, and `is_ssl` from parent path segments down to child `<item>` routes.

Before deleting a parent `<item>` (such as `civicrm/admin/custom/group` or `civicrm/group`):

1. Find every route under that path prefix across all `CRM/Core/xml/Menu/*.xml` files (and check extensions for `hook_civicrm_xmlMenu` / `hook_civicrm_alterMenu`).
2. If a child route does not specify its own `<access_arguments>` (or `<access_callback>` / `<is_ssl>`), copy the parent's attribute onto every such child `<item>` explicitly. Otherwise `fillMenuValues()` will fall back to a higher ancestor (e.g. `civicrm/admin`) or inherit `["@afform:..."]` from Afform, breaking or unintentionally changing permissions.

#### Control Panel Entries (`<adminGroup>` / `<desc>`)

If the removed XML `<item>` had `<adminGroup>` and `<desc>` (to appear on the **Administer CiviCRM** control panel at `civicrm/admin`), add an entry for it to the array in `CRM_Admin_Page_Admin::getExtraItems()` under the appropriate section.

#### Navigation Bar & AJAX Routes

- Check `xml/templates/civicrm_navigation.tpl` and `sql/test_data_second_domain.mysql` — if the navigation URL matches the Afform `server_route` (e.g. `civicrm/group?reset=1`), keep it.
- Search the codebase for any links pointing to deleted sub-routes or AJAX routes and update/remove them.
- If the legacy screen used a dedicated AJAX route (e.g. `civicrm/ajax/grouplist`), grep the entire repository for the route and its `page_callback`. If unused outside the deleted page/template/tests, delete the `<item>` from menu XML.

### 5. Clean Up Legacy Code, Templates, CSS, and Tests

1. **Legacy PHP classes:** Delete the replaced `CRM/.../Page/*.php` class, any search-only `CRM/.../Form/Search.php`, and any now-empty `CRM/.../Page/AJAX.php`. Keep `Form` classes still used for Add/Edit/Delete/Preview actions if SearchDisplay links to them. Check `tests/phpunit/CRM/Core/Page/HookTest.php` in case the deleted `CRM_Core_Page_Basic` subclass was referenced there.
2. **Legacy templates & help files:** Delete replaced `templates/CRM/.../Page/*.tpl` and `Form/Search.tpl` files. Before deleting a `.hlp` file, check whether `Form/Edit.tpl` or `*Common.tpl` still references `{help id="..." file="..."}` — if so, prune only the unused `{htxt}` blocks.
3. **Unused BAO / helper methods:** Trace everything the deleted `Page`, `Form`, and `AJAX` classes called, grep across `CRM/`, `Civi/`, `api/`, `ext/`, and `tests/`, and remove internal/legacy-UI-only methods and orphaned `Civi::$statics[...]` invalidations.
4. **Contact Summary Tab glue:** If the search replaced a contact summary tab, the original code that inserted the tab and fetched tab counts should be removed.
5. **Unused CSS:** Grep `css/` and `ext/riverlea/` for CSS class names and IDs from the deleted templates/DataTables and remove dead rules.
6. **Tests:**
   - Delete PHPUnit tests that strictly tested deleted legacy Page/AJAX classes (ensuring any general BAO/ACL/cache behavior has coverage in `tests/phpunit/api/v4/` or `BAOTest.php`).
   - Move any E2E or APIv4 tests for the migrated screen from `ext/civicrm_admin_ui/tests/phpunit/` to `tests/phpunit/`, updating the namespace and replacing `->installMe(__DIR__)` with `->install(['org.civicrm.search_kit', 'org.civicrm.afform'])` (or `['org.civicrm.search_kit']` for headless APIv4 tests).

### 6. Update `deleted-files-list.json`

Every deleted or moved `.php`, `.js`, `.tpl`, or `.md` file (excluding `tests/` and `tools/`) must be listed in `deleted-files-list.json`:

- After committing changes, run:
  ```bash
  php tools/scripts/generate-deleted-files-list.php
  ```

### 7. Verification

1. **Lint & syntax:** Run `civilint` (plus explicitly pass any untracked `.php` files), validate `deleted-files-list.json`, and validate modified `.xml` files.
2. **Live routing & managed entities:** Run `cv flush` and `cv api4 Managed.reconcile`, verify `civicrm_managed` shows `module = 'civicrm'` and `cleanup = 'unused'`, verify `CRM_Core_Menu::get()` resolves the Afform `server_route` and preserves permissions on child routes while removing deleted AJAX routes, and verify `SearchDisplay::run` works as a permissioned user.
3. **Bulk actions:** As a permissioned user, compare `SearchDisplay::getSearchTasks` for the new display with the legacy page's task menu. Every legacy task is there, or its removal is agreed in the PR.
4. **Tests:** Run relevant headless PHPUnit suites (`ManagedEntitiesTest`, `SourceTest`, `MenuTest`, entity/BAO/Form tests) and E2E tests via `civi-test-run`.
