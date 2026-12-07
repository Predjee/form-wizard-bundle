// What a context adds in the browser to its settings sections on the settings document (ADR 024), keyed by section
// key (`form.privacy`). Every part is optional:
// - `summary(data, server)`: the section's sentence recomputed while typing, `{ key, parameters }` or `null`; `server`
//   is the summary the resource sent, so a formula can reuse what only the server knows;
// - `notes(data, now, section, saved)`: consequence notes beside fields, `{ fieldName: { tone, key, parameters } }`;
//   `saved` is the data as last saved, so a note can speak about a change;
// - `addons`: `{ fieldName: Component }` drawn below a field with `{ formStore, router, value }`;
// - `attention(data, summary, section)`: `true` marks the section *Needs attention* in the index; `summary` is the
//   one shown, `section` the section from the settings schema with its fields and their choices.
const entries = new Map();

export default {
  add(sectionKey, extension) {
    if (entries.has(sectionKey)) {
      throw new Error(`The settings section "${sectionKey}" already has an extension.`);
    }
    entries.set(sectionKey, extension);
  },

  get(sectionKey) {
    return entries.get(sectionKey) ?? null;
  },

  clear() {
    entries.clear();
  },
};
