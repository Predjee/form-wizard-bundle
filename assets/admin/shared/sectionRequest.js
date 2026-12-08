// A settings section another view asked for (the overview's *Change*, the inbox's links): the settings document
// that shows it scrolls there once it is drawn (ADR 024).
let requestedSection = null;

export function requestOpen(section) {
  requestedSection = typeof section === 'string' && section !== '' ? section : null;
}

/** The requested section when it is one of `sections`; the request is used up. */
export function takeOpenRequestAmong(sections) {
  if (requestedSection === null || !sections.includes(requestedSection)) {
    return null;
  }
  const section = requestedSection;
  requestedSection = null;

  return section;
}
