export const uid = (prefix = 'n') => prefix + Math.random().toString(36).slice(2, 9);

export const cx = (...names) => names.filter(Boolean).join(' ');

export const clone = (value) => structuredClone(value);

export const fmt = (n) => Math.round(n).toLocaleString('en-US');

export const pct = (x, digits = 1) => (x * 100).toFixed(digits) + '%';

export const money = (n) => '$' + Math.round(n).toLocaleString('en-US');

export const plural = (n, one, many = one + 's') => `${n} ${n === 1 ? one : many}`;

export function hash(str) {
  let h = 2166136261;
  for (let i = 0; i < str.length; i++) {
    h ^= str.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  return h >>> 0;
}

// Small seeded PRNG (mulberry32) so fake stats stay stable between renders.
export function rng(seed) {
  let a = typeof seed === 'string' ? hash(seed) : seed;
  return () => {
    a |= 0;
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export const between = (r, min, max) => min + r() * (max - min);

export function timeAgo(ts) {
  const s = Math.max(1, Math.round((Date.now() - ts) / 1000));
  if (s < 60) return 'just now';
  const m = Math.round(s / 60);
  if (m < 60) return `${m} min ago`;
  const h = Math.round(m / 60);
  if (h < 24) return `${h} h ago`;
  const d = Math.round(h / 24);
  return d === 1 ? 'yesterday' : `${d} days ago`;
}

export const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

export function daysLabel(days) {
  const sorted = [...days].sort();
  if (sorted.length === 7) return 'every day';
  if (sorted.join() === '0,1,2,3,4') return 'Mon–Fri';
  if (sorted.join() === '5,6') return 'weekends';
  return sorted.map((d) => DAYS[d]).join(', ');
}

export function ordinal(n) {
  const s = ['th', 'st', 'nd', 'rd'];
  const v = n % 100;
  return n + (s[(v - 20) % 10] || s[v] || s[0]);
}

// Two-proportion z-test; returns confidence (0-1) that b differs from a.
export function confidence(convA, nA, convB, nB) {
  if (!nA || !nB) return 0;
  const pA = convA / nA;
  const pB = convB / nB;
  const p = (convA + convB) / (nA + nB);
  const se = Math.sqrt(p * (1 - p) * (1 / nA + 1 / nB));
  if (!se) return 0;
  const z = Math.abs(pB - pA) / se;
  return erf(z / Math.SQRT2);
}

function erf(x) {
  const t = 1 / (1 + 0.3275911 * x);
  const y = 1 - (((((1.061405429 * t - 1.453152027) * t) + 1.421413741) * t - 0.284496736) * t + 0.254829592) * t * Math.exp(-(x * x));
  return y;
}

// Spread 100 across n items as evenly as possible.
export function evenWeights(n) {
  const base = Math.floor(100 / n);
  return Array.from({ length: n }, (_, i) => base + (i < 100 - base * n ? 1 : 0));
}

// Set one weight and scale the others so the total stays 100.
export function rebalance(weights, index, value) {
  value = Math.max(0, Math.min(100, Math.round(value)));
  const others = weights.map((w, i) => (i === index ? 0 : w));
  const rest = others.reduce((a, b) => a + b, 0);
  const remaining = 100 - value;
  let next = weights.map((w, i) => {
    if (i === index) return value;
    if (!rest) return remaining / (weights.length - 1);
    return (w / rest) * remaining;
  });
  next = next.map(Math.round);
  const diff = 100 - next.reduce((a, b) => a + b, 0);
  const fix = next.findIndex((w, i) => i !== index && w + diff >= 0);
  if (diff && fix >= 0) next[fix] += diff;
  return next;
}
