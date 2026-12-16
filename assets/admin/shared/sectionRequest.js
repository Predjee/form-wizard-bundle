// The settings document that shows the requested section scrolls there once it is drawn.
let requestedSection = null;

export function requestOpen(section) {
  requestedSection = typeof section === 'string' && section !== '' ? section : null;
}

/** The request is used up. */
export function takeOpenRequestAmong(sections) {
  if (requestedSection === null || !sections.includes(requestedSection)) {
    return null;
  }
  const section = requestedSection;
  requestedSection = null;

  return section;
}
