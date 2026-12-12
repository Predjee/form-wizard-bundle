import { Controller } from "@hotwired/stimulus"
import { stepAnnouncement, stepFocusTarget } from "./step_focus.js"

// Sits outside the Turbo frame so the live region survives a frame render; the first page load keeps focus.
export default class extends Controller {
  static targets = ["announcer"]

  render(event) {
    const target = stepFocusTarget(event.target)
    if (!target) return

    target.focus()
    this.announce(stepAnnouncement(target))
  }

  // Clear first, so the same text is announced again after a failed step is fixed and re-rendered.
  announce(text) {
    if (!this.hasAnnouncerTarget) return

    this.announcerTarget.textContent = ""
    if (text) {
      requestAnimationFrame(() => {
        this.announcerTarget.textContent = text
      })
    }
  }
}
