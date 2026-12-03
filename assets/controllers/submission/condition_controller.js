import { Controller } from '@hotwired/stimulus';
import { isSatisfied } from './condition_rules.js';
import { laterStepVisibility } from './stepper.js';

const CURRENT_ROW = '@row';
const TOP_LEVEL_SELECTOR = '[data-yw-condition-name]:not([data-yw-condition-row])';
const ROW_FIELD_SELECTOR = '[data-yw-condition-row]';
const REPEATABLE_ROW_SELECTOR = '[data-yw-repeatable-target="row"]';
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
    const answers = {};
    this.element
      .querySelectorAll('[data-yw-condition], [data-yw-option-condition]')
      .forEach((element) => this.mergeExternal(answers, this.parse(element.dataset.ywCondition ?? element.dataset.ywOptionCondition)));

    let changed = false;
    this.element.querySelectorAll(TOP_LEVEL_SELECTOR).forEach((row) => {
      const visible = this.isVisible(row, answers);
      changed = this.toggle(row, visible) || changed;
      if (!visible) {
        return;
      }

      changed = this.refreshRepeatableRows(row, answers) || changed;
      changed = this.applyOptions(row, answers) || changed;

      const step = row.dataset.ywConditionStep;
      answers[step] ??= {};
      answers[step][row.dataset.ywConditionName] = this.valueOf(row);
    });

    this.updateNextLabel(answers);
    this.updateStepper(answers, initial);

    if (changed && !initial) {
      this.dispatch('change');
    }
  }

  // "Next" finishes the wizard when every later step is skipped; the server decides, this only shows it.
  updateNextLabel(answers) {
    this.element.querySelectorAll('[data-yw-finish-hint]').forEach((button) => {
      const hint = this.parse(button.dataset.ywFinishHint);
      if (!hint || !Array.isArray(hint.steps)) {
        return;
      }

      const context = { ...answers };
      this.mergeExternal(context, hint);
      const finishes = hint.steps.every((conditions) => !isSatisfied(conditions, context));
      const label = finishes ? button.dataset.ywFinishLabel : button.dataset.ywNextLabel;
      if (label && button.textContent.trim() !== label) {
        button.textContent = label;
      }
    });
  }

  // Shows the later steps the current answers lead to; the server decides again on every step.
  updateStepper(answers, initial) {
    const header = this.element.querySelector('[data-yw-stepper]');
    if (!header) {
      return;
    }

    const items = [...header.querySelectorAll('li[data-yw-step-condition]')];
    const visibility = laterStepVisibility(
      items.map((item) => ({ uuid: item.dataset.ywStep, conditions: this.parse(item.dataset.ywStepCondition) ?? {} })),
      answers,
    );

    header.querySelectorAll('[data-yw-step]').forEach((element) => {
      const visible = visibility.get(element.dataset.ywStep);
      if (visible === undefined || element.hidden === !visible) {
        return;
      }

      element.hidden = !visible;
      if (visible && !initial && element.tagName === 'LI') {
        element.classList.add('is-entering');
        element.addEventListener('animationend', () => element.classList.remove('is-entering'), { once: true });
      }
    });

    const visibleItems = [...header.querySelectorAll('li[data-yw-step]')].filter((item) => !item.hidden);
    visibleItems.forEach((item, index) => {
      const number = item.querySelector('[data-yw-step-number]');
      if (number && number.textContent !== String(index + 1)) {
        number.textContent = String(index + 1);
      }
    });

    const count = String(visibleItems.length);
    header.hidden = visibleItems.length < 2;
    // Only write changed text: the MutationObserver would otherwise refresh again on every write.
    header.querySelectorAll('[data-yw-stepper-total]').forEach((total) => {
      if (total.textContent !== count) {
        total.textContent = count;
      }
    });

    const bar = header.querySelector('[role="progressbar"]');
    if (bar) {
      bar.setAttribute('aria-valuemax', count);
      bar.setAttribute('aria-valuetext', (header.dataset.ywProgressText ?? '').replace('__count__', count));
    }
  }

  refreshRepeatableRows(groupRow, answers) {
    let changed = false;

    groupRow.querySelectorAll(REPEATABLE_ROW_SELECTOR).forEach((repeatableRow) => {
      const rowAnswers = {};

      repeatableRow.querySelectorAll(ROW_FIELD_SELECTOR).forEach((field) => {
        const context = { ...answers, [CURRENT_ROW]: rowAnswers };
        const visible = this.isVisible(field, context);
        changed = this.toggle(field, visible) || changed;

        if (visible) {
          changed = this.applyOptions(field, context) || changed;
          rowAnswers[field.dataset.ywConditionName] = this.valueOf(field);
        }
      });
    });

    return changed;
  }

  isVisible(row, answers) {
    const conditions = this.conditionsFor(row);

    return conditions === null || isSatisfied(conditions, answers);
  }

  // Hides options whose rule is not met and clears them when they were selected.
  applyOptions(row, answers) {
    let changed = false;

    row.querySelectorAll('[data-yw-option-condition]').forEach((option) => {
      if (option.closest(ROW_FIELD_SELECTOR) !== row.closest(ROW_FIELD_SELECTOR)) {
        return;
      }

      const conditions = this.parse(option.dataset.ywOptionCondition);
      const visible = conditions === null || isSatisfied(conditions, answers);
      const target = option.tagName === 'OPTION' ? option : option.closest('label') ?? option.parentElement;

      target.hidden = !visible;
      option.disabled = !visible;

      if (!visible && (option.selected || option.checked)) {
        option.selected = false;
        option.checked = false;
        changed = true;
      }
    });

    return changed;
  }

  conditionsFor(row) {
    return this.parse(row.dataset.ywCondition);
  }

  parse(json) {
    if (!json) {
      return null;
    }

    try {
      return JSON.parse(json);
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
