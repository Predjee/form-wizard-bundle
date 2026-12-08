import React from 'react';
import { action, extendObservable } from 'mobx';
import { observer } from 'mobx-react';
import { Icon, Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import { userStore } from 'sulu-admin-bundle/stores';
import { translate } from 'sulu-admin-bundle/utils';
import { color } from '../shared/ui/tokens';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.processing.${key}`, parameters);

const ENDPOINT = '/admin/api/hive/processing';
const REFRESH_INTERVAL = 30000;

const TONES = {
  ok: { color: color.successText, background: color.successSurface, border: color.successBorder, icon: 'su-check-circle' },
  unknown: { color: color.muted, background: color.surfaceSubtle, border: color.borderStrong, icon: 'su-information' },
  warning: { color: color.warningText, background: color.warningSurface, border: color.warningBorder, icon: 'su-exclamation-triangle' },
  error: { color: color.dangerText, background: color.dangerSurface, border: color.dangerBorder, icon: 'su-exclamation-circle' },
};

const styles = {
  page: { display: 'flex', flexDirection: 'column', gap: 32, maxWidth: 1200 },
  banner: (tone) => ({
    display: 'flex',
    alignItems: 'center',
    gap: 16,
    padding: '16px 20px',
    borderRadius: 6,
    border: `1px solid ${tone.border}`,
    borderLeft: `6px solid ${tone.color}`,
    background: tone.background,
    color: tone.color,
  }),
  bannerIcon: { fontSize: 24 },
  bannerTitle: { fontSize: 18, fontWeight: 700, margin: 0 },
  bannerMeta: { fontSize: 13, color: color.muted, marginTop: 2 },
  sectionTitle: { fontSize: 16, fontWeight: 700, margin: '0 0 12px', color: color.text },
  grid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 16 },
  card: (tone) => ({
    display: 'flex',
    flexDirection: 'column',
    gap: 8,
    padding: 16,
    borderRadius: 6,
    background: color.surface,
    border: `1px solid ${color.border}`,
    borderTop: `4px solid ${tone.color}`,
    boxShadow: '0 1px 2px rgba(0, 0, 0, 0.04)',
  }),
  cardHeader: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  cardLabel: { fontSize: 13, fontWeight: 600, color: color.muted, textTransform: 'uppercase', letterSpacing: '0.03em' },
  badge: (tone) => ({
    display: 'inline-flex',
    alignItems: 'center',
    gap: 4,
    padding: '2px 8px',
    borderRadius: 999,
    fontSize: 12,
    fontWeight: 600,
    whiteSpace: 'nowrap',
    color: tone.color,
    background: tone.background,
  }),
  value: { fontSize: 30, fontWeight: 700, lineHeight: 1.1, color: color.text, fontVariantNumeric: 'tabular-nums' },
  valueSmall: { fontSize: 18, fontWeight: 700, lineHeight: 1.3, color: color.text },
  hint: { fontSize: 12, lineHeight: 1.5, color: color.muted, margin: 0 },
  table: { width: '100%', maxWidth: 640, borderCollapse: 'collapse', background: color.surface, border: `1px solid ${color.border}`, borderRadius: 6 },
  th: { textAlign: 'left', fontSize: 12, fontWeight: 600, color: color.muted, textTransform: 'uppercase', letterSpacing: '0.03em', padding: '10px 16px', borderBottom: `1px solid ${color.border}` },
  thNumber: { textAlign: 'right' },
  td: { padding: '10px 16px', borderBottom: `1px solid ${color.surfaceSubtle}`, fontSize: 14, color: color.text },
  tdNumber: { textAlign: 'right', fontVariantNumeric: 'tabular-nums' },
  visuallyHidden: { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap' },
  error: { padding: 16, borderRadius: 6, background: TONES.error.background, color: TONES.error.color },
};

const tone = (status) => TONES[status] || TONES.unknown;

const formatDateTime = (value) =>
  new Date(value).toLocaleString(userStore.systemLocale || undefined, { dateStyle: 'medium', timeStyle: 'short' });

const formatTime = (value) =>
  new Date(value).toLocaleTimeString(userStore.systemLocale || undefined, { hour: '2-digit', minute: '2-digit', second: '2-digit' });

const formatNumber = (value) => new Intl.NumberFormat(userStore.systemLocale || undefined).format(value);

function hintParameters(signal, data) {
  const { thresholds, transports } = data;

  switch (signal.key) {
    case 'queue':
      return { transport: transports.queue };
    case 'failed':
      return { transport: transports.failure };
    case 'worker':
      return { minutes: thresholds.workerMinutes };
    case 'unconfirmed':
      return { minutes: thresholds.unconfirmedMinutes };
    case 'open_payments':
      return { minutes: thresholds.openPaymentMinutes, days: thresholds.openPaymentDays };
    default:
      return {};
  }
}

function SignalValue({ signal }) {
  if (signal.key === 'worker') {
    return h('div', { style: styles.valueSmall }, signal.at ? formatDateTime(signal.at) : t('never'));
  }

  return h('div', { style: styles.value }, signal.count === null ? t('unknown') : formatNumber(signal.count));
}

function SignalCard({ signal, data }) {
  const signalTone = tone(signal.status);

  return h(
    'section',
    { style: styles.card(signalTone), 'aria-label': t(`signal.${signal.key}.label`) },
    h(
      'div',
      { style: styles.cardHeader },
      h('span', { style: styles.cardLabel }, t(`signal.${signal.key}.label`)),
      h('span', { style: styles.badge(signalTone) }, h(Icon, { name: signalTone.icon }), t(`status.${signal.status}`))
    ),
    h(SignalValue, { signal }),
    h('p', { style: styles.hint }, t(`signal.${signal.key}.hint`, hintParameters(signal, data)))
  );
}

function ThroughputTable({ throughput }) {
  const [day, week] = throughput;
  const rows = [
    ['registrations', (period) => period.registrations],
    // Payment rows are only sent when commerce is enabled.
    ...['paid', 'open', 'unpaid'].filter((key) => key in day).map((key) => [key, (period) => period[key]]),
    ...Object.keys(day.mails).map((type) => [`mail.${type}`, (period) => period.mails[type] || 0]),
  ];

  return h(
    'table',
    { style: styles.table },
    h(
      'thead',
      null,
      h(
        'tr',
        null,
        h('th', { style: styles.th, scope: 'col' }, h('span', { style: styles.visuallyHidden }, t('throughput.title'))),
        h('th', { style: { ...styles.th, ...styles.thNumber }, scope: 'col' }, t('throughput.day')),
        h('th', { style: { ...styles.th, ...styles.thNumber }, scope: 'col' }, t('throughput.week'))
      )
    ),
    h(
      'tbody',
      null,
      rows.map(([key, value]) =>
        h(
          'tr',
          { key },
          h('th', { style: { ...styles.td, fontWeight: 400 }, scope: 'row' }, t(`throughput.${key}`)),
          h('td', { style: { ...styles.td, ...styles.tdNumber } }, formatNumber(value(day))),
          h('td', { style: { ...styles.td, ...styles.tdNumber } }, formatNumber(value(week)))
        )
      )
    )
  );
}

class ProcessingOverview extends React.Component {
  constructor(props) {
    super(props);

    extendObservable(this, { data: null, loading: false, failed: false });

    this.setResult = action((data, failed) => {
      this.data = data ?? this.data;
      this.failed = failed;
      this.loading = false;
    });
    this.setLoading = action(() => {
      this.loading = true;
    });
    this.load = this.load.bind(this);
  }

  componentDidMount() {
    this.load();
    this.interval = window.setInterval(this.load, REFRESH_INTERVAL);
  }

  componentWillUnmount() {
    window.clearInterval(this.interval);
  }

  load() {
    if (this.loading) {
      return;
    }

    this.setLoading();
    fetch(ENDPOINT, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then((response) => {
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }

        return response.json();
      })
      .then((data) => this.setResult(data, false))
      .catch(() => this.setResult(null, true));
  }

  render() {
    const { data, failed } = this;

    if (!data) {
      return failed ? h('div', { role: 'alert', style: styles.error }, t('load_error')) : h(Loader);
    }

    const overallTone = tone(data.status);

    return h(
      'div',
      { style: styles.page, 'data-hive-screen': 'processing' },
      h(
        'div',
        { style: styles.banner(overallTone), role: 'status', 'aria-live': 'polite' },
        h(Icon, { name: overallTone.icon, style: styles.bannerIcon }),
        h(
          'div',
          null,
          h('h2', { style: styles.bannerTitle }, t(`overall.${data.status}`)),
          h(
            'div',
            { style: styles.bannerMeta },
            t('checked_at', { time: formatTime(data.checkedAt) }),
            failed ? ` · ${t('load_error')}` : null
          )
        )
      ),
      h(
        'div',
        { style: styles.grid },
        data.signals.map((signal) => h(SignalCard, { key: signal.key, signal, data }))
      ),
      h(
        'section',
        null,
        h('h2', { style: styles.sectionTitle }, t('throughput.title')),
        h(ThroughputTable, { throughput: data.throughput })
      )
    );
  }
}

export default withToolbar(observer(ProcessingOverview), function () {
  return {
    items: [
      {
        type: 'button',
        label: t('refresh'),
        icon: 'su-sync',
        loading: this.loading,
        disabled: this.loading,
        onClick: this.load,
      },
    ],
  };
});
