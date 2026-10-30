# FW-107 – Voorwaarden binnen een herhaalgroep-rij

**Waarom:** FW-101 t/m FW-104 ondersteunen voorwaarden op velden in een stap, maar niet op velden binnen een rij van een herhaalgroep (bijvoorbeeld per deelnemer: *Dieetwens* alleen tonen als *Blijft eten* is aangevinkt).

**Acceptatiecriteria:**
- Een rij-veld (`rowFields` in de groep-config) kan een voorwaarde hebben die verwijst naar een veld in dezelfde rij of naar een eerder veld buiten de groep.
- `ConditionFieldReference` kan "veld in dezelfde rij" uitdrukken; de evaluator bepaalt zichtbaarheid per rij.
- Server-side gelijk aan FW-102: verborgen rij-velden worden niet gevalideerd, niet opgeslagen en tellen niet mee in prijs, mail en export.
- De regelbouwer (FW-103) biedt in een rij-veld "velden in deze rij" en eerdere velden aan.
- De `condition`-controller (FW-104) evalueert per rij, ook voor rijen die later worden toegevoegd.
- Gedeelde fixtures in `tests/Fixtures/condition-cases.json` uitgebreid met rij-gevallen.

**Afhankelijk van:** FW-102, FW-103, FW-104.
