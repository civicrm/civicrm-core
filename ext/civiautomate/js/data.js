// Mock catalogues standing in for SearchKit, option values and message settings.

export const ORG = { name: 'Example Foundation', domain: 'example.org' };

export const ENTITIES = [
  { id: 'Contact', label: 'Contact' },
  { id: 'Contribution', label: 'Contribution' },
  { id: 'ContributionRecur', label: 'Recurring contribution' },
  { id: 'Activity', label: 'Activity' },
  { id: 'Membership', label: 'Membership' },
];

export const entityLabel = (id) => ENTITIES.find((e) => e.id === id)?.label ?? id;

export const PRIORITIES = [
  { value: 'high', label: 'High' },
  { value: 'normal', label: 'Normal' },
  { value: 'low', label: 'Low' },
];

// Automations saved before there were three levels stored a number from 1 to 10.
export const priorityOf = (p) => (typeof p === 'string' ? p : p >= 7 ? 'high' : p >= 5 ? 'normal' : 'low');

export const priorityLabel = (p) => PRIORITIES.find((x) => x.value === priorityOf(p)).label;

export const SEARCH_COLUMNS = [
  { id: 'last_gift_amount', label: 'Last gift amount', values: ['$100 or more', '$20 – $99', 'Under $20'] },
  { id: 'is_recurring', label: 'Is a monthly donor', values: ['Yes', 'No'] },
  { id: 'preferred_language', label: 'Preferred language', values: ['English', 'Spanish', 'French', 'German'] },
  { id: 'country', label: 'Country', values: ['United States', 'Canada', 'United Kingdom', 'Australia'] },
  { id: 'gift_count', label: 'Number of gifts', values: ['1', '2 – 4', '5 or more'] },
  { id: 'preferred_channel', label: 'Preferred channel', values: ['Email', 'SMS', 'Post'] },
];

export const columnLabel = (id) => SEARCH_COLUMNS.find((c) => c.id === id)?.label ?? id;

export const EVENTS = [
  { id: 'contribution.created', label: 'Contribution received' },
  { id: 'recur.created', label: 'Monthly giving started' },
  { id: 'recur.failed', label: 'Monthly payment failed' },
  { id: 'recur.cancelled', label: 'Monthly giving cancelled' },
  { id: 'payment.updated', label: 'Payment details updated' },
  { id: 'activity.completed', label: 'Activity completed by staff' },
  { id: 'contact.created', label: 'Contact created' },
  { id: 'message.opened', label: 'Opened the previous message' },
  { id: 'message.clicked', label: 'Clicked a link in the previous message' },
];

export const eventLabel = (id) => EVENTS.find((e) => e.id === id)?.label ?? id;

export const SCHEDULES = [
  { id: 'cron', label: 'Every scheduled job run (about every 15 min)' },
  { id: 'hourly', label: 'Hourly' },
  { id: 'daily', label: 'Daily' },
  { id: 'weekly', label: 'Weekly, on Mondays' },
];

export const ACTIVITY_TYPES = ['Phone call', 'Thank-you call', 'Meeting', 'Follow up', 'Major gift review', 'Monthly giving conversion'];
export const ACTIVITY_STATUSES = ['Scheduled', 'Pending', 'Completed'];
export const ASSIGNEES = ['Relationship manager', 'Donor services team', 'Jordan Lee', 'Priya Shah', 'Sam Okafor', 'Nobody'];

export const API_ENTITIES = {
  Contact: { actions: ['update'], fields: ['do_not_email', 'do_not_sms', 'preferred_language', 'Donor_info.segment'] },
  GroupContact: { actions: ['create', 'delete'], fields: ['group_id:label', 'status'] },
  EntityTag: { actions: ['create', 'delete'], fields: ['tag_id:label'] },
  ContributionRecur: { actions: ['update', 'cancel'], fields: ['contribution_status_id:name', 'cancel_reason', 'amount'] },
  Activity: { actions: ['create'], fields: ['activity_type_id:name', 'subject', 'status_id:name'] },
  Note: { actions: ['create'], fields: ['subject', 'note'] },
};

export const TOKENS = [
  { token: '{contact.first_name}', label: 'First name', sample: 'Alex' },
  { token: '{contact.last_name}', label: 'Last name', sample: 'Rivera' },
  { token: '{contact.display_name}', label: 'Display name', sample: 'Alex Rivera' },
  { token: '{contribution.total_amount}', label: 'Gift amount', sample: '$25.00' },
  { token: '{contribution.receive_date}', label: 'Gift date', sample: 'December 3, 2026' },
  { token: '{contribution_recur.amount}', label: 'Monthly amount', sample: '$10.00' },
  { token: '{domain.name}', label: 'Organization name', sample: ORG.name },
  { token: '{action.unsubscribeUrl}', label: 'Unsubscribe link', sample: 'https://example.org/unsubscribe' },
];

export const SAMPLE_CONTACT = {
  name: 'Alex Rivera',
  email: 'alex.rivera@example.net',
  phone: '+1 (555) 010-4477',
  address: ['Alex Rivera', '42 Harbor Street, Apt 5', 'Portland, OR 97201'],
};

export const FROM_ADDRESSES = [
  `Donor Services <donors@${ORG.domain}>`,
  `Maya Chen, Executive Director <maya@${ORG.domain}>`,
  `${ORG.name} <giving@${ORG.domain}>`,
];

export const SMS_SENDERS = ['Short code 40404', '+1 (555) 010-2040'];

export const WA_TEMPLATES = [
  {
    id: 'thank_you_gift',
    body: 'Hi {{1}}, thank you so much for your gift of {{2}}. Supporters like you keep our work free for everyone.',
    vars: ['{contact.first_name}', '{contribution.total_amount}'],
    buttons: ['See your impact', 'Stop messages'],
  },
  {
    id: 'payment_update',
    body: 'Hi {{1}}, your monthly gift of {{2}} didn\'t go through. It only takes a minute to update your details.',
    vars: ['{contact.first_name}', '{contribution_recur.amount}'],
    buttons: ['Update payment', 'Stop messages'],
  },
  {
    id: 'monthly_invite',
    body: 'Hi {{1}}, would you consider giving monthly? Even {{2}} a month makes a lasting difference.',
    vars: ['{contact.first_name}', '$5'],
    buttons: ['Give monthly', 'Not now'],
  },
];

export const MAIL_TEMPLATES = [
  { id: 'thank_you_letter', label: 'Thank-you letter' },
  { id: 'appeal_reply_slip', label: 'Appeal letter with reply slip' },
  { id: 'annual_receipt', label: 'Annual giving receipt' },
];

export const MAIL_VENDORS = ['In-house print room', 'Mail house export (CSV)'];

export const TIMEZONES = ['UTC', 'America/New_York', 'America/Chicago', 'America/Los_Angeles', 'Europe/London', 'Europe/Berlin', 'Asia/Tokyo', 'Australia/Sydney'];

export const GLOBAL_CAPS = [
  { channel: 'Email', limit: 3, window: '7 days' },
  { channel: 'SMS', limit: 2, window: '30 days' },
  { channel: 'In-app', limit: 1, window: '1 day' },
  { channel: 'WhatsApp', limit: 2, window: '30 days' },
  { channel: 'Direct mail', limit: 1, window: '30 days' },
];
