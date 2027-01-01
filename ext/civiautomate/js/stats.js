// Synthetic but internally consistent results: counts flow from the entry block
// down every connected path, so splits and re-joins add up.
import { outputsOf } from './blocks.js';
import { enabledChannels } from './message.js';
import { rng, between, confidence } from './util.js';

export const RANGES = [
  { id: '7d', label: 'Last 7 days', days: 7 },
  { id: '30d', label: 'Last 30 days', days: 30 },
  { id: '90d', label: 'Last 90 days', days: 90 },
  { id: 'all', label: 'All time', days: 400 },
];

const RATES = {
  email: { opens: 0.41, clicks: 0.048, conversions: 0.013 },
  sms: { opens: 0.96, clicks: 0.094, conversions: 0.021 },
  inapp: { opens: 0.58, clicks: 0.07, conversions: 0.016 },
  whatsapp: { opens: 0.82, clicks: 0.12, conversions: 0.018 },
  mail: { opens: 0, clicks: 0, conversions: 0.026 },
};

const toDays = (amount, unit) => amount * ({ minutes: 1 / 1440, hours: 1 / 24, days: 1, weeks: 7 }[unit] ?? 1);

function waitDays(node) {
  const d = node.data;
  if (node.type === 'delay') {
    if (d.mode === 'duration') return toDays(d.amount, d.unit);
    return d.mode === 'weekday' ? 3.5 : 15;
  }
  return toDays(d.amount, d.unit);
}

function topoOrder(nodes, edges) {
  const indeg = Object.fromEntries(nodes.map((n) => [n.id, 0]));
  edges.forEach((e) => (indeg[e.target] = (indeg[e.target] ?? 0) + 1));
  const queue = nodes.filter((n) => !indeg[n.id]);
  const order = [];
  while (queue.length) {
    const n = queue.shift();
    order.push(n);
    for (const e of edges.filter((x) => x.source === n.id)) {
      if (--indeg[e.target] === 0) queue.push(nodes.find((x) => x.id === e.target));
    }
  }
  return order.filter(Boolean);
}

function messageStats(node, n, seed) {
  const m = node.data.message;
  const t = m.testing;
  const held = t.holdout ? Math.round((n * t.holdoutPct) / 100) : 0;
  let remaining = n - held;
  const channels = enabledChannels(m).map((c, i, all) => {
    const share = i === all.length - 1 ? 0.92 : i === 0 ? 0.86 : 0.7;
    const pool = Math.round(remaining * share);
    remaining -= pool;
    const base = RATES[c.id];
    const variants = c.variants.map((v) => {
      const r = rng(seed + v.id);
      const sent = Math.round((pool * v.weight) / 100);
      const k = between(r, 0.8, 1.25);
      return {
        id: v.id,
        letter: v.letter,
        sent,
        opens: Math.round(sent * base.opens * between(r, 0.85, 1.15)),
        clicks: Math.round(sent * base.clicks * k),
        conversions: Math.round(sent * base.conversions * k * between(r, 0.9, 1.1)),
      };
    });
    const metric = t.metric === 'search' ? 'conversions' : t.metric;
    const metricKey = c.id === 'mail' ? 'conversions' : metric;
    let winnerId = null;
    let conf = 0;
    if (variants.length > 1) {
      const ranked = [...variants].sort((a, b) => b[metricKey] / (b.sent || 1) - a[metricKey] / (a.sent || 1));
      const [best, next] = ranked;
      conf = confidence(next[metricKey], next.sent, best[metricKey], best.sent);
      const enough = variants.every((v) => v.sent >= t.minSample);
      if (t.winner === 'auto' && enough && conf >= t.confidence / 100) winnerId = best.id;
      if (t.winners?.[c.id]) winnerId = t.winners[c.id];
      variants.forEach((v) => (v.leading = v.id === best.id));
    }
    return { id: c.id, pool, variants, metricKey, conf, winnerId };
  });
  const sum = (key) => channels.reduce((s, c) => s + c.variants.reduce((x, v) => x + v[key], 0), 0);
  return {
    held,
    unreachable: remaining,
    sent: sum('sent'),
    opens: sum('opens'),
    clicks: sum('clicks'),
    conversions: sum('conversions'),
    channels,
  };
}

export function simulate(automation, rangeId) {
  const range = RANGES.find((r) => r.id === rangeId) ?? RANGES[1];
  const seed = automation.id + range.id;
  const r = rng(seed);
  const entered = Math.round((automation.dailyEntries || 0) * range.days * between(r, 0.92, 1.08));
  const nodes = {};
  const edges = {};
  const inflow = {};
  const totals = { entered, active: 0, completed: 0, exitedEarly: 0, conversions: 0, revenue: 0 };

  for (const node of topoOrder(automation.nodes, automation.edges)) {
    const nr = rng(seed + node.id);
    const n = node.type === 'trigger' ? entered : inflow[node.id] || 0;
    const stat = { entered: n, waiting: 0, exited: 0, failed: 0, outputs: {} };
    const outs = outputsOf(node);

    if (node.type === 'message') {
      stat.waiting = Math.round(n * 0.012);
      stat.message = messageStats(node, n - stat.waiting, seed + node.id);
      totals.conversions += stat.message.conversions;
      stat.outputs.out = n - stat.waiting;
    }
    else if (['delay', 'waitEvent', 'waitUntil'].includes(node.type)) {
      stat.waiting = Math.round(n * Math.min(0.85, (waitDays(node) / range.days) * 0.7));
      const done = n - stat.waiting;
      if (node.type === 'delay') {
        stat.outputs.out = done;
      }
      else {
        const yes = Math.round(done * between(nr, 0.12, 0.34));
        stat.outputs[outs[0].id] = yes;
        stat.outputs[outs[1].id] = done - yes;
      }
    }
    else if (node.type === 'split' || node.type === 'random') {
      let left = n;
      outs.forEach((o, i) => {
        let share;
        if (node.type === 'random') {
          share = node.data.paths[i].weight / 100;
        }
        else {
          share = i === outs.length - 1 ? 1 : between(nr, 0.15, 0.45);
        }
        const c = i === outs.length - 1 ? left : Math.min(left, Math.round(n * share));
        stat.outputs[o.id] = c;
        left -= c;
      });
    }
    else if (node.type === 'exit') {
      stat.exited = n;
    }
    else {
      stat.failed = Math.round(n * 0.003);
      outs.forEach((o) => (stat.outputs[o.id] = n - stat.failed));
      if (!outs.length) stat.exited = n;
    }

    for (const o of outs) {
      const count = stat.outputs[o.id] ?? 0;
      const edge = automation.edges.find((e) => e.source === node.id && e.sourceHandle === o.id);
      if (edge) {
        edges[edge.id] = count;
        inflow[edge.target] = (inflow[edge.target] || 0) + count;
      }
      else {
        stat.exited += count;
      }
    }
    totals.active += stat.waiting;
    totals.completed += stat.exited;
    nodes[node.id] = stat;
  }
  totals.exitedEarly = Math.round(entered * between(r, 0.02, 0.05));
  totals.completed = Math.max(0, totals.completed - totals.exitedEarly);
  totals.revenue = totals.conversions * between(r, 28, 46);
  totals.spark = Array.from({ length: 14 }, () => between(r, 0.6, 1.2) * (automation.dailyEntries || 0));
  return { nodes, edges, totals };
}
