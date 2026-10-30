# FW-102 – Server-side afdwingen in formulier, prijs, mail en export

**Waarom:** JavaScript is te omzeilen. Een verborgen verplicht veld mag niet blokkeren, en een verborgen prijsveld mag niet op de bon komen.

**Acceptatiecriteria:**
- `DynamicWizardStepType` gebruikt een `PRE_SUBMIT`-listener: onzichtbare velden verliezen hun constraints en hun waarde wordt verwijderd.
- Bij het afronden worden waarden van onzichtbare velden uit alle stappen verwijderd (een eerder antwoord kan zijn gewijzigd).
- `PriceCalculator`, `EmailNotifier` en `SubmissionCsvExporter` slaan onzichtbare velden over (in de CSV een lege cel).
- Functionele test: verborgen `checkbox_with_price` met gemanipuleerde POST komt niet op de bon en niet in de betaling.

**Technische hints:** evaluatie op basis van sessiedata (`MergingSessionDataStorage`) plus de huidige POST.

**Afhankelijk van:** FW-101.
