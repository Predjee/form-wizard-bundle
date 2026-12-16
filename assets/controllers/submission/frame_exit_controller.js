import { Controller } from "@hotwired/stimulus"

// Its URL comes from the server, which only puts same-origin links in.
export default class extends Controller {
  static values = { url: String }

  connect() {
    const url = new URL(this.urlValue, window.location.href)
    if (url.protocol === "https:" || url.protocol === "http:") {
      window.location.assign(url.href)
    }
  }
}
