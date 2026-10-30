# FW-106 – Afhankelijke opties

**Waarom:** bijvoorbeeld *Locatie* toont alleen de zalen van die locatie.

**Acceptatiecriteria:**
- Per optie van een keuzeveld een optionele voorwaarde *Toon deze optie als…* (zelfde regelbouwer).
- Server valideert dat de gekozen optie zichtbaar was.
- Frontend verbergt niet-passende opties en reset de keuze als die verdwijnt.

**Afhankelijk van:** FW-103, FW-104.
