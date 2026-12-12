import {
  React, html, Bell, X, Plus, GripVertical, Copy, Trash2, Monitor, Smartphone, Braces, FlaskConical, Send, Mail, Type, Info, Ellipsis, TriangleAlert, Clock, Gauge, RotateCcw,
} from '../lib/vendor.js';
import {
  CHANNELS, LETTERS, METRICS, newVariant, fillTokens, smsInfo, contentSource, messageWarnings, emailHtml, holdoutShare, shareLabel,
} from './message.js';
import {
  ORG, TOKENS, FROM_ADDRESSES, SMS_SENDERS, WA_TEMPLATES, MAIL_TEMPLATES, MAIL_VENDORS, SAMPLE_CONTACT, GLOBAL_CAPS, TIMEZONES,
} from './data.js';
import {
  Modal, Icon, IconButton, Button, Field, Input, Select, NumberInput, Toggle, Segmented, RadioCards, Section, Menu, DayPicker, Badge,
} from './ui.js';
import { clone, cx, evenWeights, rebalance, daysLabel } from './util.js';

const { useState, useRef, useEffect } = React;

function TokenField({ label, value, onChange, multiline, rows = 8, placeholder, hint, code }) {
  const ref = useRef(null);
  const insert = (token) => {
    const el = ref.current;
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    onChange(value.slice(0, start) + token + value.slice(end));
    requestAnimationFrame(() => {
      el?.focus();
      el?.setSelectionRange(start + token.length, start + token.length);
    });
  };
  const props = { ref, className: cx('ca-input', multiline && 'ca-textarea', code && 'ca-codeinput'), value, placeholder, spellCheck: !code, onChange: (e) => onChange(e.target.value) };
  return html`
    <div className="ca-field">
      <div className="ca-field__labelrow">
        <span className="ca-field__label">${label}</span>
        <${Menu}
          trigger=${({ toggle }) => html`<button type="button" className="ca-tokenbtn" onClick=${toggle}><${Icon} icon=${Braces} size=${13} />Insert token</button>`}
          items=${TOKENS.map((t) => ({ label: t.label, hint: t.token, onClick: () => insert(t.token) }))}
        />
      </div>
      ${multiline ? html`<textarea rows=${rows} ...${props} />` : html`<input ...${props} />`}
      ${hint ? html`<span className="ca-field__hint">${hint}</span>` : null}
    </div>`;
}

function EmailEditor({ channel, variant, set, setVariantMode }) {
  const source = contentSource(channel, variant);
  return html`
    <${Field} label="From"><${Select} value=${variant.from} options=${FROM_ADDRESSES} onChange=${(from) => set({ from })} /><//>
    <${TokenField} label="Subject line" value=${variant.subject} placeholder="Write a subject line" onChange=${(subject) => set({ subject })} />
    <${TokenField} label="Preview text" value=${variant.preheader} placeholder="Shown after the subject in most inboxes" onChange=${(preheader) => set({ preheader })} />
    ${variant.mode === 'subject' ? html`
      <div className="ca-inherit">
        <${Icon} icon=${Type} size=${16} />
        <div>
          <strong>Subject line test</strong>
          <p>This variant reuses the content of variant ${source.letter}. Only the subject and preview text differ.</p>
        </div>
        <${Button} size="sm" onClick=${() => setVariantMode('full')}>Edit content too<//>
      </div>` : html`
      <div className="ca-contenttabs">
        <span className="ca-field__label">Content</span>
        <${Segmented}
          size="sm"
          value=${variant.format === 'html' ? 'html' : 'visual'}
          onChange=${(format) => set(format === 'html' && !variant.html ? { format, html: emailHtml(variant) } : { format })}
          options=${[{ value: 'visual', label: 'Editor' }, { value: 'html', label: 'HTML' }]}
        />
      </div>
      ${variant.format === 'html' ? html`
        <${TokenField}
          label="HTML"
          multiline=${true}
          code=${true}
          rows=${20}
          value=${variant.html}
          placeholder="<html>…</html>"
          onChange=${(markup) => set({ html: markup })}
          hint="The full email as HTML. Tokens work here too. The Editor tab keeps its own content, and only the selected tab is sent."
        />` : html`
        <${TokenField} label="Message" multiline=${true} rows=${10} value=${variant.body} placeholder="Write your email…" onChange=${(body) => set({ body })} hint="Separate paragraphs with a blank line." />
        <div className="ca-grid2">
          <${Field} label="Button text"><${Input} value=${variant.cta} onChange=${(e) => set({ cta: e.target.value })} /><//>
          <${Field} label="Button link"><${Input} value=${variant.ctaUrl} onChange=${(e) => set({ ctaUrl: e.target.value })} /><//>
        </div>`}`}`;
}

function SmsEditor({ variant, set }) {
  const info = smsInfo(variant.text);
  const optOut = /\bSTOP\b/i.test(variant.text);
  return html`
    <${Field} label="Send from"><${Select} value=${variant.sender} options=${SMS_SENDERS} onChange=${(sender) => set({ sender })} /><//>
    <${TokenField} label="Message" multiline=${true} rows=${5} value=${variant.text} placeholder="Write your text message…" onChange=${(text) => set({ text })} />
    <div className="ca-smsmeta">
      <span>${info.chars} characters</span>
      <span>${info.segments} ${info.segments === 1 ? 'segment' : 'segments'}</span>
      <span>${info.encoding}</span>
      ${info.segments > 2 ? html`<${Badge} tone="warn">Long message: costs ${info.segments}× per contact<//>` : null}
    </div>
    ${variant.text && !optOut ? html`<p className="ca-inlinewarn"><${Icon} icon=${TriangleAlert} size=${14} />Add opt-out wording, e.g. "Reply STOP to opt out".</p>` : null}
    <${Toggle} checked=${variant.shortenLinks} onChange=${(shortenLinks) => set({ shortenLinks })} label="Shorten and track links" description="Needed for click results on SMS." />`;
}

function WhatsAppEditor({ variant, set }) {
  const t = WA_TEMPLATES.find((x) => x.id === variant.template) ?? WA_TEMPLATES[0];
  return html`
    <${Field} label="Approved template" hint="WhatsApp only allows pre-approved templates for messages you start.">
      <${Select} value=${variant.template} options=${WA_TEMPLATES.map((x) => x.id)} onChange=${(template) => set({ template })} />
    <//>
    <div className="ca-field">
      <span className="ca-field__label">Template variables</span>
      ${t.vars.map((v, i) => html`<div className="ca-varrow" key=${i}><code>{{${i + 1}}}</code><${Input} value=${v} readOnly /></div>`)}
    </div>`;
}

function MailEditor({ variant, set }) {
  return html`
    <${Field} label="Letter template"><${Select} value=${variant.template} options=${MAIL_TEMPLATES.map((t) => ({ value: t.id, label: t.label }))} onChange=${(template) => set({ template })} /><//>
    <${Field} label="Printing"><${Select} value=${variant.vendor} options=${MAIL_VENDORS} onChange=${(vendor) => set({ vendor })} /><//>
    <${Field} label="Postage"><${Segmented} value=${variant.postage} onChange=${(postage) => set({ postage })} options=${[{ value: 'Standard', label: 'Standard' }, { value: 'First class', label: 'First class' }]} /><//>
    <p className="ca-note"><${Icon} icon=${Info} size=${14} /><span>Letters are batched and exported once a day. Contacts without a valid postal address are skipped.</span></p>`;
}

function InAppEditor({ variant, set }) {
  const length = fillTokens(variant.body).length;
  return html`
    <${Field} label="Style">
      <${Segmented} value=${variant.style} onChange=${(style) => set({ style })} options=${[{ value: 'banner', label: 'Banner' }, { value: 'modal', label: 'Pop-up' }]} />
    <//>
    <${TokenField} label="Title" value=${variant.title} placeholder="A short headline" onChange=${(title) => set({ title })} />
    <${TokenField} label="Message" multiline=${true} rows=${3} value=${variant.body} placeholder="One or two sentences" onChange=${(body) => set({ body })} hint=${`${length} characters${length > 140 ? ': long messages are cut off in banners' : ''}`} />
    <div className="ca-grid2">
      <${Field} label="Button text"><${Input} value=${variant.cta} placeholder="Optional" onChange=${(e) => set({ cta: e.target.value })} /><//>
      <${Field} label="Button link"><${Input} value=${variant.ctaUrl} placeholder="https://… or app link" onChange=${(e) => set({ ctaUrl: e.target.value })} /><//>
    </div>
    <${Field} label="Stop showing it after" hint="If the contact hasn't seen it by then, it's removed.">
      <${NumberInput} value=${variant.expiresDays} min=${1} max=${90} suffix="days" onChange=${(expiresDays) => set({ expiresDays })} />
    <//>
    <p className="ca-note"><${Icon} icon=${Info} size=${14} /><span>Shown to contacts signed in to the donor portal or app. Everyone else moves on to the next channel.</span></p>`;
}

const EDITORS = { email: EmailEditor, sms: SmsEditor, inapp: InAppEditor, whatsapp: WhatsAppEditor, mail: MailEditor };

function paragraphs(text) {
  return fillTokens(text).split(/\n\s*\n/).filter(Boolean).map((p, i) => html`<p key=${i}>${p}</p>`);
}

// Sandboxed (no scripts), sized to its content, and not clickable.
function HtmlFrame({ markup }) {
  const ref = useRef(null);
  const [height, setHeight] = useState(480);
  const fit = () => {
    const doc = ref.current?.contentDocument;
    if (doc?.documentElement) setHeight(Math.max(160, doc.documentElement.scrollHeight));
  };
  return html`<iframe ref=${ref} className="ca-mail__frame" title="Email preview" sandbox="allow-same-origin" srcDoc=${markup} style=${{ height }} onLoad=${fit} />`;
}

function EmailPreview({ channel, variant, device }) {
  const source = contentSource(channel, variant);
  const fromName = variant.from.replace(/\s*<.*>/, '');
  return html`
    <div className=${cx('ca-mail', device === 'mobile' && 'is-mobile')}>
      <div className="ca-mail__inbox">
        <span className="ca-mail__avatar">${fromName[0]}</span>
        <div>
          <strong>${fromName}</strong>
          <div className="ca-mail__subject">${fillTokens(variant.subject) || 'No subject'}</div>
          <div className="ca-mail__pre">${fillTokens(variant.preheader)}</div>
        </div>
      </div>
      ${source.format === 'html' ? html`<${HtmlFrame} key=${device} markup=${fillTokens(source.html)} />` : html`
      <div className="ca-mail__body">
        <div className="ca-mail__brand">${ORG.name}</div>
        ${paragraphs(source.body)}
        ${source.cta ? html`<span className="ca-mail__cta">${source.cta}</span>` : null}
        <p className="ca-mail__sign">With gratitude,<br />The team at ${ORG.name}</p>
        <div className="ca-mail__foot">${ORG.name} · 123 Main Street, San Francisco, CA<br /><u>Unsubscribe</u> · <u>Email preferences</u></div>
      </div>`}
    </div>`;
}

function Phone({ title, children, tone }) {
  return html`
    <div className=${cx('ca-phone', tone && `ca-phone--${tone}`)}>
      <div className="ca-phone__bar"><span>9:41</span><span className="ca-phone__notch" /><span>●●●</span></div>
      <div className="ca-phone__title">${title}</div>
      <div className="ca-phone__screen">${children}</div>
    </div>`;
}

function InAppPreview({ variant }) {
  return html`
    <${Phone} title=${ORG.name}>
      <div className="ca-appmock" aria-hidden="true">
        <span /><span /><span style=${{ width: '70%' }} />
        <div className="ca-appmock__card" />
        <span /><span style=${{ width: '55%' }} />
        <div className="ca-appmock__card" />
      </div>
      <div className=${cx('ca-inapp', `ca-inapp--${variant.style}`)}>
        <div className="ca-inapp__card">
          <div className="ca-inapp__head">
            <span className="ca-inapp__icon"><${Icon} icon=${Bell} size=${11} /></span>
            <small>${ORG.name} · now</small>
          </div>
          <strong>${fillTokens(variant.title) || 'Notification title'}</strong>
          <p>${fillTokens(variant.body) || 'Your message will appear here.'}</p>
          ${variant.cta ? html`<span className="ca-inapp__cta">${variant.cta}</span>` : null}
          ${variant.style === 'modal' ? html`<span className="ca-inapp__dismiss">Not now</span>` : null}
        </div>
      </div>
    <//>`;
}

function Preview({ channel, variant, device }) {
  if (channel.id === 'email') return html`<${EmailPreview} channel=${channel} variant=${variant} device=${device} />`;
  if (channel.id === 'inapp') return html`<${InAppPreview} variant=${variant} />`;
  if (channel.id === 'sms') {
    return html`
      <${Phone} title=${variant.sender}>
        <div className="ca-bubble">${fillTokens(variant.text) || html`<em>Your message will appear here</em>`}</div>
        <small className="ca-phone__time">Today 10:24</small>
      <//>`;
  }
  if (channel.id === 'whatsapp') {
    const t = WA_TEMPLATES.find((x) => x.id === variant.template) ?? WA_TEMPLATES[0];
    const body = t.body.replace(/\{\{(\d)\}\}/g, (_, n) => fillTokens(t.vars[n - 1]));
    return html`
      <${Phone} title=${ORG.name} tone="wa">
        <div className="ca-bubble ca-bubble--wa">${body}<small>10:24</small></div>
        ${t.buttons.map((b) => html`<div className="ca-wabtn" key=${b}>${b}</div>`)}
      <//>`;
  }
  const t = MAIL_TEMPLATES.find((x) => x.id === variant.template);
  return html`
    <div className="ca-letter">
      <div className="ca-letter__brand">${ORG.name}</div>
      <div className="ca-letter__addr">${SAMPLE_CONTACT.address.map((l) => html`<div key=${l}>${l}</div>`)}</div>
      <p>Dear Alex,</p>
      <div className="ca-letter__lines"><span /><span /><span /><span style=${{ width: '60%' }} /></div>
      <p className="ca-muted">${t?.label}</p>
    </div>`;
}

function ChannelRail({ msg, channelId, onSelect, onToggle, onReorder, setMsg }) {
  const [drag, setDrag] = useState(null);
  const [over, setOver] = useState(null);
  return html`
    <div className="ca-rail">
      <h4>Channels</h4>
      <p className="ca-muted ca-small">Each contact gets the first channel they can receive. Drag to change the order.</p>
      <div className="ca-channels">
        ${msg.channels.map((c, i) => html`
          <div
            key=${c.id}
            className=${cx('ca-channel', c.id === channelId && 'is-active', !c.enabled && 'is-off', over === i && drag !== i && 'is-over')}
            draggable=${true}
            onDragStart=${(e) => { setDrag(i); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.id); }}
            onDragOver=${(e) => { e.preventDefault(); setOver(i); }}
            onDragLeave=${() => setOver(null)}
            onDrop=${(e) => { e.preventDefault(); if (drag !== null) onReorder(drag, i); setDrag(null); setOver(null); }}
            onDragEnd=${() => { setDrag(null); setOver(null); }}
            onClick=${() => onSelect(c.id)}
          >
            <span className="ca-channel__grip"><${Icon} icon=${GripVertical} size=${14} /></span>
            <span className="ca-channel__rank">${i + 1}</span>
            <${Icon} icon=${CHANNELS[c.id].icon} size=${16} />
            <span className="ca-channel__name">
              ${CHANNELS[c.id].label}
              <small>${c.enabled ? `${c.variants.length} variant${c.variants.length > 1 ? 's' : ''}` : 'Off'}</small>
            </span>
            <label className="ca-miniswitch" onClick=${(e) => e.stopPropagation()}>
              <input type="checkbox" checked=${c.enabled} onChange=${(e) => onToggle(c.id, e.target.checked)} aria-label=${`Use ${CHANNELS[c.id].label}`} />
              <span />
            </label>
          </div>`)}
      </div>
      <div className="ca-rail__opt">
        <${Toggle} checked=${msg.respectPreference} onChange=${(respectPreference) => setMsg({ ...msg, respectPreference })} label="Preferred channel first" description="Use the contact's preferred channel when it's switched on here." />
      </div>
    </div>`;
}

function ContentTab({ msg, setMsg, channelId, setChannelId, variantId, setVariantId }) {
  const [device, setDevice] = useState('desktop');
  const channel = msg.channels.find((c) => c.id === channelId);
  const variant = channel.variants.find((v) => v.id === variantId) ?? channel.variants[0];

  const setChannel = (patch) => setMsg({ ...msg, channels: msg.channels.map((c) => (c.id === channelId ? { ...c, ...patch } : c)) });
  const setVariant = (patch) => setChannel({ variants: channel.variants.map((v) => (v.id === variant.id ? { ...v, ...patch } : v)) });
  const addVariant = (kind) => {
    const letter = [...LETTERS].find((l) => !channel.variants.some((v) => v.letter === l));
    const base = kind === 'duplicate' ? { ...clone(variant), id: undefined, letter: undefined } : {};
    if (kind === 'subject') Object.assign(base, { mode: 'subject', body: '' });
    if (kind === 'full' && channel.id === 'email') Object.assign(base, { from: variant.from, cta: variant.cta, ctaUrl: variant.ctaUrl });
    delete base.id;
    delete base.letter;
    const v = newVariant(channel.id, letter, base);
    const variants = [...channel.variants, v];
    const w = evenWeights(variants.length);
    setChannel({ enabled: true, variants: variants.map((x, i) => ({ ...x, weight: w[i] })) });
    setVariantId(v.id);
  };
  const removeVariant = (id) => {
    const variants = channel.variants.filter((v) => v.id !== id);
    const w = evenWeights(variants.length);
    setChannel({ variants: variants.map((x, i) => ({ ...x, weight: w[i] })) });
    setVariantId(variants[0].id);
  };
  const reorder = (from, to) => {
    const channels = [...msg.channels];
    const [moved] = channels.splice(from, 1);
    channels.splice(to, 0, moved);
    setMsg({ ...msg, channels });
  };
  const Editor = EDITORS[channel.id];
  const canAdd = channel.variants.length < 6;

  return html`
    <div className="ca-msgcontent">
      <${ChannelRail}
        msg=${msg}
        channelId=${channelId}
        setMsg=${setMsg}
        onSelect=${(id) => { setChannelId(id); setVariantId(msg.channels.find((c) => c.id === id).variants[0].id); }}
        onToggle=${(id, enabled) => setMsg({ ...msg, channels: msg.channels.map((c) => (c.id === id ? { ...c, enabled } : c)) })}
        onReorder=${reorder}
      />
      <div className="ca-msgedit">
        <div className="ca-varbar">
          <div className="ca-vartabs" role="tablist">
            ${channel.variants.map((v) => html`
              <button key=${v.id} type="button" role="tab" aria-selected=${v.id === variant.id} className=${cx('ca-vartab', v.id === variant.id && 'is-active')} onClick=${() => setVariantId(v.id)}>
                <span className="ca-vartab__letter">${v.letter}</span>
                <span className="ca-vartab__meta">
                  ${channel.id === 'email' && v.mode === 'subject' ? 'Subject test' : 'Variant'}
                  ${channel.variants.length > 1 || msg.testing.holdout ? html`<small>${shareLabel(msg, v.weight)}</small>` : null}
                </span>
              </button>`)}
          </div>
          <${Menu}
            trigger=${({ toggle }) => html`<${Button} size="sm" icon=${Plus} onClick=${toggle} disabled=${!canAdd}>Add ${CHANNELS[channel.id].label} variant<//>`}
            items=${[
              { label: 'New variant', hint: channel.id === 'email' ? 'Different subject and content' : 'Start from scratch', icon: Plus, onClick: () => addVariant('full') },
              channel.id === 'email' ? { label: 'Subject line variant', hint: `Reuses the content of variant ${channel.variants[0].letter}`, icon: Type, onClick: () => addVariant('subject') } : null,
              { label: `Duplicate variant ${variant.letter}`, hint: 'Copy it, then change one thing', icon: Copy, onClick: () => addVariant('duplicate') },
            ]}
          />
          ${channel.variants.length > 1 ? html`
            <${Menu}
              trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} label="Variant options" onClick=${toggle} />`}
              items=${[{ label: `Delete variant ${variant.letter}`, icon: Trash2, danger: true, onClick: () => removeVariant(variant.id) }]}
            />` : null}
        </div>
        ${!channel.enabled ? html`
          <div className="ca-offbanner">
            <span>${CHANNELS[channel.id].label} is switched off for this message, so nobody receives this version.</span>
            <${Button} size="sm" variant="primary" onClick=${() => setChannel({ enabled: true })}>Switch on<//>
          </div>` : null}
        <div className="ca-msgedit__form">
          <${Editor} channel=${channel} variant=${variant} set=${setVariant} setVariantMode=${(mode) => {
            const src = contentSource(channel, variant);
            setVariant({ mode, body: src.body, format: src.format, html: src.html, cta: src.cta, ctaUrl: src.ctaUrl });
          }} />
        </div>
      </div>
      <div className="ca-msgpreview">
        <div className="ca-msgpreview__bar">
          <span>Preview as <strong>${SAMPLE_CONTACT.name}</strong></span>
          ${channel.id === 'email' ? html`
            <${Segmented} size="sm" value=${device} onChange=${setDevice} options=${[{ value: 'desktop', label: '', icon: Monitor }, { value: 'mobile', label: '', icon: Smartphone }]} />` : null}
        </div>
        <div className="ca-msgpreview__stage">
          <${Preview} channel=${channel} variant=${variant} device=${device} />
        </div>
      </div>
    </div>`;
}

function TestingTab({ msg, setMsg, goToContent }) {
  const t = msg.testing;
  const setT = (patch) => setMsg({ ...msg, testing: { ...t, ...patch } });
  const setWeights = (channelId, weights) => setMsg({
    ...msg,
    channels: msg.channels.map((c) => (c.id === channelId ? { ...c, variants: c.variants.map((v, i) => ({ ...v, weight: weights[i] })) } : c)),
  });
  const channels = msg.channels.filter((c) => c.enabled);
  const scale = 1 - holdoutShare(msg);
  const holdoutPct = t.holdout ? t.holdoutPct : 0;
  const describe = (c, v) => ({ email: fillTokens(v.subject), sms: fillTokens(v.text), inapp: fillTokens(v.title) }[c.id] ?? v.template) || 'Untitled';
  return html`
    <div className="ca-tabpage">
      <div className="ca-tabpage__main">
        <${Section} title="Traffic split" description="How contacts are divided between the variants of each channel. The holdout gets nothing at this step, so you can measure the message's real effect on giving.">
          ${channels.map((c) => html`
            <div className="ca-splitcard" key=${c.id}>
              <header>
                <span className="ca-row"><${Icon} icon=${CHANNELS[c.id].icon} size=${15} /><strong>${CHANNELS[c.id].label}</strong></span>
                ${c.variants.length > 1 ? html`<${Button} size="sm" variant="ghost" onClick=${() => setWeights(c.id, evenWeights(c.variants.length))}>Split evenly<//>` : null}
              </header>
              ${c.variants.length > 1 ? c.variants.map((v, i) => html`
                <div className="ca-weightrow" key=${v.id}>
                  <span className="ca-chip">${v.letter}</span>
                  <span className="ca-weightrow__desc" title=${describe(c, v)}>${describe(c, v)}</span>
                  <input
                    type="range"
                    min="0"
                    max=${100 * scale}
                    step="any"
                    value=${v.weight * scale}
                    aria-label=${`Share for variant ${v.letter}`}
                    onChange=${(e) => setWeights(c.id, rebalance(c.variants.map((x) => x.weight), i, Number(e.target.value) / scale))}
                  />
                  <span className="ca-weightrow__pct">${shareLabel(msg, v.weight)}</span>
                </div>`) : null}
              ${c.variants.length === 1 ? html`
                <div className="ca-weightrow">
                  <span className="ca-chip">${c.variants[0].letter}</span>
                  <span className="ca-weightrow__desc">${describe(c, c.variants[0])}</span>
                  <span className="ca-weightrow__pct">${shareLabel(msg, 100)}</span>
                </div>` : null}
              <div className="ca-weightrow is-holdout">
                <span className="ca-chip">—</span>
                <span className="ca-weightrow__desc">Holdout: gets nothing</span>
                <input
                  type="range"
                  min="0"
                  max="50"
                  value=${holdoutPct}
                  aria-label="Holdout size"
                  onChange=${(e) => setT({ holdout: Number(e.target.value) > 0, holdoutPct: Number(e.target.value) })}
                />
                <span className="ca-weightrow__pct">${holdoutPct}%</span>
              </div>
              ${c.variants.length === 1 ? html`
                <div className="ca-splitcard__empty">
                  <span className="ca-muted">${holdoutPct ? 'One version, tested against the holdout.' : 'One version: no test yet.'}</span>
                  <${Button} size="sm" icon=${Plus} onClick=${() => goToContent(c.id)}>Add a variant<//>
                </div>` : null}
            </div>`)}
        <//>
        <${Section} title="Choosing a winner">
          <${RadioCards}
            value=${t.winner}
            onChange=${(winner) => setT({ winner })}
            options=${[
              { value: 'auto', icon: FlaskConical, label: 'Automatically', description: 'Pick a winner once the result is statistically significant' },
              { value: 'manual', icon: Send, label: 'Manually', description: 'Keep the split until you pick a winner in Results' },
            ]}
          />
          ${t.winner === 'auto' ? html`
            <div className="ca-grid2">
              <${Field} label="Measure success by"><${Select} value=${t.metric} options=${METRICS.map((m) => ({ value: m.id, label: m.label }))} onChange=${(metric) => setT({ metric })} /><//>
              <${Field} label="Minimum contacts per variant"><${NumberInput} value=${t.minSample} min=${100} onChange=${(minSample) => setT({ minSample })} /><//>
            </div>
            <${Field} label="Confidence required">
              <${Segmented} value=${String(t.confidence)} onChange=${(c) => setT({ confidence: Number(c) })} options=${['90', '95', '99'].map((c) => ({ value: c, label: `${c}%` }))} />
            <//>
            <${Field} label="When a winner is found">
              <${Select} value=${t.afterWin} onChange=${(afterWin) => setT({ afterWin })} options=${[{ value: 'send_winner', label: 'Send the winner to everyone from then on' }, { value: 'notify', label: 'Keep the split and notify me' }]} />
            <//>` : null}
        <//>
      </div>
      <aside className="ca-tabpage__aside">
        <div className="ca-explain">
          <${Icon} icon=${FlaskConical} size=${18} />
          <h4>How the test works</h4>
          <p>Each contact is assigned a variant at random when they reach this step, using the split on the left.</p>
          <p>Significance is checked once every variant has the minimum number of contacts, and again on each scheduled run. Checks are adjusted for repeated looks, so an early lucky streak doesn't produce a false winner.</p>
          <p>Variants of different channels are compared only within their channel.</p>
        </div>
      </aside>
    </div>`;
}

function DeliveryTab({ msg, setMsg, defaults }) {
  const d = msg.delivery;
  const setD = (patch) => setMsg({ ...msg, delivery: { ...d, ...patch } });
  return html`
    <div className="ca-tabpage">
      <div className="ca-tabpage__main">
        <${Section} title="Send time">
          <${RadioCards}
            value=${d.override ? 'custom' : 'default'}
            onChange=${(v) => setD({ override: v === 'custom' })}
            options=${[
              { value: 'default', icon: Clock, label: 'Use the automation\'s send window', description: `${daysLabel(defaults.windowDays)}, ${defaults.windowStart}–${defaults.windowEnd}` },
              { value: 'custom', icon: Clock, label: 'Custom for this message', description: 'e.g. send texts only on weekday evenings' },
            ]}
          />
          ${d.override ? html`
            <div className="ca-grid2">
              <${Field} label="Not before"><${Input} type="time" value=${d.start} onChange=${(e) => setD({ start: e.target.value })} /><//>
              <${Field} label="Not after"><${Input} type="time" value=${d.end} onChange=${(e) => setD({ end: e.target.value })} /><//>
            </div>
            <${Field} label="On these days"><${DayPicker} value=${d.days} onChange=${(days) => setD({ days })} /><//>` : null}
          <${Toggle} checked=${d.contactTz} onChange=${(contactTz) => setD({ contactTz })} label="Use each contact's time zone" description="Worked out from their address. Others use the site's default time zone." />
          <p className="ca-note"><${Icon} icon=${Info} size=${14} /><span>Contacts who reach this step outside the window wait here until it opens.</span></p>
        <//>
        <${Section} title="Frequency caps">
          <${RadioCards}
            value=${d.caps}
            onChange=${(caps) => setD({ caps })}
            options=${[
              { value: 'respect', icon: Gauge, label: 'Respect global caps', description: 'Wait until the contact is under their limit' },
              { value: 'ignore', icon: Send, label: 'Always send', description: 'For receipts and service messages' },
            ]}
          />
          <div className="ca-caps">
            ${GLOBAL_CAPS.map((c) => html`<span key=${c.channel}><strong>${c.channel}</strong> ${c.limit} per ${c.window}</span>`)}
          </div>
          <p className="ca-muted ca-small">Global caps count messages from every automation and from CiviMail.</p>
        <//>
        <${Section} title="If sending fails">
          <${Select}
            value=${d.failure}
            onChange=${(failure) => setD({ failure })}
            options=${[
              { value: 'default', label: 'Use the automation default' },
              { value: 'skip', label: 'Skip this step and continue' },
              { value: 'exit', label: 'Remove the contact from the automation' },
              { value: 'retry', label: 'Retry' },
            ]}
          />
          ${d.failure === 'retry' ? html`
            <div className="ca-row ca-row--wrap ca-sentence">
              <span>Every</span>
              <${NumberInput} value=${d.retryEvery} min=${1} onChange=${(retryEvery) => setD({ retryEvery })} />
              <${Select} value=${d.retryUnit} options=${['minutes', 'hours', 'days']} onChange=${(retryUnit) => setD({ retryUnit })} />
              <span>up to</span>
              <${NumberInput} value=${d.retryTimes} min=${1} max=${10} suffix="times" onChange=${(retryTimes) => setD({ retryTimes })} />
              <span>then</span>
              <${Select} value=${d.retryThen} options=${[{ value: 'skip', label: 'skip the step' }, { value: 'exit', label: 'exit' }]} onChange=${(retryThen) => setD({ retryThen })} />
            </div>` : null}
        <//>
      </div>
      <aside className="ca-tabpage__aside">
        <div className="ca-explain">
          <${Icon} icon=${Send} size=${18} />
          <h4>Who gets what</h4>
          <p>Channels are tried in the order set on the Content tab. Channels a contact can't receive, such as no mobile number, an opt-out or a bad address, are always skipped.</p>
          <p>If no channel works, the contact moves on without a message.</p>
        </div>
      </aside>
    </div>`;
}

export function MessageEditor({ node, opts, settings, onSave, onClose }) {
  const [draft, setDraft] = useState(() => clone(node.data));
  const [tab, setTab] = useState(opts?.tab || 'content');
  const msg = draft.message;
  const firstEnabled = msg.channels.find((c) => c.enabled) ?? msg.channels[0];
  const [channelId, setChannelId] = useState(opts?.add || firstEnabled.id);
  const [variantId, setVariantId] = useState(null);
  const setMsg = (message) => setDraft({ ...draft, message });

  useEffect(() => {
    if (!opts?.add) return;
    const message = clone(draft.message);
    const ch = message.channels.find((c) => c.id === opts.add);
    const letter = [...LETTERS].find((l) => !ch.variants.some((v) => v.letter === l));
    const base = ch.enabled ? { ...clone(ch.variants[0]) } : {};
    delete base.id;
    delete base.letter;
    if (ch.enabled) {
      const v = newVariant(ch.id, letter, base);
      ch.variants.push(v);
      setVariantId(v.id);
    }
    else {
      setVariantId(ch.variants[0].id);
    }
    ch.enabled = true;
    const w = evenWeights(ch.variants.length);
    ch.variants.forEach((v, i) => (v.weight = w[i]));
    setDraft({ ...draft, message });
  }, []);

  const warnings = messageWarnings(msg);
  const header = html`
    <header className="ca-msghead">
      <span className="ca-node__icon" style=${{ '--c': '#3e63dd' }}><${Icon} icon=${Mail} size=${16} /></span>
      <div className="ca-msghead__title">
        <small>Send message</small>
        <input className="ca-inlineinput" value=${draft.name} aria-label="Message name" onChange=${(e) => setDraft({ ...draft, name: e.target.value })} />
      </div>
      <${Segmented}
        value=${tab}
        onChange=${setTab}
        options=${[{ value: 'content', label: 'Content' }, { value: 'testing', label: 'A/B testing' }, { value: 'delivery', label: 'Delivery' }]}
      />
      <div className="ca-msghead__actions">
        ${warnings.length ? html`<span className="ca-inlinewarn" title=${warnings.join('\n')}><${Icon} icon=${TriangleAlert} size=${14} />${warnings.length} to fix</span>` : null}
        <${Button} variant="ghost" onClick=${onClose}>Cancel<//>
        <${Button} variant="primary" onClick=${() => onSave(draft)}>Save message<//>
      </div>
    </header>`;

  return html`
    <${Modal} open=${true} onClose=${onClose} title="Edit message" size="full" header=${header} className="ca-msgmodal">
      ${tab === 'content' ? html`
        <${ContentTab}
          msg=${msg}
          setMsg=${setMsg}
          channelId=${channelId}
          setChannelId=${setChannelId}
          variantId=${variantId}
          setVariantId=${setVariantId}
        />` : null}
      ${tab === 'testing' ? html`<${TestingTab} msg=${msg} setMsg=${setMsg} goToContent=${(id) => { setChannelId(id); setTab('content'); }} />` : null}
      ${tab === 'delivery' ? html`<${DeliveryTab} msg=${msg} setMsg=${setMsg} defaults=${settings} />` : null}
    <//>`;
}

export { TIMEZONES, RotateCcw };
