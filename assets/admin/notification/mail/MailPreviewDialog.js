import React, { useMemo, useState } from 'react';
import { toJS } from 'mobx';
import { translate } from 'sulu-admin-bundle/utils';
import { earlierSources, sourceKey } from '../../form/conditionSources';
import { fieldType } from './mailVariables';
import { isSatisfied } from '../../shared/condition_rules.js';
import { Dialog, Select, Switch, color, fontSize, space } from '../../shared/ui';

const h = React.createElement;
const t = (key) => translate(`yiggle_hive.mail.preview.${key}`);
const tc = (key) => translate(`yiggle_hive.form.condition.${key}`);


const styles = {
  intro: { margin: `0 0 ${space.l}px`, color: color.muted },
  grid: { display: 'grid', gridTemplateColumns: 'minmax(140px, 40%) 1fr', gap: `${space.s}px ${space.l}px`, alignItems: 'center', marginBottom: space.xl },
  heading: { fontSize: fontSize.small, fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.04em', color: color.muted, margin: `${space.l}px 0 ${space.s}px` },
  list: { listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: space.xs },
  item: (active) => ({ display: 'flex', gap: space.s, alignItems: 'baseline', color: active ? color.ink : color.muted }),
  mark: (active) => ({ flex: `0 0 ${space.l}px`, fontWeight: 700, color: active ? color.ok : color.muted }),
  empty: { color: color.muted, margin: 0 },
};

const strip = (html) => {
  const text = String(html ?? '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

  return text.length > 90 ? `${text.slice(0, 89)}…` : text;
};

const answerId = (source) => `yh-mail-preview-${source.key.replace(/[^A-Za-z0-9_-]/g, '-')}`;

const hasRules = (conditions) => conditions && Array.isArray(conditions.rules) && conditions.rules.length > 0;

function AnswerInput({ id, source, value, onChange }) {
  const type = fieldType(source.type);
  if (type?.operators?.includes('is_checked')) {
    return h(Switch, { id, checked: value === true, labelId: `${id}-label`, onChange: (checked) => onChange(checked) });
  }

  const options = type?.values === 'yes_no'
    ? [{ value: '1', label: source.data.yesLabel || tc('yes') }, { value: '0', label: source.data.noLabel || tc('no') }]
    : (Array.isArray(source.data.options) ? source.data.options : [])
      .filter((option) => option && option.value !== undefined && String(option.value) !== '')
      .map((option) => ({ value: String(option.value), label: option.label || String(option.value) }));

  if (options.length > 0) {
    return h(Select, { id, value: value ?? null, items: options, placeholder: tc('choose_value'), onChange });
  }

  return h('input', {
    id,
    className: 'yh-input',
    placeholder: tc('choose_value'),
    value: value ?? '',
    onChange: (event) => onChange(event.target.value === '' ? null : event.target.value),
  });
}

// Evaluates the same rules as the server (shared condition_rules.js) on example answers, before saving.
export default function MailPreviewDialog({ data, open, onClose }) {
  const [answers, setAnswers] = useState({});

  const { receivers, blocks, used } = useMemo(() => {
    const plain = toJS(data) ?? {};
    const sources = new Map(
      earlierSources(plain.steps ?? [], { step: Number.MAX_SAFE_INTEGER, field: null, row: null, option: false })
        .flatMap((group) => group.sources.map((source) => [source.key, source])),
    );
    const receiverList = Array.isArray(plain.receivers) ? plain.receivers : [];
    const blockList = Array.isArray(plain.customerTextBlocks) ? plain.customerTextBlocks : [];
    const keys = new Set();
    [...receiverList, ...blockList].forEach((item) => {
      (hasRules(item?.conditions) ? item.conditions.rules : []).forEach((rule) => keys.add(sourceKey(rule.field)));
    });

    return {
      receivers: receiverList,
      blocks: blockList,
      used: [...keys].map((key) => sources.get(key)).filter(Boolean),
    };
  }, [data, open]);

  const context = {};
  used.forEach((source) => {
    context[source.reference.step] ??= {};
    context[source.reference.step][source.reference.name] = answers[source.key] ?? null;
  });
  const applies = (item) => !hasRules(item?.conditions) || isSatisfied(item.conditions, context);

  const row = (key, active, label) =>
    h('li', { key, style: styles.item(active) }, h('span', { style: styles.mark(active), 'aria-hidden': true }, active ? '✓' : '–'), h('span', null, label));

  return h(
    Dialog,
    { cancelText: translate('sulu_admin.close'), confirmText: t('reset'), onCancel: onClose, onConfirm: () => setAnswers({}), open, size: 'large', title: t('title'), describedByContent: false },
    h('p', { style: styles.intro }, used.length > 0 ? t('intro') : t('no_rules')),
    used.length > 0 && h(
      'div',
      { style: styles.grid },
      ...used.flatMap((source) => [
        h('label', { key: `l-${source.key}`, id: `${answerId(source)}-label`, htmlFor: answerId(source) }, source.label),
        h('div', { key: `i-${source.key}` }, h(AnswerInput, { id: answerId(source), source, value: answers[source.key], onChange: (value) => setAnswers({ ...answers, [source.key]: value }) })),
      ]),
    ),
    h('h3', { style: styles.heading }, t('receivers')),
    receivers.length > 0
      ? h('ul', { style: styles.list }, receivers.map((receiver, index) => row(`r${index}`, applies(receiver), `${(receiver.receiverType || 'to').toUpperCase()}: ${receiver.email || '–'}${receiver.name ? ` (${receiver.name})` : ''}`)))
      : h('p', { style: styles.empty }, t('no_receivers')),
    h('h3', { style: styles.heading }, t('texts')),
    blocks.length > 0
      ? h('ul', { style: styles.list }, blocks.map((block, index) => row(`b${index}`, applies(block), strip(block.text) || `#${index + 1}`)))
      : h('p', { style: styles.empty }, t('no_texts')),
  );
}
