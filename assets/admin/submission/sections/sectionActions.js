// Pure logic behind the buttons inside pane sections (FW-996c).

const ADMIN_API = /^\/admin\/api\/hive\/[A-Za-z0-9_\-./]+$/;

/**
 * Only endpoints of the bundle's own admin API are called. The server allowlists routes when it builds a section and
 * every endpoint checks permission itself; this keeps the pane from posting anywhere else, whatever the response says.
 */
export function isAllowedEndpoint(endpoint) {
  return typeof endpoint === 'string' && ADMIN_API.test(endpoint) && !endpoint.split('/').includes('..');
}

/**
 * The actions of a section the pane can show: complete, with an allowed endpoint and, when they open a dialog, one
 * that is registered (`hasDialog`).
 */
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
 * Runs one action at a time. The running flag is set synchronously, so a double click posts once even before React
 * has disabled the button. `onChange` receives `{ running, error }`, where `error` is the server's message.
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
