// Saved searches for the demo, kept in this browser's localStorage like the
// automations. Counts come from the estimator in sk-model.js.
import { React } from '../lib/vendor.js';
import { exactCount, newGroup } from './sk-model.js';
import { NOUNS } from './search-fields.js';
import { uid } from './util.js';

const KEY = 'civiautomate.searches.v1';
const listeners = new Set();

const c = (field, op, value = null) => ({ id: uid('c'), kind: 'cond', field, op, value });
const all = (...children) => newGroup('AND', children);
const any = (...children) => newGroup('OR', children);
const days = (n) => ({ n, unit: 'days' });

function samples() {
  return [
    { id: 'first_gift_24h', label: 'First-time donors (last 24 hours)', entity: 'Contribution', tree: all(c('is_first_gift', 'YES'), c('receive_date', 'LAST', days(1)), c('contrib_status', 'IN', ['Completed'])) },
    { id: 'new_donors_7d', label: 'New donors: last 7 days', entity: 'Contact', tree: all(c('gift_count', '=', 1), c('last_gift_date', 'LAST', days(7))) },
    { id: 'lybunt', label: 'Gave last year, not this year', entity: 'Contact', tree: all(c('giving_last_year', '>', 0), c('giving_this_year', '=', 0), c('is_opt_out', 'NO'), c('is_deceased', 'NO')) },
    { id: 'recurring_active', label: 'Active monthly donors', entity: 'ContributionRecur', tree: all(c('recur_status', 'IN', ['In progress'])) },
    { id: 'recurring_failed', label: 'Monthly payment failed', entity: 'ContributionRecur', tree: all(c('recur_status', 'IN', ['Failing']), c('failure_count', '>=', 1)) },
    {
      id: 'major_prospects',
      label: 'Major gift prospects',
      entity: 'Contact',
      tree: all(any(c('groups', 'IN', ['Major donors']), c('tags', 'IN', ['Prospect']), c('largest_gift', '>=', 1000)), c('is_deceased', 'NO'), c('tags', 'NOT_IN', ['Do not solicit'])),
    },
    { id: 'donated_30d', label: 'Donated in the last 30 days', entity: 'Contact', tree: all(c('last_gift_date', 'LAST', days(30))) },
    { id: 'engaged_90d', label: 'Opened an email in the last 90 days', entity: 'Contact', tree: all(c('last_open', 'LAST', days(90)), c('do_not_email', 'NO')) },
    { id: 'opted_out', label: 'Opted out of all communication', entity: 'Contact', tree: any(c('is_opt_out', 'YES'), all(c('do_not_email', 'YES'), c('do_not_sms', 'YES'))) },
    { id: 'deceased', label: 'Marked as deceased', entity: 'Contact', tree: all(c('is_deceased', 'YES')) },
    { id: 'lifetime_1000', label: 'Lifetime giving over $1,000', entity: 'Contact', tree: all(c('lifetime', '>', 1000)) },
    { id: 'has_mobile', label: 'Has an SMS-capable phone', entity: 'Contact', tree: all(c('has_mobile', 'YES'), c('do_not_sms', 'NO')) },
  ];
}

function load() {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY));
    if (Array.isArray(saved) && saved.length) return saved;
  }
  catch (e) {
    // Fall through to samples.
  }
  return samples();
}

let state = load();

function set(next) {
  state = next;
  try {
    localStorage.setItem(KEY, JSON.stringify(state));
  }
  catch (e) {
    // Keep working in memory.
  }
  listeners.forEach((fn) => fn());
}

const subscribe = (fn) => {
  listeners.add(fn);
  return () => listeners.delete(fn);
};

export const useSavedSearches = () => React.useSyncExternalStore(subscribe, () => state);

export const getSearch = (id) => state.find((s) => s.id === id);

export const searchLabel = (id) => getSearch(id)?.label ?? 'Choose a saved search';

export const searchCount = (s) => exactCount(s.entity, s.tree);

export const searchNoun = (s, n) => NOUNS[s.entity][n === 1 ? 0 : 1];

export function saveSearch(search) {
  if (search.id && getSearch(search.id)) {
    set(state.map((s) => (s.id === search.id ? search : s)));
    return search.id;
  }
  const id = uid('ss');
  set([...state, { ...search, id }]);
  return id;
}

export function resetSearches() {
  set(samples());
}
