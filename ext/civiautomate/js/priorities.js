import {
  React, html, DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, restrictToParentElement, restrictToVerticalAxis,
  SortableContext, arrayMove, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy, DndCSS,
  ArrowLeft, GripVertical, Ellipsis, ArrowUp, ArrowDown, ArrowUpToLine, ArrowDownToLine, ChevronRight, ListOrdered, Info,
} from '../lib/vendor.js';
import { useAutomations, usePriorityOrder, setPriorityOrder } from './store.js';
import { StatusBadge, triggerText } from './list.js';
import { GLOBAL_CAPS } from './data.js';
import { Icon, IconButton, Menu } from './ui.js';
import { cx } from './util.js';

const { useMemo } = React;

function Row({ automation, rank, total, move, onOpen }) {
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({ id: automation.id });
  const style = { transform: DndCSS.Transform.toString(transform), transition };
  return html`
    <li ref=${setNodeRef} style=${style} className=${cx('ca-prow', isDragging && 'is-dragging', automation.status !== 'active' && 'is-inactive')}>
      <button type="button" ref=${setActivatorNodeRef} className="ca-prow__grip" aria-label=${`Move ${automation.name}`} ...${attributes} ...${listeners}>
        <${Icon} icon=${GripVertical} size=${16} />
      </button>
      <span className="ca-prow__rank">${rank}</span>
      <button type="button" className="ca-prow__name" onClick=${() => onOpen(automation.id)}>
        <strong>${automation.name}</strong>
        <small>${triggerText(automation)}</small>
      </button>
      <${StatusBadge} status=${automation.status} />
      <${Menu}
        trigger=${({ toggle }) => html`<${IconButton} icon=${Ellipsis} size="sm" label="Move" onClick=${toggle} />`}
        items=${[
          rank > 1 ? { label: 'Move to top', icon: ArrowUpToLine, onClick: () => move(automation.id, 0) } : null,
          rank > 1 ? { label: 'Move up', icon: ArrowUp, onClick: () => move(automation.id, rank - 2) } : null,
          rank < total ? { label: 'Move down', icon: ArrowDown, onClick: () => move(automation.id, rank) } : null,
          rank < total ? { label: 'Move to bottom', icon: ArrowDownToLine, onClick: () => move(automation.id, total - 1) } : null,
          '-',
          { label: 'Open automation', icon: ChevronRight, onClick: () => onOpen(automation.id) },
        ]}
      />
    </li>`;
}

function Example({ automations }) {
  const live = automations.filter((a) => a.status === 'active');
  if (live.length < 2) return null;
  const [first, second] = [live[0], live[live.length - 1]];
  const email = GLOBAL_CAPS.find((c) => c.channel === 'Email');
  return html`
    <div className="ca-prio-example">
      <h4>Example</h4>
      <p>Alex can get ${email.limit} emails per ${email.window} and has already had ${email.limit - 1}. Today both of these want to email Alex:</p>
      <ol>
        <li><strong>${first.name}</strong><span className="ca-prio-example__ok">sends</span></li>
        <li><strong>${second.name}</strong><span className="ca-prio-example__wait">waits for room</span></li>
      </ol>
    </div>`;
}

export function PriorityPage({ onBack, onOpen }) {
  const automations = useAutomations();
  const order = usePriorityOrder();
  const byId = useMemo(() => Object.fromEntries(automations.map((a) => [a.id, a])), [automations]);
  // Always-on automations ignore caps, so they have no place in the order.
  const ordered = order.map((id) => byId[id]).filter((a) => a && !a.settings.ignoreCaps);
  const visible = ordered.map((a) => a.id);
  const alwaysOn = automations.filter((a) => a.settings.ignoreCaps);
  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  );
  const move = (id, to) => {
    const moved = arrayMove(visible, visible.indexOf(id), to);
    setPriorityOrder([...moved, ...order.filter((x) => !visible.includes(x))]);
  };
  const name = (id) => byId[id]?.name ?? 'Automation';
  const announcements = {
    onDragStart: ({ active }) => `Picked up ${name(active.id)}, position ${visible.indexOf(active.id) + 1} of ${visible.length}.`,
    onDragOver: ({ active, over }) => (over ? `${name(active.id)} would move to position ${visible.indexOf(over.id) + 1}.` : ''),
    onDragEnd: ({ active, over }) => (over ? `${name(active.id)} moved to position ${visible.indexOf(over.id) + 1}.` : `${name(active.id)} was not moved.`),
    onDragCancel: ({ active }) => `Moving ${name(active.id)} was cancelled.`,
  };

  return html`
    <div className="ca-page">
      <header className="ca-pagehead">
        <div className="ca-brand">
          <${IconButton} icon=${ArrowLeft} label="Back to automations" onClick=${onBack} />
          <span className="ca-brand__mark"><${Icon} icon=${ListOrdered} size=${18} /></span>
          <div>
            <h1>Priority order</h1>
            <p>Drag automations into the order they should get to send in. Changes save as you go.</p>
          </div>
        </div>
      </header>

      <div className="ca-prio-layout">
        <div>
          <${DndContext}
            sensors=${sensors}
            collisionDetection=${closestCenter}
            modifiers=${[restrictToVerticalAxis, restrictToParentElement]}
            accessibility=${{ announcements }}
            onDragEnd=${({ active, over }) => over && active.id !== over.id && move(active.id, visible.indexOf(over.id))}
          >
            <${SortableContext} items=${visible} strategy=${verticalListSortingStrategy}>
              <ol className="ca-plist">
                ${ordered.map((a, i) => html`<${Row} key=${a.id} automation=${a} rank=${i + 1} total=${ordered.length} move=${move} onOpen=${onOpen} />`)}
              </ol>
            <//>
          <//>
          <p className="ca-muted ca-small ca-plist__foot">New automations start at the bottom.</p>
          ${alwaysOn.length ? html`
            <div className="ca-alwayson">
              <h4>Always on</h4>
              <p className="ca-muted ca-small">These ignore frequency caps, so they aren't in the order. Change this in an automation's settings.</p>
              <ul>
                ${alwaysOn.map((a) => html`
                  <li key=${a.id}>
                    <button type="button" onClick=${() => onOpen(a.id)}>${a.name}</button>
                    <${StatusBadge} status=${a.status} />
                  </li>`)}
              </ul>
            </div>` : null}
        </div>
        <aside className="ca-explain ca-prio-aside">
          <${Icon} icon=${Info} size=${18} />
          <h4>How the order is used</h4>
          <p>Every contact has frequency caps, such as ${GLOBAL_CAPS.map((c) => `${c.limit} ${c.channel === 'Direct mail' ? 'letter' : c.channel} per ${c.window}`).slice(0, 2).join(' and ')}. They count messages from every automation and from CiviMail.</p>
          <p>When several automations want to message a contact who is close to a cap, the one higher on this list sends first. The others wait until there's room again.</p>
          <p><strong>Always on</strong> automations, such as receipts and payment problems, skip the queue and ignore caps. Their messages still count toward the caps.</p>
          <${Example} automations=${ordered} />
        </aside>
      </div>
    </div>`;
}
