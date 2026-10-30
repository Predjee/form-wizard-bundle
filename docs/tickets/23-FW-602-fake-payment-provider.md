# FW-602 – Testbetaalprovider voor lokaal en CI

**Waarom:** Mollie faalt op localhost stil, waardoor nieuwe gebruikers vastlopen.

**Acceptatiecriteria:**
- Provider `fake` (alleen als `kernel.debug` aan staat of expliciet in config): toont een eenvoudige pagina met knoppen *Betaald*, *Geannuleerd*, *Mislukt* en roept daarna de webhook-flow aan.
- Mollie geeft een duidelijke exceptie en log-regel als `webhook_url_base` ontbreekt op localhost, in plaats van `null`.
- Config wordt bij het compileren gevalideerd: Mollie aan zonder `api_key` → duidelijke foutmelding.
- Documentatie: lokaal testen met fake provider, en met Mollie via een tunnel (`webhook_url_base`).

**Afhankelijk van:** FW-005, FW-006.
