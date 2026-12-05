// The refund endpoints of one submission. `endpoint` is the action endpoint the pane allowed (isAllowedEndpoint).

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

const json = (response) =>
  response.json().catch(() => ({})).then((data) => {
    if (!response.ok) {
      throw new Error(data?.message || '');
    }

    return data;
  });

export const loadRefundOptions = (endpoint) =>
  fetch(endpoint, { credentials: 'same-origin', headers: HEADERS }).then(json);

export const loadRefundPreview = (endpoint, query) =>
  fetch(`${endpoint}/preview${query ? `?${query}` : ''}`, { credentials: 'same-origin', headers: HEADERS }).then(json);

/** Posts only the selection, the places choice and the dialog's key; the server works out the amount. */
export const postRefund = (endpoint, quantities, idempotencyKey, releasePlaces = false) =>
  fetch(endpoint, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify({ quantities, idempotencyKey, releasePlaces }),
  }).then(json);
