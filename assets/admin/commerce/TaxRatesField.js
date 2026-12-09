import React, { useCallback, useEffect, useRef, useState } from 'react';
import { observer } from 'mobx-react';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, ConsequenceDialog, color, fontSize, radius, space } from '../shared/ui';
import { isoDate, isValidStartDate, rateFromFinding, ratesOf, suggestedRate, toBasisPoints } from './taxRates';

const h = React.createElement;
const KEY = 'yiggle_hive.commerce.shop_settings.tax_rates.';
const t = (key, parameters) => translate(KEY + key, parameters);
const URL = '/admin/api/hive/shop-settings/shop/tax-rates';

const control = {
  minHeight: 32,
  padding: `0 ${space.s}px`,
  border: `1px solid ${color.border}`,
  borderRadius: radius.control,
  background: color.surface,
  color: color.text,
  fontSize: fontSize.body,
};

const styles = {
  root: { display: 'grid', gap: space.l },
  heading: { margin: 0, color: color.text, fontSize: fontSize.body, fontWeight: 700 },
  help: { margin: `${space.xs}px 0 0`, color: color.muted, fontSize: fontSize.small },
  list: { margin: 0, padding: 0, listStyle: 'none', borderTop: `1px solid ${color.border}` },
  item: { padding: `${space.s}px 0`, borderBottom: `1px solid ${color.border}` },
  line: { display: 'flex', alignItems: 'center', gap: space.m, minHeight: 32 },
  name: { flex: '0 0 12em', color: color.text },
  rate: { fontVariantNumeric: 'tabular-nums', fontWeight: 600 },
  change: { display: 'flex', alignItems: 'center', gap: space.m, minHeight: 32, paddingLeft: '12em', fontSize: fontSize.small, color: color.muted },
  push: { marginLeft: 'auto' },
  empty: { margin: 0, color: color.muted },
  link: { alignSelf: 'start', padding: 0, border: 0, background: 'none', color: color.accentStrong, fontSize: fontSize.body, fontWeight: 600, cursor: 'pointer' },
  note: { margin: `0 0 ${space.m}px`, color: color.muted, fontSize: fontSize.small },
  actions: { display: 'flex', gap: space.s },
  muted: { color: color.muted },
  fieldset: { margin: 0, padding: space.l, border: `1px solid ${color.border}`, borderRadius: radius.control, background: color.surfaceSubtle },
  legend: { padding: `0 ${space.xs}px`, fontWeight: 700, fontSize: fontSize.body },
  row: { display: 'flex', flexWrap: 'wrap', gap: space.m, alignItems: 'flex-end' },
  label: { display: 'grid', gap: space.xs, fontSize: fontSize.small, color: color.muted },
  percent: { display: 'inline-flex', alignItems: 'center', gap: space.xs },
  rateInput: { ...control, width: 80, textAlign: 'right' },
  button: { ...control, padding: `0 ${space.l}px`, cursor: 'pointer' },
  primary: { ...control, padding: `0 ${space.l}px`, border: `1px solid ${color.accentStrong}`, background: color.accentStrong, color: '#fff', cursor: 'pointer' },
  error: { margin: `${space.s}px 0 0`, color: color.error, fontSize: fontSize.small },
  status: { margin: 0, color: color.successText, fontSize: fontSize.small },
  srOnly: { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap' },
  findings: { margin: 0, padding: 0, listStyle: 'none', display: 'grid', gap: space.s },
  finding: { display: 'flex', alignItems: 'center', gap: space.m, padding: space.m, border: `1px solid ${color.warningBorder}`, borderRadius: radius.control, background: color.warningSurface, color: color.warningText, fontSize: fontSize.small },
  findingText: { flex: 1 },
  notice: { margin: 0, padding: space.m, border: `1px solid ${color.warningBorder}`, borderRadius: radius.control, background: color.warningSurface, color: color.warningText },
};

const categoryLabel = (category) => translate(`yiggle_hive.form.field.vat.${category}`);

function formatDate(iso) {
  const [year, month, day] = iso.split('-').map(Number);

  return new Date(year, month - 1, day).toLocaleDateString(undefined, { dateStyle: 'medium' });
}

function request(method, url, body) {
  return fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    body: body === undefined ? undefined : JSON.stringify(body),
  }).then((response) => response.json().catch(() => ({})).then((data) => {
    if (!response.ok) {
      const error = new Error(typeof data.detail === 'string' ? data.detail : `HTTP ${response.status}`);
      error.property = data.property;
      throw error;
    }

    return data;
  }));
}

/**
 * The VAT rates of the seller's country in the shop settings: per rate type the rate in force
 * and the changes to come, removing an own change before it takes effect, and *Add rate* on request with the rate in
 * force as its suggestion. Stores no form value:
 * every change is its own request, logged and alerted by the server.
 */
function TaxRatesField({ disabled, saving, typedCountry }) {
  const [data, setData] = useState(null);
  const [failed, setFailed] = useState(false);
  const [draft, setDraft] = useState({ category: 'standard', rate: '', validFrom: '' });
  const [error, setError] = useState(null);
  const [status, setStatus] = useState('');
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState(null);
  const [open, setOpen] = useState(false);
  const mounted = useRef(true);
  const opener = useRef(null);
  const rateInput = useRef(null);

  const load = useCallback(() => request('GET', URL)
    .then((loaded) => {
      if (mounted.current) {
        setData(ratesOf(loaded));
        setFailed(false);
      }
    })
    .catch(() => {
      if (mounted.current) {
        setFailed(true);
      }
    }), []);

  useEffect(() => {
    mounted.current = true;
    load();

    return () => {
      mounted.current = false;
    };
  }, [load]);

  // The rates follow the stored country, so they are read again once a save has finished.
  const wasSaving = useRef(saving);
  useEffect(() => {
    if (wasSaving.current && !saving) {
      load();
    }
    wasSaving.current = saving;
  }, [saving, load]);

  if (data === null) {
    return failed ? h('p', { role: 'alert', style: styles.error }, t('load_error')) : null;
  }

  const today = new Date();
  const editable = data.canEdit && !disabled;
  const countryName = (code) => {
    try {
      return new Intl.DisplayNames([document.documentElement.lang || 'en'], { type: 'region' }).of(code) ?? code;
    } catch {
      return code;
    }
  };

  const openForm = () => {
    setDraft({ category: draft.category, rate: suggestedRate(data.types, draft.category), validFrom: isoDate(today) });
    setError(null);
    setStatus('');
    setOpen(true);
  };

  // Focus goes back to the button that opened the form, so keyboard users keep their place.
  const closeForm = () => {
    setOpen(false);
    setError(null);
    window.setTimeout(() => opener.current?.focus(), 0);
  };

  const add = () => {
    if (adding) {
      return;
    }
    if (toBasisPoints(draft.rate) === null) {
      setError({ property: 'rate', message: t('invalid_rate') });
      rateInput.current?.focus();
      return;
    }
    if (!isValidStartDate(draft.validFrom, today)) {
      setError({ property: 'validFrom', message: t('invalid_date') });
      return;
    }

    setAdding(true);
    setError(null);
    request('POST', URL, draft)
      .then((saved) => {
        if (!mounted.current) {
          return;
        }
        setData(ratesOf(saved));
        setStatus(t('added', { category: categoryLabel(draft.category), rate: draft.rate, date: formatDate(draft.validFrom) }));
        closeForm();
      })
      .catch((exception) => mounted.current && setError({ property: exception.property ?? null, message: exception.message }))
      .finally(() => mounted.current && setAdding(false));
  };

  const takeOver = (finding) => {
    if (adding) {
      return;
    }
    const rate = rateFromFinding(finding);
    setAdding(true);
    setError(null);
    request('POST', URL, rate)
      .then((saved) => {
        if (!mounted.current) {
          return;
        }
        setData(ratesOf(saved));
        setStatus(t('added', { category: categoryLabel(rate.category), rate: rate.rate, date: formatDate(rate.validFrom) }));
      })
      .catch((exception) => mounted.current && setError({ property: null, message: exception.message }))
      .finally(() => mounted.current && setAdding(false));
  };

  const findingText = (finding) => t(`finding.${finding.kind}`, {
    country: countryName(finding.country),
    category: categoryLabel(finding.category),
    official: finding.official.map((rate) => `${rate}%`).join(', '),
    yours: finding.yours === null ? t('finding_none') : `${finding.yours}%`,
    date: formatDate(finding.appliesOn),
  });

  const findings = data.findings.length === 0 ? null : h('div', { role: 'region', 'aria-label': t('findings_title') },
    h('p', { style: styles.help }, t('findings_info')),
    h('ul', { style: styles.findings }, data.findings.map((finding) => h('li', { key: `${finding.country}-${finding.category}-${finding.kind}-${finding.appliesOn}`, style: styles.finding },
      h('span', { style: styles.findingText }, findingText(finding)),
      editable && finding.canBeAdded
        ? h('button', {
          type: 'button',
          style: styles.button,
          disabled: adding,
          'aria-label': t('finding_add_label', { category: categoryLabel(finding.category), country: countryName(finding.country), rate: finding.official[0] }),
          onClick: () => takeOver(finding),
        }, t('finding_add'))
        : null))));

  const remove = () => request('DELETE', `${URL}/${encodeURIComponent(removing.rate.id)}`).then((saved) => {
    if (!mounted.current) {
      return;
    }
    setData(ratesOf(saved));
    setStatus(t('removed', { category: categoryLabel(removing.category), rate: removing.rate.rate }));
    setRemoving(null);
  });

  // Enter in a field adds the rate instead of saving the surrounding shop settings form; Escape closes the form.
  const onKeyDown = (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      add();
    } else if (event.key === 'Escape') {
      event.preventDefault();
      closeForm();
    }
  };

  const errorId = 'fw-tax-rate-error';
  const invalid = (property) => (error?.property === property ? { 'aria-invalid': 'true', 'aria-describedby': errorId } : {});

  const items = data.categories.map(({ category, current, upcoming }) => h('li', { key: category, style: styles.item },
    h('div', { style: styles.line },
      h('span', { style: styles.name }, categoryLabel(category)),
      current === null
        ? h('span', { style: styles.muted }, t('none_yet'))
        : h('span', { style: styles.rate }, `${current.rate}%`),
      current?.setByYou ? h(Badge, { tone: 'neutral' }, t('set_by_you')) : null),
    upcoming.map((rate) => h('div', { key: `${rate.since}-${rate.id ?? 'bundled'}`, style: styles.change },
      h('span', null, t('becomes', { rate: rate.rate, date: formatDate(rate.since) })),
      rate.setByYou ? h(Badge, { tone: 'neutral' }, t('set_by_you')) : null,
      editable && rate.removable
        ? h('button', {
          type: 'button',
          style: { ...styles.button, ...styles.push },
          'aria-label': t('remove_label', { category: categoryLabel(category), rate: rate.rate, date: formatDate(rate.since) }),
          onClick: () => setRemoving({ category, rate }),
        }, t('remove'))
        : null))));

  const form = h('fieldset', { style: styles.fieldset },
    h('legend', { style: styles.legend }, t('add_title')),
    h('p', { style: styles.note }, t('add_note')),
    h('div', { style: styles.row },
      h('label', { style: styles.label }, t('type'),
        h('select', {
          value: draft.category,
          style: control,
          onChange: (event) => setDraft({ ...draft, category: event.target.value, rate: suggestedRate(data.types, event.target.value) }),
          onKeyDown,
          ...invalid('category'),
        }, data.types.map(({ category }) => h('option', { key: category, value: category }, categoryLabel(category))))),
      h('label', { style: styles.label }, t('rate'),
        h('span', { style: styles.percent },
          h('input', {
            ref: rateInput,
            type: 'text',
            inputMode: 'decimal',
            autoComplete: 'off',
            value: draft.rate,
            style: styles.rateInput,
            onChange: (event) => setDraft({ ...draft, rate: event.target.value }),
            onKeyDown,
            ...invalid('rate'),
          }),
          h('span', { 'aria-hidden': 'true' }, '%'))),
      h('label', { style: styles.label }, t('start'),
        h('input', {
          type: 'date',
          min: isoDate(today),
          value: draft.validFrom,
          style: control,
          onChange: (event) => setDraft({ ...draft, validFrom: event.target.value }),
          onKeyDown,
          ...invalid('validFrom'),
        })),
      h('div', { style: styles.actions },
        h('button', { type: 'button', style: styles.primary, disabled: adding, onClick: add }, t('add')),
        h('button', { type: 'button', style: styles.button, onClick: closeForm }, t('cancel')))),
    error ? h('p', { id: errorId, role: 'alert', style: styles.error }, error.message) : null);

  return h('div', { role: 'group', 'aria-labelledby': 'fw-tax-rates-title', style: styles.root },
    h('div', null,
      h('h4', { id: 'fw-tax-rates-title', style: styles.heading }, t('title', { country: countryName(data.country) })),
      h('p', { style: styles.help }, t('info'))),
    typeof typedCountry === 'string' && typedCountry !== '' && typedCountry !== data.country
      ? h('p', { role: 'status', style: styles.notice }, t('country_changed', { country: countryName(typedCountry) }))
      : null,
    findings,
    !open && error ? h('p', { role: 'alert', style: styles.error }, error.message) : null,
    items.length > 0 ? h('ul', { style: styles.list }, items) : h('p', { style: styles.empty }, t('empty')),
    editable && open ? form : null,
    editable && !open
      ? h('button', { ref: opener, type: 'button', style: styles.link, onClick: openForm }, `+ ${t('add')}`)
      : null,
    h('p', { role: 'status', 'aria-live': 'polite', style: styles.status }, status),
    h(ConsequenceDialog, {
      open: removing !== null,
      title: t('remove_title'),
      consequences: removing === null ? [] : [
        t('remove_consequence', { category: categoryLabel(removing.category), rate: removing.rate.rate, date: formatDate(removing.rate.since) }),
        t('remove_alert'),
      ],
      action: t('remove'),
      cancelText: t('cancel'),
      errorText: t('remove_error'),
      onConfirm: remove,
      onCancel: () => setRemoving(null),
    }));
}

// Sulu's mobx-react 5 turns an observer function into a class, where hooks fail; this shell reads the form store.
export default observer(({ disabled, formInspector }) => h(TaxRatesField, {
  disabled,
  saving: formInspector?.formStore?.saving === true,
  typedCountry: formInspector?.getValueByPath('/country'),
}));
