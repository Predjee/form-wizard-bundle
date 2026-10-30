# FW-401 – Kortingscodes

**Acceptatiecriteria:**
- Nieuw admin-onderdeel *Kortingscodes*: code, korting als percentage of vast bedrag, geldig van/tot, maximaal aantal keer te gebruiken, optioneel alleen voor bepaalde formulieren.
- Per formulier aan te zetten: *Kortingscode-veld tonen*.
- Bon toont de korting als eigen regel; totaal nooit onder € 0.
- Gebruik wordt pas geteld bij een betaalde of afgeronde inzending, en is race-condition-veilig (database-lock of atomaire update).
- Ongeldige code geeft een vriendelijke melding zonder te verraden of de code bestaat maar verlopen is.
- Rate limit op het proberen van codes.

**Afhankelijk van:** FW-503.
