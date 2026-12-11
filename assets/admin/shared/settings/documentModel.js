// Logic of the settings document, free of React and Sulu so node tests cover it. A schema comes from
// /admin/api/hive/settings-schema/{screen}: sections in order, each with its fields.

// Fields that show something and hold no value of their own.
export const DISPLAY_TYPES = ['hive_view_link', 'hive_invoice_number_preview', 'hive_tax_rates'];

const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null);

/** Anchor id of a section, stable for the overview's *Change* links. */
export function sectionId(section, index) {
  const key = typeof section?.key === 'string' && section.key !== '' ? section.key : `part-${index}`;

  return `section-${key.replace(/[^A-Za-z0-9_-]/g, '-')}`;
}

export function valueNames(section) {
  return (section?.fields ?? []).filter((field) => !DISPLAY_TYPES.includes(field.type)).map((field) => field.name);
}

/** Ids of the sections with a value that differs from the saved data. */
export function changedSections(sections, saved, current) {
  const changed = new Set();
  sections.forEach((section, index) => {
    if (valueNames(section).some((name) => !same(saved?.[name], current?.[name]))) {
      changed.add(sectionId(section, index));
    }
  });

  return changed;
}

/** Ids of the sections with a field that has an error, from Sulu's form store errors keyed by field name. */
export function errorSections(sections, errors) {
  const failing = new Set();
  if (errors === null || typeof errors !== 'object') {
    return failing;
  }
  sections.forEach((section, index) => {
    if ((section.fields ?? []).some((field) => errors[field.name] !== undefined && errors[field.name] !== null)) {
      failing.add(sectionId(section, index));
    }
  });

  return failing;
}

/**
 * The client errors an editor sees: all of them after a save attempt, before that only those of fields they left,
 * so a new screen does not open full of complaints.
 */
export function shownErrors(errors, { showAll = false, finished = [] } = {}) {
  if (errors === null || typeof errors !== 'object') {
    return {};
  }
  const left = new Set(finished);

  return Object.fromEntries(Object.entries(errors).filter(([name, error]) => error !== undefined && error !== null && (showAll || left.has(name))));
}

/** The field a rejected save is about: `property` names the payload key, possibly with a path behind it. */
export function serverErrorTarget(sections, error) {
  const property = typeof error?.property === 'string' ? error.property.split(/[.[/]/)[0] : '';
  if (property === '') {
    return null;
  }
  for (const [index, section] of sections.entries()) {
    if ((section.fields ?? []).some((field) => field.name === property)) {
      return { sectionId: sectionId(section, index), field: property };
    }
  }

  return null;
}

/** The summary a section shows in the index, from the resource's `_summaries`. */
export function summaryOf(summaries, section) {
  if (summaries === null || typeof summaries !== 'object') {
    return null;
  }
  const summary = summaries[section.key] ?? summaries[section.name];
  if (typeof summary?.key !== 'string' || summary.key === '') {
    return null;
  }
  const parameters = summary.parameters !== null && typeof summary.parameters === 'object' && !Array.isArray(summary.parameters)
    ? summary.parameters
    : {};

  return { key: summary.key, parameters };
}

/**
 * One entry per titled section: an error outweighs a change, a change outweighs needing attention.
 *
 * @param {{changed?: Set<string>, errors?: Set<string>, attention?: Set<string>, summaries?: object}} state
 */
export function indexEntries(sections, state = {}) {
  const { changed = new Set(), errors = new Set(), attention = new Set(), summaries = null } = state;

  return sections.flatMap((section, index) => {
    if (typeof section.title !== 'string' || section.title === '') {
      return [];
    }
    const id = sectionId(section, index);
    const mark = errors.has(id) ? 'error' : changed.has(id) ? 'changed' : attention.has(id) ? 'attention' : null;

    return [{ id, title: section.title, summary: summaryOf(summaries, section), mark, technical: section.technical === true }];
  });
}

/**
 * The section in view: the last one whose top passed the offset, or the last one when the page is scrolled to the
 * bottom, so a short last section can still become current.
 *
 * @param {Array<{id: string, top: number}>} tops
 */
export function currentSection(tops, offset, atBottom) {
  if (tops.length === 0) {
    return null;
  }
  if (atBottom) {
    return tops[tops.length - 1].id;
  }
  let current = tops[0].id;
  for (const { id, top } of tops) {
    if (top <= offset) {
      current = id;
    }
  }

  return current;
}

export function isReadOnly(section, data) {
  return Array.isArray(data?._readOnly) && typeof section?.key === 'string' && data._readOnly.includes(section.key);
}

/**
 * Ids of the sections with fields of which none shows, such as the payment parts of a free form: the document and
 * its index leave them out.
 */
export function emptySections(sections, data, evaluate) {
  const empty = new Set();
  sections.forEach((section, index) => {
    const fields = section.fields ?? [];
    if (fields.length > 0 && !fields.some((field) => isVisible(field, data, evaluate))) {
      empty.add(sectionId(section, index));
    }
  });

  return empty;
}

/** Whether a field shows, given an evaluator for Sulu's condition expressions. */
export function isVisible(field, data, evaluate) {
  if (typeof field?.visibleCondition !== 'string' || field.visibleCondition === '') {
    return true;
  }
  try {
    return Boolean(evaluate(field.visibleCondition, data));
  } catch {
    return true;
  }
}

/** Schema options in the shape Sulu's field components read: `{name: {name, value}}`, lists of `{name, value, title}`. */
export function toSchemaOptions(options) {
  const schemaOptions = {};
  Object.entries(options ?? {}).forEach(([name, value]) => {
    if (Array.isArray(value)) {
      schemaOptions[name] = {
        name,
        value: value.map((entry) => (entry !== null && typeof entry === 'object'
          ? { name: entry.name, value: entry.value ?? entry.name, title: entry.title ?? undefined }
          : { name: entry, value: entry })),
      };
    } else {
      schemaOptions[name] = { name, value };
    }
  });

  return schemaOptions;
}

// Sulu's form schema lives in MobX 4, whose observable arrays are array-likes that fail Array.isArray.
const listOf = (value) => {
  if (Array.isArray(value)) {
    return value;
  }

  return value !== null && typeof value === 'object' && Number.isInteger(value.length) ? Array.from(value) : [];
};

const namedEntries = (field, suluEntry, option) => {
  const own = listOf(field?.options?.[option]);

  return (own.length > 0 ? own : listOf(suluEntry?.options?.[option]?.value))
    .filter((entry) => entry !== null && typeof entry === 'object' && entry.name !== undefined && entry.name !== null);
};

/**
 * The cards of a `display: cards` select: the settings schema's own values first, Sulu's form schema second. The
 * `cards` option adds each card's explanation (title) and icon (value).
 */
export function choicesOf(field, suluEntry) {
  const details = new Map(namedEntries(field, suluEntry, 'cards').map((entry) => [String(entry.name), entry]));

  return namedEntries(field, suluEntry, 'values').map((entry) => {
    const detail = details.get(String(entry.name));

    return {
      value: entry.name,
      label: entry.title ?? String(entry.name),
      ...(detail?.title ? { help: detail.title } : {}),
      ...(detail?.value ? { icon: detail.value } : {}),
    };
  });
}

/** A Sulu checkbox field drawn as a switch, or a two-way select asked to be one (`display: switch`). */
export function isSwitch(field) {
  return (field?.type === 'checkbox' && field.options?.type === 'toggler') || field?.options?.display === 'switch';
}

/**
 * The switch's state and the value it stores: a select drawn as a switch names its values in `on_value` and
 * `off_value`, a checkbox stores the boolean.
 */
export function switchValue(field, value) {
  const on = field?.options?.on_value;
  if (on === undefined) {
    return { checked: Boolean(value), valueOf: (checked) => checked };
  }

  return { checked: value === on, valueOf: (checked) => (checked ? on : field.options.off_value) };
}

/** What the save bar says about unsaved work: a translation key and its parameters. */
export function saveState(changedCount) {
  return changedCount === 0
    ? { key: 'yiggle_hive.settings.all_saved', parameters: {} }
    : { key: 'yiggle_hive.settings.changed', parameters: { count: changedCount } };
}

/** A field's entry in Sulu's form schema, where sections hold their fields under `items`. */
export function suluEntryOf(schema, name) {
  if (schema === null || typeof schema !== 'object') {
    return null;
  }
  if (schema[name] && schema[name].type !== 'section') {
    return schema[name];
  }
  for (const entry of Object.values(schema)) {
    if (entry?.type === 'section') {
      const found = suluEntryOf(entry.items, name);
      if (found) {
        return found;
      }
    }
  }

  return null;
}

const isSummary = (summary) => typeof summary?.key === 'string' && summary.key !== '';

/**
 * The summaries the index shows, keyed by section key: a section's client formula while it gives a sentence,
 * otherwise the server's. A formula that throws falls back to the server's sentence.
 *
 * @param {(sectionKey: string) => ({summary?: Function}|null)} extensionOf
 */
export function liveSummaries(sections, data, serverSummaries, extensionOf) {
  const server = serverSummaries !== null && typeof serverSummaries === 'object' ? serverSummaries : {};
  const summaries = { ...server };
  sections.forEach((section) => {
    const formula = typeof section?.key === 'string' ? extensionOf(section.key)?.summary : undefined;
    if (typeof formula !== 'function') {
      return;
    }
    try {
      const summary = formula(data ?? {}, summaryOf(server, section));
      if (isSummary(summary)) {
        summaries[section.key] = summary;
      }
    } catch {
      // The server's sentence stays.
    }
  });

  return summaries;
}

/** Consequence notes of every section, keyed by field name; a section whose notes throw adds none. */
export function fieldNotes(sections, data, extensionOf, now = new Date(), saved = {}) {
  const notes = {};
  sections.forEach((section) => {
    const notesOf = typeof section?.key === 'string' ? extensionOf(section.key)?.notes : undefined;
    if (typeof notesOf !== 'function') {
      return;
    }
    try {
      Object.entries(notesOf(data ?? {}, now, section, saved ?? {}) ?? {}).forEach(([name, note]) => {
        if (isSummary(note)) {
          notes[name] = { tone: note.tone === 'attention' ? 'attention' : 'info', key: note.key, parameters: note.parameters ?? {} };
        }
      });
    } catch {
      // A note is a hint; without it the setting still works.
    }
  });

  return notes;
}

/** The key of the requested section when it is on this document, so the document can jump to it. */
export function requestedSectionId(sections, requestedKey) {
  const index = sections.findIndex((section) => section.key === requestedKey && typeof section.title === 'string' && section.title !== '');

  return index === -1 ? null : sectionId(sections[index], index);
}

/** Ids of the sections whose extension says they need attention, given the data and the summaries shown. */
export function attentionSections(sections, data, summaries, extensionOf) {
  const attention = new Set();
  sections.forEach((section, index) => {
    const needs = typeof section?.key === 'string' ? extensionOf(section.key)?.attention : undefined;
    if (typeof needs !== 'function') {
      return;
    }
    try {
      if (needs(data ?? {}, summaryOf(summaries, section), section) === true) {
        attention.add(sectionId(section, index));
      }
    } catch {
      // Without the mark the section still works.
    }
  });

  return attention;
}
