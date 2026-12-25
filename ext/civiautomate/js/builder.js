import {
  React, html, ReactFlow, ReactFlowProvider, Background, BackgroundVariant, MiniMap, Panel, useReactFlow, useViewport,
  applyNodeChanges, applyEdgeChanges, MarkerType, ConnectionLineType,
  ArrowLeft, Pencil, ChartColumn, Settings, Play, Pause, Minus, Plus, Maximize, Network, Undo2, Redo2, Check,
} from '../lib/vendor.js';
import { BLOCKS, newNode, newEdge, outputsOf, colorOf } from './blocks.js';
import { BuilderCtx, BlockNode, PathEdge, BlockList, BlockPicker } from './flow.js';
import { Inspector } from './inspector.js';
import { MessageEditor } from './message-editor.js';
import { SettingsDrawer } from './settings.js';
import { SearchEditorHost } from './sk-editor.js';
import { KpiBar } from './results.js';
import { layout, NODE_WIDTH } from './layout.js';
import { simulate, RANGES } from './stats.js';
import { useAutomations, getAutomation, saveAutomation, updateAutomation } from './store.js';
import { entityLabel } from './data.js';
import { Button, IconButton, Icon, Segmented, Select, Empty } from './ui.js';
import { StatusBadge } from './list.js';
import { cx, timeAgo } from './util.js';

const { useState, useRef, useMemo, useCallback, useEffect } = React;

const nodeTypes = Object.fromEntries(Object.keys(BLOCKS).map((k) => [k, BlockNode]));
const edgeTypes = { path: PathEdge };
const MARKER = { type: MarkerType.ArrowClosed, width: 14, height: 14, color: '#9aa4b2' };
const DRAG_TYPE = 'application/x-civiautomate';

function descendants(edges, start) {
  const seen = new Set();
  const stack = [start];
  while (stack.length) {
    const id = stack.pop();
    if (seen.has(id)) continue;
    seen.add(id);
    edges.filter((e) => e.source === id).forEach((e) => stack.push(e.target));
  }
  return seen;
}

function edgeAt(x, y) {
  for (const el of document.elementsFromPoint(x, y)) {
    const g = el.closest?.('.react-flow__edge');
    if (g) return g.getAttribute('data-id');
  }
  return null;
}

function Palette({ onAdd }) {
  return html`
    <aside className="ca-palette">
      <div className="ca-palette__list">
        <${BlockList} onPick=${onAdd} draggable=${true} />
      </div>
      <div className="ca-palette__foot">
        <strong>Adding blocks</strong>
        <ul>
          <li>Drop or drag a block just below another to attach it.</li>
          <li>Drop it on a line to insert it there.</li>
          <li>Click <span className="ca-plus">+</span> under a block to add the next one.</li>
          <li>Drag from <span className="ca-plus">+</span> onto any block to connect them.</li>
        </ul>
      </div>
    </aside>`;
}

// The closest unconnected output above a canvas point, for attaching a dropped block.
function findAnchor(rf, flow, p, { exclude = new Set(), reach = 320 } = {}) {
  let best = null;
  for (const n of flow.nodes) {
    if (exclude.has(n.id)) continue;
    const internal = rf.getInternalNode(n.id);
    const handles = internal?.internals.handleBounds?.source ?? [];
    const abs = internal?.internals.positionAbsolute;
    for (const h of handles) {
      if (flow.edges.some((e) => e.source === n.id && e.sourceHandle === h.id)) continue;
      const x = abs.x + h.x + h.width / 2;
      const y = abs.y + h.y + h.height / 2;
      const d = Math.hypot(p.x - x, p.y - y);
      if (p.y - y > 24 && d < reach && (!best || d < best.d)) best = { d, x, y, nodeId: n.id, handleId: h.id };
    }
  }
  return best;
}

function DropPreview({ preview }) {
  if (!preview) return null;
  const { ax, ay, bx, by } = preview;
  const my = (ay + by) / 2;
  return html`
    <svg className="ca-droppreview" aria-hidden="true">
      <path d=${`M${ax},${ay} C${ax},${my} ${bx},${my} ${bx},${by}`} />
      <circle cx=${ax} cy=${ay} r="5" />
    </svg>`;
}

function CanvasControls({ onTidy, onUndo, onRedo, canUndo, canRedo }) {
  const rf = useReactFlow();
  const { zoom } = useViewport();
  return html`
    <div className="ca-controls">
      <${IconButton} icon=${Minus} label="Zoom out" size="sm" onClick=${() => rf.zoomOut({ duration: 150 })} />
      <button type="button" className="ca-controls__zoom" title="Reset to 100%" onClick=${() => rf.zoomTo(1, { duration: 200 })}>${Math.round(zoom * 100)}%</button>
      <${IconButton} icon=${Plus} label="Zoom in" size="sm" onClick=${() => rf.zoomIn({ duration: 150 })} />
      <${IconButton} icon=${Maximize} label="Fit to screen" size="sm" onClick=${() => rf.fitView({ padding: 0.15, duration: 300, maxZoom: 1 })} />
      ${onTidy ? html`
        <span className="ca-controls__sep" />
        <${IconButton} icon=${Network} label="Tidy up layout" size="sm" onClick=${onTidy} />
        <span className="ca-controls__sep" />
        <${IconButton} icon=${Undo2} label="Undo (Ctrl+Z)" size="sm" disabled=${!canUndo} onClick=${onUndo} />
        <${IconButton} icon=${Redo2} label="Redo (Ctrl+Shift+Z)" size="sm" disabled=${!canRedo} onClick=${onRedo} />` : null}
    </div>`;
}

function Toast({ toast }) {
  if (!toast) return null;
  return html`<div className="ca-toast" key=${toast.id}><${Icon} icon=${Check} size=${15} />${toast.text}</div>`;
}

function BuilderInner({ id, onBack }) {
  const automations = useAutomations();
  const automation = automations.find((a) => a.id === id);
  const rf = useReactFlow();

  const [flow, setFlow] = useState(() => ({ nodes: automation?.nodes ?? [], edges: automation?.edges ?? [] }));
  const flowRef = useRef(flow);
  const history = useRef({ past: [], future: [], lastKey: null, lastTime: 0 });
  const [, bumpHistory] = useState(0);
  const [mode, setMode] = useState('build');
  const [range, setRange] = useState('30d');
  const [picker, setPicker] = useState(null);
  const [editor, setEditor] = useState(null);
  const [showSettings, setShowSettings] = useState(false);
  const [dropEdge, setDropEdge] = useState(null);
  const [dropPreview, setDropPreview] = useState(null);
  const [connecting, setConnecting] = useState(false);
  const [toast, setToast] = useState(null);
  const canvasRef = useRef(null);

  const notify = useCallback((text) => {
    const t = { id: Date.now(), text };
    setToast(t);
    setTimeout(() => setToast((cur) => (cur === t ? null : cur)), 2600);
  }, []);

  const apply = useCallback((updater, { record = true, key = null } = {}) => {
    const prev = flowRef.current;
    const next = updater(prev);
    if (next === prev) return;
    if (record) {
      const h = history.current;
      const now = Date.now();
      if (!(key && h.lastKey === key && now - h.lastTime < 1200)) {
        h.past.push(prev);
        if (h.past.length > 100) h.past.shift();
      }
      h.future = [];
      h.lastKey = key;
      h.lastTime = now;
      bumpHistory((x) => x + 1);
    }
    flowRef.current = next;
    setFlow(next);
  }, []);

  const travel = useCallback((from, to) => {
    const h = history.current;
    if (!h[from].length) return;
    h[to].push(flowRef.current);
    const next = h[from].pop();
    h.lastKey = null;
    flowRef.current = next;
    setFlow(next);
    bumpHistory((x) => x + 1);
  }, []);
  const undo = useCallback(() => travel('past', 'future'), [travel]);
  const redo = useCallback(() => travel('future', 'past'), [travel]);

  // Debounced save to the store, flushed when leaving the builder.
  const pending = useRef(null);
  const flush = useCallback(() => {
    if (!pending.current) return;
    const current = getAutomation(id);
    if (current) saveAutomation({ ...current, nodes: pending.current.nodes, edges: pending.current.edges });
    pending.current = null;
  }, [id]);
  const firstRender = useRef(true);
  useEffect(() => {
    if (firstRender.current) {
      firstRender.current = false;
      return undefined;
    }
    pending.current = flow;
    const t = setTimeout(flush, 400);
    return () => clearTimeout(t);
  }, [flow, flush]);
  useEffect(() => flush, [flush]);

  const onNodesChange = useCallback((changes) => {
    const removing = changes.some((c) => c.type === 'remove');
    apply((f) => ({ ...f, nodes: applyNodeChanges(changes, f.nodes) }), { record: removing, key: removing ? 'delete' : null });
  }, [apply]);

  const onEdgesChange = useCallback((changes) => {
    const removing = changes.some((c) => c.type === 'remove');
    apply((f) => ({ ...f, edges: applyEdgeChanges(changes, f.edges) }), { record: removing, key: removing ? 'delete' : null });
  }, [apply]);

  const onNodeDragStart = useCallback(() => {
    const h = history.current;
    h.past.push(flowRef.current);
    h.future = [];
    h.lastKey = null;
    bumpHistory((x) => x + 1);
  }, []);

  const isValidConnection = useCallback((c) => {
    if (c.source === c.target) return false;
    const target = flowRef.current.nodes.find((n) => n.id === c.target);
    if (!target || target.type === 'trigger') return false;
    return !descendants(flowRef.current.edges, c.target).has(c.source);
  }, []);

  const connect = (edges, source, handle, target) => [
    ...edges.filter((e) => !(e.source === source && e.sourceHandle === handle)),
    newEdge(source, handle, target),
  ];

  const onConnect = useCallback((c) => {
    apply((f) => ({ ...f, edges: connect(f.edges, c.source, c.sourceHandle, c.target) }));
  }, [apply]);

  // React Flow only connects when the line ends near a handle; also accept
  // dropping it anywhere on a block.
  const connectToBlock = (state, overId) => {
    const { nodes, edges } = flowRef.current;
    if (state.fromHandle.type === 'source') {
      const c = { source: state.fromNode.id, sourceHandle: state.fromHandle.id, target: overId, targetHandle: 'in' };
      if (isValidConnection(c)) onConnect(c);
      return;
    }
    // Dragged from a block's input: connect from the other block's first free output.
    const outs = outputsOf(nodes.find((n) => n.id === overId));
    const out = outs.find((o) => !edges.some((e) => e.source === overId && e.sourceHandle === o.id)) ?? outs[0];
    const c = out && { source: overId, sourceHandle: out.id, target: state.fromNode.id, targetHandle: 'in' };
    if (c && isValidConnection(c)) onConnect(c);
  };

  const onConnectEnd = useCallback((event, state) => {
    setConnecting(false);
    if (state.isValid || !state.fromNode || !state.fromHandle) return;
    const pt = event.changedTouches?.[0] ?? event;
    const overId = document.elementFromPoint(pt.clientX, pt.clientY)?.closest('.react-flow__node')?.getAttribute('data-id');
    if (overId && overId !== state.fromNode.id) {
      connectToBlock(state, overId);
      return;
    }
    if (state.fromHandle.type !== 'source' || !event.target?.classList?.contains('react-flow__pane')) return;
    setPicker({
      x: pt.clientX,
      y: pt.clientY,
      from: { nodeId: state.fromNode.id, handleId: state.fromHandle.id },
      flowPos: rf.screenToFlowPosition({ x: pt.clientX, y: pt.clientY }),
    });
  }, [rf, isValidConnection, onConnect]);

  // A loose block dragged just below a free output attaches to it.
  const looseAnchor = (node, nodes) => {
    const { edges } = flowRef.current;
    if (nodes.length > 1 || node.type === 'trigger' || edges.some((e) => e.target === node.id)) return null;
    const width = node.measured?.width ?? NODE_WIDTH;
    const top = { x: node.position.x + width / 2, y: node.position.y };
    const anchor = findAnchor(rf, flowRef.current, top, { exclude: descendants(edges, node.id), reach: 220 });
    return anchor && { ...anchor, top, width };
  };

  const showPreview = (anchor, flowPoint) => {
    if (!anchor) {
      setDropPreview((cur) => (cur ? null : cur));
      return;
    }
    const box = canvasRef.current.getBoundingClientRect();
    const a = rf.flowToScreenPosition({ x: anchor.x, y: anchor.y });
    const b = rf.flowToScreenPosition(flowPoint);
    const next = { ax: a.x - box.left, ay: a.y - box.top, bx: b.x - box.left, by: b.y - box.top };
    setDropPreview((cur) => (cur && Math.abs(cur.bx - next.bx) + Math.abs(cur.by - next.by) <= 2 && cur.ax === next.ax ? cur : next));
  };

  const onNodeDrag = useCallback((e, node, nodes) => {
    const anchor = looseAnchor(node, nodes);
    showPreview(anchor, anchor?.top);
  }, [rf]);

  const onNodeDragStop = useCallback((e, node, nodes) => {
    setDropPreview(null);
    const anchor = looseAnchor(node, nodes);
    if (!anchor) return;
    const snap = Math.abs(anchor.x - anchor.top.x) < 80;
    // The drag already saved an undo step, so this joins it.
    apply((f) => ({
      nodes: snap ? f.nodes.map((n) => (n.id === node.id ? { ...n, position: { ...n.position, x: Math.round(anchor.x - anchor.width / 2) } } : n)) : f.nodes,
      edges: connect(f.edges, anchor.nodeId, anchor.handleId, node.id),
    }), { record: false });
  }, [rf, apply]);

  const onBeforeDelete = useCallback(async ({ nodes, edges }) => {
    const ns = nodes.filter((n) => n.type !== 'trigger');
    const ids = new Set(ns.map((n) => n.id));
    return { nodes: ns, edges: edges.filter((e) => e.selected || ids.has(e.source) || ids.has(e.target)) };
  }, []);

  const addNode = useCallback((kind, position, from) => {
    const node = { ...newNode(kind, position), selected: true };
    apply((f) => ({
      nodes: [...f.nodes.map((n) => (n.selected ? { ...n, selected: false } : n)), node],
      edges: from ? connect(f.edges, from.nodeId, from.handleId, node.id) : f.edges,
    }));
    return node;
  }, [apply]);

  const freeSpot = (pos) => {
    const taken = (p) => flowRef.current.nodes.some((n) => Math.abs(n.position.x - p.x) < NODE_WIDTH && Math.abs(n.position.y - p.y) < 90);
    const p = { ...pos };
    while (taken(p)) p.x += NODE_WIDTH + 40;
    return p;
  };

  const addFromPalette = useCallback((kind) => {
    const { nodes, edges } = flowRef.current;
    const selected = nodes.filter((n) => n.selected);
    if (selected.length === 1) {
      const src = selected[0];
      const outs = outputsOf(src);
      const i = outs.findIndex((o) => !edges.some((e) => e.source === src.id && e.sourceHandle === o.id));
      if (i >= 0) {
        const offset = (i - (outs.length - 1) / 2) * (NODE_WIDTH + 40);
        const pos = freeSpot({ x: src.position.x + offset, y: src.position.y + (src.measured?.height ?? 120) + 72 });
        addNode(kind, pos, { nodeId: src.id, handleId: outs[i].id });
        return;
      }
    }
    const box = canvasRef.current.getBoundingClientRect();
    const c = rf.screenToFlowPosition({ x: box.left + box.width / 2, y: box.top + box.height / 2 });
    addNode(kind, freeSpot({ x: c.x - NODE_WIDTH / 2, y: c.y - 50 }));
  }, [addNode, rf]);

  const insertOnEdge = useCallback((edgeId, kind) => {
    const f = flowRef.current;
    const edge = f.edges.find((e) => e.id === edgeId);
    if (!edge) return;
    const target = f.nodes.find((n) => n.id === edge.target);
    const node = { ...newNode(kind, { ...target.position }), selected: true };
    const outs = outputsOf(node);
    const below = descendants(f.edges, target.id);
    const shift = 210 + (outs.length > 1 ? 50 : 0);
    apply(() => ({
      nodes: [
        ...f.nodes.map((n) => {
          const moved = below.has(n.id) ? { ...n, position: { ...n.position, y: n.position.y + shift } } : n;
          return n.selected ? { ...moved, selected: false } : moved;
        }),
        node,
      ],
      edges: [
        ...f.edges.filter((e) => e.id !== edgeId),
        newEdge(edge.source, edge.sourceHandle, node.id),
        ...(outs.length ? [newEdge(node.id, outs[0].id, edge.target)] : []),
      ],
    }));
  }, [apply]);

  const remove = useCallback((ids) => {
    const set = new Set(ids.filter((nid) => flowRef.current.nodes.find((n) => n.id === nid)?.type !== 'trigger'));
    if (!set.size) return;
    apply((f) => ({ nodes: f.nodes.filter((n) => !set.has(n.id)), edges: f.edges.filter((e) => !set.has(e.source) && !set.has(e.target)) }));
  }, [apply]);

  const removeEdge = useCallback((edgeId) => apply((f) => ({ ...f, edges: f.edges.filter((e) => e.id !== edgeId) })), [apply]);

  const duplicate = useCallback((ids) => {
    const f = flowRef.current;
    const originals = f.nodes.filter((n) => ids.includes(n.id) && n.type !== 'trigger');
    if (!originals.length) return;
    const map = {};
    const copies = originals.map((n) => {
      const c = newNode(n.type, { x: n.position.x + 48, y: n.position.y + 64 }, structuredClone(n.data));
      c.data.name = `${n.data.name} (copy)`;
      c.selected = true;
      map[n.id] = c.id;
      return c;
    });
    const edges = f.edges.filter((e) => map[e.source] && map[e.target]).map((e) => newEdge(map[e.source], e.sourceHandle, map[e.target]));
    apply(() => ({ nodes: [...f.nodes.map((n) => (n.selected ? { ...n, selected: false } : n)), ...copies], edges: [...f.edges, ...edges] }));
  }, [apply]);

  const updateNodeData = useCallback((nodeId, patch, key = `data-${nodeId}`) => {
    apply((f) => {
      const nodes = f.nodes.map((n) => (n.id === nodeId ? { ...n, data: { ...n.data, ...patch } } : n));
      const node = nodes.find((n) => n.id === nodeId);
      const valid = new Set(outputsOf(node).map((o) => o.id));
      const edges = f.edges.filter((e) => e.source !== nodeId || valid.has(e.sourceHandle));
      return { nodes, edges };
    }, { key });
  }, [apply]);

  const tidy = useCallback(() => {
    apply((f) => ({ ...f, nodes: layout(f.nodes, f.edges) }));
    setTimeout(() => rf.fitView({ padding: 0.15, duration: 400, maxZoom: 1 }), 30);
  }, [apply, rf]);

  const declareWinner = useCallback((nodeId, channelId, variantId) => {
    const node = flowRef.current.nodes.find((n) => n.id === nodeId);
    const m = node.data.message;
    const winners = { ...m.testing.winners, [channelId]: variantId };
    updateNodeData(nodeId, { message: { ...m, testing: { ...m.testing, winners } } }, null);
    notify(variantId ? 'Winner picked: everyone now gets that variant' : 'Test resumed');
  }, [updateNodeData, notify]);

  const openMessage = useCallback((nodeId, opts = {}) => setEditor({ nodeId, opts }), []);

  useEffect(() => {
    const onKey = (e) => {
      if (document.querySelector('#civiautomate .ca-overlay') || e.target.closest?.('input, textarea, select, [contenteditable]')) return;
      const mod = e.metaKey || e.ctrlKey;
      const k = e.key.toLowerCase();
      if (mod && k === 'z') {
        e.preventDefault();
        e.shiftKey ? redo() : undo();
      }
      else if (mod && k === 'y') {
        e.preventDefault();
        redo();
      }
      else if (mod && k === 'd') {
        e.preventDefault();
        duplicate(flowRef.current.nodes.filter((n) => n.selected).map((n) => n.id));
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [undo, redo, duplicate]);

  const stats = useMemo(() => {
    if (mode !== 'results' || !automation) return null;
    const s = simulate({ ...automation, nodes: flow.nodes, edges: flow.edges }, range);
    s.maxEdge = Math.max(1, ...Object.values(s.edges));
    return s;
  }, [mode, range, flow.nodes, flow.edges, automation?.dailyEntries]);

  const connected = useMemo(() => {
    const m = new Map();
    flow.edges.forEach((e) => {
      if (!m.has(e.source)) m.set(e.source, new Set());
      m.get(e.source).add(e.sourceHandle);
    });
    return m;
  }, [flow.edges]);

  const targets = useMemo(() => new Set(flow.edges.map((e) => e.target)), [flow.edges]);

  const selected = flow.nodes.filter((n) => n.selected);
  const names = useMemo(() => Object.fromEntries(automations.map((a) => [a.id, a.name])), [automations]);

  const ctx = useMemo(() => ({
    mode,
    stats,
    connected,
    targets,
    dropEdge,
    multiSelect: selected.length > 1,
    automationName: (aid) => names[aid],
    openMessage,
    duplicate,
    remove,
    removeEdge,
    insertOnEdge: (edgeId, e) => setPicker({ x: e.clientX + 12, y: e.clientY - 20, edgeId }),
    addAfter: (nodeId, handleId, e) => {
      const p = rf.screenToFlowPosition({ x: e.clientX, y: e.clientY });
      setPicker({ x: e.clientX + 12, y: e.clientY + 8, from: { nodeId, handleId }, flowPos: { x: p.x, y: p.y + 72 } });
    },
  }), [mode, stats, connected, targets, dropEdge, selected.length > 1, names, openMessage, duplicate, remove, removeEdge, rf]);

  const displayEdges = useMemo(() => flow.edges.map((e) => ({ ...e, type: 'path', markerEnd: MARKER })), [flow.edges]);

  if (!automation) {
    return html`<div className="ca-page"><${Empty} title="Automation not found"><${Button} icon=${ArrowLeft} onClick=${onBack}>Back to automations<//><//></div>`;
  }

  const clearDrop = () => {
    setDropEdge(null);
    setDropPreview(null);
  };
  const onDragOver = (e) => {
    if (!e.dataTransfer.types.includes(DRAG_TYPE)) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    const hit = edgeAt(e.clientX, e.clientY);
    if (hit !== dropEdge) setDropEdge(hit);
    const p = rf.screenToFlowPosition({ x: e.clientX, y: e.clientY });
    showPreview(hit ? null : findAnchor(rf, flowRef.current, p), p);
  };
  const onDrop = (e) => {
    const kind = e.dataTransfer.getData(DRAG_TYPE);
    clearDrop();
    if (!kind) return;
    e.preventDefault();
    const hit = edgeAt(e.clientX, e.clientY);
    if (hit) {
      insertOnEdge(hit, kind);
      return;
    }
    const p = rf.screenToFlowPosition({ x: e.clientX, y: e.clientY });
    const anchor = findAnchor(rf, flowRef.current, p);
    // Line up with the output when close, so the new path is straight.
    const x = anchor && Math.abs(p.x - anchor.x) < 80 ? anchor.x : p.x;
    addNode(kind, { x: x - NODE_WIDTH / 2, y: p.y - 16 }, anchor ? { nodeId: anchor.nodeId, handleId: anchor.handleId } : undefined);
  };

  const onPick = (kind) => {
    if (picker.edgeId) insertOnEdge(picker.edgeId, kind);
    else addNode(kind, freeSpot({ x: picker.flowPos.x - NODE_WIDTH / 2, y: picker.flowPos.y }), picker.from);
    setPicker(null);
  };

  const editorNode = editor && flow.nodes.find((n) => n.id === editor.nodeId);
  const build = mode === 'build';
  const h = history.current;

  return html`
    <${BuilderCtx.Provider} value=${ctx}>
    <${SearchEditorHost} notify=${notify}>
      <div className=${cx('ca-builder', !build && 'is-results', selected.length === 1 && 'has-inspector', connecting && 'is-connecting')}>
        <header className="ca-topbar">
          <${IconButton} icon=${ArrowLeft} label="Back to automations" onClick=${onBack} />
          <div className="ca-topbar__title">
            <input className="ca-inlineinput ca-inlineinput--title" value=${automation.name} aria-label="Automation name" onChange=${(e) => updateAutomation(id, { name: e.target.value })} />
            <div className="ca-topbar__meta">
              <${StatusBadge} status=${automation.status} />
              <span>${entityLabel(automation.entity)} automation</span>
              <span>Saved ${timeAgo(automation.updatedAt)}</span>
            </div>
          </div>
          <${Segmented}
            className="ca-topbar__mode"
            value=${mode}
            onChange=${(m) => { setMode(m); setPicker(null); }}
            options=${[{ value: 'build', label: 'Build', icon: Pencil }, { value: 'results', label: 'Results', icon: ChartColumn }]}
          />
          <div className="ca-topbar__actions">
            ${!build ? html`<${Select} className="ca-select--compact" value=${range} options=${RANGES.map((r) => ({ value: r.id, label: r.label }))} onChange=${setRange} />` : null}
            <${Button} variant="ghost" icon=${Settings} onClick=${() => setShowSettings(true)}>Settings<//>
            ${automation.status === 'active'
              ? html`<${Button} icon=${Pause} onClick=${() => { updateAutomation(id, { status: 'paused' }); notify('Automation paused. Contacts wait where they are.'); }}>Pause<//>`
              : html`<${Button} variant="primary" icon=${Play} onClick=${() => { updateAutomation(id, { status: 'active' }); notify('Automation is live'); }}>${automation.status === 'paused' ? 'Resume' : 'Activate'}<//>`}
          </div>
        </header>

        ${build ? html`<${Palette} onAdd=${addFromPalette} />` : null}

        <div className="ca-canvas" ref=${canvasRef} onDragOver=${onDragOver} onDrop=${onDrop} onDragLeave=${(e) => !e.currentTarget.contains(e.relatedTarget) && clearDrop()}>
          <${ReactFlow}
            nodes=${flow.nodes}
            edges=${displayEdges}
            nodeTypes=${nodeTypes}
            edgeTypes=${edgeTypes}
            onNodesChange=${onNodesChange}
            onEdgesChange=${onEdgesChange}
            onConnect=${onConnect}
            onConnectEnd=${onConnectEnd}
            isValidConnection=${isValidConnection}
            onNodeDragStart=${onNodeDragStart}
            onNodeDrag=${onNodeDrag}
            onNodeDragStop=${onNodeDragStop}
            onConnectStart=${() => setConnecting(true)}
            onNodeDoubleClick=${(e, n) => n.type === 'message' && build && openMessage(n.id)}
            onBeforeDelete=${onBeforeDelete}
            onPaneClick=${() => setPicker(null)}
            nodesConnectable=${build}
            edgesFocusable=${build}
            deleteKeyCode=${build ? ['Backspace', 'Delete'] : null}
            connectionLineType=${ConnectionLineType.SmoothStep}
            connectionLineStyle=${{ stroke: '#3e63dd', strokeWidth: 2 }}
            connectionRadius=${32}
            snapToGrid=${true}
            snapGrid=${[8, 8]}
            fitView=${true}
            fitViewOptions=${{ padding: 0.15, maxZoom: 1 }}
            minZoom=${0.2}
            maxZoom=${1.75}
            connectOnClick=${false}
            proOptions=${{ hideAttribution: true }}
          >
            <${Background} variant=${BackgroundVariant.Dots} gap=${20} size=${1.3} color="#c9ced6" />
            <${MiniMap} pannable=${true} zoomable=${true} nodeColor=${(n) => colorOf(n.type)} nodeBorderRadius=${6} maskColor="rgba(241, 243, 246, 0.72)" />
            <${Panel} position="bottom-left">
              <${CanvasControls} onTidy=${build ? tidy : null} onUndo=${undo} onRedo=${redo} canUndo=${h.past.length > 0} canRedo=${h.future.length > 0} />
            <//>
            ${!build && stats ? html`<${Panel} position="top-center"><${KpiBar} totals=${stats.totals} /><//>` : null}
            ${build && flow.nodes.length === 1 ? html`
              <${Panel} position="top-center"><div className="ca-hint">Drag a block from the left and drop it just below the entry, or click + under the entry.</div><//>` : null}
          <//>
          <${DropPreview} preview=${dropPreview} />
        </div>

        ${selected.length === 1 ? html`
          <${Inspector}
            key=${selected[0].id}
            node=${selected[0]}
            mode=${mode}
            stats=${stats}
            automations=${automations}
            currentId=${id}
            onChange=${updateNodeData}
            onClose=${() => apply((f) => ({ ...f, nodes: f.nodes.map((n) => (n.selected ? { ...n, selected: false } : n)) }), { record: false })}
            onDuplicate=${duplicate}
            onDelete=${remove}
            openMessage=${openMessage}
            onDeclareWinner=${declareWinner}
          />` : null}
      </div>
      ${picker ? html`<${BlockPicker} at=${picker} onPick=${onPick} onClose=${() => setPicker(null)} />` : null}
      ${editorNode ? html`
        <${MessageEditor}
          key=${editorNode.id}
          node=${editorNode}
          opts=${editor.opts}
          settings=${automation.settings}
          onSave=${(draft) => { updateNodeData(editorNode.id, draft, null); setEditor(null); notify('Message saved'); }}
          onClose=${() => setEditor(null)}
        />` : null}
      ${showSettings ? html`<${SettingsDrawer} automation=${automation} onChange=${(patch) => updateAutomation(id, patch)} onClose=${() => setShowSettings(false)} />` : null}
      <${Toast} toast=${toast} />
    <//>
    <//>`;
}

export function Builder(props) {
  return html`<${ReactFlowProvider}><${BuilderInner} ...${props} /><//>`;
}
