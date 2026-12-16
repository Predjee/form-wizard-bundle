// The send-back endpoint of one extra payment. `endpoint` is the action endpoint the pane allowed (isAllowedEndpoint).

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

const json = (response) =>
  response.json().catch(() => ({})).then((data) => {
    if (!response.ok) {
      throw new Error(data?.message || '');
    }

    return data;
  });

export const loadExtraPayment = (endpoint) =>
  fetch(endpoint, { credentials: 'same-origin', headers: HEADERS }).then(json);

/** Posts only the dialog's key; the server sends back the payment's own amount. */
export const postSendBack = (endpoint, idempotencyKey) =>
  fetch(endpoint, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify({ idempotencyKey }),
  }).then(json);
