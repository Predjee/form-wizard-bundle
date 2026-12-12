// A field the visitor has not reached yet keeps its neutral look.
export function isPristine({ hasExistingError, hasValue, touched, dirty }) {
  return !hasExistingError && !hasValue && !touched && !dirty
}

export function isGroupValid({ required, checkedCount }) {
  return !required || checkedCount > 0
}

// Only a valid field with a value is marked valid; an empty optional field stays neutral.
export function showsValid(valid, hasValue) {
  return valid && hasValue
}
