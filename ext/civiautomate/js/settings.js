import { React, html, X, Plus, Info, Pencil, ListOrdered, Gauge, Zap } from '../lib/vendor.js';
import { TIMEZONES, GLOBAL_CAPS } from './data.js';
import { useAutomations, usePriorityOrder } from './store.js';
import { useSavedSearches } from './searches.js';
import { SearchEditorCtx } from './sk-editor.js';
import {
  Drawer, Field, Input, Textarea, Select, NumberInput, Toggle, Section, DayPicker, Button, IconButton, Icon, RadioCards,
} from './ui.js';
import { uid, ordinal } from './util.js';

export function SettingsDrawer({ automation, onChange, onClose }) {
  const s = automation.settings;
  const set = (patch) => onChange({ settings: { ...s, ...patch } });
  const searches = useSavedSearches();
  const { openSearch } = React.useContext(SearchEditorCtx);
  const setExit = (i, search) => set({ exitConditions: s.exitConditions.map((c, j) => (j === i ? { ...c, search } : c)) });
  const searchOptions = [...searches.map((x) => ({ value: x.id, label: x.label })), { value: '__new', label: '+ Create a new search…' }];
  const automations = useAutomations();
  const order = usePriorityOrder();
  const prioritized = order.filter((id) => automations.some((a) => a.id === id && !a.settings.ignoreCaps));
  const rank = prioritized.indexOf(automation.id) + 1;
  return html`
    <${Drawer} open=${true} onClose=${onClose} title="Automation settings" subtitle=${automation.name} footer=${html`<${Button} variant="primary" onClick=${onClose}>Done<//>`}>
      <${Section} title="General">
        <${Field} label="Name"><${Input} value=${automation.name} onChange=${(e) => onChange({ name: e.target.value })} /><//>
        <${Field} label="Description"><${Textarea} rows=${2} value=${s.description} onChange=${(e) => set({ description: e.target.value })} /><//>
      <//>

      <${Section} title="Priority and frequency caps">
        <${RadioCards}
          value=${s.ignoreCaps ? 'always' : 'prioritized'}
          onChange=${(v) => set({ ignoreCaps: v === 'always' })}
          options=${[
            { value: 'prioritized', icon: Gauge, label: 'Prioritized', description: 'Respects frequency caps. When a contact is near a cap, automations higher in the priority order send first.' },
            { value: 'always', icon: Zap, label: 'Always on', description: 'Ignores caps and the priority order, e.g. for receipts and payment problems.' },
          ]}
        />
        ${s.ignoreCaps ? null : html`
          <div className="ca-priorityline">
            <span>${rank ? html`<strong>${ordinal(rank)}</strong> of ${prioritized.length} in the priority order` : 'Not in the priority order yet'}</span>
            <${Button} size="sm" variant="ghost" icon=${ListOrdered} onClick=${() => { onClose(); location.hash = '#/priorities'; }}>Change order<//>
          </div>`}
        <div className="ca-caps">
          ${GLOBAL_CAPS.map((c) => html`<span key=${c.channel}><strong>${c.channel}</strong> ${c.limit} per ${c.window}</span>`)}
        </div>
      <//>

      <${Section} title="Schedule" description="Leave blank to run indefinitely.">
        <div className="ca-grid3">
          <${Field} label="Start"><${Input} type="date" value=${s.startDate} onChange=${(e) => set({ startDate: e.target.value })} /><//>
          <${Field} label="Last new entry"><${Input} type="date" value=${s.lastEntryDate} onChange=${(e) => set({ lastEntryDate: e.target.value })} /><//>
          <${Field} label="End"><${Input} type="date" value=${s.endDate} onChange=${(e) => set({ endDate: e.target.value })} /><//>
        </div>
        <p className="ca-muted ca-small">After the last entry date, contacts already inside finish their journey. At the end date everyone still inside exits.</p>
      <//>

      <${Section} title="Re-entry">
        <${Toggle} checked=${s.reentry} onChange=${(reentry) => set({ reentry })} label="Allow contacts to join again" description="Otherwise each record goes through only once." />
        ${s.reentry ? html`
          <div className="ca-row ca-row--wrap ca-sentence">
            <span>After</span>
            <${NumberInput} value=${s.reentryDays} min=${1} suffix="days" onChange=${(reentryDays) => set({ reentryDays })} />
            <span>up to</span>
            <${NumberInput} value=${s.reentryMax} min=${1} suffix="times" onChange=${(reentryMax) => set({ reentryMax })} />
          </div>` : null}
      <//>

      <${Section} title="Send window" description="Default for every message in this automation. Messages can override it.">
        <div className="ca-grid2">
          <${Field} label="Not before"><${Input} type="time" value=${s.windowStart} onChange=${(e) => set({ windowStart: e.target.value })} /><//>
          <${Field} label="Not after"><${Input} type="time" value=${s.windowEnd} onChange=${(e) => set({ windowEnd: e.target.value })} /><//>
        </div>
        <${Field} label="On these days"><${DayPicker} value=${s.windowDays} onChange=${(windowDays) => set({ windowDays })} /><//>
        <${Toggle} checked=${s.contactTz} onChange=${(contactTz) => set({ contactTz })} label="Use each contact's time zone" description="Worked out from their primary address." />
        <${Field} label="Fallback time zone"><${Select} value=${s.fallbackTz} options=${TIMEZONES} onChange=${(fallbackTz) => set({ fallbackTz })} /><//>
      <//>

      <${Section} title="Exit automatically when" description="Checked before every step. Contacts who match leave straight away.">
        ${s.exitConditions.map((c, i) => html`
          <div className="ca-row" key=${c.id}>
            <${Select}
              value=${c.search}
              placeholder="Choose a saved search"
              options=${searchOptions}
              onChange=${(v) => (v === '__new' ? openSearch({ entity: 'Contact', onSaved: (id) => setExit(i, id) }) : setExit(i, v))}
            />
            <${IconButton} icon=${Pencil} label="Edit search" size="sm" disabled=${!c.search} onClick=${() => openSearch({ id: c.search, onSaved: (id) => setExit(i, id) })} />
            <${IconButton} icon=${X} label="Remove condition" size="sm" onClick=${() => set({ exitConditions: s.exitConditions.filter((_, j) => j !== i) })} />
          </div>`)}
        <${Button} size="sm" variant="ghost" icon=${Plus} onClick=${() => set({ exitConditions: [...s.exitConditions, { id: uid('x'), search: '' }] })}>Add condition<//>
      <//>

      <${Section} title="When a step fails" description="Default for every step. Each step can override it.">
        <${Select}
          value=${s.failure}
          onChange=${(failure) => set({ failure })}
          options=${[
            { value: 'skip', label: 'Skip the step and continue' },
            { value: 'exit', label: 'Remove the contact from the automation' },
            { value: 'retry', label: 'Retry' },
          ]}
        />
        ${s.failure === 'retry' ? html`
          <div className="ca-row ca-row--wrap ca-sentence">
            <span>Every</span>
            <${NumberInput} value=${s.retryEvery} min=${1} onChange=${(retryEvery) => set({ retryEvery })} />
            <${Select} value=${s.retryUnit} options=${['minutes', 'hours', 'days']} onChange=${(retryUnit) => set({ retryUnit })} />
            <span>up to</span>
            <${NumberInput} value=${s.retryTimes} min=${1} max=${10} suffix="times" onChange=${(retryTimes) => set({ retryTimes })} />
          </div>` : null}
      <//>
      <p className="ca-note"><${Icon} icon=${Info} size=${14} /><span>Changes to messages apply straight away. Changes to paths apply to contacts who join from now on.</span></p>
    <//>`;
}
