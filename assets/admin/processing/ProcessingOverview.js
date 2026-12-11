import React from 'react';
import { action, extendObservable } from 'mobx';
import { observer } from 'mobx-react';
import { Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import { userStore } from 'sulu-admin-bundle/stores';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, Card, Icon, color, font, fontSize, radius, space, visuallyHidden } from '../shared/ui';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.processing.${key}`, parameters);

const ENDPOINT = '/admin/api/hive/processing';
const REFRESH_INTERVAL = 30000;

const TONES = {
  ok: { badge: 'success', color: color.ok, background: color.okWash, border: color.okLine, icon: 'check' },
  unknown: { badge: 'neutral', color: color.ink, background: color.sunk, border: color.lineStrong, icon: 'eye' },
  warning: { badge: 'warning', color: color.wait, background: color.waitWash, border: color.waitLine, icon: 'alert' },
  error: { badge: 'danger', color: color.bad, background: color.badWash, border: color.badLine, icon: 'alert' },
};

const styles = {
  page: { display: 'flex', flexDirection: 'column', gap: space.xl, maxWidth: 1200, paddingBottom: space.xl, fontFamily: font.family },
  banner: (tone) => ({
    display: 'flex',
    alignItems: 'center',
    gap: space.m,
    padding: `${space.m}px ${space.l}px`,
    borderRadius: radius.card,
    border: `1px solid ${tone.border}`,
    background: tone.background,
    color: tone.color,
  }),
  bannerIcon: (tone) => ({ display: 'grid', placeItems: 'center', width: 40, height: 40, flex: 'none', borderRadius: radius.pill, background: color.paper, color: tone.color }),
  bannerTitle: { margin: 0, fontSize: fontSize.title, fontWeight: 700 },
  bannerMeta: { marginTop: 2, color: color.ink, fontSize: fontSize.small },
  sectionTitle: { margin: `0 0 ${space.m}px`, color: color.muted, fontSize: fontSize.small, fontWeight: 700 },
  grid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: space.m },
  card: { display: 'flex', flexDirection: 'column', gap: space.s, height: '100%', boxSizing: 'border-box' },
  cardHeader: { display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: space.s },
  cardLabel: { color: color.muted, fontSize: fontSize.small, fontWeight: 700 },
  value: { color: color.ink, fontSize: 30, fontWeight: 700, lineHeight: 1.1, fontVariantNumeric: 'tabular-nums' },
  valueSmall: { color: color.ink, fontSize: fontSize.title, fontWeight: 700, lineHeight: 1.3 },
  hint: { margin: 0, color: color.muted, fontSize: fontSize.small, lineHeight: 1.5 },
  tableCard: { maxWidth: 640, padding: 0, overflow: 'hidden' },
  table: { width: '100%', borderCollapse: 'collapse' },
  th: { padding: `${space.s}px ${space.l}px`, borderBottom: `1px solid ${color.line}`, background: color.canvas, color: color.muted, fontSize: fontSize.small, fontWeight: 700, textAlign: 'left' },
  thNumber: { textAlign: 'right' },
  td: { padding: `${space.s}px ${space.l}px`, borderBottom: `1px solid ${color.line}`, color: color.ink, fontSize: fontSize.body },
  tdNumber: { textAlign: 'right', fontVariantNumeric: 'tabular-nums' },
  error: { padding: `${space.m}px ${space.l}px`, borderRadius: radius.field, border: `1px solid ${color.badLine}`, background: color.badWash, color: color.bad, fontSize: fontSize.body },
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
  const labelId = `hive-signal-${signal.key}`;

  return h(Card, { as: 'section', 'aria-labelledby': labelId },
    h('div', { style: styles.card },
      h('div', { style: styles.cardHeader },
        h('h3', { id: labelId, style: { ...styles.cardLabel, margin: 0 } }, t(`signal.${signal.key}.label`)),
        h(Badge, { tone: signalTone.badge }, h(Icon, { name: signalTone.icon, size: 14 }), t(`status.${signal.status}`))),
      h(SignalValue, { signal }),
      h('p', { style: styles.hint }, t(`signal.${signal.key}.hint`, hintParameters(signal, data)))));
}

function ThroughputTable({ throughput }) {
  const [day, week] = throughput;
  const rows = [
    ['registrations', (period) => period.registrations],
    // Payment rows are only sent when commerce is enabled.
    ...['paid', 'open', 'cancelled'].filter((key) => key in day).map((key) => [key, (period) => period[key]]),
    ...Object.keys(day.mails).map((type) => [`mail.${type}`, (period) => period.mails[type] || 0]),
  ];

  return h(Card, { style: styles.tableCard }, h(
    'table',
    { style: styles.table },
    h(
      'thead',
      null,
      h(
        'tr',
        null,
        h('th', { style: styles.th, scope: 'col' }, h('span', { style: visuallyHidden }, t('throughput.title'))),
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
  ));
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
        h('span', { style: styles.bannerIcon(overallTone) }, h(Icon, { name: overallTone.icon, size: 22 })),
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
