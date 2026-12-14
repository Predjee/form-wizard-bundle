// The offline payment endpoints of one submission. `endpoint` is the action endpoint the pane allowed (isAllowedEndpoint).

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

/** Posts the day and whether the invoice goes to the customer; the server decides the rest. */
export const postOfflinePayment = (endpoint, receivedOn, sendInvoice) =>
  fetch(endpoint, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify({ receivedOn, sendInvoice }),
  }).then(json);
