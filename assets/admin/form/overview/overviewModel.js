// Pure logic behind the form overview tab (ADR 017): where a *Change* or a warning leads and how summaries group.

const EDIT_VIEW = 'yiggle_form_wizard.form_edit';

// Views of the form tabs, by the tab keys the server uses (FormSettingsTab, FormOverview::STEPS_TAB).
export const TAB_VIEWS = {
  steps: `${EDIT_VIEW}.steps`,
  settings: `${EDIT_VIEW}.details`,
  emails: `${EDIT_VIEW}.email`,
  payment: `${EDIT_VIEW}.payment`,
};

export const SUBMISSIONS_VIEW = `${EDIT_VIEW}.submissions`;

// Warnings fixed outside the form, by tab key, with the route attributes of the view they open.
const OUTSIDE_VIEWS = {
  shop_settings: { view: 'yiggle_form_wizard.shop_settings.details', attributes: { id: 'shop' } },
};

const TAB_ORDER = ['settings', 'emails', 'payment'];

/** The view a tab key opens, or `null` for a tab the overview cannot link to (e.g. a host's own tab). */
export function viewOf(tab) {
  return Object.prototype.hasOwnProperty.call(TAB_VIEWS, tab) ? TAB_VIEWS[tab] : null;
}

const outsideOf = (tab) => (Object.prototype.hasOwnProperty.call(OUTSIDE_VIEWS, tab) ? OUTSIDE_VIEWS[tab] : null);

/** Summaries grouped per tab in tab order, bundle tabs first: `[{ tab, sections: [{ section, key, parameters }] }]`. */
export function summaryGroups(summaries) {
  if (summaries === null || typeof summaries !== 'object') {
    return [];
  }

  const rank = (tab) => (TAB_ORDER.includes(tab) ? TAB_ORDER.indexOf(tab) : TAB_ORDER.length);
  const tabs = Object.keys(summaries).sort((a, b) => rank(a) - rank(b) || a.localeCompare(b));

  return tabs
    .map((tab) => ({
      tab,
      sections: Object.entries(summaries[tab] ?? {})
        .filter(([, summary]) => typeof summary?.key === 'string' && summary.key !== '')
        .map(([section, summary]) => ({ section, key: summary.key, parameters: plainObject(summary.parameters) })),
    }))
    .filter((group) => group.sections.length > 0);
}

/**
 * Warnings with the view their fix lives on; a warning on an unknown tab keeps `view: null`. `attributes` is set for a
 * view outside the form (e.g. the shop settings), `null` for a form tab.
 */
export function warningsOf(data) {
  const warnings = Array.isArray(data?.warnings) ? data.warnings : [];

  return warnings
    .filter((warning) => typeof warning?.key === 'string' && warning.key !== '')
    .map((warning) => ({
      key: warning.key,
      parameters: plainObject(warning.parameters),
      view: viewOf(warning.tab) ?? outsideOf(warning.tab)?.view ?? null,
      attributes: outsideOf(warning.tab)?.attributes ?? null,
      section: typeof warning.section === 'string' ? warning.section : null,
    }));
}

/** A form without steps gets the empty state instead of the registration and submission blocks. */
export const isEmptyForm = (data) => data?.hasSteps !== true;

/** `{ taken, max }` of the registrations block, or `null` when the server sent none. */
export function registrationsOf(data) {
  const block = data?.blocks?.registrations;
  if (!Number.isInteger(block?.taken)) {
    return null;
  }

  return { taken: block.taken, max: Number.isInteger(block.max) ? block.max : null };
}

/** The latest submissions block, or `null` when the user may not see submissions. */
export function latestSubmissionsOf(data) {
  const block = data?.blocks?.latestSubmissions;
  if (!block || !Array.isArray(block.items)) {
    return null;
  }

  return { total: Number.isInteger(block.total) ? block.total : block.items.length, items: block.items };
}

function plainObject(value) {
  return value !== null && typeof value === 'object' && !Array.isArray(value) ? value : {};
}
