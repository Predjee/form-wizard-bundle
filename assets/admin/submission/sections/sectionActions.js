const ADMIN_API = /^\/admin\/api\/hive\/[A-Za-z0-9_\-./]+$/;

/**
 * The server allowlists the routes when it builds a section and every endpoint checks permission itself; this keeps the
 * pane from posting anywhere else, whatever a response says.
 */
export function isAllowedEndpoint(endpoint) {
  return typeof endpoint === 'string' && ADMIN_API.test(endpoint) && !endpoint.split('/').includes('..');
}

/** Complete, with an allowed endpoint and, when they open a dialog, one that is registered. */
export function allowedActions(section, hasDialog = () => false) {
  if (!Array.isArray(section?.actions)) {
    return [];
  }

  return section.actions.filter((action) =>
    typeof action?.key === 'string'
    && typeof action.label === 'string'
    && isAllowedEndpoint(action.endpoint)
    && (action.dialog === undefined || action.dialog === null || (typeof action.dialog === 'string' && hasDialog(action.dialog))),
  );
}

/**
 * The running flag is set synchronously, so a double click posts once even before React disabled the button. `error` is
 * the server's message.
 */
export function createActionRunner(post, onChange = () => {}, fallbackError = '') {
  let running = null;

  return {
    running: () => running,
    run(action) {
      if (running !== null) {
        return Promise.resolve(false);
      }
      running = action.key;
      onChange({ running, error: null });

      return Promise.resolve()
        .then(() => post(action.endpoint))
        .then(
          () => {
            running = null;
            onChange({ running, error: null });

            return true;
          },
          (error) => {
            running = null;
            onChange({ running, error: (error && error.message) || fallbackError });

            return false;
          },
        );
    },
  };
}
