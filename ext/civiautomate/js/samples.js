import { BLOCKS } from './blocks.js';
import { defaultMessage } from './message.js';
import { layout } from './layout.js';
import { clone } from './util.js';

const DAY = 86400000;

function graph(spec, links) {
  const nodes = Object.entries(spec).map(([id, [type, data]]) => ({
    id,
    type,
    position: { x: 0, y: 0 },
    data: { ...BLOCKS[type].defaults(), ...data },
  }));
  const edges = links.map(([from, to]) => {
    const [source, sourceHandle = 'out'] = from.split('.');
    return { id: `e-${source}-${sourceHandle}-${to}`, source, sourceHandle, target: to, targetHandle: 'in', type: 'path' };
  });
  return { nodes: layout(nodes, edges), edges };
}

export const defaultSettings = () => ({
  description: '',
  priority: 'normal',
  startDate: '',
  endDate: '',
  lastEntryDate: '',
  reentry: false,
  reentryDays: 90,
  reentryMax: 3,
  windowStart: '09:00',
  windowEnd: '17:00',
  windowDays: [0, 1, 2, 3, 4],
  contactTz: true,
  fallbackTz: 'America/New_York',
  exitConditions: [{ id: 'x1', search: 'opted_out' }, { id: 'x2', search: 'deceased' }],
  ignoreCaps: false,
  failure: 'skip',
  retryEvery: 1,
  retryUnit: 'hours',
  retryTimes: 3,
});

const thanks = graph({
  t: ['trigger', { name: 'First gift received', entity: 'Contribution', mode: 'event', event: 'contribution.created', filter: 'first_gift_24h' }],
  m1: ['message', {
    name: 'Thank you for your first gift',
    message: defaultMessage({
      email: {
        subject: 'Thank you, {contact.first_name}!',
        preheader: 'Your {contribution.total_amount} gift is already at work.',
        body: 'Dear {contact.first_name},\n\nThank you for your gift of {contribution.total_amount}. You have joined thousands of people who believe knowledge should be free for everyone.\n\nOver the coming weeks we\'ll share what your support makes possible.',
        cta: 'See your impact',
        ctaUrl: 'https://example.org/impact',
      },
      extraEmail: [{ mode: 'subject', subject: 'Your gift is already making a difference', preheader: 'A quick thank-you from all of us.' }],
      sms: { text: 'Thank you {contact.first_name}! Your {contribution.total_amount} gift to {domain.name} means so much. Reply STOP to opt out.' },
    }),
  }],
  w1: ['waitEvent', { name: 'Started monthly giving?', event: 'recur.created', amount: 14, unit: 'days' }],
  a1: ['activity', { name: 'Log monthly conversion', activityType: 'Monthly giving conversion', status: 'Completed', assignee: 'Nobody' }],
  m2: ['message', {
    name: 'Invite to give monthly',
    message: defaultMessage({
      email: {
        from: 'Maya Chen, Executive Director <maya@example.org>',
        subject: 'Could you give a little every month?',
        preheader: 'Monthly donors are the backbone of our work.',
        body: 'Hi {contact.first_name},\n\nTwo weeks ago you made your first gift. Thank you again.\n\nMonthly donors give us the stability to plan ahead. Would you consider giving $5 a month?',
        cta: 'Give monthly',
      },
      extraEmail: [{
        subject: 'Join 18,000 monthly donors',
        preheader: 'Steady support, lasting change.',
        body: 'Hi {contact.first_name},\n\nMore than 18,000 people give every month. Their steady support keeps everything running, all year round.\n\nWill you join them?',
        cta: 'Become a monthly donor',
      }],
      inapp: {
        style: 'modal',
        title: 'Make it monthly, {contact.first_name}?',
        body: 'Monthly donors keep our work going all year. Even $5 a month makes a difference.',
        cta: 'Give monthly',
        ctaUrl: 'https://example.org/monthly',
      },
      order: ['inapp', 'email'],
    }),
  }],
  x1: ['exit', { name: 'Converted', reason: 'Became a monthly donor' }],
  x2: ['exit', { name: 'Finished', reason: '' }],
}, [['t', 'm1'], ['m1', 'w1'], ['w1.yes', 'a1'], ['a1', 'x1'], ['w1.no', 'm2'], ['m2', 'x2']]);

const welcome = graph({
  t: ['trigger', { name: 'New donors', entity: 'Contact', mode: 'search', search: 'new_donors_7d', schedule: 'daily' }],
  m1: ['message', {
    name: 'Welcome to the community',
    message: defaultMessage({
      email: {
        subject: 'Welcome, {contact.first_name}',
        preheader: 'Here\'s what happens next.',
        body: 'Hi {contact.first_name},\n\nWelcome! We\'re so glad you\'re here. Here\'s a short tour of the work you\'re now part of.',
        cta: 'Take the tour',
      },
    }),
  }],
  d1: ['delay', { name: 'Wait 3 days', amount: 3, unit: 'days' }],
  r1: ['random', { name: 'Story or impact?', paths: [{ id: 'pa', label: 'Story', weight: 50 }, { id: 'pb', label: 'Impact report', weight: 50 }] }],
  m2: ['message', {
    name: 'Story from the community',
    message: defaultMessage({ email: { subject: 'How one volunteer changed a village library', preheader: 'A story your gift helped tell.', body: 'Hi {contact.first_name},\n\nWe want to tell you about Amara…' } }),
  }],
  m3: ['message', {
    name: 'Your impact report',
    message: defaultMessage({ email: { subject: 'Your impact, in numbers', preheader: '3 things your gift did this month.', body: 'Hi {contact.first_name},\n\nHere are three things you made possible this month…' } }),
  }],
  d2: ['delay', { name: 'Start of next month', mode: 'calendar', calendar: 'month_start', time: '10:00' }],
  s1: ['split', { name: 'Already monthly?', mode: 'column', search: 'new_donors_7d', column: 'is_recurring', paths: [{ id: 'monthly', label: 'Monthly donors', values: ['Yes'] }] }],
  m4: ['message', {
    name: 'Become a monthly donor',
    message: defaultMessage({ email: { subject: 'A small monthly gift goes a long way', body: 'Hi {contact.first_name},\n\nWould you consider making your support monthly?', cta: 'Give monthly' } }),
  }],
  x1: ['exit', { name: 'Exit' }],
  x2: ['exit', { name: 'Finished' }],
}, [['t', 'm1'], ['m1', 'd1'], ['d1', 'r1'], ['r1.pa', 'm2'], ['r1.pb', 'm3'], ['m2', 'd2'], ['m3', 'd2'], ['d2', 's1'], ['s1.monthly', 'x1'], ['s1.else', 'm4'], ['m4', 'x2']]);

const winback = graph({
  t: ['trigger', { name: 'Lapsed donors', entity: 'Contact', mode: 'search', search: 'lybunt', schedule: 'weekly' }],
  s1: ['split', {
    name: 'By last gift',
    mode: 'column',
    search: 'lybunt',
    column: 'last_gift_amount',
    paths: [{ id: 'major', label: '$100 or more', values: ['$100 or more'] }, { id: 'mid', label: '$20 – $99', values: ['$20 – $99'] }],
  }],
  a1: ['activity', { name: 'Personal call', activityType: 'Thank-you call', subject: 'Reconnect with lapsed donor', assignee: 'Relationship manager', dueIn: 5 }],
  m1: ['message', {
    name: 'We miss you',
    message: defaultMessage({
      email: { subject: 'We miss you, {contact.first_name}', preheader: 'A lot has happened since your last gift.', body: 'Hi {contact.first_name},\n\nIt\'s been a while! Here\'s what your past support made possible…', cta: 'Give again' },
      extraEmail: [
        { subject: 'Your support made this possible', preheader: 'Look what you helped build.', body: 'Hi {contact.first_name},\n\nLast year your gift helped us reach 2 million more readers…', cta: 'Renew your support' },
        { mode: 'subject', subject: 'Can we count on you again this year?', preheader: 'It only takes a minute.' },
      ],
    }),
  }],
  m2: ['message', {
    name: 'Quick text reminder',
    message: defaultMessage({
      email: { subject: 'Still with us, {contact.first_name}?', body: 'Hi {contact.first_name},\n\nA small gift today keeps us going.', cta: 'Give $5' },
      sms: { text: 'Hi {contact.first_name}, it\'s {domain.name}. We miss you! A $5 gift keeps knowledge free: https://example.org/give Reply STOP to opt out.' },
      order: ['sms', 'email', 'whatsapp', 'mail'],
    }),
  }],
  w1: ['waitUntil', { name: 'Gave again?', search: 'donated_30d', amount: 21, unit: 'days' }],
  m3: ['message', {
    name: 'Welcome back',
    message: defaultMessage({ email: { subject: 'Welcome back, {contact.first_name}!', body: 'Hi {contact.first_name},\n\nThank you for coming back. It means a lot.', cta: 'See what\'s new' } }),
  }],
  api1: ['api', { name: 'Add to "No response" group', entity: 'GroupContact', action: 'create', values: [{ field: 'group_id:label', value: 'Lapsed – no response' }] }],
  x1: ['exit', { name: 'Handed to staff' }],
  x2: ['exit', { name: 'Won back', reason: 'Donated again' }],
  x3: ['exit', { name: 'No response' }],
}, [['t', 's1'], ['s1.major', 'a1'], ['s1.mid', 'm1'], ['s1.else', 'm2'], ['a1', 'x1'], ['m1', 'w1'], ['m2', 'w1'], ['w1.met', 'm3'], ['w1.timeout', 'api1'], ['m3', 'x2'], ['api1', 'x3']]);

const failed = graph({
  t: ['trigger', { name: 'Payment failed', entity: 'ContributionRecur', mode: 'event', event: 'recur.failed' }],
  m1: ['message', {
    name: 'Update your payment',
    message: defaultMessage({
      email: { subject: 'Your monthly gift didn\'t go through', preheader: 'It only takes a minute to fix.', body: 'Hi {contact.first_name},\n\nWe couldn\'t process your monthly gift of {contribution_recur.amount}. Please update your payment details so your support continues.', cta: 'Update payment details', ctaUrl: 'https://example.org/update' },
      sms: { text: '{domain.name}: your {contribution_recur.amount} monthly gift didn\'t go through. Update in 1 minute: https://example.org/u Reply STOP to opt out.' },
      order: ['sms', 'email', 'whatsapp', 'mail'],
    }),
  }],
  w1: ['waitEvent', { name: 'Payment updated?', event: 'payment.updated', amount: 5, unit: 'days' }],
  m2: ['message', {
    name: 'Second reminder',
    message: defaultMessage({ email: { subject: 'Reminder: please update your payment details', body: 'Hi {contact.first_name},\n\nJust a reminder that your monthly gift is on hold.', cta: 'Update payment details' } }),
  }],
  w2: ['waitEvent', { name: 'Payment updated?', event: 'payment.updated', amount: 7, unit: 'days' }],
  api1: ['api', { name: 'Cancel monthly gift', entity: 'ContributionRecur', action: 'cancel', values: [{ field: 'cancel_reason', value: 'Payment failed – no update' }] }],
  e1: ['enroll', { name: 'Move to win-back', automation: 'a-winback', exitThis: false }],
  x1: ['exit', { name: 'Recovered', reason: 'Payment updated' }],
  x2: ['exit', { name: 'Cancelled' }],
}, [['t', 'm1'], ['m1', 'w1'], ['w1.yes', 'x1'], ['w1.no', 'm2'], ['m2', 'w2'], ['w2.yes', 'x1'], ['w2.no', 'api1'], ['api1', 'e1'], ['e1', 'x2']]);

const yearEnd = graph({
  t: ['trigger', { name: 'Engaged supporters', entity: 'Contact', mode: 'search', search: 'engaged_90d', schedule: 'daily' }],
  d1: ['delay', { name: 'Wait for December', mode: 'calendar', calendar: 'month_day', day: 1, time: '09:00' }],
  m1: ['message', {
    name: 'Year-end appeal',
    message: defaultMessage({ email: { subject: 'Before the year ends, {contact.first_name}…', body: 'Hi {contact.first_name},\n\nThis year, readers like you…', cta: 'Make a year-end gift' } }),
  }],
  x1: ['exit', { name: 'Finished' }],
}, [['t', 'd1'], ['d1', 'm1'], ['m1', 'x1']]);

export function sampleAutomations() {
  const now = Date.now();
  return clone([
    {
      id: 'a-thanks', name: 'Thank you after first gift', status: 'active', entity: 'Contribution', dailyEntries: 310, updatedAt: now - 2 * 3600000,
      settings: { ...defaultSettings(), description: 'Thanks new donors within the hour, then invites them to give monthly.', priority: 'high', ignoreCaps: true },
      ...thanks,
    },
    {
      id: 'a-welcome', name: 'Welcome series', status: 'active', entity: 'Contact', dailyEntries: 290, updatedAt: now - DAY,
      settings: { ...defaultSettings(), description: 'Three-touch onboarding for new donors with a story-vs-impact test.', priority: 'normal' },
      ...welcome,
    },
    {
      id: 'a-winback', name: 'Win back lapsed donors', status: 'active', entity: 'Contact', dailyEntries: 1650, updatedAt: now - 3 * DAY,
      settings: { ...defaultSettings(), description: 'Re-engages donors who gave last year but not this year.', priority: 'low', reentry: true, reentryDays: 180, reentryMax: 2 },
      ...winback,
    },
    {
      id: 'a-failed', name: 'Failed payment recovery', status: 'paused', entity: 'ContributionRecur', dailyEntries: 40, updatedAt: now - 6 * DAY,
      settings: { ...defaultSettings(), description: 'Asks monthly donors to update payment details before cancelling.', priority: 'high', ignoreCaps: true, failure: 'retry' },
      ...failed,
    },
    {
      id: 'a-yearend', name: 'Year-end appeal', status: 'draft', entity: 'Contact', dailyEntries: 0, updatedAt: now - 9 * DAY,
      settings: { ...defaultSettings(), description: 'December appeal to recently engaged supporters.', priority: 'normal', startDate: '2026-11-25', endDate: '2026-12-31' },
      ...yearEnd,
    },
  ]);
}

export const TEMPLATES = [
  { id: 'blank', name: 'Start from scratch', description: 'Just an entry block' },
  { id: 'a-thanks', name: 'Thank you after first gift', description: 'Thank-you, then a monthly ask' },
  { id: 'a-welcome', name: 'Welcome series', description: 'Onboarding with a path test' },
  { id: 'a-winback', name: 'Win back lapsed donors', description: 'Split by gift size, wait to return' },
  { id: 'a-failed', name: 'Failed payment recovery', description: 'Reminders before cancelling' },
];
