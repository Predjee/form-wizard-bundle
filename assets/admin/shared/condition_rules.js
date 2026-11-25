// Copy of assets/controllers/submission/condition_rules.js: the Sulu admin package is installed as a copy of assets/admin only, and
// hosts exclude */assets/admin/* from AssetMapper. tests/js/condition_rules_copy.test.mjs keeps both identical.
// Mirrors Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator; tests/Fixtures/condition-cases.json keeps both in sync.

const CHECKED = [true, 1, '1', 'true', 'on'];
const NOT_CHECKED = [null, false, 0, '0', '', 'false', 'off'];
const NUMERIC = /^\s*[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\s*$/;

const isScalar = (value) =>
  typeof value === 'string' || typeof value === 'boolean' || (typeof value === 'number' && Number.isFinite(value));

const isNumeric = (value) =>
  (typeof value === 'number' && Number.isFinite(value)) || (typeof value === 'string' && NUMERIC.test(value));

const scalarString = (value) => (typeof value === 'boolean' ? (value ? '1' : '0') : String(value));

const contains = (answer, expected) => {
  const values = Array.isArray(answer) ? answer : [answer];

  return values.some((value) =>
    expected.some((candidate) => isScalar(value) && isScalar(candidate) && scalarString(value) === scalarString(candidate)),
  );
};

export function matches(rule, answer) {
  if (answer !== null && typeof answer === 'object' && !Array.isArray(answer)) {
    return false;
  }

  if (rule.operator === 'is_filled' || rule.operator === 'is_empty') {
    const empty =
      answer === null ||
      answer === false ||
      (Array.isArray(answer) && answer.length === 0) ||
      (typeof answer === 'string' && answer.trim() === '');

    return rule.operator === 'is_empty' ? empty : !empty;
  }

  if (Array.isArray(answer) && !answer.every(isScalar)) {
    return false;
  }

  switch (rule.operator) {
    case 'is':
      return contains(answer, [rule.value]);
    case 'is_not':
      return !contains(answer, [rule.value]);
    case 'is_one_of':
      return contains(answer, rule.value);
    case 'is_none_of':
      return !contains(answer, rule.value);
    case 'is_checked':
      return CHECKED.includes(answer);
    case 'is_not_checked':
      return NOT_CHECKED.includes(answer);
    case 'greater_than':
      return isNumeric(answer) && Number(answer) > Number(rule.value);
    case 'less_than':
      return isNumeric(answer) && Number(answer) < Number(rule.value);
    case 'contains':
      return typeof answer === 'string' && typeof rule.value === 'string'
        && answer.toLocaleLowerCase().includes(rule.value.trim().toLocaleLowerCase());
    default:
      return false;
  }
}

export function isSatisfied(conditions, answers) {
  const rules = conditions.rules ?? [];
  const present = rules.every((rule) => {
    const stepAnswers = answers[rule.field.step];

    return stepAnswers !== null && typeof stepAnswers === 'object' && Object.hasOwn(stepAnswers, rule.field.name);
  });

  if (!present) {
    return false;
  }

  const results = rules.map((rule) => matches(rule, answers[rule.field.step][rule.field.name]));

  return conditions.match === 'any' ? results.includes(true) : !results.includes(false);
}
