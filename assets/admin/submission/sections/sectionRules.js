const TONES = ['info', 'pending', 'problem'];

const isText = (value) => typeof value === 'string';
const isList = (value) => Array.isArray(value);

// So data the pane does not understand is skipped rather than shown raw.
const validators = {
  notice: (section) => isText(section.text) && TONES.includes(section.tone),
  answers: (section) => isList(section.steps),
  money: (section) => isList(section.lines) && isText(section.total),
  documents: (section) => isList(section.items) && section.items.every((item) => isText(item?.label)),
  history: (section) => isList(section.events),
};

export const sectionTypes = () => Object.keys(validators);

/** In the server's order, each with a stable key. */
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

/** Both an id and a label, with only string values. */
export function answerRows(answer) {
  const rows = answer?.rows;
  if (!isList(rows) || !rows.every((row) => isList(row) && row.every(isPair))) {
    return null;
  }

  return rows;
}
