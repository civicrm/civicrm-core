import { Mail, MessageSquare, MessageCircle, FileText, Bell } from '../lib/vendor.js';
import { FROM_ADDRESSES, SMS_SENDERS, TOKENS, WA_TEMPLATES, MAIL_TEMPLATES, MAIL_VENDORS } from './data.js';
import { uid, evenWeights } from './util.js';

export const CHANNELS = {
  email: { label: 'Email', icon: Mail },
  sms: { label: 'SMS', icon: MessageSquare },
  inapp: { label: 'In-app', icon: Bell },
  whatsapp: { label: 'WhatsApp', icon: MessageCircle },
  mail: { label: 'Direct mail', icon: FileText },
};

const CHANNEL_ORDER = Object.keys(CHANNELS);

export const LETTERS = 'ABCDEFGHIJ';

export const METRICS = [
  { id: 'opens', label: 'Open rate' },
  { id: 'clicks', label: 'Click rate' },
  { id: 'conversions', label: 'Donation within 7 days' },
  { id: 'search', label: 'Matches a saved search within 7 days' },
];

export function newVariant(channel, letter, base = {}) {
  const common = { id: uid('v'), letter, weight: 100 };
  if (channel === 'email') {
    return {
      ...common,
      mode: 'full',
      format: 'visual',
      html: '',
      from: FROM_ADDRESSES[0],
      subject: '',
      preheader: '',
      body: '',
      cta: 'Donate now',
      ctaUrl: 'https://example.org/donate',
      ...base,
    };
  }
  if (channel === 'sms') {
    return { ...common, sender: SMS_SENDERS[0], text: '', shortenLinks: true, ...base };
  }
  if (channel === 'inapp') {
    return { ...common, style: 'banner', title: '', body: '', cta: '', ctaUrl: '', expiresDays: 7, ...base };
  }
  if (channel === 'whatsapp') {
    return { ...common, template: WA_TEMPLATES[0].id, ...base };
  }
  return { ...common, template: MAIL_TEMPLATES[0].id, vendor: MAIL_VENDORS[0], postage: 'Standard', ...base };
}

export function defaultMessage({ email = {}, sms = null, inapp = null, extraEmail = [], order = null } = {}) {
  const emailVariants = [newVariant('email', 'A', email), ...extraEmail.map((v, i) => newVariant('email', LETTERS[i + 1], v))];
  const weights = evenWeights(emailVariants.length);
  emailVariants.forEach((v, i) => (v.weight = weights[i]));
  const channels = [
    { id: 'email', enabled: true, variants: emailVariants },
    { id: 'sms', enabled: !!sms, variants: [newVariant('sms', 'A', sms || {})] },
    { id: 'inapp', enabled: !!inapp, variants: [newVariant('inapp', 'A', inapp || {})] },
    { id: 'whatsapp', enabled: false, variants: [newVariant('whatsapp', 'A')] },
    { id: 'mail', enabled: false, variants: [newVariant('mail', 'A')] },
  ];
  if (order) {
    const rank = (id) => (order.includes(id) ? order.indexOf(id) : order.length + CHANNEL_ORDER.indexOf(id));
    channels.sort((a, b) => rank(a.id) - rank(b.id));
  }
  return {
    channels,
    respectPreference: true,
    testing: { holdout: false, holdoutPct: 5, winner: 'auto', metric: 'conversions', minSample: 1000, confidence: 95, afterWin: 'send_winner', winners: {} },
    delivery: {
      override: false,
      start: '09:00',
      end: '17:00',
      days: [0, 1, 2, 3, 4],
      contactTz: true,
      caps: 'respect',
      failure: 'default',
      retryEvery: 2,
      retryUnit: 'hours',
      retryTimes: 3,
      retryThen: 'skip',
    },
  };
}

export const enabledChannels = (msg) => msg.channels.filter((c) => c.enabled);

export const holdoutShare = (msg) => (msg.testing.holdout ? msg.testing.holdoutPct / 100 : 0);

// A variant's share of everyone reaching the step, after the holdout.
export function shareLabel(msg, weight) {
  const x = Math.round(weight * (1 - holdoutShare(msg)) * 10) / 10;
  return `${Number.isInteger(x) ? x : x.toFixed(1)}%`;
}

// Messages saved before a channel existed get it added, switched off.
export function withAllChannels(msg) {
  const missing = CHANNEL_ORDER.filter((id) => !msg.channels.some((c) => c.id === id));
  if (!missing.length) return msg;
  return { ...msg, channels: [...msg.channels, ...missing.map((id) => ({ id, enabled: false, variants: [newVariant(id, 'A')] }))] };
}

export function isTest(msg) {
  return enabledChannels(msg).some((c) => c.variants.length > 1);
}

export function variantCount(msg) {
  return enabledChannels(msg).reduce((n, c) => n + c.variants.length, 0);
}

export function messageWarnings(msg) {
  const out = [];
  const enabled = enabledChannels(msg);
  if (!enabled.length) out.push('No channel is switched on');
  for (const c of enabled) {
    for (const v of c.variants) {
      if (c.id === 'email' && !v.subject.trim()) out.push(`Email variant ${v.letter} has no subject`);
      if (c.id === 'email' && v.mode === 'full' && !(v.format === 'html' ? v.html : v.body).trim()) out.push(`Email variant ${v.letter} has no content`);
      if (c.id === 'sms' && !v.text.trim()) out.push(`SMS variant ${v.letter} has no text`);
      if (c.id === 'inapp' && !(v.title.trim() && v.body.trim())) out.push(`In-app variant ${v.letter} needs a title and message`);
    }
  }
  return out;
}

export function fillTokens(text) {
  let out = text || '';
  for (const t of TOKENS) {
    out = out.split(t.token).join(t.sample);
  }
  return out;
}

const GSM = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€';

export function smsInfo(text) {
  const filled = fillTokens(text);
  const chars = [...filled].length;
  const gsm = [...filled].every((ch) => GSM.includes(ch));
  const single = gsm ? 160 : 70;
  const multi = gsm ? 153 : 67;
  const segments = chars <= single ? (chars ? 1 : 0) : Math.ceil(chars / multi);
  return { chars, segments, encoding: gsm ? 'GSM-7' : 'Unicode', limit: segments > 1 ? multi * segments : single };
}

const escapeHtml = (text) => (text || '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

// Starting HTML when an email is switched from the editor to HTML.
export function emailHtml(v) {
  const paragraphs = (v.body || '').split(/\n\s*\n/).filter(Boolean)
    .map((p) => `    <p>${escapeHtml(p).replace(/\n/g, '<br>')}</p>`).join('\n');
  const button = v.cta
    ? `    <p><a href="${escapeHtml(v.ctaUrl)}" style="display: inline-block; padding: 10px 18px; border-radius: 6px; background: #3e63dd; color: #fff; font-weight: bold; text-decoration: none;">${escapeHtml(v.cta)}</a></p>\n`
    : '';
  return `<!DOCTYPE html>
<html>
  <body style="margin: 0; padding: 24px 28px; font-family: Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #1f2937;">
    <h1 style="margin: 0 0 18px; padding-bottom: 14px; border-bottom: 2px solid #101828; font-size: 15px;">{domain.name}</h1>
${paragraphs}
${button}    <p style="color: #475467;">With gratitude,<br>The team at {domain.name}</p>
    <p style="margin-top: 20px; padding-top: 14px; border-top: 1px solid #e4e7ec; font-size: 11.5px; color: #8a94a6;">
      <a href="{action.unsubscribeUrl}" style="color: #8a94a6;">Unsubscribe</a>
    </p>
  </body>
</html>
`;
}

// The email a subject-line variant borrows its content from.
export function contentSource(channel, variant) {
  if (variant.mode !== 'subject') return variant;
  return channel.variants.find((v) => v.mode === 'full') || variant;
}
