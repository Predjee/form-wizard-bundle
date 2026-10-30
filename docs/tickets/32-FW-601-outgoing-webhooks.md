# FW-601 – Uitgaande webhooks

**Acceptatiecriteria:**
- Per formulier één of meer webhook-URL's (beheerder vult URL in en kiest wanneer: *bij nieuwe inzending* / *bij betaling gelukt*).
- JSON-payload met referentie, formulier, antwoorden op veldnaam én label, bon en status; schema gedocumenteerd.
- HMAC-handtekening in header (`X-Form-Wizard-Signature`) met een per webhook gegenereerd geheim.
- Verstuurd via Messenger met retry en backoff; laatste 20 pogingen zichtbaar in de admin.
- Alleen `https`, geen interne IP-adressen (SSRF-bescherming).

**Afhankelijk van:** FW-501.
