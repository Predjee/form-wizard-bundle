import { Controller } from "@hotwired/stimulus"
import { nextRowIndex, rowTitle } from "./repeatable_rows.js"

export default class extends Controller {
  static targets = ["container", "row", "title", "prototype"]
  static values = {
    rowLabel: String,
    removeLabel: String,
    targetName: String
  }

  connect() {
    if (this.rowTargets.length === 0) {
      this.addRow()
    } else {
      this.refreshTitles()
    }
  }

  addRow() {
    if (!this.hasPrototypeTarget) return

    const index = this.nextIndex()
    const html = this.prototypeTarget.innerHTML.replaceAll("__name__", String(index))

    this.containerTarget.insertAdjacentHTML("beforeend", html)
    this.refreshTitles()

    const rows = this.rowTargets
    const newRow = rows[rows.length - 1]

    if (newRow) {
      this.clearRowValues(newRow)
      this.clearRowErrors(newRow)
      this.refreshTitles()
    }

    this.dispatch("change")
  }

  removeRow(event) {
    const row = event.currentTarget.closest("[data-hive-repeatable-target='row']")
    if (!row) return

    if (this.rowTargets.length <= 1) {
      this.clearRowValues(row)
      this.clearRowErrors(row)
      this.refreshTitles()
      this.dispatch("change")
      return
    }

    row.remove()
    this.refreshTitles()
    this.dispatch("change")
  }

  nextIndex() {
    return nextRowIndex(Array.from(this.containerTarget.querySelectorAll("[name]"), (el) => el.name))
  }

  clearRowValues(row) {
    row.querySelectorAll("input, select, textarea").forEach((el) => {
      if (el.type === "checkbox" || el.type === "radio") {
        el.checked = false
      } else if (el.tagName === "SELECT") {
        el.selectedIndex = 0
      } else {
        el.value = ""
      }

      el.removeAttribute("aria-invalid")
      el.classList.remove("hive-input--valid")
      delete el.dataset.dirty
      delete el.dataset.touched
    })

    row.querySelectorAll(".hive-field").forEach((field) => {
      field.classList.remove("hive-field--invalid", "hive-field--valid")
    })
  }

  clearRowErrors(row) {
    row.querySelectorAll(".hive-errors").forEach((el) => el.replaceChildren())
  }

  refreshTitles() {
    this.rowTargets.forEach((row, index) => {
      const title = row.querySelector("[data-hive-repeatable-target='title']")
      if (!title) return

      title.textContent = rowTitle(this.rowLabelValue, index)
    })
  }
}
