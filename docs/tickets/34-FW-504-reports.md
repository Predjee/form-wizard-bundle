# FW-504 – Rapportage met eigen recht

**Waarom:** een organisatie wil cijfers zien (aantallen, bedragen, keuzes) zonder formulieren te beheren of persoonsgegevens in te zien. Een rol met alleen het recht op inzendingen ziet nu niets, omdat menu en schermen het formulierrecht vereisen.

**Acceptatiecriteria:**
- Een eigen security context `yiggle.dynamic_form_wizard_reports` (VIEW), los van formulieren en inzendingen.
- Een menu-item **Formulierrapportage** met per formulier het aantal afgeronde inschrijvingen, zichtbaar met alleen het rapportagerecht.
- Per formulier: aantal en bedrag per betaalstatus met totaal; per keuzeveld (opties en ja/nee) het aantal per optie over afgeronde inschrijvingen; velden in een herhaalgroep per rij geteld, met het aantal rijen per groep.
- Verzonden bevestigingen en bevestigingen die nog niet verstuurd zijn; status-mails als ze aan staan of verstuurd zijn.
- Geen antwoorden die een persoon identificeren, geen migratie, geen admin-JavaScript.
- Elk endpoint vereist het rapportagerecht; functionele test per endpoint.

**Afhankelijk van:** FW-002.
