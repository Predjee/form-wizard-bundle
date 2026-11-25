// Validation decisions of field_validation_controller, free of DOM access.

// A field the visitor has not reached yet keeps its neutral look.
export function isPristine({ hasExistingError, hasValue, touched, dirty }) {
  return !hasExistingError && !hasValue && !touched && !dirty
}

// A checkbox or radio group is valid when it is optional or has a checked option.
export function isGroupValid({ required, checkedCount }) {
  return !required || checkedCount > 0
}

// Only a valid field with a value is marked valid; an empty optional field stays neutral.
export function showsValid(valid, hasValue) {
  return valid && hasValue
}
