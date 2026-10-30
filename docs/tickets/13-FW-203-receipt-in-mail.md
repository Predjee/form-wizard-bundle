# FW-203 – Bon en betaalgegevens in de mail

**Acceptatiecriteria:**
- Bij formulieren met prijzen toont de mail een overzicht met regels, groepen (herhaalgroepen) en totaal, gelijk aan de bon op de site.
- Toont referentie en betaalstatus.
- Per mail aan/uit te zetten (*Overzicht van kosten tonen*).

**Technische hints:** `PriceCalculator::getReceipt()` in `EmailNotifier::createBaseEmail()` en een `_receipt`-partial voor mail.

**Afhankelijk van:** niets.
