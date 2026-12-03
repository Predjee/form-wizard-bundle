// Sulu's form view turns a rejected save into a toolbar message only; the builder also needs the response body to
// point to the step or field it is about. Wrapping the form store's `save` once per store hands every outcome to
// the listeners and passes the result on unchanged, so Sulu's own handling stays as it is (ADR 014).
const listenersByStore = new WeakMap();

/**
 * Calls `listener(error)` after every save of the store: with the rejection's body, or `null` on success. Returns
 * a function that removes the listener.
 */
export function onSaveResult(store, listener) {
  if (!store || typeof store.save !== 'function') {
    return () => {};
  }

  let listeners = listenersByStore.get(store);
  if (!listeners) {
    listeners = new Set();
    listenersByStore.set(store, listeners);
    const save = store.save.bind(store);
    const notify = (error) => listeners.forEach((callback) => callback(error));
    store.save = (...args) => save(...args).then(
      (response) => {
        notify(null);

        return response;
      },
      (error) => {
        notify(error);
        throw error;
      },
    );
  }
  listeners.add(listener);

  return () => listeners.delete(listener);
}
