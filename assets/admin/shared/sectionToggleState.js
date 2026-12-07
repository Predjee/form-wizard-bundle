// Logic of a collapsed settings section's toggle (ADR 017), free of React so it can be tested on its own. The
// toggle's value says whether the section is open; the section's other fields show while it is `true`.

export const isOpen = (value) => value === true;

/** Payload keys of the section, from the toggle's `fields` parameter (a Sulu collection option). */
export function sectionKeysOf(fieldsOption) {
  const entries = Array.isArray(fieldsOption?.value) ? fieldsOption.value : [];

  return entries.map((entry) => entry?.value).filter((key) => typeof key === 'string' && key !== '');
}

/** Whether a rejected save is about one of the section's settings, so the section has to open to show it. */
export function opensForSaveError(error, keys) {
  return typeof error?.property === 'string' && keys.includes(error.property);
}

/** Whether Sulu's own validation found a problem in one of the section's fields. */
export function hasFieldErrors(errors, keys) {
  return errors !== null && typeof errors === 'object' && keys.some((key) => errors[key] !== undefined && errors[key] !== null);
}

/** The section's summary from the resource's `_summaries`: `{ key, parameters }`, or `null` when it has none. */
export function summaryOf(summaries, section) {
  const summary = summaries !== null && typeof summaries === 'object' ? summaries[section] : undefined;
  if (typeof summary?.key !== 'string' || summary.key === '') {
    return null;
  }

  const parameters = summary.parameters !== null && typeof summary.parameters === 'object' && !Array.isArray(summary.parameters)
    ? summary.parameters
    : {};

  return { key: summary.key, parameters };
}

// A section another view asked to open (the overview's *Change*): a toggle opens, the settings document jumps to it.
let requestedSection = null;

export function requestOpen(section) {
  requestedSection = typeof section === 'string' && section !== '' ? section : null;
}

/** Whether `section` was asked to open; the request is used up. */
export function takeOpenRequest(section) {
  if (requestedSection === null || requestedSection !== section) {
    return false;
  }
  requestedSection = null;

  return true;
}

/** The requested section when it is one of `sections` (the settings document jumps to it); the request is used up. */
export function takeOpenRequestAmong(sections) {
  if (requestedSection === null || !sections.includes(requestedSection)) {
    return null;
  }
  const section = requestedSection;
  requestedSection = null;

  return section;
}
