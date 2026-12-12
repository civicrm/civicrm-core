import { React, html } from '../lib/vendor.js';
import { AutomationList } from './list.js';
import { Builder } from './builder.js';

const parse = () => location.hash.match(/^#\/automation\/([\w-]+)/)?.[1] ?? null;

export function App() {
  const [id, setId] = React.useState(parse);
  React.useEffect(() => {
    const onHash = () => setId(parse());
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, []);
  const open = (next) => {
    location.hash = next ? `#/automation/${next}` : '#/';
  };
  return id
    ? html`<${Builder} key=${id} id=${id} onBack=${() => open(null)} />`
    : html`<${AutomationList} onOpen=${open} />`;
}
