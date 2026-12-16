// `endpoint` is an action endpoint the pane allowed (isAllowedEndpoint).

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

const json = (response) =>
  response.json().catch(() => ({})).then((data) => {
    if (!response.ok) {
      throw new Error(data?.message || '');
    }

    return data;
  });

export const loadOfflinePaymentOptions = (endpoint) =>
  fetch(endpoint, { credentials: 'same-origin', headers: HEADERS }).then(json);

export const postOfflinePayment = (endpoint, receivedOn, sendInvoice) =>
  fetch(endpoint, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify({ receivedOn, sendInvoice }),
  }).then(json);
