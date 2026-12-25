import {
  React, html, DndContext, DragOverlay, KeyboardSensor, PointerSensor, pointerWithin, rectIntersection, useDndContext, useDraggable,
  useDroppable, useSensor, useSensors, restrictToVerticalAxis,
  Database, ExternalLink, GripVertical, Ellipsis, Plus, Parentheses, ArrowUp, ArrowDown, ArrowUpLeft, Copy, Trash2, Ungroup, Gauge, Info, X, ChevronDown,
} from '../lib/vendor.js';
import { FIELD_SETS, FIELDS, NOUNS } from './search-fields.js';
import {
  operatorsFor, defaultValue, newCondition, newGroup, estimate, exactCount, annotate, describe, describeCondition, compact, countLeaves,
  updateNode, removeNode, insertNode, moveNode, shiftNode, moveOut, wrapInGroup, ungroup, duplicateNode, findNode, findParent, subtreeIds,
  sampleRows, SAMPLE_COLUMNS, UNITS,
} from './sk-model.js';
import { getSearch, saveSearch } from './searches.js';
import { entityLabel } from './data.js';
import { Modal, Icon, IconButton, Button, Select, Segmented, Menu, Badge } from './ui.js';
import { cx, fmt, pct } from './util.js';

const { createContext, useContext, useState, useMemo, useEffect, useRef } = React;

const SkCtx = createContext(null);
export const SearchEditorCtx = createContext({ openSearch: () => {} });

const fullSearchKitUrl = () => (window.CRM?.url ? window.CRM.url('civicrm/admin/search') : '/civicrm/admin/search');

// Value inputs that need a different value shape when the operator changes.
function valueShape(field, op) {
  if (field.type === 'number' || field.type === 'money') return op === 'BETWEEN' ? 'range' : 'one';
  if (field.type === 'date') return { LAST: 'rel', OLDER: 'rel', AFTER: 'abs', BEFORE: 'abs' }[op] ?? 'none';
  return field.type;
}

function Zone({ owner, pos, fill }) {
  const { blocked } = useContext(SkCtx);
  const { setNodeRef, isOver } = useDroppable({ id: `${owner}:${pos}`, disabled: blocked.has(owner) });
  return html`<div ref=${setNodeRef} className=${cx('sk-zone', `sk-zone--${pos}`, fill && 'is-fill', isOver && 'is-over')} />`;
}

function Figure({ note }) {
  if (!note) return null;
  return html`
    <span className="sk-figure" title=${note.mode === 'and' ? 'Estimated records left after this point' : 'Estimated records this matches on its own'}>
      <strong>${note.mode === 'or' ? 'matches ' : ''}≈ ${compact(note.count)}</strong>
      ${note.removed > 0.005 ? html`<small>−${note.removed > 0.995 ? '>99' : Math.round(note.removed * 100)}%</small>` : null}
    </span>`;
}

function FieldSelect({ entity, value, onChange }) {
  return html`
    <span className="ca-select sk-field">
      <select value=${value} aria-label="Field" onChange=${(e) => onChange(e.target.value)}>
        ${FIELD_SETS[entity].map((set) => html`
          <optgroup key=${set.source} label=${set.source}>
            ${set.fields.map((f) => html`<option key=${f.id} value=${f.id}>${f.label}</option>`)}
          </optgroup>`)}
      </select>
      <${Icon} icon=${ChevronDown} size=${14} />
    </span>`;
}

function MultiPick({ options, value, onChange }) {
  const rest = options.filter((o) => !value.includes(o));
  return html`
    <div className="sk-multi">
      ${value.map((x) => html`
        <span className="sk-pill" key=${x}>
          ${x}
          <button type="button" aria-label=${`Remove ${x}`} onClick=${() => onChange(value.filter((y) => y !== x))}><${Icon} icon=${X} size=${12} /></button>
        </span>`)}
      ${rest.length ? html`
        <${Menu}
          align="start"
          trigger=${({ toggle }) => html`<button type="button" className=${cx('sk-pilladd', !value.length && 'is-empty')} onClick=${toggle}>${value.length ? '+ Add' : 'Choose…'}</button>`}
          items=${rest.map((o) => ({ label: o, onClick: () => onChange([...value, o]) }))}
        />` : null}
    </div>`;
}

function NumberBox({ money, value, onChange }) {
  return html`
    <span className=${cx('sk-num', money && 'is-money')}>
      <input className="ca-input" type="number" min="0" value=${value} aria-label="Value" onChange=${(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))} />
    </span>`;
}

function ValueInput({ node, field, set }) {
  const v = node.value;
  const op = node.op;
  if (field.type === 'bool') return null;
  if (field.type === 'options' || field.type === 'group') {
    return html`<${MultiPick} options=${field.options.map((o) => o[0])} value=${v} onChange=${(value) => set({ value })} />`;
  }
  if (field.type === 'number' || field.type === 'money') {
    const money = field.type === 'money';
    if (op !== 'BETWEEN') return html`<${NumberBox} money=${money} value=${v} onChange=${(value) => set({ value })} />`;
    return html`
      <span className="sk-inline">
        <${NumberBox} money=${money} value=${v[0]} onChange=${(x) => set({ value: [x, v[1]] })} />
        <span className="ca-muted">and</span>
        <${NumberBox} money=${money} value=${v[1]} onChange=${(x) => set({ value: [v[0], x] })} />
      </span>`;
  }
  if (field.type === 'date') {
    if (op === 'LAST' || op === 'OLDER') {
      return html`
        <span className="sk-inline">
          <input className="ca-input sk-n" type="number" min="1" value=${v.n} aria-label="Amount" onChange=${(e) => set({ value: { ...v, n: Math.max(1, Number(e.target.value) || 1) } })} />
          <${Select} className="sk-unit" value=${v.unit} options=${UNITS.map(([value, label]) => ({ value, label }))} onChange=${(unit) => set({ value: { ...v, unit } })} />
          ${op === 'OLDER' ? html`<span className="ca-muted">ago</span>` : null}
        </span>`;
    }
    if (op === 'AFTER' || op === 'BEFORE') return html`<input className="ca-input sk-date" type="date" value=${v} aria-label="Date" onChange=${(e) => set({ value: e.target.value })} />`;
    return null;
  }
  if (op === 'EMPTY' || op === 'NOT_EMPTY') return null;
  return html`<input className="ca-input" value=${v} placeholder="Value" aria-label="Value" onChange=${(e) => set({ value: e.target.value })} />`;
}

function NodeMenu({ node, parent, index }) {
  const { edit, rootId } = useContext(SkCtx);
  const nested = parent.id !== rootId;
  const isGroup = node.kind === 'group';
  return html`
    <${Menu}
      trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} size="sm" label=${isGroup ? 'Group options' : 'Condition options'} onClick=${toggle} />`}
      items=${[
        index > 0 ? { label: 'Move up', icon: ArrowUp, onClick: () => edit((t) => shiftNode(t, node.id, -1)) } : null,
        index < parent.children.length - 1 ? { label: 'Move down', icon: ArrowDown, onClick: () => edit((t) => shiftNode(t, node.id, 1)) } : null,
        nested ? { label: 'Move out of this group', icon: ArrowUpLeft, onClick: () => edit((t) => moveOut(t, node.id)) } : null,
        { label: 'Put in a new group', icon: Parentheses, onClick: () => edit((t) => wrapInGroup(t, node.id)) },
        isGroup ? { label: 'Ungroup', icon: Ungroup, onClick: () => edit((t) => ungroup(t, node.id)) } : null,
        { label: 'Duplicate', icon: Copy, onClick: () => edit((t) => duplicateNode(t, node.id)) },
        '-',
        { label: isGroup ? 'Delete group' : 'Delete condition', icon: Trash2, danger: true, onClick: () => edit((t) => removeNode(t, node.id)) },
      ]}
    />`;
}

function ConditionRow({ node, parent, index }) {
  const ctx = useContext(SkCtx);
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({ id: node.id });
  const { over } = useDndContext();
  const field = FIELDS[node.field];
  const set = (patch) => ctx.edit((t) => updateNode(t, node.id, patch));
  const changeField = (id) => {
    const f = FIELDS[id];
    const op = operatorsFor(f)[0][0];
    set({ field: id, op, value: defaultValue(f, op) });
  };
  const changeOp = (op) => set({ op, value: valueShape(field, op) === valueShape(field, node.op) ? node.value : defaultValue(field, op) });
  return html`
    <div ref=${setNodeRef} className=${cx('sk-row', isDragging && 'is-dragging', over?.id === `${node.id}:with` && 'is-groupdrop')}>
      <button type="button" className="sk-grip" aria-label="Drag to move this condition" ...${attributes} ...${listeners}><${Icon} icon=${GripVertical} size=${14} /></button>
      <${FieldSelect} entity=${ctx.entity} value=${node.field} onChange=${changeField} />
      <${Select} className="sk-op" value=${node.op} aria-label="Operator" options=${operatorsFor(field).map(([value, label]) => ({ value, label }))} onChange=${changeOp} />
      <div className="sk-value"><${ValueInput} node=${node} field=${field} set=${set} /></div>
      <${Figure} note=${ctx.notes.get(node.id)} />
      <${NodeMenu} node=${node} parent=${parent} index=${index} />
      ${ctx.activeId ? html`
        <${Zone} owner=${node.id} pos="before" />
        <${Zone} owner=${node.id} pos="with" />
        <${Zone} owner=${node.id} pos="after" />
        <span className="sk-grouphint">Drop to group with this condition</span>` : null}
    </div>`;
}

function AddButtons({ group }) {
  const { edit, entity } = useContext(SkCtx);
  return html`
    <div className="sk-add">
      <${Button} size="sm" variant="ghost" icon=${Plus} onClick=${() => edit((t) => insertNode(t, group.id, 'end', newCondition(entity)))}>Add condition<//>
      <${Button} size="sm" variant="ghost" icon=${Parentheses} onClick=${() => edit((t) => insertNode(t, group.id, 'end', newGroup(group.op === 'AND' ? 'OR' : 'AND', [newCondition(entity)])))}>Add group<//>
    </div>`;
}

function Lines({ group }) {
  const { edit, rootId } = useContext(SkCtx);
  const flip = () => edit((t) => updateNode(t, group.id, { op: group.op === 'AND' ? 'OR' : 'AND' }));
  return group.children.map((child, i) => html`
    <div className="sk-line" key=${child.id}>
      <div className="sk-gutter">
        ${i === 0
          ? (group.id === rootId ? html`<span className="sk-where">Where</span>` : null)
          : html`<button type="button" className=${cx('sk-joiner', group.op === 'OR' && 'is-or')} title="Switch between and / or" onClick=${flip}>${group.op === 'AND' ? 'and' : 'or'}</button>`}
      </div>
      ${child.kind === 'group'
        ? html`<${GroupBox} group=${child} parent=${group} index=${i} />`
        : html`<${ConditionRow} node=${child} parent=${group} index=${i} />`}
    </div>`);
}

function GroupBox({ group, parent, index }) {
  const ctx = useContext(SkCtx);
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({ id: group.id });
  const { over } = useDndContext();
  const n = group.children.length;
  return html`
    <div ref=${setNodeRef} className=${cx('sk-group', group.op === 'OR' ? 'is-any' : 'is-all', isDragging && 'is-dragging', over?.id === `${group.id}:with` && 'is-groupdrop')}>
      <div className="sk-group__head">
        <button type="button" className="sk-grip" aria-label="Drag to move this group" ...${attributes} ...${listeners}><${Icon} icon=${GripVertical} size=${14} /></button>
        <${Segmented} size="sm" value=${group.op} onChange=${(op) => ctx.edit((t) => updateNode(t, group.id, { op }))} options=${[{ value: 'AND', label: 'All' }, { value: 'OR', label: 'Any' }]} />
        <span className="sk-group__of">${n === 1 ? 'of this condition' : `of these ${n} conditions`}</span>
        <${Figure} note=${ctx.notes.get(group.id)} />
        ${n === 1 ? html`<${Button} size="sm" variant="ghost" icon=${Ungroup} onClick=${() => ctx.edit((t) => ungroup(t, group.id))}>Ungroup<//>` : null}
        <${NodeMenu} node=${group} parent=${parent} index=${index} />
        ${ctx.activeId ? html`<${Zone} owner=${group.id} pos="before" /><${Zone} owner=${group.id} pos="start" />` : null}
      </div>
      <div className="sk-group__body"><${Lines} group=${group} /></div>
      <div className="sk-group__foot">
        <${AddButtons} group=${group} />
        ${ctx.activeId ? html`<${Zone} owner=${group.id} pos="end" /><${Zone} owner=${group.id} pos="after" />` : null}
      </div>
    </div>`;
}

const announcements = {
  onDragStart: () => 'Picked up. Use the arrow keys to move, then press space to drop.',
  onDragOver: ({ over }) => (over ? 'Over a drop position.' : 'Not over a drop position.'),
  onDragEnd: ({ over }) => (over ? 'Dropped.' : 'Dropped outside the conditions. Nothing changed.'),
  onDragCancel: () => 'Move cancelled.',
};

const collision = (args) => {
  const hits = pointerWithin(args);
  return hits.length ? hits : rectIntersection(args);
};

function Results({ entity, tree }) {
  const noun = NOUNS[entity][1];
  const [est, setEst] = useState(() => estimate(entity, tree));
  const [estimating, setEstimating] = useState(false);
  const [exact, setExact] = useState(null);
  const [display, setDisplay] = useState('count');
  const timer = useRef(null);

  useEffect(() => {
    clearInterval(timer.current);
    setExact(null);
    setEstimating(true);
    const t = setTimeout(() => {
      setEst(estimate(entity, tree));
      setEstimating(false);
    }, 280);
    return () => clearTimeout(t);
  }, [tree]);
  useEffect(() => () => clearInterval(timer.current), []);

  const runExact = () => {
    const ms = 1400 + countLeaves(tree) * 350;
    const start = Date.now();
    setExact({ progress: 0 });
    timer.current = setInterval(() => {
      const p = (Date.now() - start) / ms;
      if (p < 1) {
        setExact({ progress: p });
        return;
      }
      clearInterval(timer.current);
      setExact({ value: exactCount(entity, tree), ms });
    }, 80);
  };

  const done = exact?.value != null;
  const rows = useMemo(() => (display === 'records' ? sampleRows(entity, tree) : []), [display, entity, tree]);
  return html`
    <aside className="sk-results">
      <span className="sk-results__label">Matching ${noun}</span>
      <div className=${cx('sk-count', estimating && 'is-estimating')}>
        <strong>${done ? fmt(exact.value) : `≈ ${fmt(est.value)}`}</strong>
        <${Badge} tone=${done ? 'green' : 'neutral'}>${done ? 'Exact' : 'Estimate'}<//>
      </div>
      <p className="sk-count__meta">
        ${done
          ? `Counted every record in ${(exact.ms / 1000).toFixed(1)} s`
          : `± ${fmt(est.margin)} (95%) · from a 2% random sample of ${compact(est.population)} ${noun}, in 0.2 s`}
      </p>
      <div className="sk-share" title=${`${pct(est.share)} of all ${noun}`}><span style=${{ width: `${Math.max(0.5, est.share * 100)}%` }} /></div>
      <p className="sk-share__label">${pct(est.share)} of all ${noun}</p>
      ${exact?.progress != null ? html`
        <div className="sk-exactrun">
          <div className="ca-progress"><span style=${{ width: `${exact.progress * 100}%` }} /></div>
          <small>Counting every record…</small>
        </div>` : null}
      ${!exact ? html`<${Button} size="sm" icon=${Gauge} onClick=${runExact}>Get exact count<//>` : null}
      <div className="sk-display">
        <span>Show</span>
        <${Segmented} size="sm" value=${display} onChange=${setDisplay} options=${[{ value: 'count', label: 'Count only' }, { value: 'records', label: 'Count and records' }]} />
      </div>
      ${display === 'records' ? html`
        <div className="sk-records">
          <table className="ca-table">
            <thead><tr>${SAMPLE_COLUMNS[entity].map((c) => html`<th key=${c}>${c}</th>`)}</tr></thead>
            <tbody>${rows.map((r, i) => html`<tr key=${i}>${r.map((cell, j) => html`<td key=${j}>${cell}</td>`)}</tr>`)}</tbody>
          </table>
          <small className="ca-muted">A random sample of matching records.</small>
        </div>` : null}
      <p className="ca-note">
        <${Icon} icon=${Info} size=${14} />
        <span>Estimates come from a random sample, so they update instantly even across millions of records. Get the exact count before you rely on a number.</span>
      </p>
    </aside>`;
}

function SearchEditor({ search, entity, onSave, onClose }) {
  const ent = search?.entity ?? entity;
  const [name, setName] = useState(search?.label ?? '');
  const [tree, setTree] = useState(() => (search ? structuredClone(search.tree) : newGroup('AND', [newCondition(ent)])));
  const [activeId, setActiveId] = useState(null);
  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 4 } }), useSensor(KeyboardSensor));

  const notes = useMemo(() => annotate(ent, tree), [ent, tree]);
  const active = activeId ? findNode(tree, activeId) : null;
  const ctx = useMemo(() => ({
    entity: ent,
    rootId: tree.id,
    notes,
    activeId,
    blocked: active ? subtreeIds(active) : new Set(),
    edit: (fn) => setTree((t) => fn(t)),
  }), [ent, tree.id, notes, activeId, active]);

  const onDragEnd = ({ active: a, over }) => {
    setActiveId(null);
    if (!over) return;
    const [targetId, pos] = String(over.id).split(':');
    setTree((t) => moveNode(t, a.id, targetId, pos));
  };

  const header = html`
    <header className="sk-head">
      <span className="ca-node__icon" style=${{ '--c': '#3e63dd' }}><${Icon} icon=${Database} size=${16} /></span>
      <div className="sk-head__title">
        <small>${search ? 'Saved search' : 'New saved search'} · ${entityLabel(ent)}</small>
        <input className="ca-inlineinput" value=${name} placeholder="Name this search" aria-label="Search name" onChange=${(e) => setName(e.target.value)} />
      </div>
      <a className="ca-btn ca-btn--ghost" href=${fullSearchKitUrl()} target="_blank" rel="noopener" title="Group by, columns and displays live in the full SearchKit">
        Full SearchKit <${Icon} icon=${ExternalLink} size=${14} />
      </a>
      <${Button} variant="ghost" onClick=${onClose}>Cancel<//>
      <${Button} variant="primary" disabled=${!name.trim()} onClick=${() => onSave({ id: search?.id, label: name.trim(), entity: ent, tree })}>Save search<//>
    </header>`;

  return html`
    <${Modal} open=${true} onClose=${onClose} title="Edit search" size="xl" header=${header} className="sk-modal">
      <div className="sk-body">
        <div className="sk-main">
          <p className="sk-summary">${describe(ent, tree)}</p>
          <${SkCtx.Provider} value=${ctx}>
            <${DndContext}
              sensors=${sensors}
              collisionDetection=${collision}
              modifiers=${[restrictToVerticalAxis]}
              accessibility=${{ announcements }}
              onDragStart=${({ active: a }) => setActiveId(a.id)}
              onDragCancel=${() => setActiveId(null)}
              onDragEnd=${onDragEnd}
            >
              <div className=${cx('sk-root', activeId && 'is-dragging')}>
                <div className="sk-root__head">
                  <span>Match</span>
                  <${Segmented} size="sm" value=${tree.op} onChange=${(op) => setTree((t) => ({ ...t, op }))} options=${[{ value: 'AND', label: 'All' }, { value: 'OR', label: 'Any' }]} />
                  <span>of these conditions</span>
                  ${activeId ? html`<${Zone} owner=${tree.id} pos="start" fill=${true} />` : null}
                </div>
                <div className="sk-root__body">
                  ${tree.children.length
                    ? html`<${Lines} group=${tree} />`
                    : html`<p className="sk-empty">No conditions yet, so every ${NOUNS[ent][0]} matches.</p>`}
                </div>
                <div className="sk-root__foot">
                  <${AddButtons} group=${tree} />
                  ${activeId ? html`<${Zone} owner=${tree.id} pos="end" fill=${true} />` : null}
                </div>
              </div>
              <${DragOverlay} dropAnimation=${null}>
                ${active ? html`
                  <div className="sk-dragcard">
                    <${Icon} icon=${GripVertical} size=${14} />
                    <span>${active.kind === 'group' ? `${active.op === 'AND' ? 'All' : 'Any'} of ${countLeaves(active)} conditions` : describeCondition(active)}</span>
                  </div>` : null}
              <//>
            <//>
          <//>
        </div>
        <${Results} entity=${ent} tree=${tree} />
      </div>
    <//>`;
}

// Hosts the editor so any block's search picker can open it.
export function SearchEditorHost({ children, notify }) {
  const [open, setOpen] = useState(null);
  const ctx = useMemo(() => ({ openSearch: (opts) => setOpen(opts) }), []);
  return html`
    <${SearchEditorCtx.Provider} value=${ctx}>
      ${children}
      ${open ? html`
        <${SearchEditor}
          key=${open.id || 'new'}
          search=${open.id ? getSearch(open.id) : null}
          entity=${FIELD_SETS[open.entity] ? open.entity : 'Contact'}
          onClose=${() => setOpen(null)}
          onSave=${(s) => {
            const id = saveSearch(s);
            open.onSaved?.(id);
            setOpen(null);
            notify?.('Search saved');
          }}
        />` : null}
    <//>`;
}

export { findParent };
