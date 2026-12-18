import {
  React, html, createPortal, Handle, Position, BaseEdge, EdgeLabelRenderer, NodeToolbar, getSmoothStepPath, useUpdateNodeInternals,
  Plus, X, Copy, Trash2, Pencil, TriangleAlert, Trophy, Search,
} from '../lib/vendor.js';
import { BLOCKS, CATEGORIES, PALETTE, outputsOf } from './blocks.js';
import { CHANNELS, enabledChannels, shareLabel } from './message.js';
import { entityLabel } from './data.js';
import { Icon } from './ui.js';
import { cx, fmt, pct } from './util.js';

const { createContext, useContext, useEffect, useRef, useState, memo } = React;

export const BuilderCtx = createContext(null);

function VariantChips({ message, stat }) {
  const channels = enabledChannels(message);
  return html`
    <div className="ca-chips">
      ${channels.map((c) => {
        const cs = stat?.message.channels.find((x) => x.id === c.id);
        return html`
          <div className="ca-chiprow" key=${c.id}>
            <span className="ca-chiprow__icon" title=${CHANNELS[c.id].label}><${Icon} icon=${CHANNELS[c.id].icon} size=${13} /></span>
            ${c.variants.map((v) => {
              const vs = cs?.variants.find((x) => x.id === v.id);
              const winner = cs?.winnerId === v.id;
              let text = c.variants.length > 1 || message.testing.holdout ? `${v.letter} · ${shareLabel(message, v.weight)}` : 'A';
              if (vs) {
                text = `${v.letter} · ${pct(vs[cs.metricKey] / (vs.sent || 1))}`;
              }
              return html`
                <span key=${v.id} className=${cx('ca-chip', winner && 'is-winner', cs && cs.winnerId && !winner && 'is-loser')}>
                  ${winner && html`<${Icon} icon=${Trophy} size=${11} />`}${text}
                </span>`;
            })}
          </div>`;
      })}
      ${message.testing.holdout && !stat ? html`<div className="ca-chiprow"><span className="ca-chiprow__icon" /><span className="ca-chip is-holdout">Holdout · ${message.testing.holdoutPct}%</span></div>` : null}
    </div>`;
}

function Metric({ label, value }) {
  return html`<div className="ca-metric"><span>${label}</span><strong>${value}</strong></div>`;
}

function NodeStats({ type, stat }) {
  if (type === 'message') {
    const m = stat.message;
    return html`
      <div className="ca-node__stats">
        <${Metric} label="Sent" value=${fmt(m.sent)} />
        <${Metric} label="Clicked" value=${pct(m.clicks / (m.sent || 1))} />
        <${Metric} label="Donated" value=${fmt(m.conversions)} />
      </div>`;
  }
  if (type === 'exit') {
    return html`<div className="ca-node__stats"><${Metric} label="Exited here" value=${fmt(stat.exited)} /></div>`;
  }
  if (['delay', 'waitEvent', 'waitUntil'].includes(type)) {
    return html`
      <div className="ca-node__stats">
        <${Metric} label="Entered" value=${fmt(stat.entered)} />
        <${Metric} label="Waiting now" value=${fmt(stat.waiting)} />
      </div>`;
  }
  return html`
    <div className="ca-node__stats">
      <${Metric} label=${type === 'trigger' ? 'Joined' : 'Entered'} value=${fmt(stat.entered)} />
      ${stat.failed > 0 ? html`<${Metric} label="Failed" value=${fmt(stat.failed)} />` : null}
    </div>`;
}

function OutHandle({ nodeId, output, ctx }) {
  const free = ctx.mode === 'build' && !ctx.connected.get(nodeId)?.has(output.id);
  return html`
    <${Handle}
      type="source"
      position=${Position.Bottom}
      id=${output.id}
      className=${cx('ca-handle ca-handle--out', free && 'is-free')}
      title=${free ? 'Click to add the next block, or drag to connect' : undefined}
      onClick=${free ? (e) => { e.stopPropagation(); ctx.addAfter(nodeId, output.id, e); } : undefined}
    >
      ${free ? html`<${Icon} icon=${Plus} size=${12} />` : null}
    <//>`;
}

export const BlockNode = memo(({ id, type, data, selected }) => {
  const ctx = useContext(BuilderCtx);
  const def = BLOCKS[type];
  const outs = def.outputs(data);
  const updateInternals = useUpdateNodeInternals();
  const outKey = outs.map((o) => o.id).join('|');
  useEffect(() => updateInternals(id), [outKey]);

  const stat = ctx.mode === 'results' ? ctx.stats.nodes[id] : null;
  const lines = def.summary(data, ctx).filter(Boolean);
  const warnings = [...(def.warnings?.(data) ?? [])];
  const loose = outs.filter((o) => !ctx.connected.get(id)?.has(o.id)).length;
  if (loose) {
    warnings.push(outs.length > 1 ? `${loose} path${loose > 1 ? 's' : ''} not connected` : 'Not connected: contacts exit here');
  }
  if (type !== 'trigger' && !ctx.targets.has(id)) {
    warnings.unshift('Nothing leads here: drag a + onto this block');
  }

  return html`
    <div className=${cx('ca-node', `ca-node--${def.category}`, selected && 'is-selected', stat && 'is-results')} style=${{ '--c': CATEGORIES[def.category].color }}>
      ${ctx.mode === 'build' ? html`
        <${NodeToolbar} isVisible=${selected && !ctx.multiSelect} position=${Position.Top} offset=${8}>
          <div className="ca-nodetools">
            ${type === 'message' ? html`<button type="button" onClick=${() => ctx.openMessage(id)}><${Icon} icon=${Pencil} size=${14} />Edit message</button>` : null}
            ${type !== 'trigger' ? html`
              <button type="button" title="Duplicate" onClick=${() => ctx.duplicate([id])}><${Icon} icon=${Copy} size=${14} /></button>
              <button type="button" title="Delete" className="is-danger" onClick=${() => ctx.remove([id])}><${Icon} icon=${Trash2} size=${14} /></button>` : null}
          </div>
        <//>` : null}
      ${type !== 'trigger' ? html`<${Handle} type="target" position=${Position.Top} id="in" className="ca-handle ca-handle--in" />` : null}
      ${outs.length === 1 ? html`<${OutHandle} nodeId=${id} output=${outs[0]} ctx=${ctx} />` : null}
      <div className="ca-node__head">
        <span className="ca-node__icon"><${Icon} icon=${def.icon} size=${15} /></span>
        <span className="ca-node__kind">${def.label}</span>
        ${type === 'trigger' ? html`<span className="ca-node__entity">${entityLabel(data.entity)}</span>` : null}
      </div>
      <div className="ca-node__title">${data.name}</div>
      ${lines.map((l, i) => html`<div className="ca-node__line" key=${i}>${l}</div>`)}
      ${type === 'message' ? html`<${VariantChips} message=${data.message} stat=${stat} />` : null}
      ${!stat && warnings.length > 0 ? html`
        <div className="ca-node__warn" title=${warnings.join('\n')}>
          <${Icon} icon=${TriangleAlert} size=${13} />
          <span>${warnings[0]}${warnings.length > 1 ? ` (+${warnings.length - 1})` : ''}</span>
        </div>` : null}
      ${stat ? html`<${NodeStats} type=${type} stat=${stat} />` : null}
      ${outs.length > 1 ? html`
        <div className="ca-node__outs">
          ${outs.map((o) => html`
            <div className="ca-node__out" key=${o.id}>
              <span className="ca-node__outlabel" title=${o.label}>${o.label}</span>
              ${stat ? html`<span className="ca-node__outcount">${fmt(stat.outputs[o.id] ?? 0)}</span>` : null}
              <${OutHandle} nodeId=${id} output=${o} ctx=${ctx} />
            </div>`)}
        </div>` : null}
    </div>`;
});

export function PathEdge({ id, sourceX, sourceY, targetX, targetY, sourcePosition, targetPosition, markerEnd, selected }) {
  const ctx = useContext(BuilderCtx);
  const [path, labelX, labelY] = getSmoothStepPath({ sourceX, sourceY, targetX, targetY, sourcePosition, targetPosition, borderRadius: 14, offset: 20 });
  const results = ctx.mode === 'results';
  const count = results ? ctx.stats.edges[id] ?? 0 : null;
  const width = results ? 1.5 + 5 * Math.sqrt(count / (ctx.stats.maxEdge || 1)) : undefined;
  return html`
    <${React.Fragment}>
      <${BaseEdge}
        id=${id}
        path=${path}
        markerEnd=${markerEnd}
        interactionWidth=${24}
        className=${cx('ca-edge', selected && 'is-selected', ctx.dropEdge === id && 'is-drop', results && 'is-results')}
        style=${width ? { strokeWidth: width } : undefined}
      />
      <${EdgeLabelRenderer}>
        <div className="ca-edgelabel nodrag nopan" style=${{ transform: `translate(-50%, -50%) translate(${labelX}px, ${labelY}px)` }}>
          ${results
            ? html`<span className="ca-edgecount">${fmt(count)}</span>`
            : html`
              <button type="button" className="ca-edgebtn" title="Insert a block here" onClick=${(e) => ctx.insertOnEdge(id, e)}>
                <${Icon} icon=${Plus} size=${12} />
              </button>
              ${selected ? html`
                <button type="button" className="ca-edgebtn ca-edgebtn--del" title="Delete path" onClick=${() => ctx.removeEdge(id)}>
                  <${Icon} icon=${X} size=${12} />
                </button>` : null}`}
        </div>
      <//>
    <//>`;
}

export function BlockList({ onPick, query = '', draggable, compact }) {
  const q = query.trim().toLowerCase();
  return PALETTE.map(({ category, kinds }) => {
    const items = kinds.filter((k) => !q || `${BLOCKS[k].label} ${BLOCKS[k].description}`.toLowerCase().includes(q));
    if (!items.length) return null;
    return html`
      <div className="ca-blockgroup" key=${category}>
        <h4>${CATEGORIES[category].label}</h4>
        ${items.map((kind) => {
          const b = BLOCKS[kind];
          return html`
            <div
              role="button"
              tabIndex="0"
              key=${kind}
              className=${cx('ca-blockitem', compact && 'is-compact')}
              style=${{ '--c': CATEGORIES[category].color }}
              draggable=${draggable}
              onDragStart=${draggable ? (e) => {
                e.dataTransfer.setData('application/x-civiautomate', kind);
                e.dataTransfer.effectAllowed = 'move';
              } : undefined}
              onClick=${() => onPick(kind)}
              onKeyDown=${(e) => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), onPick(kind))}
            >
              <span className="ca-blockitem__icon"><${Icon} icon=${b.icon} size=${16} /></span>
              <span className="ca-blockitem__text">
                <strong>${b.label}</strong>
                ${!compact ? html`<small>${b.description}</small>` : null}
              </span>
            </div>`;
        })}
      </div>`;
  });
}

// Floating block chooser used by the edge "+" button and by dropping a
// connection on empty canvas.
export function BlockPicker({ at, onPick, onClose }) {
  const ref = useRef(null);
  const [query, setQuery] = useState('');
  useEffect(() => {
    const close = (e) => !ref.current?.contains(e.target) && onClose();
    const esc = (e) => e.key === 'Escape' && onClose();
    setTimeout(() => document.addEventListener('mousedown', close), 0);
    window.addEventListener('keydown', esc);
    return () => {
      document.removeEventListener('mousedown', close);
      window.removeEventListener('keydown', esc);
    };
  }, [onClose]);
  const left = Math.min(at.x, window.innerWidth - 300);
  const top = Math.min(at.y, window.innerHeight - 420);
  return createPortal(html`
    <div className="ca-picker" ref=${ref} style=${{ left, top }}>
      <label className="ca-search">
        <${Icon} icon=${Search} size=${14} />
        <input autoFocus placeholder="Add a block…" value=${query} onChange=${(e) => setQuery(e.target.value)} />
      </label>
      <div className="ca-picker__list">
        <${BlockList} onPick=${onPick} query=${query} compact=${true} />
      </div>
    </div>`, document.getElementById('civiautomate') || document.body);
}

export { outputsOf };
