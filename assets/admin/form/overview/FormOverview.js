import React from 'react';
import { action, extendObservable, observable } from 'mobx';
import { observer } from 'mobx-react';
import { Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import { routeRegistry } from 'sulu-admin-bundle/services/Router';
import { translate } from 'sulu-admin-bundle/utils';
import { requestOpen } from '../../shared/sectionRequest';
import { Badge, Card, SectionHeader, color, fontSize, radius, space } from '../../shared/ui';
import {
  SUBMISSIONS_VIEW,
  TAB_VIEWS,
  isEmptyForm,
  latestSubmissionsOf,
  registrationsOf,
  summaryGroups,
  viewOf,
  warningsOf,
} from './overviewModel';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.form.overview.${key}`, parameters);

const TAB_TITLES = {
  settings: 'yiggle_hive.form.tabs.settings',
  emails: 'yiggle_hive.form.tabs.email',
  payment: 'yiggle_hive.commerce.tabs.payment',
};

const styles = {
  page: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: space.l, alignItems: 'start' },
  wide: { gridColumn: '1 / -1' },
  stack: { display: 'flex', flexDirection: 'column', gap: space.m },
  status: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: space.s, color: color.text, fontSize: fontSize.body },
  list: { listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: space.s },
  row: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: space.s },
  text: { margin: 0, flex: '1 1 200px', minWidth: 0, color: color.text, fontSize: fontSize.body },
  muted: { margin: 0, color: color.muted, fontSize: fontSize.body },
  figure: { margin: 0, color: color.text, fontSize: fontSize.title, fontWeight: 700 },
  warning: {
    display: 'flex',
    flexWrap: 'wrap',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: space.s,
    padding: `${space.s}px ${space.m}px`,
    border: `1px solid ${color.warningBorder}`,
    borderRadius: radius.control,
    background: color.warningSurface,
    color: color.warningText,
    fontSize: fontSize.body,
  },
  groupTitle: { margin: `${space.s}px 0 ${space.xs}px`, color: color.muted, fontSize: fontSize.small, fontWeight: 700 },
  link: {
    flex: '0 0 auto',
    padding: `${space.xs}px ${space.s}px`,
    border: 0,
    borderRadius: radius.control,
    background: 'transparent',
    color: color.accent,
    fontSize: fontSize.body,
    fontWeight: 700,
    cursor: 'pointer',
  },
  primary: {
    alignSelf: 'flex-start',
    padding: `${space.s}px ${space.l}px`,
    border: 0,
    borderRadius: radius.control,
    background: color.accent,
    color: color.surface,
    fontSize: fontSize.body,
    fontWeight: 700,
    cursor: 'pointer',
  },
  error: { color: color.error, fontSize: fontSize.body },
};

const formatDate = (value) => {
  const date = value ? new Date(value) : null;

  return date && !Number.isNaN(date.getTime()) ? date.toLocaleDateString(undefined, { dateStyle: 'medium' }) : '';
};

// A tab the user may not open (e.g. *Payment* without payment rights) has no view, so it gets no link.
const reachable = (view) => view !== null && Object.prototype.hasOwnProperty.call(routeRegistry.getAll(), view);

const LinkButton = ({ label, description, onClick }) =>
  h('button', { type: 'button', style: styles.link, onClick, 'aria-label': description ? `${label}: ${description}` : undefined }, label);

/**
 * First tab of an existing form (ADR 017): how the form stands, what needs attention and one line per settings
 * section, each linking to where it is changed. Reads only; every block is left out when the user may not see it.
 */
class FormOverview extends React.Component {
  constructor(props) {
    super(props);
    // By reference: a deep MobX 4 observable turns the arrays into array-likes that fail Array.isArray.
    extendObservable(this, { data: null, failed: false, loading: false }, { data: observable.ref });
    this.setResult = action((data, failed) => {
      this.data = data;
      this.failed = failed;
      this.loading = false;
    });
    this.setLoading = action(() => {
      this.loading = true;
    });
  }

  componentDidMount() {
    this.load();
  }

  get formId() {
    return this.props.router?.attributes?.id;
  }

  load = () => {
    if (this.loading || !this.formId) {
      return;
    }

    this.setLoading();
    fetch(`/admin/api/hive/forms/${encodeURIComponent(this.formId)}/overview`, {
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
  };

  open(view, section = null, attributes = null) {
    if (!view) {
      return;
    }
    requestOpen(section);
    this.props.router.navigate(view, attributes ?? { id: this.formId });
  }

  renderStatus(data) {
    const online = data.status === 'online';

    return h(Card, null,
      h(SectionHeader, { title: t('status_title') }),
      h('div', { style: styles.status },
        h(Badge, { tone: online ? 'neutral' : 'warning' }, translate(online ? 'yiggle_hive.form.status_online' : 'yiggle_hive.form.status_draft')),
        h('span', { style: styles.muted }, data.openUntil ? t('closes_on', { date: formatDate(data.openUntil) }) : t('never_closes'))));
  }

  renderWarnings(warnings) {
    return h('section', { 'aria-labelledby': 'fw-overview-warnings', style: styles.wide },
      h(Card, null,
        h(SectionHeader, { id: 'fw-overview-warnings', title: t('warnings_title') }),
        warnings.length === 0
          ? h('p', { style: styles.muted }, t('no_warnings'))
          : h('ul', { style: styles.list }, warnings.map((warning) => h('li', { key: `${warning.key}-${warning.section ?? ''}`, style: styles.warning },
            h('span', { style: { flex: '1 1 200px', minWidth: 0 } }, translate(warning.key, warning.parameters)),
            reachable(warning.view) ? h(LinkButton, { label: t('fix'), description: translate(warning.key, warning.parameters), onClick: () => this.open(warning.view, warning.section, warning.attributes) }) : null)))));
  }

  renderRegistrations(registrations) {
    return h(Card, null,
      h(SectionHeader, { title: t('registrations_title') }),
      h('p', { style: styles.figure }, registrations.max === null
        ? t('registrations_count', { taken: registrations.taken })
        : t('registrations_of_max', { taken: registrations.taken, max: registrations.max })));
  }

  renderLatest(latest) {
    return h(Card, null,
      h(SectionHeader, { title: t('latest_title') }),
      latest.items.length === 0
        ? h('p', { style: styles.muted }, t('latest_empty'))
        : h('ul', { style: styles.list }, latest.items.map((item) => h('li', { key: item.id, style: styles.row },
          h('span', { style: styles.text },
            typeof item.person === 'string' && reachable(SUBMISSIONS_VIEW)
              ? h(LinkButton, { label: item.person, onClick: () => this.open(SUBMISSIONS_VIEW, null, { id: this.formId, submission: item.id }) })
              : (item.person ?? formatDate(item.createdAt)),
            typeof item.person === 'string' ? h('span', { style: { color: color.muted } }, ` · ${formatDate(item.createdAt)}`) : null),
          h(Badge, null, translate(`yiggle_hive.submission.filter.status.${item.status}`))))),
      latest.total > 0 && reachable(SUBMISSIONS_VIEW)
        ? h('div', { style: { marginTop: space.m } }, h(LinkButton, { label: t('all_submissions', { count: latest.total }), onClick: () => this.open(SUBMISSIONS_VIEW) }))
        : null);
  }

  renderSummaries(groups) {
    if (groups.length === 0) {
      return null;
    }

    return h('section', { 'aria-labelledby': 'fw-overview-settings', style: styles.wide },
      h(Card, null,
        h(SectionHeader, { id: 'fw-overview-settings', title: t('settings_title') }),
        groups.map((group) => h('div', { key: group.tab },
          h('h5', { style: styles.groupTitle }, TAB_TITLES[group.tab] ? translate(TAB_TITLES[group.tab]) : t('other_tab')),
          h('ul', { style: styles.list }, group.sections.map((entry) => {
            const sentence = translate(entry.key, entry.parameters);
            const view = viewOf(group.tab);
            const canChange = reachable(view);

            return h('li', { key: entry.section, style: styles.row },
              h('p', { style: styles.text }, sentence),
              canChange ? h(LinkButton, { label: t('change'), description: sentence, onClick: () => this.open(view, entry.section) }) : null);
          }))))));
  }

  renderEmpty() {
    return h('section', { style: styles.wide },
      h(Card, null,
        h('div', { style: styles.stack },
          h(SectionHeader, { title: t('empty_title'), help: t('empty_text') }),
          h('button', { type: 'button', style: styles.primary, onClick: () => this.open(TAB_VIEWS.steps) }, t('add_first')))));
  }

  render() {
    const { data, failed } = this;
    if (!data) {
      return failed ? h('div', { role: 'alert', style: styles.error }, t('load_error')) : h(Loader);
    }

    const empty = isEmptyForm(data);
    const registrations = registrationsOf(data);
    const latest = latestSubmissionsOf(data);
    // The empty state already says what to do first, so the "no steps" warning would only repeat it.
    const warnings = warningsOf(data).filter((warning) => !(empty && warning.view === TAB_VIEWS.steps));

    return h('div', { style: styles.page, 'data-hive-screen': 'overview' },
      empty ? this.renderEmpty() : null,
      this.renderWarnings(warnings),
      this.renderStatus(data),
      !empty && registrations ? this.renderRegistrations(registrations) : null,
      !empty && latest ? this.renderLatest(latest) : null,
      this.renderSummaries(summaryGroups(data.summaries)));
  }
}

export default withToolbar(observer(FormOverview), function () {
  return { items: [] };
});
