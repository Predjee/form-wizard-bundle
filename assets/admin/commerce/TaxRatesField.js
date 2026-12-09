import React, { useCallback, useEffect, useRef, useState } from 'react';
import { observer } from 'mobx-react';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, ConsequenceDialog, color, fontSize, radius, space } from '../shared/ui';
import { isoDate, isValidStartDate, ratesOf, suggestedRate, toBasisPoints } from './taxRates';

const h = React.createElement;
const KEY = 'yiggle_hive.commerce.shop_settings.tax_rates.';
const t = (key, parameters) => translate(KEY + key, parameters);
const URL = '/admin/api/hive/shop-settings/shop/tax-rates';
// The bundled data dates a rate in force before the bundle tracked it at this day.
const TRACKED_SINCE = '2000-01-01';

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
  table: { width: '100%', borderCollapse: 'collapse', fontSize: fontSize.body },
  th: { padding: `${space.s}px ${space.s}px ${space.s}px 0`, borderBottom: `1px solid ${color.border}`, color: color.muted, fontSize: fontSize.small, fontWeight: 700, textAlign: 'left' },
  td: { padding: `${space.s}px ${space.s}px ${space.s}px 0`, borderBottom: `1px solid ${color.border}`, verticalAlign: 'middle' },
  rate: { fontVariantNumeric: 'tabular-nums', fontWeight: 600 },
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
 * The VAT rates of the seller's country in the shop settings (ADR 021): per category the rate in force and the
 * changes to come, *New rate from a date*, and removing an own change before it takes effect. Stores no form value:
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
  const mounted = useRef(true);
  const rateInput = useRef(null);

  // A new entry starts from the rate in force for its type, so the administrator only types what changes.
  const show = useCallback((loaded, category) => {
    const rates = ratesOf(loaded);
    setData(rates);
    setDraft((current) => {
      const chosen = category ?? current.category;

      return { category: chosen, rate: suggestedRate(rates.types, chosen), validFrom: category === undefined ? current.validFrom : '' };
    });
  }, []);

  const load = useCallback(() => request('GET', URL)
    .then((loaded) => {
      if (mounted.current) {
        show(loaded);
        setFailed(false);
      }
    })
    .catch(() => {
      if (mounted.current) {
        setFailed(true);
      }
    }), [show]);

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
        show(saved, draft.category);
        setStatus(t('added', { category: categoryLabel(draft.category), rate: draft.rate, date: formatDate(draft.validFrom) }));
      })
      .catch((exception) => mounted.current && setError({ property: exception.property ?? null, message: exception.message }))
      .finally(() => mounted.current && setAdding(false));
  };

  const remove = () => request('DELETE', `${URL}/${encodeURIComponent(removing.rate.id)}`).then((saved) => {
    if (!mounted.current) {
      return;
    }
    setData(ratesOf(saved));
    setStatus(t('removed', { category: categoryLabel(removing.category), rate: removing.rate.rate }));
    setRemoving(null);
  });

  // Enter in a field adds the rate instead of saving the surrounding shop settings form.
  const submitOnEnter = (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      add();
    }
  };

  const errorId = 'fw-tax-rate-error';
  const invalid = (property) => (error?.property === property ? { 'aria-invalid': 'true', 'aria-describedby': errorId } : {});

  const rows = data.categories.flatMap(({ category, current, upcoming }) => [current, ...upcoming]
    .filter((rate) => rate !== null)
    .map((rate) => {
      const coming = rate !== current;
      return h('tr', { key: `${category}-${rate.since}-${rate.id ?? 'bundled'}` },
        h('th', { scope: 'row', style: { ...styles.td, fontWeight: 400 } }, categoryLabel(category)),
        h('td', { style: styles.td }, h('span', { style: styles.rate }, `${rate.rate}%`)),
        h('td', { style: styles.td },
          coming
            ? h(Badge, { tone: 'warning' }, t('from', { date: formatDate(rate.since) }))
            : h('span', { style: styles.muted }, rate.since === TRACKED_SINCE ? t('in_force') : t('since', { date: formatDate(rate.since) }))),
        h('td', { style: styles.td }, rate.setByYou ? h(Badge, { tone: 'neutral' }, t('set_by_you')) : h('span', { style: styles.muted }, t('set_by_law'))),
        h('td', { style: { ...styles.td, textAlign: 'right' } },
          editable && rate.removable
            ? h('button', {
              type: 'button',
              style: styles.button,
              'aria-label': t('remove_label', { category: categoryLabel(category), rate: rate.rate, date: formatDate(rate.since) }),
              onClick: () => setRemoving({ category, rate }),
            }, t('remove'))
            : null));
    }));

  return h('div', { role: 'group', 'aria-labelledby': 'fw-tax-rates-title', style: styles.root },
    h('div', null,
      h('h4', { id: 'fw-tax-rates-title', style: styles.heading }, t('title', { country: countryName(data.country) })),
      h('p', { style: styles.help }, t('info'))),
    typeof typedCountry === 'string' && typedCountry !== '' && typedCountry !== data.country
      ? h('p', { role: 'status', style: styles.notice }, t('country_changed', { country: countryName(typedCountry) }))
      : null,
    h('table', { style: styles.table },
      h('thead', null, h('tr', null,
        h('th', { scope: 'col', style: styles.th }, t('type')),
        h('th', { scope: 'col', style: styles.th }, t('rate')),
        h('th', { scope: 'col', style: styles.th }, t('applies')),
        h('th', { scope: 'col', style: styles.th }, t('set_by')),
        h('th', { scope: 'col', style: styles.th }, h('span', { style: styles.srOnly }, t('actions'))))),
      h('tbody', null, rows.length > 0
        ? rows
        : h('tr', null, h('td', { colSpan: 5, style: { ...styles.td, ...styles.muted } }, t('empty'))))),
    editable
      ? h('fieldset', { style: styles.fieldset },
        h('legend', { style: styles.legend }, t('add_title')),
        h('div', { style: styles.row },
          h('label', { style: styles.label }, t('type'),
            h('select', {
              value: draft.category,
              style: control,
              onChange: (event) => setDraft({ ...draft, category: event.target.value, rate: suggestedRate(data.types, event.target.value) }),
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
                onKeyDown: submitOnEnter,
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
              onKeyDown: submitOnEnter,
              ...invalid('validFrom'),
            })),
          h('button', { type: 'button', style: styles.primary, disabled: adding, onClick: add }, t('add'))),
        error ? h('p', { id: errorId, role: 'alert', style: styles.error }, error.message) : null)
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
