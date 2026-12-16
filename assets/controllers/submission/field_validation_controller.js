import { Controller } from "@hotwired/stimulus"
import { isGroupValid, isPristine, showsValid } from "./field_validation_rules.js"

export default class extends Controller {
  connect() {
    this.element.addEventListener("focusin", (e) => {
      if (this.isFieldInput(e.target)) {
        e.target.dataset.touched = "1"
      }
    })

    // Pressing the submit button blurs the field first. Validating then removes its old error, the button moves up and
    // the release lands next to it, so the click is lost; the server checks what is submitted anyway.
    this.element.addEventListener("pointerdown", (e) => {
      this.pressingSubmit = e.target instanceof Element && e.target.closest('button[type="submit"], input[type="submit"]') !== null
    })
    const released = () => setTimeout(() => { this.pressingSubmit = false })
    this.element.addEventListener("pointerup", released)
    this.element.addEventListener("pointercancel", released)

    this.element.addEventListener("focusout", (e) => {
      if (this.isFieldInput(e.target) && !this.pressingSubmit) {
        e.target.dataset.touched = "1"
        this.validate(e.target)
      }
    })

    this.element.addEventListener("input", (e) => {
      if (this.isFieldInput(e.target) && !["checkbox", "radio", "file"].includes(e.target.type)) {
        e.target.dataset.dirty = "1"
        e.target.dataset.touched = "1"

        clearTimeout(e.target._validateTimer)
        e.target._validateTimer = setTimeout(() => {
          this.validate(e.target)
        }, 300)
      }
    })

    this.element.addEventListener("change", (e) => {
      if (this.isFieldInput(e.target)) {
        e.target.dataset.dirty = "1"
        e.target.dataset.touched = "1"
        this.validate(e.target)
      }
    })
  }

  validate(input) {
    if (this.isCheckboxGroup(input) || this.isRadioGroup(input)) {
      const field = this.getGroupField(input)
      if (!field || !this.element.contains(field)) return true
      return this.validateGroup(field, input)
    }

    const field = input.closest(".hive-field")
    if (!field || !this.element.contains(field)) return true

    const hasValue = (input.value ?? "").trim() !== ""
    const state = {
      hasExistingError: this.hasErrors(field),
      hasValue,
      touched: input.dataset.touched === "1",
      dirty: input.dataset.dirty === "1",
    }

    if (isPristine(state)) return true

    const valid = input.checkValidity()

    input.toggleAttribute("aria-invalid", !valid)
    input.classList.toggle("hive-input--valid", showsValid(valid, hasValue))

    return this.markField(field, valid, hasValue)
  }

  // Checkbox and radio groups share one name and are validated as a whole.
  validateGroup(field, input) {
    const inputs = this.getGroupInputs(field, input, input.type)
    if (!inputs.length) return true

    const checkedCount = inputs.filter((el) => el.checked).length
    const hasValue = checkedCount > 0
    const state = {
      hasExistingError: this.hasErrors(field),
      hasValue,
      touched: inputs.some((el) => el.dataset.touched === "1"),
      dirty: inputs.some((el) => el.dataset.dirty === "1"),
    }

    if (isPristine(state)) return true

    const required = field.dataset.requiredGroup === "1" || inputs.some((el) => el.required)
    const valid = isGroupValid({ required, checkedCount })

    inputs.forEach((el) => el.toggleAttribute("aria-invalid", !valid))

    return this.markField(field, valid, hasValue)
  }

  markField(field, valid, hasValue) {
    field.classList.toggle("hive-field--invalid", !valid)
    field.classList.toggle("hive-field--valid", showsValid(valid, hasValue))

    if (valid) {
      this.clearFieldErrors(field)
    }

    return valid
  }

  getGroupField(input) {
    return (
      input.closest("fieldset.hive-field[data-required-group]") ||
      input.closest("fieldset.hive-field") ||
      input.closest(".hive-field")
    )
  }

  getGroupInputs(field, input, type) {
    return Array.from(
      field.querySelectorAll(`input[type="${type}"]`)
    ).filter((el) => el.name === input.name)
  }

  // The inputs of a form field, by the classes the theme gives them.
  isFieldInput(element) {
    return element.matches("input, select, textarea") && element.closest(".hive-field") !== null
  }

  hasErrors(field) {
    return Array.from(field.querySelectorAll(".hive-errors")).some((el) => el.children.length > 0 || el.textContent.trim() !== "")
  }

  // Empty the container instead of removing it, so server-side validation streams can fill it again.
  clearFieldErrors(field) {
    field.querySelectorAll(".hive-errors").forEach((el) => el.replaceChildren())
  }

  isCheckboxGroup(input) {
    return input.type === "checkbox" && (input.name || "").endsWith("[]")
  }

  isRadioGroup(input) {
    return input.type === "radio"
  }
}
