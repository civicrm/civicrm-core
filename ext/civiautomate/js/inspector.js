import {
  React, html, X, Copy, Trash2, Ellipsis, Plus, Pencil, Mail, MessageSquare, Database, Zap, Users, Info, ChartColumn, SlidersHorizontal,
} from '../lib/vendor.js';
import { BLOCKS, CATEGORIES } from './blocks.js';
import { CHANNELS, LETTERS, enabledChannels, messageWarnings } from './message.js';
import {
  ENTITIES, SEARCH_COLUMNS, EVENTS, SCHEDULES, ACTIVITY_TYPES, ACTIVITY_STATUSES, ASSIGNEES, API_ENTITIES,
} from './data.js';
import { useSavedSearches, getSearch, searchCount, searchNoun } from './searches.js';
import { SearchEditorCtx } from './sk-editor.js';
import {
  Icon, IconButton, Button, Field, Input, Textarea, Select, NumberInput, Toggle, Segmented, RadioCards, Section, Menu, Badge,
} from './ui.js';
import { NodeResults } from './results.js';
import { uid, fmt, evenWeights, rebalance, cx, daysLabel } from './util.js';

const UNITS = [{ value: 'minutes', label: 'minutes' }, { value: 'hours', label: 'hours' }, { value: 'days', label: 'days' }, { value: 'weeks', label: 'weeks' }];

const NEW_SEARCH = '__new';

// Saved-search picker with a live count, editing and "create new" in the
// simplified search editor.
export function SearchField({ label, hint, value, entity = 'Contact', onChange, none }) {
  const searches = useSavedSearches();
  const { openSearch } = React.useContext(SearchEditorCtx);
  const options = searches
    .filter((s) => s.entity === entity || s.entity === 'Contact')
    .map((s) => ({ value: s.id, label: s.label }));
  const current = value && getSearch(value);
  const count = current ? searchCount(current) : 0;
  return html`
    <div className="ca-searchfield">
      <${Field} label=${label} hint=${hint}>
        <${Select}
          value=${value}
          placeholder=${none ? undefined : 'Choose a saved search'}
          options=${[...(none ? [{ value: '', label: none }] : []), ...options, { value: NEW_SEARCH, label: '+ Create a new search…' }]}
          onChange=${(v) => (v === NEW_SEARCH ? openSearch({ entity, onSaved: onChange }) : onChange(v))}
        />
      <//>
      ${current ? html`
        <div className="ca-searchpreview">
          <${Icon} icon=${Database} size=${14} />
          <span><strong>${fmt(count)}</strong> ${searchNoun(current, count)} match right now</span>
          <button type="button" onClick=${() => openSearch({ id: current.id, onSaved: onChange })}><${Icon} icon=${Pencil} size=${13} />Edit search</button>
        </div>` : null}
    </div>`;
}

function Note({ children }) {
  return html`<p className="ca-note"><${Icon} icon=${Info} size=${14} /><span>${children}</span></p>`;
}

function Duration({ data, set, label = 'Wait up to' }) {
  return html`
    <${Field} label=${label}>
      <div className="ca-row">
        <${NumberInput} value=${data.amount} min=${1} onChange=${(amount) => set({ amount })} />
        <${Select} value=${data.unit} options=${UNITS} onChange=${(unit) => set({ unit })} />
      </div>
    <//>`;
}

function FailureField({ data, set }) {
  return html`
    <${Section} title="If this step fails">
      <${Select}
        value=${data.failure || 'default'}
        onChange=${(failure) => set({ failure })}
        options=${[
          { value: 'default', label: 'Use the automation default' },
          { value: 'skip', label: 'Skip this step and continue' },
          { value: 'exit', label: 'Remove the contact from the automation' },
          { value: 'retry', label: 'Retry every hour, up to 3 times' },
        ]}
      />
    <//>`;
}

function TriggerForm({ data, set }) {
  return html`
    <${Section} title="Base entity" description="Each record of this type moves through the automation on its own.">
      <${Select} value=${data.entity} options=${ENTITIES.map((e) => ({ value: e.id, label: e.label }))} onChange=${(entity) => set({ entity })} />
    <//>
    <${Section} title="How do records join?">
      <${RadioCards}
        value=${data.mode}
        onChange=${(mode) => set({ mode })}
        options=${[
          { value: 'search', icon: Database, label: 'When they match a saved search', description: 'New matches join each time the search is checked' },
          { value: 'event', icon: Zap, label: 'When something happens', description: 'Right after the record is saved, e.g. a new gift' },
          { value: 'manual', icon: Users, label: 'Only when added by staff', description: 'In bulk from any SearchKit results' },
        ]}
      />
    <//>
    ${data.mode === 'search' ? html`
      <${Section} title="Entry conditions">
        <${SearchField} label="Saved search" value=${data.search} entity=${data.entity} onChange=${(search) => set({ search })} />
        <${Field} label="Check for new matches">
          <${Select} value=${data.schedule} options=${SCHEDULES.map((s) => ({ value: s.id, label: s.label }))} onChange=${(schedule) => set({ schedule })} />
        <//>
      <//>` : null}
    ${data.mode === 'event' ? html`
      <${Section} title="Event">
        <${Field} label="When this happens">
          <${Select} value=${data.event} options=${EVENTS.map((e) => ({ value: e.id, label: e.label }))} onChange=${(event) => set({ event })} />
        <//>
        <${SearchField} label="Only if the record also matches" hint="Optional extra conditions, checked when the event happens." none="No extra conditions" value=${data.filter} entity=${data.entity} onChange=${(filter) => set({ filter })} />
      <//>` : null}
    ${data.mode === 'manual'
      ? html`<${Note}>Staff add records with the <em>Add to automation</em> action on any SearchKit display.<//>`
      : html`<${Section}><${Toggle} checked=${data.allowBulk} onChange=${(allowBulk) => set({ allowBulk })} label="Also allow adding in bulk" description="Staff can add records from SearchKit results too." /><//>`}`;
}

function MessageForm({ data, openMessage }) {
  const m = data.message;
  const warnings = messageWarnings(m);
  const d = m.delivery;
  return html`
    <${Section} title="Content" aside=${html`<${Button} size="sm" icon=${Pencil} onClick=${() => openMessage()}>Edit<//>`}>
      <div className="ca-channelsum">
        ${m.channels.map((c, i) => html`
          <div key=${c.id} className=${cx('ca-channelsum__row', !c.enabled && 'is-off')}>
            <span className="ca-channelsum__rank">${c.enabled ? i + 1 : '–'}</span>
            <${Icon} icon=${CHANNELS[c.id].icon} size=${15} />
            <span className="ca-channelsum__name">${CHANNELS[c.id].label}</span>
            ${c.enabled
              ? html`<span className="ca-channelsum__vars">${c.variants.map((v) => html`<span key=${v.id} className="ca-chip">${v.letter}</span>`)}</span>`
              : html`<span className="ca-muted">Off</span>`}
          </div>`)}
      </div>
      ${warnings.length ? html`<ul className="ca-warnlist">${warnings.map((w) => html`<li key=${w}>${w}</li>`)}</ul>` : null}
      <div className="ca-row">
        <${Button} size="sm" icon=${Mail} onClick=${() => openMessage({ add: 'email' })}>Add email variant<//>
        <${Button} size="sm" icon=${MessageSquare} onClick=${() => openMessage({ add: 'sms' })}>Add SMS variant<//>
      </div>
    <//>
    <${Section} title="Delivery">
      <dl className="ca-dl">
        <dt>Send time</dt>
        <dd>${d.override ? `${daysLabel(d.days)}, ${d.start}–${d.end}` : 'Automation default'}${d.contactTz ? ' · contact\'s time zone' : ''}</dd>
        <dt>Frequency caps</dt>
        <dd>${d.caps === 'ignore' ? 'Ignored for this message' : 'Respected'}</dd>
        <dt>Channel choice</dt>
        <dd>${m.respectPreference ? 'Contact\'s preferred channel first' : 'Channel order only'}</dd>
      </dl>
      <${Button} size="sm" variant="ghost" icon=${SlidersHorizontal} onClick=${() => openMessage({ tab: 'delivery' })}>Delivery options<//>
    <//>`;
}

function ActivityForm({ data, set }) {
  return html`
    <${Section} title="Activity">
      <${Field} label="Activity type"><${Select} value=${data.activityType} options=${ACTIVITY_TYPES} onChange=${(activityType) => set({ activityType })} /><//>
      <${Field} label="Subject"><${Input} value=${data.subject} placeholder="e.g. Thank donor for their first gift" onChange=${(e) => set({ subject: e.target.value })} /><//>
      <div className="ca-grid2">
        <${Field} label="Status"><${Select} value=${data.status} options=${ACTIVITY_STATUSES} onChange=${(status) => set({ status })} /><//>
        <${Field} label="Due in"><${NumberInput} value=${data.dueIn} suffix="days" onChange=${(dueIn) => set({ dueIn })} /><//>
      </div>
      <${Field} label="Assign to"><${Select} value=${data.assignee} options=${ASSIGNEES} onChange=${(assignee) => set({ assignee })} /><//>
    <//>
    <${FailureField} data=${data} set=${set} />`;
}

function ApiForm({ data, set }) {
  const spec = API_ENTITIES[data.entity];
  const setValue = (i, patch) => set({ values: data.values.map((v, j) => (j === i ? { ...v, ...patch } : v)) });
  const code = `civicrm_api4('${data.entity}', '${data.action}', [\n  'where' => [['id', '=', $id]],\n  'values' => [\n${data.values.filter((v) => v.field).map((v) => `    '${v.field}' => '${v.value}',`).join('\n')}\n  ],\n]);`;
  return html`
    <${Section} title="API call">
      <div className="ca-grid2">
        <${Field} label="Entity">
          <${Select} value=${data.entity} options=${Object.keys(API_ENTITIES)} onChange=${(entity) => set({ entity, action: API_ENTITIES[entity].actions[0], values: [{ field: API_ENTITIES[entity].fields[0], value: '' }] })} />
        <//>
        <${Field} label="Action"><${Select} value=${data.action} options=${spec.actions} onChange=${(action) => set({ action })} /><//>
      </div>
      <div className="ca-kv">
        ${data.values.map((v, i) => html`
          <div className="ca-kv__row" key=${i}>
            <${Select} value=${v.field} options=${spec.fields} onChange=${(field) => setValue(i, { field })} />
            <${Input} value=${v.value} placeholder="Value or {token}" onChange=${(e) => setValue(i, { value: e.target.value })} />
            <${IconButton} icon=${X} label="Remove" size="sm" onClick=${() => set({ values: data.values.filter((_, j) => j !== i) })} />
          </div>`)}
        <${Button} size="sm" variant="ghost" icon=${Plus} onClick=${() => set({ values: [...data.values, { field: spec.fields[0], value: '' }] })}>Add value<//>
      </div>
      <pre className="ca-code">${code}</pre>
    <//>
    <${FailureField} data=${data} set=${set} />`;
}

function EnrollForm({ data, set, automations, currentId }) {
  return html`
    <${Section} title="Target automation">
      <${Select}
        value=${data.automation}
        placeholder="Choose an automation"
        options=${automations.filter((a) => a.id !== currentId).map((a) => ({ value: a.id, label: a.name }))}
        onChange=${(automation) => set({ automation })}
      />
      <${Toggle} checked=${data.exitThis} onChange=${(exitThis) => set({ exitThis })} label="Then leave this automation" description="Otherwise the contact is in both at once." />
    <//>
    <${FailureField} data=${data} set=${set} />`;
}

function DelayForm({ data, set }) {
  return html`
    <${Section} title="Wait">
      <${Segmented}
        value=${data.mode}
        onChange=${(mode) => set({ mode })}
        options=${[{ value: 'duration', label: 'A set time' }, { value: 'calendar', label: 'Until a date' }, { value: 'weekday', label: 'Until a weekday' }]}
      />
      ${data.mode === 'duration' ? html`<${Duration} data=${data} set=${set} label="Wait for" />` : null}
      ${data.mode === 'calendar' ? html`
        <${Field} label="Until">
          <${Select}
            value=${data.calendar}
            onChange=${(calendar) => set({ calendar })}
            options=${[
              { value: 'month_start', label: 'The first day of next month' },
              { value: 'month_day', label: 'A day of the month' },
              { value: 'month_end', label: 'The last day of the month' },
              { value: 'year_start', label: 'The start of next year' },
              { value: 'year_end', label: 'The end of the year' },
            ]}
          />
        <//>
        ${data.calendar === 'month_day' ? html`<${Field} label="Day of the month"><${NumberInput} value=${data.day} min=${1} max=${28} onChange=${(day) => set({ day })} /><//>` : null}` : null}
      ${data.mode === 'weekday' ? html`
        <${Field} label="Next">
          <${Select} value=${String(data.weekday)} options=${['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'].map((l, i) => ({ value: String(i), label: l }))} onChange=${(w) => set({ weekday: Number(w) })} />
        <//>` : null}
      ${data.mode !== 'duration' ? html`<${Field} label="At"><${Input} type="time" value=${data.time} onChange=${(e) => set({ time: e.target.value })} /><//>` : null}
    <//>
    ${data.mode !== 'duration' ? html`<${Note}>Times use the contact's time zone when we know it from their address.<//>` : null}`;
}

function WaitEventForm({ data, set }) {
  return html`
    <${Section} title="Wait for">
      <${Field} label="Event"><${Select} value=${data.event} options=${EVENTS.map((e) => ({ value: e.id, label: e.label }))} onChange=${(event) => set({ event })} /><//>
      <${SearchField} label="Only count it if the record matches" none="Any matching event" value=${data.filter} onChange=${(filter) => set({ filter })} />
      <${Duration} data=${data} set=${set} />
    <//>
    <${Note}>Contacts take the <strong>Happened</strong> path as soon as the event occurs. Everyone else continues down the other path when the time is up.<//>`;
}

function WaitUntilForm({ data, set }) {
  return html`
    <${Section} title="Wait until the contact matches">
      <${SearchField} label="Saved search" value=${data.search} onChange=${(search) => set({ search })} />
      <${Duration} data=${data} set=${set} />
    <//>
    <${Note}>Checked on every scheduled run. Contacts who still don't match take the second path.<//>`;
}

function SplitForm({ data, set }) {
  const column = SEARCH_COLUMNS.find((c) => c.id === data.column) ?? SEARCH_COLUMNS[0];
  const setPath = (i, patch) => set({ paths: data.paths.map((p, j) => (j === i ? { ...p, ...patch } : p)) });
  return html`
    <${Section} title="Split on">
      <${Segmented} value=${data.mode} onChange=${(mode) => set({ mode })} options=${[{ value: 'column', label: 'Column values' }, { value: 'search', label: 'Yes / no' }]} />
      <${SearchField} label="Saved search" value=${data.search} onChange=${(search) => set({ search })} />
      ${data.mode === 'column' ? html`
        <${Field} label="Column">
          <${Select} value=${data.column} options=${SEARCH_COLUMNS.map((c) => ({ value: c.id, label: c.label }))} onChange=${(col) => set({ column: col, paths: data.paths.map((p) => ({ ...p, values: [] })) })} />
        <//>` : null}
    <//>
    ${data.mode === 'column' ? html`
      <${Section} title="Paths" description="Checked in order; a contact takes the first path that matches.">
        ${data.paths.map((p, i) => html`
          <div className="ca-pathcard" key=${p.id}>
            <div className="ca-row">
              <${Input} value=${p.label} placeholder="Path name" onChange=${(e) => setPath(i, { label: e.target.value })} />
              <${IconButton} icon=${X} label="Remove path" size="sm" onClick=${() => set({ paths: data.paths.filter((_, j) => j !== i) })} />
            </div>
            <div className="ca-valuepicks">
              ${column.values.map((v) => html`
                <button
                  key=${v}
                  type="button"
                  className=${cx('ca-valuepick', p.values.includes(v) && 'is-active')}
                  onClick=${() => setPath(i, { values: p.values.includes(v) ? p.values.filter((x) => x !== v) : [...p.values, v] })}
                >${v}</button>`)}
            </div>
          </div>`)}
        <div className="ca-pathcard is-else"><span>Everyone else</span><small>Always last</small></div>
        <${Button} size="sm" variant="ghost" icon=${Plus} onClick=${() => set({ paths: [...data.paths, { id: uid('p'), label: `Path ${LETTERS[data.paths.length]}`, values: [] }] })}>Add path<//>
      <//>` : null}`;
}

function RandomForm({ data, set }) {
  const weights = data.paths.map((p) => p.weight);
  const setPath = (i, patch) => set({ paths: data.paths.map((p, j) => (j === i ? { ...p, ...patch } : p)) });
  const withWeights = (paths, w) => paths.map((p, i) => ({ ...p, weight: w[i] }));
  return html`
    <${Section} title="Paths" description="Contacts are assigned at random. Use this to test whole sequences against each other." aside=${html`
      <${Button} size="sm" variant="ghost" onClick=${() => set({ paths: withWeights(data.paths, evenWeights(data.paths.length)) })}>Split evenly<//>`}>
      ${data.paths.map((p, i) => html`
        <div className="ca-weightrow" key=${p.id}>
          <${Input} value=${p.label} onChange=${(e) => setPath(i, { label: e.target.value })} />
          <input type="range" min="0" max="100" value=${p.weight} onChange=${(e) => set({ paths: withWeights(data.paths, rebalance(weights, i, Number(e.target.value))) })} />
          <span className="ca-weightrow__pct">${p.weight}%</span>
          <${IconButton} icon=${X} label="Remove path" size="sm" disabled=${data.paths.length <= 2} onClick=${() => {
            const paths = data.paths.filter((_, j) => j !== i);
            set({ paths: withWeights(paths, evenWeights(paths.length)) });
          }} />
        </div>`)}
      <${Button} size="sm" variant="ghost" icon=${Plus} disabled=${data.paths.length >= 6} onClick=${() => {
        const paths = [...data.paths, { id: uid('p'), label: `Path ${LETTERS[data.paths.length]}` }];
        set({ paths: withWeights(paths, evenWeights(paths.length)) });
      }}>Add path<//>
    <//>`;
}

function ExitForm({ data, set }) {
  return html`
    <${Section} title="Exit">
      <${Field} label="Reason" hint="Shown in results and on the contact's history."><${Input} value=${data.reason} placeholder="e.g. Converted to monthly" onChange=${(e) => set({ reason: e.target.value })} /><//>
    <//>
    <${Note}>Contacts can join again later if re-entry is allowed in the automation settings.<//>`;
}

const FORMS = {
  trigger: TriggerForm,
  message: MessageForm,
  activity: ActivityForm,
  api: ApiForm,
  enroll: EnrollForm,
  delay: DelayForm,
  waitEvent: WaitEventForm,
  waitUntil: WaitUntilForm,
  split: SplitForm,
  random: RandomForm,
  exit: ExitForm,
};

export function Inspector({ node, mode, stats, onChange, onClose, onDuplicate, onDelete, openMessage, automations, currentId, onDeclareWinner }) {
  const def = BLOCKS[node.type];
  const [tab, setTab] = React.useState(mode === 'results' ? 'results' : 'settings');
  React.useEffect(() => setTab(mode === 'results' ? 'results' : 'settings'), [mode]);
  const Form = FORMS[node.type];
  const set = (patch) => onChange(node.id, patch);
  return html`
    <aside className="ca-inspector" style=${{ '--c': CATEGORIES[def.category].color }}>
      <header className="ca-inspector__head">
        <span className="ca-node__icon"><${Icon} icon=${def.icon} size=${16} /></span>
        <div className="ca-inspector__title">
          <small>${def.label}</small>
          <input className="ca-inlineinput" value=${node.data.name} aria-label="Block name" onChange=${(e) => set({ name: e.target.value })} />
        </div>
        ${node.type !== 'trigger' ? html`
          <${Menu}
            trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} label="More" onClick=${toggle} />`}
            items=${[
              { label: 'Duplicate', icon: Copy, onClick: () => onDuplicate([node.id]) },
              { label: 'Delete block', icon: Trash2, danger: true, onClick: () => onDelete([node.id]) },
            ]}
          />` : null}
        <${IconButton} icon=${X} label="Close panel" onClick=${onClose} />
      </header>
      ${mode === 'results' ? html`
        <div className="ca-inspector__tabs">
          <${Segmented} size="sm" value=${tab} onChange=${setTab} options=${[{ value: 'results', label: 'Results', icon: ChartColumn }, { value: 'settings', label: 'Settings', icon: SlidersHorizontal }]} />
        </div>` : null}
      <div className="ca-inspector__body">
        ${tab === 'results' && stats
          ? html`<${NodeResults} node=${node} stat=${stats.nodes[node.id]} onDeclareWinner=${onDeclareWinner} />`
          : html`<${Form} data=${node.data} set=${set} openMessage=${(opts) => openMessage(node.id, opts)} automations=${automations} currentId=${currentId} />`}
      </div>
    </aside>`;
}

export { Badge };
