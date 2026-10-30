# FW-005 – Juiste eindstatus tonen na betaling

**Waarom:** `MollieProvider::buildRedirectUrl()` signeert altijd `fw_status=success`, en Mollie stuurt ook bij annuleren terug. Als het starten van de betaling faalt, toont `WizardRuntime` ook het succesverhaal. Klanten denken dan dat ze betaald hebben.

**Wat:** bepaal de eindstatus op basis van de echte betaalstatus, niet op basis van de URL.

**Acceptatiecriteria:**
- De return-URL bevat een submission-referentie in plaats van een status.
- `WizardReturnListener` haalt de actuele status op (`PaymentStatusProcessor::processBySubmissionUuid()`).
- Betaald → succes-scherm. Open/pending → "Betaling wordt verwerkt". Geannuleerd, mislukt of verlopen → foutscherm met knop *Opnieuw betalen* die een nieuwe betaling start voor dezelfde inzending.
- Kan de betaling niet starten → foutscherm met melding, géén succes-scherm.
- Teksten voor deze schermen zijn per wizard in te stellen, met goede standaardteksten.

**Technische hints:** nieuwe `WizardRenderVariant`-states of een `completionStatus` in `WizardRuntimeResult`. Vertalingen voor de standaardteksten.

**Afhankelijk van:** FW-001.
