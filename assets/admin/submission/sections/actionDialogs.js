// Dialogs a pane action can open instead of posting at once (FW-990b), registered by the context that owns them, so
// the inbox needs to know nothing about refunds. A dialog gets `{ endpoint, onClose, onDone(message) }`.

const dialogs = new Map();

export function registerActionDialog(name, component) {
  dialogs.set(name, component);
}

export const hasActionDialog = (name) => dialogs.has(name);

export const actionDialog = (name) => dialogs.get(name) ?? null;
