const TONES = ['info', 'pending', 'problem'];

const isText = (value) => typeof value === 'string';
const isList = (value) => Array.isArray(value);

// A section is rendered only when its type is known and its content has the shape that type needs, so data the
// pane does not understand is skipped rather than shown raw.
const validators = {
  notice: (section) => isText(section.text) && TONES.includes(section.tone),
  answers: (section) => isList(section.steps),
  money: (section) => isList(section.lines) && isText(section.total),
  documents: (section) => isList(section.items) && section.items.every((item) => isText(item?.label)),
  history: (section) => isList(section.events),
};

export const sectionTypes = () => Object.keys(validators);

/** The sections of a detail response the pane can render, in the server's order, each with a stable key. */
export function renderableSections(sections) {
  if (!isList(sections)) {
    return [];
  }

  return sections.flatMap((section, index) => {
    if (section === null || typeof section !== 'object' || !Object.hasOwn(validators, section.type)) {
      return [];
    }

    return validators[section.type](section) ? [{ key: `${section.type}-${index}`, section }] : [];
  });
}

const isPair = (item) => item !== null && typeof item === 'object' && isText(item.label) && isText(item.value);

/** The entries of a repeatable group answer, each a list of label and value; null when the answer has none. */
export function answerRows(answer) {
  const rows = answer?.rows;
  if (!isList(rows) || !rows.every((row) => isList(row) && row.every(isPair))) {
    return null;
  }

  return rows;
}
