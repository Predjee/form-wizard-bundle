# FW-303 – Verborgen veld en vooraf invullen via link

**Waarom:** campagnebron (UTM) opslaan, of een product vooraf selecteren vanuit een knop *Bestel dit pakket*.

**Acceptatiecriteria:**
- Per veld een optie **Vooraf invullen via link** met een door de beheerder te kiezen naam (bijvoorbeeld `pakket`); de admin toont het voorbeeld `…/pagina?pakket=…`.
- Veldtype *Verborgen waarde* met een vaste waarde of een waarde uit de link.
- Voorgevulde keuzevelden accepteren alleen bestaande opties; prijzen komen altijd uit de config, nooit uit de link.
- Optie *Gebruiker mag dit wijzigen* ja/nee.

**Afhankelijk van:** niets.
