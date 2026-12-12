import { Controller } from "@hotwired/stimulus"

// A Turbo frame cannot follow a redirect to another site, such as a payment provider: the whole page goes there.
// Only web addresses: a javascript: URL would run instead of navigate.
export default class extends Controller {
  static values = { url: String }

  connect() {
    const url = new URL(this.urlValue, window.location.href)
    if (url.protocol === "https:" || url.protocol === "http:") {
      window.location.assign(url.href)
    }
  }
}
