import { parseFilenameFromContentDisposition } from '../../shared/download';

const HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

const json = (response) =>
  response.json().catch(() => ({})).then((data) => {
    if (!response.ok) {
      throw new Error(data?.message || `HTTP ${response.status}`);
    }

    return data;
  });

export const loadList = (formId, query) =>
  fetch(`/admin/api/hive/forms/${encodeURIComponent(formId)}/submissions?${query}`, { credentials: 'same-origin', headers: HEADERS }).then(json);

/** The choice questions of the form the filter panel offers. */
export const loadFilterQuestions = (formId) =>
  fetch(`/admin/api/hive/forms/${encodeURIComponent(formId)}/inbox-filters`, { credentials: 'same-origin', headers: HEADERS }).then(json);

export const resendConfirmation = (id) =>
  fetch(`/admin/api/hive/submissions/${encodeURIComponent(id)}/resend-confirmation`, { method: 'POST', credentials: 'same-origin', headers: HEADERS }).then(json);

export const updateSubmission = (id, body) =>
  fetch(`/admin/api/hive/submissions/${encodeURIComponent(id)}`, {
    method: 'PUT',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  }).then(json);

export const loadSubmission = (id) =>
  fetch(`/admin/api/hive/submissions/${encodeURIComponent(id)}`, { credentials: 'same-origin', headers: HEADERS }).then(json);

/** Posts a section action; callers pass only endpoints that passed `isAllowedEndpoint`. */
export const postAction = (endpoint) =>
  fetch(endpoint, { method: 'POST', credentials: 'same-origin', headers: HEADERS }).then(json);

export const removeSubmission = (id) =>
  fetch(`/admin/api/hive/submissions/${encodeURIComponent(id)}`, { method: 'DELETE', credentials: 'same-origin', headers: HEADERS }).then((response) => {
    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }
  });

/** The export file as `{ blob, filename }`; the server message is the error text when it sends one. */
export function downloadExport(formId, format, query) {
  const url = `/admin/api/hive/forms/${encodeURIComponent(formId)}/submissions.${format}${query ? `?${query}` : ''}`;

  return fetch(url, {
    credentials: 'same-origin',
    headers: {
      Accept: format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv',
      'X-Requested-With': 'XMLHttpRequest',
    },
  }).then((response) => {
    if (!response.ok) {
      return (response.headers.get('content-type') || '').includes('application/json')
        ? json(response)
        : response.text().then((text) => {
          throw new Error(text || `HTTP ${response.status}`);
        });
    }
    const filename = parseFilenameFromContentDisposition(response.headers.get('Content-Disposition'), `submissions_${formId}_submissions.${format}`);

    return response.blob().then((blob) => ({ blob, filename }));
  });
}

const cancelEndpoint = (id) => `/admin/api/hive/submissions/${encodeURIComponent(id)}/cancel`;

export const loadCancelOptions = (id) =>
  fetch(cancelEndpoint(id), { credentials: 'same-origin', headers: HEADERS }).then(json);

/** Posts only the places choice; the server decides everything else. */
export const postCancel = (id, releasePlaces) =>
  fetch(cancelEndpoint(id), {
    method: 'POST',
    credentials: 'same-origin',
    headers: { ...HEADERS, 'Content-Type': 'application/json' },
    body: JSON.stringify({ releasePlaces }),
  }).then(json);
