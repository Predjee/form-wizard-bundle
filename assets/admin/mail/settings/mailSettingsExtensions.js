// The *Emails* tab in the browser (ADR 024): summary formulas that say the same sentences as AdminMailSection and
// CustomerMailSection::summary() in PHP, and *Needs attention* when a mail that is on reaches nobody. Free of React
// and Sulu so node tests cover it.

const isOn = (switched) => switched !== false;
const needsAttention = (data, summary) => summary?.parameters?.state === 'missing';

/** The label of a question by its name, top-level fields of every step, or `null` when no such question exists. */
export function fieldLabel(steps, name) {
  if (typeof name !== 'string' || name === '') {
    return null;
  }
  for (const step of Array.isArray(steps) ? steps : []) {
    for (const field of Array.isArray(step?.fields) ? step.fields : []) {
      if (field?.name === name) {
        const label = typeof field.label === 'string' ? field.label.trim() : '';

        return label === '' ? name : label;
      }
    }
  }

  return null;
}

/** AdminMailSection::summary(): the first direct receiver and how many more, `to` receivers first. */
export function adminMailSummary(data) {
  const receivers = (Array.isArray(data.receivers) ? data.receivers : [])
    .filter((receiver) => typeof receiver?.email === 'string' && receiver.email.trim() !== '');
  const ordered = [
    ...receivers.filter((receiver) => (receiver.receiverType ?? 'to') === 'to'),
    ...receivers.filter((receiver) => (receiver.receiverType ?? 'to') !== 'to'),
  ];
  const state = !isOn(data.sendAdminMails) ? 'off' : ordered.length === 0 ? 'missing' : 'on';

  return {
    key: 'yiggle_hive.form.email.section_admin_summary',
    parameters: { state, to: ordered[0]?.email ?? '', more: Math.max(0, ordered.length - 1) },
  };
}

/** CustomerMailSection::summary(): the question whose answer the confirmation goes to. */
export function customerMailSummary(data) {
  const label = fieldLabel(data.steps, data.customerEmailToField);
  const state = !isOn(data.sendCustomerMails) ? 'off' : label === null ? 'missing' : 'on';

  return {
    key: 'yiggle_hive.form.email.section_customer_summary',
    parameters: { state, field: label ?? '' },
  };
}

export const MAIL_SETTINGS_EXTENSIONS = {
  'mail.admin_mail': { summary: adminMailSummary, attention: needsAttention },
  'mail.customer_mail': { summary: customerMailSummary, attention: needsAttention },
};
