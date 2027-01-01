// Condition trees for the simplified search editor: operators, plain-English
// descriptions, immutable tree edits and the fake count estimator.
import { FIELDS, POPULATION, NOUNS, DEFAULT_FIELD } from './search-fields.js';
import { uid, rng, between } from './util.js';

export const OPERATORS = {
  text: [['=', 'is'], ['!=', 'is not'], ['CONTAINS', 'contains'], ['STARTS', 'starts with'], ['EMPTY', 'is empty'], ['NOT_EMPTY', 'is not empty']],
  number: [['>', 'is more than'], ['>=', 'is at least'], ['<', 'is less than'], ['<=', 'is at most'], ['=', 'is exactly'], ['BETWEEN', 'is between']],
  date: [['LAST', 'is in the last'], ['OLDER', 'is more than'], ['THIS_YEAR', 'is this year'], ['LAST_YEAR', 'is last year'], ['AFTER', 'is after'], ['BEFORE', 'is before'], ['EMPTY', 'is empty']],
  bool: [['YES', 'is yes'], ['NO', 'is no']],
  options: [['IN', 'is any of'], ['NOT_IN', 'is none of']],
  group: [['IN', 'is in any of'], ['NOT_IN', 'is in none of']],
};

export const operatorsFor = (field) => OPERATORS[field.type === 'money' ? 'number' : field.type];

export const UNITS = [['days', 'days'], ['weeks', 'weeks'], ['months', 'months'], ['years', 'years']];
const DAYS_PER = { days: 1, weeks: 7, months: 30.4, years: 365 };

export function defaultValue(field, op) {
  if (field.type === 'number' || field.type === 'money') return op === 'BETWEEN' ? [0, 100] : field.type === 'money' ? 50 : 1;
  if (field.type === 'date') return op === 'LAST' || op === 'OLDER' ? { n: 30, unit: 'days' } : '2026-01-01';
  if (field.type === 'options' || field.type === 'group') return [];
  return '';
}

export function newCondition(entity, fieldId = DEFAULT_FIELD[entity]) {
  const field = FIELDS[fieldId];
  const op = operatorsFor(field)[0][0];
  return { id: uid('c'), kind: 'cond', field: fieldId, op, value: defaultValue(field, op) };
}

export const newGroup = (op, children = []) => ({ id: uid('g'), kind: 'group', op, children });

// ---------- Counting ----------

const clamp = (x) => Math.max(0, Math.min(1, x));
const daysSince = (iso) => Math.max(0, (Date.now() - new Date(`${iso}T00:00:00`).getTime()) / 86400000);
const dayOfYear = () => {
  const now = new Date();
  return (now - new Date(now.getFullYear(), 0, 1)) / 86400000;
};

function conditionShare(c) {
  const f = FIELDS[c.field];
  const v = c.value;
  if (f.type === 'bool') return c.op === 'YES' ? f.rate : 1 - f.rate;
  if (f.type === 'options' || f.type === 'group') {
    if (!v?.length) return 1;
    const s = clamp(v.reduce((t, x) => t + (f.options.find((o) => o[0] === x)?.[1] ?? 0), 0));
    return c.op === 'IN' ? s : 1 - s;
  }
  if (f.type === 'number' || f.type === 'money') {
    // Share with a value above x: a lump at zero, then an exponential tail.
    const above = (x) => (x < 0 ? 1 : (1 - f.zero) * Math.exp(-x / f.mean));
    const n = Number(v) || 0;
    switch (c.op) {
      case '>': return above(n);
      case '>=': return n <= 0 ? 1 : above(n * 0.97);
      case '<': return n <= 0 ? 0 : 1 - above(n * 0.97);
      case '<=': return 1 - above(n);
      case '=': return n === 0 ? f.zero : clamp(above(n * 0.9) - above(n * 1.1));
      case 'BETWEEN': {
        const [a, b] = [Number(v[0]) || 0, Number(v[1]) || 0];
        return b < a ? 0 : clamp((a <= 0 ? 1 : above(a)) - above(b));
      }
      default: return 1;
    }
  }
  if (f.type === 'date') {
    const within = (days) => f.coverage * (1 - Math.exp(-days / f.scale));
    const days = v?.n ? v.n * DAYS_PER[v.unit] : 0;
    switch (c.op) {
      case 'LAST': return within(days);
      case 'OLDER': return f.coverage - within(days);
      case 'THIS_YEAR': return within(dayOfYear());
      case 'LAST_YEAR': return within(dayOfYear() + 365) - within(dayOfYear());
      case 'AFTER': return within(daysSince(v));
      case 'BEFORE': return f.coverage - within(daysSince(v));
      case 'EMPTY': return 1 - f.coverage;
      default: return 1;
    }
  }
  const len = (v || '').trim().length;
  switch (c.op) {
    case '=': return len ? 0.0004 : 1;
    case '!=': return len ? 0.9996 : 1;
    case 'CONTAINS': return len ? clamp(0.3 / (len + 1)) : 1;
    case 'STARTS': return len ? clamp(0.2 / (len + 1)) : 1;
    case 'EMPTY': return f.empty;
    default: return 1 - f.empty;
  }
}

// Conditions are treated as independent: good enough for a demo.
export function share(node) {
  if (node.kind === 'cond') return conditionShare(node);
  const parts = node.children.map(share);
  if (!parts.length) return 1;
  return node.op === 'AND' ? parts.reduce((a, b) => a * b, 1) : 1 - parts.reduce((a, b) => a * (1 - b), 1);
}

export const exactCount = (entity, tree) => Math.round(POPULATION[entity] * share(tree));

export function roundSig(n, digits = 3) {
  if (n < 1000) return Math.round(n);
  const p = 10 ** (Math.floor(Math.log10(n)) - digits + 1);
  return Math.round(n / p) * p;
}

export function compact(n) {
  if (n >= 1e6) return `${(n / 1e6).toFixed(n >= 1e7 ? 0 : 1)}M`;
  if (n >= 1e4) return `${Math.round(n / 1e3)}k`;
  if (n >= 1e3) return `${(n / 1e3).toFixed(1)}k`;
  return String(Math.round(n));
}

// What a 2% random sample would report: the true count plus sampling noise.
export function estimate(entity, tree) {
  const population = POPULATION[entity];
  const p = share(tree);
  const sample = Math.round(population * 0.02);
  const se = Math.sqrt(Math.max(p * (1 - p), 1e-6) / sample) * population;
  const r = rng(JSON.stringify(tree));
  const exact = Math.round(population * p);
  const value = Math.max(0, exact + between(r, -0.9, 0.9) * se);
  return { population, sample, share: p, exact, value: roundSig(value), margin: roundSig(1.96 * se, 2) };
}

// Per-row figures: in an "all of" group, how many remain after each row (a
// funnel); in an "any of" group, how many each row matches on its own.
export function annotate(entity, tree) {
  const out = new Map();
  const population = POPULATION[entity];
  const walk = (group, context) => {
    let running = context;
    for (const child of group.children) {
      const s = share(child);
      if (group.op === 'AND') {
        out.set(child.id, { count: population * running * s, removed: 1 - s, mode: 'and' });
        if (child.kind === 'group') walk(child, running);
        running *= s;
      }
      else {
        out.set(child.id, { count: population * context * s, removed: null, mode: 'or' });
        if (child.kind === 'group') walk(child, context);
      }
    }
  };
  walk(tree, 1);
  return out;
}

// ---------- Descriptions ----------

const money = (n) => `$${Number(n || 0).toLocaleString('en-US')}`;

export function valueText(c) {
  const f = FIELDS[c.field];
  const v = c.value;
  if (f.type === 'options' || f.type === 'group') return v.length ? v.join(', ') : '…';
  if (f.type === 'number' || f.type === 'money') {
    const fmt = f.type === 'money' ? money : (x) => Number(x || 0).toLocaleString('en-US');
    return c.op === 'BETWEEN' ? `${fmt(v[0])} and ${fmt(v[1])}` : fmt(v);
  }
  if (f.type === 'date') {
    if (c.op === 'LAST') return `${v.n} ${v.unit}`;
    if (c.op === 'OLDER') return `${v.n} ${v.unit} ago`;
    if (c.op === 'AFTER' || c.op === 'BEFORE') return new Date(`${v}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    return '';
  }
  if (f.type === 'text' && !['EMPTY', 'NOT_EMPTY'].includes(c.op)) return `"${v || '…'}"`;
  return '';
}

export function describeCondition(c) {
  const f = FIELDS[c.field];
  if (f.type === 'bool') return `${f.label}: ${c.op === 'YES' ? 'yes' : 'no'}`;
  const op = operatorsFor(f).find((o) => o[0] === c.op)?.[1] ?? c.op;
  return [f.label, op, valueText(c)].filter(Boolean).join(' ');
}

const lowerFirst = (text) => text.charAt(0).toLowerCase() + text.slice(1);

function describeNode(node, top) {
  if (node.kind === 'cond') return lowerFirst(describeCondition(node));
  const parts = node.children.map((c) => describeNode(c, false)).filter(Boolean);
  if (!parts.length) return '';
  const joined = parts.join(node.op === 'AND' ? ' and ' : ' or ');
  return top || parts.length === 1 ? joined : `(${joined})`;
}

export function describe(entity, tree) {
  const body = describeNode(tree, true);
  const noun = NOUNS[entity][1];
  return body ? `${noun.charAt(0).toUpperCase() + noun.slice(1)} where ${body}` : `All ${noun}`;
}

export const countLeaves = (node) => (node.kind === 'cond' ? 1 : node.children.reduce((n, c) => n + countLeaves(c), 0));

// ---------- Tree edits (all return a new tree) ----------

const withChildren = (g, children) => ({ ...g, children });

function mapGroups(node, fn) {
  if (node.kind !== 'group') return node;
  return fn(withChildren(node, node.children.map((c) => mapGroups(c, fn))));
}

export function findNode(node, id) {
  if (node.id === id) return node;
  if (node.kind !== 'group') return null;
  for (const c of node.children) {
    const hit = findNode(c, id);
    if (hit) return hit;
  }
  return null;
}

export function findParent(node, id) {
  if (node.kind !== 'group') return null;
  const index = node.children.findIndex((c) => c.id === id);
  if (index >= 0) return { parent: node, index };
  for (const c of node.children) {
    const hit = findParent(c, id);
    if (hit) return hit;
  }
  return null;
}

export function subtreeIds(node) {
  const ids = new Set([node.id]);
  if (node.kind === 'group') node.children.forEach((c) => subtreeIds(c).forEach((x) => ids.add(x)));
  return ids;
}

// Drop empty groups (except the root).
function prune(node) {
  if (node.kind !== 'group') return node;
  return withChildren(node, node.children.map((c) => prune(c)).filter((c) => c.kind !== 'group' || c.children.length));
}

export function updateNode(tree, id, patch) {
  if (tree.id === id) return { ...tree, ...patch };
  return mapGroups(tree, (g) => withChildren(g, g.children.map((c) => (c.id === id ? { ...c, ...patch } : c))));
}

export function removeNode(tree, id) {
  return prune(mapGroups(tree, (g) => withChildren(g, g.children.filter((c) => c.id !== id))));
}

// pos: before | after (sibling of target), start | end (inside target group),
// with (wrap target and node in a new group of the opposite kind).
export function insertNode(tree, targetId, pos, node) {
  if (pos === 'start' || pos === 'end') {
    return mapGroups(tree, (g) => (g.id === targetId ? withChildren(g, pos === 'start' ? [node, ...g.children] : [...g.children, node]) : g));
  }
  return mapGroups(tree, (g) => withChildren(g, g.children.flatMap((c) => {
    if (c.id !== targetId) return [c];
    if (pos === 'before') return [node, c];
    if (pos === 'after') return [c, node];
    return [newGroup(g.op === 'AND' ? 'OR' : 'AND', [c, node])];
  })));
}

export function moveNode(tree, dragId, targetId, pos) {
  const node = findNode(tree, dragId);
  if (!node || dragId === targetId || subtreeIds(node).has(targetId)) return tree;
  const without = mapGroups(tree, (g) => withChildren(g, g.children.filter((c) => c.id !== dragId)));
  return prune(insertNode(without, targetId, pos, node));
}

export function shiftNode(tree, id, delta) {
  const hit = findParent(tree, id);
  if (!hit) return tree;
  const { parent, index } = hit;
  const to = index + delta;
  if (to < 0 || to >= parent.children.length) return tree;
  const children = [...parent.children];
  [children[index], children[to]] = [children[to], children[index]];
  return updateNode(tree, parent.id, { children });
}

export function moveOut(tree, id) {
  const hit = findParent(tree, id);
  if (!hit || hit.parent.id === tree.id) return tree;
  return moveNode(tree, id, hit.parent.id, 'after');
}

export function wrapInGroup(tree, id) {
  const hit = findParent(tree, id);
  if (!hit) return tree;
  const node = hit.parent.children[hit.index];
  const children = [...hit.parent.children];
  children[hit.index] = newGroup(hit.parent.op === 'AND' ? 'OR' : 'AND', [node]);
  return updateNode(tree, hit.parent.id, { children });
}

export function ungroup(tree, id) {
  const hit = findParent(tree, id);
  if (!hit) return tree;
  const group = hit.parent.children[hit.index];
  const children = [...hit.parent.children];
  children.splice(hit.index, 1, ...group.children);
  return updateNode(tree, hit.parent.id, { children });
}

function cloneWithIds(node) {
  if (node.kind === 'cond') return { ...structuredClone(node), id: uid('c') };
  return { ...node, id: uid('g'), children: node.children.map(cloneWithIds) };
}

export const duplicateNode = (tree, id) => insertNode(tree, id, 'after', cloneWithIds(findNode(tree, id)));

// ---------- Sample records ----------

const FIRST = ['Alex', 'Priya', 'Jonas', 'Mei', 'Carlos', 'Fatima', 'Liam', 'Amara', 'Sofia', 'Kenji', 'Elena', 'Noah', 'Aisha', 'Mateo', 'Hannah', 'Ravi'];
const LAST = ['Rivera', 'Shah', 'Müller', 'Chen', 'García', 'Okafor', 'Murphy', 'Nwosu', 'Rossi', 'Tanaka', 'Novak', 'Smith', 'Haddad', 'López', 'Becker', 'Iyer'];
const COUNTRIES = ['United States', 'United Kingdom', 'Germany', 'Canada', 'Australia', 'India', 'Spain', 'Japan'];

export function sampleRows(entity, tree, count = 8) {
  const r = rng(`${entity}${JSON.stringify(tree)}`);
  const pick = (list) => list[Math.floor(r() * list.length)];
  const date = (maxDays) => new Date(Date.now() - r() * maxDays * 86400000).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  return Array.from({ length: count }, () => {
    const name = `${pick(FIRST)} ${pick(LAST)}`;
    if (entity === 'Contribution') return [name, date(60), money(Math.round(between(r, 5, 120))), pick(['Credit card', 'PayPal', 'Bank transfer'])];
    if (entity === 'ContributionRecur') return [name, money(Math.round(between(r, 3, 30))), pick(['In progress', 'Failing']), date(900)];
    return [name, pick(COUNTRIES), date(500), money(Math.round(between(r, 10, 900)))];
  });
}

export const SAMPLE_COLUMNS = {
  Contact: ['Name', 'Country', 'Last gift', 'Lifetime'],
  Contribution: ['Donor', 'Received', 'Amount', 'Method'],
  ContributionRecur: ['Donor', 'Amount', 'Status', 'Started'],
};
