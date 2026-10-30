import { Controller } from '@hotwired/stimulus';
import { isSatisfied } from './condition_rules.js';

const FIELD_SELECTOR = '[data-yw-condition-name]';
const INPUT_SELECTOR = 'input, select, textarea';

export default class extends Controller {
  connect() {
    this.refresh({ initial: true });
    this.observer = new MutationObserver(() => this.refresh());
    this.observer.observe(this.element, { childList: true, subtree: true });
  }

  disconnect() {
    this.observer?.disconnect();
  }

  refresh({ initial = false } = {}) {
    const rows = [...this.element.querySelectorAll(FIELD_SELECTOR)];
    const answers = {};
    let changed = false;

    rows.forEach((row) => this.mergeExternal(answers, this.conditionsFor(row)));

    rows.forEach((row) => {
      const conditions = this.conditionsFor(row);
      const visible = conditions === null || isSatisfied(conditions, answers);

      if (visible) {
        const step = row.dataset.ywConditionStep;
        answers[step] ??= {};
        answers[step][row.dataset.ywConditionName] = this.valueOf(row);
      }

      changed = this.toggle(row, visible) || changed;
    });

    if (changed && !initial) {
      this.dispatch('change');
    }
  }

  conditionsFor(row) {
    if (!row.dataset.ywCondition) {
      return null;
    }

    try {
      return JSON.parse(row.dataset.ywCondition);
    } catch {
      return null;
    }
  }

  mergeExternal(answers, conditions) {
    Object.entries(conditions?.external ?? {}).forEach(([step, fields]) => {
      answers[step] = { ...fields, ...(answers[step] ?? {}) };
    });
  }

  toggle(row, visible) {
    const changed = row.hidden === visible;
    row.hidden = !visible;

    row.querySelectorAll(INPUT_SELECTOR).forEach((input) => {
      if (!visible && !input.disabled) {
        input.disabled = true;
        input.dataset.ywConditionDisabled = '1';
      } else if (visible && input.dataset.ywConditionDisabled) {
        input.disabled = false;
        delete input.dataset.ywConditionDisabled;
      }
    });

    return changed;
  }

  // Mirrors the model value Symfony produces after reverse-transforming the submitted value.
  valueOf(row) {
    const repeatable = row.querySelector('[data-controller~="yw-repeatable"]');
    if (repeatable) {
      return [...repeatable.querySelectorAll('[data-yw-repeatable-target="row"]')].map(() => ({}));
    }

    const inputs = [...row.querySelectorAll(INPUT_SELECTOR)].filter((input) => input.type !== 'hidden' && input.type !== 'submit');
    const [first] = inputs;
    if (!first) {
      return null;
    }

    if (first.tagName === 'SELECT') {
      if (first.multiple) {
        return [...first.selectedOptions].map((option) => option.value);
      }

      return first.value === '' ? null : first.value;
    }

    if (first.type === 'radio') {
      return inputs.find((input) => input.checked)?.value ?? null;
    }

    if (first.type === 'checkbox') {
      if (inputs.length === 1 && !first.name.endsWith('[]')) {
        return first.checked;
      }

      return inputs.filter((input) => input.checked).map((input) => input.value);
    }

    const value = first.value.trim();

    if (first.type === 'number' || ['decimal', 'numeric'].includes(first.inputMode)) {
      if (value === '') {
        return null;
      }

      const number = Number(value.includes('.') ? value.replace(/\s/g, '') : value.replace(/\s/g, '').replace(',', '.'));

      return Number.isFinite(number) ? number : null;
    }

    if (first.type === 'date') {
      return value === '' ? null : value;
    }

    return value;
  }
}
