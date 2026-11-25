import { Controller } from '@hotwired/stimulus';

const SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
let scriptLoading = null;

function loadTurnstile() {
  if (window.turnstile) {
    return Promise.resolve(window.turnstile);
  }

  scriptLoading ??= new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = SCRIPT_URL;
    script.async = true;
    script.onload = () => resolve(window.turnstile);
    script.onerror = () => {
      scriptLoading = null;
      reject(new Error('The captcha could not be loaded.'));
    };
    document.head.appendChild(script);
  });

  return scriptLoading;
}

export default class extends Controller {
  static values = { siteKey: String };

  async connect() {
    const turnstile = await loadTurnstile().catch(() => null);
    if (!turnstile || !this.element.isConnected) {
      return;
    }

    this.widgetId = turnstile.render(this.element, {
      sitekey: this.siteKeyValue,
      language: document.documentElement.lang || 'auto',
    });
  }

  disconnect() {
    if (this.widgetId !== undefined && window.turnstile) {
      window.turnstile.remove(this.widgetId);
    }
  }
}
