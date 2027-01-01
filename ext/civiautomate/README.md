# CiviAutomate (UI prototype)

A clickable prototype of a drag-and-drop automation builder (donor journeys,
A/B tested messages, waits and splits), for gathering feedback from users.
It has no backend: automations, results and saved searches are sample data,
and edits are kept in each browser's `localStorage`. Nothing is sent.

Open **Mailings » Automations** (`civicrm/automate`). Any user with
`access CiviCRM` can use it.

## Code layout

- `js/` – the app, plain ES modules using React via
  [htm](https://github.com/developit/htm) tagged templates. No build step:
  edit and reload.
- `css/civiautomate.css` – all styles, scoped under `.ca-app`.
- `lib/` – committed third-party bundle (React, React Flow, dnd-kit, dagre,
  lucide icons, Inter font) and its licences in `lib/LICENSES.txt`.
- `lib-src/` – how `lib/` is built. Only needed to upgrade a library or add
  an icon to `lib-src/entry.js`:

  ```
  docker exec -w /srv/civi-sites/wmf/ext/civiautomate/lib-src fundraising-dev-civicrm-1 \
    bash -lc 'npm ci && npm run build'
  ```

Saved searches open in a simplified search editor (conditions only, with
drag-and-drop grouping and sampled count estimates); see `js/sk-*.js`.

Use **Reset demo data** in the list page's menu to restore the samples.
