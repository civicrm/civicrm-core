import { html, Trophy, ChartColumn, FlaskConical, Users } from '../lib/vendor.js';
import { BLOCKS } from './blocks.js';
import { CHANNELS, METRICS } from './message.js';
import { Icon, Button, Empty, Section, Badge } from './ui.js';
import { fmt, pct, money, cx } from './util.js';

const rate = (v, key) => (v.sent ? v[key] / v.sent : 0);

function Bars({ rows }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return html`
    <div className="ca-bars">
      ${rows.map((r) => html`
        <div className="ca-bars__row" key=${r.label}>
          <span className="ca-bars__label" title=${r.label}>${r.label}</span>
          <span className="ca-bars__track"><span className=${cx('ca-bars__fill', r.highlight && 'is-hi')} style=${{ width: `${(r.value / max) * 100}%` }} /></span>
          <span className="ca-bars__value">${r.text ?? fmt(r.value)}</span>
        </div>`)}
    </div>`;
}

function TestStatus({ node, cs, onDeclareWinner }) {
  const t = node.data.message.testing;
  const metric = METRICS.find((m) => m.id === t.metric)?.label.toLowerCase();
  const sorted = [...cs.variants].sort((a, b) => rate(b, cs.metricKey) - rate(a, cs.metricKey));
  const [best, next] = sorted;
  const lift = rate(next, cs.metricKey) ? rate(best, cs.metricKey) / rate(next, cs.metricKey) - 1 : 0;
  const minSent = Math.min(...cs.variants.map((v) => v.sent));
  const winner = cs.variants.find((v) => v.id === cs.winnerId);
  if (winner) {
    return html`
      <div className="ca-teststatus is-won">
        <${Icon} icon=${Trophy} size=${18} />
        <div>
          <strong>Variant ${winner.letter} won</strong>
          <p>${winner.id === best.id ? `+${(lift * 100).toFixed(0)}% ${metric} over the next best, ${pct(cs.conf, 0)} confidence.` : 'Chosen manually.'} Everyone now gets variant ${winner.letter}.</p>
          <${Button} size="sm" variant="ghost" onClick=${() => onDeclareWinner(node.id, cs.id, null)}>Resume test<//>
        </div>
      </div>`;
  }
  const progress = Math.min(1, minSent / t.minSample);
  return html`
    <div className="ca-teststatus">
      <${Icon} icon=${FlaskConical} size=${18} />
      <div>
        <strong>${t.winner === 'auto' ? 'Test running' : 'Test running: you pick the winner'}</strong>
        <p>Variant ${best.letter} is ahead by ${(lift * 100).toFixed(0)}% on ${metric} (${pct(cs.conf, 0)} confidence).</p>
        ${t.winner === 'auto' ? html`
          <div className="ca-progress"><span style=${{ width: `${progress * 100}%` }} /></div>
          <small>${progress < 1
            ? `${fmt(minSent)} of ${fmt(t.minSample)} contacts per variant before a winner can be picked`
            : `Waiting for ${t.confidence}% confidence`}</small>` : null}
        <div className="ca-row ca-row--wrap">
          ${cs.variants.map((v) => html`<${Button} key=${v.id} size="sm" onClick=${() => onDeclareWinner(node.id, cs.id, v.id)}>Pick ${v.letter}<//>`)}
        </div>
      </div>
    </div>`;
}

function MessageResults({ node, stat, onDeclareWinner }) {
  const m = stat.message;
  return html`
    ${m.channels.map((cs) => {
      const ch = CHANNELS[cs.id];
      const multi = cs.variants.length > 1;
      const sent = cs.variants.reduce((s, v) => s + v.sent, 0);
      return html`
        <${Section} key=${cs.id} title=${html`<span className="ca-row"><${Icon} icon=${ch.icon} size=${15} />${ch.label}</span>`} aside=${html`<${Badge}>${fmt(sent)} sent<//>`}>
          ${multi ? html`<${TestStatus} node=${node} cs=${cs} onDeclareWinner=${onDeclareWinner} />` : null}
          <table className="ca-table">
            <thead><tr><th>Variant</th><th>Sent</th>${cs.id !== 'mail' ? html`<th>Opened</th><th>Clicked</th>` : null}<th>Donated</th></tr></thead>
            <tbody>
              ${cs.variants.map((v) => html`
                <tr key=${v.id} className=${cx(cs.winnerId === v.id && 'is-winner')}>
                  <td><span className="ca-chip">${cs.winnerId === v.id ? html`<${Icon} icon=${Trophy} size=${11} />` : null}${v.letter}</span></td>
                  <td>${fmt(v.sent)}</td>
                  ${cs.id !== 'mail' ? html`<td>${pct(rate(v, 'opens'))}</td><td>${pct(rate(v, 'clicks'))}</td>` : null}
                  <td>${pct(rate(v, 'conversions'), 2)}</td>
                </tr>`)}
            </tbody>
          </table>
          ${multi ? html`<${Bars} rows=${cs.variants.map((v) => ({ label: `Variant ${v.letter}`, value: rate(v, cs.metricKey), text: pct(rate(v, cs.metricKey)), highlight: v.leading }))} />` : null}
        <//>`;
    })}
    ${m.held || m.unreachable ? html`
      <${Section} title="Not sent">
        <dl className="ca-dl">
          ${m.held ? html`<dt>Holdout group</dt><dd>${fmt(m.held)} contacts, used to measure lift</dd>` : null}
          <dt>No reachable channel</dt><dd>${fmt(m.unreachable)} contacts skipped this step</dd>
        </dl>
      <//>` : null}`;
}

export function NodeResults({ node, stat, onDeclareWinner }) {
  if (!stat || !stat.entered) {
    return html`<${Empty} icon=${ChartColumn} title="No data yet">Results appear here once contacts reach this block.<//>`;
  }
  const outs = BLOCKS[node.type].outputs(node.data);
  return html`
    <div className="ca-statgrid">
      <div><span>Entered</span><strong>${fmt(stat.entered)}</strong></div>
      ${['delay', 'waitEvent', 'waitUntil', 'message'].includes(node.type) ? html`<div><span>Waiting now</span><strong>${fmt(stat.waiting)}</strong></div>` : null}
      ${node.type === 'message' ? html`<div><span>Donated</span><strong>${fmt(stat.message.conversions)}</strong></div>` : null}
      ${stat.exited ? html`<div><span>Exited here</span><strong>${fmt(stat.exited)}</strong></div>` : null}
    </div>
    ${node.type === 'message' ? html`<${MessageResults} node=${node} stat=${stat} onDeclareWinner=${onDeclareWinner} />` : null}
    ${outs.length > 1 ? html`
      <${Section} title="Paths taken">
        <${Bars} rows=${outs.map((o) => ({ label: o.label, value: stat.outputs[o.id] ?? 0, text: `${fmt(stat.outputs[o.id] ?? 0)} · ${pct((stat.outputs[o.id] ?? 0) / (stat.entered || 1), 0)}` }))} />
      <//>` : null}`;
}

export function KpiBar({ totals }) {
  const items = [
    ['Joined', fmt(totals.entered)],
    ['In progress', fmt(totals.active)],
    ['Completed', fmt(totals.completed)],
    ['Exited early', fmt(totals.exitedEarly)],
    ['Donations', fmt(totals.conversions)],
    ['Revenue', money(totals.revenue)],
  ];
  return html`
    <div className="ca-kpis">
      <span className="ca-kpis__icon"><${Icon} icon=${Users} size=${15} /></span>
      ${items.map(([label, value]) => html`<div key=${label}><span>${label}</span><strong>${value}</strong></div>`)}
    </div>`;
}
