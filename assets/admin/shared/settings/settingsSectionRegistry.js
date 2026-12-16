// Every part is optional: - `summary(data, server)`: the section's sentence while typing, `{ key, parameters }` or
// `null`; `server` is the summary the resource sent; - `notes(data, now, section, saved)`: notes beside fields, `{
// fieldName: { tone, key, parameters } }`; `saved` is the data as last saved, so a note can speak about a change; -
// `addons`: `{ fieldName: Component }` drawn below a field with `{ formStore, router, value }`; - `attention(data,
// summary, section)`: `true` marks the section *Needs attention*.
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
