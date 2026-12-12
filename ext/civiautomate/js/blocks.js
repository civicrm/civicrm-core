import {
  Zap, Send, ClipboardList, Braces, ListPlus, Timer, Hourglass, CalendarClock, GitBranch, Shuffle, LogOut,
} from '../lib/vendor.js';
import { defaultMessage, enabledChannels, isTest, messageWarnings, CHANNELS, METRICS } from './message.js';
import { eventLabel, entityLabel, columnLabel, SCHEDULES } from './data.js';
import { searchLabel } from './searches.js';
import { uid, DAYS, ordinal, evenWeights } from './util.js';

export const CATEGORIES = {
  trigger: { label: 'Entry', color: '#1d2433' },
  message: { label: 'Messages', color: '#3e63dd' },
  action: { label: 'Actions', color: '#12a594' },
  timing: { label: 'Timing', color: '#e5890a' },
  flow: { label: 'Paths', color: '#8e4ec6' },
  exit: { label: 'Exit', color: '#e5484d' },
};

const unitLabel = (n, unit) => `${n} ${n === 1 ? unit.replace(/s$/, '') : unit}`;

export function delaySummary(d) {
  if (d.mode === 'duration') return `Wait ${unitLabel(d.amount, d.unit)}`;
  const at = d.time ? ` at ${d.time}` : '';
  if (d.mode === 'weekday') return `Until next ${DAYS[d.weekday]}${at}`;
  const labels = {
    month_start: 'Until the 1st of next month',
    month_end: 'Until the last day of the month',
    month_day: `Until the ${ordinal(d.day)} of the month`,
    year_start: 'Until January 1',
    year_end: 'Until December 31',
  };
  return labels[d.calendar] + at;
}

export const BLOCKS = {
  trigger: {
    label: 'Entry',
    description: 'Who joins and when',
    icon: Zap,
    category: 'trigger',
    palette: false,
    defaults: () => ({ name: 'Entry', entity: 'Contact', mode: 'search', search: '', schedule: 'daily', event: 'contribution.created', filter: '', allowBulk: true }),
    outputs: () => [{ id: 'out' }],
    summary: (d) => {
      if (d.mode === 'event') {
        return [`When: ${eventLabel(d.event)}`, d.filter ? `Only if in: ${searchLabel(d.filter)}` : null];
      }
      if (d.mode === 'manual') return ['Added in bulk from search results'];
      return [`Matching: ${searchLabel(d.search)}`, `Checked ${SCHEDULES.find((s) => s.id === d.schedule)?.label.toLowerCase().replace(/ \(.*/, '')}`];
    },
  },
  message: {
    label: 'Send message',
    description: 'Email, SMS, WhatsApp or post, with A/B variants',
    icon: Send,
    category: 'message',
    defaults: () => ({ name: 'New message', message: defaultMessage() }),
    outputs: () => [{ id: 'out' }],
    summary: (d) => {
      const m = d.message;
      const lines = [enabledChannels(m).map((c) => CHANNELS[c.id].label).join(' → ') || 'No channel selected'];
      if (isTest(m)) {
        const metric = METRICS.find((x) => x.id === m.testing.metric)?.label.toLowerCase();
        lines.push(m.testing.winner === 'auto' ? `A/B test · auto winner on ${metric}` : 'A/B test · pick winner manually');
      }
      return lines;
    },
    warnings: (d) => messageWarnings(d.message),
  },
  activity: {
    label: 'Add activity',
    description: 'Log or schedule work for staff',
    icon: ClipboardList,
    category: 'action',
    defaults: () => ({ name: 'Add activity', activityType: 'Follow up', subject: '', status: 'Scheduled', assignee: 'Relationship manager', dueIn: 3 }),
    outputs: () => [{ id: 'out' }],
    summary: (d) => [`${d.activityType} · ${d.status.toLowerCase()}`, d.assignee !== 'Nobody' ? `Assigned to ${d.assignee}` : null],
  },
  api: {
    label: 'Run API action',
    description: 'Update records, add to a group, tag…',
    icon: Braces,
    category: 'action',
    defaults: () => ({ name: 'Update record', entity: 'Contact', action: 'update', values: [{ field: 'preferred_language', value: '' }] }),
    outputs: () => [{ id: 'out' }],
    summary: (d) => [`${d.entity}.${d.action}`, d.values.filter((v) => v.field).map((v) => `${v.field} = ${v.value || '…'}`).join(', ')],
  },
  enroll: {
    label: 'Add to automation',
    description: 'Start another automation',
    icon: ListPlus,
    category: 'action',
    defaults: () => ({ name: 'Add to automation', automation: '', exitThis: false }),
    outputs: (d) => (d.exitThis ? [] : [{ id: 'out' }]),
    summary: (d, ctx) => [
      d.automation ? `→ ${ctx?.automationName?.(d.automation) ?? 'Another automation'}` : 'Choose an automation',
      d.exitThis ? 'Then leaves this automation' : null,
    ],
  },
  delay: {
    label: 'Delay',
    description: 'Wait a set time or until a date',
    icon: Timer,
    category: 'timing',
    defaults: () => ({ name: 'Delay', mode: 'duration', amount: 3, unit: 'days', calendar: 'month_start', day: 15, weekday: 0, time: '09:00' }),
    outputs: () => [{ id: 'out' }],
    summary: (d) => [delaySummary(d)],
  },
  waitEvent: {
    label: 'Wait for event',
    description: 'Split on whether something happens',
    icon: Hourglass,
    category: 'timing',
    defaults: () => ({ name: 'Wait for event', event: 'contribution.created', filter: '', amount: 7, unit: 'days' }),
    outputs: (d) => [{ id: 'yes', label: 'Happened' }, { id: 'no', label: `Not after ${unitLabel(d.amount, d.unit)}` }],
    summary: (d) => [`${eventLabel(d.event)}`, `Waits up to ${unitLabel(d.amount, d.unit)}`],
  },
  waitUntil: {
    label: 'Wait until',
    description: 'Hold contacts until they match criteria',
    icon: CalendarClock,
    category: 'timing',
    defaults: () => ({ name: 'Wait until', search: '', amount: 14, unit: 'days' }),
    outputs: (d) => [{ id: 'met', label: 'Matched' }, { id: 'timeout', label: `Not after ${unitLabel(d.amount, d.unit)}` }],
    summary: (d) => [`Until in: ${searchLabel(d.search)}`, `Waits up to ${unitLabel(d.amount, d.unit)}`],
  },
  split: {
    label: 'Split',
    description: 'Branch on saved search columns',
    icon: GitBranch,
    category: 'flow',
    defaults: () => ({
      name: 'Split',
      mode: 'column',
      search: '',
      column: 'is_recurring',
      paths: [{ id: uid('p'), label: 'Monthly donors', values: ['Yes'] }],
    }),
    outputs: (d) => (d.mode === 'search'
      ? [{ id: 'match', label: 'Matches' }, { id: 'else', label: 'Doesn\'t match' }]
      : [...d.paths.map((p) => ({ id: p.id, label: p.label || 'Untitled path' })), { id: 'else', label: 'Everyone else' }]),
    summary: (d) => (d.mode === 'search' ? [`In: ${searchLabel(d.search)}`] : [`By ${columnLabel(d.column).toLowerCase()}`]),
  },
  random: {
    label: 'Random split',
    description: 'Test whole paths against each other',
    icon: Shuffle,
    category: 'flow',
    defaults: () => {
      const w = evenWeights(2);
      return { name: 'Random split', paths: [{ id: uid('p'), label: 'Path A', weight: w[0] }, { id: uid('p'), label: 'Path B', weight: w[1] }] };
    },
    outputs: (d) => d.paths.map((p) => ({ id: p.id, label: `${p.label} · ${p.weight}%` })),
    summary: (d) => [`${d.paths.length} paths · ${d.paths.map((p) => p.weight).join(' / ')}`],
  },
  exit: {
    label: 'Exit',
    description: 'Leave the automation',
    icon: LogOut,
    category: 'exit',
    defaults: () => ({ name: 'Exit', reason: '' }),
    outputs: () => [],
    summary: (d) => [d.reason ? `Reason: ${d.reason}` : 'Contact leaves the automation'],
  },
};

export const PALETTE = [
  { category: 'message', kinds: ['message'] },
  { category: 'action', kinds: ['activity', 'api', 'enroll'] },
  { category: 'timing', kinds: ['delay', 'waitEvent', 'waitUntil'] },
  { category: 'flow', kinds: ['split', 'random'] },
  { category: 'exit', kinds: ['exit'] },
];

export const outputsOf = (node) => BLOCKS[node.type].outputs(node.data);

export function newNode(kind, position, data = {}) {
  return { id: uid(kind.slice(0, 2)), type: kind, position, data: { ...BLOCKS[kind].defaults(), ...data } };
}

export function newEdge(source, sourceHandle, target) {
  return { id: uid('e'), source, sourceHandle: sourceHandle || 'out', target, targetHandle: 'in', type: 'path' };
}

export const colorOf = (kind) => CATEGORIES[BLOCKS[kind].category].color;

export const entitySummary = (d) => entityLabel(d.entity);
