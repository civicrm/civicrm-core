import { React, html } from '../lib/vendor.js';
import { AutomationList } from './list.js';
import { Builder } from './builder.js';
import { PriorityPage } from './priorities.js';

function parse() {
  if (location.hash.startsWith('#/priorities')) return { page: 'priorities' };
  const id = location.hash.match(/^#\/automation\/([\w-]+)/)?.[1];
  return id ? { page: 'builder', id } : { page: 'list' };
}

export function App() {
  const [route, setRoute] = React.useState(parse);
  React.useEffect(() => {
    const onHash = () => setRoute(parse());
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, []);
  const open = (id) => {
    location.hash = id ? `#/automation/${id}` : '#/';
  };
  const priorities = () => {
    location.hash = '#/priorities';
  };
  if (route.page === 'builder') return html`<${Builder} key=${route.id} id=${route.id} onBack=${() => open(null)} />`;
  if (route.page === 'priorities') return html`<${PriorityPage} onBack=${() => open(null)} onOpen=${open} />`;
  return html`<${AutomationList} onOpen=${open} onPriorities=${priorities} />`;
}
