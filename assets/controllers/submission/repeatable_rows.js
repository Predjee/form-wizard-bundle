// Row numbering of repeatable_controller, free of DOM access.

// Row index in names like `wizard[rows][3][email]`: the last numeric segment before the field name.
const ROW_INDEX = /\[(\d+)\](?=\[[^\]]+\]$)/

// Next free row index; indexes of removed rows are never reused, so posted rows keep their keys.
export function nextRowIndex(names) {
  let max = -1

  for (const name of names) {
    const match = name.match(ROW_INDEX)
    if (match) {
      max = Math.max(max, Number(match[1]))
    }
  }

  return max + 1
}

export function rowTitle(label, position) {
  return `${label} ${position + 1}`
}
