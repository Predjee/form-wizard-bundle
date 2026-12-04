import React from 'react';
import { action, extendObservable } from 'mobx';
import { observer } from 'mobx-react';
import { Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { triggerBrowserDownload } from '../../shared/download';
import { requestOpen } from '../../shared/sectionToggleState';
import { Badge, ConsequenceDialog, MoneyText, StatusBadge, color, fontSize, radius, space } from '../../shared/ui';
import ExportDialog from '../ExportDialog';
import SubmissionDetail from '../SubmissionDetail';
import { downloadExport, loadList, removeSubmission, resendConfirmation } from './inboxRequests';
import {
  ALL_CHIP,
  appendPage,
  debounce,
  emptyStateOf,
  hasMore,
  listQuery,
  moveSelection,
  relativeTime,
  selectionFromAttribute,
} from './inboxState';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_form_wizard.submission.inbox.${key}`, parameters);

const PAGE_SIZE = 30;
const SEARCH_DEBOUNCE_MS = 300;
const NARROW_QUERY = '(max-width: 899px)';
const SETTINGS_VIEW = 'yiggle_form_wizard.form_edit.details';
const KNOWN_CHIPS = ['all', 'to_do', 'awaiting_payment', 'refunded'];

const styles = {
  page: { display: 'grid', gridTemplateColumns: 'minmax(280px, 380px) minmax(0, 1fr)', gap: space.l, alignItems: 'start' },
  narrowPage: { display: 'block' },
  column: { border: `1px solid ${color.border}`, borderRadius: radius.control, background: color.surface, minWidth: 0 },
  head: { display: 'grid', gap: space.s, padding: space.m, borderBottom: `1px solid ${color.border}` },
  search: { width: '100%', boxSizing: 'border-box', padding: `${space.s}px ${space.m}px`, border: `1px solid ${color.border}`, borderRadius: radius.control, fontSize: fontSize.body },
  chips: { display: 'flex', flexWrap: 'wrap', gap: space.xs },
  chip: { display: 'inline-flex', alignItems: 'center', gap: space.xs, padding: `${space.xs}px ${space.s}px`, border: `1px solid ${color.border}`, borderRadius: radius.pill, background: color.surface, color: color.text, fontSize: fontSize.small, cursor: 'pointer' },
  chipActive: { borderColor: color.accentStrong, background: color.accentStrong, color: color.surface },
  count: { fontVariantNumeric: 'tabular-nums', fontWeight: 700 },
  list: { listStyle: 'none', margin: 0, padding: 0, maxHeight: 'calc(100vh - 320px)', minHeight: 160, overflowY: 'auto', outlineOffset: -2 },
  option: { display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) auto', gap: `2px ${space.s}px`, padding: `${space.s}px ${space.m}px`, borderBottom: `1px solid ${color.border}`, borderLeft: '3px solid transparent', cursor: 'pointer' },
  optionActive: { background: color.surfaceSubtle, borderLeftColor: color.accentStrong },
  name: { fontWeight: 700, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', color: color.text },
  amount: { textAlign: 'right', color: color.text },
  muted: { color: color.muted, fontSize: fontSize.small },
  more: { padding: space.m, textAlign: 'center' },
  pane: { padding: space.l, outlineOffset: -2 },
  empty: { padding: space.l, display: 'grid', gap: space.m, justifyItems: 'start', color: color.muted },
  link: { padding: 0, border: 0, background: 'none', color: color.accentStrong, fontSize: fontSize.body, fontWeight: 700, cursor: 'pointer' },
  button: { padding: `${space.s}px ${space.l}px`, border: 0, borderRadius: radius.control, background: color.accent, color: color.surface, fontSize: fontSize.body, fontWeight: 700, cursor: 'pointer' },
  error: { padding: space.l, color: color.error },
  visuallyHidden: { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap' },
};

const notify = (type, text) => snackbarStore.add({ type, text }, 6000);

/**
 * The people who filled in one form: a list on the left, the selected person on the right (FW-996). The selection
 * lives in the URL, so Back, a reload and a shared link open the same person.
 */
class InboxView extends React.Component {
  listRef = React.createRef();

  paneRef = React.createRef();

  request = 0;

  constructor(props) {
    super(props);

    extendObservable(this, {
      rows: [],
      total: 0,
      counts: [],
      page: 1,
      chip: ALL_CHIP,
      search: '',
      published: true,
      loading: false,
      failed: false,
      highlighted: null,
      narrow: false,
      exportOpen: false,
      exporting: false,
      deleteOpen: false,
      resending: false,
    });

    this.set = action((values) => Object.assign(this, values));
    this.commitSelection = debounce((id) => this.select(id));
    this.searchLater = debounce(() => this.load(1), SEARCH_DEBOUNCE_MS);
  }

  componentDidMount() {
    this.media = typeof window.matchMedia === 'function' ? window.matchMedia(NARROW_QUERY) : null;
    this.media?.addEventListener('change', this.handleMedia);
    this.set({ narrow: Boolean(this.media?.matches) });
    this.load(1);
  }

  componentWillUnmount() {
    this.media?.removeEventListener('change', this.handleMedia);
    this.commitSelection.cancel();
    this.searchLater.cancel();
  }

  handleMedia = (event) => this.set({ narrow: event.matches });

  get router() {
    return this.props.router;
  }

  get formId() {
    return this.router.attributes.id;
  }

  get selectedId() {
    return selectionFromAttribute(this.router.attributes.submission);
  }

  get options() {
    return this.router.route.options;
  }

  get selectedRow() {
    return this.rows.find((row) => row.id === this.selectedId) ?? null;
  }

  load(page) {
    const request = ++this.request;
    this.set({ loading: true, failed: false });

    loadList(this.formId, listQuery({ page, limit: PAGE_SIZE, chip: this.chip, search: this.search.trim() }))
      .then((data) => {
        if (request !== this.request) {
          return;
        }
        const nextRows = data._embedded?.fw_submissions ?? [];
        this.set({
          rows: page === 1 ? nextRows : appendPage(this.rows, nextRows),
          total: data.total ?? 0,
          counts: data.counts ?? [],
          published: data.form?.published !== false,
          page,
          loading: false,
        });
      })
      .catch(() => request === this.request && this.set({ loading: false, failed: true }));
  }

  // Redirect, not navigate: moving through people must not fill the Back button with every step.
  select(id) {
    this.commitSelection.cancel();
    this.set({ highlighted: null });
    const { submission, ...attributes } = this.router.attributes;
    this.router.redirect(this.router.route.name, id === null ? attributes : { ...attributes, submission: id });
  }

  // Arrow keys highlight at once; the URL and the pane follow after the debounce.
  get activeId() {
    return this.highlighted ?? this.selectedId;
  }

  chooseChip(key) {
    this.set({ chip: key });
    this.load(1);
  }

  handleSearch = (event) => {
    this.set({ search: event.target.value });
    this.searchLater();
  };

  handleListKeyDown = (event) => {
    const ids = this.rows.map((row) => row.id);
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const next = moveSelection(ids, this.activeId, event.key === 'ArrowDown' ? 1 : -1);
      if (next !== null) {
        this.set({ highlighted: next });
        document.getElementById(this.optionId(next))?.scrollIntoView({ block: 'nearest' });
        this.commitSelection(next);
      }
    } else if (event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      const next = event.key === 'Home' ? ids[0] : ids[ids.length - 1];
      if (next !== undefined) {
        this.select(next);
      }
    } else if ((event.key === 'Enter' || (event.key === 'Tab' && !event.shiftKey)) && this.activeId) {
      event.preventDefault();
      if (this.activeId !== this.selectedId) {
        this.select(this.activeId);
      }
      // The pane mounts after the URL changed, so focus waits a frame.
      window.requestAnimationFrame(() => this.paneRef.current?.focus());
    }
  };

  handlePaneKeyDown = (event) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
      event.preventDefault();
      if (this.narrow) {
        this.select(null);
      }
      window.requestAnimationFrame(() => this.listRef.current?.focus());
    }
  };

  handleSaved = (id, detail) => {
    this.set({ rows: this.rows.map((row) => (row.id === id ? { ...row, handled: Boolean(detail?.handled) } : row)) });
    this.load(1);
  };

  handleResend = () => {
    const id = this.selectedId;
    if (!id) {
      return;
    }
    this.set({ resending: true });
    resendConfirmation(id)
      .then((data) => notify('success', data?.message || translate('yiggle_form_wizard.submission.resend.sent_all')))
      .catch((error) => notify('error', error.message || translate('yiggle_form_wizard.submission.resend.error')))
      .finally(() => {
        this.set({ resending: false });
        this.load(1);
      });
  };

  handleDelete = () => {
    const id = this.selectedId;
    const ids = this.rows.map((row) => row.id);
    const next = ids.length > 1 ? moveSelection(ids, id, ids.indexOf(id) === ids.length - 1 ? -1 : 1) : null;

    return removeSubmission(id).then(() => {
      this.set({ deleteOpen: false });
      this.select(next);
      this.load(1);
    });
  };

  handleExport = (format, query) => {
    this.set({ exporting: true });
    notify('info', translate('yiggle_form_wizard.submission.export.preparing'));
    downloadExport(this.formId, format, query)
      .then(({ blob, filename }) => {
        triggerBrowserDownload(blob, filename);
        this.set({ exportOpen: false });
        notify('success', translate('yiggle_form_wizard.submission.export.success'));
      })
      .catch((error) => notify('error', `${translate('yiggle_form_wizard.submission.export.error')} (${error.message})`))
      .finally(() => this.set({ exporting: false }));
  };

  putOnline = () => {
    requestOpen('general');
    this.router.navigate(SETTINGS_VIEW, { id: this.formId });
  };

  optionId(id) {
    return `fw-inbox-option-${id}`;
  }

  nameOf(row) {
    return row.email || t('without_email');
  }

  renderChips() {
    return h('div', { role: 'group', 'aria-label': t('filters'), style: styles.chips },
      this.counts.map((count) => {
        const active = count.key === this.chip;

        return h('button', {
          key: count.key,
          type: 'button',
          'aria-pressed': active ? 'true' : 'false',
          style: active ? { ...styles.chip, ...styles.chipActive } : styles.chip,
          onClick: () => this.chooseChip(count.key),
        }, count.label, h('span', { style: styles.count }, count.count));
      }));
  }

  renderRow(row, now, locale) {
    const active = row.id === this.activeId;

    return h('li', {
      key: row.id,
      id: this.optionId(row.id),
      role: 'option',
      'aria-selected': active ? 'true' : 'false',
      style: active ? { ...styles.option, ...styles.optionActive } : styles.option,
      onClick: () => this.select(row.id),
    },
    h('span', { style: styles.name }, this.nameOf(row)),
    h('span', { style: styles.amount }, Number.isSafeInteger(row.amount) && row.amount > 0 ? h(MoneyText, { amount: row.amount, currency: row.currency, locale }) : null),
    h('time', { dateTime: row.createdAt, style: styles.muted }, relativeTime(row.createdAt, now, locale)),
    h('span', { style: { display: 'flex', gap: space.xs, justifyContent: 'flex-end' } },
      row.paymentStatus ? h(StatusBadge, { kind: 'payment', status: row.paymentStatus }) : h(Badge, null, row.status),
      row.handled ? null : h(Badge, { tone: 'warning' }, t('to_do'))));
  }

  renderEmpty(state) {
    if (state === 'nobody') {
      return h('div', { style: styles.empty },
        h('p', { style: { margin: 0 } }, t('empty.nobody')),
        this.published ? null : h('button', { type: 'button', style: styles.button, onClick: this.putOnline }, t('empty.put_online')));
    }

    const message = this.search.trim() !== ''
      ? t('empty.search', { search: this.search.trim() })
      : t(`empty.chip.${KNOWN_CHIPS.includes(this.chip) ? this.chip : 'other'}`);

    return h('div', { style: styles.empty },
      h('p', { style: { margin: 0 } }, message),
      h('button', {
        type: 'button',
        style: styles.link,
        onClick: () => {
          this.set({ search: '' });
          this.chooseChip(ALL_CHIP);
        },
      }, t('empty.show_all')));
  }

  renderList() {
    const locale = this.router.attributes.locale || document.documentElement.lang || undefined;
    const now = Date.now();
    const empty = this.loading && this.rows.length === 0 ? null : emptyStateOf({ rows: this.rows, counts: this.counts, chip: this.chip, search: this.search.trim() });

    return h('section', { 'aria-label': t('list'), style: styles.column },
      h('div', { style: styles.head },
        h('label', { htmlFor: 'fw-inbox-search', style: styles.visuallyHidden }, t('search')),
        h('input', { id: 'fw-inbox-search', type: 'search', value: this.search, placeholder: t('search'), style: styles.search, onChange: this.handleSearch }),
        this.renderChips()),
      this.failed
        ? h('p', { role: 'alert', style: styles.error }, t('load_error'))
        : empty
          ? this.renderEmpty(empty)
          : h('ul', {
            ref: this.listRef,
            role: 'listbox',
            tabIndex: 0,
            'aria-label': t('list'),
            'aria-controls': 'fw-inbox-pane',
            'aria-activedescendant': this.activeId ? this.optionId(this.activeId) : undefined,
            'aria-busy': this.loading ? 'true' : undefined,
            style: styles.list,
            onKeyDown: this.handleListKeyDown,
          }, this.rows.map((row) => this.renderRow(row, now, locale))),
      this.loading && this.rows.length === 0 ? h(Loader) : null,
      hasMore(this.rows, this.total) && !this.failed
        ? h('div', { style: styles.more }, h('button', { type: 'button', style: styles.link, disabled: this.loading, onClick: () => this.load(this.page + 1) }, t('load_more')))
        : null);
  }

  renderPane() {
    const id = this.selectedId;

    return h('section', {
      id: 'fw-inbox-pane',
      ref: this.paneRef,
      tabIndex: -1,
      'aria-label': this.selectedRow ? this.nameOf(this.selectedRow) : t('pane'),
      'aria-live': 'polite',
      style: { ...styles.column, ...styles.pane },
      onKeyDown: this.handlePaneKeyDown,
    },
    this.narrow ? h('button', { type: 'button', style: { ...styles.link, marginBottom: space.l }, onClick: () => this.select(null) }, `← ${t('back_to_list')}`) : null,
    id
      ? h(SubmissionDetail, { key: id, id, editable: this.options.editable === true, onSaved: this.handleSaved })
      : h('p', { style: styles.muted }, t('pick_someone')));
  }

  render() {
    const showPane = !this.narrow || this.selectedId !== null;
    const showList = !this.narrow || this.selectedId === null;

    return h(React.Fragment, null,
      h('div', { style: this.narrow ? styles.narrowPage : styles.page },
        showList ? this.renderList() : null,
        showPane ? this.renderPane() : null),
      this.options.exportable
        ? h(ExportDialog, { formId: this.formId, open: this.exportOpen, loading: this.exporting, onCancel: () => this.set({ exportOpen: false }), onConfirm: this.handleExport })
        : null,
      h(ConsequenceDialog, {
        open: this.deleteOpen,
        title: t('delete.title'),
        consequences: [t('delete.consequence', { name: this.selectedRow ? this.nameOf(this.selectedRow) : '' })],
        irreversibleText: t('delete.irreversible'),
        action: t('delete.confirm'),
        cancelText: translate('sulu_admin.cancel'),
        errorText: t('delete.error'),
        onConfirm: this.handleDelete,
        onCancel: () => this.set({ deleteOpen: false }),
      }));
  }
}

export default withToolbar(observer(InboxView), function () {
  const { editable, deletable, exportable } = this.options;
  const nobody = this.selectedId === null;
  const items = [];

  if (exportable) {
    items.push({ type: 'button', label: t('download_list'), icon: 'su-download', loading: this.exporting, disabled: this.exporting, onClick: () => this.set({ exportOpen: true }) });
  }
  if (editable) {
    items.push({ type: 'button', label: translate('yiggle_form_wizard.submission.resend.button'), icon: 'su-envelope', loading: this.resending, disabled: nobody || this.resending, onClick: this.handleResend });
  }
  if (deletable) {
    items.push({ type: 'button', label: translate('sulu_admin.delete'), icon: 'su-trash-alt', disabled: nobody, onClick: () => this.set({ deleteOpen: true }) });
  }

  return { items };
});
