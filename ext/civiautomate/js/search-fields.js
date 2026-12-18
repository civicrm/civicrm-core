// The fields the simplified search editor offers, grouped by where they come
// from (the base entity or a join). Each field also carries a made-up
// distribution so the demo can estimate how many records match.

export const POPULATION = { Contact: 2412380, Contribution: 9814210, ContributionRecur: 214560 };

export const NOUNS = {
  Contact: ['contact', 'contacts'],
  Contribution: ['contribution', 'contributions'],
  ContributionRecur: ['monthly gift', 'monthly gifts'],
};

const lang = { id: 'preferred_language', label: 'Preferred language', type: 'options', options: [['English', 0.58], ['Spanish', 0.09], ['French', 0.07], ['German', 0.08], ['Japanese', 0.05], ['Other', 0.13]] };
const country = { id: 'country', label: 'Country', type: 'options', options: [['United States', 0.41], ['United Kingdom', 0.12], ['Germany', 0.08], ['Canada', 0.07], ['Australia', 0.04], ['Other', 0.28]] };
const doNotEmail = { id: 'do_not_email', label: 'Do not email', type: 'bool', rate: 0.06 };
const doNotSms = { id: 'do_not_sms', label: 'Do not SMS', type: 'bool', rate: 0.04 };
const optOut = { id: 'is_opt_out', label: 'Opted out of everything', type: 'bool', rate: 0.064 };
const deceased = { id: 'is_deceased', label: 'Is deceased', type: 'bool', rate: 0.001 };
const lifetime = { id: 'lifetime', label: 'Lifetime giving', type: 'money', mean: 180, zero: 0.12 };
const lastGiftDate = { id: 'last_gift_date', label: 'Last gift date', type: 'date', scale: 420, coverage: 0.88 };

const donorSummary = {
  source: 'Donor summary',
  fields: [
    lastGiftDate,
    { id: 'last_gift_amount', label: 'Last gift amount', type: 'money', mean: 32, zero: 0.12 },
    lifetime,
    { id: 'gift_count', label: 'Number of gifts', type: 'number', mean: 3.2, zero: 0.12 },
    { id: 'largest_gift', label: 'Largest gift', type: 'money', mean: 60, zero: 0.12 },
    { id: 'giving_this_year', label: 'Giving this year', type: 'money', mean: 40, zero: 0.62 },
    { id: 'giving_last_year', label: 'Giving last year', type: 'money', mean: 45, zero: 0.55 },
  ],
};

export const FIELD_SETS = {
  Contact: [
    {
      source: 'Contact',
      fields: [
        { id: 'contact_type', label: 'Contact type', type: 'options', options: [['Individual', 0.93], ['Organization', 0.07]] },
        lang,
        { id: 'created_date', label: 'Created date', type: 'date', scale: 900, coverage: 1 },
        { id: 'has_mobile', label: 'Has a mobile number', type: 'bool', rate: 0.32 },
        doNotEmail,
        doNotSms,
        optOut,
        deceased,
      ],
    },
    donorSummary,
    {
      source: 'Monthly giving',
      fields: [
        { id: 'recur_any_status', label: 'Monthly gift status', type: 'options', options: [['In progress', 0.052], ['Failing', 0.004], ['Cancelled', 0.03], ['Completed', 0.01]] },
        { id: 'recur_any_amount', label: 'Monthly amount', type: 'money', mean: 12, zero: 0.91 },
        { id: 'recur_any_start', label: 'Monthly gift start date', type: 'date', scale: 600, coverage: 0.09 },
      ],
    },
    {
      source: 'Email',
      fields: [
        { id: 'has_email', label: 'Has an email address', type: 'bool', rate: 0.91 },
        { id: 'email_on_hold', label: 'Email on hold (bouncing)', type: 'bool', rate: 0.03 },
        { id: 'email_domain', label: 'Email domain', type: 'text', empty: 0.09 },
        { id: 'last_open', label: 'Last opened an email', type: 'date', scale: 60, coverage: 0.55 },
        { id: 'last_click', label: 'Last clicked an email', type: 'date', scale: 120, coverage: 0.3 },
      ],
    },
    {
      source: 'Address',
      fields: [
        country,
        { id: 'city', label: 'City', type: 'text', empty: 0.22 },
      ],
    },
    {
      source: 'Groups and tags',
      fields: [
        { id: 'groups', label: 'Groups', type: 'group', options: [['Newsletter', 0.45], ['Event attendees', 0.02], ['Volunteers', 0.01], ['Major donors', 0.004], ['Board', 0.0001]] },
        { id: 'tags', label: 'Tags', type: 'group', options: [['Prospect', 0.003], ['Do not solicit', 0.002], ['VIP', 0.001], ['Legacy pledger', 0.0005]] },
      ],
    },
  ],
  Contribution: [
    {
      source: 'Contribution',
      fields: [
        { id: 'receive_date', label: 'Received date', type: 'date', scale: 700, coverage: 1 },
        { id: 'total_amount', label: 'Amount', type: 'money', mean: 24, zero: 0 },
        { id: 'is_first_gift', label: 'Is the donor\'s first gift', type: 'bool', rate: 0.21 },
        { id: 'contrib_status', label: 'Status', type: 'options', options: [['Completed', 0.96], ['Pending', 0.02], ['Refunded', 0.01], ['Failed', 0.01]] },
        { id: 'payment_method', label: 'Payment method', type: 'options', options: [['Credit card', 0.71], ['PayPal', 0.18], ['Bank transfer', 0.06], ['Other', 0.05]] },
        { id: 'financial_type', label: 'Financial type', type: 'options', options: [['Donation', 0.94], ['Recurring gift', 0.05], ['Other', 0.01]] },
      ],
    },
    { source: 'Donor', fields: [lang, country, lifetime, doNotEmail, optOut] },
  ],
  ContributionRecur: [
    {
      source: 'Monthly gift',
      fields: [
        { id: 'recur_status', label: 'Status', type: 'options', options: [['In progress', 0.62], ['Failing', 0.04], ['Cancelled', 0.3], ['Completed', 0.04]] },
        { id: 'recur_amount', label: 'Amount', type: 'money', mean: 12, zero: 0 },
        { id: 'recur_start', label: 'Start date', type: 'date', scale: 600, coverage: 1 },
        { id: 'failure_count', label: 'Failed payments in a row', type: 'number', mean: 0.6, zero: 0.86 },
      ],
    },
    { source: 'Donor', fields: [lang, country, lifetime, lastGiftDate, doNotEmail, optOut] },
  ],
};

export const DEFAULT_FIELD = { Contact: 'last_gift_date', Contribution: 'receive_date', ContributionRecur: 'recur_status' };

export const FIELDS = {};
for (const sets of Object.values(FIELD_SETS)) {
  for (const set of sets) {
    for (const f of set.fields) {
      FIELDS[f.id] = FIELDS[f.id] ?? { ...f, source: set.source };
    }
  }
}
