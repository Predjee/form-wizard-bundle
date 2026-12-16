// Every key the admin JavaScript translates exists in English and Dutch. A key written out is checked as it is; a key
// built from a value is listed in BUILT with every value it can take, read from the code that gives the value.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { DISCOUNT_KINDS } from '../../assets/admin/discount/discountKinds.js';
import { FIELD_TYPE_CATEGORIES } from '../../assets/admin/form/builder/builderState.js';
import { SETTINGS_GROUPS } from '../../assets/admin/form/builder/settingsGroups.js';
import { RECEIVER_TYPES } from '../../assets/admin/notification/mail/recipientRows.js';
import { WHEN_CHOICES } from '../../assets/admin/notification/webhook/webhookRows.js';
import { ROOT, translateCalls } from './support/translateCalls.mjs';
import { LOCALES, translationKeys } from './support/translationKeys.mjs';

const read = (path) => readFileSync(join(ROOT, path), 'utf8');
const matches = (path, pattern) => [...new Set([...read(path).matchAll(pattern)].map((match) => match[1]))];
const enumValues = (path) => matches(path, /case \w+ = '([^']+)';/g);
const constants = (path) => matches(path, /const string \w+ = '([^']+)';/g);
const each = (values, key) => values.map(key);

const operators = enumValues('src/Form/Domain/Condition/ConditionOperator.php');
const mailTypes = [...enumValues('src/Form/Domain/Mail/RegistrationMailType.php'), ...enumValues('src/Payment/Domain/Mail/StatusMailType.php')];
const signalStatuses = enumValues('src/Processing/Application/Monitoring/SignalStatus.php');
const problemKinds = matches('assets/admin/form/builder/definitionProblems.js', /add\('([a-z_]+)'/g)
  .concat(matches('assets/admin/form/builder/definitionProblems.js', /\[\s*'([a-z_]+)'\s*[,\]]/g));

/**
 * `file|argument as written` => the keys it can produce.
 */
const BUILT = {
  'assets/admin/discount/DiscountKindView.js|`kind_${kind}`': each(DISCOUNT_KINDS, (kind) => `yiggle_hive.commerce.discount_codes.kind_${kind}`),
  'assets/admin/discount/DiscountKindView.js|`kind_${kind}_info`': each(DISCOUNT_KINDS, (kind) => `yiggle_hive.commerce.discount_codes.kind_${kind}_info`),
  'assets/admin/form/ConditionBuilder.js|`send_${key}`': each(matches('assets/admin/form/ConditionBuilder.js', /this\.label\('([a-z_]+)'\)/g), (key) => `yiggle_hive.form.condition.send_${key}`),
  'assets/admin/form/ConditionBuilder.js|key': each(matches('assets/admin/form/ConditionBuilder.js', /this\.label\('([a-z_]+)'\)/g), (key) => `yiggle_hive.form.condition.${key}`),
  'assets/admin/form/ConditionBuilder.js|`operator.${operator}`': each(operators, (operator) => `yiggle_hive.form.condition.operator.${operator}`),
  'assets/admin/form/ConditionBuilder.js|issue': each(matches('assets/admin/form/conditionSources.js', /return '([a-z_]+)';/g), (issue) => `yiggle_hive.form.condition.${issue}`),
  'assets/admin/form/builder/FieldPalette.js|`field_category.${group.category}`': each(FIELD_TYPE_CATEGORIES, (category) => `yiggle_hive.form.builder.field_category.${category}`),
  'assets/admin/form/builder/FieldSettings.js|`settings_group.${group.key}`': each(SETTINGS_GROUPS, (group) => `yiggle_hive.form.builder.settings_group.${group}`),
  'assets/admin/form/builder/StepsBuilder.js|`yiggle_hive.form.condition.operator.${key}`': each(operators, (operator) => `yiggle_hive.form.condition.operator.${operator}`),
  'assets/admin/form/builder/StepsBuilder.js|`problems.${problem.kind}${inGroup ? \'_in_group\' : \'\'}`': each(
    problemKinds.filter((kind) => !['boolean', 'number', 'string'].includes(kind) && !kind.startsWith('is_')),
    (kind) => `yiggle_hive.form.builder.problems.${kind}`,
  ),
  'assets/admin/form/builder/StepsBuilder.js|`mail_kind.${kind}`': each(matches('assets/admin/form/builder/builderFields.js', /^ {2}([a-z_]+): \[/gm), (kind) => `yiggle_hive.form.builder.mail_kind.${kind}`),
  'assets/admin/form/overview/FormOverview.js|`yiggle_hive.submission.filter.status.${item.status}`': each(enumValues('src/Submission/Domain/Model/SubmissionStatus.php'), (status) => `yiggle_hive.submission.filter.status.${status}`),
  'assets/admin/notification/mail/MailTextField.js|`group_${name}`': each(['repeat', 'list', 'count', 'all', 'in_block'], (name) => `yiggle_hive.form.mail_variables.group_${name}`),
  'assets/admin/notification/mail/VariablePicker.js|`group_${name}`': each(['repeat', 'list', 'count', 'all', 'in_block'], (name) => `yiggle_hive.form.mail_variables.group_${name}`),
  'assets/admin/notification/mail/RecipientCard.js|`choices.${type}`': each(RECEIVER_TYPES, (type) => `yiggle_hive.form.email.choices.${type}`),
  'assets/admin/notification/webhook/WebhookCard.js|`outcome.${outcome.key}_at`': each(matches('assets/admin/notification/webhook/webhookRows.js', /key: '([a-z_]+)'/g).filter((key) => key !== 'never'), (key) => `yiggle_hive.webhook.card.outcome.${key}_at`),
  'assets/admin/notification/webhook/WebhookCard.js|`outcome.${outcome.key}`': each(matches('assets/admin/notification/webhook/webhookRows.js', /key: '([a-z_]+)'/g), (key) => `yiggle_hive.webhook.card.outcome.${key}`),
  'assets/admin/notification/webhook/WebhookCard.js|`when_${when}`': each(WHEN_CHOICES, (when) => `yiggle_hive.webhook.card.when_${when}`),
  'assets/admin/notification/webhook/WebhookCard.js|label': each(matches('assets/admin/notification/webhook/WebhookCard.js', /event\(\w+, '([a-z_]+)'\)/g), (label) => `yiggle_hive.webhook.card.${label}`),
  'assets/admin/processing/ProcessingOverview.js|`signal.${signal.key}.label`': each(constants('src/Processing/Application/Monitoring/ProcessingHealth.php'), (key) => `yiggle_hive.processing.signal.${key}.label`),
  'assets/admin/processing/ProcessingOverview.js|`signal.${signal.key}.hint`': each(constants('src/Processing/Application/Monitoring/ProcessingHealth.php'), (key) => `yiggle_hive.processing.signal.${key}.hint`),
  'assets/admin/processing/ProcessingOverview.js|`status.${signal.status}`': each(signalStatuses, (status) => `yiggle_hive.processing.status.${status}`),
  'assets/admin/processing/ProcessingOverview.js|`overall.${data.status}`': each(signalStatuses, (status) => `yiggle_hive.processing.overall.${status}`),
  'assets/admin/processing/ProcessingOverview.js|`throughput.${key}`': each(
    ['registrations', 'paid', 'open', 'cancelled', ...mailTypes.map((type) => `mail.${type}`)],
    (key) => `yiggle_hive.processing.throughput.${key}`,
  ),
  'assets/admin/shared/settings/SettingsIndex.js|MARKS[entry.mark]': each(matches('assets/admin/shared/settings/SettingsIndex.js', /\w+: '(mark_[a-z_]+)'/g), (mark) => `yiggle_hive.settings.${mark}`),
  'assets/admin/submission/ExportDialog.js|`format_${value}`': each(['xlsx', 'csv'], (format) => `yiggle_hive.submission.export.format_${format}`),
  'assets/admin/submission/ExportDialog.js|`operator.${operator}`': each(operators, (operator) => `yiggle_hive.form.condition.operator.${operator}`),
  'assets/admin/submission/inbox/FilterPanel.js|`when_${value}`': each(['any', 'today', 'week', 'period'], (when) => `yiggle_hive.submission.inbox.filter.when_${when}`),
  'assets/admin/submission/inbox/FilterPanel.js|`handled_choice_${value}`': each(['either', 'yes', 'no'], (choice) => `yiggle_hive.submission.inbox.filter.handled_choice_${choice}`),
  'assets/admin/submission/inbox/InboxView.js|`empty.chip.${KNOWN_CHIPS.includes(this.chip) ? this.chip : \'other\'}`': each(
    [...matches('assets/admin/submission/inbox/InboxView.js', /KNOWN_CHIPS = \[([^\]]+)\]/g)[0].matchAll(/'([a-z_]+)'/g)].map((match) => match[1]).concat('other'),
    (chip) => `yiggle_hive.submission.inbox.empty.chip.${chip}`,
  ),
  'assets/admin/submission/inbox/RowBadge.js|`yiggle_hive.submission.inbox.${badge.reason}`': each(enumValues('src/Ordering/Application/Admin/ExtraPayment/ExtraPaymentKind.php'), (kind) => `yiggle_hive.submission.inbox.${kind}`),
};

/**
 * Keys built from names only the server knows; `tests/Integration/Shared/RuntimeTranslationKeysTest.php` checks them.
 */
const CHECKED_BY_THE_SERVER = new Set([
  'assets/admin/notification/mail/MailTextField.js|name',
  'assets/admin/notification/mail/VariablePicker.js|name',
]);

const TAX_CATEGORIES = enumValues('src/Shared/Domain/Tax/TaxCategory.php').map((category) => `yiggle_hive.form.field.tax.${category}`);

const known = Object.fromEntries(LOCALES.map((locale) => [locale, translationKeys('admin', locale)]));
const missing = (keys) => keys.flatMap((key) => LOCALES.filter((locale) => !known[locale].has(key)).map((locale) => `${locale}: ${key}`));
const calls = translateCalls();

test('every key the admin translates as written exists in English and Dutch', () => {
  assert.deepEqual(missing([...new Set(calls.flatMap((call) => call.keys ?? []))]).sort(), []);
});

test('every key built from a value is listed with its values', () => {
  const unlisted = calls
    // TaxRatesField names a category through categoryLabel(); TAX_CATEGORIES covers every category.
    .filter((call) => call.keys === null && !call.file.endsWith('TaxRatesField.js'))
    .map((call) => `${call.file}|${call.argument}`)
    .filter((site) => !(site in BUILT) && !CHECKED_BY_THE_SERVER.has(site));

  assert.deepEqual([...new Set(unlisted)], []);
});

test('every value a built key can take has a translation in English and Dutch', () => {
  assert.deepEqual(missing([...new Set([...Object.values(BUILT).flat(), ...TAX_CATEGORIES])]).sort(), []);
});

test('every listed site names at least one key', () => {
  assert.deepEqual(Object.entries(BUILT).filter(([, keys]) => keys.length === 0).map(([site]) => site), []);
});

test('no listed key is left once its code is gone', () => {
  const sites = new Set(calls.map((call) => `${call.file}|${call.argument}`));

  assert.deepEqual([...Object.keys(BUILT), ...CHECKED_BY_THE_SERVER].filter((site) => !sites.has(site)), []);
});
