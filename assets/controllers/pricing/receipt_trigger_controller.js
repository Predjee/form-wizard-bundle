import { Controller } from "@hotwired/stimulus";
import { renderStreamMessage } from "@hotwired/turbo";
import { previewDelay, withoutFiles } from "./receipt_preview.js";

export default class extends Controller {
  static targets = ["form"]
  static values = { url: String }

  disconnect() {
    clearTimeout(this.timeout);
    this.request?.abort();
  }

  update(event) {
    clearTimeout(this.timeout);
    this.timeout = setTimeout(() => this.fetchPreview(), previewDelay(event));
  }

  async fetchPreview() {
    const formElement = this.formTarget || this.element.closest('form');
    if (!formElement) return;

    const body = this.previewData(formElement);
    // A click fires both input and change, and a typed field fires change again on blur: ask once per answer set.
    const answers = new URLSearchParams(body).toString();
    if (answers === this.lastAnswers) return;
    this.lastAnswers = answers;

    // Only the latest answers may reach the receipt, so a slower earlier response never overwrites it.
    this.request?.abort();
    const request = new AbortController();
    this.request = request;

    try {
      const response = await fetch(this.urlValue, {
        method: "POST",
        body,
        signal: request.signal,
        headers: {
          "Accept": "text/vnd.turbo-stream.html",
          "X-Turbo-Preview": "true"
        },
      });

      if (!response.ok) {
        this.lastAnswers = null;
        return;
      }

      const html = await response.text();
      if (request.signal.aborted) return;
      renderStreamMessage(html);
    } catch (error) {
      if (error.name === "AbortError") return;
      this.lastAnswers = null;
      console.error("Preview update failed", error);
    }
  }

  previewData(formElement) {
    const fileInputs = formElement.querySelectorAll('input[type="file"][name]');

    return withoutFiles(new FormData(formElement), Array.from(fileInputs, (input) => input.name));
  }
}
