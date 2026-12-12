import { React, html, createPortal, X, ChevronDown, Check } from '../lib/vendor.js';
import { cx, DAYS } from './util.js';

const { useState, useEffect, useRef } = React;

export const Icon = ({ icon, size = 16, className }) => html`<${icon} size=${size} strokeWidth=${1.75} className=${cx('ca-icon', className)} aria-hidden="true" />`;

export function Button({ variant = 'default', size, icon, children, className, ...props }) {
  return html`
    <button type="button" className=${cx('ca-btn', `ca-btn--${variant}`, size && `ca-btn--${size}`, !children && 'ca-btn--icon', className)} ...${props}>
      ${icon && html`<${Icon} icon=${icon} size=${size === 'sm' ? 14 : 16} />`}
      ${children}
    </button>`;
}

export function IconButton({ icon, label, active, size, className, ...props }) {
  return html`
    <button type="button" title=${label} aria-label=${label} className=${cx('ca-iconbtn', active && 'is-active', size && `ca-iconbtn--${size}`, className)} ...${props}>
      <${Icon} icon=${icon} size=${size === 'sm' ? 14 : 16} />
    </button>`;
}

export function Field({ label, hint, children, className }) {
  return html`
    <label className=${cx('ca-field', className)}>
      ${label && html`<span className="ca-field__label">${label}</span>`}
      ${children}
      ${hint && html`<span className="ca-field__hint">${hint}</span>`}
    </label>`;
}

export const Input = ({ className, ...props }) => html`<input className=${cx('ca-input', className)} ...${props} />`;

export const Textarea = ({ className, ...props }) => html`<textarea className=${cx('ca-input ca-textarea', className)} ...${props} />`;

export function Select({ value, onChange, options, placeholder, className, ...props }) {
  const opts = options.map((o) => (typeof o === 'string' ? { value: o, label: o } : o));
  return html`
    <span className=${cx('ca-select', className)}>
      <select value=${value ?? ''} onChange=${(e) => onChange(e.target.value)} ...${props}>
        ${placeholder && html`<option value="" disabled>${placeholder}</option>`}
        ${opts.map((o) => html`<option key=${o.value} value=${o.value}>${o.label}</option>`)}
      </select>
      <${Icon} icon=${ChevronDown} size=${14} />
    </span>`;
}

export function NumberInput({ value, onChange, min = 0, max, suffix, className }) {
  return html`
    <span className=${cx('ca-number', className)}>
      <input
        className="ca-input"
        type="number"
        min=${min}
        max=${max}
        value=${value}
        onChange=${(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))}
        onBlur=${(e) => e.target.value === '' && onChange(min)}
      />
      ${suffix && html`<span className="ca-number__suffix">${suffix}</span>`}
    </span>`;
}

export function Toggle({ checked, onChange, label, description }) {
  return html`
    <label className="ca-toggle">
      <span className="ca-toggle__text">
        <span>${label}</span>
        ${description && html`<small>${description}</small>`}
      </span>
      <input type="checkbox" role="switch" checked=${!!checked} onChange=${(e) => onChange(e.target.checked)} />
      <span className="ca-toggle__track" aria-hidden="true"><span /></span>
    </label>`;
}

export function Segmented({ value, onChange, options, size, className }) {
  return html`
    <div className=${cx('ca-seg', size && `ca-seg--${size}`, className)} role="radiogroup">
      ${options.map((o) => html`
        <button
          key=${o.value}
          type="button"
          role="radio"
          aria-checked=${value === o.value}
          className=${cx('ca-seg__item', value === o.value && 'is-active')}
          onClick=${() => onChange(o.value)}
        >
          ${o.icon && html`<${Icon} icon=${o.icon} size=${14} />`}${o.label}
        </button>`)}
    </div>`;
}

export function RadioCards({ value, onChange, options }) {
  return html`
    <div className="ca-radiocards">
      ${options.map((o) => html`
        <button key=${o.value} type="button" className=${cx('ca-radiocard', value === o.value && 'is-active')} onClick=${() => onChange(o.value)}>
          ${o.icon && html`<span className="ca-radiocard__icon"><${Icon} icon=${o.icon} size=${16} /></span>`}
          <span className="ca-radiocard__text">
            <strong>${o.label}</strong>
            ${o.description && html`<small>${o.description}</small>`}
          </span>
          <span className="ca-radiocard__check">${value === o.value && html`<${Icon} icon=${Check} size=${14} />`}</span>
        </button>`)}
    </div>`;
}

export function DayPicker({ value, onChange }) {
  const toggle = (d) => onChange(value.includes(d) ? value.filter((x) => x !== d) : [...value, d].sort());
  return html`
    <div className="ca-days">
      ${DAYS.map((label, d) => html`
        <button key=${d} type="button" aria-pressed=${value.includes(d)} className=${cx('ca-day', value.includes(d) && 'is-active')} onClick=${() => toggle(d)}>
          ${label.slice(0, 2)}
        </button>`)}
    </div>`;
}

export const Badge = ({ tone = 'neutral', children, className }) => html`<span className=${cx('ca-badge', `ca-badge--${tone}`, className)}>${children}</span>`;

export function Section({ title, description, children, aside }) {
  return html`
    <section className="ca-section">
      ${title && html`
        <header className="ca-section__head">
          <div>
            <h3>${title}</h3>
            ${description && html`<p>${description}</p>`}
          </div>
          ${aside}
        </header>`}
      <div className="ca-section__body">${children}</div>
    </section>`;
}

// Escape closes only the top-most open dialog.
const escapeStack = [];
window.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && escapeStack.length) escapeStack[escapeStack.length - 1].current();
});

function useEscape(open, onClose) {
  const handler = useRef(onClose);
  handler.current = onClose;
  useEffect(() => {
    if (!open) return undefined;
    escapeStack.push(handler);
    return () => escapeStack.splice(escapeStack.indexOf(handler), 1);
  }, [open]);
}

const portalRoot = () => document.getElementById('civiautomate') || document.body;

export function Modal({ open, onClose, title, subtitle, size = 'md', children, footer, header, className }) {
  useEscape(open, onClose);
  if (!open) return null;
  return createPortal(html`
    <div className="ca-overlay" onMouseDown=${(e) => e.target === e.currentTarget && onClose()}>
      <div className=${cx('ca-modal', `ca-modal--${size}`, className)} role="dialog" aria-modal="true" aria-label=${title}>
        ${header || html`
          <header className="ca-modal__head">
            <div>
              <h2>${title}</h2>
              ${subtitle && html`<p>${subtitle}</p>`}
            </div>
            <${IconButton} icon=${X} label="Close" onClick=${onClose} />
          </header>`}
        <div className="ca-modal__body">${children}</div>
        ${footer && html`<footer className="ca-modal__foot">${footer}</footer>`}
      </div>
    </div>`, portalRoot());
}

export function Drawer({ open, onClose, title, subtitle, children, footer }) {
  useEscape(open, onClose);
  if (!open) return null;
  return createPortal(html`
    <div className="ca-overlay ca-overlay--drawer" onMouseDown=${(e) => e.target === e.currentTarget && onClose()}>
      <aside className="ca-drawer" role="dialog" aria-modal="true" aria-label=${title}>
        <header className="ca-modal__head">
          <div>
            <h2>${title}</h2>
            ${subtitle && html`<p>${subtitle}</p>`}
          </div>
          <${IconButton} icon=${X} label="Close" onClick=${onClose} />
        </header>
        <div className="ca-drawer__body">${children}</div>
        ${footer && html`<footer className="ca-modal__foot">${footer}</footer>`}
      </aside>
    </div>`, portalRoot());
}

export function Confirm({ open, title, message, confirmLabel = 'Confirm', danger, onConfirm, onClose }) {
  return html`
    <${Modal} open=${open} onClose=${onClose} title=${title} size="sm" footer=${html`
      <${Button} variant="ghost" onClick=${onClose}>Cancel<//>
      <${Button} variant=${danger ? 'danger' : 'primary'} onClick=${() => { onConfirm(); onClose(); }}>${confirmLabel}<//>
    `}>
      <p className="ca-muted">${message}</p>
    <//>`;
}

// Dropdown menu anchored to its trigger; items: {label, icon, onClick, danger, hint} or '-'.
export function Menu({ trigger, items, align = 'end', className }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);
  useEffect(() => {
    if (!open) return undefined;
    const close = (e) => !ref.current?.contains(e.target) && setOpen(false);
    // Capture phase, so Escape closes only the menu and not a dialog around it.
    const esc = (e) => {
      if (e.key === 'Escape') {
        e.stopPropagation();
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', close);
    window.addEventListener('keydown', esc, true);
    return () => {
      document.removeEventListener('mousedown', close);
      window.removeEventListener('keydown', esc, true);
    };
  }, [open]);
  return html`
    <div className=${cx('ca-menu', className)} ref=${ref}>
      ${trigger({ open, toggle: () => setOpen(!open) })}
      ${open && html`
        <div className=${cx('ca-menu__pop', `ca-menu__pop--${align}`)} role="menu">
          ${items.filter(Boolean).map((it, i) => (it === '-'
            ? html`<hr key=${i} />`
            : html`
              <button
                key=${i}
                type="button"
                role="menuitem"
                className=${cx('ca-menu__item', it.danger && 'is-danger')}
                disabled=${it.disabled}
                onClick=${() => { setOpen(false); it.onClick(); }}
              >
                ${it.icon && html`<${Icon} icon=${it.icon} size=${15} />`}
                <span>
                  ${it.label}
                  ${it.hint && html`<small>${it.hint}</small>`}
                </span>
              </button>`))}
        </div>`}
    </div>`;
}

export function Empty({ icon, title, children }) {
  return html`
    <div className="ca-empty">
      ${icon && html`<span className="ca-empty__icon"><${Icon} icon=${icon} size=${20} /></span>`}
      <strong>${title}</strong>
      ${children && html`<p>${children}</p>`}
    </div>`;
}
