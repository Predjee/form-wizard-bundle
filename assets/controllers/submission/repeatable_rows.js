// `hive_flow[rows][3][email]`: the row index sits before the field name.
const ROW_INDEX = /\[(\d+)\](?=\[[^\]]+\]$)/

// The browser shows the row the server sends and the rows after it shift down; ids must stay unique.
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
