import { html, createRoot } from '../lib/vendor.js';
import { App } from './app.js';

// Mount outside Civi's .crm-container so its form and table styles don't leak in,
// and fill the window below the CiviCRM menu bar.
const root = document.createElement('div');
root.id = 'civiautomate';
root.className = 'ca-app';
document.body.appendChild(root);
document.body.classList.add('ca-fullscreen');

// The menu bar is inserted after page load (into body or #crm-container,
// depending on its position setting) and is position: fixed, so measure its
// box rather than relying on offsetParent, which is null for fixed elements.
const menuSize = new ResizeObserver(() => fitBelowMenu());
let watchedMenu = null;

function fitBelowMenu() {
  const menu = document.getElementById('civicrm-menu');
  if (menu && menu !== watchedMenu) {
    menuSize.observe(menu);
    watchedMenu = menu;
  }
  const box = menu?.getBoundingClientRect();
  root.style.top = `${box?.height ? Math.max(0, Math.round(box.bottom)) : 0}px`;
}

fitBelowMenu();
window.addEventListener('resize', fitBelowMenu);
const pageChanges = new MutationObserver(fitBelowMenu);
pageChanges.observe(document.body, { childList: true, attributes: true, attributeFilter: ['class'] });
const container = document.getElementById('crm-container');
if (container) {
  pageChanges.observe(container, { childList: true });
}

createRoot(root).render(html`<${App} />`);
