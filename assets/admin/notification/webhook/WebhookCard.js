import React from 'react';
import { Button, Checkbox, Dialog, Input, SingleSelect } from 'sulu-admin-bundle/components';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, Card, SentenceRow, color, fontSize, space } from '../../shared/ui';
import { EVENT_CANCELLED, EVENT_REFUNDED, WHEN_CHOICES, areRefundsAvailable, eventsWithWhen, hasEvent, maskSecret, outcomeOf, whenOf, withEvent } from './webhookRows';

const h = React.createElement;
export const t = (key, parameters) => translate(`yiggle_hive.webhook.card.${key}`, parameters);

const formatTime = (iso) => new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });

const styles = {
  card: { display: 'flex', flexDirection: 'column', gap: space.m },
  head: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: space.s },
  word: { color: color.text, fontSize: fontSize.body, whiteSpace: 'nowrap' },
  url: { flex: '1 1 260px', minWidth: 0 },
  when: { flex: '0 1 320px', minWidth: 200 },
  actions: { display: 'flex', flexWrap: 'wrap', gap: space.s, alignItems: 'center' },
  hint: { margin: 0, color: color.muted, fontSize: fontSize.small },
  detail: { margin: `${space.xs}px 0 0`, color: color.muted, fontSize: fontSize.small, wordBreak: 'break-word' },
  advanced: { borderTop: `1px solid ${color.border}`, paddingTop: space.m, display: 'flex', flexDirection: 'column', gap: space.s },
  secret: { fontFamily: 'monospace', color: color.text, fontSize: fontSize.body },
  history: { margin: 0, padding: 0, listStyle: 'none', display: 'flex', flexDirection: 'column', gap: space.xs },
};

export function Outcome({ result, at }) {
  const outcome = outcomeOf(result);
  const text = at ? t(`outcome.${outcome.key}_at`, { ...outcome.params, time: formatTime(at) }) : t(`outcome.${outcome.key}`, outcome.params);

  return h(Badge, { tone: outcome.tone }, text);
}

/**
 * One webhook as a sentence, with its last delivery, a test message and (under "Advanced") the signing secret.
 */
export default class WebhookCard extends React.Component {
  state = { advanced: false, history: false, confirmRotate: false };

  handleUrl = (url) => this.props.onChange({ ...this.props.row, url: url ?? '' });

  handleWhen = (when) => this.props.onChange({ ...this.props.row, events: eventsWithWhen(this.props.row.events, when) });

  handleEvent = (event) => (on) => this.props.onChange({ ...this.props.row, events: withEvent(this.props.row.events, event, on) });

  toggle = (key) => () => this.setState((state) => ({ [key]: !state[key] }));

  handleRotateConfirm = () => {
    this.setState({ confirmRotate: false });
    this.props.onRotate();
  };

  renderSentence() {
    const { row, disabled, index } = this.props;
    const urlId = `hive-webhook-${index}-url`;

    return h(SentenceRow, null,
      h('label', { htmlFor: urlId, style: styles.word }, t('send_to')),
      h('div', { style: styles.url },
        h(Input, { id: urlId, value: row.url ?? '', placeholder: 'https://', disabled, onChange: this.handleUrl })),
      h('span', { style: styles.word }, t('when')),
      h('div', { style: styles.when },
        h(SingleSelect, { value: whenOf(row.events) ?? undefined, disabled, onChange: this.handleWhen },
          WHEN_CHOICES.map((when) => h(SingleSelect.Option, { key: when, value: when }, t(`when_${when}`))))));
  }

  renderDelivery() {
    const { delivery } = this.props;
    if (!delivery) {
      return h('div', null, h(Outcome, { result: null }));
    }

    return h('div', null,
      h(Outcome, { result: delivery.last, at: delivery.last.attemptedAt }),
      delivery.attempts.length > 1
        ? h(Button, { skin: 'link', onClick: this.toggle('history') }, t(this.state.history ? 'history_hide' : 'history_show', { count: delivery.attempts.length }))
        : null,
      this.state.history
        ? h('ul', { style: styles.history }, delivery.attempts.map((attempt, position) =>
          h('li', { key: position }, h(Outcome, { result: attempt, at: attempt.attemptedAt }))))
        : null);
  }

  renderTest() {
    const { saved, testing, testResult, onTest, disabled } = this.props;

    return h('div', { style: styles.actions },
      h(Button, { skin: 'secondary', icon: 'su-envelope', loading: testing, disabled: disabled || !saved || testing, onClick: onTest }, t('test')),
      !saved ? h('p', { style: styles.hint }, t('save_first')) : null,
      testResult ? h(Outcome, { result: testResult }) : null);
  }

  renderAdvanced() {
    const { row, secret, saved, rotating, disabled, onCopy } = this.props;
    if (!this.state.advanced) {
      return null;
    }
    if (!row.id) {
      return h('div', { style: styles.advanced }, h('p', { style: styles.hint }, t('secret_after_save')));
    }

    return h('div', { style: styles.advanced },
      h('strong', null, t('secret')),
      h('p', { style: styles.hint }, t('secret_info')),
      h('div', { style: styles.actions },
        h('span', { style: styles.secret, 'aria-label': t('secret_masked') }, maskSecret(secret)),
        h(Button, { skin: 'secondary', icon: 'su-copy', onClick: onCopy }, t('copy')),
        h(Button, { skin: 'secondary', icon: 'su-sync', loading: rotating, disabled: disabled || !saved || rotating, onClick: this.toggle('confirmRotate') }, t('rotate'))),
      h(Dialog, {
        open: this.state.confirmRotate,
        title: t('rotate_title'),
        confirmText: t('rotate_confirm'),
        cancelText: translate('sulu_admin.cancel'),
        onConfirm: this.handleRotateConfirm,
        onCancel: this.toggle('confirmRotate'),
      }, h('p', null, t('rotate_text'))));
  }

  render() {
    const { index, disabled, onRemove } = this.props;

    return h(Card, null,
      h('div', { style: styles.card },
        h('div', { style: styles.head },
          h('strong', null, t('title', { number: index + 1 })),
          h(Button, { skin: 'icon', icon: 'su-trash-alt', disabled, onClick: onRemove, title: t('remove') })),
        this.renderSentence(),
        h(Checkbox, { checked: hasEvent(this.props.row.events, EVENT_CANCELLED), disabled, onChange: this.handleEvent(EVENT_CANCELLED) }, t('when_cancelled')),
        areRefundsAvailable() || hasEvent(this.props.row.events, EVENT_REFUNDED)
          ? h(Checkbox, { checked: hasEvent(this.props.row.events, EVENT_REFUNDED), disabled, onChange: this.handleEvent(EVENT_REFUNDED) }, t('when_refunded'))
          : null,
        this.renderDelivery(),
        this.renderTest(),
        h(Button, { skin: 'link', onClick: this.toggle('advanced') }, t(this.state.advanced ? 'advanced_hide' : 'advanced_show')),
        this.renderAdvanced()));
  }
}
