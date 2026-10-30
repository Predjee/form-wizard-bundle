# FW-001 – Open redirect via return_to dichten

**Waarom:** `WizardRuntime::persistReturnUrl()` slaat `?return_to=` ongecontroleerd op in de sessie. Na afronden wordt daarnaar geredirect, en bij betaalde wizards wordt die URL gesigneerd en als Mollie `redirectUrl` gebruikt. Dat maakt phishing direct na een betaling mogelijk.

**Wat:** valideer elke return-URL op één plek, vóór opslaan én vóór gebruik.

**Acceptatiecriteria:**
- `return_to` naar een andere host wordt genegeerd (niet opgeslagen, niet gebruikt).
- Relatieve paden (`/pagina`) zijn toegestaan; `//evil.tld` en `javascript:` niet.
- `resolveHostUrl()` en `WizardSubmissionCreator::resolveReturnTo()` valideren de sessiewaarde opnieuw.
- Functionele test: `?return_to=https://evil.tld` leidt na afronden naar de eigen pagina.

**Technische hints:** hergebruik `ReturnUrlService::isSameHostAbsoluteUrl()`; voeg `normalize(string): ?string` toe aan `ReturnUrlServiceInterface`.

**Afhankelijk van:** niets.
