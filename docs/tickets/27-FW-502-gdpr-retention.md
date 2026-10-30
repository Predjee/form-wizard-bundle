# FW-502 – AVG: bewaartermijn en verwijderen

**Acceptatiecriteria:**
- Per formulier *Inzendingen bewaren* [3 / 6 / 12 / 24 maanden / altijd]; standaard 12 maanden voor nieuwe formulieren.
- Console-command `yiggle:form-wizard:purge` (en Messenger-schedule) verwijdert of anonimiseert verlopen inzendingen inclusief uploads.
- Betaalde inzendingen kunnen worden geanonimiseerd in plaats van verwijderd (bedragen en referentie blijven voor de boekhouding).
- Inzage/verwijderverzoek: zoek op e-mailadres over alle formulieren, exporteer of verwijder.
- Optioneel veldtype *Toestemming* (verplicht vinkje met link naar privacyverklaring), opgeslagen met tijdstip.

**Afhankelijk van:** FW-501.
