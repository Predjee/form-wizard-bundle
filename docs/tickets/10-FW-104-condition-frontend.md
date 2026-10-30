# FW-104 – Live tonen en verbergen in de frontend

**Acceptatiecriteria:**
- Stimulus-controller `yw-condition` leest een `data-yw-condition` attribuut (JSON) per veldrij en reageert op `input`/`change`.
- Verborgen velden krijgen `hidden` en `disabled` op hun inputs, zodat ze niet mee-posten; bij weer tonen terug naar de oude staat.
- Werkt binnen herhaalgroepen (regels verwijzen naar velden in dezelfde rij of eerder).
- De bon (receipt) ververst na tonen/verbergen.
- Toegankelijk: `aria-live` melding optioneel, focus springt niet.
- Dezelfde evaluatielogica als de server (zelfde operators, zelfde uitkomst); test met gedeelde fixtures.

**Afhankelijk van:** FW-101.
