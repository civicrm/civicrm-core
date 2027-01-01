import { React } from '../lib/vendor.js';
import { sampleAutomations, defaultSettings, SAMPLE_ORDER } from './samples.js';
import { newNode } from './blocks.js';
import { resetSearches } from './searches.js';
import { withAllChannels } from './message.js';
import { clone, uid } from './util.js';

// Prototype only: automations live in this browser's localStorage.
const KEY = 'civiautomate.demo.v2';
const listeners = new Set();

// Automations saved before the priority order existed had a fixed level.
const legacyRank = (p) => (typeof p === 'number' ? (p >= 7 ? 0 : p >= 5 ? 1 : 2) : { high: 0, normal: 1, low: 2 }[p] ?? 1);

// Keep the priority order in step with the automations: drop deleted ones and
// add new ones at the bottom.
function withOrder(s) {
  const ids = new Set(s.automations.map((a) => a.id));
  const order = s.order.filter((id) => ids.has(id));
  s.automations.forEach((a) => !order.includes(a.id) && order.push(a.id));
  return { ...s, order };
}

function load() {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY));
    if (saved?.automations?.length) {
      const automations = saved.automations.map((a) => ({
        ...a,
        nodes: a.nodes.map((n) => (n.type === 'message' ? { ...n, data: { ...n.data, message: withAllChannels(n.data.message) } } : n)),
      }));
      const order = saved.order ?? [...automations].sort((a, b) => legacyRank(a.settings.priority) - legacyRank(b.settings.priority)).map((a) => a.id);
      return withOrder({ automations, order });
    }
  }
  catch (e) {
    // Fall through to sample data.
  }
  return withOrder({ automations: sampleAutomations(), order: SAMPLE_ORDER });
}

let state = load();

function strip(a) {
  return {
    ...a,
    nodes: a.nodes.map(({ selected, dragging, ...n }) => n),
    edges: a.edges.map(({ selected, ...e }) => e),
  };
}

function set(next) {
  state = withOrder({ ...state, ...next });
  try {
    localStorage.setItem(KEY, JSON.stringify(state));
  }
  catch (e) {
    // Storage full or blocked; keep working in memory.
  }
  listeners.forEach((fn) => fn());
}

const subscribe = (fn) => {
  listeners.add(fn);
  return () => listeners.delete(fn);
};

export const useAutomations = () => React.useSyncExternalStore(subscribe, () => state.automations);

export const getAutomation = (id) => state.automations.find((a) => a.id === id);

// Automation ids, highest priority first.
export const usePriorityOrder = () => React.useSyncExternalStore(subscribe, () => state.order);

export const setPriorityOrder = (order) => set({ order });

export function saveAutomation(a) {
  set({ automations: state.automations.map((x) => (x.id === a.id ? strip({ ...a, updatedAt: Date.now() }) : x)) });
}

export function createAutomation({ name, entity, template }) {
  const source = template !== 'blank' && sampleAutomations().find((a) => a.id === template);
  const a = source
    ? { ...clone(source), id: uid('a'), name, entity, status: 'draft', dailyEntries: 0, updatedAt: Date.now() }
    : {
      id: uid('a'),
      name,
      entity,
      status: 'draft',
      dailyEntries: 0,
      updatedAt: Date.now(),
      settings: defaultSettings(),
      nodes: [newNode('trigger', { x: 0, y: 0 }, { name: 'Entry', entity })],
      edges: [],
    };
  if (source) {
    const trigger = a.nodes.find((n) => n.type === 'trigger');
    trigger.data.entity = entity;
  }
  set({ automations: [a, ...state.automations] });
  return a.id;
}

export function duplicateAutomation(id) {
  const src = getAutomation(id);
  const copy = { ...clone(src), id: uid('a'), name: `${src.name} (copy)`, status: 'draft', dailyEntries: 0, updatedAt: Date.now() };
  const i = state.automations.indexOf(src);
  const list = [...state.automations];
  list.splice(i + 1, 0, copy);
  const order = [...state.order];
  order.splice(order.indexOf(id) + 1, 0, copy.id);
  set({ automations: list, order });
}

export function updateAutomation(id, patch) {
  set({ automations: state.automations.map((a) => (a.id === id ? { ...a, ...patch, updatedAt: Date.now() } : a)) });
}

export function deleteAutomation(id) {
  set({ automations: state.automations.filter((a) => a.id !== id) });
}

export function resetDemo() {
  resetSearches();
  set({ automations: sampleAutomations(), order: SAMPLE_ORDER });
}
