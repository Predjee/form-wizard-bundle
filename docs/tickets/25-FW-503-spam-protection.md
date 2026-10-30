# FW-503 – Spambescherming en rate limiting

**Acceptatiecriteria:**
- Standaard aan: onzichtbaar honeypot-veld en een minimale invultijd (bijvoorbeeld 3 seconden).
- Rate limit per IP op afronden, preview-endpoint en klantmail (`symfony/rate-limiter`), instelbaar in bundle-config.
- Optioneel captcha via een interface (`CaptchaVerifierInterface`), met een implementatie voor bijvoorbeeld Friendly Captcha of Cloudflare Turnstile; beheerder zet het per formulier aan met één vinkje.
- Geblokkeerde pogingen worden gelogd, niet opgeslagen als inzending.

**Afhankelijk van:** niets.
