import React from 'react';
import { translate } from 'sulu-admin-bundle/utils';
import { Badge, Button, Card, ConsequenceDialog, Select, SentenceRow, SwitchRow, color, fontSize, font, space } from '../../shared/ui';
import { EVENT_CANCELLED, EVENT_REFUNDED, WHEN_CHOICES, areRefundsAvailable, eventsWithWhen, hasEvent, maskSecret, outcomeOf, whenOf, withEvent } from './webhookRows';

const h = React.createElement;
export const t = (key, parameters) => translate(`yiggle_hive.webhook.card.${key}`, parameters);

const formatTime = (iso) => new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });

const styles = {
  card: { display: 'grid', gap: space.m },
  head: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: space.s },
  title: { margin: 0, color: color.ink, fontSize: fontSize.body, fontWeight: 700 },
  word: { color: color.ink, fontSize: fontSize.body, whiteSpace: 'nowrap' },
  url: { flex: '1 1 260px', minWidth: 0 },
  events: { display: 'grid', gap: space.s },
  actions: { display: 'flex', flexWrap: 'wrap', gap: space.s, alignItems: 'center' },
  hint: { margin: 0, color: color.muted, fontSize: fontSize.small },
  advanced: { display: 'grid', gap: space.s, paddingTop: space.m, borderTop: `1px solid ${color.line}` },
  subtitle: { margin: 0, color: color.ink, fontSize: fontSize.body, fontWeight: 700 },
  secret: { fontFamily: font.mono, color: color.ink, fontSize: fontSize.body, letterSpacing: '.04em' },
  history: { display: 'grid', gap: space.s, margin: `${space.s}px 0 0`, padding: `0 0 0 ${space.m}px`, listStyle: 'none', borderLeft: `2px solid ${color.line}` },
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

  get id() {
    return `hive-webhook-${this.props.index}`;
  }

  handleUrl = (event) => this.props.onChange({ ...this.props.row, url: event.target.value });

  handleWhen = (when) => this.props.onChange({ ...this.props.row, events: eventsWithWhen(this.props.row.events, when) });

  handleEvent = (event) => (on) => this.props.onChange({ ...this.props.row, events: withEvent(this.props.row.events, event, on) });

  toggle = (key) => () => this.setState((state) => ({ [key]: !state[key] }));

  handleRotateConfirm = () => this.props.onRotate().then(() => this.setState({ confirmRotate: false }));

  renderSentence() {
    const { row, disabled, onUrlRef } = this.props;

    return h(SentenceRow, null,
      h('label', { htmlFor: `${this.id}-url`, style: styles.word }, t('send_to')),
      h('span', { style: styles.url },
        h('input', {
          id: `${this.id}-url`,
          ref: onUrlRef,
          type: 'url',
          inputMode: 'url',
          autoComplete: 'off',
          className: 'yh-input',
          value: row.url ?? '',
          placeholder: 'https://',
          disabled,
          onChange: this.handleUrl,
        })),
      h('span', { id: `${this.id}-when`, style: styles.word }, t('when')),
      h(Select, {
        shape: 'pill',
        value: whenOf(row.events),
        items: WHEN_CHOICES.map((when) => ({ value: when, label: t(`when_${when}`) })),
        disabled,
        'aria-labelledby': `${this.id}-when`,
        onChange: this.handleWhen,
      }));
  }

  renderEvents() {
    const { row, disabled } = this.props;
    const event = (name, label) => h(SwitchRow, {
      id: `${this.id}-${name}`,
      label: t(label),
      checked: hasEvent(row.events, name),
      disabled,
      onChange: this.handleEvent(name),
    });

    return h('div', { style: styles.events },
      event(EVENT_CANCELLED, 'when_cancelled'),
      areRefundsAvailable() || hasEvent(row.events, EVENT_REFUNDED) ? event(EVENT_REFUNDED, 'when_refunded') : null);
  }

  renderDelivery() {
    const { delivery } = this.props;
    if (!delivery) {
      return h('div', null, h(Outcome, { result: null }));
    }
    const historyId = `${this.id}-history`;

    return h('div', null,
      h('div', { style: styles.actions },
        h(Outcome, { result: delivery.last, at: delivery.last.attemptedAt }),
        delivery.attempts.length > 1
          ? h(Button, {
            variant: 'ghost',
            small: true,
            'aria-expanded': this.state.history ? 'true' : 'false',
            'aria-controls': this.state.history ? historyId : undefined,
            onClick: this.toggle('history'),
          }, t(this.state.history ? 'history_hide' : 'history_show', { count: delivery.attempts.length }))
          : null),
      this.state.history
        ? h('ul', { id: historyId, 'aria-label': t('history_title'), style: styles.history }, delivery.attempts.map((attempt, position) =>
          h('li', { key: position }, h(Outcome, { result: attempt, at: attempt.attemptedAt }))))
        : null);
  }

  renderTest() {
    const { saved, testing, testResult, onTest, disabled } = this.props;

    return h('div', { style: styles.actions },
      h(Button, {
        small: true,
        icon: 'mail',
        disabled: disabled || !saved || testing,
        'aria-busy': testing ? 'true' : undefined,
        onClick: onTest,
      }, t('test')),
      !saved ? h('p', { style: styles.hint }, t('save_first')) : null,
      h('span', { role: 'status' }, testResult ? h(Outcome, { result: testResult }) : null));
  }

  renderAdvanced() {
    const { row, secret, saved, rotating, disabled, onCopy } = this.props;
    if (!this.state.advanced) {
      return null;
    }
    if (!row.id) {
      return h('div', { id: `${this.id}-advanced`, style: styles.advanced }, h('p', { style: styles.hint }, t('secret_after_save')));
    }

    return h('div', { id: `${this.id}-advanced`, style: styles.advanced },
      h('h4', { style: styles.subtitle }, t('secret')),
      h('p', { style: styles.hint }, t('secret_info')),
      h('div', { style: styles.actions },
        h('span', { style: styles.secret, role: 'img', 'aria-label': t('secret_masked') }, maskSecret(secret)),
        h(Button, { small: true, icon: 'copy', onClick: onCopy }, t('copy')),
        h(Button, {
          small: true,
          icon: 'refresh',
          disabled: disabled || !saved || rotating,
          'aria-busy': rotating ? 'true' : undefined,
          onClick: this.toggle('confirmRotate'),
        }, t('rotate'))),
      h(ConsequenceDialog, {
        open: this.state.confirmRotate,
        title: t('rotate_title'),
        consequences: [t('rotate_text')],
        action: t('rotate_confirm'),
        cancelText: translate('sulu_admin.cancel'),
        errorText: t('request_failed'),
        onConfirm: this.handleRotateConfirm,
        onCancel: this.toggle('confirmRotate'),
      }));
  }

  render() {
    const { index, disabled, onRemove } = this.props;

    return h(Card, { role: 'group', 'aria-labelledby': `${this.id}-title` },
      h('div', { style: styles.card },
        h('div', { style: styles.head },
          h('h3', { id: `${this.id}-title`, style: styles.title }, t('title', { number: index + 1 })),
          h(Button, { variant: 'ghost', iconOnly: true, icon: 'trash', disabled, onClick: onRemove }, t('remove'))),
        this.renderSentence(),
        this.renderEvents(),
        this.renderDelivery(),
        this.renderTest(),
        h('div', null,
          h(Button, {
            variant: 'ghost',
            small: true,
            icon: 'chevronDown',
            'aria-expanded': this.state.advanced ? 'true' : 'false',
            'aria-controls': this.state.advanced ? `${this.id}-advanced` : undefined,
            onClick: this.toggle('advanced'),
          }, t(this.state.advanced ? 'advanced_hide' : 'advanced_show'))),
        this.renderAdvanced()));
  }
}
