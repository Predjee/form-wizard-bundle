// Preview decisions of receipt_trigger_controller, free of DOM access.

// Adding or removing a repeatable row changes the price, so the receipt refreshes after such a submit.
export function isRowMutation(submitterName) {
  const name = submitterName || ""

  return name.includes("[add_row]") || name.includes("[remove_row]")
}

// Prices never depend on uploads, so files are not sent along with every preview.
export function withoutFiles(data, fileInputNames) {
  fileInputNames.forEach((name) => data.delete(name))

  return data
}
