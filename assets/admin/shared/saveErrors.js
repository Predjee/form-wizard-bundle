// Sulu's form view turns a rejected save into a toolbar message only; the builder also needs the response body to point
// at the step or field. Wrapping `save` once per store passes the result on unchanged, so Sulu's own handling stays as
// it is.
const listenersByStore = new WeakMap();

/** With the rejection's body, or `null` on success. Returns a function that removes the listener. */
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
