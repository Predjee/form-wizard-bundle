import React from 'react';
import { action, extendObservable, reaction, toJS } from 'mobx';
import { observer } from 'mobx-react';
import jexl from 'jexl';
import { Loader } from 'sulu-admin-bundle/components';
import {
  FormInspector,
  conditionDataProviderRegistry,
  resourceFormStoreFactory,
  withToolbar,
} from 'sulu-admin-bundle/containers';
import { Requester } from 'sulu-admin-bundle/services';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { translate } from 'sulu-admin-bundle/utils';
import { formToolbarActionRegistry } from 'sulu-admin-bundle/views';
import { takeOpenRequestAmong } from '../sectionRequest';
import Dialog from '../ui/Dialog';
import SaveBar from './SaveBar';
import SettingsField from './SettingsField';
import SettingsIndex from './SettingsIndex';
import settingsSectionRegistry from './settingsSectionRegistry';
import {
  attentionSections,
  changedSections,
  currentSection,
  emptySections,
  errorSections,
  fieldNotes,
  indexEntries,
  isReadOnly,
  isVisible,
  liveSummaries,
  requestedSectionId,
  saveState,
  sectionId,
  serverErrorTarget,
  shownErrors,
  suluEntryOf,
} from './documentModel';
import { SETTINGS_CSS } from './settingsStyles';

const h = React.createElement;
const t = (key, parameters) => translate(`yiggle_hive.settings.${key}`, parameters);
const SCROLL_OFFSET = 120;
const USER_SCROLL_EVENTS = ['wheel', 'touchmove', 'keydown'];
const SAVE_ACTION = 'sulu_admin.save';
const SAVED_TICK_MS = 1800;
const extensionOf = (sectionKey) => settingsSectionRegistry.get(sectionKey);

const evaluate = (expression, data) => jexl.evalSync(expression, data);

/** Route attributes named by a `routerAttributesTo…` option, as Sulu's form view reads them. */
function routerAttributeOptions(mapping, attributes) {
  const options = {};
  Object.entries(toJS(mapping) ?? {}).forEach(([key, name]) => {
    const attribute = Number.isNaN(Number(key)) ? key : name;
    if (attributes?.[attribute] !== undefined) {
      options[name] = attributes[attribute];
    }
  });

  return options;
}

function scrollParent(element) {
  for (let node = element?.parentElement; node; node = node.parentElement) {
    const { overflowY } = getComputedStyle(node);
    if (overflowY === 'auto' || overflowY === 'scroll') {
      return node;
    }
  }

  return window;
}

/**
 * A settings screen of Yiggle Hive as one document with an index. Sulu keeps the data: the resource store
 * of the surrounding tabs, its form store for changes, validation and saving. This view draws the sections from the
 * settings schema and owns the save flow. Route options: `formKey` (the screen), `resourceKey` and `toolbarActions`
 * as on Sulu's form view: `sulu_admin.save` turns on saving, any other action comes from Sulu's form toolbar action
 * registry. Without `sulu_admin.save` the document is read-only. An add view names its `editView`, opened with the
 * new id after the first save.
 */
class SettingsDocument extends React.Component {
  constructor(props) {
    super(props);

    extendObservable(this, {
      schema: null,
      failed: false,
      saved: {},
      current: null,
      serverError: null,
      showDirtyWarning: false,
      errors: [],
      showAllErrors: false,
      finished: [],
      justSaved: false,
    });

    const { resourceStore, router } = props;
    const { formKey, routerAttributesToFormRequest, routerAttributesToFormMetadata } = router.route.options;
    this.metadataOptions = routerAttributeOptions(routerAttributesToFormMetadata, router.attributes);
    this.formStore = resourceFormStoreFactory.createFromResourceStore(
      resourceStore,
      formKey,
      routerAttributeOptions(routerAttributesToFormRequest, router.attributes),
      this.metadataOptions,
    );
    this.formInspector = new FormInspector(this.formStore);
    this.root = React.createRef();

    const actions = toJS(router.route.options.toolbarActions) ?? [];
    this.canSave = actions.some((toolbarAction) => toolbarAction?.type === SAVE_ACTION);
    // Sulu's form toolbar actions take the form view as their form; this view offers what they use of it.
    this.toolbarActions = actions
      .filter((toolbarAction) => toolbarAction?.type && toolbarAction.type !== SAVE_ACTION)
      .map((toolbarAction) => new (formToolbarActionRegistry.get(toolbarAction.type))(
        this.formStore,
        this,
        router,
        undefined,
        toolbarAction.options ?? {},
        resourceStore,
      ));
  }

  componentDidMount() {
    const { router } = this.props;
    const { formKey } = router.route.options;
    const locale = this.props.resourceStore.locale?.get();
    // The same options as Sulu's metadata request, so choices that depend on the form (its email fields) match.
    const query = new URLSearchParams({ ...this.metadataOptions, ...(locale ? { locale } : {}) }).toString();

    Requester.get(`/admin/api/hive/settings-schema/${encodeURIComponent(formKey)}${query ? `?${query}` : ''}`)
      .then(action((schema) => {
        this.schema = schema;
      }))
      .catch(action(() => {
        this.failed = true;
      }));

    this.snapshotDisposer = reaction(
      () => this.formStore.loading,
      (loading) => !loading && this.snapshot(),
      { fireImmediately: true },
    );
    this.routeHookDisposer = router.addUpdateRouteHook(this.checkDirtyBeforeNavigation);
  }

  componentDidUpdate() {
    this.attachScrollSpy();
    this.jumpToRequestedSection();
  }

  componentWillUnmount() {
    this.snapshotDisposer?.();
    this.routeHookDisposer?.();
    this.scrollTarget?.removeEventListener('scroll', this.spy);
    USER_SCROLL_EVENTS.forEach((type) => window.removeEventListener(type, this.release, true));
    clearTimeout(this.savedTimer);
    this.toolbarActions.forEach((toolbarAction) => toolbarAction.destroy());
    this.formStore.destroy();
  }

  get sections() {
    return this.schema?.sections ?? [];
  }

  get changed() {
    return changedSections(this.sections, this.saved, toJS(this.formStore.data));
  }

  get conditionData() {
    const data = this.formStore.data;

    return conditionDataProviderRegistry.getAll().reduce(
      (merged, provider) => ({ ...merged, ...provider(data, '', this.formInspector) }),
      { ...data },
    );
  }

  /** The overview's *Change* asked for a section: jump there once the document is drawn. */
  jumpToRequestedSection() {
    if (this.jumped || !this.schema || this.formStore.loading) {
      return;
    }
    this.jumped = true;
    const requested = takeOpenRequestAmong(this.sections.map((section) => section.key));
    const id = requested === null ? null : requestedSectionId(this.sections, requested);
    if (id) {
      window.requestAnimationFrame(() => this.jumpTo(id));
    }
  }

  snapshot = action(() => {
    this.saved = toJS(this.formStore.data);
    this.showAllErrors = false;
    this.finished.splice(0, this.finished.length);
  });

  attachScrollSpy() {
    if (this.scrollTarget || !this.root.current) {
      return;
    }
    this.scrollTarget = scrollParent(this.root.current);
    this.scrollTarget.addEventListener('scroll', this.spy, { passive: true });
    USER_SCROLL_EVENTS.forEach((type) => window.addEventListener(type, this.release, { capture: true, passive: true }));
    this.spy();
  }

  // A section picked in the index stays current while the page scrolls to it, also when a short last section can
  // never reach the top; the editor's own scrolling hands the index back to the spy.
  release = () => {
    this.pinned = null;
  };

  spy = action(() => {
    const target = this.scrollTarget;
    if (!target || !this.root.current || this.pinned) {
      return;
    }
    const tops = [...this.root.current.querySelectorAll('.yh-section[id]')]
      .map((section) => ({ id: section.id, top: section.getBoundingClientRect().top }));
    const atBottom = target === window
      ? window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2
      : target.scrollTop + target.clientHeight >= target.scrollHeight - 2;
    const viewportTop = target === window ? 0 : target.getBoundingClientRect().top;
    this.current = currentSection(tops.map(({ id, top }) => ({ id, top: top - viewportTop })), SCROLL_OFFSET, atBottom);
  });

  jumpTo = action((id) => {
    const section = document.getElementById(id);
    if (!section) {
      return;
    }
    this.pinned = id;
    this.current = id;
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    section.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
    section.querySelector('h2')?.focus({ preventScroll: true });
  });

  focusField(name) {
    const field = this.root.current?.querySelector(`[data-field="${CSS.escape(name)}"]`);
    const focusable = field?.querySelector('input, select, textarea, button, [contenteditable="true"], [tabindex]:not([tabindex="-1"])');
    field?.scrollIntoView({ block: 'center' });
    focusable?.focus();
  }

  save = () => {
    this.setServerError(null);

    const { resourceStore, router } = this.props;
    const { editView } = router.route.options;

    return this.formStore.save()
      .then(() => {
        this.snapshot();
        this.showSaved();
        snackbarStore.add({ type: 'success', text: t('saved') }, 4000);
        if (editView && resourceStore.id) {
          router.navigate(editView, { id: resourceStore.id, locale: resourceStore.locale?.get() });
        }
      })
      .catch((error) => {
        this.revealErrors();
        const target = error && typeof error === 'object' ? serverErrorTarget(this.sections, error) : null;
        if (target) {
          this.setServerError({ field: target.field, message: error.detail || t('save_failed_one') });
          this.focusField(target.field);

          return;
        }
        const failing = Object.keys(this.formStore.errors ?? {}).filter((name) => this.formStore.errors[name]);
        if (failing.length > 0) {
          snackbarStore.add({ type: 'error', text: t('save_failed', { count: failing.length }) }, 6000);
          this.focusField(failing[0]);

          return;
        }
        snackbarStore.add({ type: 'error', text: (error && error.detail) || translate('sulu_admin.form_save_server_error') }, 6000);
      });
  };

  showSaved = action(() => {
    clearTimeout(this.savedTimer);
    this.justSaved = true;
    this.savedTimer = setTimeout(action(() => {
      this.justSaved = false;
    }), SAVED_TICK_MS);
  });

  undo = () => {
    this.setServerError(null);
    this.props.resourceStore.reload();
    snackbarStore.add({ type: 'info', text: t('undone') }, 4000);
  };

  revealErrors = action(() => {
    this.showAllErrors = true;
  });

  finishField = action((name) => {
    if (!this.finished.includes(name)) {
      this.finished.push(name);
    }
  });

  get visibleErrors() {
    return shownErrors(toJS(this.formStore.errors), { showAll: this.showAllErrors, finished: this.finished });
  }

  setServerError = action((error) => {
    this.serverError = error;
    if (error === null) {
      this.errors.splice(0, this.errors.length);
    }
  });

  checkDirtyBeforeNavigation = action((route, attributes, updateRouteMethod) => {
    if (!this.formStore.dirty || this.props.router.route !== this.props.route) {
      return true;
    }
    if (this.showDirtyWarning && this.postponed?.route === route && this.postponed?.updateRouteMethod === updateRouteMethod) {
      return true;
    }
    if (!route && !attributes && !updateRouteMethod) {
      return false;
    }
    this.postponed = { route, attributes, updateRouteMethod };
    this.showDirtyWarning = true;

    return false;
  });

  cancelLeave = action(() => {
    this.showDirtyWarning = false;
    this.postponed = undefined;
  });

  confirmLeave = action(() => {
    const { route, attributes, updateRouteMethod } = this.postponed ?? {};
    if (updateRouteMethod && route) {
      updateRouteMethod(route.name, attributes);
    }
    this.postponed = undefined;
    this.showDirtyWarning = false;
  });

  renderSection(section, index, notes) {
    const id = sectionId(section, index);
    const headingId = `${id}-title`;
    const data = this.conditionData;
    const readOnly = !this.canSave || isReadOnly(section, this.formStore.data);
    const addons = (typeof section.key === 'string' ? extensionOf(section.key)?.addons : null) ?? {};
    const visibleErrors = this.visibleErrors;
    const visible = section.fields.filter((field) => isVisible(field, data, evaluate));
    if (visible.length === 0) {
      return null;
    }

    return h('section', {
      key: id,
      id,
      className: `yh-section${section.technical ? ' yh-section--technical' : ''}`,
      'aria-labelledby': section.title ? headingId : undefined,
    },
    section.title ? h('h2', { id: headingId, tabIndex: -1 }, section.title) : null,
    section.help ? h('p', { className: 'yh-section__lead' }, section.help) : null,
    h('div', { className: 'yh-fields' }, visible.map((field) => {
      let disabled = readOnly;
      if (!disabled && field.disabledCondition) {
        try {
          disabled = Boolean(evaluate(field.disabledCondition, data));
        } catch {
          disabled = false;
        }
      }

      return h(SettingsField, {
        key: field.name,
        field,
        suluEntry: suluEntryOf(this.formStore.schema, field.name),
        formStore: this.formStore,
        formInspector: this.formInspector,
        router: this.props.router,
        disabled,
        dependent: typeof field.visibleCondition === 'string' && field.visibleCondition !== '',
        error: visibleErrors[field.name],
        onFinish: this.finishField,
        serverError: this.serverError?.field === field.name ? this.serverError.message : null,
        note: readOnly ? null : notes[field.name] ?? null,
        Addon: addons[field.name] ?? null,
      });
    })));
  }

  render() {
    if (this.failed) {
      return h('p', { role: 'alert' }, t('load_error'));
    }
    if (!this.schema || this.formStore.loading) {
      return h(Loader);
    }

    const errors = errorSections(this.sections, this.visibleErrors);
    if (this.serverError) {
      const target = serverErrorTarget(this.sections, { property: this.serverError.field });
      if (target) {
        errors.add(target.sectionId);
      }
    }
    const changed = this.changed;
    const data = toJS(this.formStore.data);
    const summaries = liveSummaries(this.sections, data, data._summaries, extensionOf);
    const notes = fieldNotes(this.sections, data, extensionOf, new Date(), this.saved);
    const attention = attentionSections(this.sections, data, summaries, extensionOf);
    const empty = emptySections(this.sections, this.conditionData, evaluate);
    const entries = indexEntries(this.sections, { changed, errors, attention, summaries })
      .filter((entry) => !empty.has(entry.id));
    const state = saveState(changed.size);
    const single = this.sections.length === 1;

    return h('div', { ref: this.root, className: 'yh-doc-host', 'data-hive-screen': 'settings' },
      h('style', null, SETTINGS_CSS),
      // An index of one entry only takes width: a single-section document uses the whole column.
      h('div', { className: single ? 'yh-doc yh-doc--single' : 'yh-doc' },
        single ? null : h(SettingsIndex, { entries, current: this.current ?? entries[0]?.id, onJump: this.jumpTo }),
        h('div', null,
          this.sections.map((section, index) => this.renderSection(section, index, notes)),
          this.canSave
            ? h(SaveBar, {
              state,
              changedCount: changed.size,
              saving: this.formStore.saving,
              justSaved: this.justSaved,
              onSave: this.save,
              onUndo: this.undo,
            })
            : null)),
      this.toolbarActions.map((toolbarAction, index) => toolbarAction.getNode(index)),
      h(Dialog, {
        cancelText: translate('sulu_admin.cancel'),
        confirmText: translate('sulu_admin.confirm'),
        onCancel: this.cancelLeave,
        onConfirm: this.confirmLeave,
        open: this.showDirtyWarning,
        title: translate('sulu_admin.dirty_warning_dialog_title'),
      }, translate('sulu_admin.dirty_warning_dialog_text')));
  }
}

// Saving lives in the document's save bar; the toolbar keeps the screen's other actions and Sulu's error list.
export default withToolbar(observer(SettingsDocument), function () {
  return {
    errors: this.errors,
    items: this.toolbarActions
      .map((toolbarAction) => toolbarAction.getToolbarItemConfig())
      .filter((item) => item != null),
  };
});
