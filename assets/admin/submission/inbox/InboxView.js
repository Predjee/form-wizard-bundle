import React from 'react';
import { action, extendObservable, observable } from 'mobx';
import { observer } from 'mobx-react';
import { Loader } from 'sulu-admin-bundle/components';
import { withToolbar } from 'sulu-admin-bundle/containers';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { triggerBrowserDownload } from '../../shared/download';
import { requestOpen } from '../../shared/sectionRequest';
import { Avatar, Button, ConsequenceDialog, FilterTokens, MoneyText, SearchField, ViewChips } from '../../shared/ui';
import ExportDialog from '../ExportDialog';
import SubmissionDetail from '../SubmissionDetail';
import FilterPanel from './FilterPanel';
import RowBadge from './RowBadge';
import { downloadExport, loadFilterQuestions, loadList, removeSubmission } from './inboxRequests';
import {
  NO_FILTERS, filterParameters, filterTokens, isFiltering, withinQuestions, withoutToken,
} from './inboxFilterState';
import { ensureInboxStyles } from './inboxStyles';
import {
  ALL_CHIP,
  appendPage,
  debounce,
  emptyStateOf,
  hasMore,
  listQuery,
  moveSelection,
  relativeTime,
  replaceRow,
  rowSummary,
  rowTitle,
  selectionFromAttribute,
} from './inboxState';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.submission.inbox.${key}`, parameters);

const PAGE_SIZE = 30;
const SEARCH_DEBOUNCE_MS = 300;
const NARROW_QUERY = '(max-width: 899px)';
const SETTINGS_VIEW = 'yiggle_hive.form_edit.details';
const KNOWN_CHIPS = ['all', 'to_do', 'awaiting_payment', 'refunded', 'charged_back', 'cancelled'];
const SEARCH_ID = 'hive-inbox-search';

const notify = (type, text) => snackbarStore.add({ type, text }, 6000);

/**
 * The people who filled in one form: a list on the left, the selected person on the right. The selection
 * lives in the URL, so Back, a reload and a shared link open the same person.
 */
class InboxView extends React.Component {
  listRef = React.createRef();

  paneRef = React.createRef();

  request = 0;

  constructor(props) {
    super(props);
    ensureInboxStyles();

    extendObservable(this, {
      rows: [],
      total: 0,
      counts: [],
      page: 1,
      chip: ALL_CHIP,
      search: '',
      filters: NO_FILTERS,
      questions: [],
      published: true,
      followUp: false,
      pages: [],
      loading: false,
      failed: false,
      highlighted: null,
      narrow: false,
      exportOpen: false,
      exporting: false,
      deleteOpen: false,
    }, { filters: observable.ref, questions: observable.ref });

    this.set = action((values) => Object.assign(this, values));
    this.commitSelection = debounce((id) => this.select(id));
    this.searchLater = debounce(() => this.load(1), SEARCH_DEBOUNCE_MS);
  }

  get filterQuery() {
    return filterParameters(this.filters, { followUp: this.followUp });
  }

  get filtering() {
    return isFiltering(this.filters);
  }

  componentDidMount() {
    this.media = typeof window.matchMedia === 'function' ? window.matchMedia(NARROW_QUERY) : null;
    this.media?.addEventListener('change', this.handleMedia);
    this.set({ narrow: Boolean(this.media?.matches) });
    this.load(1);
    loadFilterQuestions(this.formId)
      .then((data) => this.set({ questions: Array.isArray(data.questions) ? data.questions : [] }))
      .catch(() => {});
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

    loadList(this.formId, listQuery({ page, limit: PAGE_SIZE, chip: this.chip, search: this.search.trim(), filters: this.filterQuery }))
      .then((data) => {
        if (request !== this.request) {
          return;
        }
        const nextRows = data._embedded?.hive_submissions ?? [];
        this.set({
          rows: page === 1 ? nextRows : appendPage(this.rows, nextRows),
          total: data.total ?? 0,
          counts: data.counts ?? [],
          published: data.form?.published !== false,
          followUp: data.form?.followUp === true,
          pages: Array.isArray(data.form?.pages) ? data.form.pages.filter((title) => typeof title === 'string' && title !== '') : [],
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

  handleSearch = (search) => {
    this.set({ search });
    this.searchLater();
  };

  // A ticked pill applies at once; typed dates wait like the search does.
  handleFilters = (filters) => {
    this.searchLater.cancel();
    this.set({ filters: withinQuestions(filters, this.questions) });
    this.load(1);
  };

  handleFiltersLater = (filters) => {
    this.set({ filters: withinQuestions(filters, this.questions) });
    this.searchLater();
  };

  // The last token gone, focus goes back to the search the tokens sit under.
  handleRemoveToken = (id) => {
    const filters = withoutToken(this.filters, id);
    this.handleFilters(filters);
    if (!isFiltering(filters)) {
      window.requestAnimationFrame(() => document.getElementById(SEARCH_ID)?.focus());
    }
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

  // An action changed one person: their row is replaced in place and only the chip counts reload, so the selection
  // and the loaded pages stay.
  handleChanged = (row) => {
    this.set({ rows: replaceRow(this.rows, row) });
    loadList(this.formId, listQuery({ page: 1, limit: 1, chip: this.chip, search: this.search.trim(), filters: this.filterQuery }))
      .then((data) => this.set({ counts: data.counts ?? this.counts, total: data.total ?? this.total }))
      .catch(() => {});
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
    notify('info', translate('yiggle_hive.submission.export.preparing'));
    downloadExport(this.formId, format, query)
      .then(({ blob, filename }) => {
        triggerBrowserDownload(blob, filename);
        this.set({ exportOpen: false });
        notify('success', translate('yiggle_hive.submission.export.success'));
      })
      .catch((error) => notify('error', `${translate('yiggle_hive.submission.export.error')} (${error.message})`))
      .finally(() => this.set({ exporting: false }));
  };

  putOnline = () => {
    requestOpen('general');
    this.router.navigate(SETTINGS_VIEW, { id: this.formId });
  };

  optionId(id) {
    return `hive-inbox-option-${id}`;
  }

  nameOf(row) {
    return rowTitle(row);
  }

  renderChips() {
    return h(ViewChips, {
      label: t('filters'),
      views: this.counts.map((count) => ({ id: count.key, label: count.label, count: count.count })),
      active: this.chip,
      onSelect: (key) => this.chooseChip(key),
    });
  }

  renderRow(row, now, locale) {
    const name = this.nameOf(row);
    const summary = rowSummary(row);

    return h('li', {
      key: row.id,
      id: this.optionId(row.id),
      role: 'option',
      'aria-selected': row.id === this.activeId ? 'true' : 'false',
      className: 'hive-row',
      onClick: () => this.select(row.id),
    },
    h(Avatar, { name, colorKey: row.id }),
    h('span', { className: 'hive-row__main' },
      h('span', { className: 'hive-row__title' }, name),
      summary ? h('span', { className: 'hive-row__sub' }, summary) : null,
      h('time', { dateTime: row.createdAt, className: 'hive-row__time' }, relativeTime(row.createdAt, now, locale))),
    h('span', { className: 'hive-row__meta' },
      Number.isSafeInteger(row.amount) && row.amount > 0
        ? h('span', { className: 'hive-row__amount' }, h(MoneyText, { amount: row.amount, currency: row.currency, locale }))
        : null,
      h(RowBadge, { row, followUp: this.followUp })));
  }

  renderEmpty(state) {
    if (state === 'nobody') {
      return h('div', { className: 'hive-inbox__empty' },
        h('p', null, t('empty.nobody')),
        h('p', null, this.nextStep()),
        this.published ? null : h(Button, { variant: 'primary', onClick: this.putOnline }, t('empty.put_online')));
    }

    const message = this.search.trim() !== ''
      ? t('empty.search', { search: this.search.trim() })
      : this.filtering ? t('empty.filters') : t(`empty.chip.${KNOWN_CHIPS.includes(this.chip) ? this.chip : 'other'}`);

    return h('div', { className: 'hive-inbox__empty' },
      h('p', null, message),
      h(Button, {
        variant: 'ghost',
        small: true,
        onClick: () => {
          this.set({ search: '', filters: NO_FILTERS });
          this.chooseChip(ALL_CHIP);
        },
      }, t('empty.show_all')));
  }

  // What gets the first answers in: putting the form online, placing it on a page, or sharing the page it is on.
  nextStep() {
    if (!this.published) {
      return t('empty.draft');
    }

    return this.pages.length === 0 ? t('empty.no_page') : t('empty.on_pages', { pages: this.pages.join(', ') });
  }

  renderList() {
    const locale = this.router.attributes.locale || document.documentElement.lang || undefined;
    const now = Date.now();
    const empty = this.loading && this.rows.length === 0 ? null : emptyStateOf({ rows: this.rows, counts: this.counts, chip: this.chip, search: this.search.trim(), filtering: this.filtering });
    const tokens = filterTokens(this.filters, { questions: this.questions, followUp: this.followUp, t, locale });

    return h('section', { 'aria-label': t('list'), className: 'yh-card hive-inbox__list' },
      h('div', { className: 'hive-inbox__find' },
        h(SearchField, { id: SEARCH_ID, label: t('search'), placeholder: t('search_placeholder'), value: this.search, onChange: this.handleSearch }),
        h(FilterPanel, {
          filters: this.filters,
          questions: this.questions,
          followUp: this.followUp,
          activeCount: tokens.length,
          onChange: this.handleFilters,
          onChangeLater: this.handleFiltersLater,
        })),
      h(FilterTokens, { label: t('filter.active'), filters: tokens, onRemove: this.handleRemoveToken }),
      this.renderChips(),
      this.failed
        ? h('p', { role: 'alert', className: 'hive-inbox__error' }, t('load_error'))
        : empty
          ? this.renderEmpty(empty)
          : h('ul', {
            ref: this.listRef,
            role: 'listbox',
            tabIndex: 0,
            'aria-label': t('list'),
            'aria-controls': this.showPane ? 'hive-inbox-pane' : undefined,
            'aria-activedescendant': this.activeId ? this.optionId(this.activeId) : undefined,
            'aria-busy': this.loading ? 'true' : undefined,
            className: 'hive-inbox__rows',
            onKeyDown: this.handleListKeyDown,
          }, this.rows.map((row) => this.renderRow(row, now, locale))),
      this.loading && this.rows.length === 0 ? h(Loader) : null,
      hasMore(this.rows, this.total) && !this.failed
        ? h('div', { className: 'hive-inbox__more' }, h(Button, { variant: 'ghost', small: true, disabled: this.loading, onClick: () => this.load(this.page + 1) }, t('load_more')))
        : null);
  }

  renderPane() {
    const id = this.selectedId;

    return h('section', {
      id: 'hive-inbox-pane',
      ref: this.paneRef,
      tabIndex: -1,
      'aria-label': this.selectedRow ? this.nameOf(this.selectedRow) : t('pane'),
      'aria-live': 'polite',
      className: 'yh-card hive-inbox__pane',
      onKeyDown: this.handlePaneKeyDown,
    },
    this.narrow
      ? h('div', { className: 'hive-inbox__back' }, h(Button, { variant: 'ghost', small: true, icon: 'chevronLeft', onClick: () => this.select(null) }, t('back_to_list')))
      : null,
    id
      ? h(SubmissionDetail, {
        key: id,
        id,
        name: this.selectedRow ? this.nameOf(this.selectedRow) : '',
        editable: this.options.editable === true,
        deletable: this.options.deletable === true,
        onChanged: this.handleChanged,
        onDelete: () => this.set({ deleteOpen: true }),
      })
      : this.rows.length > 0 ? h('p', { className: 'hive-inbox__hint' }, t('pick_someone')) : null);
  }

  get showPane() {
    // Without anyone in the list there is nobody to pick, so no empty pane next to the empty state.
    return this.narrow ? this.selectedId !== null : this.selectedId !== null || this.rows.length > 0;
  }

  render() {
    const showPane = this.showPane;
    const showList = !this.narrow || this.selectedId === null;

    return h(React.Fragment, null,
      h('div', { className: this.narrow ? 'hive-inbox hive-inbox--narrow' : 'hive-inbox', 'data-hive-screen': 'inbox' },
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
  const items = [];
  if (this.options.exportable) {
    items.push({ type: 'button', label: t('download_list'), icon: 'su-download', loading: this.exporting, disabled: this.exporting, onClick: () => this.set({ exportOpen: true }) });
  }

  return { items };
});
