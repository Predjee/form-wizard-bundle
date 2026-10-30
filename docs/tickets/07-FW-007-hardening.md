# FW-007 – Overige hardening

**Acceptatiecriteria:**
- Gesigneerde return-URL's verlopen na 24 uur (`UriSigner` expiration).
- Debug-logs met volledige gesigneerde URL's verwijderd uit `ReturnUrlService` en `WizardReturnListener`.
- HTML uit de admin (`successText`, `stepInstruction`, mailteksten) wordt gesanitized met `symfony/html-sanitizer` vóór weergave; `|raw` alleen op gesanitizede output.
- `/_wizard/{id}` en `/_wizard/preview/{id}` werken alleen voor formulieren met status *Gepubliceerd* (nieuw veld, standaard aan voor bestaande formulieren).
- README krijgt een sectie *Security* met: `trusted_hosts` instellen, rate limiting, wie admin-HTML mag schrijven.

**Afhankelijk van:** FW-002.
