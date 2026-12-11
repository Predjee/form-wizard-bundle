import React from 'react';
import { toJS } from 'mobx';
import snackbarStore from 'sulu-admin-bundle/stores/snackbarStore';
import { onSaveResult } from '../../shared/saveErrors';
import { Button, color, fontSize, space } from '../../shared/ui';
import WebhookCard, { t } from './WebhookCard';
import { newWebhook, rowsOf, savedAsShown, savedIndex } from './webhookRows';

const h = React.createElement;

const styles = {
  list: { display: 'flex', flexDirection: 'column', gap: space.l },
  empty: { margin: 0, color: color.muted, fontSize: fontSize.body },
};

const request = (url, method = 'GET') =>
  fetch(url, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
    .then((response) => response.json().catch(() => ({})).then((data) => {
      if (!response.ok) {
        throw new Error(t('request_failed'));
      }

      return data;
    }));

/**
 * The Connections section of the settings tab: one card per webhook. Stores the same rows as before ({ id, url, events, secret });
 * the server keeps the secret, so a new secret only changes what the card shows.
 */
export default class WebhooksField extends React.Component {
  focusIndex = null;

  urlInputs = new Map();

  state = { deliveries: {}, saved: savedIndex(toJS(this.props.value)), secrets: {}, testing: {}, tests: {}, rotating: {} };

  componentDidMount() {
    this.mounted = true;
    this.stopSaveResult = onSaveResult(this.props.formInspector?.formStore, this.handleSaveResult);
    this.loadDeliveries();
  }

  componentDidUpdate() {
    const input = this.focusIndex === null ? undefined : this.urlInputs.get(this.focusIndex);
    if (input) {
      input.focus();
      this.focusIndex = null;
    }
  }

  componentWillUnmount() {
    this.mounted = false;
    this.stopSaveResult?.();
  }

  get formId() {
    return this.props.formInspector?.id;
  }

  get rows() {
    return rowsOf(toJS(this.props.value));
  }

  // Runs once the store holds the saved data, so new webhooks already have their id and secret.
  handleSaveResult = (error) => {
    if (!this.mounted || error) {
      return;
    }
    const { formInspector, dataPath, value } = this.props;
    this.setState({ saved: savedIndex(toJS(formInspector?.getValueByPath(dataPath) ?? value)), secrets: {}, tests: {} });
    this.loadDeliveries();
  };

  loadDeliveries() {
    if (!this.formId) {
      return;
    }
    request(`/admin/api/hive/forms/${this.formId}/webhook-deliveries`)
      .then((data) => this.mounted && this.setState({ deliveries: data.webhooks ?? {} }))
      .catch(() => {});
  }

  update(rows) {
    this.props.onChange(rows);
    this.props.onFinish?.();
  }

  handleAdd = () => {
    this.focusIndex = this.rows.length;
    this.update([...this.rows, newWebhook()]);
  };

  urlRef = (index) => (element) => {
    if (element) {
      this.urlInputs.set(index, element);
    } else {
      this.urlInputs.delete(index);
    }
  };

  handleChange = (index) => (row) => this.update(this.rows.map((current, position) => (position === index ? row : current)));

  handleRemove = (index) => () => this.update(this.rows.filter((_, position) => position !== index));

  setFor(key, id, value) {
    this.setState((state) => ({ [key]: { ...state[key], [id]: value } }));
  }

  handleTest = (id) => () => {
    this.setFor('testing', id, true);
    this.setFor('tests', id, null);
    request(`/admin/api/hive/forms/${this.formId}/webhooks/${id}/test`, 'POST')
      .then((result) => this.mounted && this.setFor('tests', id, result))
      .catch((error) => snackbarStore.add({ type: 'error', text: error.message }, 6000))
      .finally(() => this.mounted && this.setFor('testing', id, false));
  };

  // The confirmation dialog shows a failure itself, so the error is passed on.
  handleRotate = (id) => () => {
    this.setFor('rotating', id, true);

    return request(`/admin/api/hive/forms/${this.formId}/webhooks/${id}/secret`, 'POST')
      .then(({ secret }) => {
        this.setFor('secrets', id, secret);
        snackbarStore.add({ type: 'success', text: t('rotated') }, 6000);
      })
      .finally(() => this.mounted && this.setFor('rotating', id, false));
  };

  handleCopy = (secret) => () => {
    navigator.clipboard?.writeText(secret)
      .then(() => snackbarStore.add({ type: 'success', text: t('copied') }, 3000))
      .catch(() => snackbarStore.add({ type: 'error', text: t('copy_failed') }, 6000));
  };

  render() {
    const { disabled } = this.props;
    const { deliveries, saved, secrets, testing, tests, rotating } = this.state;
    const rows = this.rows;

    return h('div', { style: styles.list },
      rows.length === 0 ? h('p', { style: styles.empty }, t('empty')) : null,
      rows.map((row, index) => {
        const secret = (row.id && secrets[row.id]) || row.secret;

        return h(WebhookCard, {
          key: row.id ?? `new-${index}`,
          index,
          row,
          disabled,
          secret,
          delivery: row.id ? deliveries[row.id] : undefined,
          saved: savedAsShown(row, saved),
          testing: Boolean(row.id && testing[row.id]),
          testResult: row.id ? tests[row.id] : null,
          rotating: Boolean(row.id && rotating[row.id]),
          onUrlRef: this.urlRef(index),
          onChange: this.handleChange(index),
          onRemove: this.handleRemove(index),
          onTest: this.handleTest(row.id),
          onRotate: this.handleRotate(row.id),
          onCopy: this.handleCopy(secret),
        });
      }),
      h('div', null, h(Button, { icon: 'plus', disabled, onClick: this.handleAdd }, t('add'))));
  }
}
