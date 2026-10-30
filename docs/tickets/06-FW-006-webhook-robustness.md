# FW-006 – Webhook robuust maken

**Waarom:** `MollieProvider::fetchStatus()` maakt van een API-fout `Failed`, waardoor een tijdelijke storing een betaalde inzending kan terugzetten.

**Acceptatiecriteria:**
- Een API-fout gooit een exceptie; de webhook antwoordt 500 zodat Mollie het opnieuw probeert.
- `Completed` wordt alleen overschreven door een expliciete terugbetaling-status (nieuw: `Refunded`), nooit door `Failed`, `Open` of `Pending`.
- De route-`{provider}` moet overeenkomen met `submission->getProvider()`, anders 404.
- Onbekende transactie geeft 200 met lege body (geen enumeratie), wel een log-regel.
- Unit tests voor alle statusovergangen.

**Technische hints:** leg toegestane overgangen vast in `PaymentStatus::canTransitionTo()`.

**Afhankelijk van:** niets.
