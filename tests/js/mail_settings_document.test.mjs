import assert from 'node:assert/strict';
import { test } from 'node:test';
import { adminMailSummary, customerMailSummary, fieldLabel, MAIL_SETTINGS_EXTENSIONS } from '../../assets/admin/notification/mail/settings/mailSettingsExtensions.js';

// The parameters mirror AdminMailSection and CustomerMailSection::summary().
const steps = [{ fields: [{ name: 'name', label: 'Name' }, { name: 'email', label: ' Your email ' }] }, { fields: [{ name: 'work', label: '' }] }];

test('the mail to the organisation names its first direct receiver and counts the rest', () => {
  const receivers = [
    { receiverType: 'cc', email: 'board@example.com' },
    { receiverType: 'to', email: 'treasurer@example.com' },
    { receiverType: 'to', email: '' },
  ];

  assert.deepEqual(adminMailSummary({ sendAdminMails: true, receivers }).parameters, { state: 'on', to: 'treasurer@example.com', more: 1 });
  assert.deepEqual(adminMailSummary({ sendAdminMails: true, receivers: [] }).parameters, { state: 'missing', to: '', more: 0 });
  assert.equal(adminMailSummary({ sendAdminMails: false, receivers }).parameters.state, 'off');
});

test('the confirmation names the question it is sent to', () => {
  assert.deepEqual(customerMailSummary({ sendCustomerMails: true, customerEmailToField: 'email', steps }).parameters, { state: 'on', field: 'Your email' });
  assert.equal(customerMailSummary({ sendCustomerMails: true, customerEmailToField: 'work', steps }).parameters.field, 'work');
  assert.equal(customerMailSummary({ sendCustomerMails: true, customerEmailToField: 'gone', steps }).parameters.state, 'missing');
  assert.equal(customerMailSummary({ sendCustomerMails: true, customerEmailToField: null, steps }).parameters.state, 'missing');
  assert.equal(customerMailSummary({ sendCustomerMails: false, steps }).parameters.state, 'off');
  assert.equal(fieldLabel(null, 'email'), null);
});

test('a mail that reaches nobody needs attention', () => {
  const { attention } = MAIL_SETTINGS_EXTENSIONS['mail.admin_mail'];

  assert.equal(attention({}, { parameters: { state: 'missing' } }), true);
  assert.equal(attention({}, { parameters: { state: 'off' } }), false);
  assert.equal(attention({}, null), false);
});
