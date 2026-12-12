import {
  React, html, Plus, Search, Ellipsis, Copy, Trash2, Play, Pause, RotateCcw, Zap, Database, Users, Workflow, ChevronRight,
} from '../lib/vendor.js';
import { useAutomations, createAutomation, duplicateAutomation, deleteAutomation, updateAutomation, resetDemo } from './store.js';
import { simulate } from './stats.js';
import { TEMPLATES } from './samples.js';
import { BLOCKS } from './blocks.js';
import { ENTITIES, entityLabel, priorityOf, priorityLabel } from './data.js';
import {
  Button, IconButton, Icon, Badge, Segmented, Menu, Modal, Confirm, Field, Input, Select, Empty,
} from './ui.js';
import { cx, fmt, pct, money, timeAgo } from './util.js';

const { useState, useMemo } = React;

const STATUS = {
  active: { label: 'Active', tone: 'green' },
  paused: { label: 'Paused', tone: 'amber' },
  draft: { label: 'Draft', tone: 'neutral' },
};

export const StatusBadge = ({ status }) => html`<${Badge} tone=${STATUS[status].tone} className="ca-status"><span className="ca-dot" />${STATUS[status].label}<//>`;


function Spark({ values }) {
  if (!values.some(Boolean)) return html`<span className="ca-muted">—</span>`;
  const max = Math.max(...values);
  const pts = values.map((v, i) => `${(i / (values.length - 1)) * 72},${22 - (v / max) * 18}`).join(' ');
  return html`<svg className="ca-spark" width="72" height="24" viewBox="0 0 72 24" aria-hidden="true"><polyline points=${pts} /></svg>`;
}

function NewAutomation({ onClose, onCreate }) {
  const [name, setName] = useState('');
  const [entity, setEntity] = useState('Contact');
  const [template, setTemplate] = useState('blank');
  const create = () => onCreate({ name: name.trim() || 'Untitled automation', entity, template });
  return html`
    <${Modal} open=${true} onClose=${onClose} title="New automation" subtitle="Start from scratch or from a proven journey." size="lg" footer=${html`
      <${Button} variant="ghost" onClick=${onClose}>Cancel<//>
      <${Button} variant="primary" onClick=${create}>Create and open<//>`}>
      <div className="ca-grid2">
        <${Field} label="Name"><${Input} autoFocus value=${name} placeholder="e.g. Spring appeal follow-up" onChange=${(e) => setName(e.target.value)} onKeyDown=${(e) => e.key === 'Enter' && create()} /><//>
        <${Field} label="Base entity" hint="What moves through the automation."><${Select} value=${entity} options=${ENTITIES.map((e) => ({ value: e.id, label: e.label }))} onChange=${setEntity} /><//>
      </div>
      <div className="ca-field__label ca-mt">Start from</div>
      <div className="ca-templates">
        ${TEMPLATES.map((t) => html`
          <button key=${t.id} type="button" className=${cx('ca-template', template === t.id && 'is-active')} onClick=${() => { setTemplate(t.id); if (!name && t.id !== 'blank') setName(t.name); }}>
            <span className="ca-template__art" aria-hidden="true">
              ${t.id === 'blank' ? html`<${Icon} icon=${Plus} size=${18} />` : html`<span /><span /><span />`}
            </span>
            <strong>${t.name}</strong>
            <small>${t.description}</small>
          </button>`)}
      </div>
    <//>`;
}

function triggerText(a) {
  const t = a.nodes.find((n) => n.type === 'trigger');
  return t ? BLOCKS.trigger.summary(t.data)[0] : '';
}

export function AutomationList({ onOpen }) {
  const automations = useAutomations();
  const [query, setQuery] = useState('');
  const [filter, setFilter] = useState('all');
  const [creating, setCreating] = useState(false);
  const [confirm, setConfirm] = useState(null);

  const stats = useMemo(() => Object.fromEntries(automations.map((a) => [a.id, simulate(a, '30d').totals])), [automations]);
  const counts = automations.reduce((c, a) => ({ ...c, [a.status]: (c[a.status] || 0) + 1 }), {});
  const q = query.trim().toLowerCase();
  const rows = automations.filter((a) => (filter === 'all' || a.status === filter) && (!q || `${a.name} ${a.settings.description}`.toLowerCase().includes(q)));
  const live = automations.filter((a) => a.status === 'active');
  const sum = (key) => live.reduce((s, a) => s + stats[a.id][key], 0);

  return html`
    <div className="ca-page">
      <header className="ca-pagehead">
        <div className="ca-brand">
          <span className="ca-brand__mark"><${Icon} icon=${Workflow} size=${18} /></span>
          <div>
            <h1>Automations</h1>
            <p>Journeys that run on their own, from the first gift to win-back.</p>
          </div>
        </div>
        <div className="ca-row">
          <${Menu}
            trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} label="More" onClick=${toggle} />`}
            items=${[{ label: 'Reset demo data', hint: 'Restore the sample automations', icon: RotateCcw, onClick: () => setConfirm({ kind: 'reset' }) }]}
          />
          <${Button} variant="primary" icon=${Plus} onClick=${() => setCreating(true)}>New automation<//>
        </div>
      </header>

      <section className="ca-summary">
        <div><span>Live automations</span><strong>${live.length}</strong></div>
        <div><span>Contacts in a journey now</span><strong>${fmt(sum('active'))}</strong></div>
        <div><span>Joined, last 30 days</span><strong>${fmt(sum('entered'))}</strong></div>
        <div><span>Donations, last 30 days</span><strong>${fmt(sum('conversions'))}</strong><small>${money(sum('revenue'))}</small></div>
      </section>

      <div className="ca-toolbar">
        <${Segmented}
          value=${filter}
          onChange=${setFilter}
          options=${[
            { value: 'all', label: `All ${automations.length}` },
            { value: 'active', label: `Active ${counts.active || 0}` },
            { value: 'paused', label: `Paused ${counts.paused || 0}` },
            { value: 'draft', label: `Draft ${counts.draft || 0}` },
          ]}
        />
        <label className="ca-search ca-search--wide">
          <${Icon} icon=${Search} size=${14} />
          <input placeholder="Search automations" value=${query} onChange=${(e) => setQuery(e.target.value)} />
        </label>
      </div>

      ${rows.length ? html`
        <div className="ca-list">
          <div className="ca-list__head">
            <span>Automation</span><span>Status</span><span>Entry</span><span>Priority</span><span>Joined · 30 days</span><span>Donated</span><span>Updated</span><span />
          </div>
          ${rows.map((a) => {
            const s = stats[a.id];
            const trig = a.nodes.find((n) => n.type === 'trigger')?.data;
            return html`
              <div key=${a.id} className="ca-list__row" role="button" tabIndex="0" onClick=${() => onOpen(a.id)} onKeyDown=${(e) => e.key === 'Enter' && onOpen(a.id)}>
                <span className="ca-list__name">
                  <strong>${a.name}</strong>
                  <small>${a.settings.description || `${entityLabel(a.entity)} automation`}</small>
                </span>
                <span><${StatusBadge} status=${a.status} /></span>
                <span className="ca-list__entry">
                  <${Icon} icon=${trig?.mode === 'event' ? Zap : trig?.mode === 'manual' ? Users : Database} size=${14} />
                  <span>${triggerText(a)}</span>
                </span>
                <span><span className=${cx('ca-prio', `ca-prio--${priorityOf(a.settings.priority)}`)}>${priorityLabel(a.settings.priority)}</span></span>
                <span className="ca-list__num"><strong>${a.status === 'draft' ? '—' : fmt(s.entered)}</strong><${Spark} values=${a.status === 'draft' ? [] : s.spark} /></span>
                <span className="ca-list__num">${s.entered ? html`<strong>${pct(s.conversions / s.entered)}</strong>` : html`<span className="ca-muted">—</span>`}</span>
                <span className="ca-muted">${timeAgo(a.updatedAt)}</span>
                <span className="ca-list__actions" onClick=${(e) => e.stopPropagation()}>
                  <${Menu}
                    trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} label="Actions" onClick=${toggle} />`}
                    items=${[
                      a.status === 'active'
                        ? { label: 'Pause', icon: Pause, onClick: () => updateAutomation(a.id, { status: 'paused' }) }
                        : { label: a.status === 'paused' ? 'Resume' : 'Activate', icon: Play, onClick: () => updateAutomation(a.id, { status: 'active' }) },
                      { label: 'Duplicate', icon: Copy, onClick: () => duplicateAutomation(a.id) },
                      '-',
                      { label: 'Delete', icon: Trash2, danger: true, onClick: () => setConfirm({ kind: 'delete', a }) },
                    ]}
                  />
                  <${Icon} icon=${ChevronRight} size=${16} className="ca-list__chev" />
                </span>
              </div>`;
          })}
        </div>` : html`<${Empty} icon=${Search} title="No automations match">Try a different search or filter.<//>`}

      ${creating ? html`<${NewAutomation} onClose=${() => setCreating(false)} onCreate=${(opts) => { setCreating(false); onOpen(createAutomation(opts)); }} />` : null}
      <${Confirm}
        open=${!!confirm}
        onClose=${() => setConfirm(null)}
        danger=${true}
        title=${confirm?.kind === 'reset' ? 'Reset demo data?' : `Delete "${confirm?.a?.name}"?`}
        message=${confirm?.kind === 'reset'
          ? 'Every automation goes back to the original samples. Your changes in this browser are lost.'
          : 'Contacts currently inside it will exit. This cannot be undone.'}
        confirmLabel=${confirm?.kind === 'reset' ? 'Reset' : 'Delete'}
        onConfirm=${() => (confirm.kind === 'reset' ? resetDemo() : deleteAutomation(confirm.a.id))}
      />
    </div>`;
}
